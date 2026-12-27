<?php

namespace App\Observers;

use App\Models\OwnerPayout;
use App\Models\WithdrawalRequest;
use App\Services\Tax\WithholdingCertificateService;
use Illuminate\Support\Facades\DB;

/**
 * โอนเงินถอนสำเร็จ → ออกหนังสือรับรอง 50 ทวิ
 *
 * เกาะที่โมเดลเพราะปิดรายการได้หลายทาง (แอดมินแนบสลิป · ธนาคารโอน · ถอนรายได้บอท)
 * ทำหลัง commit และไม่โยน error — ออกเอกสารไม่ได้ต้องไม่ย้อนการโอน (tax:sync-certificates เก็บตกให้)
 */
class WithholdingCertificateObserver
{
    public function updated(WithdrawalRequest|OwnerPayout $source): void
    {
        if (! $source->wasChanged('status') || ! in_array($source->status, ['completed', 'paid'], true)) {
            return;
        }

        DB::afterCommit(fn () => rescue(function () use ($source) {
            $fresh = $source->fresh();
            if ($fresh) {
                app(WithholdingCertificateService::class)->record($fresh);
            }
        }));
    }
}
