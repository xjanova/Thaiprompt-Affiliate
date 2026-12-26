<?php

namespace App\Services\Live;

use App\Exceptions\LiveException;
use App\Models\LiveComment;
use App\Models\LiveCommentBan;
use App\Models\LiveSession;
use App\Models\User;
use App\Services\Gifts\CosmeticService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * คอมเมนต์ในไลฟ์: ส่ง / อ่าน / ซ่อน / ห้ามผู้ใช้
 *
 * ความปลอดภัย: ตัดแท็ก HTML และอักขระควบคุมก่อนเก็บ · ฝั่งแสดงผลต้อง escape อีกชั้น (x-text / {{ }})
 * จำกัดความถี่ต่อผู้ใช้ และกันข้อความซ้ำรัวๆ
 */
class LiveCommentService
{
    public const MAX_LENGTH = 300;

    public function __construct(
        private readonly LiveSettings $settings,
        private readonly LiveRealtime $realtime,
    ) {}

    /**
     * ส่งคอมเมนต์
     *
     * @return array<string, mixed> คอมเมนต์ในรูปแบบที่หน้าดูใช้
     *
     * @throws LiveException LIVE_INVALID_STATE|COMMENT_BLOCKED|COMMENT_TOO_FAST|VALIDATION_ERROR
     */
    public function post(LiveSession $session, User $user, string $body): array
    {
        if (! $session->isLive()) {
            throw LiveException::make(LiveException::LIVE_INVALID_STATE, 'ไลฟ์นี้ไม่ได้ออกอากาศอยู่ จึงคอมเมนต์ไม่ได้', 409);
        }

        $isSeller = (int) $session->user_id === (int) $user->id;

        if (! $isSeller) {
            if (! $session->comments_enabled) {
                throw LiveException::make(LiveException::COMMENT_BLOCKED, 'ร้านปิดคอมเมนต์ของไลฟ์นี้', 403);
            }

            if (LiveCommentBan::where('store_id', $session->store_id)->where('user_id', $user->id)->exists()) {
                throw LiveException::make(LiveException::COMMENT_BLOCKED, 'คุณถูกร้านนี้ระงับการคอมเมนต์', 403);
            }
        }

        $text = $this->clean($body);
        if ($text === '') {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'กรุณาพิมพ์ข้อความ', 422);
        }

        $rateKey = 'live-comment:'.$user->id;
        if (RateLimiter::tooManyAttempts($rateKey, $this->settings->commentRatePerMinute())) {
            throw LiveException::make(LiveException::COMMENT_TOO_FAST, 'คุณคอมเมนต์เร็วเกินไป กรุณารอสักครู่', 429, [
                'retry_after' => RateLimiter::availableIn($rateKey),
            ]);
        }

        // ข้อความเดิมซ้ำภายใน 10 วินาที = สแปม/กดส่งซ้ำ → ไม่บันทึกแถวใหม่
        if (! Cache::add('live:comment:dup:'.$session->id.':'.$user->id.':'.md5($text), 1, 10)) {
            throw LiveException::make(LiveException::COMMENT_TOO_FAST, 'คุณเพิ่งส่งข้อความนี้ไปแล้ว', 429);
        }

        RateLimiter::hit($rateKey, 60);

        $comment = LiveComment::create([
            'live_session_id' => $session->id,
            'user_id' => $user->id,
            'body' => $text,
            'is_seller' => $isSeller,
        ]);
        $comment->setRelation('user', $user);

        LiveSession::whereKey($session->id)->increment('comments_count');

        $payload = $this->present($comment);
        $this->realtime->push((int) $session->id, 'comment.created', $payload, false);

        return $payload;
    }

    /**
     * คอมเมนต์ที่ใหม่กว่า $afterId (0 = ชุดล่าสุด) เรียงเก่า → ใหม่
     *
     * @return array<int, array<string, mixed>>
     */
    public function since(LiveSession $session, int $afterId = 0, int $limit = 50): array
    {
        $limit = max(1, min(100, $limit));

        $query = LiveComment::with('user:id,name')
            ->where('live_session_id', $session->id)
            ->where('is_hidden', false);

        if ($afterId > 0) {
            $rows = $query->where('id', '>', $afterId)->orderBy('id')->limit($limit)->get();
        } else {
            $rows = $query->orderByDesc('id')->limit($limit)->get()->reverse()->values();
        }

        // 🏅 ของแต่งของทุกคนในชุดนี้ — อ่านแคชครั้งเดียว (กัน N+1)
        $cosmetics = app(CosmeticService::class)->forUsers($rows->pluck('user_id'));

        return $rows->map(fn (LiveComment $comment) => $this->present($comment, $cosmetics))->all();
    }

    /**
     * ซ่อนคอมเมนต์ (ร้านเจ้าของไลฟ์ หรือแอดมิน)
     */
    public function hide(LiveSession $session, int $commentId, User $by): bool
    {
        $updated = LiveComment::where('live_session_id', $session->id)
            ->whereKey($commentId)
            ->where('is_hidden', false)
            ->update(['is_hidden' => true, 'hidden_by' => $by->id]);

        if ($updated) {
            $this->realtime->push((int) $session->id, 'comment.hidden', ['id' => $commentId]);
        }

        return $updated === 1;
    }

    /**
     * ห้ามผู้ใช้คอมเมนต์ในไลฟ์ของร้านนี้ + ซ่อนข้อความของเขาในไลฟ์นี้
     *
     * @throws LiveException VALIDATION_ERROR
     */
    public function ban(LiveSession $session, int $userId, User $by, ?string $reason = null): void
    {
        if ($userId === (int) $session->user_id) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'ระงับตัวเองไม่ได้', 422);
        }
        if (! User::whereKey($userId)->exists()) {
            throw LiveException::make(LiveException::VALIDATION_ERROR, 'ไม่พบผู้ใช้นี้', 404);
        }

        LiveCommentBan::updateOrCreate(
            ['store_id' => $session->store_id, 'user_id' => $userId],
            ['banned_by' => $by->id, 'reason' => $reason !== null ? mb_substr(trim(strip_tags($reason)), 0, 255) : null]
        );

        LiveComment::where('live_session_id', $session->id)
            ->where('user_id', $userId)
            ->where('is_hidden', false)
            ->update(['is_hidden' => true, 'hidden_by' => $by->id]);

        $this->realtime->push((int) $session->id, 'comment.user_banned', ['user_id' => $userId]);
    }

    public function unban(int $storeId, int $userId): void
    {
        LiveCommentBan::where('store_id', $storeId)->where('user_id', $userId)->delete();
    }

    /**
     * ทำความสะอาดข้อความ: ตัดแท็ก/อักขระควบคุม ยุบช่องว่าง จำกัดความยาว แล้วปิดคำต้องห้าม
     */
    public function clean(string $body): string
    {
        $text = strip_tags($body);
        $text = (string) preg_replace('/[\x{0000}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        $text = mb_substr($text, 0, self::MAX_LENGTH);

        foreach ($this->settings->bannedWords() as $word) {
            $text = (string) preg_replace('/'.preg_quote($word, '/').'/iu', str_repeat('*', min(8, mb_strlen($word))), $text);
        }

        return trim($text);
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @param  array<int, array<string, mixed>|null>|null  $cosmetics  ของแต่งที่โหลดไว้แล้ว [userId => …] (null = โหลดเอง)
     */
    private function present(LiveComment $comment, ?array $cosmetics = null): array
    {
        $name = trim((string) ($comment->user?->name ?? ''));

        return [
            'id' => (int) $comment->id,
            'user_id' => (int) $comment->user_id,
            'name' => $name !== '' ? mb_substr($name, 0, 30) : 'ผู้ชม',
            'body' => (string) $comment->body,
            'is_seller' => (bool) $comment->is_seller,
            // 🎁 บรรทัดของขวัญ (null = คอมเมนต์ปกติ) — หน้าดูเล่นแอนิเมชันเมื่อเจอบรรทัดใหม่ที่มีค่านี้
            'gift' => $comment->gift ?: null,
            // 🏅 ของแต่งเกียรติยศที่ผู้คอมเมนต์สวมอยู่ {name_color, badges[], frame} (null = ไม่มี)
            'cosmetics' => $cosmetics !== null
                ? ($cosmetics[(int) $comment->user_id] ?? null)
                : app(CosmeticService::class)->forUser((int) $comment->user_id),
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }
}
