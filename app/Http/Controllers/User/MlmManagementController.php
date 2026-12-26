<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MlmMember;
use App\Services\BusinessUpgrade;
use App\Services\GpSplitService;
use App\Services\IncomePlanAudience;
use App\Services\IncomePlanRates;
use App\Services\ManagementTreeService;
use App\Support\LocalRedirect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ผังผู้บริหารของสมาชิก (หน้าเว็บ /user/mlm/management)
 *
 * - GET  user.mlm.management          : หน้าสรุปผังผู้บริหาร (ข้อมูลจาก ManagementTreeService::summaryFor)
 * - GET  user.mlm.management.level    : JSON รายชื่อนักธุรกิจในสายล่างชั้นที่ระบุ (levelMembers)
 * - POST user.mlm.management.upgrade  : ผู้บริโภคอัปเกรดเป็นนักธุรกิจ (รหัสผู้แนะนำไม่บังคับ)
 */
class MlmManagementController extends Controller
{
    public function __construct(private readonly ManagementTreeService $tree) {}

    /**
     * หน้าผังผู้บริหาร
     */
    public function index(Request $request): View
    {
        $member = MlmMember::where('user_id', $request->user()->id)->first();

        return view('user.mlm.management', [
            'member' => $member,
            'summary' => $member ? $this->tree->summaryFor($member) : null,
            'maxLevels' => ManagementTreeService::MAX_LEVELS,
            // สัดส่วนแบ่ง GP ตามค่าตั้งจริง (แสดงอย่างเดียว) — ไม่ hardcode ในหน้า
            'gp' => $gp = app(GpSplitService::class)->config(),
            // ส่วน CEO เห็นเฉพาะ CEO/แอดมิน คนอื่นเห็นรวมอยู่ในแพลตฟอร์ม · ส่วนผู้ดูแลเขตเห็นทุกคน ตรงกับบทเรียนในห้องเรียน (เจ้าของสั่ง 2026-12-26)
            'shares' => app(IncomePlanRates::class)->forAudience(
                app(IncomePlanAudience::class)->of($request->user()) === IncomePlanAudience::LEAD ? IncomePlanAudience::LEAD : IncomePlanAudience::KEYMAN
            )['gp'],
            // กี่ % ของค่าเที่ยว/ค่าหิ้วที่นำมาแบ่ง และค่าบริหารสายงานทั้ง 20 ชั้นรวมกันได้กี่ %
            'riderFeePool' => GpSplitService::riderFeePercent(),
            'riderFeeManagement' => GpSplitService::riderFeePercent((float) $gp['management_percent']),
            // เติมรหัสนักธุรกิจคนแรกบนสายผู้แนะนำตัวจริงไว้ในฟอร์มอัปเกรด — ต่อสายแบบเดียวกับตอนสมัคร
            // (สมาชิกยังแก้/ลบเองได้ · เว้นว่างก็ต่อใต้คนเดียวกันนี้ — บอสสั่ง 2026-12-20 · แอปใช้ตัวเดียวกัน)
            'suggestedCode' => $this->tree->suggestedSponsorCode($member),
        ]);
    }

    /**
     * JSON: ค้นหาชื่อ/รหัสในสายล่างผังผู้บริหาร 20 ชั้น
     */
    public function search(Request $request): JsonResponse
    {
        $member = MlmMember::where('user_id', $request->user()->id)->first();
        if (! $member) {
            return response()->json(['success' => false, 'message' => 'บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน'], 404);
        }

        $q = mb_substr((string) $request->query('q', ''), 0, 60);

        return response()->json(['success' => true, 'data' => $this->tree->searchDownline($member, $q)]);
    }

    /**
     * JSON: รายชื่อนักธุรกิจในสายล่างชั้นที่ level (เฉพาะชื่อ/รหัสสมาชิก/วันที่เป็นนักธุรกิจ/สถานะ)
     */
    public function level(Request $request): JsonResponse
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

        $member = MlmMember::where('user_id', $request->user()->id)->first();
        if (! $member) {
            return response()->json(['success' => false, 'message' => 'บัญชีนี้ยังไม่ได้เป็นสมาชิกสายงาน'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->tree->levelMembers($member, (int) $validated['level'], (int) ($validated['page'] ?? 1)),
        ]);
    }

    /**
     * ผู้บริโภคอัปเกรดตัวเองเป็นนักธุรกิจ (idempotent — เป็นอยู่แล้วได้ข้อความแจ้งเฉยๆ)
     */
    public function upgrade(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'referral_code' => ['nullable', 'string', 'max:64'],
        ], [
            'referral_code.string' => 'รหัสผู้แนะนำไม่ถูกต้อง',
            'referral_code.max' => 'รหัสผู้แนะนำยาวเกินไป',
        ]);

        // ValidationException (รหัสใช้ไม่ได้) → Laravel ส่งกลับฟอร์มพร้อมข้อความ / 422 ถ้าขอ JSON
        $result = app(BusinessUpgrade::class)->run($request->user(), $validated['referral_code'] ?? null);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'status' => $result['status'],
                'message' => $result['message'],
            ]);
        }

        // กดจากการ์ดบนแดชบอร์ด → กลับไปหน้าเดิม (การ์ดหายไปแล้ว)
        return redirect(LocalRedirect::sanitize($request->input('back')) ?? route('user.mlm.management'))
            ->with($result['status'] === 'upgraded' ? 'success' : 'info', $result['message']);
    }
}
