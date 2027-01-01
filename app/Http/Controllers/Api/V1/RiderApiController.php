<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RiderJobException;
use App\Http\Controllers\Concerns\RiderJobActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\RiderRegistrationRequest;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Services\Rider\ParcelCourierService;
use App\Services\Rider\RiderDepositService;
use App\Services\Rider\VehicleRequestService;
use App\Services\Rider\VehicleSpec;
use App\Services\RiderAccountService;
use App\Services\RiderDispatchService;
use App\Services\RiderEarningService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * API ไรเดอร์สำหรับแอปมือถือ — /api/v1/rider/* (auth:sanctum)
 *
 * รูปแบบคำตอบ (มาตรฐานโปรเจกต์):
 *   สำเร็จ  {"success": true,  "message": "ข้อความไทย", "data": {...}}
 *   ผิดพลาด {"success": false, "code": "UPPER_SNAKE", "message": "ข้อความไทย", "data": {...}|null}
 *   403 = ไม่มีสิทธิ์/ไม่ผ่านเงื่อนไข, 404 = ไม่พบ, 409 = ชนกัน/สถานะไม่ถูก, 422 = ข้อมูลไม่ครบ
 *
 * ตัวเลขทุกตัวเป็น JSON number (ไม่ใช่ string ทศนิยม) — ใช้ RiderJob::toApiSummary/toApiDetail
 * และ RiderAccountService::statusPayload เป็นตัวแปลงข้อมูลเท่านั้น
 *
 * ❗ ห้ามเปลี่ยนสถานะงานเองในไฟล์นี้ — ทุกขั้นตอนเรียก RiderJobService (ผ่าน trait RiderJobActions)
 * ❗ ห้ามคืนข้อความ exception ดิบให้แอป — log ไว้แล้วตอบข้อความไทย
 */
class RiderApiController extends Controller
{
    use RiderJobActions;

    /** สถานะในประวัติงาน: งานจบแล้ว + งานวางของรอปลดเงิน (ไรเดอร์รอบ 2) */
    private const HISTORY_STATUSES = [...RiderJob::TERMINAL_STATUSES, RiderJob::STATUS_AWAITING_RELEASE];

    public function __construct(
        private readonly RiderAccountService $accounts,
        private readonly RiderDispatchService $dispatch,
        private readonly RiderEarningService $earnings,
        private readonly VehicleRequestService $vehicleRequests,
    ) {}

    // =====================================================
    // บัญชีไรเดอร์
    // =====================================================

    /**
     * GET /rider/status — สถานะไรเดอร์ของผู้ใช้ (rider = null เมื่อยังไม่สมัคร)
     */
    public function status(Request $request): JsonResponse
    {
        return $this->guard('status', function () use ($request) {
            $rider = $this->accounts->findForUser($request->user());

            return $this->ok([
                'is_rider' => $rider !== null,
                'rider' => $rider ? $this->riderPayload($rider) : null,
                // 📦 รับงาน "ส่งของด่วน" ของร้าน e-commerce ด้วยไหม (งานช่าง คนละส่วนกับงานไรเดอร์) · null = ปิดหมวดนี้
                'courier' => $rider ? app(ParcelCourierService::class)->state($rider) : null,
            ], $rider ? 'ดึงสถานะไรเดอร์สำเร็จ' : 'คุณยังไม่ได้สมัครเป็นไรเดอร์');
        });
    }

    /**
     * POST /rider/register — สมัคร / ส่งใบสมัครใหม่หลังถูกปฏิเสธ / แก้ใบสมัครที่รอตรวจ
     *
     * pdpa_consent (2026-12-19): แอปรุ่นใหม่ต้องติ๊กยินยอม PDPA แล้วส่ง true มา → บันทึก riders.pdpa_consent_at เหมือนหน้าเว็บ
     *   ส่งมาแต่ไม่ใช่การยอมรับ = 422 · ไม่ส่งมาเลย (แอปรุ่นเก่า) = สมัครได้ตามเดิม แต่ไม่บันทึกเวลา
     */
    public function register(RiderRegistrationRequest $request): JsonResponse
    {
        return $this->guard('register', function () use ($request) {
            $consented = $request->has('pdpa_consent');
            if ($consented) {
                $this->validateRiderInput($request, ['pdpa_consent' => ['accepted']], [
                    'pdpa_consent.accepted' => 'กรุณาอ่านและยอมรับการเก็บและใช้ข้อมูลส่วนบุคคล (PDPA) ก่อนส่งใบสมัคร',
                ]);
            }

            ['rider' => $rider, 'outcome' => $outcome] = $this->accounts->register($request->user(), $request->riderData());

            if ($outcome === 'exists') {
                return $this->error('ALREADY_REGISTERED', 'คุณเป็นไรเดอร์อยู่แล้ว ไม่ต้องสมัครใหม่', 409, [
                    'rider' => $this->riderPayload($rider),
                ]);
            }

            if ($consented) {
                $this->accounts->recordPdpaConsent($rider);
            }

            // 🚲 จักรยาน/เดินเท้า ผ่าน KYC + PDPA แล้ว → อนุมัติทันที
            $rider = $this->accounts->autoApprove($rider);

            $message = match (true) {
                $rider->status === 'approved' => 'สมัครเป็นไรเดอร์สำเร็จ อนุมัติแล้ว ไม่ต้องอัปโหลดเอกสารเพิ่ม',
                $this->accounts->autoApproves($rider) => 'ส่งใบสมัครแล้ว ไม่ต้องอัปโหลดเอกสาร ระบบอนุมัติให้อัตโนมัติเมื่อยืนยันตัวตนและยินยอม PDPA ครบ',
                default => null,
            } ?? match ($outcome) {
                'created' => 'สมัครเป็นไรเดอร์สำเร็จ กรุณาอัปโหลดเอกสารให้ครบเพื่อรอการอนุมัติ',
                'reapplied' => 'ส่งใบสมัครใหม่แล้ว ทีมงานจะตรวจสอบอีกครั้ง',
                default => 'อัปเดตใบสมัครแล้ว',
            };

            return $this->ok([
                'outcome' => $outcome,
                'rider' => $this->riderPayload($rider),
            ], $message, $outcome === 'created' ? 201 : 200);
        });
    }

    /**
     * POST /rider/document — อัปโหลดเอกสาร 1 รายการ (multipart: type + image)
     *
     * เก็บบน private disk เท่านั้น — ไม่คืน path ของไฟล์
     */
    public function uploadDocument(Request $request): JsonResponse
    {
        return $this->guard('upload_document', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $file = $request->file('image') ?? $request->file('document') ?? $request->file('file');

            $data = $this->validateRiderInput($request, [
                'type' => ['required', Rule::in(array_keys(RiderAccountService::DOCUMENT_TYPES))],
                'expires_at' => ['nullable', 'required_if:type,vehicle_tax,vehicle_insurance', 'date_format:Y-m-d'],
                'vehicle_target' => ['nullable', Rule::in(['current', 'pending'])],
                'image' => ['required', 'file', 'mimes:jpeg,jpg,png,webp,heic,heif', 'max:10240'],
            ], [], ['image' => $file]);

            $rider = $this->accounts->storeDocument($rider, $data['type'], $file, $data['expires_at'] ?? null, $data['vehicle_target'] ?? null);

            return $this->ok([
                'type' => $data['type'],
                'uploaded' => true,
                'url' => $this->signedDocumentUrl($rider, $data['type']),
                'documents' => $this->accounts->documentFlags($rider),
                'documents_missing' => $this->accounts->missingDocuments($rider),
                'documents_complete' => $this->accounts->documentsComplete($rider),
                'documents_pending_review' => $this->accounts->documentsChangedAt($rider) !== null,
                'vehicle_request' => $this->vehicleRequests->payload($rider),
            ], 'อัปโหลดเอกสารสำเร็จ');
        });
    }

    /**
     * GET /rider/documents — รายการเอกสาร + ลิงก์เปิดดูชั่วคราว (30 นาที)
     */
    public function documents(Request $request): JsonResponse
    {
        return $this->guard('documents', function () use ($request) {
            $rider = $this->riderOrFail($request);

            return $this->ok([
                'documents' => $this->accounts->documentList($rider, fn (Rider $r, string $t) => $this->signedDocumentUrl($r, $t)),
                'required' => $this->accounts->requiredDocumentTypes($rider),
                'missing' => $this->accounts->missingDocuments($rider),
                'complete' => $this->accounts->documentsComplete($rider),
                'pending_review' => $this->accounts->documentsChangedAt($rider) !== null,
            ], 'ดึงรายการเอกสารสำเร็จ');
        });
    }

    /**
     * GET /rider/documents/file/{rider}/{type} — เปิดไฟล์เอกสารของตัวเองผ่าน signed URL (middleware signed)
     */
    public function documentFile(Rider $rider, string $type): StreamedResponse
    {
        if (! array_key_exists($type, RiderAccountService::DOCUMENT_TYPES)) {
            abort(404);
        }

        return $this->accounts->documentResponse($rider, $type);
    }

    /**
     * POST /rider/permissions — สิทธิ์ในเครื่อง + ความยินยอมแชร์ตำแหน่งให้ลูกค้าระหว่างงาน
     *
     * gps = อนุญาตตำแหน่ง "ขณะใช้แอป" ก็พอ (ไม่บังคับ "ตลอดเวลา")
     */
    public function permissions(Request $request): JsonResponse
    {
        return $this->guard('permissions', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'gps' => ['nullable', 'boolean'],
                'gps_background' => ['nullable', 'boolean'],
                'camera' => ['nullable', 'boolean'],
                'microphone' => ['nullable', 'boolean'],
                'notification' => ['nullable', 'boolean'],
                'location_consent' => ['nullable', 'boolean'],
            ]);

            $rider = $this->accounts->updatePermissions($rider, $data);
            $payload = $this->riderPayload($rider);

            return $this->ok([
                'permissions' => $payload['permissions'],
                'location_consent_at' => $payload['location_consent_at'],
                'can_accept_jobs' => $payload['can_accept_jobs'],
                'block_reason' => $payload['block_reason'],
            ], 'บันทึกสิทธิ์เรียบร้อย');
        });
    }

    /**
     * POST /rider/courier — เปิดรับ/เลิกรับงาน "ส่งของด่วน" ของร้าน e-commerce
     *
     * body: join (bool) · latitude, longitude (ตำแหน่งตอนนี้ ใช้ส่งงานที่อยู่ใกล้)
     */
    public function courier(Request $request): JsonResponse
    {
        return $this->guard('courier', function () use ($request) {
            $rider = $this->riderOrFail($request);
            $data = $this->validateRiderInput($request, [
                'join' => ['required', 'boolean'],
                'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            ]);

            $service = app(ParcelCourierService::class);
            $join = (bool) $data['join'];
            $join
                ? $service->join($rider, isset($data['latitude']) ? (float) $data['latitude'] : null, isset($data['longitude']) ? (float) $data['longitude'] : null)
                : $service->leave($rider);

            return $this->ok(
                ['courier' => $service->state($rider->fresh())],
                $join ? 'รับงานส่งของด่วนได้แล้ว ไปที่หน้างานช่างแล้วเปิดรับงานได้เลย' : 'เลิกรับงานส่งของด่วนแล้ว'
            );
        });
    }

    /**
     * POST /rider/consent — ยินยอม/ถอนความยินยอมให้ลูกค้าเห็นตำแหน่งระหว่างส่งงาน
     *
     * body: location_consent (bool, ไม่ส่ง = true) · ต้องยินยอม 1 ครั้งก่อนรับงานแรก (ไม่งั้น accept ได้ CONSENT_REQUIRED)
     * ถอนความยินยอมระหว่างมีงานวิ่งอยู่ไม่ได้ → 409 HAS_ACTIVE_JOB
     */
    public function consent(Request $request): JsonResponse
    {
        return $this->guard('consent', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'location_consent' => ['nullable', 'boolean'],
            ]);

            $grant = ! array_key_exists('location_consent', $data) || $data['location_consent'] === null
                ? true
                : (bool) $data['location_consent'];

            $rider = $this->accounts->updatePermissions($rider, ['location_consent' => $grant]);
            $payload = $this->riderPayload($rider);

            return $this->ok([
                'location_consent' => $rider->hasLocationConsent(),
                'location_consent_at' => $payload['location_consent_at'],
                'can_accept_jobs' => $payload['can_accept_jobs'],
                'block_reason' => $payload['block_reason'],
            ], $rider->hasLocationConsent()
                ? 'บันทึกความยินยอมแล้ว ลูกค้าจะเห็นตำแหน่งของคุณเฉพาะระหว่างส่งงานของเขาเท่านั้น'
                : 'ยกเลิกความยินยอมแล้ว (ต้องยินยอมอีกครั้งก่อนรับงาน)');
        });
    }

    /**
     * PUT /rider/profile — แก้เบอร์/ยานพาหนะ/ความชอบงาน
     *
     * เปลี่ยนรถหลังอนุมัติ → เป็นคำขอรอแอดมินอนุมัติ (vehicle_requested = true, rider.vehicle_request) ข้อมูลรถเดิมไม่เปลี่ยน รับงานต่อได้
     * vehicle_specs=1 = ฟอร์มรุ่นใหม่ บังคับกรอกเครื่องยนต์/ซีซี/เชื้อเพลิงให้ครบ (แอปรุ่นเก่าไม่ส่ง = ใช้ค่าเดิม)
     */
    public function updateProfile(Request $request): JsonResponse
    {
        return $this->guard('update_profile', function () use ($request) {
            $rider = $this->riderOrFail($request);

            // ไรเดอร์รอบ 2 (social): สลับ "แสดงบนแผนที่ไรเดอร์ใกล้ฉัน" อย่างเดียว — ไม่ต้องส่งโปรไฟล์ทั้งชุด
            if ($request->has('show_on_nearby') && ! $request->hasAny(['phone', 'vehicle_type'])) {
                $data = $this->validateRiderInput($request, ['show_on_nearby' => ['required', 'boolean']]);
                $rider = $this->accounts->setShowOnNearby($rider, filter_var($data['show_on_nearby'], FILTER_VALIDATE_BOOLEAN));

                return $this->ok(['vehicle_changed' => false, 'rider' => $this->riderPayload($rider)], 'บันทึกการแสดงตัวบนแผนที่แล้ว');
            }

            $request->merge([
                'phone' => preg_replace('/[\s\-().]+/', '', (string) $request->input('phone')),
            ]);

            $data = $this->validateRiderInput($request, RiderAccountService::profileRules($request->all()), RiderAccountService::profileMessages());

            $result = $this->accounts->updateProfile($rider, $data);

            return $this->ok([
                'vehicle_changed' => $result['vehicle_changed'],
                'vehicle_requested' => $result['vehicle_requested'],
                'rider' => $this->riderPayload($result['rider']),
            ], $this->accounts->profileSavedMessage($result, 'บันทึกข้อมูลไรเดอร์แล้ว'));
        });
    }

    /**
     * GET /rider/vehicle-options — ตัวเลือกเครื่องยนต์ เชื้อเพลิง ซีซี รุ่นยอดนิยม และสี (ใช้ในฟอร์มสมัครและตั้งค่า)
     */
    public function vehicleOptions(): JsonResponse
    {
        return $this->guard('vehicle_options', fn () => $this->ok(VehicleSpec::options(), 'ดึงตัวเลือกรถสำเร็จ'));
    }

    /**
     * DELETE /rider/vehicle-request — ยกเลิกคำขอเปลี่ยนรถที่รออนุมัติ
     */
    public function cancelVehicleRequest(Request $request): JsonResponse
    {
        return $this->guard('cancel_vehicle_request', function () use ($request) {
            $rider = $this->riderOrFail($request);
            $cancelled = $this->vehicleRequests->cancelFor($rider);

            return $this->ok(
                ['rider' => $this->riderPayload($rider->fresh())],
                $cancelled ? 'ยกเลิกคำขอเปลี่ยนรถแล้ว' : 'ไม่มีคำขอเปลี่ยนรถที่รออยู่'
            );
        });
    }

    /**
     * POST /api/v1/rider/deposit-plan — 🛡️ ไรเดอร์เลือกยอดหักเงินประกันต่อบิล (2026-12-17)
     *
     * body: { per_bill: number } — ระบบหักทุกบิลจนครบยอด ไม่หักเกินยอดที่ขาด/รายได้ของบิล · เปลี่ยนยอดได้ ยกเลิกไม่ได้
     */
    public function depositPlan(Request $request): JsonResponse
    {
        return $this->guard('deposit_plan', function () use ($request) {
            $rider = $this->riderOrFail($request);
            $data = $this->validateRiderInput($request, ['per_bill' => ['required', 'numeric', 'min:1', 'max:100000']], [
                'per_bill.required' => 'กรุณาระบุยอดหักต่อบิล',
                'per_bill.numeric' => 'ยอดหักต่อบิลต้องเป็นตัวเลข',
                'per_bill.min' => 'ยอดหักต่อบิลต้องไม่ต่ำกว่า 1 บาท',
            ]);

            $rider = app(RiderDepositService::class)->setPlan($rider, (float) $data['per_bill']);

            return $this->ok(['rider' => $this->riderPayload($rider->fresh())], 'บันทึกยอดหักเงินประกันต่อบิลแล้ว');
        });
    }

    /**
     * POST /api/v1/rider/deposit-topup — 🛡️ ไรเดอร์เติมเงินประกันเองจากยอดในกระเป๋า (2026-12-17)
     *
     * body: { amount: number } — เติมเกินยอดรวมได้ เพื่อเพิ่มวงเงินรับงานบิลใหญ่
     */
    public function depositTopUp(Request $request): JsonResponse
    {
        return $this->guard('deposit_topup', function () use ($request) {
            $rider = $this->riderOrFail($request);
            $data = $this->validateRiderInput($request, ['amount' => ['required', 'numeric', 'min:1', 'max:100000']], [
                'amount.required' => 'กรุณาระบุยอดที่จะเติม',
                'amount.numeric' => 'ยอดที่จะเติมต้องเป็นตัวเลข',
                'amount.min' => 'เติมเงินประกันได้ตั้งแต่ 1 บาท',
            ]);

            $rider = app(RiderDepositService::class)->topUp($rider, (float) $data['amount']);

            return $this->ok(['rider' => $this->riderPayload($rider->fresh())], 'เติมเงินประกันแล้ว ฿'.number_format((float) $data['amount'], 2));
        });
    }

    /**
     * POST /rider/availability — เปิด/ปิดรับงาน {availability: online|offline, latitude?, longitude?}
     */
    public function availability(Request $request): JsonResponse
    {
        return $this->guard('availability', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'availability' => ['required', Rule::in(['online', 'offline'])],
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ]);

            // แนบพิกัดมาด้วย → บันทึกก่อน ให้รับงานได้ทันทีหลังเปิด
            if ($data['availability'] === 'online') {
                $this->recordLocationFromRequest($request, $rider);
            }

            $rider = $this->accounts->setAvailability($rider, $data['availability']);
            $payload = $this->riderPayload($rider);

            return $this->ok([
                'availability' => $payload['availability'],
                'availability_text' => $payload['availability_text'],
                'can_accept_jobs' => $payload['can_accept_jobs'],
                'block_reason' => $payload['block_reason'],
                'active_job_id' => $payload['active_job_id'],
            ], $data['availability'] === 'online' ? 'เปิดรับงานแล้ว' : 'ปิดรับงานแล้ว');
        });
    }

    /**
     * POST /rider/location — ส่งตำแหน่งปัจจุบัน (ค่า heading/speed ติดลบ = ไม่ทราบ ไม่ถือว่าผิด)
     */
    public function location(Request $request): JsonResponse
    {
        return $this->guard('location', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $result = $this->doRecordLocation($request, $rider);
            $rider->refresh();

            return $this->ok([
                'has_active_job' => (bool) $result['has_active_job'],
                'job_id' => $result['job_id'] !== null ? (int) $result['job_id'] : null,
                'is_tracking' => (bool) $result['is_tracking'],
                'gps_resumed' => (bool) $result['gps_resumed'],
                // 📍 (2026-12-23) พิกัดคลาดเคลื่อนเกิน 1 กม. → ไม่ใช้เป็นตำแหน่ง แอปควรชวนเปิด "ตำแหน่งที่แม่นยำ"
                'location_ignored' => (bool) ($result['location_ignored'] ?? false),
                'ignored_reason' => ($result['location_ignored'] ?? false) ? 'low_accuracy' : null,
                'availability' => (string) $rider->availability,
                'server_time' => now()->toIso8601String(),
            ], ($result['location_ignored'] ?? false)
                ? 'ตำแหน่งคลาดเคลื่อนเกิน 1 กม. กรุณาเปิด "ตำแหน่งที่แม่นยำ" ให้แอปในตั้งค่าเครื่อง'
                : 'อัปเดตตำแหน่งสำเร็จ');
        });
    }

    // =====================================================
    // งาน
    // =====================================================

    /**
     * GET /rider/jobs/available?latitude&longitude — งานที่รอรับใกล้ตัว
     *
     * ยังไม่เปิดรับงาน/มีงานค้าง → 200 + jobs ว่าง + reason (แอปใช้แสดงการ์ดที่ถูกต้อง ไม่ใช่ error)
     */
    public function availableJobs(Request $request): JsonResponse
    {
        return $this->guard('available_jobs', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ]);

            if ($rider->status !== 'approved') {
                $reason = $rider->onlineBlockReason() ?? ['code' => 'NOT_APPROVED', 'message' => 'บัญชีไรเดอร์ยังไม่พร้อมใช้งาน'];

                return $this->error('NOT_APPROVED', $reason['message'], 403, ['block_reason' => $reason]);
            }

            $base = [
                'jobs' => [],
                'count' => 0,
                'reason' => null,
                'active_job_id' => null,
                'can_accept_jobs' => false,
                'block_reason' => $rider->acceptBlockReason(),
                'rider_location' => $this->riderLocation($rider),
            ];

            if ($active = $rider->activeJob()) {
                return $this->ok(array_merge($base, ['reason' => 'busy', 'active_job_id' => (int) $active->id]), 'คุณมีงานที่กำลังทำอยู่');
            }

            if ($rider->availability !== 'online') {
                return $this->ok(array_merge($base, ['reason' => 'offline']), 'คุณยังปิดรับงานอยู่ กดเปิดรับงานเพื่อดูงานใกล้คุณ');
            }

            $lat = isset($data['latitude'], $data['longitude']) ? (float) $data['latitude'] : null;
            $lng = isset($data['latitude'], $data['longitude']) ? (float) $data['longitude'] : null;

            $jobs = $this->dispatch->availableJobsFor($rider, $lat, $lng, 30)
                ->reject(fn (RiderJob $job) => $this->rejectedByRider($job, $rider))
                ->values();

            $hasLocation = ($lat !== null && $lng !== null) || ($rider->last_latitude !== null && $rider->last_longitude !== null);

            return $this->ok(array_merge($base, [
                'jobs' => $jobs->map(fn (RiderJob $job) => $job->toApiSummary($rider))->all(),
                'count' => $jobs->count(),
                'reason' => $hasLocation ? null : 'no_location',
                'can_accept_jobs' => $rider->acceptBlockReason() === null,
            ]), $jobs->isEmpty() ? 'ยังไม่มีงานใกล้คุณตอนนี้' : 'ดึงรายการงานสำเร็จ');
        });
    }

    /**
     * GET /rider/jobs/current — งานที่กำลังทำ (accepted → delivering)
     */
    public function currentJob(Request $request): JsonResponse
    {
        return $this->guard('current_job', function () use ($request) {
            $rider = $this->riderOrFail($request);
            $job = $rider->activeJob();

            return $this->ok([
                'has_job' => $job !== null,
                'job' => $job ? $job->toApiDetail($rider) : null,
                'is_tracking' => $job !== null,
            ], $job ? 'ดึงงานปัจจุบันสำเร็จ' : 'ยังไม่มีงานที่กำลังทำ');
        });
    }

    /**
     * GET /rider/jobs/history?page&status&per_page — ประวัติงานที่จบแล้วของตัวเอง
     *
     * ไรเดอร์รอบ 2: รวมงาน awaiting_release (วางของแล้ว รอปลดเงิน/รอทีมงานตัดสิน) พร้อมสถานะส่งมอบใน handover
     * → หน้า "รายได้" แสดงรายการ "รอปลดเงิน" ได้ · กรองเฉพาะได้ด้วย status=awaiting_release
     */
    public function history(Request $request): JsonResponse
    {
        return $this->guard('history', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'status' => ['nullable', Rule::in(self::HISTORY_STATUSES)],
                'per_page' => ['nullable', 'integer', 'between:5,50'],
                'page' => ['nullable', 'integer', 'min:1'],
            ]);

            $page = RiderJob::query()
                ->where('rider_id', $rider->id)
                ->whereIn('status', isset($data['status']) ? [$data['status']] : self::HISTORY_STATUSES)
                ->with('handover')
                ->orderByDesc('id')
                ->paginate((int) ($data['per_page'] ?? 20));

            return $this->ok([
                'jobs' => collect($page->items())->map(fn (RiderJob $job) => $job->toApiSummary($rider))->all(),
                'pagination' => $this->pagination($page),
            ], 'ดึงประวัติงานสำเร็จ');
        });
    }

    /**
     * GET /rider/jobs/{id} — รายละเอียดงาน (ของตัวเอง หรืองานที่ยังเปิดรับและเสนอให้ตัวเองได้)
     */
    public function showJob(Request $request, int $id): JsonResponse
    {
        return $this->guard('show_job', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            $job = $this->findJob($id);

            if (! $this->canViewJob($job, $rider)) {
                throw RiderJobException::notYourJob();
            }

            return $this->ok(['job' => $job->toApiDetail($rider)], 'ดึงรายละเอียดงานสำเร็จ');
        });
    }

    /**
     * POST /rider/jobs/{id}/accept — รับงาน (race-safe: คนที่สองได้ 409 JOB_TAKEN)
     */
    public function accept(Request $request, int $id): JsonResponse
    {
        return $this->guard('accept', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            // (2026-10-13) แอปรุ่นเก่า/ไม่ส่ง X-App-Build ถูกตัดที่ middleware EnsureRiderAppBuild (426) ก่อนถึงตรงนี้
            // ต้องสแกนส่งมอบหรือไม่ + ด่าน eKYC ตัดสินใน RiderJobService::accept
            $job = $this->doAccept($request, $this->findJob($id), $rider);

            return $this->ok(['job' => $job->toApiDetail($rider)], 'รับงานสำเร็จ! กรุณาเดินทางไปรับของที่ร้าน');
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/reject — ไม่สนใจงานนี้ (ไม่แสดง/ไม่แจ้งซ้ำ)
     */
    public function reject(Request $request, int $id): JsonResponse
    {
        return $this->guard('reject', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            $this->doReject($this->findJob($id), $rider);

            return $this->ok(['job_id' => $id], 'ซ่อนงานนี้แล้ว');
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/release {reason} — คืนงาน (ก่อนรับของเท่านั้น)
     */
    public function release(Request $request, int $id): JsonResponse
    {
        return $this->guard('release', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            $job = $this->doRelease($request, $this->findJob($id), $rider);

            return $this->ok(['job_id' => (int) $job->id, 'status' => (string) $job->status], 'คืนงานแล้ว ระบบจะหาไรเดอร์คนอื่นให้');
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/status {status: picking_up|picked_up|delivering, photo?}
     */
    public function updateStatus(Request $request, int $id): JsonResponse
    {
        return $this->guard('update_status', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            [$job, $message] = $this->doUpdateStatus($request, $this->findJob($id), $rider);

            return $this->ok(['job' => $job->toApiDetail($rider)], $message);
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/deliver multipart {photo, latitude?, longitude?, cod_collected?, note?}
     *
     * ส่งสำเร็จ = delivered → completed ในคำขอเดียว + รายได้เข้ากระเป๋า
     */
    public function deliver(Request $request, int $id): JsonResponse
    {
        return $this->guard('deliver', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            [$job, $message] = $this->doDeliver($request, $this->findJob($id), $rider);

            return $this->ok([
                'job' => $job->toApiDetail($rider),
                'earnings' => [
                    // rider_earnings = ส่วนแบ่งค่าส่ง · rider_total = ที่ไรเดอร์ได้จริงจากงานนี้ (รวมโบนัสร้าน) ยอดเดียวกับที่เข้ากระเป๋า
                    'rider_earnings' => round((float) $job->rider_earnings, 2),
                    'shop_bonus' => RiderEarningService::storedBonus($job),
                    'carry_fee' => round((float) $job->carry_fee, 2),
                    'rider_total' => round((float) $job->rider_earnings + RiderEarningService::storedBonus($job) + (float) $job->carry_fee, 2),
                    'cod_amount' => round((float) $job->cod_amount, 2),
                    'settled' => $job->earnings_settled_at !== null,
                    'wallet_balance' => $rider->fresh()->walletBalance(),
                ],
            ], $message);
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/fail {reason_code, note?, photo?} — ส่งไม่สำเร็จ
     */
    public function fail(Request $request, int $id): JsonResponse
    {
        return $this->guard('fail', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            [$job, $message] = $this->doFail($request, $this->findJob($id), $rider);

            return $this->ok(['job' => $job->toApiDetail($rider)], $message);
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/gps-lost — แอปตรวจพบว่า GPS หายระหว่างงาน
     */
    public function gpsLost(Request $request, int $id): JsonResponse
    {
        return $this->guard('gps_lost', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            $result = $this->doGpsLost($this->findJob($id), $rider);

            return $this->ok($result, $result['message']);
        }, ['job_id' => $id]);
    }

    /**
     * POST /rider/jobs/{id}/gps-off — ไรเดอร์ยืนยันปิด GPS (หยุดติดตามชั่วคราว)
     */
    public function gpsOff(Request $request, int $id): JsonResponse
    {
        return $this->guard('gps_off', function () use ($request, $id) {
            $rider = $this->riderOrFail($request);
            $result = $this->doGpsOff($this->findJob($id), $rider);

            return $this->ok($result, $result['message']);
        }, ['job_id' => $id]);
    }

    /**
     * GET /rider/earnings?period=today|week|month|all — สรุปรายได้ + งานล่าสุดในช่วงนั้น
     */
    public function earnings(Request $request): JsonResponse
    {
        return $this->guard('earnings', function () use ($request) {
            $rider = $this->riderOrFail($request);

            $data = $this->validateRiderInput($request, [
                'period' => ['nullable', Rule::in(['today', 'week', 'month', 'all'])],
            ]);

            $period = $data['period'] ?? 'today';
            $summary = $this->earnings->summary($rider, $period);

            // ช่วงเวลาเดียวกับ RiderEarningService::summary (ใช้ Carbon ตรงๆ ไม่ส่ง string ISO เข้า SQL)
            $from = match ($period) {
                'today' => now()->startOfDay(),
                'week' => now()->startOfWeek(),
                'month' => now()->startOfMonth(),
                default => null,
            };

            $recent = RiderJob::query()
                ->where('rider_id', $rider->id)
                ->where('status', 'completed')
                ->when($from, fn ($q) => $q->where('completed_at', '>=', $from))
                ->orderByDesc('completed_at')
                ->limit(20)
                ->get(['id', 'job_number', 'job_type', 'completed_at', 'rider_earnings', 'shop_bonus', 'carry_fee', 'cod_amount', 'total_fee', 'earnings_settled_at']);

            return $this->ok(array_merge($summary, [
                'recent_jobs' => $recent->map(fn (RiderJob $job) => [
                    'id' => (int) $job->id,
                    'job_number' => (string) $job->job_number,
                    'job_type_text' => $job->job_type_text,
                    'completed_at' => $job->completed_at?->toIso8601String(),
                    // rider_earnings = ส่วนแบ่งจากค่าส่ง · shop_bonus = โบนัสที่ร้านเติม · rider_total = ที่ไรเดอร์ได้จริงจากงานนี้
                    'rider_earnings' => round((float) $job->rider_earnings, 2),
                    'shop_bonus' => RiderEarningService::storedBonus($job),
                    'carry_fee' => round((float) $job->carry_fee, 2),
                    'rider_total' => round((float) $job->rider_earnings + RiderEarningService::storedBonus($job) + (float) $job->carry_fee, 2),
                    'total_fee' => round((float) $job->total_fee, 2),
                    'cod_amount' => round((float) $job->cod_amount, 2),
                    'settled' => $job->earnings_settled_at !== null,
                ])->all(),
            ]), 'ดึงข้อมูลรายได้สำเร็จ');
        });
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ข้อมูลไรเดอร์ + ลิงก์เปิดเอกสารของตัวเอง (signed URL)
     *
     * @return array<string, mixed>
     */
    private function riderPayload(Rider $rider): array
    {
        return $this->accounts->statusPayload($rider, fn (Rider $r, string $t) => $this->signedDocumentUrl($r, $t));
    }

    /**
     * ลิงก์เปิดไฟล์เอกสารของตัวเอง อายุ 30 นาที
     */
    private function signedDocumentUrl(Rider $rider, string $type): ?string
    {
        try {
            return URL::temporarySignedRoute(
                'api.v1.rider.documents.file',
                now()->addMinutes(30),
                ['rider' => $rider->id, 'type' => $type]
            );
        } catch (\Throwable $e) {
            Log::warning('RiderApi: cannot sign document url', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return array{latitude: float, longitude: float, updated_at: ?string}|null
     */
    private function riderLocation(Rider $rider): ?array
    {
        if ($rider->last_latitude === null || $rider->last_longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $rider->last_latitude,
            'longitude' => (float) $rider->last_longitude,
            'updated_at' => $rider->last_location_update?->toIso8601String(),
        ];
    }

    /**
     * ไรเดอร์ของผู้ใช้ที่ล็อกอิน (ยังไม่สมัคร → 403 NOT_RIDER)
     */
    private function riderOrFail(Request $request): Rider
    {
        $rider = $this->accounts->findForUser($request->user());

        if (! $rider) {
            throw new HttpResponseException($this->error('NOT_RIDER', 'กรุณาสมัครเป็นไรเดอร์ก่อน', 403));
        }

        return $rider;
    }

    /**
     * @throws RiderJobException JOB_NOT_FOUND
     */
    private function findJob(int $id): RiderJob
    {
        $job = RiderJob::find($id);

        if (! $job) {
            throw RiderJobException::jobNotFound();
        }

        return $job;
    }

    /**
     * @param  \Illuminate\Contracts\Pagination\LengthAwarePaginator  $page
     * @return array{current_page: int, last_page: int, per_page: int, total: int, has_more: bool}
     */
    private function pagination($page): array
    {
        return [
            'current_page' => (int) $page->currentPage(),
            'last_page' => (int) $page->lastPage(),
            'per_page' => (int) $page->perPage(),
            'total' => (int) $page->total(),
            'has_more' => $page->hasMorePages(),
        ];
    }

    /**
     * ตอบสำเร็จ
     */
    private function ok(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * ตอบผิดพลาด
     */
    private function error(string $code, string $message, int $status, mixed $data = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $status);
    }

    /**
     * ครอบทุก action: แปลง error ทุกชนิดเป็น JSON มาตรฐาน (ไม่หลุดข้อความ exception ดิบ)
     *
     * @param  callable(): JsonResponse  $callback
     * @param  array<string, mixed>  $context
     */
    private function guard(string $action, callable $callback, array $context = []): JsonResponse
    {
        try {
            return $callback();
        } catch (RiderJobException $e) {
            return response()->json($e->toArray(), $e->httpStatus);
        } catch (ValidationException $e) {
            // รูปแบบเดียวกับ RiderRegistrationRequest: errors อยู่ชั้นบนสุด (แอปอ่านที่เดียว)
            return response()->json([
                'success' => false,
                'code' => 'VALIDATION_ERROR',
                'message' => $e->validator->errors()->first() ?: 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
                'data' => null,
            ], 422);
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('RiderApi: '.$action.' failed', array_merge($context, [
                'user_id' => auth()->id(),
                'error' => $e->getMessage(),
                'exception' => get_class($e),
                'file' => $e->getFile().':'.$e->getLine(),
            ]));

            return $this->error('SERVER_ERROR', 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง', 500);
        }
    }
}
