<?php

namespace App\Http\Controllers\Api\Admin\Fortune;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\Fortune\FortuneReadingResource;
use App\Models\FortuneReading;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Admin Mobile API: Fortune Readings
 *
 * คืนรายการ readings (คำทำนาย) สำหรับ admin app
 */
class FortuneReadingsController extends Controller
{
    /**
     * GET /api/admin/fortune/readings
     *
     * Query: ?search=&is_paid=&response_type=&date_from=&date_to=&page=
     */
    public function index(Request $request): JsonResponse
    {
        $query = FortuneReading::query();

        // Filters
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('facebook_user_name', 'like', "%{$search}%")
                    ->orWhere('facebook_user_id', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_paid')) {
            $query->where('is_paid', $request->boolean('is_paid'));
        }

        if ($request->filled('response_type')) {
            $query->where('response_type', $request->input('response_type'));
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->input('date_to'));
        }

        $perPage = (int) $request->input('per_page', 20);
        $perPage = max(1, min(100, $perPage));

        $readings = $query->with('user')
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => FortuneReadingResource::collection($readings)->response()->getData(true),
        ]);
    }

    /**
     * GET /api/admin/fortune/readings/{reading}
     */
    public function show(FortuneReading $reading): JsonResponse
    {
        $reading->load('user');

        return response()->json([
            'success' => true,
            'data' => new FortuneReadingResource($reading),
        ]);
    }

    /**
     * GET /api/admin/fortune/readings/stats
     *
     * คืนสถิติแบ่งตามสถานะ
     */
    public function stats(): JsonResponse
    {
        try {
            $totalCount = FortuneReading::count();
            $paidCount = FortuneReading::where('is_paid', true)->count();
            $pendingCount = FortuneReading::whereNull('responded_at')->count();
            $deepCount = FortuneReading::where('reading_type', 'deep')->count();
            $totalRevenue = (float) FortuneReading::where('is_paid', true)->sum('amount_paid');

            return response()->json([
                'success' => true,
                'data' => [
                    'total' => $totalCount,
                    'paid' => $paidCount,
                    'pending' => $pendingCount,
                    'deep' => $deepCount,
                    'basic' => $totalCount - $deepCount,
                    'total_revenue_thb' => round($totalRevenue, 2),
                ],
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => true,
                'data' => [
                    'total' => 0, 'paid' => 0, 'pending' => 0,
                    'deep' => 0, 'basic' => 0, 'total_revenue_thb' => 0,
                ],
            ]);
        }
    }

    /**
     * POST /api/admin/fortune/readings/{reading}/mark-paid
     * Body: { amount?: number, note?: string }
     *
     * Admin override: mark a reading as paid without an SMS match. Updates
     * `is_paid` + `amount_paid` + `paid_at`. Does NOT touch payment_transactions
     * (those have their own lifecycle managed by PaymentService).
     *
     * 💸 (2026-05-24) Triggers the fortune-telling flow after marking paid:
     *   - Deep 39฿ → ProcessDeepFortuneReadingJob (async — AI gen + send to FB/LINE)
     *   - Celtic 99฿ → SmsPaymentService::handleCelticPaymentMatched (same path
     *     as the SMS auto-match flow, keeps Celtic state machine consistent)
     * Previously only flipped is_paid → customer never received their reading
     * when warroom admin approved manually. Now mirrors the Stripe webhook flow.
     */
    public function markPaid(FortuneReading $reading, Request $request): JsonResponse
    {
        $data = $request->validate([
            'amount' => 'nullable|numeric|min:0|max:100000',
            'note' => 'nullable|string|max:500',
        ]);

        // 🔒 (v3) กดซ้ำ/สองเครื่องพร้อมกัน — คำขอเดียวเท่านั้นที่ได้ทำ (เดิมเช็ค is_paid จากสำเนาในหน่วยความจำ
        //   สองคำขอผ่านด่านพร้อมกัน → Celtic ยิง handleCelticPaymentMatched สองรอบ = ลูกค้าได้ข้อความยืนยันซ้ำ)
        //   ใช้ cache lock แบบไม่รอ — ห้ามล็อกแถว DB ค้างข้ามการส่งข้อความหาลูกค้า (HTTP ช้าได้หลายวินาที)
        $lock = Cache::lock('admin-app:mark-paid:'.$reading->id, 30);
        if (! $lock->get()) {
            return response()->json([
                'success' => false,
                'error_code' => 'BUSY',
                'message' => 'บิลนี้กำลังถูกมาร์คจ่ายจากอีกเครื่อง — รอสักครู่แล้วรีเฟรช',
            ], 409);
        }

        try {
            return $this->markPaidLocked($reading, $request, $data);
        } finally {
            $lock->release();
        }
    }

    /**
     * ตัวทำงานของ markPaid — เรียกหลังได้ cache lock แล้วเท่านั้น
     *
     * @param  array<string, mixed>  $data
     */
    private function markPaidLocked(FortuneReading $reading, Request $request, array $data): JsonResponse
    {
        // อ่านแถวล่าสุดหลังได้ล็อก — คำขอที่มาก่อนอาจมาร์คจ่ายไปแล้ว
        $reading->refresh();

        if ($reading->is_paid) {
            return response()->json([
                'success' => false,
                'message' => 'บิลนี้ถูกมาร์คจ่ายแล้ว',
            ], 422);
        }

        if ($reading->isJuntraBill()) {
            return response()->json([
                'success' => false,
                'message' => FortuneReading::JUNTRA_PAID_ELSEWHERE,
            ], 422);
        }

        // 🩹 (v3) ยอดที่บันทึก = ยอดจริงของบิลใบนี้ — เดิมบิลที่ amount_paid = 0 ถูกบันทึกเป็น 49 ตายตัว
        //   (ไม่มีแพคเกจไหนราคา 49 ⇒ รายได้/ค่าแนะนำเพี้ยนทุกใบ) ลำดับเดียวกับ amount_thb ในรายการบิล:
        //   amount ที่แอดมินส่งมา → amount_paid > 0 → ยอดทศนิยมจาก UPA → ราคาแพคเกจในตั้งค่า · ไม่มีเลย = 422
        $amount = array_key_exists('amount', $data) && $data['amount'] !== null
            ? (float) $data['amount']
            : $this->billAmountFor($reading);
        if ($amount === null) {
            return response()->json([
                'success' => false,
                'error_code' => 'AMOUNT_REQUIRED',
                'message' => 'บิลนี้ไม่มียอดให้ดึงอัตโนมัติ — กรุณาระบุยอดที่ได้รับ (amount)',
            ], 422);
        }

        $reading->is_paid = true;
        $reading->amount_paid = $amount;
        $reading->paid_at = $reading->paid_at ?? now();
        $reading->save();

        Log::info('FortuneReading: manual mark-paid by admin', [
            'reading_id' => $reading->id,
            'admin_id' => $request->user()?->id,
            'amount' => $reading->amount_paid,
            'note' => $data['note'] ?? null,
        ]);

        // 💸 Kick off the fortune-telling flow so the customer actually receives
        //    their reading. Failures here don't roll back the mark-paid — the
        //    customer is paid in DB; if dispatch fails the operator can retry
        //    from /workers or by /chat send. Logged at error level for ops.
        //
        // ♻️ (F24) บิลที่เคยถูก void แล้วลูกค้าใช้บริการไปแล้ว (เปิดไพ่/ได้คำทำนาย) → ไม่ส่งซ้ำ
        //    แต่จ่ายค่าแนะนำคืนให้ผู้แนะนำ (เดิม flow ถูกข้ามเพราะสถานะ completed → ไม่มีค่าแนะนำเลย)
        //    บิลที่ void ก่อนลูกค้าได้ใช้บริการ → triggerFortuneFlowAfterPayment เริ่ม flow ให้เหมือนอนุมัติครั้งแรก
        $fresh = $reading->fresh();
        $skipReason = $this->flowSkipReason($fresh);
        if ($skipReason === 'already_used') {
            $this->payCommissionForReapprovedBill($fresh);
        } else {
            $this->triggerFortuneFlowAfterPayment($fresh);
        }

        // ข้อความตามจริง — ห้ามบอกว่าส่งคำทำนายแล้วเมื่อระบบข้ามการส่ง
        $message = match ($skipReason) {
            'already_used' => 'มาร์คจ่ายเรียบร้อย — บิลนี้ลูกค้าได้ใช้บริการไปแล้วก่อนถูกยกเลิก ระบบไม่ได้ส่งคำทำนายซ้ำ (คำนวณค่าแนะนำของบิลนี้ใหม่ตามกติกาแล้ว)',
            'in_flight' => 'มาร์คจ่ายเรียบร้อย — บิลนี้อยู่ในขั้นตอนดูดวงอยู่แล้ว ระบบไม่ได้เริ่มส่งคำทำนายใหม่',
            'completed' => 'มาร์คจ่ายเรียบร้อย — บิลนี้ปิดไปแล้ว ระบบไม่ได้เริ่มส่งคำทำนาย กรุณาตรวจและส่งเองจากหน้าแชท',
            default => 'มาร์คจ่ายเรียบร้อย — ส่งคำทำนายให้ลูกค้าแล้ว',
        };

        return response()->json([
            'success' => true,
            'data' => new FortuneReadingResource($reading->fresh()),
            'message' => $message,
        ]);
    }

    /**
     * ยอดของบิลใบนี้สำหรับ mark-paid เมื่อแอดมินไม่ได้ระบุ amount — null = หายอดไม่ได้ (ต้องให้แอดมินระบุ)
     *
     * ลำดับเดียวกับ FortuneBillPresenter::billAmount / FortuneBillBuckets::billAmountSql (amount_thb ในรายการบิล):
     *   1. amount_paid > 0
     *   2. ยอดทศนิยมจาก UPA (unique_payment_amounts.unique_amount — ยอดที่ลูกค้าเห็นใน QR)
     *   3. ราคาแพคเกจในตั้งค่าแม่หมอ (deep_reading_price / celtic_cross_price / reading_price) — ห้ามเดาเลขตายตัว
     */
    private function billAmountFor(FortuneReading $reading): ?float
    {
        if ((float) $reading->amount_paid > 0) {
            return round((float) $reading->amount_paid, 2);
        }

        if ($reading->unique_payment_amount_id) {
            $upaAmount = (float) DB::table('unique_payment_amounts')
                ->where('id', $reading->unique_payment_amount_id)
                ->value('unique_amount');
            if ($upaAmount > 0) {
                return round($upaAmount, 2);
            }
        }

        $settings = \App\Models\FortuneTellingSetting::getSettings();
        $price = match ($reading->reading_type) {
            FortuneReading::READING_TYPE_DEEP => (float) ($settings->deep_reading_price ?? 0),
            FortuneReading::READING_TYPE_CELTIC_CROSS => (float) ($settings->celtic_cross_price ?? 0),
            FortuneReading::READING_TYPE_BASIC, null => (float) ($settings->reading_price ?? 0),
            default => 0.0,
        };

        return $price > 0 ? round($price, 2) : null;
    }

    /**
     * ♻️ (F24) เหตุที่ไม่เริ่ม flow ดูดวงหลังมาร์คจ่าย — null = เริ่ม flow ได้
     *
     *   'in_flight'    = บิลอยู่ในขั้นตอนดูดวงอยู่แล้ว (จ่ายแล้ว/กำลังเปิดไพ่) — กันยิงซ้ำ
     *   'already_used' = บิลเคยถูก void หลังลูกค้าใช้บริการไปแล้ว (เปิดไพ่/ได้คำทำนาย) — ห้ามส่งซ้ำ
     *   'completed'    = บิลปิดไปแล้วด้วยเหตุอื่น (เช่นหมดอายุ) — คงพฤติกรรมเดิม: ไม่เริ่ม flow
     *   บิลที่ถูก void ก่อนลูกค้าได้ใช้บริการ → null (เริ่ม flow เหมือนอนุมัติครั้งแรก)
     */
    private function flowSkipReason(FortuneReading $reading): ?string
    {
        if (! in_array($reading->conversation_status, [
            FortuneReading::STATUS_PAID,
            FortuneReading::STATUS_COMPLETED,
            FortuneReading::STATUS_CELTIC_PICKING,
            FortuneReading::STATUS_CELTIC_AWAITING_QUESTION,
            FortuneReading::STATUS_CELTIC_GENERATING,
            FortuneReading::STATUS_CELTIC_QA_PROMPT,
        ], true)) {
            return null;
        }

        if ($reading->conversation_status !== FortuneReading::STATUS_COMPLETED) {
            return 'in_flight';
        }

        $voided = $reading->getConversationState('approval_voided');
        $voided = $voided === true || in_array(strtolower((string) $voided), ['true', '1'], true);
        if (! $voided) {
            return 'completed';
        }

        // นิยาม "ใช้บริการไปแล้ว" เดียวกับ SmsPaymentController::executeFortuneVoidAction
        $used = $reading->reading_type === FortuneReading::READING_TYPE_CELTIC_CROSS
            ? ($reading->getCelticPickedCount() > 0 || (int) ($reading->celtic_questions_used ?? 0) > 0)
            : ! empty($reading->deep_response);

        return $used ? 'already_used' : null;
    }

    /**
     * ♻️ (F24) จ่ายค่าแนะนำของบิลที่ void แล้วอนุมัติใหม่ โดยไม่ส่งคำทำนายซ้ำ
     *
     * เรียก FortuneCommissionService ตรง (ไม่ผ่าน processAffiliateAndCommissions) — ไม่มีการส่งข้อความหาลูกค้าเลย
     * บิลนี้เคยอนุมัติแล้วรอบหนึ่ง = ลูกค้ามี user/สมาชิกอยู่แล้ว · กันจ่ายซ้ำราย level อยู่ใน service
     */
    private function payCommissionForReapprovedBill(FortuneReading $reading): void
    {
        try {
            $settings = \App\Models\FortuneTellingSetting::getSettings();
            if (! $settings->isFortuneAffiliateEnabled() || $settings->getFortuneCommissionMode() !== 'static') {
                return;
            }

            $member = $reading->user_id
                ? \App\Models\MlmMember::where('user_id', $reading->user_id)->first()
                : null;
            if (! $member) {
                Log::warning('FortuneReading: mark-paid บิลที่ void แล้ว — ไม่พบสมาชิกของลูกค้า ข้ามค่าแนะนำ', [
                    'reading_id' => $reading->id,
                    'user_id' => $reading->user_id,
                ]);

                return;
            }

            app(\App\Services\FortuneCommissionService::class)->distributeCommissions($reading, $member, $settings);
            Log::info('FortuneReading: mark-paid บิลที่ void แล้ว (ลูกค้าใช้บริการไปแล้ว) — จ่ายค่าแนะนำ ไม่ส่งคำทำนายซ้ำ', [
                'reading_id' => $reading->id,
            ]);
        } catch (\Throwable $e) {
            Log::error('FortuneReading: จ่ายค่าแนะนำของบิลที่อนุมัติใหม่ล้มเหลว', [
                'reading_id' => $reading->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 💸 (2026-05-24) Mirror of FortuneStripeWebhookController::triggerFortuneFlow
     * for the admin manual-approve path. Kept inline (not a shared service) to
     * avoid threading a new dependency through the controller — the logic is
     * 30 lines and only used in two places. If a third call site appears,
     * extract to App\Services\FortunePaymentApprovalService.
     */
    protected function triggerFortuneFlowAfterPayment(FortuneReading $reading): void
    {
        // Idempotency — if the reading is already in a downstream state, skip.
        // Same guard as the Stripe webhook so re-triggering is safe.
        // ♻️ (F24) ยกเว้นบิลที่ถูก void ก่อนลูกค้าได้ใช้บริการ — เริ่ม flow ใหม่เหมือนอนุมัติครั้งแรก
        if ($this->flowSkipReason($reading) !== null) {
            Log::info('FortuneReading: mark-paid skip trigger — already in flight', [
                'reading_id' => $reading->id,
                'status' => $reading->conversation_status,
            ]);

            return;
        }

        $reading->update(['conversation_status' => FortuneReading::STATUS_PAID]);

        $platform = $reading->platform ?? 'facebook';
        $userId = $reading->facebook_user_id ?? $reading->platform_user_id ?? '';

        try {
            if ($reading->reading_type === FortuneReading::READING_TYPE_CELTIC_CROSS) {
                // Celtic uses the SMS service path so Celtic state machine
                // stays consistent with the auto-match flow.
                app(\App\Services\SmsPaymentService::class)->handleCelticPaymentMatched(
                    $reading, null, $platform, $userId, (float) $reading->amount_paid
                );
                Log::info('FortuneReading: Celtic flow triggered after admin mark-paid', [
                    'reading_id' => $reading->id,
                ]);
            } else {
                // Deep/basic — async job that runs AI gen + push to FB/LINE.
                \App\Jobs\ProcessDeepFortuneReadingJob::dispatchSmart(
                    $reading->id,
                    /* notificationId: */ null,
                    $platform,
                    $userId
                );
                Log::info('FortuneReading: Deep job dispatched after admin mark-paid', [
                    'reading_id' => $reading->id,
                    'platform' => $platform,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('FortuneReading: trigger fortune flow failed after admin mark-paid', [
                'reading_id' => $reading->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * POST /api/admin/fortune/readings/{reading}/refund
     * Body: { reason?: string, confirm?: bool }
     *
     * คืนเงิน/ยกเลิกการอนุมัติบิลที่จ่ายแล้ว — ไม่ได้โอนเงินคืนจริง (แอดมินโอนคืนเองนอกระบบ)
     *
     * ด่าน (v3): งาน AI กำลังวิ่ง = 409 GENERATION_IN_FLIGHT · ลูกค้ายังใช้บริการอยู่ (IN_PROGRESS_STATUSES)
     *   แต่ไม่ส่ง confirm = true = 409 REFUND_CONFIRM_REQUIRED · บิลจบแล้ว/ไม่ขยับคืนได้เลยเหมือนเดิม
     *
     * 🩹 (v3) เดิมพลิก is_paid = false อย่างเดียว ⇒ UPA ค้าง used (ยอดทศนิยมไม่ถูกปล่อย) · SMS ยังผูกกับบิลนี้
     *   (เงินจริงของคนอื่นที่ match ผิดไปไม่กลับไปหาบิลที่ถูก) · ค่าแนะนำไม่ถูกดึงคืน
     *   ตอนนี้ใช้ FortuneReading::voidApproval() ตัวเดียวกับปุ่ม void บนหน้าเว็บ (Admin\FortuneBillingController::void)
     *   — คืน UPA → cancelled · ปลด SMS · ดึงค่าแนะนำคืน · ปิดบิล (completed + approval_voided) + audit
     *   รูปคำตอบเดิมคงไว้ (FortuneReadingResource + message) · บิลจะอยู่กอง refunded ด้วย status_reason = approval_voided
     */
    public function refund(FortuneReading $reading, Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
            // (v3) ยืนยันคืนเงินบิลที่ลูกค้ายังใช้บริการอยู่ — ไม่ส่ง = ได้ 409 REFUND_CONFIRM_REQUIRED
            'confirm' => 'nullable|boolean',
        ]);

        if (! $reading->is_paid) {
            return response()->json([
                'success' => false,
                'message' => 'บิลที่ยังไม่จ่ายไม่ต้องคืนเงิน',
            ], 422);
        }

        // 🌙 บิลจันทรา: คืนเงินที่จันทรา (คืนเครดิตลูกค้า + ดึงค่าแนะนำคืน) — ที่นี่แค่พลิกธง
        if ($reading->isJuntraBill()) {
            return response()->json([
                'success' => false,
                'message' => FortuneReading::JUNTRA_VOID_ELSEWHERE,
            ], 422);
        }

        // ⛔ (v3) งาน AI ของบิลนี้กำลังวิ่ง — คืนเงินตอนนี้ job จะเขียน conversation_state ชุดเก่าทับ (ธง approval_voided หาย)
        //   แล้วยังส่งคำทำนายให้ลูกค้าที่คืนเงินไปแล้ว → ให้รอจบก่อน
        if (\App\Services\AdminApp\StuckReadingFinder::generationInFlight($reading)) {
            return response()->json([
                'success' => false,
                'error_code' => 'GENERATION_IN_FLIGHT',
                'message' => 'ระบบกำลังสร้าง/ส่งคำทำนายบิลนี้อยู่ — รอให้เสร็จก่อนแล้วค่อยคืนเงิน',
            ], 409);
        }

        // ⚠️ (v3) ลูกค้ายังใช้บริการอยู่ — คืนเงิน = ดึงค่าแนะนำคืน + ปิดเซสชันทันที (บอทหยุดคุยบิลนี้)
        //   ต้องส่ง confirm = true มาด้วย · บิลที่จบแล้ว/ไม่ขยับแล้วคืนได้เลยเหมือนเดิม (Warroom ใช้ต่อได้)
        if (in_array($reading->conversation_status, \App\Services\AdminApp\StuckReadingFinder::IN_PROGRESS_STATUSES, true)
            && ! $request->boolean('confirm')) {
            return response()->json([
                'success' => false,
                'error_code' => 'REFUND_CONFIRM_REQUIRED',
                'message' => 'ลูกค้ายังใช้บริการบิลนี้อยู่ — คืนเงินแล้วจะดึงค่าแนะนำคืนจากผู้แนะนำ และปิดเซสชันทันที (บอทหยุดคุยบิลนี้) ถ้าแน่ใจให้กดยืนยันอีกครั้ง',
            ], 409);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        $amountWas = $reading->amount_paid;

        try {
            $result = $reading->voidApproval(
                'คืนเงินจากแอปแอดมิน'.($reason !== '' ? ': '.$reason : ''),
                $request->user()?->id
            );
        } catch (\Throwable $e) {
            // deadlock/รอล็อกนาน — voidApproval โยนออกมาให้ลองใหม่ทั้งก้อน (ยังไม่มีอะไรถูกเปลี่ยน)
            Log::error('FortuneReading: refund (voidApproval) failed', [
                'reading_id' => $reading->id,
                'error' => \App\Support\SafeLog::exceptionMessage($e),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'คืนเงินไม่สำเร็จ ระบบกำลังยุ่ง — ลองใหม่อีกครั้ง',
            ], 503);
        }

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'คืนเงินไม่สำเร็จ',
            ], 422);
        }

        Log::info('FortuneReading: refund (voidApproval) by admin app', [
            'reading_id' => $reading->id,
            'admin_id' => $request->user()?->id,
            'reason' => $reason !== '' ? $reason : null,
            'amount_was' => $amountWas,
            'reverted' => $result['reverted'] ?? [],
            'warnings' => $result['warnings'] ?? [],
        ]);

        // ข้อความตามจริง: ยกเลิกการจ่ายทันที (ไม่ได้เข้าคิว) · ระบบไม่ได้โอนเงินคืน — แอดมินโอนเองนอกระบบ
        $clawedBack = count(array_filter(
            (array) ($result['reverted'] ?? []),
            fn ($line) => str_starts_with((string) $line, 'commission#')
        ));
        $message = 'คืนเงินแล้ว — ยกเลิกการจ่ายของบิลนี้ทันทีและปิดบิล'
            .($clawedBack > 0 ? " · ดึงค่าแนะนำคืน {$clawedBack} รายการ" : '')
            .' (ระบบไม่ได้โอนเงินคืนให้ลูกค้า — โอนคืนเองนอกระบบ)';
        if (! empty($result['warnings'])) {
            $message .= ' ⚠️ '.implode('; ', $result['warnings']);
        }

        return response()->json([
            'success' => true,
            'data' => new FortuneReadingResource($reading->fresh()),
            'message' => $message,
        ]);
    }

    /**
     * POST /api/admin/fortune/readings/{reading}/retry
     *
     * 🛟 (v3) "ทำนายซ้ำ" บิลจ่ายแล้วที่ค้าง — เซิร์ฟเวอร์เลือกวิธีกู้เอง (ดู App\Services\AdminApp\StuckReadingRetrier)
     * ไม่รับ body · คำตอบ {success, action, message, data: {reading_id, action, delivered, stuck_reason, conversation_status}}
     */
    public function retry(FortuneReading $reading, Request $request, \App\Services\AdminApp\StuckReadingRetrier $retrier): JsonResponse
    {
        [$status, $body] = $retrier->retry($reading, $request->user()?->id);

        return response()->json($body, $status);
    }

    /**
     * POST /api/admin/fortune/readings/{reading}/cancel
     * Body: { reason?: string }
     *
     * Mark a reading as cancelled (soft delete). Use for: customer
     * abandoned, double-billed, test entries.
     */
    public function cancel(FortuneReading $reading, Request $request): JsonResponse
    {
        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        // 🔒 บิลที่ลูกค้าจ่ายแล้วห้ามยกเลิกตรงนี้ — soft delete แล้วไม่คืนเงิน/ไม่ void ค่าคอมมิชชั่น/ไม่ปล่อย UPA
        //    ต้องใช้ขั้นตอนคืนเงิน (FortuneBillingController) แทน เหมือนฝั่งเว็บแอดมิน
        if ($reading->is_paid) {
            return response()->json([
                'success' => false,
                'code' => 'READING_ALREADY_PAID',
                'message' => 'บิลนี้ลูกค้าจ่ายเงินแล้ว ยกเลิกตรงนี้ไม่ได้ กรุณาใช้ขั้นตอนคืนเงิน',
            ], 422);
        }

        // ปล่อยยอดทศนิยม (UPA) ที่จองไว้ให้บิลอื่นใช้ต่อ
        $upa = $reading->uniquePaymentAmount;
        if ($upa && $upa->status === 'reserved') {
            $upa->cancel();
        }

        $reading->delete(); // soft delete via SoftDeletes trait

        Log::info('FortuneReading: cancelled by admin', [
            'reading_id' => $reading->id,
            'admin_id' => $request->user()?->id,
            'reason' => $data['reason'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data' => ['reading_id' => $reading->id],
            'message' => 'ยกเลิกบิลแล้ว',
        ]);
    }

    /**
     * GET /api/admin/fortune/readings/{reading}/transcript
     *
     * Reconstructs the closest-to-Messenger conversation we can from everything
     * persisted for a reading — so warroom /chat shows the real exchange, not an
     * empty shell. Sources, woven together in conversation-flow order:
     *   1. initial customer question(s) + any sent image (slip/photo)
     *   2. payment confirmation
     *   3. Celtic Cross: the 10 cards as they were opened (conversation_state),
     *      the birthdate the customer gave, and every Q&A turn
     *      (fortune_celtic_questions — the bulk of a 99฿ conversation)
     *   4. the row-level AI response (Deep/Basic — skipped for Celtic, whose Q1
     *      is already stored as a celtic question, to avoid a duplicate)
     *   5. admin replies typed in Messenger after the bot (fortune_admin_qa)
     *
     * NOTE: the Fortune bot does NOT persist a full raw Messenger log — free-form
     * chatter (small talk, greetings) outside these structured slots isn't stored
     * anywhere, so it can't be shown. This is the most faithful reconstruction the
     * data allows.
     */
    public function transcript(FortuneReading $reading): JsonResponse
    {
        // 💬 (2026-06-19) Realtime path — if a live chat log exists for this
        //    customer TODAY (Redis, captured verbatim from Messenger), that's the
        //    most faithful transcript. Only for recently-active readings; older
        //    ones fall through to the structured reconstruction below (their day's
        //    log has expired / cleared at midnight).
        $tz = \App\Services\Fortune\FortuneChatLogService::TZ;
        $recentlyActive = optional($reading->updated_at)->gte(\Carbon\Carbon::now($tz)->startOfDay());
        $pid = $reading->platform_user_id ?: $reading->facebook_user_id;
        if ($recentlyActive && $pid) {
            $live = app(\App\Services\Fortune\FortuneChatLogService::class)
                ->getForCustomer($reading->platform ?: 'facebook', (string) $pid);
            if (! empty($live)) {
                $messages = [['id' => 1, 'role' => 'system', 'text' => '💬 บทสนทนาเรียลไทม์วันนี้', 'ts' => null]];
                $mid = 2;
                foreach ($live as $m) {
                    $messages[] = [
                        'id' => $mid++,
                        'role' => $m['role'] ?? 'user',
                        'text' => (string) ($m['text'] ?? ''),
                        'ts' => $m['ts'] ?? null,
                        'by' => $m['by'] ?? null,
                        'ai' => $m['ai'] ?? null,
                        'image_url' => $m['image_url'] ?? null,
                    ];
                }

                return response()->json([
                    'success' => true,
                    'data' => [
                        'reading_id' => $reading->id,
                        'messages' => $messages,
                        'source' => 'redis',
                        'generated_at' => now()->toIso8601String(),
                    ],
                ]);
            }
        }

        // Each item carries a coarse conversation PHASE + a timestamp; we sort by
        // (phase, ts) so the flow reads correctly even where exact timestamps are
        // missing or identical (e.g. the initial question and the row share
        // created_at). Phases mirror the real journey: greet → ask → pay → cards
        // → birthdate → Q&A → final reading → admin follow-ups.
        $items = [];
        $created = optional($reading->created_at)->toIso8601String();
        $add = function (int $phase, string $role, ?string $text, ?string $ts, array $extra = []) use (&$items) {
            $items[] = array_merge([
                'role' => $role,
                'text' => (string) $text,
                'ts' => $ts,
                '_phase' => $phase,
                '_sort' => $ts ? strtotime($ts) : 0,
            ], $extra);
        };

        $add(0, 'system', 'เริ่มสนทนา · '.$created, $created);

        foreach ($this->normalizeQuestions($reading->questions) as $q) {
            $add(1, 'user', (string) $q, $created);
        }

        // 📸 Customer-sent image (payment slip or fortune-question picture).
        if (! empty($reading->user_image_url)) {
            $isSlip = $reading->is_paid || ! empty($reading->bill_reference);
            $add(2, 'user', $isSlip ? '📎 ส่งสลิปการโอน' : '📷 ส่งรูปภาพ', $created, [
                'image_url' => (string) $reading->user_image_url,
            ]);
        }

        // Payment confirmation.
        if ($reading->is_paid && $reading->amount_paid > 0 && $reading->paid_at) {
            $paidTs = optional($reading->paid_at)->toIso8601String();
            $add(3, 'system', '✓ รับชำระ ฿'.number_format((float) $reading->amount_paid, 2), $paidTs);
        }

        // 🃏 Celtic Cross — the cards as they were opened (1..10), the birthdate,
        //    then every Q&A turn. This is the heart of a 99฿ conversation.
        $celticCards = $reading->getCelticCards();
        if (is_array($celticCards) && count($celticCards) > 0) {
            ksort($celticCards);
            foreach ($celticCards as $pos => $card) {
                if (! is_array($card)) {
                    continue;
                }
                $name = $card['card_name_th'] ?? $card['card_name_en'] ?? '?';
                $rev = ! empty($card['is_reversed']) ? ' (ไพ่กลับหัว)' : '';
                $posName = $card['position_name'] ?? ('ใบที่ '.$pos);
                $add(4, 'system', "🃏 เปิดไพ่ใบที่ {$pos} · {$posName} → {$name}{$rev}", $card['picked_at'] ?? null);
            }
        }

        // 🎂 Birthdate the customer provided for the base chart (พื้นดวง).
        $birthdate = $reading->getConversationState('celtic_birthdate_text');
        if (! empty($birthdate) && ! $reading->getConversationState('celtic_birthdate_from_prior')) {
            $add(5, 'user', '🎂 '.(string) $birthdate, null);
        }

        // 🔮 Celtic Q&A turns (question + AI answer per row). The reading row's
        //    ai_response is just a copy of Q1, so when Q&A exists we render the
        //    Q&A list and skip the row response below (no duplicate).
        $hasCelticQa = false;
        if (Schema::hasTable('fortune_celtic_questions')) {
            foreach ($reading->celticQuestions()->get() as $cq) {
                $hasCelticQa = true;
                if (! empty($cq->question)) {
                    $add(6, 'user', (string) $cq->question, optional($cq->created_at)->toIso8601String());
                }
                if (! empty($cq->response)) {
                    $add(6, 'bot', (string) $cq->response, optional($cq->answered_at ?? $cq->created_at)->toIso8601String(), [
                        'ai' => $cq->ai_provider ?? null,
                    ]);
                }
            }
        }

        // Row-level AI response (Deep/Basic). Skipped for Celtic — already shown
        // as a Q&A turn above.
        if ($reading->ai_response && ! $hasCelticQa) {
            $isAdmin = ($reading->response_type ?? '') === 'admin';
            $add(7, $isAdmin ? 'admin' : 'bot', (string) $reading->ai_response, optional($reading->responded_at ?? $reading->created_at)->toIso8601String(), [
                'by' => $isAdmin ? 'admin' : null,
                'ai' => $isAdmin ? null : ($reading->ai_provider ?? null),
            ]);
        } elseif (! $reading->ai_response && ! $hasCelticQa && ! $reading->responded_at) {
            // Nothing delivered yet. Only a PAID reading is genuinely "awaiting a
            // prediction"; an unpaid row is just an ongoing chat.
            $add(7, 'system', $reading->is_paid ? '⌛ รอคำทำนาย' : '💬 กำลังสนทนา (ยังไม่ชำระเงิน)', null);
        }

        // Admin replies typed in Messenger after the bot (fortune_admin_qa).
        if (Schema::hasTable('fortune_admin_qa')) {
            $follows = DB::table('fortune_admin_qa')
                ->where('reading_id', $reading->id)
                ->orderBy('created_at')
                ->limit(200)
                ->get(['q_text', 'a_text', 'admin_user_id', 'created_at']);

            foreach ($follows as $row) {
                $ts = $row->created_at ? (string) $row->created_at : null;
                if (! empty($row->q_text)) {
                    $add(8, 'user', (string) $row->q_text, $ts);
                }
                if (! empty($row->a_text)) {
                    $add(8, 'admin', (string) $row->a_text, $ts, [
                        'by' => $row->admin_user_id ? ('admin#'.$row->admin_user_id) : 'admin',
                    ]);
                }
            }
        }

        // Sort by (phase, timestamp) then strip the sort keys + assign ids.
        usort($items, function ($a, $b) {
            return [$a['_phase'], $a['_sort']] <=> [$b['_phase'], $b['_sort']];
        });
        $messages = [];
        $mid = 1;
        foreach ($items as $it) {
            unset($it['_phase'], $it['_sort']);
            $messages[] = array_merge(['id' => $mid++], $it);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'reading_id' => $reading->id,
                'messages' => $messages,
                'source' => 'structured',
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    private function normalizeQuestions($raw): array
    {
        if (is_array($raw)) {
            return array_values(array_filter($raw, fn ($x) => $x !== '' && $x !== null));
        }
        if (is_string($raw) && $raw !== '') {
            $trimmed = trim($raw);
            if (str_starts_with($trimmed, '[')) {
                try {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        return array_values(array_filter($decoded, fn ($x) => $x !== '' && $x !== null));
                    }
                } catch (\Throwable $e) {
                }
            }

            return [$trimmed];
        }

        return [];
    }
}
