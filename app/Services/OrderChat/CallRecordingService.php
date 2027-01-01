<?php

namespace App\Services\OrderChat;

use App\Models\OrderCall;
use App\Models\OrderCallRecording;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * 🎙️ บันทึกเสียงสายโทรในระบบเป็นหลักฐานกันโกง (เจ้าของ 2027-01-01)
 *
 * เสียงวิ่งตรงระหว่างสองเครื่อง ไม่ผ่านเซิร์ฟเวอร์ → หน้าโทร (order-chat/_rtc-script) เป็นคนอัดเสียงสองฝั่งรวมกัน
 * แล้วส่งขึ้นทุก 10 วินาที · อัดทั้งสองเครื่อง ฝั่งหนึ่งหลุดหรือไม่ส่ง ยังมีไฟล์ของอีกฝั่ง
 *
 *   1. ขอ ICE servers → ได้ record_url (ลงชื่อ ผูกกับผู้ใช้ อายุสั้น) ติดไปกับ server ตัวแรก
 *      ใส่ตรงนั้นเพราะแอปส่ง iceServers เข้าหน้าเครื่องโทรทั้งก้อน แอปที่ติดตั้งไปแล้วจึงอัดได้โดยไม่ต้องอัปเดต
 *      (RTCPeerConnection ข้ามช่องที่ไม่รู้จัก)
 *   2. append(): ต่อเสียงลงไฟล์พักในเครื่อง — รับเฉพาะสายที่ขึ้นป้ายแจ้งแล้ว (order_calls.recording_notice)
 *   3. order-chat:call-recordings ทุกนาที: finalizeDue() ส่งขึ้น R2 · purgeExpired() ลบเมื่อครบกำหนด (ไม่เกิน 7 วัน)
 *
 * ไม่ได้ตั้ง R2 = ไม่อัดและไม่ขึ้นป้าย
 */
class CallRecordingService
{
    public const NOTICE = 'สายนี้บันทึกเสียงเพื่อความปลอดภัยและป้องกันการโกง';

    public const NOTICE_SHORT = 'สายนี้บันทึกเสียงเพื่อความปลอดภัย';

    /** ชิ้นละ 10 วินาที ~30-40 KB — เผื่อเบราว์เซอร์ที่ไม่ยอมลดคุณภาพเสียง */
    private const MAX_CHUNK_BYTES = 1048576;

    private const MAX_TOTAL_BYTES = 62914560;

    /** หลังวางสายยังรับชิ้นท้ายได้อีกกี่วินาที */
    private const GRACE_SECONDS = 180;

    /** เงียบไปนานเท่านี้โดยไม่บอกจบ = ปิดหน้าไปแล้ว */
    private const STALE_SECONDS = 150;

    private const TEMP_DIR = 'app/order-chat/call-recordings';

    public function __construct(
        private readonly OrderChatSettings $settings,
        private readonly OrderChatMediaStorage $media,
    ) {}

    public function enabled(): bool
    {
        return $this->settings->callRecordingEnabled() && $this->media->r2Configured();
    }

    /**
     * ใส่ลิงก์ส่งเสียงลงใน ICE servers (ปิดบันทึก = คืนเดิม)
     *
     * @param  array<int, array<string, mixed>>  $iceServers
     * @return array<int, array<string, mixed>>
     */
    public function attachUploadUrl(array $iceServers, int $userId): array
    {
        if ($iceServers === [] || ! $this->enabled()) {
            return $iceServers;
        }

        $iceServers[0]['record_url'] = URL::temporarySignedRoute(
            'api.v1.order-chat.recordings.store',
            now()->addMinutes($this->settings->maxCallMinutes() + 15),
            ['u' => $userId, 'n' => (string) Str::uuid(), 't' => now()->getTimestamp()],
            absolute: false
        );

        return $iceServers;
    }

    /**
     * ต่อเสียง 1 ชิ้น (ชิ้นเดิมส่งซ้ำ = ผ่านเฉยๆ)
     *
     * @throws OrderChatException
     */
    public function append(int $userId, string $nonce, int $issuedAt, int $seq, string $data, bool $last): OrderCallRecording
    {
        if (strlen($data) > self::MAX_CHUNK_BYTES) {
            throw $this->refuse('ชิ้นเสียงใหญ่เกินไป', 413);
        }

        return DB::transaction(function () use ($userId, $nonce, $issuedAt, $seq, $data, $last) {
            $recording = OrderCallRecording::query()->where('nonce', $nonce)->lockForUpdate()->first();

            if (! $recording) {
                $recording = $this->open($userId, $nonce, $issuedAt, $seq, $data);
            } elseif ($recording->user_id !== $userId || $recording->status !== OrderCallRecording::STATUS_RECORDING) {
                throw $this->refuse('ปิดรับเสียงของสายนี้แล้ว', 409);
            } elseif (! $this->accepts($recording->call)) {
                throw $this->refuse('สายนี้จบไปแล้ว', 409);
            }

            if ($data !== '' && $seq === $recording->next_seq) {
                if ($recording->bytes + strlen($data) > self::MAX_TOTAL_BYTES) {
                    throw $this->refuse('ไฟล์เสียงใหญ่เกินไป', 413);
                }
                $this->writeAt($this->tempFile($recording), $recording->bytes, $data);
                $recording->bytes += strlen($data);
                $recording->next_seq++;
            } elseif ($seq > $recording->next_seq) {
                throw $this->refuse('ลำดับเสียงไม่ต่อเนื่อง', 409);
            }

            if ($last) {
                $recording->finished_at = now();
            }
            $recording->save();

            return $recording;
        });
    }

    /**
     * ส่งไฟล์ที่อัดจบแล้วขึ้น R2 (ล้ม = ลองใหม่รอบหน้า)
     */
    public function finalizeDue(int $limit = 30): int
    {
        $due = OrderCallRecording::query()
            ->where(function ($q) {
                $q->where(fn ($r) => $r->where('status', OrderCallRecording::STATUS_RECORDING)
                    ->where(fn ($w) => $w->whereNotNull('finished_at')->orWhere('updated_at', '<', now()->subSeconds(self::STALE_SECONDS))))
                    // รอบก่อนตายกลางทาง
                    ->orWhere(fn ($u) => $u->where('status', OrderCallRecording::STATUS_UPLOADING)->where('updated_at', '<', now()->subMinutes(15)));
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        $stored = 0;
        foreach ($due as $recording) {
            // ปิดรับชิ้นใหม่ก่อนอ่านไฟล์
            $claimed = OrderCallRecording::query()->whereKey($recording->id)->where('status', $recording->status)
                ->update(['status' => OrderCallRecording::STATUS_UPLOADING]);
            if (! $claimed) {
                continue;
            }

            $recording->refresh();
            $file = $this->tempFile($recording);
            if ($recording->bytes === 0 || ! is_file($file)) {
                $recording->update(['status' => OrderCallRecording::STATUS_FAILED]);

                continue;
            }

            try {
                $path = 'call-recordings/'.$recording->created_at->format('Y-m-d').'/'.$recording->call_id.'/'.Str::uuid().'.'.$recording->extension;
                // จดที่อยู่ก่อนส่ง — ล้มหลังส่งเสร็จ ตัวลบยังรู้ว่าต้องลบไฟล์ไหน
                $this->forgetRemote($recording);
                $recording->update(['path' => $path]);
                $this->media->putFileToR2($file, $path, $recording->mime);
                $recording->update(['status' => OrderCallRecording::STATUS_STORED, 'stored_at' => now()]);
                @unlink($file);
                $stored++;
            } catch (\Throwable $e) {
                $recording->update(['status' => OrderCallRecording::STATUS_RECORDING, 'finished_at' => $recording->finished_at ?? now()]);
                Log::warning('CallRecording: R2 upload failed', ['recording_id' => $recording->id, 'error' => $e->getMessage()]);
            }
        }

        return $stored;
    }

    /**
     * ลบเสียงที่ครบกำหนด (ทั้งบน R2 และไฟล์พัก) — ลบไม่สำเร็จ = คงแถวไว้ลองใหม่นาทีถัดไป
     *
     * @return array{deleted: int, failed: int}
     */
    public function purgeExpired(int $limit = 200): array
    {
        $result = ['deleted' => 0, 'failed' => 0];

        $expired = OrderCallRecording::query()
            ->where('status', '!=', OrderCallRecording::STATUS_DELETED)
            ->where('created_at', '<=', now()->subDays($this->settings->callRecordingDays()))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($expired as $recording) {
            $file = $this->tempFile($recording);
            if (is_file($file)) {
                @unlink($file);
            }
            if (! $this->media->delete(OrderChatMediaStorage::DISK_R2, $recording->path) || is_file($file)) {
                $result['failed']++;

                continue;
            }
            $recording->update(['status' => OrderCallRecording::STATUS_DELETED, 'path' => null, 'deleted_at' => now()]);
            $result['deleted']++;
        }

        if ($result['failed'] > 0) {
            Log::error('CallRecording: expired recordings could not be deleted', $result);
        }

        return $result;
    }

    /**
     * ลิงก์ฟังอายุ 5 นาที + จดว่าใครเปิดฟัง (เครื่องเล่นขอไฟล์หลายครั้งต่อการฟังหนึ่งครั้ง — นับครั้งเดียวใน 5 นาที)
     */
    public function listen(OrderCallRecording $recording, int $adminId, ?string $ip): string
    {
        $url = $this->media->r2TemporaryUrl((string) $recording->path, 5);

        $seen = DB::table('order_call_recording_listens')
            ->where('recording_id', $recording->id)
            ->where('user_id', $adminId)
            ->where('listened_at', '>', now()->subMinutes(5))
            ->exists();
        if (! $seen) {
            DB::table('order_call_recording_listens')->insert([
                'recording_id' => $recording->id,
                'user_id' => $adminId,
                'ip' => $ip,
                'listened_at' => now(),
            ]);
        }

        return $url;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * ชิ้นแรก → หาสายของผู้ใช้คนนี้ที่รับหลังออกลิงก์ (ผู้โทรขอลิงก์ก่อนสายถูกสร้าง จึงยังไม่มีเลขสายในลิงก์)
     *
     * @throws OrderChatException
     */
    private function open(int $userId, string $nonce, int $issuedAt, int $seq, string $data): OrderCallRecording
    {
        $format = $this->sniff($data);
        if ($seq !== 0 || $format === null) {
            throw $this->refuse('ไฟล์เสียงไม่ถูกต้อง', 422);
        }

        $call = OrderCall::query()
            ->where(fn ($q) => $q->where('caller_user_id', $userId)->orWhere('callee_user_id', $userId))
            ->where('accepted_at', '>=', now()->setTimestamp($issuedAt)->subSecond())
            ->orderBy('id')
            ->first();

        if (! $call || ! $this->accepts($call)) {
            throw $this->refuse('ไม่พบสายที่บันทึกได้', 404);
        }

        return OrderCallRecording::create([
            'call_id' => $call->id,
            'user_id' => $userId,
            'nonce' => $nonce,
            'status' => OrderCallRecording::STATUS_RECORDING,
            'extension' => $format[0],
            'mime' => $format[1],
            'next_seq' => 0,
            'bytes' => 0,
        ]);
    }

    private function accepts(?OrderCall $call): bool
    {
        return $call !== null
            && $call->recording_notice
            && $call->accepted_at !== null
            && ($call->ended_at === null || $call->ended_at->gte(now()->subSeconds(self::GRACE_SECONDS)));
    }

    /**
     * ชนิดไฟล์จากหัวไฟล์จริง (ไม่เชื่อ Content-Type ที่ส่งมา)
     *
     * @return array{0: string, 1: string}|null
     */
    private function sniff(string $data): ?array
    {
        return match (true) {
            str_starts_with($data, "\x1A\x45\xDF\xA3") => ['webm', 'audio/webm'],
            str_starts_with($data, 'OggS') => ['ogg', 'audio/ogg'],
            substr($data, 4, 4) === 'ftyp' => ['m4a', 'audio/mp4'],
            default => null,
        };
    }

    /**
     * เขียนที่ตำแหน่งที่จดไว้ — รอบก่อนเขียนไปแล้วแต่บันทึกฐานข้อมูลไม่สำเร็จ จะไม่ได้เสียงซ้ำ
     */
    private function writeAt(string $file, int $offset, string $data): void
    {
        $dir = dirname($file);
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new \RuntimeException('cannot create call recording folder');
        }

        $handle = fopen($file, 'c+b');
        if ($handle === false) {
            throw new \RuntimeException('cannot open call recording file');
        }
        try {
            ftruncate($handle, $offset);
            fseek($handle, $offset);
            if (fwrite($handle, $data) !== strlen($data)) {
                throw new \RuntimeException('call recording write incomplete');
            }
        } finally {
            fclose($handle);
        }
    }

    /** ลบไฟล์จากรอบที่ส่งไม่จบ ก่อนใช้ชื่อใหม่ */
    private function forgetRemote(OrderCallRecording $recording): void
    {
        if ($recording->path !== null && ! $this->media->delete(OrderChatMediaStorage::DISK_R2, $recording->path)) {
            throw new \RuntimeException('previous upload could not be removed');
        }
    }

    private function tempFile(OrderCallRecording $recording): string
    {
        return storage_path(self::TEMP_DIR.'/'.$recording->id.'.'.$recording->extension);
    }

    private function refuse(string $message, int $status): OrderChatException
    {
        return OrderChatException::make('RECORDING_REFUSED', $message, $status);
    }
}
