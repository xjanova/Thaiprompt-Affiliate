<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\GpSplitService;
use App\Services\KeymanZoneReport;
use App\Services\ZoneComplaintService;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use App\Support\SafeLog;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * 🗺️ แผนที่เขตผู้จัดการ สำหรับแอปมือถือ (เจ้าของสั่ง 2026-12-22: "ทำใหม่บนแอพ ไม่ใช่ส่งไปหน้าเว็บ")
 *
 * ทำงานเหมือนหน้าเว็บ /user/zone-map ทุกอย่าง (ใช้ ZoneMapService ตัวเดียวกัน) แต่ตอบรูปแบบของแอป
 *   {success, message, data} / {success:false, code, message}
 *
 * สิทธิ์ (ตรงกับเว็บ):
 * - ผู้จัดการเขต (แอดมินกำหนด หรือเปิดให้ทุกคน) = ลงทะเบียน จอง/ยกเลิกอำเภอ ปักหมุดออฟฟิศ
 * - คนอื่น = เห็นเฉพาะเขตที่อยู่ตอนนี้และเขตรอบ ๆ (nearby) แชทและร้องเรียนได้ (2026-12-25) · คำสั่งจัดการ → 403 NOT_ZONE_MANAGER
 *   แอปรุ่นก่อนหน้ายังเปิดแผนที่ทั้งประเทศ: รู้ว่าเขตไหนมีผู้ดูแล แต่เห็นชื่อเฉพาะเขตใกล้ที่อยู่ของตัวเอง (maskPayload)
 *
 * แผนที่ (TopoJSON) แอปโหลดจากไฟล์สาธารณะ /data/thailand-zones.topo.json ตัวเดียวกับเว็บ
 */
class ZoneMapApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * ข้อมูลทั้งหมดของแผนที่ (ผู้จัดการ + การจอง + สิทธิ์ของฉัน)
     */
    public function data(Request $request, KeymanZoneReport $report, GpSplitService $gpSplit, ZoneNearbyService $nearby): JsonResponse
    {
        $user = $request->user();
        $payload = $nearby->maskPayload($user, $this->zones->mapPayload($user));
        // ส่วนแบ่งจากออเดอร์ในเขตของฉันเดือนนี้ (เฉพาะคนที่จองเขตได้)
        if ($payload['me']['keyman']) {
            $percent = (float) $gpSplit->config()['keymen_percent'];
            $payload['income'] = $report->forMonth(now(), (int) $user->id) + [
                'percent' => $percent,
                'fee_percent' => GpSplitService::riderFeePercent($percent), // % ของค่าเที่ยว/ค่าหิ้วเต็มจำนวน
                'approved' => $this->zones->isApproved($user),
            ];
        }
        // คนที่จองเขตไม่ได้: แอปแสดงหน้า "ผู้จัดการเขตใกล้คุณ" แทนแผนที่ทั้งประเทศ (เกณฑ์เดียวกับเว็บ)
        $payload['me']['nearby_only'] = ! $payload['me']['keyman'] && $nearby->isVisitor($user);
        if ($payload['me']['nearby_only']) {
            $payload['complaint_topics'] = array_map(
                fn (string $key, string $label) => ['key' => $key, 'label' => $label],
                array_keys(ZoneComplaintService::TOPICS),
                ZoneComplaintService::TOPICS,
            );
        }
        // แอปโหลดแผนที่เอง — บอกที่อยู่ไฟล์ + เวอร์ชัน (เปลี่ยนไฟล์ = แอปโหลดใหม่ ไม่ใช้แคชเก่า)
        $payload['topo_url'] = asset('data/thailand-zones.topo.json');
        $payload['topo_version'] = (string) (@filemtime(public_path('data/thailand-zones.topo.json')) ?: 1);
        $payload['regions'] = ZoneMapService::REGIONS;

        return $this->ok($payload);
    }

    /**
     * เขตที่อยู่ตอนนี้และเขตรอบ ๆ (POST เพื่อไม่ให้พิกัดไปอยู่ใน URL/บันทึกของเซิร์ฟเวอร์)
     *
     * ลำดับที่ใช้หา: lat+lng → amp_code ที่เลือกเอง → ที่อยู่ของบัญชี · data.status = ok | need_place | outside
     */
    public function nearby(Request $request, ZoneNearbyService $nearby): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'amp_code' => ['nullable', 'digits:4'],
        ], ['*' => 'ตำแหน่งที่ส่งมาไม่ถูกต้อง กรุณาเลือกอำเภอเอง']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            return $this->ok($nearby->find(
                $request->user(),
                isset($data['lat']) ? (float) $data['lat'] : null,
                isset($data['lng']) ? (float) $data['lng'] : null,
                $data['amp_code'] ?? null,
            ));
        } catch (\Throwable $e) {
            // 🔒 บันทึกแค่ชนิดและจุดที่ล้ม — stack trace มีค่าที่ส่งเข้า find() ซึ่งคือพิกัดของผู้ใช้
            Log::error('ZoneNearby: find failed', ['user_id' => $request->user()->id, 'exception' => $e::class, 'at' => basename($e->getFile()).':'.$e->getLine()]);

            return $this->fail('ZONE_NEARBY_FAILED', 'หาเขตของคุณไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }
    }

    /**
     * ส่งเรื่องร้องเรียนของเขตหนึ่ง → เปิดเป็น Ticket ถึงทีมงาน
     *
     * ร้องเรียนตัวผู้จัดการเขต = ถึงทีมงานเท่านั้น (ZoneComplaintService ไม่ส่งต่อแม้แอปส่ง tell_manager มา)
     */
    public function complain(Request $request, ZoneComplaintService $complaints): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'amp_code' => ['required', Rule::in(array_map('strval', array_keys($this->zones->amphoeIndexOrFail())))],
            'topic' => ['required', Rule::in(array_keys(ZoneComplaintService::TOPICS))],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
            'tell_manager' => ['nullable', 'boolean'],
        ], [
            'amp_code.*' => 'กรุณาเลือกเขตที่ต้องการร้องเรียน',
            'topic.*' => 'กรุณาเลือกเรื่องที่ร้องเรียน',
            'details.required' => 'กรุณาเล่ารายละเอียดเรื่องที่ร้องเรียน',
            'details.min' => 'เล่ารายละเอียดเพิ่มอีกนิด (อย่างน้อย 10 ตัวอักษร)',
            'details.max' => 'รายละเอียดยาวได้ไม่เกิน 2,000 ตัวอักษร',
            '*' => 'ข้อมูลที่ส่งมาไม่ถูกต้อง กรุณาลองใหม่อีกครั้ง',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $result = $complaints->submit($request->user(), (string) $data['amp_code'], $data['topic'], $data['details'], (bool) ($data['tell_manager'] ?? false));
        } catch (LockTimeoutException) {
            return $this->fail('COMPLAINT_IN_PROGRESS', 'กำลังส่งเรื่องก่อนหน้าอยู่ กรุณารอสักครู่', 409);
        } catch (\Throwable $e) {
            Log::error('ZoneComplaint: submit failed', ['user_id' => $request->user()->id, 'error' => SafeLog::withoutUserData($e)]);

            return $this->fail('COMPLAINT_FAILED', 'ส่งเรื่องไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        return $this->ok([
            'ticket_id' => $result['ticket']->id,
            'ticket_number' => $result['ticket']->ticket_number,
            // ชื่อผู้จัดการเขตที่ได้รับเรื่องในแชทด้วย · null = ถึงทีมงานเท่านั้น
            'manager' => $result['manager'],
        ], $result['duplicate'] ? 'เรื่องนี้ส่งถึงทีมงานแล้ว' : 'ส่งเรื่องถึงทีมงานแล้ว');
    }

    /**
     * ปฏิเสธคนที่ไม่ใช่ผู้จัดการเขต · null = ผ่าน
     */
    private function denyNonManager(Request $request): ?JsonResponse
    {
        if ($this->zones->canManage($request->user())) {
            return null;
        }

        return $this->fail(
            'NOT_ZONE_MANAGER',
            $this->zones->claimDeniedText($request->user()),
            403,
        );
    }

    /**
     * ลงทะเบียน/แก้ไขชื่อ รูป และสีประจำตัว (multipart: display_name, color?, photo?)
     */
    public function saveProfile(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonManager($request)) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'display_name' => ['required', 'string', 'max:80'],
            'color' => ['nullable', Rule::in(ZoneMapService::PALETTE)],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'display_name.required' => 'กรุณากรอกชื่อที่จะแสดงบนแผนที่',
            'display_name.max' => 'ชื่อยาวได้ไม่เกิน 80 ตัวอักษร',
            'color.in' => 'สีที่เลือกไม่ถูกต้อง',
            'photo.image' => 'ไฟล์รูปไม่ถูกต้อง',
            'photo.mimes' => 'รองรับเฉพาะรูป JPG, PNG หรือ WEBP',
            'photo.max' => 'รูปต้องมีขนาดไม่เกิน 5 MB',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $user = $request->user();
        $profile = ZoneManagerProfile::firstOrNew(['user_id' => $user->id]);
        $profile->display_name = trim(strip_tags((string) $data['display_name'])) ?: (string) $user->name;
        if (! empty($data['color'])) {
            $profile->color = $data['color'];
        } elseif (! $profile->color) {
            $profile->color = ZoneMapService::defaultColor($user->id);
        }

        if ($request->hasFile('photo')) {
            $old = $profile->photo_path;
            $profile->photo_path = app(\App\Services\ImageUploadService::class)->storeCompressed($request->file('photo'), 'zone-managers');
            if ($old && $old !== $profile->photo_path) {
                Storage::disk('public')->delete($old);
            }
        }
        $profile->save();

        return $this->ok(
            $this->zones->managerRow($profile->load('user'), ZoneClaim::where('user_id', $user->id)->count()),
            'บันทึกข้อมูลผู้จัดการเขตแล้ว',
        );
    }

    /**
     * จองอำเภอ (ส่งหลายรหัสได้ — จองทั้งจังหวัด)
     */
    public function claim(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonManager($request)) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'codes' => ['required', 'array', 'min:1', 'max:'.ZoneMapService::MAX_CLAIMS_PER_USER],
            'codes.*' => ['string', 'max:6'],
        ], [
            'codes.required' => 'กรุณาเลือกพื้นที่ที่จะจอง',
            'codes.min' => 'กรุณาเลือกพื้นที่ที่จะจอง',
            'codes.max' => 'เลือกได้ครั้งละไม่เกิน '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอ',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $user = $request->user();
        if (! ZoneManagerProfile::where('user_id', $user->id)->exists()) {
            return $this->fail('NEED_PROFILE', 'กรุณาลงชื่อผู้จัดการเขตก่อนจองพื้นที่', 422);
        }

        // ถือเขตเดิมอยู่แต่จองเพิ่มไม่ได้ (ยังสอบไม่ครบ / หมดเวลาทำผลงาน)
        if (! $this->zones->canClaim($user)) {
            return $this->fail('NOT_ZONE_MANAGER', $this->zones->claimDeniedText($user), 403);
        }

        $result = $this->zones->claim($user, $data['codes']);
        $n = count($result['claimed']);

        $parts = [];
        if ($n > 0) {
            $parts[] = "จองสำเร็จ {$n} อำเภอ";
        }
        if ($result['taken'] !== []) {
            $parts[] = count($result['taken']).' อำเภอมีผู้จองแล้ว';
        }
        if ($result['cooling'] !== []) {
            $parts[] = $this->zones->coolingText((int) $user->id, $result['cooling']);
        }
        if ($result['limited'] !== []) {
            $parts[] = 'เกินเพดาน '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอต่อคน';
        }
        $message = $parts !== [] ? implode(' · ', $parts) : 'พื้นที่นี้อยู่ในความดูแลของคุณแล้ว';

        // จองไม่ได้เลยสักอำเภอ (มีคนจองแล้ว/เกินเพดาน) = ไม่สำเร็จ แต่ส่งรายละเอียดกลับให้แอปแสดง
        if ($n === 0 && ($result['taken'] !== [] || $result['limited'] !== [] || $result['cooling'] !== [])) {
            return $this->fail('CLAIM_REJECTED', $message, 409, $result);
        }

        return $this->ok($result, $message);
    }

    /**
     * ยกเลิกการจอง (เฉพาะของตัวเอง)
     */
    public function release(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonManager($request)) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            'codes' => ['required', 'array', 'min:1', 'max:1000'],
            'codes.*' => ['string', 'max:6'],
        ], [
            'codes.required' => 'กรุณาเลือกพื้นที่ที่จะยกเลิก',
            'codes.min' => 'กรุณาเลือกพื้นที่ที่จะยกเลิก',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $released = $this->zones->release($request->user(), $data['codes']);
        if ($released === []) {
            return $this->fail('NOTHING_RELEASED', 'ไม่มีพื้นที่ของคุณในรายการที่เลือก', 422);
        }

        return $this->ok(['released' => $released], 'ยกเลิกการจอง '.count($released).' อำเภอแล้ว '.$this->zones->rebookNote());
    }

    /**
     * ปักหมุด/ย้ายออฟฟิศ
     */
    public function saveOffice(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonManager($request)) {
            return $denied;
        }

        $data = $this->validateOrFail($request, [
            // กรอบพิกัดประเทศไทย
            'lat' => ['required', 'numeric', 'between:5.5,20.6'],
            'lng' => ['required', 'numeric', 'between:97.3,105.7'],
            'name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'hours' => ['nullable', 'string', 'max:120'],
        ], [
            'lat.required' => 'กรุณาเลือกตำแหน่งออฟฟิศบนแผนที่',
            'lng.required' => 'กรุณาเลือกตำแหน่งออฟฟิศบนแผนที่',
            'lat.numeric' => 'ตำแหน่งออฟฟิศไม่ถูกต้อง',
            'lng.numeric' => 'ตำแหน่งออฟฟิศไม่ถูกต้อง',
            'lat.between' => 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย',
            'lng.between' => 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย',
            'name.max' => 'ชื่อออฟฟิศยาวได้ไม่เกิน 120 ตัวอักษร',
            'address.max' => 'ที่อยู่ยาวได้ไม่เกิน 255 ตัวอักษร',
            'hours.max' => 'เวลาทำการยาวได้ไม่เกิน 120 ตัวอักษร',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $profile = ZoneManagerProfile::where('user_id', $request->user()->id)->first();
        if (! $profile) {
            return $this->fail('NEED_PROFILE', 'กรุณาลงชื่อผู้จัดการเขตก่อนปักหมุดออฟฟิศ', 422);
        }

        if ($denied = $this->zones->officeDeniedText($profile, (float) $data['lat'], (float) $data['lng'])) {
            return $this->fail('AREA_COOLING', $denied, 422);
        }

        $clean = fn ($v) => isset($v) && trim(strip_tags((string) $v)) !== '' ? trim(strip_tags((string) $v)) : null;
        $profile->fill([
            'office_lat' => round((float) $data['lat'], 7),
            'office_lng' => round((float) $data['lng'], 7),
            'office_name' => $clean($data['name'] ?? null),
            'office_address' => $clean($data['address'] ?? null),
            'office_hours' => $clean($data['hours'] ?? null),
        ])->save();

        return $this->ok(
            $this->zones->managerRow($profile->load('user'), ZoneClaim::where('user_id', $profile->user_id)->count()),
            'บันทึกตำแหน่งออฟฟิศแล้ว',
        );
    }

    /**
     * เอาหมุดออฟฟิศออก
     */
    public function removeOffice(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonManager($request)) {
            return $denied;
        }

        ZoneManagerProfile::where('user_id', $request->user()->id)->update([
            'office_lat' => null, 'office_lng' => null, 'office_name' => null, 'office_address' => null, 'office_hours' => null,
        ]);

        return $this->ok(null, 'เอาหมุดออฟฟิศออกแล้ว');
    }

    /**
     * รายการห้องแชท + จำนวนยังไม่อ่าน
     */
    public function threads(Request $request): JsonResponse
    {
        $me = $request->user();

        return $this->ok([
            'threads' => $this->zones->threads($me),
            'unread' => $this->zones->unreadCount($me),
        ]);
    }

    /**
     * ข้อความกับอีกคน (after = ดึงเฉพาะที่ใหม่กว่า id นี้) — เปิดอ่าน = ทำเครื่องหมายว่าอ่านแล้ว
     */
    public function messages(Request $request, User $user): JsonResponse
    {
        $after = max(0, (int) $request->query('after', 0));
        $me = $request->user();
        $profile = ZoneManagerProfile::where('user_id', $user->id)->first();
        $messages = $this->zones->conversation($me, (int) $user->id, $after);
        $deny = $this->zones->chatDeniedReason($me, (int) $user->id);

        // ชื่อ/รูปบัญชีของคนทั่วไป เปิดเผยเฉพาะคนที่เคยคุยกันแล้ว — ไม่ให้ไล่ไอดีดูชื่อสมาชิกได้
        $known = $profile !== null || $messages !== []
            || ZoneMessage::query()->where(fn ($q) => $q->where('sender_id', $me->id)->where('recipient_id', $user->id)
                ->orWhere(fn ($q) => $q->where('sender_id', $user->id)->where('recipient_id', $me->id)))->exists();

        return $this->ok([
            'peer' => [
                'id' => $user->id,
                'name' => $profile?->display_name ?: ($known ? $this->zones->chatName($user) : 'สมาชิก'),
                'photo' => $profile?->photoUrl() ?? ($known ? (string) ($user->profile_picture_url ?? '') : ''),
                'color' => $profile?->color ?: ZoneMapService::defaultColor($user->id),
                // ส่งข้อความหาคนนี้ได้ไหม (คนทั่วไปทักกันเองไม่ได้) — แอปปิดช่องพิมพ์ให้เลยถ้าไม่ได้
                'can_send' => $deny === null,
                'deny_reason' => $deny,
            ],
            'messages' => $messages,
        ]);
    }

    /**
     * ส่งข้อความ (amp_code = อำเภอที่คุยถึง ไม่บังคับ)
     */
    public function send(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $data = $this->validateOrFail($request, [
            'body' => ['required', 'string', 'max:1000'],
            'amp_code' => ['nullable', 'string', 'max:6'],
        ], [
            'body.required' => 'กรุณาพิมพ์ข้อความ',
            'body.max' => 'ข้อความยาวได้ไม่เกิน 1,000 ตัวอักษร',
        ]);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        if ($reason = $this->zones->chatDeniedReason($me, (int) $user->id)) {
            return $this->fail('CHAT_NOT_ALLOWED', $reason, 422);
        }

        $body = trim((string) $data['body']);
        if ($body === '') {
            return $this->fail('VALIDATION_ERROR', 'กรุณาพิมพ์ข้อความ', 422);
        }

        $amp = $data['amp_code'] ?? null;
        if ($amp !== null && ! isset($this->zones->amphoeIndex()[$amp])) {
            $amp = null;
        }

        $msg = ZoneMessage::create([
            'sender_id' => $me->id,
            'recipient_id' => $user->id,
            'body' => $body,
            'amp_code' => $amp,
        ]);

        // เด้งแจ้งเตือนผู้รับ (กระดิ่งเว็บ + push แอป) — ตัวเดียวกับเว็บ
        $this->zones->notifyNewMessage($msg, $me, $user);

        return $this->ok(['id' => $msg->id], 'ส่งข้อความแล้ว', 201);
    }
}
