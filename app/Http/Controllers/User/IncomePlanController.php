<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\ConsumerTreeReadService;
use App\Services\IncomePlanRates;
use App\Services\ManagementTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * หน้าจำลองรายได้และหน้าจำลองปันผลสายงาน
 *
 * คำนวณในเบราว์เซอร์จากอัตราจริงของระบบ (IncomePlanRates) ไม่แตะเงินและไม่บันทึกอะไรลงฐานข้อมูล
 */
class IncomePlanController extends Controller
{
    /**
     * จำลองรายได้ทุกบทบาทในหน้าเดียว
     */
    public function income(IncomePlanRates $rates): View
    {
        return view('user.mlm.income-simulator', ['rates' => $rates->all()]);
    }

    /**
     * จำลองปันผลสายงาน — บิลเดียวแบ่งอย่างไร และทั้งทีมในหนึ่งเดือน
     */
    public function dividend(Request $request, IncomePlanRates $rates): View
    {
        return view('user.mlm.dividend-simulator', [
            'rates' => $rates->all(),
            'hasTeam' => MlmMember::where('user_id', $request->user()->id)->exists(),
        ]);
    }

    /**
     * จำนวนคนต่อชั้นในทีมจริงของผู้ใช้ที่ล็อกอิน (เฉพาะตัวเลข ไม่มีชื่อหรือรหัสใคร)
     */
    public function team(Request $request, ManagementTreeService $management, ConsumerTreeReadService $consumer): JsonResponse
    {
        $member = MlmMember::where('user_id', $request->user()->id)->first();
        if (! $member) {
            return response()->json(['success' => false, 'message' => 'บัญชีนี้ยังไม่มีข้อมูลสายงาน'], 404);
        }

        $consumerLevels = array_fill(1, ConsumerTreeReadService::MAX_LEVELS, 0);
        foreach ($consumer->downlineLevels($member) as $level => $ids) {
            $consumerLevels[$level] = count($ids);
        }

        return response()->json([
            'success' => true,
            'is_business' => $member->isBusiness(),
            'business' => $member->isBusiness() ? array_values($management->levelCounts($member)) : [],
            'consumer' => array_values($consumerLevels),
        ]);
    }
}
