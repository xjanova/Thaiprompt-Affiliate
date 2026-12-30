<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use App\Models\LiveSession;
use App\Models\PartyBlock;
use App\Models\StoreFollower;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Http\Request;

/**
 * ฝั่งคนดู (ใช้ร่วมกันทั้งหน้าเว็บและ API ของแอป): รายการไลฟ์ / รายละเอียด / ถามสถานะซ้ำ / เปิดแจ้งเตือนร้าน
 */
class LiveWatchService
{
    public function __construct(
        private readonly LiveSettings $settings,
        private readonly LivePresenter $presenter,
        private readonly LiveCommentService $comments,
        private readonly LiveViewerService $viewers,
    ) {}

    /**
     * ไลฟ์ที่คนดูเปิดได้ (กำลังไลฟ์ / ตั้งเวลาไว้ / จบแล้ว) — ยกเลิกหรือระบบปิด = ไม่พบ
     *
     * @throws LiveException LIVE_NOT_FOUND
     */
    public function findVisible(int $sessionId): LiveSession
    {
        $session = $this->settings->enabled()
            ? LiveSession::with('store')->whereKey($sessionId)->where('status', '!=', LiveSession::STATUS_CANCELLED)->first()
            : null;

        if (! $session || ! $session->store || ! $session->store->is_active) {
            throw LiveException::make(LiveException::LIVE_NOT_FOUND, 'ไม่พบไลฟ์นี้', 404);
        }

        return $session;
    }

    /**
     * หน้ารวมไลฟ์: กำลังไลฟ์ (คนดูมากก่อน) + กำลังจะมา + ย้อนหลังล่าสุด
     * ส่ง $viewer มา = ตัดไลฟ์ของคนที่เขาบล็อกไว้ออก
     *
     * @return array{live: array<int, array<string, mixed>>, upcoming: array<int, array<string, mixed>>, replays: array<int, array<string, mixed>>}
     */
    public function listing(?User $viewer = null): array
    {
        if (! $this->settings->enabled()) {
            return ['live' => [], 'upcoming' => [], 'replays' => []];
        }

        // ผู้ใช้บล็อกใครไว้ (บทบาทไหนก็ตาม) = ไม่เห็นไลฟ์ของคนนั้น
        $hidden = $viewer ? PartyBlock::where('blocker_user_id', $viewer->id)->pluck('blocked_user_id')->all() : [];
        $base = fn () => LiveSession::with('store')->whereHas('store', fn ($q) => $q->where('is_active', true))
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('user_id', $hidden));

        $live = $base()->live()->orderByDesc('viewer_count')->orderByDesc('started_at')->limit(24)->get();
        $upcoming = $base()->where('status', LiveSession::STATUS_SCHEDULED)
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '>=', now()->subHour())
            ->orderBy('scheduled_at')
            ->limit(12)
            ->get();
        $replays = $base()->where('status', LiveSession::STATUS_ENDED)
            ->where('ingest_mode', LiveSession::INGEST_RTMPS)
            ->whereNotNull('cf_input_uid')
            ->whereNull('recording_purged_at')
            ->orderByDesc('ended_at')
            ->limit(12)
            ->get();

        $cards = fn ($rows) => $rows->map(fn (LiveSession $s) => $this->presenter->card($s))->all();

        return ['live' => $cards($live), 'upcoming' => $cards($upcoming), 'replays' => $cards($replays)];
    }

    /**
     * ข้อมูลเปิดหน้าดูครั้งแรก
     *
     * @return array<string, mixed>
     */
    public function detail(LiveSession $session, Request $request): array
    {
        $user = $request->user();

        return [
            'session' => $this->presenter->card($session),
            'state' => $this->presenter->state($session),
            'comments' => $this->comments->since($session, 0, 40),
            // 🏅 ของแต่งเกียรติยศของผู้ไลฟ์ (หัวห้องไลฟ์)
            'host' => [
                'user_id' => (int) $session->user_id,
                'cosmetics' => app(\App\Services\Gifts\CosmeticService::class)->forUser((int) $session->user_id),
            ],
            'viewer' => [
                'is_host' => $user && (int) $user->id === (int) $session->user_id,
                'notify_live' => $user ? $this->notifyEnabled($user, (int) $session->store_id) : false,
            ],
        ];
    }

    /**
     * ถามสถานะซ้ำ (ทุก 2–3 วินาที): สถานะ + คอมเมนต์ใหม่ + นับว่ายังดูอยู่
     *
     * @return array<string, mixed>
     */
    public function poll(LiveSession $session, Request $request, int $afterCommentId): array
    {
        $this->viewers->heartbeat(
            $session,
            $this->viewers->viewerKey($request),
            $request->user()?->id,
            $request->is('api/*') ? 'app' : 'web'
        );

        return [
            'state' => $this->presenter->state($session),
            'comments' => $this->comments->since($session, max(0, $afterCommentId), 50),
        ];
    }

    /**
     * เปิด/ปิด "แจ้งเตือนเมื่อร้านนี้ไลฟ์" — เปิด = ติดตามร้านให้ด้วยถ้ายังไม่ได้ติดตาม
     *
     * @return array{notify_live: bool, following: bool}
     */
    public function setNotify(User $user, VendorStore $store, bool $enabled): array
    {
        $follower = StoreFollower::where('user_id', $user->id)->where('store_id', $store->id)->first();

        if (! $follower && $enabled) {
            StoreFollower::toggle((int) $user->id, (int) $store->id, ['notify_live' => true]);

            return ['notify_live' => true, 'following' => true];
        }

        if ($follower) {
            $follower->update(['notify_live' => $enabled]);
        }

        return ['notify_live' => $follower ? $enabled : false, 'following' => (bool) $follower];
    }

    private function notifyEnabled(User $user, int $storeId): bool
    {
        return StoreFollower::where('user_id', $user->id)->where('store_id', $storeId)->where('notify_live', true)->exists();
    }
}
