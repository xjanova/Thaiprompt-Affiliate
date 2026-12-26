<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\GpSplitService;
use App\Services\ManagementTreeService;
use App\Services\MlmAdminOverviewService;
use App\Services\ReferralShareService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ผังผู้บริหารฝั่งแอดมิน — หน้าตาเดียวกับหน้าผังผู้บริหารของสมาชิก (พีระมิด 20 ชั้น + รายชื่อรายชั้น)
 * แต่เลือกดูผังของนักธุรกิจคนไหนก็ได้ (บอสสั่ง 2026-12-18)
 *
 * - GET admin.mlm.reports.management         : ?member={id} หรือ ?code={รหัสสมาชิก} · ไม่ระบุ = รากกลาง/คนบนสุดคนแรก
 * - GET admin.mlm.reports.management.level   : JSON รายชื่อชั้นที่ level ของสมาชิก {member}
 * - GET admin.mlm.reports.management.search  : JSON ค้นหาในสายล่างของสมาชิก {member}
 */
class MlmManagementTreeController extends Controller
{
    public function __construct(
        private readonly ManagementTreeService $tree,
        private readonly MlmAdminOverviewService $overview,
    ) {}

    /**
     * หน้าผังผู้บริหารของสมาชิกที่เลือก
     */
    public function index(Request $request): View
    {
        $member = $this->pickMember($request);
        $tops = $this->overview->managementTops(1);

        // ไม่ได้เลือกใคร → รากกลาง ถ้าไม่ได้ตั้ง ใช้คนบนสุดคนแรก
        if (! $member && ! $request->filled('member') && ! $request->filled('code')) {
            $member = $this->tree->rootMember() ?? (isset($tops['items'][0]) ? MlmMember::find($tops['items'][0]['id']) : null);
        }

        $member?->loadMissing('user:id,name,email,profile_picture,line_picture_url');

        return view('admin.mlm.management-tree.index', [
            'member' => $member,
            'notFound' => ! $member && ($request->filled('member') || $request->filled('code')),
            'summary' => $member ? $this->tree->summaryFor($member) : null,
            'path' => $member ? $this->overview->managementPath($member) : [],
            'tops' => $tops,
            'rootId' => $this->tree->rootMemberId(),
            'maxLevels' => ManagementTreeService::MAX_LEVELS,
            'gp' => app(GpSplitService::class)->config(),
        ]);
    }

    /**
     * JSON: รายชื่อนักธุรกิจชั้นที่ level ใต้สมาชิก {member}
     */
    public function level(Request $request, MlmMember $member): JsonResponse
    {
        $validated = $request->validate([
            'level' => ['required', 'integer', 'between:1,'.ManagementTreeService::MAX_LEVELS],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [
            'level.required' => 'กรุณาระบุชั้น',
            'level.integer' => 'ชั้นต้องเป็นตัวเลข',
            'level.between' => 'ชั้นต้องอยู่ระหว่าง 1 ถึง '.ManagementTreeService::MAX_LEVELS,
            'page.integer' => 'หน้าต้องเป็นตัวเลข',
            'page.min' => 'หน้าต้องมากกว่า 0',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->tree->levelMembers($member, (int) $validated['level'], min((int) ($validated['page'] ?? 1), 100000)),
        ]);
    }

    /**
     * JSON: ค้นหาชื่อ/รหัสในสายล่างผังผู้บริหารของสมาชิก {member}
     */
    public function search(Request $request, MlmMember $member): JsonResponse
    {
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        return response()->json(['success' => true, 'data' => $this->tree->searchDownline($member, $q)]);
    }

    /**
     * สมาชิกจาก ?member= (id) หรือ ?code= (รหัสสมาชิก รับรหัสแบบสั้นได้)
     */
    private function pickMember(Request $request): ?MlmMember
    {
        $id = $request->query('member');
        if (is_string($id) && ctype_digit($id)) {
            return MlmMember::find((int) $id);
        }

        $code = $request->query('code');
        if (is_string($code) && trim($code) !== '') {
            $code = mb_substr(trim($code), 0, 64);

            return MlmMember::where('member_code', $code)->first()
                ?? MlmMember::where('member_code', ReferralShareService::fullMemberCode($code))->first();
        }

        return null;
    }
}
