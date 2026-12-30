<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ZoneManagerQualification;
use App\Services\ZoneMapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 🛡️ ซูเปอร์แอดมินจอง/ยกเลิกเขตแทนสมาชิก จากหน้าแผนที่เขต (เจ้าของสั่ง 2026-12-23)
 *
 * สิทธิ์: ผู้ดูแลระบบสูงสุด (is_super_admin) เท่านั้น — เช็คที่ server ทุก action (ไม่ใช่แค่ซ่อนปุ่ม)
 * แยกจากคำสั่งของสมาชิก (ZoneMapController) ซึ่งยังทำได้เฉพาะพื้นที่ของตัวเองเหมือนเดิม
 */
class ZoneMapAdminController extends Controller
{
    public function __construct(private readonly ZoneMapService $zones) {}

    /**
     * ปฏิเสธผู้ที่ไม่ใช่ซูเปอร์แอดมิน
     */
    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless($request->user()->isSuperAdmin(), 403, 'เฉพาะผู้ดูแลระบบสูงสุดเท่านั้น');
    }

    /**
     * ค้นหาสมาชิกที่จะจองเขตให้
     */
    public function members(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);

        $term = $request->query('q');

        return response()->json([
            'success' => true,
            'members' => $this->zones->searchMembers(mb_substr(is_string($term) ? $term : '', 0, 80)),
        ]);
    }

    /**
     * จองอำเภอให้สมาชิก
     */
    public function claim(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'user_id' => ['required', 'integer'],
            'codes' => ['required', 'array', 'min:1', 'max:'.ZoneMapService::MAX_CLAIMS_PER_USER],
            'codes.*' => ['string', 'max:6'],
        ], [
            'user_id.required' => 'กรุณาเลือกสมาชิกที่จะจองให้',
            'codes.required' => 'กรุณาเลือกพื้นที่ที่จะจอง',
            'codes.max' => 'เลือกได้ครั้งละไม่เกิน '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอ',
        ]);

        $target = User::find($data['user_id']);
        if (! $target) {
            return response()->json(['success' => false, 'message' => 'ไม่พบสมาชิกคนนี้'], 422);
        }
        if (! $this->zones->canClaim($target)) {
            return response()->json([
                'success' => false,
                'message' => $target->name.(ZoneManagerQualification::enabled()
                    ? ' ยังจองเขตไม่ได้ — ต้องกดเข้ารับการสอบและสอบผ่านครบทุกหลักสูตรก่อน (หรือหมดเวลาทำผลงานแล้ว)'
                    : ' ยังไม่อยู่ในรายชื่อผู้จัดการเขต — เพิ่มชื่อที่หน้าแบ่ง GP การ์ด "ผู้จัดการเขต" ก่อน'),
            ], 422);
        }

        $result = $this->zones->claimFor($request->user(), $target, $data['codes'], $request->ip());
        $n = count($result['claimed']);

        $parts = [];
        if ($n > 0) {
            $parts[] = "จองให้ {$target->name} สำเร็จ {$n} อำเภอ";
        }
        if ($result['taken'] !== []) {
            $parts[] = count($result['taken']).' อำเภอมีผู้จองแล้ว';
        }
        if ($result['limited'] !== []) {
            $parts[] = 'เกินเพดาน '.ZoneMapService::MAX_CLAIMS_PER_USER.' อำเภอต่อคน';
        }

        return response()->json([
            'success' => $n > 0,
            'message' => $parts !== [] ? implode(' · ', $parts) : "พื้นที่นี้อยู่ในความดูแลของ {$target->name} อยู่แล้ว",
        ] + $result);
    }

    /**
     * ยกเลิกการจองของสมาชิก — items: { amp_code: user_id ของผู้จองที่เห็นตอนกด }
     */
    public function release(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*' => ['required', 'integer', 'min:1'],
        ], [
            'items.required' => 'กรุณาเลือกพื้นที่ที่จะยกเลิก',
        ]);

        $result = $this->zones->releaseByAdmin($request->user(), $data['items'], $request->ip());
        $n = count($result['released']);

        $parts = [];
        if ($n > 0) {
            $parts[] = "ยกเลิกการจอง {$n} อำเภอแล้ว";
        }
        if ($result['changed'] !== []) {
            $parts[] = count($result['changed']).' อำเภอเปลี่ยนผู้จองหรือถูกยกเลิกไปก่อนแล้ว (ไม่ได้แตะ)';
        }

        return response()->json(['success' => $n > 0, 'message' => implode(' · ', $parts)] + $result);
    }
}
