<?php

namespace App\Http\Controllers\Api\Admin\Approvals;

use App\Exceptions\ShopException;
use App\Http\Controllers\Admin\ShopOrderCaseController;
use App\Http\Controllers\Api\Admin\Approvals\Concerns\ApprovalResponses;
use App\Http\Controllers\Controller;
use App\Models\ShopOrderCase;
use App\Services\Shop\ShopOrderCaseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⚖️ แอปแอดมิน: ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว — ตรรกะเดียวกับหลังบ้านเว็บ Admin\ShopOrderCaseController
 *
 * ตัดสินซ้ำผลเดิม = 200 already_decided:true · ผลอื่นบนเรื่องที่ตัดสินแล้ว = 409 (ต้องยกเลิกผลก่อน)
 */
class ShopOrderCasesController extends Controller
{
    use ApprovalResponses;

    public function __construct(private readonly ShopOrderCaseService $cases) {}

    /**
     * GET /api/admin/approvals/shop-order-cases?status=open&kind=&shop_type=&search=&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->validateInput($request, [
            'status' => 'nullable|in:all,'.implode(',', array_keys(ShopOrderCase::STATUSES)),
            'kind' => 'nullable|in:'.implode(',', array_keys(ShopOrderCase::KINDS)),
            'shop_type' => 'nullable|in:'.ShopOrderCase::SOURCE_ORDER.','.ShopOrderCase::SOURCE_FRESH,
            'search' => 'nullable|string|max:100',
        ] + $this->pagingRules(), [
            'status.in' => 'สถานะไม่ถูกต้อง',
            'kind.in' => 'ประเภทเรื่องไม่ถูกต้อง',
            'shop_type.in' => 'ประเภทร้านไม่ถูกต้อง',
        ]);

        $status = (string) ($data['status'] ?? ShopOrderCase::STATUS_OPEN);
        $page = $this->cases->adminQuery(['status' => $status === 'all' ? null : $status] + $data)
            ->paginate((int) ($data['per_page'] ?? 20));
        $recent = $this->cases->recentCounts($page->getCollection());

        return $this->paged($page, $page->getCollection()->map(fn (ShopOrderCase $case) => $this->listItem($case, $recent))->all());
    }

    /**
     * GET /api/admin/approvals/shop-order-cases/{case}
     */
    public function show(ShopOrderCase $case): JsonResponse
    {
        $case->load(['vendorStore', 'freshMarketSeller', 'buyer', 'admin', 'sellerUser']);
        $rating = $this->cases->ratingPreview($case);

        return $this->ok($this->listItem($case, $this->cases->recentCounts([$case])) + [
            'seller' => $this->personRef($case->sellerUser),
            'rating' => $rating === null ? null : [
                'average' => $rating['average'],
                'count' => $rating['count'],
                // ดาวที่เลือกได้ + คะแนนเฉลี่ยหลังลด (ดาวที่ไม่ทำให้คะแนนลดลงไม่อยู่ในรายการ)
                'penalty_options' => collect($rating['after'])->map(fn (float $average, int $stars) => [
                    'stars' => $stars,
                    'average_after' => $average,
                ])->values()->all(),
            ],
            'history' => array_reverse(array_map(fn (array $row) => [
                'status' => (string) ($row['status'] ?? ''),
                'status_label' => ShopOrderCase::STATUSES[$row['status'] ?? ''] ?? '',
                'stars' => $row['stars'] ?? null,
                'note' => $row['note'] ?? null,
                'admin_name' => (string) ($row['admin_name'] ?? ''),
                'at' => $row['at'] ?? null,
            ], $case->decisions ?? [])),
            'actions' => [
                'can_decide' => $case->canBeDecided(),
                'can_void' => $case->isDecided(),
            ],
        ]);
    }

    /**
     * POST /api/admin/approvals/shop-order-cases/{case}/decide  body: { decision, penalty_stars?, admin_note? }
     */
    public function decide(Request $request, ShopOrderCase $case): JsonResponse
    {
        $data = $this->validateInput($request, [
            'decision' => 'required|in:'.implode(',', array_keys(ShopOrderCaseService::DECISIONS)),
            'penalty_stars' => 'required_if:decision,penalize|nullable|integer|between:1,4',
            'admin_note' => 'required_if:decision,warn,penalize|nullable|string|max:500',
        ], ShopOrderCaseController::messages());

        return $this->run('shop_order_case_decide', $case, fn () => $this->cases->decide(
            (int) $case->id,
            $request->user(),
            (string) $data['decision'],
            isset($data['penalty_stars']) ? (int) $data['penalty_stars'] : null,
            $data['admin_note'] ?? null
        ), 'บันทึกผลพิจารณาแล้ว', 'เรื่องนี้บันทึกผลนี้ไว้แล้ว');
    }

    /**
     * POST /api/admin/approvals/shop-order-cases/{case}/void  body: { admin_note? }
     */
    public function void(Request $request, ShopOrderCase $case): JsonResponse
    {
        $data = $this->validateInput($request, ['admin_note' => 'nullable|string|max:500'], ShopOrderCaseController::messages());

        return $this->run(
            'shop_order_case_void',
            $case,
            fn () => $this->cases->void((int) $case->id, $request->user(), $data['admin_note'] ?? null),
            'ยกเลิกผลพิจารณาแล้ว',
            'เรื่องนี้ยกเลิกผลพิจารณาไปแล้ว'
        );
    }

    /**
     * @param  callable(): array{case: ShopOrderCase, already: bool}  $work
     */
    private function run(string $action, ShopOrderCase $case, callable $work, string $done, string $already): JsonResponse
    {
        try {
            $result = $work();
        } catch (ShopException $e) {
            $fresh = $case->fresh();

            return $this->fail($e->getMessage(), $e->errorCode, $e->httpStatus, $fresh ? $this->result($fresh, false) : null);
        } catch (\Throwable $e) {
            return $this->serverError($action, $e, ['case_id' => $case->id]);
        }

        return $this->ok($this->result($result['case'], $result['already']), $result['already'] ? $already : $done);
    }

    /**
     * @return array<string, mixed>
     */
    private function result(ShopOrderCase $case, bool $already): array
    {
        return [
            'id' => (int) $case->id,
            'status' => $case->status,
            'status_label' => $case->statusLabel(),
            'penalty_stars' => $case->penalty_stars,
            'already_decided' => $already,
        ];
    }

    /**
     * @param  array<string, int>  $recent  ผลของ recentCounts()
     * @return array<string, mixed>
     */
    private function listItem(ShopOrderCase $case, array $recent): array
    {
        return [
            'id' => (int) $case->id,
            'status' => $case->status,
            'status_label' => $case->statusLabel(),
            'kind' => $case->kind,
            'kind_label' => $case->kindLabel(),
            'shop_type' => $case->source_type,
            'shop_type_label' => $case->shopTypeLabel(),
            'shop_name' => $case->shopName(),
            'order_id' => (int) $case->source_id,
            'order_number' => $case->order_no,
            'buyer' => $this->personRef($case->buyer),
            'amount' => (float) $case->amount,
            'waited_minutes' => $case->waited_minutes,
            'accepted_after_minutes' => $case->accepted_after_minutes,
            'reason_code' => $case->reason_code,
            'reason' => $case->reasonDisplay(),
            'reason_label' => $case->reasonLabel(),
            'reason_given_at' => $this->iso($case->reason_given_at),
            'channel' => $case->channel,
            'recent_case_count' => $recent[$case->seller_user_id.':'.$case->source_type] ?? 0,
            'penalty_stars' => $case->penalty_stars,
            'admin_note' => $case->admin_note,
            'admin_name' => $case->admin?->name,
            'resolved_at' => $this->iso($case->resolved_at),
            'created_at' => $this->iso($case->created_at),
            'opened_at' => $this->iso($case->opened_at),
            'waiting_minutes' => $case->status === ShopOrderCase::STATUS_OPEN ? $this->minutesSince($case->opened_at) : null,
        ];
    }
}
