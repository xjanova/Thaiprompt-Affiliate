<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmProspect;
use App\Services\MlmProspectService;
use Illuminate\Http\Request;

class MlmProspectController extends Controller
{
    public function __construct(
        private MlmProspectService $prospectService
    ) {}

    /**
     * รายการผู้มุ่งหวังทั้งหมด
     *
     * ตัวกรองใช้ filled() — เลือก "ทั้งหมด" (ค่าว่าง) ต้องไม่กรอง
     * (เดิมใช้ has() → ส่ง status= ว่างมา กลายเป็น where status = NULL แล้วไม่เจออะไรเลย)
     */
    public function index(Request $request)
    {
        $query = MlmProspect::with(['sponsorUser', 'sponsorMember.user', 'registeredUser'])
            ->orderBy('created_at', 'desc');

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        // กรองตามผู้แนะนำ
        if ($request->filled('sponsor_id')) {
            $query->where('sponsor_user_id', $request->input('sponsor_id'));
        }

        // ค้นหา
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('line_display_name', 'like', "%{$search}%")
                    ->orWhere('referral_token', 'like', "%{$search}%")
                    ->orWhere('line_user_id', 'like', "%{$search}%");
            });
        }

        // คงตัวกรองไว้ตอนเปลี่ยนหน้า
        $prospects = $query->paginate(50)->withQueryString();

        // สถิติทั้งตาราง (query เดียว) — รวม "ยกเลิก" ด้วย ยอดรวมจึงตรงกับผลรวมแต่ละสถานะ
        $byStatus = MlmProspect::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $stats = ['total' => (int) $byStatus->sum()];
        foreach (['pending', 'in_progress', 'completed', 'expired', 'cancelled'] as $status) {
            $stats[$status] = (int) ($byStatus[$status] ?? 0);
        }

        return view('admin.mlm-prospects.index', compact('prospects', 'stats'));
    }

    /**
     * รายละเอียดผู้มุ่งหวัง
     */
    public function show($id)
    {
        // sponsorMember.user — สมาชิก MLM ไม่มีคอลัมน์ชื่อ ชื่ออยู่ที่บัญชีผู้ใช้
        $prospect = MlmProspect::with(['sponsorUser', 'sponsorMember.user', 'registeredUser'])
            ->findOrFail($id);

        return view('admin.mlm-prospects.show', compact('prospect'));
    }

    /**
     * สั่งหมดอายุผู้มุ่งหวังที่เลยเวลาล็อกแล้ว (กดเองจากหน้ารายการ)
     */
    public function expireOld()
    {
        $count = $this->prospectService->expireOldProspects();

        return redirect()->back()
            ->with('success', "หมดอายุผู้มุ่งหวัง {$count} รายการ");
    }
}
