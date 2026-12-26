<?php

namespace App\Services\FreshMarketBot;

use App\Models\FreshMarketSeller;
use App\Models\Rider;
use App\Models\User;
use App\Models\VendorStore;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

/**
 * 🔗 สมุดลิงก์ของพี่ตลาด — ที่เดียวที่สร้างลิงก์ในคำตอบ
 *
 * รายการอยู่ที่ config/fresh_market_bot.php > links (ชื่อ route จริง)
 * AI เขียน URL เองไม่ได้: เลือกได้แค่ "คีย์" ผ่านแท็ก [LINK:คีย์] แล้วโค้ดนี้แปลงเป็น URL จริง
 * และเปลี่ยนปลายทางตามสถานะผู้ใช้ (มีร้านแล้ว → หน้าจัดการร้าน ไม่ใช่หน้าสมัคร)
 */
class MarketLinkGuide
{
    /** ลิงก์ต่อคำตอบ — มากกว่านี้ลูกค้าเลือกไม่ถูก */
    public const MAX_PER_REPLY = 3;

    /** URL หรือโดเมนที่ AI พิมพ์มาเอง (ทั้งแบบ markdown และแบบไม่มี http) */
    private const URL_PATTERN = '~\[[^\]\n]*\]\(\s*[^)\s]+\s*\)|(?:https?://|www\.)[^\s<>"\'()]+|(?<![\w@.])(?:[a-z0-9-]+\.)+(?:com|net|org|online|co\.th|in\.th|th|io|app|me|shop|store|link)(?:/[^\s<>"\'()]*)?~iu';

    /**
     * สถานะของคนที่คุยอยู่ (ใช้เลือกปลายทางของลิงก์)
     *
     * @return array{member: bool, shop: bool, store: bool, rider: bool}
     */
    public function statusFor(?User $user, ?string $lineUserId = null): array
    {
        try {
            return [
                'member' => $user !== null,
                'shop' => ($user && FreshMarketSeller::where('user_id', $user->id)->exists())
                    || ($lineUserId && FreshMarketSeller::where('line_user_id', $lineUserId)->exists()),
                'store' => $user !== null && VendorStore::currentQuery($user)->exists(),
                'rider' => $user !== null && Rider::where('user_id', $user->id)->exists(),
            ];
        } catch (\Throwable $e) {
            Log::warning('MarketLinkGuide: อ่านสถานะผู้ใช้ไม่สำเร็จ → ใช้ลิงก์แบบคนทั่วไป', ['error' => $e->getMessage()]);

            return ['member' => $user !== null, 'shop' => false, 'store' => false, 'rider' => false];
        }
    }

    /**
     * แปลงคีย์เป็นลิงก์จริงตามสถานะผู้ใช้ (ไม่ซ้ำ ไม่เกิน $max อัน · คีย์ที่ไม่รู้จัก/route หาย = ข้าม)
     *
     * @param  array<int, string>  $keys
     * @param  array<string, bool>  $status  จาก statusFor()
     * @return array<string, array{label: string, url: string, login: bool}>
     */
    public function resolve(array $keys, array $status = [], int $max = self::MAX_PER_REPLY): array
    {
        $links = [];

        foreach ($keys as $key) {
            $key = $this->finalKey((string) $key, $status);
            if ($key === null || isset($links[$key])) {
                continue;
            }

            $entry = $this->entry($key);
            if ($entry === null) {
                continue;
            }

            $links[$key] = [
                'label' => $entry['label'],
                'url' => route($entry['route']),
                'login' => (bool) ($entry['login'] ?? false),
            ];

            if (count($links) >= $max) {
                break;
            }
        }

        return $links;
    }

    /**
     * ข้อความลิงก์ต่อท้ายคำตอบ ('' = ไม่มีลิงก์)
     *
     * @param  array<int, string>  $keys
     * @param  array<string, bool>  $status
     */
    public function render(array $keys, array $status = [], int $max = self::MAX_PER_REPLY): string
    {
        $links = $this->resolve($keys, $status, $max);
        if ($links === []) {
            return '';
        }

        $lines = [];
        $needsLogin = false;
        foreach ($links as $link) {
            $lines[] = $link['label']."\n".$link['url'];
            $needsLogin = $needsLogin || ($link['login'] && empty($status['member']));
        }

        if ($needsLogin) {
            $lines[] = '(ถ้ายังไม่ได้เข้าสู่ระบบ เว็บจะพาไปเข้าสู่ระบบก่อนครับ)';
        }

        return implode("\n\n", $lines);
    }

    /**
     * รายการคีย์ให้ AI เลือก (เฉพาะที่ใช้ได้กับคนนี้)
     *
     * @param  array<int, string>  $keys
     * @param  array<string, bool>  $status
     */
    public function menuForPrompt(array $keys, array $status = []): string
    {
        $lines = [];
        foreach ($keys as $key) {
            $key = $this->finalKey((string) $key, $status);
            $entry = $key !== null ? $this->entry($key) : null;
            if ($entry !== null) {
                $lines[$key] = "- {$key}: {$entry['use']}";
            }
        }

        return implode("\n", $lines);
    }

    /**
     * แยกแท็ก [LINK:คีย์] ออกจากคำตอบ AI และลบ URL ทุกอันที่ AI พิมพ์มาเอง
     *
     * @return array{text: string, keys: array<int, string>}
     */
    public function extract(string $text): array
    {
        $keys = [];
        $text = (string) preg_replace_callback('/\[\s*LINK\s*:\s*([a-z_ ,|]+)\]/iu', function (array $m) use (&$keys): string {
            foreach (preg_split('/[\s,|]+/', strtolower($m[1])) ?: [] as $key) {
                if ($this->entry($key) !== null) {
                    $keys[] = $key;
                }
            }

            return '';
        }, $text);

        return ['text' => $this->tidy($this->stripUrls($text)), 'keys' => array_values(array_unique($keys))];
    }

    /** ลบ URL ที่ไม่ได้มาจากสมุดลิงก์ */
    public function stripUrls(string $text): string
    {
        $out = preg_replace(self::URL_PATTERN, '', $text);

        return is_string($out) ? $out : $text;
    }

    /**
     * @return array<int, string>
     */
    public function keys(): array
    {
        return array_keys((array) config('fresh_market_bot.links', []));
    }

    /**
     * ปลายทางจริงของคีย์ตามสถานะ (null = ไม่มีหน้าให้ไป)
     *
     * @param  array<string, bool>  $status
     */
    private function finalKey(string $key, array $status): ?string
    {
        $entry = $this->entry($key);
        if ($entry === null) {
            return null;
        }

        if (isset($entry['needs']) && empty($status[$entry['needs']])) {
            return $entry['else'] ?? null;
        }
        if (isset($entry['unless']) && ! empty($status[$entry['unless']])) {
            return $entry['instead'] ?? null;
        }

        return $key;
    }

    private function entry(string $key): ?array
    {
        $entry = config('fresh_market_bot.links.'.$key);

        return is_array($entry) && Route::has($entry['route'] ?? '') ? $entry : null;
    }

    /** เก็บกวาดหลังตัดลิงก์: วงเล็บว่าง ลูกศรค้างท้ายบรรทัด บรรทัดว่างซ้ำ */
    private function tidy(string $text): string
    {
        $text = (string) preg_replace('/\(\s*\)|\[\s*\]/u', '', $text);
        $text = (string) preg_replace('/[ \t]*(?:👉|➡️|→|🔗|:)[ \t]*$/mu', '', $text);
        $text = (string) preg_replace('/[ \t]{2,}/u', ' ', $text);
        $text = (string) preg_replace('/\n{3,}/u', "\n\n", $text);

        return trim($text);
    }
}
