<?php

namespace App\Console\Commands;

use App\Models\OrderCall;
use App\Models\OrderCallCandidate;
use App\Models\OrderConversationMessage;
use App\Services\OrderChat\OrderChatMediaStorage;
use App\Services\OrderChat\OrderChatSettings;
use Illuminate\Console\Command;

/**
 * 🧹 ลบรูป/ข้อความเสียงของแชทออเดอร์ที่เก่ากว่า N วัน (ตั้งในหน้าแอดมิน · ค่าเริ่มต้น 30) + ล้าง SDP/ICE ของสายที่จบแล้ว
 *
 * - ตัวข้อความยังอยู่ (แอดมินดูข้อพิพาทย้อนหลังได้) — แค่ลบไฟล์ + ตั้ง media_deleted_at + media_path = null
 * - ลบไฟล์ไม่สำเร็จ (R2 ล่ม) = ข้ามไว้ลองใหม่รอบหน้า (ไม่ตั้ง media_deleted_at)
 * - สายที่จบเกิน 1 วัน: ล้าง offer/answer SDP + ICE candidate (ข้อมูลเครือข่ายของผู้ใช้ — ไม่ต้องเก็บ)
 *
 * รันทุกวันจาก routes/console.php · --dry-run = นับอย่างเดียว
 */
class PurgeOrderChatMedia extends Command
{
    protected $signature = 'order-chat:purge-media
        {--days= : จำนวนวันที่เก็บไว้ (ไม่ใส่ = ค่าจากหน้าแอดมิน)}
        {--limit=2000 : ลบสูงสุดกี่ไฟล์ต่อรอบ}
        {--dry-run : นับอย่างเดียว ไม่ลบ}';

    protected $description = 'ลบรูป/ข้อความเสียงของแชทออเดอร์ที่เก่ากว่ากำหนด และล้างข้อมูลเชื่อมต่อของสายที่จบแล้ว';

    public function handle(OrderChatMediaStorage $media, OrderChatSettings $settings): int
    {
        $days = $this->option('days') !== null ? max(1, (int) $this->option('days')) : $settings->mediaRetentionDays();
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $query = OrderConversationMessage::query()
            ->whereNotNull('media_path')
            ->whereNull('media_deleted_at')
            ->where('created_at', '<', $cutoff)
            ->orderBy('id');

        if ($dryRun) {
            $this->info('จะลบไฟล์ '.number_format((clone $query)->count()).' ไฟล์ (เก่ากว่า '.$days.' วัน)');

            return self::SUCCESS;
        }

        $deleted = 0;
        $failed = 0;
        $query->limit($limit)->get(['id', 'media_disk', 'media_path'])->each(function (OrderConversationMessage $message) use ($media, &$deleted, &$failed) {
            if (! $media->delete($message->media_disk, $message->media_path)) {
                $failed++;

                return;
            }

            OrderConversationMessage::query()->whereKey($message->id)->update([
                'media_path' => null,
                'media_deleted_at' => now(),
            ]);
            $deleted++;
        });

        // ล้าง SDP/ICE ของสายที่จบเกิน 1 วัน
        $oldCalls = OrderCall::query()
            ->whereNotIn('status', OrderCall::ACTIVE_STATUSES)
            ->where('updated_at', '<', now()->subDay())
            ->where(fn ($q) => $q->whereNotNull('offer_sdp')->orWhereNotNull('answer_sdp'))
            ->limit(5000)
            ->pluck('id');

        $candidates = 0;
        if ($oldCalls->isNotEmpty()) {
            $candidates = OrderCallCandidate::query()->whereIn('call_id', $oldCalls)->delete();
            OrderCall::query()->whereIn('id', $oldCalls)->update(['offer_sdp' => null, 'answer_sdp' => null]);
        }

        $this->info("ลบไฟล์ {$deleted} ไฟล์ · ลบไม่สำเร็จ {$failed} · ล้างข้อมูลสาย {$oldCalls->count()} สาย ({$candidates} candidate)");

        return self::SUCCESS;
    }
}
