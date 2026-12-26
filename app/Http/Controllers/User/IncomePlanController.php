<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\ConsumerTreeReadService;
use App\Services\IncomePlanAudience;
use App\Services\IncomePlanRates;
use App\Services\ManagementTreeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * หน้าจำลองรายได้และหน้าจำลองปันผลสายงาน
 *
 * คำนวณในเบราว์เซอร์จากอัตราจริงของระบบ (IncomePlanRates) ตามสิทธิ์ของผู้ดู (IncomePlanAudience) ไม่แตะเงินและไม่บันทึกอะไรลงฐานข้อมูล
 */
class IncomePlanController extends Controller
{
    public function __construct(
        private readonly IncomePlanRates $rates,
        private readonly IncomePlanAudience $audience,
    ) {}

    /**
     * จำลองรายได้ทุกบทบาทในหน้าเดียว (บทบาทผู้จัดการเขตเห็นเฉพาะคีย์แมนขึ้นไป)
     */
    public function income(Request $request): View
    {
        return view('user.mlm.income-simulator', $this->audienceData($request));
    }

    /**
     * จำลองปันผล — หนึ่งออเดอร์เงินไปหาใครบ้าง และทั้งเดือนได้เท่าไร
     */
    public function dividend(Request $request): View
    {
        return view('user.mlm.dividend-simulator', $this->audienceData($request) + [
            'hasTeam' => MlmMember::where('user_id', $request->user()->id)->exists(),
        ]);
    }

    /**
     * อัตราเท่าที่ผู้ใช้มีสิทธิ์เห็น · ?as=member|keyman ให้คนสิทธิ์สูงกว่าดูว่าคนอื่นเห็นอะไร
     *
     * @return array{rates: array<string, array<string, mixed>>, viewAs: string, viewChoices: array<int, string>}
     */
    private function audienceData(Request $request): array
    {
        $viewAs = $this->audience->viewing($request->user(), $request->query('as'));

        return [
            'rates' => $this->rates->forAudience($viewAs),
            'viewAs' => $viewAs,
            'viewChoices' => $this->audience->choices($request->user()),
        ];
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
