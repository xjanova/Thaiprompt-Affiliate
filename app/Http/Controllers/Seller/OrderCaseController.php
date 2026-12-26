<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\ShopException;
use App\Http\Controllers\Controller;
use App\Models\FreshMarketSeller;
use App\Services\Shop\ShopOrderCaseService;
use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * ร้าน: ออเดอร์ที่ต้องชี้แจง (จ่ายเงินแล้วแต่ร้านปฏิเสธ/ไม่กดรับ) — ร้าน e-commerce และร้านตลาดไทยพร้อม
 *
 * เห็นเฉพาะเรื่องของผู้ขายที่ล็อกอินอยู่ · เรื่องของร้านอื่น = 404
 */
class OrderCaseController extends Controller
{
    /** ตัวกรอง => ป้ายแท็บ */
    public const FILTERS = [
        'all' => 'ทั้งหมด',
        'needs_reason' => 'ต้องเขียนเหตุผล',
        'reviewing' => 'รอแอดมินพิจารณา',
        'decided' => 'พิจารณาแล้ว',
    ];

    public function __construct(private readonly ShopOrderCaseService $cases) {}

    /** หน้าในแผงร้าน e-commerce (seller.order-cases.index) */
    public function index(Request $request): View
    {
        return $this->page($request, 'seller.order-cases.index', 'seller.order-cases.reason', null);
    }

    /** หน้าเดียวกันในเมนูร้านตลาดไทยพร้อม (taladsod.seller.order-cases) */
    public function freshMarketIndex(Request $request): View
    {
        return $this->page($request, 'taladsod.seller.order-cases', 'taladsod.seller.order-cases.reason', $this->freshMarketSeller($request));
    }

    /** ส่งเหตุผล (seller.order-cases.reason) */
    public function reason(Request $request, int $caseId): RedirectResponse
    {
        return $this->saveReason($request, $caseId, 'seller.order-cases.index');
    }

    /** ส่งเหตุผลจากหน้าตลาดไทยพร้อม (taladsod.seller.order-cases.reason) */
    public function freshMarketReason(Request $request, int $caseId): RedirectResponse
    {
        $this->freshMarketSeller($request);

        return $this->saveReason($request, $caseId, 'taladsod.seller.order-cases');
    }

    /**
     * หน้าเดียวกันทั้งสองทาง: $seller มีค่า = เปิดจากเมนูร้านตลาดไทยพร้อม (เปลือกสมาชิก + แถบเมนูร้านตลาดไทยพร้อม)
     */
    private function page(Request $request, string $listRoute, string $reasonRoute, ?FreshMarketSeller $seller): View
    {
        $filter = $request->query('filter');
        $filter = is_string($filter) && isset(self::FILTERS[$filter]) ? $filter : 'all';
        $userId = (int) $request->user()->id;

        return view('seller.order-cases.index', [
            'layout' => $seller ? 'layouts.user-nova' : 'layouts.seller-nova',
            'seller' => $seller,
            'listRoute' => $listRoute,
            'reasonRoute' => $reasonRoute,
            'cases' => $this->cases->sellerQuery($userId, $filter)->paginate(15)->withQueryString(),
            'filter' => $filter,
            'filters' => self::FILTERS,
            'needsReason' => $this->cases->needsReasonCount($userId),
            'pageTitle' => 'ออเดอร์ที่ต้องชี้แจง',
        ]);
    }

    private function saveReason(Request $request, int $caseId, string $backTo): RedirectResponse
    {
        $data = $request->validate(ShopDeclineReasons::rules(), ShopDeclineReasons::messages());

        try {
            $this->cases->giveReason($caseId, $request->user(), $data['reason_code'] ?? null, $data['reason'] ?? null);
        } catch (ShopException $e) {
            abort_if($e->httpStatus === 404, 404);

            return redirect()->route($backTo)->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Seller order case: ส่งเหตุผลไม่สำเร็จ', ['case_id' => $caseId, 'error' => $e->getMessage()]);

            return redirect()->route($backTo)->withInput()->with('error', 'ส่งเหตุผลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return redirect()->route($backTo)->with('success', 'ส่งเหตุผลแล้ว แอดมินจะพิจารณาและแจ้งผลให้ทราบ');
    }

    private function freshMarketSeller(Request $request): FreshMarketSeller
    {
        $seller = FreshMarketSeller::where('user_id', $request->user()->id)->first();
        abort_unless($seller !== null, 403);

        return $seller;
    }
}
