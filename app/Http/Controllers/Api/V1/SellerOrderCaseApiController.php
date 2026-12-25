<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ShopException;
use App\Http\Controllers\Api\V1\Concerns\SellerAppResponses;
use App\Http\Controllers\Controller;
use App\Models\ShopOrderCase;
use App\Services\Shop\ShopOrderCaseService;
use App\Support\Shop\ShopDeclineReasons;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * แอป (ฝั่งร้าน): เหตุผลปฏิเสธออเดอร์ + ออเดอร์ที่ต้องชี้แจง — ใช้ได้ทั้งร้าน e-commerce และร้านตลาดไทยพร้อม
 *
 * เห็นเฉพาะเรื่องของผู้ขายที่ล็อกอินอยู่ (เรื่องของร้านอื่น = 404) จึงไม่ต้องมีร้าน e-commerce ก็เรียกได้
 */
class SellerOrderCaseApiController extends Controller
{
    use SellerAppResponses;

    public function __construct(private readonly ShopOrderCaseService $cases) {}

    /**
     * GET /api/v1/seller/decline-reasons
     */
    public function reasons(): JsonResponse
    {
        return $this->ok($this->reasonCatalogue());
    }

    /**
     * GET /api/v1/seller/order-cases?filter=all|needs_reason|reviewing|decided&source=shop|fresh-market&order_id=&page=&per_page=
     * source + order_id = เรื่องของออเดอร์ใบเดียว (หน้ารายละเอียดออเดอร์ในแอป)
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->validateOrFail($request, [
            'filter' => 'nullable|in:all,needs_reason,reviewing,decided',
            'source' => 'nullable|required_with:order_id|in:shop,fresh-market',
            'order_id' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:50',
        ], ['filter.in' => 'ตัวกรองไม่ถูกต้อง', 'source.*' => 'ชนิดร้านไม่ถูกต้อง', 'order_id.*' => 'เลขออเดอร์ไม่ถูกต้อง']);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        $userId = (int) $request->user()->id;
        $page = $this->cases->sellerQuery($userId, $data['filter'] ?? null)
            ->when($data['source'] ?? null, fn ($query, $source) => $query->where('source_type', $source === 'shop' ? ShopOrderCase::SOURCE_ORDER : ShopOrderCase::SOURCE_FRESH))
            ->when($data['order_id'] ?? null, fn ($query, $orderId) => $query->where('source_id', (int) $orderId))
            ->paginate((int) ($data['per_page'] ?? 20));

        return $this->ok([
            'cases' => $page->getCollection()->map(fn (ShopOrderCase $case) => $this->present($case))->all(),
            'needs_reason_count' => $this->cases->needsReasonCount($userId),
        ] + $this->reasonCatalogue(), 'สำเร็จ', 200, [
            'pagination' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    /**
     * POST /api/v1/seller/order-cases/{caseId}/reason  body: { reason_code?, reason? }
     */
    public function reason(Request $request, int $caseId): JsonResponse
    {
        $data = $this->validateOrFail($request, ShopDeclineReasons::rules(), ShopDeclineReasons::messages());
        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            $case = $this->cases->giveReason($caseId, $request->user(), $data['reason_code'] ?? null, $data['reason'] ?? null);
        } catch (ShopException $e) {
            return $e->toJsonResponse();
        } catch (\Throwable $e) {
            Log::error('Seller order case API: ส่งเหตุผลไม่สำเร็จ', ['case_id' => $caseId, 'error' => $e->getMessage()]);

            return $this->fail('SERVER_ERROR', 'ส่งเหตุผลไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 500);
        }

        return $this->ok($this->present($case), 'ส่งเหตุผลแล้ว แอดมินจะพิจารณาและแจ้งผลให้ทราบ');
    }

    /**
     * @return array{reasons: array<int, array{code: string, label: string, needs_text: bool}>, min_text: int, max_text: int, paid_warning: string}
     */
    private function reasonCatalogue(): array
    {
        return [
            'reasons' => ShopDeclineReasons::options(),
            'min_text' => ShopDeclineReasons::MIN_TEXT,
            'max_text' => ShopDeclineReasons::MAX_TEXT,
            'paid_warning' => ShopDeclineReasons::PAID_WARNING,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ShopOrderCase $case): array
    {
        return [
            'id' => (int) $case->id,
            'source' => $case->sourceAlias(),
            'order_id' => (int) $case->source_id,
            'order_number' => $case->order_no,
            'shop_name' => $case->shopName(),
            'kind' => $case->kind,
            'kind_label' => $case->kindLabel(),
            'status' => $case->status,
            'status_label' => $case->statusLabel(),
            'message' => $case->sellerMessage(),
            'amount' => (float) $case->amount,
            'waited_minutes' => $case->waited_minutes,
            'reason_code' => $case->reason_code,
            'reason' => $case->reasonDisplay(),
            'can_give_reason' => $case->canGiveReason(),
            'reason_deadline_at' => $case->reasonDeadline()?->toIso8601String(),
            'penalty_stars' => $case->penalty_stars,
            'admin_note' => $case->isDecided() || $case->status === ShopOrderCase::STATUS_VOIDED ? $case->admin_note : null,
            'resolved_at' => $case->resolved_at?->toIso8601String(),
            'created_at' => $case->created_at?->toIso8601String(),
        ];
    }
}
