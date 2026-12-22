<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartyBan;
use App\Models\PartyBlock;
use App\Models\PartyReport;
use App\Models\User;
use App\Services\Moderation\ModerationException;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyModerationService;
use App\Services\Moderation\PartyReputationService;
use App\Services\Moderation\PartyResolver;
use App\Support\AdminErrorText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * แอดมิน: รายงาน / บล็อก / แบน ข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - เห็นรายงานทั้งหมด กรองสถานะ/บทบาท/หมวด/ผู้ใช้ · ตัดสิน upheld / dismissed / voided (ปลดคะแนน) + ปรับคะแนน
 * - แบน/ปลดแบนผู้ใช้รายบทบาท (ไรเดอร์ → ระงับบัญชีไรเดอร์ด้วย)
 * - เห็นการบล็อกทั้งหมด + หน้าโปรไฟล์คะแนนรายคน
 */
class PartyModerationController extends Controller
{
    public function __construct(
        private readonly PartyModerationService $moderation,
        private readonly PartyReputationService $reputation,
        private readonly PartyResolver $resolver,
    ) {}

    /**
     * รายการรายงาน (admin.moderation.reports.index)
     */
    public function reports(Request $request): View
    {
        $filters = [
            'status' => in_array($request->query('status'), PartyCatalog::STATUSES, true) ? $request->query('status') : null,
            'role' => PartyCatalog::isRole($request->query('role')) ? $request->query('role') : null,
            'category' => is_string($request->query('category')) ? mb_substr($request->query('category'), 0, 40) : null,
            'user_id' => (int) $request->query('user_id') ?: null,
        ];

        $reports = PartyReport::query()
            ->with(['reporter:id,name', 'target:id,name', 'admin:id,name'])
            ->when($filters['status'], fn ($q, $v) => $q->where('status', $v))
            ->when($filters['role'], fn ($q, $v) => $q->where('target_role', $v))
            ->when($filters['category'], fn ($q, $v) => $q->where('category', $v))
            ->when($filters['user_id'], fn ($q, $v) => $q->where(fn ($w) => $w->where('target_user_id', $v)->orWhere('reporter_user_id', $v)))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $counts = PartyReport::query()
            ->selectRaw('status, COUNT(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->map(fn ($c) => (int) $c)
            ->all();

        return view('admin.moderation.reports.index', [
            'reports' => $reports,
            'filters' => $filters,
            'counts' => $counts,
            'activeBans' => PartyBan::active()->count(),
            'blocksTotal' => PartyBlock::count(),
            'pageTitle' => 'รายงาน & แบน ข้ามฝ่าย',
        ]);
    }

    /**
     * รายละเอียดรายงาน (admin.moderation.reports.show)
     */
    public function showReport(PartyReport $report): View
    {
        $report->load(['reporter:id,name,email,phone', 'target:id,name,email,phone', 'admin:id,name']);

        return view('admin.moderation.reports.show', [
            'report' => $report,
            'targetReputation' => $this->reputation->summaryFor($report->target_user_id, $report->target_role),
            'reporterReputation' => $this->reputation->summaryFor($report->reporter_user_id, $report->reporter_role),
            'targetBanned' => $this->moderation->isPlatformBanned($report->target_user_id, $report->target_role),
            'otherReports' => PartyReport::where('target_user_id', $report->target_user_id)
                ->where('target_role', $report->target_role)
                ->whereKeyNot($report->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'defaultPoints' => PartyCatalog::categoryPoints($report->target_role, $report->category),
            'pageTitle' => 'รายงาน #'.$report->id,
        ]);
    }

    /**
     * ตัดสินรายงาน (admin.moderation.reports.resolve)
     */
    public function resolve(Request $request, PartyReport $report): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([PartyCatalog::STATUS_UPHELD, PartyCatalog::STATUS_DISMISSED, PartyCatalog::STATUS_VOIDED])],
            'penalty_points' => ['nullable', 'integer', 'min:0', 'max:100'],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'status.required' => 'กรุณาเลือกผลการตัดสิน',
            'status.in' => 'ผลการตัดสินไม่ถูกต้อง',
            'penalty_points.integer' => 'คะแนนต้องเป็นตัวเลข',
            'penalty_points.max' => 'หักได้ไม่เกิน 100 คะแนน',
            'admin_note.max' => 'บันทึกยาวเกินไป (ไม่เกิน 1000 ตัวอักษร)',
        ]);

        try {
            $this->moderation->adminResolve(
                $report,
                Auth::user(),
                $data['status'],
                isset($data['penalty_points']) ? (int) $data['penalty_points'] : null,
                $data['admin_note'] ?? null,
            );
        } catch (ModerationException $e) {
            return back()->with('error', AdminErrorText::from($e));
        } catch (\Throwable $e) {
            Log::error('Admin moderation: resolve failed', ['report_id' => $report->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'บันทึกผลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        $label = PartyCatalog::STATUS_LABELS[$data['status']];

        return redirect()->route('admin.moderation.reports.show', $report)->with('success', 'บันทึกผล "'.$label.'" แล้ว');
    }

    /**
     * รายการแบน (admin.moderation.bans.index)
     */
    public function bans(Request $request): View
    {
        $showLifted = $request->boolean('history');

        $bans = PartyBan::query()
            ->with(['user:id,name,email', 'admin:id,name', 'lifter:id,name'])
            ->when(! $showLifted, fn ($q) => $q->active())
            ->when(PartyCatalog::isRole($request->query('role')), fn ($q) => $q->where('role', $request->query('role')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.moderation.bans.index', [
            'bans' => $bans,
            'showLifted' => $showLifted,
            'role' => PartyCatalog::isRole($request->query('role')) ? $request->query('role') : null,
            'pageTitle' => 'แบนผู้ซื้อ/ร้าน/ไรเดอร์',
        ]);
    }

    /**
     * แบน (admin.moderation.bans.store)
     */
    public function ban(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role' => ['required', Rule::in(PartyCatalog::ROLES)],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ], [
            'user_id.required' => 'กรุณาระบุผู้ใช้',
            'user_id.exists' => 'ไม่พบผู้ใช้',
            'role.required' => 'กรุณาเลือกบทบาทที่จะแบน',
            'role.in' => 'บทบาทไม่ถูกต้อง',
            'reason.required' => 'กรุณาระบุเหตุผลที่แบน',
            'reason.min' => 'กรุณาระบุเหตุผลให้ชัดเจน',
            'reason.max' => 'เหตุผลยาวเกินไป (ไม่เกิน 500 ตัวอักษร)',
            'days.min' => 'จำนวนวันต้องตั้งแต่ 1 วัน',
            'days.max' => 'จำนวนวันมากเกินไป (เว้นว่าง = ถาวร)',
        ]);

        try {
            $until = ! empty($data['days']) ? Carbon::now()->addDays((int) $data['days']) : null;
            $this->moderation->ban((int) $data['user_id'], $data['role'], Auth::user(), $data['reason'], $until);
        } catch (ModerationException $e) {
            return back()->with('error', AdminErrorText::from($e));
        } catch (\Throwable $e) {
            Log::error('Admin moderation: ban failed', ['user_id' => $data['user_id'], 'error' => $e->getMessage()]);

            return back()->with('error', 'แบนไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return back()->with('success', 'แบน'.PartyCatalog::roleLabel($data['role']).'แล้ว'.($data['role'] === PartyCatalog::ROLE_RIDER ? ' (ระงับบัญชีไรเดอร์ + คืนงานค้างเข้าคิวแล้ว)' : ''));
    }

    /**
     * ปลดแบน (admin.moderation.bans.lift)
     */
    public function unban(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'min:1'],
            'role' => ['required', Rule::in(PartyCatalog::ROLES)],
        ], [
            'user_id.required' => 'กรุณาระบุผู้ใช้',
            'role.required' => 'กรุณาเลือกบทบาท',
            'role.in' => 'บทบาทไม่ถูกต้อง',
        ]);

        try {
            $lifted = $this->moderation->unban((int) $data['user_id'], $data['role'], Auth::user());
        } catch (\Throwable $e) {
            Log::error('Admin moderation: unban failed', ['user_id' => $data['user_id'], 'error' => $e->getMessage()]);

            return back()->with('error', 'ปลดแบนไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return back()->with($lifted ? 'success' : 'error', $lifted ? 'ปลดแบนแล้ว' : 'ผู้ใช้นี้ไม่ได้ถูกแบนในบทบาทนี้');
    }

    /**
     * การบล็อกทั้งหมด (admin.moderation.blocks.index)
     */
    public function blocks(Request $request): View
    {
        $userId = (int) $request->query('user_id') ?: null;
        $role = PartyCatalog::isRole($request->query('role')) ? $request->query('role') : null;

        $blocks = PartyBlock::query()
            ->with(['blocker:id,name', 'blocked:id,name'])
            ->when($userId, fn ($q, $v) => $q->where(fn ($w) => $w->where('blocker_user_id', $v)->orWhere('blocked_user_id', $v)))
            ->when($role, fn ($q, $v) => $q->where('blocked_role', $v))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.moderation.blocks.index', [
            'blocks' => $blocks,
            'userId' => $userId,
            'role' => $role,
            'pageTitle' => 'การบล็อกข้ามฝ่าย',
        ]);
    }

    /**
     * ลบการบล็อก (admin.moderation.blocks.destroy)
     */
    public function destroyBlock(PartyBlock $block): RedirectResponse
    {
        Log::info('Admin moderation: block removed', ['block_id' => $block->id, 'admin_id' => Auth::id()]);
        $block->delete();

        return back()->with('success', 'ลบการบล็อกแล้ว');
    }

    /**
     * โปรไฟล์คะแนนรายคนรายบทบาท (admin.moderation.party)
     */
    public function party(string $role, User $user): View
    {
        abort_unless(PartyCatalog::isRole($role), 404);

        return view('admin.moderation.party', [
            'role' => $role,
            'subject' => $user,
            'displayName' => $this->resolver->displayNames([$user->id], $role)[$user->id] ?? $user->name,
            'summary' => $this->reputation->summaryFor((int) $user->id, $role),
            'hasRole' => $this->resolver->hasRole((int) $user->id, $role),
            'reportsAgainst' => PartyReport::with('reporter:id,name')->where('target_user_id', $user->id)->where('target_role', $role)->latest('id')->limit(50)->get(),
            'reportsBy' => PartyReport::with('target:id,name')->where('reporter_user_id', $user->id)->latest('id')->limit(20)->get(),
            'blocksBy' => PartyBlock::with('blocked:id,name')->where('blocker_user_id', $user->id)->where('blocker_role', $role)->latest('id')->limit(50)->get(),
            'blockedBy' => PartyBlock::with('blocker:id,name')->where('blocked_user_id', $user->id)->where('blocked_role', $role)->latest('id')->limit(50)->get(),
            'bans' => PartyBan::with(['admin:id,name', 'lifter:id,name'])->where('user_id', $user->id)->where('role', $role)->latest('id')->get(),
            'pageTitle' => 'คะแนน'.PartyCatalog::roleLabel($role).': '.$user->name,
        ]);
    }
}
