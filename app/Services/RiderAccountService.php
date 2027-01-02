<?php

namespace App\Services;

use App\Exceptions\RiderJobException;
use App\Models\Rider;
use App\Models\RiderJob;
use App\Models\RiderVehicleRequest;
use App\Models\User;
use App\Services\Rider\RiderDepositService;
use App\Services\Rider\VehicleDocuments;
use App\Services\Rider\VehicleRequestService;
use App\Services\Rider\VehicleSpec;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * บัญชีไรเดอร์ (ใช้ร่วมกันระหว่าง API แอป, หน้าเว็บ /rider และหลังบ้านแอดมิน)
 *
 * - สมัคร / สมัครใหม่หลังถูกปฏิเสธ / แก้ใบสมัครระหว่างรอตรวจ
 * - เอกสาร: เก็บบน private disk ('local' = storage/app) เท่านั้น — ห้ามอยู่บน public disk (PDPA)
 *   เปิดดูได้ผ่าน route ที่ตรวจสิทธิ์แล้วเท่านั้น (แอดมิน / เจ้าของ / signed URL อายุสั้น)
 * - เปิด/ปิดรับงาน, สิทธิ์ในเครื่อง, ความยินยอมแชร์ตำแหน่ง
 * - ข้อมูลสถานะไรเดอร์ชุดเดียวที่ทุกช่องทางใช้ (statusPayload)
 *
 * ❗ การเปลี่ยนสถานะงานทั้งหมดอยู่ที่ RiderJobService — คลาสนี้ไม่แตะงาน
 */
class RiderAccountService
{
    /**
     * ดิสก์ที่เก็บเอกสารไรเดอร์ (private — ไม่มี URL สาธารณะ)
     */
    public const DOCUMENT_DISK = 'local';

    /**
     * ประเภทเอกสาร → คอลัมน์ในตาราง riders + ชื่อไทย
     *
     * @var array<string, array{column: string, label: string}>
     */
    public const DOCUMENT_TYPES = [
        'id_card' => ['column' => 'id_card_image', 'label' => 'บัตรประชาชน'],
        'driver_license' => ['column' => 'driver_license_image', 'label' => 'ใบอนุญาตขับขี่'],
        'vehicle_front' => ['column' => 'vehicle_front_image', 'label' => 'รูปรถด้านหน้า'],
        'vehicle_rear' => ['column' => 'vehicle_rear_image', 'label' => 'รูปรถด้านหลัง (เห็นป้ายทะเบียน)'],
        'vehicle_registration' => ['column' => 'vehicle_registration_image', 'label' => 'หน้าเล่มทะเบียนรถ'],
        'vehicle_tax' => ['column' => 'vehicle_tax_image', 'label' => 'ป้ายภาษีรถ (ป้ายวงกลม)'],
        'vehicle_insurance' => ['column' => 'vehicle_insurance_image', 'label' => 'พ.ร.บ. รถ'],
        'profile' => ['column' => 'profile_image', 'label' => 'รูปถ่ายหน้าตรง'],
    ];

    /**
     * เอกสารที่เปลี่ยนหลังอนุมัติแล้วต้องให้แอดมินตรวจซ้ำ
     */
    private const REVIEW_SENSITIVE_TYPES = ['id_card', 'driver_license', 'vehicle_registration', 'vehicle_insurance', 'vehicle_tax', 'vehicle_front', 'vehicle_rear'];

    /**
     * ประเภทยานพาหนะ (value => ชื่อไทย)
     *
     * @var array<string, string>
     */
    public const VEHICLE_TYPES = [
        'motorcycle' => 'มอเตอร์ไซค์',
        'car' => 'รถยนต์',
        'bicycle' => 'จักรยาน',
        'walk' => 'เดินเท้า',
    ];

    /**
     * 🚲 (เจ้าของตัดสิน 2026-12-28) ไม่ใช้เครื่องยนต์ = ไม่ต้องอัปโหลดเอกสารไรเดอร์ และระบบอนุมัติให้เอง
     * (บัตรประชาชนกับใบหน้าตรวจไปแล้วตอน eKYC ซึ่งยังบังคับทุกคน)
     */
    public const NO_DOCUMENT_VEHICLES = ['bicycle', 'walk'];

    /**
     * ประเภทงานที่ไรเดอร์เลือกรับได้ (value => ชื่อไทย) — ว่าง = รับทุกงาน
     *
     * @var array<string, string>
     */
    public const JOB_TYPE_OPTIONS = [
        'delivery' => 'ส่งของทุกประเภท',
        'fresh_market' => 'ส่งของตลาดไทยพร้อม',
        'shop_delivery' => 'ส่งสินค้าร้านค้า',
        'food' => 'ส่งอาหาร',
        'document' => 'ส่งเอกสาร',
        'brand_errand' => 'ฝากซื้อของจากร้านแบรนด์',
    ];

    public function __construct(
        private readonly RiderNotificationService $notifier,
        private readonly VehicleRequestService $vehicleRequests,
    ) {}

    // =====================================================
    // ค้นหา
    // =====================================================

    /**
     * ไรเดอร์ของผู้ใช้ (ไม่รวมที่ถูกลบ)
     */
    public function findForUser(User|int|null $user): ?Rider
    {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $userId) {
            return null;
        }

        return Rider::where('user_id', (int) $userId)->first();
    }

    // =====================================================
    // สมัคร
    // =====================================================

    /**
     * บันทึกเวลาที่ผู้สมัครยินยอม PDPA (riders.pdpa_consent_at) — ใช้ทั้งหน้าเว็บและ API แอป
     *
     * ยังไม่ได้ migrate คอลัมน์ / บันทึกไม่ได้ → ข้ามไปเงียบ ๆ (ใบสมัครต้องไม่ล้มเพราะเรื่องนี้)
     */
    public function recordPdpaConsent(Rider $rider): void
    {
        try {
            if (Schema::hasColumn('riders', 'pdpa_consent_at')) {
                Rider::withTrashed()->whereKey($rider->id)->update(['pdpa_consent_at' => now()]);
            }
        } catch (\Throwable $e) {
            Log::warning('Rider: cannot record PDPA consent', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * สมัครไรเดอร์ / ส่งใบสมัครใหม่หลังถูกปฏิเสธ / แก้ใบสมัครที่รอตรวจ
     *
     * กดซ้ำ (double tap) ปลอดภัย: ชน unique user_id → โหลดแถวเดิมมาอัปเดตแทน ไม่ 500
     *
     * @param  array<string, mixed>  $data  ข้อมูลที่ผ่าน RiderRegistrationRequest::riderData() แล้ว
     * @return array{rider: Rider, outcome: string} outcome = created|reapplied|updated|exists
     */
    public function register(User $user, array $data): array
    {
        $existing = Rider::withTrashed()->where('user_id', $user->id)->first();

        if (! $existing) {
            try {
                $rider = Rider::create(array_merge($data, [
                    'user_id' => $user->id,
                    'status' => 'pending',
                    'availability' => 'offline',
                ]));

                Log::info('Rider: registered', ['rider_id' => $rider->id, 'user_id' => $user->id]);

                $this->afterApplicationSubmitted($rider, 'created');

                return ['rider' => $rider->fresh(), 'outcome' => 'created'];
            } catch (UniqueConstraintViolationException) {
                // กดส่งซ้ำพร้อมกัน → อีกคำขอสร้างไปแล้ว ใช้แถวนั้นต่อ
                $existing = Rider::withTrashed()->where('user_id', $user->id)->first();

                // ไม่ได้ชน user_id → ชน unique เลขบัตร (สมัครเลขเดียวกันพร้อมกันจากอีกบัญชี) — บอกเหตุผลจริง
                if (! $existing) {
                    throw $this->idCardTaken();
                }
            }
        }

        try {
            [$rider, $outcome] = $this->updateExistingApplication($existing, $data);
        } catch (UniqueConstraintViolationException) {
            // คืนใบสมัครที่ถูกลบ / แก้เลขบัตร เป็นเลขที่ไรเดอร์อื่นใช้อยู่ (unique index เลขบัตรที่ยังไม่ถูกลบ)
            throw $this->idCardTaken();
        }

        if ($outcome === 'reapplied') {
            // สมัครใหม่ = ตรวจรถจากใบสมัครอยู่แล้ว คำขอเปลี่ยนรถที่ค้างไว้ใช้ไม่ได้
            $this->vehicleRequests->cancelFor($rider);
            Log::info('Rider: re-applied', ['rider_id' => $rider->id]);
            $this->afterApplicationSubmitted($rider, 'reapplied');
        }

        return ['rider' => $rider->fresh(), 'outcome' => $outcome];
    }

    /** ข้อความเดียวกับ RiderRegistrationRequest (id_card_number.unique) */
    private function idCardTaken(): RiderJobException
    {
        return new RiderJobException('ID_CARD_TAKEN', 'เลขบัตรประชาชนนี้ถูกใช้สมัครไรเดอร์แล้ว', 422);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Rider, 1: string}
     */
    private function updateExistingApplication(Rider $existing, array $data): array
    {
        return DB::transaction(function () use ($existing, $data) {
            /** @var Rider $locked */
            $locked = Rider::withTrashed()->whereKey($existing->id)->lockForUpdate()->firstOrFail();
            if (($locked->trashed() || in_array($locked->status, ['pending', 'rejected', 'inactive'], true))
                && array_intersect(VehicleSpec::gatedChanges(VehicleSpec::fromRider($locked), $data), ['vehicle_type', 'vehicle_plate']) !== []) {
                $data += $this->clearVehicleProofs($locked);
            }

            if ($locked->trashed()) {
                $locked->restore();
                $locked->forceFill(array_merge($data, $this->resetApplicationFields()))->save();

                return [$locked, 'reapplied'];
            }

            return match ($locked->status) {
                'rejected', 'inactive' => (function () use ($locked, $data) {
                    $locked->forceFill(array_merge($data, $this->resetApplicationFields()))->save();

                    return [$locked, 'reapplied'];
                })(),
                'pending' => (function () use ($locked, $data) {
                    $locked->forceFill($data)->save();

                    return [$locked, 'updated'];
                })(),
                default => [$locked, 'exists'],
            };
        });
    }

    /**
     * ค่าที่ต้องล้างเมื่อส่งใบสมัครใหม่
     *
     * @return array<string, mixed>
     */
    private function resetApplicationFields(): array
    {
        return [
            'status' => 'pending',
            'availability' => 'offline',
            'rejection_reason' => null,
            // คง rejected_at/rejected_by ไว้: คนที่แอดมินเคยปฏิเสธ ต้องให้แอดมินตัดสินเอง ไม่อนุมัติอัตโนมัติ
            'approved_at' => null,
            'approved_by' => null,
        ];
    }

    /**
     * แจ้งผู้สมัคร + แอดมินหลังส่งใบสมัคร
     */
    private function afterApplicationSubmitted(Rider $rider, string $outcome): void
    {
        $missing = $this->missingDocuments($rider);
        $auto = $this->autoApproves($rider);

        $this->notifier->notifyUser(
            (int) $rider->user_id,
            'rider_account',
            'ส่งใบสมัครไรเดอร์แล้ว',
            ($missing === []
                ? ($auto ? 'ไม่ต้องอัปโหลดเอกสารเพิ่ม ระบบอนุมัติให้อัตโนมัติ' : 'ทีมงานกำลังตรวจสอบใบสมัครของคุณ จะแจ้งผลให้ทราบโดยเร็ว')
                : 'กรุณาอัปโหลดเอกสารให้ครบ ('.$this->documentLabels($missing).') เพื่อให้ทีมงานตรวจสอบได้')
                .(isset($this->approvalBlockers($rider)['KYC_REQUIRED']) ? ($auto ? ' เมื่อยืนยันตัวตน (KYC) ผ่านแล้ว' : ' และยืนยันตัวตน (KYC) ให้เรียบร้อยก่อนอนุมัติ') : ''),
            ['type' => 'rider_account', 'event' => 'application_'.$outcome, 'screen' => 'rider'],
        );

        $this->notifier->notifyAdmins(
            $outcome === 'reapplied' ? 'ไรเดอร์ส่งใบสมัครใหม่' : 'มีใบสมัครไรเดอร์ใหม่',
            "{$rider->full_name} ({$rider->vehicle_type_text}) ".($missing === [] ? ($auto ? 'ระบบอนุมัติให้อัตโนมัติ' : 'เอกสารครบ รอตรวจ') : 'ยังขาดเอกสาร '.count($missing).' รายการ'),
            ['rider_id' => (int) $rider->id, 'event' => 'rider_application'],
            $this->adminRiderUrl($rider),
        );
    }

    // =====================================================
    // เอกสาร
    // =====================================================

    /**
     * เอกสารที่ต้องมีก่อนอนุมัติ: ใช้รถ = ใบขับขี่ + รูปรถหน้า/หลัง + ทะเบียนรถ + พ.ร.บ. · จักรยาน/เดินเท้า = ไม่ต้องอัปโหลด
     *
     * (เจ้าของสั่ง 2027-01-01) บัตรประชาชนกับรูปถ่ายคู่บัตรใช้ของ KYC ไม่ขอซ้ำ — KYC ต้องผ่านก่อนอนุมัติอยู่แล้ว (approvalBlockers)
     *
     * @return array<int, string>
     */
    public function requiredDocumentTypes(Rider|string|null $riderOrVehicle): array
    {
        $vehicle = $riderOrVehicle instanceof Rider ? $riderOrVehicle->vehicle_type : $riderOrVehicle;

        if (in_array($vehicle, self::NO_DOCUMENT_VEHICLES, true)) {
            return [];
        }

        $required = [];

        if (in_array($vehicle, ['motorcycle', 'car'], true)) {
            $required = ['driver_license', ...VehicleDocuments::PHOTO_TYPES];
            $required[] = $riderOrVehicle instanceof Rider && ! $riderOrVehicle->vehicle_registration_image && VehicleDocuments::valid($riderOrVehicle, 'vehicle_tax')
                ? 'vehicle_tax' : 'vehicle_registration';
            $required[] = 'vehicle_insurance';
        }

        return $required;
    }

    /**
     * อัปโหลดแล้วหรือยัง แยกตามประเภท
     *
     * @return array<string, bool>
     */
    public function documentFlags(Rider $rider): array
    {
        $flags = [];
        foreach (self::DOCUMENT_TYPES as $type => $meta) {
            $flags[$type] = ! empty($rider->getAttribute($meta['column']));
        }

        foreach (array_keys(VehicleDocuments::EXPIRY_COLUMNS) as $type) {
            $flags[$type] = VehicleDocuments::valid($rider, $type);
        }

        return $flags;
    }

    /**
     * เอกสารที่ยังขาด (เฉพาะที่บังคับ)
     *
     * @return array<int, string>
     */
    public function missingDocuments(Rider $rider): array
    {
        $flags = $this->documentFlags($rider);

        return array_values(array_filter(
            $this->requiredDocumentTypes($rider),
            fn (string $type) => ! ($flags[$type] ?? false)
        ));
    }

    public function documentsComplete(Rider $rider): bool
    {
        return $this->missingDocuments($rider) === [];
    }

    /**
     * 🛵 (เจ้าของตัดสิน 2026-12-19 ข้อ 9) เงื่อนไขอนุมัติไรเดอร์นอกจากเอกสาร: ผ่าน eKYC + ยินยอม PDPA
     *
     * ผู้สมัครจากแอปรุ่นเก่า (ไม่ได้ส่ง pdpa_consent) → ส่งใบสมัครอีกครั้งจากหน้าเว็บหรือแอปรุ่นใหม่เพื่อติ๊กยินยอม
     *
     * @return array<string, string> รหัส => ข้อความ (ว่าง = อนุมัติได้)
     */
    public function approvalBlockers(Rider $rider): array
    {
        $blockers = [];

        $user = User::withTrashed()->find($rider->user_id);
        if (! $user || ! $user->isKycVerified()) {
            $blockers['KYC_REQUIRED'] = 'ผู้สมัครยังไม่ผ่านการยืนยันตัวตน (KYC)';
        }

        if (Schema::hasColumn('riders', 'pdpa_consent_at')
            && Rider::withTrashed()->whereKey($rider->id)->value('pdpa_consent_at') === null) {
            $blockers['PDPA_REQUIRED'] = 'ผู้สมัครยังไม่ได้ยินยอม PDPA (ให้ส่งใบสมัครอีกครั้งจากหน้าเว็บหรือแอปรุ่นใหม่)';
        }

        return $blockers;
    }

    /**
     * ใบสมัครนี้ระบบอนุมัติให้เองได้ไหม (ยังไม่นับ KYC/PDPA ที่ผู้สมัครต้องทำเอง)
     *
     * คนที่แอดมินเคยปฏิเสธ หรือเคยถูกระงับ ต้องให้แอดมินตัดสินเสมอ
     */
    public function autoApproves(Rider $rider): bool
    {
        return $rider->status === 'pending'
            && in_array($rider->vehicle_type, self::NO_DOCUMENT_VEHICLES, true)
            && $rider->rejected_at === null
            && $rider->suspended_at === null;
    }

    /**
     * 🚲 อนุมัติใบสมัครจักรยาน/เดินเท้าอัตโนมัติเมื่อผ่าน KYC และยินยอม PDPA แล้ว — เงื่อนไขไม่ครบ = ไม่ทำอะไร (เรียกซ้ำได้)
     *
     * @return Rider ข้อมูลล่าสุดของไรเดอร์
     */
    public function autoApprove(Rider $rider): Rider
    {
        if (! $this->autoApproves($rider)) {
            return $rider;
        }

        $approved = DB::transaction(function () use ($rider) {
            // ล็อกแล้วตรวจซ้ำ: แอดมินอาจเพิ่งกดปฏิเสธ หรือผู้สมัครเพิ่งเปลี่ยนเป็นมอเตอร์ไซค์
            $locked = Rider::whereKey($rider->id)->lockForUpdate()->first();
            if (! $locked || ! $this->autoApproves($locked) || $locked->user?->blocked_at || $this->approvalBlockers($locked) !== []) {
                return false;
            }

            $locked->approve(null);

            return true;
        });

        if ($approved) {
            Log::info('Rider: auto approved', ['rider_id' => $rider->id, 'vehicle_type' => $rider->vehicle_type]);
        }

        return $rider->fresh() ?? $rider;
    }

    /**
     * รายการเอกสารสำหรับแสดงผล
     *
     * @param  callable(Rider, string): ?string|null  $urlFor  สร้างลิงก์เปิดไฟล์ (ตามช่องทาง) — null = ไม่ใส่ลิงก์
     * @return array<int, array{type: string, label: string, uploaded: bool, required: bool, url: ?string}>
     */
    public function documentList(Rider $rider, ?callable $urlFor = null): array
    {
        $required = $this->requiredDocumentTypes($rider);
        $flags = $this->documentFlags($rider);
        $list = [];

        foreach (self::DOCUMENT_TYPES as $type => $meta) {
            // บัตรประชาชนใช้ของ KYC → แสดงเฉพาะไฟล์ที่เคยส่งไว้
            if ($type === 'id_card' && ! $rider->getAttribute($meta['column'])) {
                continue;
            }

            $list[] = [
                'type' => $type,
                'label' => $meta['label'],
                'uploaded' => $flags[$type],
                'required' => in_array($type, $required, true),
                'url' => ($rider->getAttribute($meta['column']) && $urlFor) ? $urlFor($rider, $type) : null,
                'expires_at' => VehicleDocuments::expiresAt($rider, $type),
            ];
        }

        return $list;
    }

    /**
     * ชื่อไทยของเอกสารหลายรายการ คั่นด้วยจุลภาค
     *
     * @param  array<int, string>  $types
     */
    public function documentLabels(array $types): string
    {
        return implode(', ', array_map(fn ($t) => $t === 'vehicle_registration' ? 'หน้าเล่มทะเบียนรถหรือป้ายภาษีที่ยังใช้ได้' : (self::DOCUMENT_TYPES[$t]['label'] ?? $t), $types));
    }

    /**
     * บันทึกเอกสาร 1 รายการ (ทับไฟล์เดิม) บน private disk
     *
     * - ไรเดอร์ที่อนุมัติแล้วเปลี่ยนเอกสารสำคัญ → ตั้ง documents_changed_at + แจ้งแอดมินตรวจซ้ำ
     * - มีคำขอเปลี่ยนรถรออนุมัติ → ทะเบียนรถ/ใบขับขี่แนบกับคำขอ ไม่ทับของคันที่ใช้อยู่ และยังรับงานต่อได้
     * - ใบสมัครที่รอตรวจ เอกสารครบเป็นครั้งแรก → แจ้งแอดมินว่าพร้อมตรวจ
     *
     * @throws RiderJobException INVALID_DOCUMENT_TYPE|UPLOAD_FAILED
     */
    public function storeDocument(Rider $rider, string $type, UploadedFile $file, ?string $expiresAt = null, ?string $target = null): Rider
    {
        $meta = self::DOCUMENT_TYPES[$type] ?? null;
        if (! $meta) {
            throw new RiderJobException('INVALID_DOCUMENT_TYPE', 'ประเภทเอกสารไม่ถูกต้อง', 422);
        }

        if (! $file->isValid() || ! str_starts_with((string) $file->getMimeType(), 'image/')) {
            throw new RiderJobException('UPLOAD_FAILED', 'ไฟล์รูปไม่ถูกต้อง กรุณาเลือกรูปใหม่', 422);
        }

        VehicleDocuments::proof($type, '', $expiresAt);
        $path = $file->store("riders/{$rider->id}/{$type}", self::DOCUMENT_DISK);
        if (! $path) {
            Log::error('Rider: cannot store document', ['rider_id' => $rider->id, 'type' => $type]);
            throw new RiderJobException('UPLOAD_FAILED', 'บันทึกไฟล์ไม่สำเร็จ กรุณาลองใหม่', 500);
        }

        // 🛵 (2026-12-28) เอกสารของรถคันใหม่ → เก็บไว้กับคำขอจนกว่าแอดมินอนุมัติ
        if ($target !== 'current' && ($request = $this->pendingVehicleRequestFor($rider, $type))) {
            try {
                $attached = $this->vehicleRequests->attach($request, $rider, $type, $path, $expiresAt);
            } catch (\Throwable $e) {
                $this->deleteDocumentFile($path);
                throw $e;
            }

            if ($attached) {
                Log::info('Rider: document attached to vehicle request', ['rider_id' => $rider->id, 'type' => $type]);

                return $rider->fresh();
            }
        }

        if (($request ?? null) || $target === 'pending') {
            $this->deleteDocumentFile($path);
            throw new RiderJobException('REQUEST_NOT_PENDING', 'คำขอเปลี่ยนรถเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง', 409);
        }

        try {
            [$rider, $oldPath, $wasComplete, $needsReview] = DB::transaction(function () use ($rider, $type, $meta, $path, $expiresAt) {
                $locked = Rider::whereKey($rider->id)->lockForUpdate()->firstOrFail();
                if (isset(RiderVehicleRequest::DOCUMENT_COLUMNS[$type])
                    && array_intersect(VehicleSpec::gatedChanges(VehicleSpec::fromRider($rider), VehicleSpec::fromRider($locked)), ['vehicle_type', 'vehicle_plate']) !== []) {
                    throw new RiderJobException('VEHICLE_CHANGED', 'ยานพาหนะที่ใช้อยู่เปลี่ยนแล้ว กรุณาโหลดหน้าใหม่ก่อนอัปโหลดเอกสาร', 409);
                }

                $old = $locked->getAttribute($meta['column']);
                $complete = $this->documentsComplete($locked);
                $review = $this->wasEverApproved($locked) && in_array($type, self::REVIEW_SENSITIVE_TYPES, true);
                $proof = VehicleDocuments::proof($type, $path, $expiresAt);
                if ($review) {
                    $proof['documents_changed_at'] = now();
                    // ส่ง พ.ร.บ./ป้ายภาษี/รูปรถระหว่างผ่อนผัน = เข้าคิวตรวจแต่ยังรับงานได้ · เปลี่ยนเอกสารอื่น = หมดสิทธิ์ผ่อนผัน ต้องรอตรวจก่อน
                    if (! $locked->inDocumentsGrace() || ! in_array($type, VehicleDocuments::GRACE_TYPES, true)) {
                        $proof['documents_grace_until'] = null;
                        if ($locked->availability === 'online') {
                            $proof['availability'] = 'offline';
                        }
                    }
                }
                $locked->forceFill($proof)->save();

                return [$locked, $old, $complete, $review];
            });
        } catch (\Throwable $e) {
            $this->deleteDocumentFile($path);
            throw $e;
        }

        if ($oldPath && $oldPath !== $path) {
            $this->deleteDocumentFile($oldPath);
        }

        Log::info('Rider: document uploaded', ['rider_id' => $rider->id, 'type' => $type, 'needs_review' => $needsReview]);

        if ($needsReview) {
            $this->notifier->notifyAdmins(
                'ไรเดอร์เปลี่ยนเอกสาร ต้องตรวจซ้ำ',
                "{$rider->full_name} อัปโหลด{$meta['label']}ใหม่หลังได้รับอนุมัติแล้ว",
                ['rider_id' => (int) $rider->id, 'event' => 'rider_document_changed', 'document' => $type],
                $this->adminRiderUrl($rider),
            );
        } elseif ($rider->status === 'pending' && ! $wasComplete && $this->documentsComplete($rider)) {
            $this->notifier->notifyAdmins(
                'ไรเดอร์ส่งเอกสารครบแล้ว',
                "{$rider->full_name} อัปโหลดเอกสารครบ พร้อมให้ตรวจอนุมัติ",
                ['rider_id' => (int) $rider->id, 'event' => 'rider_documents_complete'],
                $this->adminRiderUrl($rider),
            );
        }

        return $rider->fresh();
    }

    /**
     * ส่งไฟล์เอกสารออกไป (ผู้เรียกต้องตรวจสิทธิ์ก่อนเสมอ)
     *
     * อ่านจาก private disk ก่อน แล้วค่อยลอง public disk (ไฟล์เก่าจากหน้าเว็บเดิม)
     * ตอบแบบห้าม cache + ห้ามเดาชนิดไฟล์
     */
    public function documentResponse(Rider $rider, string $type): StreamedResponse
    {
        $meta = self::DOCUMENT_TYPES[$type] ?? null;

        return $this->streamDocument($meta ? $rider->getAttribute($meta['column']) : null, "rider-{$rider->id}-{$type}");
    }

    /**
     * เอกสารของรถคันใหม่ที่แนบกับคำขอ (ผู้เรียกต้องตรวจสิทธิ์ก่อนเสมอ)
     */
    public function vehicleRequestDocumentResponse(RiderVehicleRequest $request, string $type): StreamedResponse
    {
        $column = RiderVehicleRequest::DOCUMENT_COLUMNS[$type] ?? null;

        return $this->streamDocument($column ? $request->getAttribute($column) : null, "vehicle-request-{$request->id}-{$type}");
    }

    private function streamDocument(?string $path, string $name): StreamedResponse
    {
        if (! $path || str_contains($path, '..')) {
            abort(404, 'ไม่พบเอกสาร');
        }

        foreach ([self::DOCUMENT_DISK, 'public'] as $disk) {
            $storage = Storage::disk($disk);

            if ($storage->exists($path)) {
                $extension = pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg';

                return $storage->response($path, "{$name}.{$extension}", [
                    'Cache-Control' => 'private, no-store, max-age=0',
                    'X-Content-Type-Options' => 'nosniff',
                    'Content-Security-Policy' => "default-src 'none'",
                ], 'inline');
            }
        }

        abort(404, 'ไม่พบไฟล์เอกสาร');
    }

    /**
     * ลบไฟล์เอกสาร (ทั้ง private และ public เผื่อไฟล์เก่า) — ลบไม่ได้ไม่ถือว่าพัง
     */
    private function deleteDocumentFile(?string $path): void
    {
        if (! $path) {
            return;
        }

        foreach ([self::DOCUMENT_DISK, 'public'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    Storage::disk($disk)->delete($path);
                }
            } catch (\Throwable) {
                // ไฟล์กำพร้าไม่กระทบข้อมูล
            }
        }
    }

    // =====================================================
    // โปรไฟล์ / ยานพาหนะ / ความชอบงาน
    // =====================================================

    /**
     * กฎตรวจข้อมูลโปรไฟล์ไรเดอร์ (ใช้ทั้งแอป PUT /rider/profile และเว็บ user.rider.settings.update)
     *
     * @param  array<string, mixed>  $input  ค่าที่ส่งมา (กฎข้อมูลเครื่องยนต์ขึ้นกับประเภทรถ)
     * @return array<string, mixed>
     */
    public static function profileRules(array $input = []): array
    {
        return array_merge([
            'phone' => ['required', 'string', 'regex:/^0\d{8,9}$/'],
            'vehicle_type' => ['required', \Illuminate\Validation\Rule::in(array_keys(self::VEHICLE_TYPES))],
            'vehicle_plate' => ['nullable', 'required_if:vehicle_type,motorcycle,car', 'string', 'max:20'],
            'vehicle_brand' => ['nullable', 'string', 'max:100'],
            'vehicle_color' => ['nullable', 'string', 'max:50'],
            'preferred_radius_km' => ['nullable', 'numeric', 'between:1,50'],
            'preferred_min_fee' => ['nullable', 'numeric', 'between:0,1000'],
            'preferred_job_types' => ['nullable', 'array'],
            'preferred_job_types.*' => [\Illuminate\Validation\Rule::in(array_keys(self::JOB_TYPE_OPTIONS))],
            // ไรเดอร์รอบ 2 (social): แสดงบนแผนที่ "ไรเดอร์ใกล้ฉัน" (ตำแหน่งเบลอ) — ไม่ส่ง = ค่าเดิม
            'show_on_nearby' => ['nullable', 'boolean'],
        ], VehicleSpec::rules($input));
    }

    /**
     * ข้อความภาษาไทยเฉพาะของฟอร์มโปรไฟล์
     *
     * @return array<string, string>
     */
    public static function profileMessages(): array
    {
        return [
            'phone.regex' => 'เบอร์โทรศัพท์ไม่ถูกต้อง (ตัวเลข 9-10 หลัก ขึ้นต้นด้วย 0)',
            'vehicle_plate.required_if' => 'กรุณากรอกทะเบียนรถ',
            'preferred_job_types.*.in' => 'ประเภทงานที่เลือกไม่ถูกต้อง',
        ] + VehicleSpec::messages();
    }

    /**
     * บันทึกโปรไฟล์ + ความชอบงาน (ข้อมูลต้องผ่าน profileRules() แล้ว)
     *
     * เปลี่ยนรถ (ประเภท ทะเบียน เครื่องยนต์ ซีซี เชื้อเพลิง):
     *   - ไรเดอร์ที่อนุมัติแล้ว → ส่งเป็นคำขอให้แอดมินอนุมัติ ระหว่างนี้ใช้คันเดิมรับงานต่อได้ (เจ้าของตัดสิน 2026-12-28)
     *   - เปลี่ยนเป็นจักรยาน/เดินเท้า → ระบบอนุมัติคำขอให้ทันที (มีงานค้าง = หลังส่งงานเสร็จ)
     *   - ใบสมัครที่ยังไม่อนุมัติ → บันทึกทันที (แอดมินตรวจพร้อมใบสมัคร)
     * ยี่ห้อ/สีอย่างเดียว เบอร์โทร และความชอบงาน บันทึกทันทีเสมอ
     *
     * @param  array<string, mixed>  $data
     * @return array{rider: Rider, vehicle_changed: bool, vehicle_requested: bool, vehicle_approved: bool, missing: array<int, string>}
     */
    public function updateProfile(Rider $rider, array $data): array
    {
        $vehicle = VehicleSpec::normalize($data, $rider);
        $changes = VehicleSpec::gatedChanges(VehicleSpec::fromRider($rider), $vehicle);
        $requested = $changes !== [] && $this->wasEverApproved($rider);

        $rider->forceFill([
            'phone' => preg_replace('/[\s\-().]+/', '', (string) ($data['phone'] ?? $rider->phone)),
            'preferred_job_types' => array_values(array_unique(array_filter((array) ($data['preferred_job_types'] ?? []), 'is_string'))) ?: null,
            'preferred_radius_km' => isset($data['preferred_radius_km']) && $data['preferred_radius_km'] !== '' ? round((float) $data['preferred_radius_km'], 2) : null,
            'preferred_min_fee' => isset($data['preferred_min_fee']) && $data['preferred_min_fee'] !== '' ? round((float) $data['preferred_min_fee'], 2) : null,
        ]);

        if (isset($data['show_on_nearby'])) { // ไรเดอร์รอบ 2 (social)
            $rider->forceFill(['show_on_nearby' => filter_var($data['show_on_nearby'], FILTER_VALIDATE_BOOLEAN)]);
        }

        DB::transaction(function () use ($rider, $requested, $changes, $vehicle) {
            if (! $requested) {
                if (array_intersect($changes, ['vehicle_type', 'vehicle_plate']) !== []) {
                    $vehicle += $this->clearVehicleProofs($rider);
                }
                $rider->forceFill($vehicle);
            }
            $rider->save();
        });
        $rider->refresh();

        if ($requested) {
            $request = $this->vehicleRequests->submit($rider, $vehicle);
        } else {
            $rider = $this->autoApprove($rider);
        }

        // ระบบอนุมัติคำขอให้ทันที → รถใหม่มีผลแล้ว ไม่มีคำขอค้าง
        $approved = $requested && ! $request->isPending();
        if ($approved) {
            $rider->refresh();
            $requested = false;
        }

        return [
            'rider' => $rider,
            'vehicle_approved' => $approved,
            'vehicle_changed' => ! $requested && in_array('vehicle_type', $changes, true),
            'vehicle_requested' => $requested,
            // บันทึกอย่างอื่น แต่คำขอเปลี่ยนรถเดิมยังรออยู่
            'vehicle_waiting' => ! $requested && $this->vehicleRequests->pendingFor($rider) !== null,
            'missing' => $requested
                ? $this->vehicleRequests->missingDocuments($request, $rider)
                : $this->missingDocuments($rider),
        ];
    }

    /**
     * ข้อความหลังบันทึกโปรไฟล์ (ใช้ร่วมกันเว็บ/แอป)
     *
     * @param  array{rider: Rider, vehicle_changed: bool, vehicle_requested: bool, vehicle_approved?: bool, vehicle_waiting?: bool, missing: array<int, string>}  $result
     */
    public function profileSavedMessage(array $result, string $default): string
    {
        if ($result['vehicle_approved'] ?? false) {
            return "เปลี่ยนเป็น{$result['rider']->vehicle_type_text}แล้ว ไม่ต้องใช้เอกสารเพิ่ม";
        }

        if ($result['vehicle_requested']) {
            return $result['missing'] === []
                ? 'ส่งคำขอเปลี่ยนรถแล้ว รอแอดมินอนุมัติ ระหว่างนี้ใช้คันเดิมรับงานต่อได้'
                : 'ส่งคำขอเปลี่ยนรถแล้ว กรุณาอัปโหลด'.$this->documentLabels($result['missing']).'ของรถคันใหม่ ระหว่างนี้ใช้คันเดิมรับงานต่อได้';
        }

        if ($result['vehicle_waiting'] ?? false) {
            return $default.' — คำขอเปลี่ยนรถยังรอแอดมินอนุมัติ ถ้าไม่เปลี่ยนแล้วให้กดยกเลิกคำขอ';
        }

        return $result['vehicle_changed'] && $result['missing'] !== []
            ? $default.' — กรุณาอัปโหลด'.$this->documentLabels($result['missing']).'เพิ่มเติม'
            : $default;
    }

    /** คำขอเปลี่ยนรถที่รออยู่ ถ้าเอกสารประเภทนี้เป็นของรถ */
    private function pendingVehicleRequestFor(Rider $rider, string $type): ?RiderVehicleRequest
    {
        return isset(RiderVehicleRequest::DOCUMENT_COLUMNS[$type]) && $this->wasEverApproved($rider)
            ? $this->vehicleRequests->pendingFor($rider)
            : null;
    }

    /** @return array<string, null> */
    private function clearVehicleProofs(Rider $rider): array
    {
        $fields = ['vehicle_registration_image', 'vehicle_tax_image', 'vehicle_insurance_image', 'vehicle_front_image', 'vehicle_rear_image'];
        $paths = array_map(fn (string $field) => $rider->getAttribute($field), $fields);
        DB::afterCommit(function () use ($paths) {
            foreach ($paths as $path) {
                $this->deleteDocumentFile($path);
            }
        });

        return array_fill_keys([...$fields, ...VehicleDocuments::EXPIRY_COLUMNS], null);
    }

    /**
     * ไรเดอร์รอบ 2 (social): เปิด/ปิดการแสดงตัวบนแผนที่ "ไรเดอร์ใกล้ฉัน" ของผู้ซื้อ (ตำแหน่งเบลอเสมอ)
     */
    public function setShowOnNearby(Rider $rider, bool $show): Rider
    {
        $rider->forceFill(['show_on_nearby' => $show])->save();

        return $rider->fresh();
    }

    // =====================================================
    // สิทธิ์ในเครื่อง / ความยินยอม / เปิด-ปิดรับงาน
    // =====================================================

    /**
     * บันทึกสิทธิ์ที่ผู้ใช้อนุญาตในเครื่อง + ความยินยอมแชร์ตำแหน่งให้ลูกค้าระหว่างงาน
     *
     * gps = true เมื่ออนุญาตตำแหน่ง "ขณะใช้แอป" ก็พอ (ไม่บังคับ "ตลอดเวลา" — audit PLAY-14)
     *
     * @param  array<string, mixed>  $input  gps?, camera?, microphone?, notification?, location_consent?
     *
     * @throws RiderJobException HAS_ACTIVE_JOB เมื่อถอนความยินยอมระหว่างมีงาน
     */
    public function updatePermissions(Rider $rider, array $input): Rider
    {
        $permissions = [];
        foreach (['gps', 'camera', 'microphone', 'notification'] as $key) {
            if (array_key_exists($key, $input) && $input[$key] !== null) {
                $permissions[$key] = filter_var($input[$key], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if ($permissions !== []) {
            $rider->grantPermissions($permissions);
        }

        if (array_key_exists('location_consent', $input) && $input['location_consent'] !== null) {
            if (filter_var($input['location_consent'], FILTER_VALIDATE_BOOLEAN)) {
                $rider->grantLocationConsent();
            } elseif ($rider->share_location_consent_at !== null) {
                if ($active = $rider->activeJob()) {
                    throw RiderJobException::hasActiveJob((int) $active->id);
                }
                $rider->forceFill(['share_location_consent_at' => null])->save();
            }
        }

        return $rider->fresh();
    }

    /**
     * เปิด/ปิดรับงาน
     *
     * เปิดรับงานได้เมื่อ: อนุญาตตำแหน่งในเครื่องแล้ว (ขณะใช้แอปก็พอ) หรือเพิ่งส่งพิกัดเข้ามา
     * — แอปรุ่นเก่าส่ง gps=false เมื่อไม่ได้ "อนุญาตตลอดเวลา" แต่ถ้าพิกัดยังเข้ามาแปลว่า GPS ใช้งานได้
     *
     * @throws RiderJobException GPS_REQUIRED|HAS_ACTIVE_JOB|NOT_ELIGIBLE|INVALID_AVAILABILITY
     */
    public function setAvailability(Rider $rider, string $availability): Rider
    {
        if ($availability === 'online') {
            // ลำดับเหตุผลให้ตรงกับสิ่งที่ไรเดอร์ต้องแก้ก่อน: งานค้าง → สถานะบัญชี → GPS
            if ($active = $rider->activeJob()) {
                throw RiderJobException::hasActiveJob((int) $active->id);
            }

            if ($reason = $rider->onlineBlockReason()) {
                // ยังไม่ยืนยันตัวตน → 422 KYC_REQUIRED (รูปแบบเดียวกับ middleware) · นอกนั้น 403 NOT_ELIGIBLE
                throw RiderJobException::fromBlockReason($reason, $rider);
            }
        }

        if ($availability === 'online' && ! $rider->gps_permission_granted && ! $rider->hasFreshLocation()) {
            throw new RiderJobException(
                'GPS_REQUIRED',
                'กรุณาอนุญาตให้แอปเข้าถึงตำแหน่ง (เลือก "ขณะใช้แอป" ก็ได้) แล้วลองเปิดรับงานอีกครั้ง',
                403,
                ['require_permission' => 'gps']
            );
        }

        // 📍 (2026-12-23) เครื่องส่งได้แต่ตำแหน่งโดยประมาณ (คลาดเคลื่อนเกิน 1 กม.) → ร้านเห็นระยะผิด สแกนหน้าร้านไม่ผ่าน
        //    มีพิกัดแม่นที่ยังสดอยู่ = เปิดได้ตามปกติ · แอปที่ไม่ส่ง accuracy มา ไม่เข้าเงื่อนไขนี้
        if ($availability === 'online' && ! $rider->hasFreshLocation() && RiderGpsTrackingService::sendsCoarseLocation($rider)) {
            throw new RiderJobException(
                'LOCATION_NOT_PRECISE',
                'แอปได้ตำแหน่งแบบคร่าว ๆ เท่านั้น กรุณาเปิด "ตำแหน่งที่แม่นยำ" ให้แอปในตั้งค่าเครื่อง แล้วกดเปิดรับงานอีกครั้ง',
                422,
                ['require_permission' => 'precise_location']
            );
        }

        $rider->setAvailability($availability);

        Log::info('Rider: availability changed', ['rider_id' => $rider->id, 'availability' => $availability]);

        return $rider->fresh();
    }

    // =====================================================
    // ข้อมูลสถานะไรเดอร์ (ชุดเดียวทุกช่องทาง)
    // =====================================================

    /**
     * ข้อมูลไรเดอร์สำหรับ /rider/status และหน้าเว็บ (ตัวเลขเป็น number เสมอ)
     *
     * @param  callable(Rider, string): ?string|null  $documentUrl  ลิงก์เปิดเอกสารของตัวเอง (ตามช่องทาง)
     * @return array<string, mixed>
     */
    public function statusPayload(Rider $rider, ?callable $documentUrl = null): array
    {
        $rider->loadMissing('user');
        $user = $rider->user;

        $onlineBlock = $rider->onlineBlockReason();
        $acceptBlock = $rider->acceptBlockReason();
        $activeJob = $rider->activeJob();
        $missing = $this->missingDocuments($rider);
        $walletBalance = $rider->walletBalance();
        $documentsChangedAt = $rider->getAttribute('documents_changed_at');

        return [
            'id' => (int) $rider->id,
            'status' => (string) $rider->status,
            'status_text' => $rider->status_text,
            'availability' => (string) $rider->availability,
            'availability_text' => $rider->availability_text,
            'rejection_reason' => $rider->status === 'rejected' ? $rider->rejection_reason : null,
            'suspension_reason' => $rider->status === 'suspended' ? $rider->suspension_reason : null,
            'can_reapply' => in_array($rider->status, ['rejected', 'inactive'], true),
            'full_name' => (string) $rider->full_name,
            'phone' => (string) $rider->phone,
            'id_card_number_masked' => $this->maskIdCard($rider->id_card_number),
            'birth_date' => $rider->birth_date?->toDateString(),
            'address' => $rider->address,
            'province' => $rider->province,
            'district' => $rider->district,
            'vehicle_type' => $rider->vehicle_type,
            'vehicle_symbol' => $rider->vehicle_symbol,
            'vehicle_type_text' => $rider->vehicle_type_text,
            'vehicle_plate' => $rider->vehicle_plate,
            'vehicle_brand' => $rider->vehicle_brand,
            'vehicle_color' => $rider->vehicle_color,
            'vehicle_engine_type' => $rider->vehicle_engine_type,
            'vehicle_engine_cc' => $rider->vehicle_engine_cc,
            'vehicle_motor_kw' => $rider->vehicle_motor_kw,
            'vehicle_fuel_type' => $rider->vehicle_fuel_type,
            'vehicle_engine_text' => VehicleSpec::engineText(VehicleSpec::fromRider($rider)),
            // 🛵 (2026-12-28) false = ยังไม่กรอกเครื่องยนต์/เชื้อเพลิง · vehicle_request = คำขอเปลี่ยนรถที่รออยู่หรือเพิ่งไม่ผ่าน
            'vehicle_specs_complete' => VehicleSpec::isComplete(VehicleSpec::fromRider($rider)),
            'vehicle_request' => $this->vehicleRequests->payload($rider),
            // ความชอบงาน — แอปต้องส่งกลับครบทุกครั้งที่ PUT /rider/profile (ไม่ส่ง = ล้างค่า เหมือนฟอร์มเว็บ)
            'preferred_job_types' => array_values(array_filter((array) ($rider->preferred_job_types ?? []), 'is_string')),
            'preferred_radius_km' => $rider->preferred_radius_km !== null ? (float) $rider->preferred_radius_km : null,
            'preferred_min_fee' => $rider->preferred_min_fee !== null ? (float) $rider->preferred_min_fee : null,
            'rider_type' => $rider->rider_type,
            'rating' => round((float) $rider->rating, 2),
            'rating_count' => (int) $rider->rating_count,
            // ไรเดอร์รอบ 2 (social): หัวใจรวมจากผู้ซื้อ + แสดงบนแผนที่ไรเดอร์ใกล้ฉันหรือไม่
            'hearts_count' => (int) $rider->hearts_count,
            'show_on_nearby' => $rider->show_on_nearby === null ? true : (bool) $rider->show_on_nearby,
            'total_jobs' => (int) $rider->total_jobs,
            'completed_jobs' => (int) $rider->completed_jobs,
            'cancelled_jobs' => (int) $rider->cancelled_jobs,
            'completion_rate' => (float) $rider->completion_rate,
            'total_earnings' => round((float) $rider->total_earnings, 2),
            'wallet_balance' => $walletBalance,
            // วงเงิน COD ที่ใช้รับงานใหม่ได้ = ยอดวอลเลต − ยอดที่ติดภาระนำส่งเงิน COD ของงานก่อน
            'cod_credit_available' => round(max(0.0, $walletBalance - RiderJob::codReserveForUser((int) $rider->user_id)), 2),
            'documents' => $this->documentFlags($rider),
            'documents_required' => $this->requiredDocumentTypes($rider),
            'documents_missing' => $missing,
            'documents_complete' => $missing === [],
            'documents_pending_review' => $documentsChangedAt !== null,
            'documents_grace_until' => $rider->inDocumentsGrace() ? $rider->documents_grace_until->toIso8601String() : null,
            'work_blocked_until' => $rider->isWorkBlocked() ? $rider->work_blocked_until->toIso8601String() : null,
            'document_urls' => $documentUrl
                ? collect($this->documentList($rider, $documentUrl))->mapWithKeys(fn ($d) => [$d['type'] => $d['url']])->all()
                : null,
            'permissions' => [
                'gps' => (bool) $rider->gps_permission_granted,
                'camera' => (bool) $rider->camera_permission_granted,
                'microphone' => (bool) $rider->microphone_permission_granted,
                'notification' => (bool) $rider->notification_permission_granted,
                'location_consent' => $rider->share_location_consent_at !== null,
            ],
            'location_consent_at' => $rider->share_location_consent_at?->toIso8601String(),
            'last_location' => ($rider->last_latitude !== null && $rider->last_longitude !== null) ? [
                'latitude' => (float) $rider->last_latitude,
                'longitude' => (float) $rider->last_longitude,
                'updated_at' => $rider->last_location_update?->toIso8601String(),
                'is_fresh' => $rider->hasFreshLocation(),
            ] : null,
            'can_go_online' => $onlineBlock === null && $activeJob === null,
            'online_block_reason' => $onlineBlock,
            // สิ่งที่ผู้สมัครต้องทำเองก่อนทีมงานอนุมัติได้ (นอกจากเอกสาร): KYC_REQUIRED | PDPA_REQUIRED · [] = ไม่มีอะไรค้าง (2026-12-22)
            'approval_blockers' => $rider->status === 'pending' ? array_keys($this->approvalBlockers($rider)) : [],
            'can_accept_jobs' => $acceptBlock === null,
            'block_reason' => $acceptBlock,
            'active_job_id' => $activeJob ? (int) $activeJob->id : null,
            // amount = ยอดที่เก็บได้แล้ว (จ่ายก้อนเดียว = เต็ม / ผ่อน = สะสมถึงตอนนี้) · target/remaining/installment เพิ่ม 2026-12-17
            'deposit' => array_merge([
                'required' => app(DeliveryFeeCalculator::class)->boolSetting('rider.require_deposit'),
                'status' => $rider->deposit_status,
                'status_text' => $rider->deposit_status_text,
                'amount' => round((float) $rider->deposit_amount, 2),
            ], app(RiderDepositService::class)->summary($rider)),
            'kyc' => [
                'status' => $user?->kyc_status ?? 'not_submitted',
                'verified' => $user ? $user->isKycVerified() : false,
                // ถอนรายได้ต้องยืนยันตัวตน (KYC) ก่อน — ให้แอป/เว็บโชว์ปุ่มพาไปทำ KYC (audit CC-24)
                'required_for_withdrawal' => true,
            ],
            'approved_at' => $rider->approved_at?->toIso8601String(),
            'created_at' => $rider->created_at?->toIso8601String(),
        ];
    }

    /**
     * เลขบัตรแบบปิดบัง เช่น 1-10xx-xxxxx-83-1 → แสดงแค่ 3 ตัวหน้า 3 ตัวท้าย
     */
    public function maskIdCard(?string $idCard): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $idCard) ?? '';

        if (strlen($digits) < 6) {
            return $digits === '' ? null : str_repeat('x', strlen($digits));
        }

        return substr($digits, 0, 3).str_repeat('x', strlen($digits) - 6).substr($digits, -3);
    }

    /**
     * เอกสารถูกเปลี่ยนหลังอนุมัติเมื่อไร (null = ไม่มีรอตรวจ)
     */
    public function documentsChangedAt(Rider $rider): ?Carbon
    {
        $value = $rider->getAttribute('documents_changed_at');

        return $value ? Carbon::parse($value) : null;
    }

    /**
     * ลิงก์หน้าไรเดอร์ในหลังบ้าน (ไม่พังถ้า route ยังไม่ถูกโหลด เช่นในคิว)
     */
    private function adminRiderUrl(Rider $rider): ?string
    {
        try {
            return route('admin.riders.show', $rider->id);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * ไรเดอร์เคยผ่านการอนุมัติแล้วหรือไม่ (รวมที่ถูกระงับอยู่)
     *
     * 🔒 เดิมเช็คแค่ status === 'approved' → ไรเดอร์ที่ถูกระงับเปลี่ยนบัตร/ยานพาหนะได้โดยไม่ถูกตรวจ
     *    แล้ว Rider::unsuspend() เปิดออนไลน์ทั้งที่เอกสารใหม่ยังไม่ผ่านการตรวจ
     */
    private function wasEverApproved(Rider $rider): bool
    {
        return $rider->status === 'approved'
            || ($rider->status === 'suspended' && $rider->approved_at !== null);
    }
}
