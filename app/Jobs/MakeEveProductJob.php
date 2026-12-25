<?php

namespace App\Jobs;

use App\Services\Eve\Product\EveProductMaker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * น้อง Eve ทำรูปและสร้างสินค้าหลังร้านกด OK และหักเงินแล้ว (เรียกด้วย dispatchAfterResponse เท่านั้น)
 */
class MakeEveProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** ห้ามทำซ้ำเอง: รอบใหม่ต้องมาจากร้านกด OK อีกครั้ง */
    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public readonly int $draftId,
        public readonly int $attempt,
    ) {}

    public function handle(EveProductMaker $maker): void
    {
        // ⚠️ ขยายเวลาเฉพาะในเว็บ — CLI (คิว/เทสต์) ไม่มีเพดาน ถ้าตั้งจะกลายเป็นเพดานของทั้งโปรเซส
        if (PHP_SAPI !== 'cli') {
            // ร้านปิดหน้าเว็บระหว่างรอ = งานต้องเดินต่อจนจบ
            @ignore_user_abort(true);
            @set_time_limit($this->timeout);
        }

        $maker->run($this->draftId, $this->attempt);
    }
}
