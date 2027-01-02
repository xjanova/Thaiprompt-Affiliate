<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerAppointment;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\GpSplitService;
use App\Services\KeymanZoneReport;
use App\Services\ZoneAppointmentService;
use App\Services\ZoneComplaintService;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use App\Services\ZoneNearbyService;
use App\Services\ZoneSuggestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * แผนที่เขตผู้จัดการสายงาน (เจ้าของสั่ง 2026-12-17)
 *
 * หน้าเดียว + JSON API: ลงทะเบียนชื่อ/รูป, จอง/ยกเลิกอำเภอ, ปักหมุดออฟฟิศ, แชทหากัน
 *
 * สิทธิ์ (เจ้าของสั่ง 2026-12-18, ปรับ 2026-12-23):
 * - คนที่แอดมินอนุมัติ (คีย์แมน GP หรือผู้จัดการเขต — ZoneMapService::isApproved) ใช้ได้ครบทุกอย่าง
 * - ผู้ใช้ทั่วไป (2026-12-25) เห็นเฉพาะเขตใกล้ตัวตอนนั้น: แชท ติดต่อ และร้องเรียนได้ — หน้า nearby + ZoneNearbyController
 *   ลงทะเบียน/จอง/ยกเลิก/ปักหมุดออฟฟิศ → 403 ที่ server (ไม่ใช่แค่ซ่อนปุ่ม)
 */
class ZoneMapController extends Controller
{
    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * หน้าแผนที่ทั้งประเทศ (ผู้จัดการเขต) หรือหน้า "ผู้จัดการเขตใกล้คุณ" (ผู้ใช้ทั่วไป)
     *
     * ช่วงที่เปิดให้ทุกคนจองได้: ผู้ใช้ทั่วไปไปหน้าจองจากปุ่มในหน้า (?view=book) หรือลิงก์เขตจากน้อง Eve (?zone= / ?province=)
     */
    public function index(Request $request, KeymanZoneReport $report, GpSplitService $gpSplit, ZoneNearbyService $nearby)
    {
        $topoUrl = asset('data/thailand-zones.topo.json').'?v='.(@filemtime(public_path('data/thailand-zones.topo.json')) ?: 1);
        $canBook = $this->zones->canManage($request->user()); // จองได้ หรือถือเขตเดิมอยู่
        $wantsBooking = $canBook && ($request->query('view') === 'book' || $request->query('zone') || $request->query('province'));

        if (! $wantsBooking && $nearby->isVisitor($request->user())) {
            return view('user.zone-map.nearby', [
                'topoUrl' => $topoUrl,
                'canBook' => $canBook,
                'topics' => ZoneComplaintService::TOPICS,
                'chatPeer' => $this->chatPeer($request),
            ]);
        }

        $mapsKey = (string) (Setting::get('google_maps_api_key') ?: config('services.google_maps.api_key') ?: '');

        $isKeyman = $canBook;
        $month = KeymanZoneReport::month($request->query('month'));

        return view('user.zone-map.index', ($isKeyman ? [
            'income' => $report->forMonth($month, (int) $request->user()->id),
            'incomeMonth' => $month->format('Y-m'),
            'incomeMonths' => KeymanZoneReport::months(),
            'incomePercent' => $percent = (float) $gpSplit->config()['keymen_percent'],
            'incomeFeePercent' => GpSplitService::riderFeePercent($percent),
            'incomeApproved' => $this->zones->isApproved($request->user()),
        ] : []) + [
            'isKeyman' => $isKeyman,
            // เกจผู้สมัครผู้จัดการเขต (null = อนุมัติแล้ว หรือไม่ได้ใช้เกณฑ์)
            'candidate' => $isKeyman && ZoneManagerQualification::enabled() && ! $this->zones->isApproved($request->user())
                ? app(ZoneManagerQualification::class)->for((int) $request->user()->id) : null,
            'zoneDeadline' => ($d = ZoneManagerQualification::upcomingDeadline()) ? ZoneManagerAppointment::thaiDate($d) : null,
            // ผู้ใช้ทั่วไปที่เข้ามาจอง (ช่วงเปิดให้ทุกคน): เห็นชื่อเฉพาะผู้จัดการเขตใกล้ตัว
            'isVisitor' => $nearby->isVisitor($request->user()),
            // ซูเปอร์แอดมินเห็นปุ่มจอง/ยกเลิกแทนสมาชิก (server ตรวจซ้ำใน ZoneMapAdminController)
            'isSuperAdmin' => $request->user()->isSuperAdmin(),
            // คนทั่วไปไม่มีแท็บออฟฟิศ → ไม่ต้องส่งคีย์ Google Maps ลงหน้า
            'mapsKey' => $isKeyman ? $mapsKey : '',
            'topoUrl' => $topoUrl,
            // CEO และซูเปอร์แอดมิน: ปุ่มไปรายงานเขต
            'canReport' => app(ZoneAppointmentService::class)->canManage($request->user()),
        ]);
    }

    /**
     * คุณสมบัติผู้จัดการเขตของฉัน: เรียนจบ สอบผ่าน และบิลในเขต ขาดข้อไหน (2026-12-30)
     */
    public function qualification(Request $request, ZoneManagerQualification $qualification)
    {
        $user = $request->user();
        $qualification->startTrialIfReady((int) $user->id);

        return view('user.zone-map.qualification', [
            'enabled' => ZoneManagerQualification::enabled(),
            'check' => $qualification->for((int) $user->id),
            'approved' => $this->zones->isKeyman($user),
            'canBook' => $this->zones->canClaim($user),
            'canOpenMap' => $this->zones->canManage($user),
            'periodText' => ZoneManagerQualification::periodText(),
            // อนุมัติแล้ว (ผู้จัดการเขตหรือคีย์แมน GP) ไม่ถูกปล่อยเขต
            'keepsZones' => $this->zones->isApproved($user),
            'deadlineText' => ($d = ZoneManagerQualification::upcomingDeadline()) ? ZoneManagerAppointment::thaiDate($d) : null,
            'claimCount' => ZoneClaim::query()->where('user_id', $user->id)->count(),
        ]);
    }

    /**
     * กดเข้ารับการสอบเป็นผู้จัดการเขต — เริ่มบันทึกผลตั้งแต่ตอนนี้
     */
    public function applyForManager(Request $request, ZoneManagerQualification $qualification): RedirectResponse
    {
        $back = redirect()->route('user.zone-map.qualification');
        if (! ZoneManagerQualification::enabled()) {
            return $back->with('error', 'ตอนนี้ยังไม่เปิดรับการสอบผู้จัดการเขต');
        }

        $qualification->apply((int) $request->user()->id);

        return $back->with('success', 'เข้ารับการสอบเป็นผู้จัดการเขตแล้ว เรียนและสอบให้ครบทุกหลักสูตรเพื่อรับสิทธิ์จองเขต');
    }

    /**
     * เริ่มทำผลงานรอบใหม่หลังหมดเวลา
     */
    public function restartTrial(Request $request, ZoneManagerQualification $qualification): RedirectResponse
    {
        $restarted = $qualification->restart((int) $request->user()->id);

        return redirect()->route('user.zone-map.qualification')
            ->with($restarted ? 'success' : 'error', $restarted ? 'เริ่มทำผลงานรอบใหม่แล้ว' : 'ยังเริ่มรอบใหม่ไม่ได้');
    }

    /**
     * คู่สนทนาจากลิงก์ ?chat=<user_id> (แจ้งเตือนข้อความใหม่ / น้อง Eve) — เฉพาะคนที่คุยกันได้จริง
     *
     * @return array{id: int, name: string, photo: string, color: string}|null
     */
    private function chatPeer(Request $request): ?array
    {
        $id = (int) $request->query('chat');
        if ($id <= 0 || $this->zones->chatDeniedReason($request->user(), $id) !== null) {
            return null;
        }

        $profile = ZoneManagerProfile::query()->with('user')->where('user_id', $id)->first();

        return $profile ? array_intersect_key($this->zones->managerRow($profile, 0), ['id' => 1, 'name' => 1, 'photo' => 1, 'color' => 1]) : null;
    }

    /**
     * ปฏิเสธผู้ที่ไม่ใช่คีย์แมน (คืน response 403) · null = ผ่าน
     */
    private function denyNonKeyman(Request $request): ?JsonResponse
    {
        if ($this->zones->canManage($request->user())) {
            return null;
        }

        return response()->json([
            'success' => false,
            'not_keyman' => true,
            'message' => $this->zones->claimDeniedText($request->user()),
        ], 403);
    }

    /**
     * ข้อมูลทั้งหมดของแผนที่ (ผู้จัดการ + การจอง) — เฉพาะคนที่เปิดแผนที่ทั้งประเทศได้
     * ผู้ใช้ทั่วไปที่มาจอง (ช่วงเปิดให้ทุกคน) เห็นว่าเขตไหนว่าง แต่ไม่เห็นว่าใครดูแลเขตไกล ๆ
     */
    public function data(Request $request, ZoneAppointmentService $appointments, ZoneNearbyService $nearby): JsonResponse
    {
        if (! $this->zones->canManage($request->user()) && ! $appointments->canManage($request->user())) {
            return $this->denyNonKeyman($request);
        }

        return response()->json(['success' => true, 'data' => $nearby->maskPayload($request->user(), $this->zones->mapPayload($request->user()))]);
    }

    /**
     * ลงทะเบียน/แก้ไขชื่อ รูป และสีประจำตัว
     */
    public function saveProfile(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        $data = $request->validate([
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

        $user = $request->user();
        $profile = ZoneManagerProfile::firstOrNew(['user_id' => $user->id]);
        $profile->display_name = trim(strip_tags($data['display_name'])) ?: (string) $user->name;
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

        return response()->json([
            'success' => true,
            'message' => 'บันทึกข้อมูลผู้จัดการเขตแล้ว',
            'manager' => $this->zones->managerRow($profile->load('user'), ZoneClaim::where('user_id', $user->id)->count()),
        ]);
    }

    /**
     * น้อง Eve เลือกเขตว่างให้ (ยังไม่จอง — ผู้ใช้กดจองเอง)
     */
    public function suggest(Request $request, ZoneSuggestionService $suggestions): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        $data = $request->validate(['province' => ['nullable', 'digits:2']], ['province.digits' => 'รหัสจังหวัดไม่ถูกต้อง']);

        return response()->json(['success' => true, 'data' => $suggestions->suggest($request->user(), $data['province'] ?? null)]);
    }

    /**
     * จองอำเภอ (ส่งหลายรหัสได้ — จองทั้งจังหวัด)
     */
    public function claim(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        $data = $request->validate([
            'codes' => ['required', 'array', 'min:1', 'max:'.ZoneMapService::MAX_CLAIMS_PER_USER],
            'codes.*' => ['string', 'max:6'],
        ], [
            'codes.required' => 'กรุณาเลือกพื้นที่ที่จะจอง',
            'codes.max' => 'เลือกได้ครั้งละไม่เกิน '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอ',
        ]);

        $user = $request->user();
        if (! ZoneManagerProfile::where('user_id', $user->id)->exists()) {
            return response()->json(['success' => false, 'need_profile' => true, 'message' => 'กรุณาลงชื่อผู้จัดการเขตก่อนจองพื้นที่'], 422);
        }

        // ถือเขตเดิมอยู่แต่จองเพิ่มไม่ได้ (ยังสอบไม่ครบ / หมดเวลาทำผลงาน)
        if (! $this->zones->canClaim($user)) {
            return response()->json(['success' => false, 'message' => $this->zones->claimDeniedText($user)], 403);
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

        return response()->json([
            'success' => $n > 0,
            'message' => $parts !== [] ? implode(' · ', $parts) : 'พื้นที่นี้อยู่ในความดูแลของคุณแล้ว',
        ] + $result);
    }

    /**
     * ยกเลิกการจอง (เฉพาะของตัวเอง)
     */
    public function release(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        $data = $request->validate([
            'codes' => ['required', 'array', 'min:1', 'max:1000'],
            'codes.*' => ['string', 'max:6'],
        ], [
            'codes.required' => 'กรุณาเลือกพื้นที่ที่จะยกเลิก',
        ]);

        $released = $this->zones->release($request->user(), $data['codes']);

        return response()->json([
            'success' => $released !== [],
            'released' => $released,
            'message' => $released !== [] ? 'ยกเลิกการจอง '.count($released).' อำเภอแล้ว '.$this->zones->rebookNote() : 'ไม่มีพื้นที่ของคุณในรายการที่เลือก',
        ]);
    }

    /**
     * ปักหมุด/ย้ายออฟฟิศ
     */
    public function saveOffice(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        $data = $request->validate([
            // กรอบพิกัดประเทศไทย
            'lat' => ['required', 'numeric', 'between:5.5,20.6'],
            'lng' => ['required', 'numeric', 'between:97.3,105.7'],
            'name' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'hours' => ['nullable', 'string', 'max:120'],
        ], [
            'lat.required' => 'กรุณาเลือกตำแหน่งออฟฟิศบนแผนที่',
            'lng.required' => 'กรุณาเลือกตำแหน่งออฟฟิศบนแผนที่',
            'lat.between' => 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย',
            'lng.between' => 'ตำแหน่งออฟฟิศต้องอยู่ในประเทศไทย',
            'name.max' => 'ชื่อออฟฟิศยาวได้ไม่เกิน 120 ตัวอักษร',
            'address.max' => 'ที่อยู่ยาวได้ไม่เกิน 255 ตัวอักษร',
            'hours.max' => 'เวลาทำการยาวได้ไม่เกิน 120 ตัวอักษร',
        ]);

        $profile = ZoneManagerProfile::where('user_id', $request->user()->id)->first();
        if (! $profile) {
            return response()->json(['success' => false, 'need_profile' => true, 'message' => 'กรุณาลงชื่อผู้จัดการเขตก่อนปักหมุดออฟฟิศ'], 422);
        }

        if ($denied = $this->zones->officeDeniedText($profile, (float) $data['lat'], (float) $data['lng'])) {
            return response()->json(['success' => false, 'message' => $denied], 422);
        }

        $profile->fill([
            'office_lat' => round((float) $data['lat'], 7),
            'office_lng' => round((float) $data['lng'], 7),
            'office_name' => isset($data['name']) ? trim(strip_tags($data['name'])) : null,
            'office_address' => isset($data['address']) ? trim(strip_tags($data['address'])) : null,
            'office_hours' => isset($data['hours']) ? trim(strip_tags($data['hours'])) : null,
        ])->save();

        return response()->json(['success' => true, 'message' => 'บันทึกตำแหน่งออฟฟิศแล้ว']);
    }

    /**
     * เอาหมุดออฟฟิศออก
     */
    public function removeOffice(Request $request): JsonResponse
    {
        if ($denied = $this->denyNonKeyman($request)) {
            return $denied;
        }

        ZoneManagerProfile::where('user_id', $request->user()->id)->update([
            'office_lat' => null, 'office_lng' => null, 'office_name' => null, 'office_address' => null, 'office_hours' => null,
        ]);

        return response()->json(['success' => true, 'message' => 'เอาหมุดออฟฟิศออกแล้ว']);
    }

    /**
     * รายการห้องแชท
     */
    public function threads(Request $request): JsonResponse
    {
        $me = $request->user();

        return response()->json(['success' => true, 'threads' => $this->zones->threads($me), 'unread' => $this->zones->unreadCount($me)]);
    }

    /**
     * ข้อความกับผู้จัดการอีกคน
     */
    public function messages(Request $request, User $user): JsonResponse
    {
        $after = max(0, (int) $request->query('after', 0));

        return response()->json(['success' => true, 'messages' => $this->zones->conversation($request->user(), $user->id, $after)]);
    }

    /**
     * ส่งข้อความหาผู้จัดการอีกคน
     */
    public function send(Request $request, User $user): JsonResponse
    {
        $me = $request->user();
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'amp_code' => ['nullable', 'string', 'max:6'],
        ], [
            'body.required' => 'กรุณาพิมพ์ข้อความ',
            'body.max' => 'ข้อความยาวได้ไม่เกิน 1,000 ตัวอักษร',
        ]);

        // ทุกคนทักผู้จัดการเขตได้ · คีย์แมนตอบคนที่ทักมาได้ · คนทั่วไปทักกันเองไม่ได้
        if ($reason = $this->zones->chatDeniedReason($me, (int) $user->id)) {
            return response()->json(['success' => false, 'message' => $reason], 422);
        }

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json(['success' => false, 'message' => 'กรุณาพิมพ์ข้อความ'], 422);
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

        // เด้งแจ้งเตือนผู้รับ ทั้งบนเว็บ (กระดิ่ง) และในแอป (push + กล่องแจ้งเตือน)
        $this->zones->notifyNewMessage($msg, $me, $user);

        return response()->json(['success' => true, 'id' => $msg->id]);
    }
}
