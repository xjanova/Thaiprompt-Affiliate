<?php

namespace App\Http\Controllers\FreshMarket;

use App\Exceptions\FreshMarketException;
use App\Exceptions\HandoverException;
use App\Http\Controllers\Controller;
use App\Models\BrandErrand;
use App\Models\ShopBrandBranch;
use App\Services\BrandErrandService;
use App\Services\DeliveryFeeCalculator;
use App\Services\Rider\HandoverService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * หน้าเว็บผู้ซื้อ: ฝากไรเดอร์ซื้อของจากสาขาแบรนด์
 */
class BrandErrandController extends Controller
{
    public function __construct(
        private readonly BrandErrandService $errands,
        private readonly HandoverService $handovers,
    ) {}

    public function index(Request $request)
    {
        return view('taladsod.errands.index', [
            'errands' => BrandErrand::with('brand', 'branch')->where('buyer_id', $request->user()->id)->latest('id')->paginate(15),
        ]);
    }

    public function create(Request $request, ShopBrandBranch $branch, WalletService $wallets, DeliveryFeeCalculator $fees)
    {
        abort_unless($this->errands->enabled() && $branch->is_active && $branch->brand?->is_active, 404);

        return view('taladsod.errands.create', [
            'branch' => $branch,
            'balance' => round((float) $wallets->getOrCreateWallet($request->user())->balance, 2),
            'maxBudget' => $fees->floatSetting('rider.errand_max_budget'),
            'detourFreeKm' => $fees->floatSetting('rider.errand_detour_free_km'),
            'approveMinutes' => $fees->intSetting('rider.errand_approve_minutes'),
        ]);
    }

    public function quote(Request $request, ShopBrandBranch $branch): JsonResponse
    {
        $data = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ], ['*' => 'กรุณาปักหมุดจุดส่งบนแผนที่']);

        return $this->json(fn () => $this->errands->quote($request->user(), $branch, (float) $data['lat'], (float) $data['lng']));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'quote_ref' => 'required|uuid',
            'items' => 'required|array|min:1|max:15',
            'items.*.name' => 'required|string|max:120',
            'items.*.qty' => 'required|integer|min:1|max:50',
            'items.*.note' => 'nullable|string|max:120',
            'budget' => 'required|numeric|min:1',
            'tip' => 'nullable|numeric|min:0|max:2000',
            'address' => 'required|string|min:5|max:500',
            'note' => 'nullable|string|max:500',
        ], [
            'quote_ref.*' => 'กรุณากดคิดค่าส่งก่อนสั่ง',
            'items.required' => 'กรุณาใส่รายการที่ต้องการอย่างน้อย 1 รายการ',
            'items.max' => 'ใส่ได้ไม่เกิน 15 รายการต่อครั้ง',
            'items.*.name.*' => 'กรุณาใส่ชื่อสินค้าให้ครบทุกรายการ (ไม่เกิน 120 ตัวอักษร)',
            'items.*.qty.*' => 'จำนวนต้องอยู่ระหว่าง 1 ถึง 50',
            'items.*.note.*' => 'หมายเหตุสินค้ายาวเกินไป',
            'budget.*' => 'กรุณาใส่งบค่าสินค้า',
            'tip.*' => 'ทิปต้องอยู่ระหว่าง 0 ถึง 2,000 บาท',
            'address.*' => 'กรุณาใส่ที่อยู่ให้ไรเดอร์หาเจอ',
            'note.*' => 'หมายเหตุยาวเกินไป',
        ]);

        return $this->json(fn () => ['url' => route('taladsod.errands.show', $this->errands->place($request->user(), $data))]);
    }

    public function show(Request $request, BrandErrand $errand)
    {
        $this->own($request, $errand);
        $errand->load('brand', 'branch', 'rider.user', 'riderJob');

        $handover = null;
        if ($errand->status === BrandErrand::STATUS_DELIVERING) {
            $handover = rescue(fn () => $this->handovers->buyerView($request->user(), HandoverService::SOURCE_BRAND_ERRAND, $errand->id)['handover']);
        }

        return view('taladsod.errands.show', [
            'errand' => $errand,
            'handover' => $handover,
            'receiptUrl' => $errand->riderJob?->pickupProofUrl(),
            'compensation' => in_array($errand->status, [BrandErrand::STATUS_ACCEPTED, BrandErrand::STATUS_PRICED], true) ? $this->errands->compensationFor($errand) : 0.0,
        ]);
    }

    /**
     * หน้ารายละเอียดถามซ้ำ — version เปลี่ยน = โหลดหน้าใหม่
     */
    public function status(Request $request, BrandErrand $errand): JsonResponse
    {
        $this->own($request, $errand);

        return response()->json(['success' => true, 'data' => ['version' => self::version($errand), 'done' => $errand->isTerminal()]]);
    }

    public static function version(BrandErrand $errand): string
    {
        return $errand->status.':'.$errand->item_price.':'.$errand->service_fee.':'.$errand->escrow_status.':'.$errand->riderJob?->status;
    }

    public function approve(Request $request, BrandErrand $errand): RedirectResponse
    {
        $data = $request->validate(['price' => 'required|numeric', 'service_fee' => 'required|numeric'], ['*' => 'กรุณารีเฟรชหน้าแล้วลองใหม่']);

        return $this->back($errand, 'ยืนยันราคาแล้ว ไรเดอร์กำลังซื้อของให้คุณ', fn () => $this->errands->approvePrice($request->user(), $errand, (float) $data['price'], (float) $data['service_fee']));
    }

    public function cancel(Request $request, BrandErrand $errand): RedirectResponse
    {
        return $this->back($errand, 'ยกเลิกแล้ว เงินคืนเข้ากระเป๋าเรียบร้อย', fn () => $this->errands->cancelByBuyer($request->user(), $errand));
    }

    public function received(Request $request, BrandErrand $errand): RedirectResponse
    {
        return $this->back($errand, 'ยืนยันรับของเรียบร้อย ขอบคุณที่ใช้บริการ', fn () => $this->handovers->buyerConfirmReceived($request->user(), HandoverService::SOURCE_BRAND_ERRAND, $errand->id));
    }

    public function dispute(Request $request, BrandErrand $errand): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(HandoverService::DISPUTE_REASONS)],
            'note' => 'nullable|string|max:1000|required_if:reason,other',
        ], ['reason.*' => 'กรุณาเลือกปัญหาที่พบ', 'note.*' => 'กรุณาบอกรายละเอียดเพิ่มเติม']);

        return $this->back($errand, 'ส่งเรื่องให้ทีมงานตรวจสอบแล้ว ระบบพักเงินไว้จนกว่าจะได้ข้อสรุป',
            fn () => $this->handovers->buyerDispute($request->user(), HandoverService::SOURCE_BRAND_ERRAND, $errand->id, $data['reason'], $data['note'] ?? null));
    }

    private function own(Request $request, BrandErrand $errand): void
    {
        abort_unless((int) $errand->buyer_id === (int) $request->user()->id, 404);
    }

    private function json(callable $do): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => $do(), 'message' => 'สำเร็จ']);
        } catch (FreshMarketException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode(), 'message' => $e->getMessage()], $e->httpStatus());
        }
    }

    private function back(BrandErrand $errand, string $message, callable $do): RedirectResponse
    {
        $to = redirect()->route('taladsod.errands.show', $errand);
        try {
            $do();
        } catch (FreshMarketException|HandoverException|\App\Exceptions\RiderJobException $e) {
            return $to->with('error', $e->getMessage());
        }

        return $to->with('success', $message);
    }
}
