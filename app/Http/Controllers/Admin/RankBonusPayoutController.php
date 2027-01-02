<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformWallet;
use App\Models\RankBonusPayout;
use App\Models\RankPromotion;
use App\Services\RankBonusPayoutService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * อนุมัติโบนัสยศ และดูแลกองโบนัสยศ
 *
 * สิทธิ์ใช้กติกาเดียวกับการอนุมัติเลื่อนยศ (RankPromotionPolicy) · ย้ายเงินเข้าออกกอง = ผู้ดูแลสูงสุดเท่านั้น
 */
class RankBonusPayoutController extends Controller
{
    public function __construct(private RankBonusPayoutService $payouts) {}

    /**
     * รายการคำขอ + ยอดกองโบนัสยศ
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', RankPromotion::class);

        $status = in_array($request->query('status'), [RankBonusPayout::PENDING, RankBonusPayout::PAID, RankBonusPayout::REJECTED], true)
            ? $request->query('status') : '';

        return view('admin.ranks.bonus-payouts', [
            'payouts' => RankBonusPayout::with(['user', 'rank', 'decider'])
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(20)->withQueryString(),
            'totals' => RankBonusPayout::query()->selectRaw('status, COUNT(*) as n, SUM(amount) as amount')
                ->groupBy('status')->toBase()->get()->keyBy('status'),
            'status' => $status,
            'fund' => PlatformWallet::getRankBonusWallet()->refresh(),
            'feeBalance' => (float) PlatformWallet::getFeeWallet()->refresh()->balance,
            'canMoveFund' => (bool) $request->user()->is_super_admin,
        ]);
    }

    /**
     * อนุมัติและจ่ายจากกองโบนัสยศ
     */
    public function approve(Request $request, RankBonusPayout $payout): RedirectResponse
    {
        $this->authorize('viewAny', RankPromotion::class);

        try {
            $paid = $this->payouts->approve((int) $payout->id, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'จ่ายโบนัสยศ ฿'.number_format((float) $paid->amount, 2).' เข้ากระเป๋าสมาชิกแล้ว');
    }

    /**
     * ไม่จ่ายโบนัสก้อนนี้
     */
    public function reject(Request $request, RankBonusPayout $payout): RedirectResponse
    {
        $this->authorize('viewAny', RankPromotion::class);

        $data = $request->validate(['reason' => 'required|string|max:500'], ['reason.required' => 'กรุณาใส่เหตุผลที่ไม่จ่าย']);

        return $this->payouts->reject((int) $payout->id, $request->user(), $data['reason'])
            ? back()->with('success', 'บันทึกว่าไม่จ่ายโบนัสนี้แล้ว')
            : back()->with('error', 'คำขอนี้ไม่ได้รออนุมัติแล้ว');
    }

    /**
     * เติมเงินเข้ากอง หรือคืนเงินจากกองกลับกระเป๋าค่าธรรมเนียม
     */
    public function moveFund(Request $request): RedirectResponse
    {
        abort_unless((bool) $request->user()->is_super_admin, 403);

        $data = $request->validate([
            'direction' => 'required|in:in,out',
            'amount' => 'required|numeric|decimal:0,2|min:1|max:99999999',
            'note' => 'nullable|string|max:200',
            'form_id' => 'required|uuid',
        ], [
            'amount.*' => 'กรุณาใส่จำนวนเงินตั้งแต่ 1 บาท ทศนิยมไม่เกิน 2 ตำแหน่ง',
        ]);

        // ฟอร์มเดียวกันย้ายเงินได้ครั้งเดียว (กดซ้ำ / รีเฟรชแล้วส่งซ้ำ)
        $key = 'rank-bonus-fund-move:'.$data['form_id'];
        if (! Cache::add($key, 1, now()->addDay())) {
            return back()->with('error', 'รายการนี้ส่งไปแล้ว ดูยอดกองล่าสุดด้านบน');
        }

        try {
            $this->payouts->moveFund((float) $data['amount'], $data['direction'] === 'in', $request->user(), $data['note'] ?? null);
        } catch (DomainException $e) {
            return back()->withInput($request->except('form_id'))->with('error', $e->getMessage());
        }

        return back()->with('success', ($data['direction'] === 'in' ? 'เติมกองโบนัสยศ' : 'คืนเงินจากกองโบนัสยศ').' ฿'.number_format((float) $data['amount'], 2).' แล้ว');
    }
}
