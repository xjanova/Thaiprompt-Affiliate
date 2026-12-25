<?php

namespace App\Services\Eve\Product;

use App\Exceptions\EveProductException;
use App\Exceptions\FreshMarketException;
use App\Jobs\MakeEveProductJob;
use App\Models\EveProductDraft;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ทำงานจริงหลังร้านกดปุ่ม OK: ตรวจครั้งสุดท้าย → หักเงิน 1 ครั้ง → AI ทำรูป → สร้างสินค้า (พลาดตรงไหน = คืนเงิน)
 *
 * ทางเข้าเดียวคือปุ่มยืนยันของร้าน (EveProductController::confirm) — ข้อความแชทและ AI เรียกส่วนนี้ไม่ได้
 */
class EveProductMaker
{
    /** ค้างเกินนี้ถือว่างานตายกลางทาง (ต้องมากกว่าเวลารอ OpenAI สูงสุด) */
    public const STUCK_MINUTES = 10;

    public function __construct(
        private readonly EveProductDesk $desk,
        private readonly EveProductAccess $access,
        private readonly EveProductBilling $billing,
        private readonly EveProductPublisher $publisher,
        private readonly ProductPhotoStudio $studio,
    ) {}

    /**
     * ร้านกด OK — เรียกซ้ำกี่ครั้งก็หักเงินครั้งเดียว
     *
     * @param  string  $revision  ลายเซ็นของข้อมูลที่ร้านเห็นตอนกด
     *
     * @throws EveProductException ยังไม่หักเงิน (ข้อความบอกว่าต้องทำอะไรต่อ)
     */
    public function confirm(User $user, string $uuid, string $revision): EveProductDraft
    {
        $draft = $this->desk->find($user, $uuid);
        if (in_array($draft->status, [EveProductDraft::PROCESSING, EveProductDraft::DONE], true)) {
            return $draft;
        }

        $fee = EveProductAccess::fee();
        $this->assertReady($draft, $user, $revision, $fee);

        // ด่านตรวจสินค้าเดิมของระบบ — ทำก่อนหักเงิน ของที่ห้ามขายจะไม่โดนหักแล้วต้องคืน
        $this->publisher->assertAllowed($draft, [(string) $draft->photo_path]);

        $attempt = DB::transaction(function () use ($draft, $user, $revision, $fee) {
            $locked = EveProductDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            // คำขอคู่แฝดเริ่มงานไปแล้วระหว่างที่เรารอ → ไม่หักซ้ำ
            if (! $locked->isEditable()) {
                return null;
            }
            if (EveProductAccess::fee() !== $fee || ! hash_equals($this->desk->revision($locked), $revision)) {
                throw $this->changed();
            }

            $locked->attempt = (int) $locked->attempt + 1;
            $chargeId = $this->billing->charge($locked, $user, $fee);
            $locked->forceFill([
                'status' => EveProductDraft::PROCESSING,
                'fee_amount' => $fee,
                'charge_tx_id' => $chargeId,
                'refund_tx_id' => null,
                'failure_code' => null,
                'failure_message' => null,
                'processing_at' => now(),
                'finished_at' => null,
            ])->save();

            return (int) $locked->attempt;
        });

        if ($attempt !== null) {
            // เซิร์ฟเวอร์ไม่มี queue worker กลาง → ทำต่อหลังส่งคำตอบแล้ว (ตายกลางทาง eve:product-sweep คืนเงินให้)
            MakeEveProductJob::dispatchAfterResponse($draft->id, $attempt);
        }

        return $draft->refresh();
    }

    /** ทำรูปและสร้างสินค้าของงานที่หักเงินแล้ว */
    public function run(int $draftId, int $attempt): void
    {
        $draft = EveProductDraft::find($draftId);
        if (! $draft || $draft->status !== EveProductDraft::PROCESSING || (int) $draft->attempt !== $attempt) {
            return;
        }

        $studioPath = null;
        try {
            $studioPath = $this->studio->make($draft);
            $this->assertStudioPhotoMatches($draft, $studioPath);

            $done = DB::transaction(function () use ($draftId, $attempt, $studioPath) {
                $locked = EveProductDraft::whereKey($draftId)->lockForUpdate()->firstOrFail();
                // ตัวกวาดคืนเงินไปแล้วเพราะช้าเกิน → ห้ามสร้างสินค้าให้ฟรี
                if ($locked->status !== EveProductDraft::PROCESSING || (int) $locked->attempt !== $attempt) {
                    return false;
                }
                $user = $locked->user;
                $this->access->assertCanPublish($locked, $user);

                $locked->studio_path = $studioPath;
                $locked->forceFill($this->publisher->publish($locked, $user) + [
                    'status' => EveProductDraft::DONE,
                    'open_key' => null,
                    'finished_at' => now(),
                ])->save();

                return true;
            });
            if (! $done) {
                $this->studio->delete($studioPath);
            }
        } catch (Throwable $e) {
            $this->studio->delete($studioPath);
            $this->fail($draft, $attempt, $e);
        }
    }

    private function fail(EveProductDraft $draft, int $attempt, Throwable $e): void
    {
        [$code, $message] = match (true) {
            $e instanceof EveProductException => [$e->errorCode, $e->getMessage()],
            $e instanceof FreshMarketException => [$e->errorCode(), $e->getMessage()],
            $e instanceof ValidationException => ['PRODUCT_INVALID', (string) collect($e->errors())->flatten()->first()],
            default => ['CREATE_FAILED', 'บันทึกสินค้าไม่สำเร็จค่ะ'],
        };
        Log::log($code === 'CREATE_FAILED' ? 'error' : 'warning', 'Eve product: job failed', ['draft_id' => $draft->id, 'attempt' => $attempt, 'code' => $code, 'error' => mb_substr($e->getMessage(), 0, 500)]);

        try {
            $this->billing->failAndRefund($draft->id, $attempt, $code, $message);
        } catch (Throwable $refundError) {
            // สถานะยังเป็น processing → eve:product-sweep จะคืนเงินให้ในรอบถัดไป
            Log::critical('Eve product: refund failed, sweep will retry', ['draft_id' => $draft->id, 'error' => $refundError->getMessage()]);
        }
    }

    /** รูปที่ AI ทำต้องยังเป็นสินค้าเดิม — ใช้ด่านเดียวกับที่ตรวจรูปของร้าน */
    private function assertStudioPhotoMatches(EveProductDraft $draft, string $path): void
    {
        try {
            $this->publisher->assertAllowed($draft, [$path]);
        } catch (EveProductException $e) {
            throw new EveProductException('IMAGE_MISMATCH', in_array($e->errorCode, ['PRODUCT_IMAGE_MISMATCH', 'PRODUCT_PROHIBITED'], true)
                ? 'รูปที่ AI ทำออกมาไม่ตรงกับสินค้า Eve จึงไม่เอามาใช้ค่ะ ลองถ่ายรูปให้ชัดขึ้นแล้วกดใหม่ได้'
                : 'ตรวจรูปที่ AI ทำไม่สำเร็จค่ะ ลองใหม่อีกครั้งในอีกสักครู่');
        }
    }

    private function assertReady(EveProductDraft $draft, User $user, string $revision, float $fee): void
    {
        if (! EveProductAccess::enabled()) {
            throw new EveProductException('DISABLED', 'ตอนนี้ปิดบริการลงสินค้าชั่วคราวค่ะ ยังไม่มีการหักเงิน', 403);
        }
        if ($this->desk->missing($draft) !== []) {
            throw new EveProductException('INCOMPLETE', $this->desk->question($draft)['text'], 422);
        }
        if ($problems = $this->desk->problems($draft)) {
            throw new EveProductException('INVALID', $problems[0], 422);
        }
        if (! hash_equals($this->desk->revision($draft), $revision)) {
            throw $this->changed();
        }
        $this->access->assertCanPublish($draft, $user);

        $balance = $this->billing->balance($user);
        if ($balance < $fee) {
            throw EveProductBilling::insufficient($balance, $fee);
        }
        if (! $this->studio->ready()) {
            Log::error('Eve product: no OpenAI key available');
            throw new EveProductException('STUDIO_UNAVAILABLE', 'ระบบทำรูปไม่พร้อมชั่วคราวค่ะ ยังไม่มีการหักเงิน ข้อมูลที่กรอกไว้ยังอยู่ ลองใหม่อีกครั้งในอีกสักครู่', 503);
        }
    }

    private function changed(): EveProductException
    {
        return new EveProductException('REVIEW_CHANGED', 'ข้อมูลหรือราคาเพิ่งเปลี่ยนไปค่ะ ยังไม่มีการหักเงิน ตรวจที่ทวนให้ใหม่แล้วกด OK อีกครั้งนะคะ', 409);
    }
}
