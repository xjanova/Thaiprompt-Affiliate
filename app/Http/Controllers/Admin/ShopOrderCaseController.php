<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ShopException;
use App\Http\Controllers\Controller;
use App\Models\ShopOrderCase;
use App\Services\Shop\ShopOrderCaseService;
use App\Support\AdminErrorText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * แอดมิน: ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว
 *
 * ดูเหตุผลของร้าน → ตัดสิน "เหตุผลสมควร / ตักเตือน / ลดดาวร้าน" หรือยกเลิกผลที่ตัดสินไปแล้ว
 * กติกาทั้งหมดอยู่ใน ShopOrderCaseService (แอปแอดมินใช้ตัวเดียวกัน)
 */
class ShopOrderCaseController extends Controller
{
    /** แท็บที่เปิดครั้งแรก = คิวที่รอตัดสิน (ตัวเลขเดียวกับป้ายในเมนู) */
    private const DEFAULT_STATUS = ShopOrderCase::STATUS_OPEN;

    public function __construct(private readonly ShopOrderCaseService $cases) {}

    /**
     * รายการเรื่อง (admin.shop-order-cases.index)
     */
    public function index(Request $request): View
    {
        $status = $request->query('status', self::DEFAULT_STATUS);
        $filters = [
            'status' => is_string($status) && isset(ShopOrderCase::STATUSES[$status]) ? $status : null,
            'kind' => $this->pick($request->query('kind'), array_keys(ShopOrderCase::KINDS)),
            'shop_type' => $this->pick($request->query('shop_type'), [ShopOrderCase::SOURCE_ORDER, ShopOrderCase::SOURCE_FRESH]),
            'search' => is_string($request->query('q')) ? mb_substr($request->query('q'), 0, 100) : null,
        ];

        $cases = $this->cases->adminQuery($filters)->paginate(25)->withQueryString();

        return view('admin.shop-order-cases.index', [
            'cases' => $cases,
            'filters' => $filters,
            'counts' => ShopOrderCase::query()->toBase()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status')
                ->map(fn ($total) => (int) $total)
                ->all(),
            'recentCounts' => $this->cases->recentCounts($cases->getCollection()),
            'pageTitle' => 'ร้านปฏิเสธ/ไม่รับออเดอร์',
        ]);
    }

    /**
     * รายละเอียด + ตัดสิน (admin.shop-order-cases.show)
     */
    public function show(ShopOrderCase $case): View
    {
        $case->load(['vendorStore', 'freshMarketSeller', 'buyer:id,name', 'admin:id,name', 'sellerUser:id,name']);

        return view('admin.shop-order-cases.show', [
            'case' => $case,
            'rating' => $this->cases->ratingPreview($case),
            'recentCount' => $this->cases->recentCounts([$case])[$case->seller_user_id.':'.$case->source_type] ?? 0,
            'otherCases' => $case->seller_user_id === null ? collect() : ShopOrderCase::query()
                ->ownedBy($case->seller_user_id)
                ->where('source_type', $case->source_type)
                ->whereKeyNot($case->id)
                ->latest('id')
                ->limit(10)
                ->get(),
            'pageTitle' => 'ออเดอร์ #'.$case->order_no,
        ]);
    }

    /**
     * ตัดสินเรื่อง (admin.shop-order-cases.decide)
     */
    public function decide(Request $request, ShopOrderCase $case): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(array_keys(ShopOrderCaseService::DECISIONS))],
            'penalty_stars' => ['required_if:decision,penalize', 'nullable', 'integer', 'between:1,4'],
            'admin_note' => ['required_if:decision,warn,penalize', 'nullable', 'string', 'max:500'],
        ], self::messages());

        return $this->run($case, fn () => $this->cases->decide(
            (int) $case->id,
            $request->user(),
            $data['decision'],
            isset($data['penalty_stars']) ? (int) $data['penalty_stars'] : null,
            $data['admin_note'] ?? null
        ), 'บันทึกผลพิจารณาแล้ว', 'เรื่องนี้บันทึกผลนี้ไว้แล้ว');
    }

    /**
     * ยกเลิกผลพิจารณา + คืนดาวที่ลดไป (admin.shop-order-cases.void)
     */
    public function void(Request $request, ShopOrderCase $case): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['nullable', 'string', 'max:500']], self::messages());

        return $this->run(
            $case,
            fn () => $this->cases->void((int) $case->id, $request->user(), $data['admin_note'] ?? null),
            'ยกเลิกผลพิจารณาแล้ว',
            'เรื่องนี้ยกเลิกผลพิจารณาไปแล้ว'
        );
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'decision.*' => 'กรุณาเลือกผลพิจารณา',
            'penalty_stars.*' => 'กรุณาเลือกจำนวนดาว 1 ถึง 4',
            'admin_note.required_if' => 'กรุณาเขียนหมายเหตุถึงร้าน',
            'admin_note.string' => 'หมายเหตุต้องเป็นข้อความ',
            'admin_note.max' => 'หมายเหตุยาวได้ไม่เกิน 500 ตัวอักษร',
        ];
    }

    /**
     * @param  callable(): array{case: ShopOrderCase, already: bool}  $work
     */
    private function run(ShopOrderCase $case, callable $work, string $done, string $already): RedirectResponse
    {
        try {
            $result = $work();
        } catch (ShopException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', AdminErrorText::from($e, 'บันทึกผลไม่สำเร็จ'));
        }

        return redirect()->route('admin.shop-order-cases.show', $case->id)
            ->with('success', $result['already'] ? $already : $done);
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function pick(mixed $value, array $allowed): ?string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : null;
    }
}
