<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;
use App\Models\ZoneMessage;
use App\Services\ZoneMapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * แผนที่เขตผู้จัดการสายงาน (เจ้าของสั่ง 2026-12-17)
 *
 * หน้าเดียว + JSON API: ลงทะเบียนชื่อ/รูป, จอง/ยกเลิกอำเภอ, ปักหมุดออฟฟิศ, แชทหากัน
 */
class ZoneMapController extends Controller
{
    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * หน้าแผนที่
     */
    public function index()
    {
        $mapsKey = (string) (Setting::get('google_maps_api_key') ?: config('services.google_maps.api_key') ?: '');

        return view('user.zone-map.index', [
            'mapsKey' => $mapsKey,
            'topoUrl' => asset('data/thailand-zones.topo.json').'?v='.(@filemtime(public_path('data/thailand-zones.topo.json')) ?: 1),
        ]);
    }

    /**
     * ข้อมูลทั้งหมดของแผนที่ (ผู้จัดการ + การจอง)
     */
    public function data(Request $request): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->zones->mapPayload($request->user())]);
    }

    /**
     * ลงทะเบียน/แก้ไขชื่อ รูป และสีประจำตัว
     */
    public function saveProfile(Request $request): JsonResponse
    {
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
            $profile->photo_path = $request->file('photo')->store('zone-managers', 'public');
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
     * จองอำเภอ (ส่งหลายรหัสได้ — จองทั้งจังหวัด)
     */
    public function claim(Request $request): JsonResponse
    {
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

        $result = $this->zones->claim($user, $data['codes']);
        $n = count($result['claimed']);

        $parts = [];
        if ($n > 0) {
            $parts[] = "จองสำเร็จ {$n} อำเภอ";
        }
        if ($result['taken'] !== []) {
            $parts[] = count($result['taken']).' อำเภอมีผู้จองแล้ว';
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
            'message' => $released !== [] ? 'ยกเลิกการจอง '.count($released).' อำเภอแล้ว' : 'ไม่มีพื้นที่ของคุณในรายการที่เลือก',
        ]);
    }

    /**
     * ปักหมุด/ย้ายออฟฟิศ
     */
    public function saveOffice(Request $request): JsonResponse
    {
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

        if ($user->id === $me->id) {
            return response()->json(['success' => false, 'message' => 'ส่งข้อความหาตัวเองไม่ได้'], 422);
        }
        if (! ZoneManagerProfile::where('user_id', $user->id)->exists()) {
            return response()->json(['success' => false, 'message' => 'ผู้รับยังไม่ได้ลงทะเบียนเป็นผู้จัดการเขต'], 422);
        }
        if (! ZoneManagerProfile::where('user_id', $me->id)->exists()) {
            return response()->json(['success' => false, 'need_profile' => true, 'message' => 'กรุณาลงชื่อผู้จัดการเขตก่อนส่งข้อความ'], 422);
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

        return response()->json(['success' => true, 'id' => $msg->id]);
    }
}
