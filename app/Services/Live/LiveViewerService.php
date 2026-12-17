<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use App\Models\LiveSession;
use App\Models\LiveViewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * นับคนดูจากสัญญาณชีพ (หน้าดูส่งมาพร้อมการถามสถานะ) + ปุ่มหัวใจ
 *
 * คนดู 1 คน = viewer_key 1 ค่า (user:{id} หรือ guest:{hash ของ session/IP})
 * "กำลังดู" = ส่งสัญญาณภายใน ACTIVE_SECONDS วินาทีล่าสุด
 */
class LiveViewerService
{
    public const ACTIVE_SECONDS = 45;

    /** เขียนฐานข้อมูลต่อคนดูไม่ถี่กว่านี้ (วินาที) */
    private const WRITE_EVERY = 15;

    /**
     * กุญแจคนดูของคำขอนี้
     */
    public function viewerKey(Request $request): string
    {
        if ($user = $request->user()) {
            return 'user:'.$user->id;
        }

        $seed = $request->hasSession() ? $request->session()->getId() : ($request->ip().'|'.substr((string) $request->userAgent(), 0, 120));

        return 'guest:'.substr(hash('sha256', $seed), 0, 40);
    }

    /**
     * บันทึกว่าคนดูนี้ยังดูอยู่
     */
    public function heartbeat(LiveSession $session, string $viewerKey, ?int $userId = null, ?string $platform = null): void
    {
        if (! $session->isLive()) {
            return;
        }

        if (! Cache::add('live:hb:'.$session->id.':'.md5($viewerKey), 1, self::WRITE_EVERY)) {
            return;
        }

        $now = now();
        $inserted = LiveViewer::insertOrIgnore([
            'live_session_id' => $session->id,
            'viewer_key' => mb_substr($viewerKey, 0, 80),
            'user_id' => $userId,
            'platform' => $platform !== null ? mb_substr($platform, 0, 20) : null,
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        if ($inserted === 1) {
            if (! str_starts_with($viewerKey, 'host:')) {
                LiveSession::whereKey($session->id)->increment('total_viewers');
            }

            return;
        }

        LiveViewer::where('live_session_id', $session->id)
            ->where('viewer_key', $viewerKey)
            ->update(['last_seen_at' => $now]);
    }

    /**
     * นับคนที่กำลังดูแล้วบันทึกลงไลฟ์ (เรียกจากงานรายนาที และตอนสร้างสถานะ ไม่ถี่กว่า 10 วินาที)
     */
    public function refreshCount(LiveSession $session, bool $force = false): int
    {
        if (! $session->isLive()) {
            return 0;
        }

        if (! $force && ! Cache::add('live:count:'.$session->id, 1, 10)) {
            return (int) $session->viewer_count;
        }

        $count = LiveViewer::where('live_session_id', $session->id)
            ->where('last_seen_at', '>=', now()->subSeconds(self::ACTIVE_SECONDS))
            ->where('viewer_key', 'not like', 'host:%')
            ->count();

        LiveSession::whereKey($session->id)->update(['viewer_count' => $count]);
        LiveSession::whereKey($session->id)->where('peak_viewers', '<', $count)->update(['peak_viewers' => $count]);
        $session->viewer_count = $count;
        $session->peak_viewers = max((int) $session->peak_viewers, $count);
        $session->syncOriginalAttributes(['viewer_count', 'peak_viewers']);

        return $count;
    }

    /**
     * ต่ออายุสัญญาณชีพของผู้ไลฟ์ทันที (งานรายนาทีเรียกเมื่อ Cloudflare ยืนยันว่ามีภาพเข้าอยู่) — ไม่ผ่านตัวหน่วง 15 วิ
     */
    public function touchHost(LiveSession $session): void
    {
        $key = 'host:'.$session->user_id;
        $now = now();

        $inserted = LiveViewer::insertOrIgnore([
            'live_session_id' => $session->id,
            'viewer_key' => $key,
            'user_id' => $session->user_id,
            'platform' => 'ingest',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
        ]);

        if ($inserted !== 1) {
            LiveViewer::where('live_session_id', $session->id)->where('viewer_key', $key)->update(['last_seen_at' => $now]);
        }
    }

    /**
     * ผู้ไลฟ์ยังเปิดหน้าควบคุมอยู่ครั้งสุดท้ายเมื่อไร (null = ไม่เคยส่งสัญญาณ)
     */
    public function hostLastSeen(LiveSession $session): ?\Illuminate\Support\Carbon
    {
        return LiveViewer::where('live_session_id', $session->id)
            ->where('viewer_key', 'host:'.$session->user_id)
            ->first()?->last_seen_at;
    }

    /**
     * กดหัวใจ (ส่งเป็นชุดได้ครั้งละไม่เกิน 20)
     *
     * @throws LiveException LIVE_INVALID_STATE
     */
    public function like(LiveSession $session, string $viewerKey, int $count = 1): int
    {
        if (! $session->isLive()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้ไม่ได้ออกอากาศอยู่', 409);
        }

        $count = max(1, min(20, $count));
        $rateKey = 'live-like:'.$session->id.':'.md5($viewerKey);

        // เกินโควตาต่อนาที = รับทราบเงียบๆ ไม่เพิ่มยอด (ไม่ต้องขึ้น error ให้คนดู)
        if (! RateLimiter::tooManyAttempts($rateKey, 30)) {
            RateLimiter::hit($rateKey, 60);
            LiveSession::whereKey($session->id)->increment('likes_count', $count);
        }

        return (int) LiveSession::whereKey($session->id)->value('likes_count');
    }
}
