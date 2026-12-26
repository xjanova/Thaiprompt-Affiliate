<?php

namespace App\Console\Commands;

use App\Models\EveProductDraft;
use App\Services\Eve\Product\EveProductBilling;
use App\Services\Eve\Product\EveProductMaker;
use App\Services\Eve\Product\ProductPhotoStudio;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * เก็บกวาดงานของน้อง Eve: คืนเงินงานที่ตายกลางทาง และลบรูปชั่วคราวที่ไม่ใช้แล้ว
 */
class EveProductSweepCommand extends Command
{
    protected $signature = 'eve:product-sweep';

    protected $description = 'คืนเงินงานลงสินค้าของน้อง Eve ที่ค้าง และลบรูปชั่วคราวเก่า';

    /** สินค้าที่เสร็จแล้วมีรูปของตัวเอง — ไฟล์ในร่างเก็บไว้ให้เทียบ/เลือกรูปหลักเท่านี้ */
    private const KEEP_FINISHED_DAYS = 7;

    /** ร่างที่ร้านทิ้งค้างไว้ */
    private const KEEP_OPEN_DAYS = 30;

    private const PER_RUN = 200;

    public function handle(EveProductBilling $billing, ProductPhotoStudio $studio): int
    {
        $refunded = 0;
        EveProductDraft::where('status', EveProductDraft::PROCESSING)
            ->where('processing_at', '<', now()->subMinutes(EveProductMaker::STUCK_MINUTES))
            ->limit(self::PER_RUN)->get()->each(function (EveProductDraft $draft) use ($billing, &$refunded) {
                try {
                    if ($billing->failAndRefund($draft->id, (int) $draft->attempt, 'TIMEOUT', 'ใช้เวลานานเกินไป Eve จึงหยุดงานนี้ค่ะ')) {
                        $refunded++;
                        Log::warning('Eve product: stuck job refunded', ['draft_id' => $draft->id]);
                    }
                } catch (Throwable $e) {
                    Log::critical('Eve product: stuck job refund failed', ['draft_id' => $draft->id, 'error' => $e->getMessage()]);
                }
            });

        $cleaned = 0;
        EveProductDraft::where(fn ($q) => $q->whereNotNull('photo_path')->orWhereNotNull('studio_path'))
            ->where(fn ($q) => $q
                ->where(fn ($done) => $done->where('status', EveProductDraft::DONE)->where('finished_at', '<', now()->subDays(self::KEEP_FINISHED_DAYS)))
                ->orWhere(fn ($open) => $open->whereIn('status', EveProductDraft::EDITABLE)->where('updated_at', '<', now()->subDays(self::KEEP_OPEN_DAYS))))
            ->limit(self::PER_RUN)->get()->each(function (EveProductDraft $draft) use ($studio, &$cleaned) {
                $studio->delete($draft->photo_path, $draft->studio_path);
                $draft->forceFill(['photo_path' => null, 'studio_path' => null])->save();
                $cleaned++;
            });

        $this->info("คืนเงินงานค้าง {$refunded} รายการ · ลบรูปชั่วคราว {$cleaned} ร่าง");

        return self::SUCCESS;
    }
}
