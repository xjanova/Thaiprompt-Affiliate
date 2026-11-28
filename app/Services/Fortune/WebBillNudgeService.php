<?php

namespace App\Services\Fortune;

use App\Models\FortunePage;
use App\Models\FortuneWebHandoff;
use App\Models\LineBotConversation;
use App\Models\User;
use App\Services\FacebookWebhookService;
use App\Services\FortuneWebLinkService;
use App\Support\FortuneBackOfficeAccount;
use App\Support\SafeLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * 🧾 (2026-11-17) แม่หมอทักตามบิลที่ลูกค้าเปิดบนเว็บจันทราแต่ยังไม่จ่าย — ทาง Messenger ของเพจที่ลูกค้ามา
 *
 * เจ้าของ: "ควรให้แม่หมอตามในเฟซบุ๊ก หากเปิดบิลในเว็บแล้วแต่ยังไม่ชำระ" → "ทำแบบอัตโนมัติ"
 * ข้อมูลจริง 14 วัน (3–17 พ.ย.): บิลเว็บไม่จ่าย 8 คน มาจากลิงก์แชทเพจทุกคน ส่วนใหญ่กดแพ็กเกจแล้วออกไปภายในนาทีเดียว
 *
 * ใครเป็นคนตัดสินว่าจะทวง: เว็บจันทรา (เจ้าของสถานะบิล — รู้ว่าจ่าย/หมดอายุ/ลูกค้าบอกไม่มีเงิน) ยิงมาที่
 * POST /api/v1/juntra/server/bills/fb-nudge พร้อมจังหวะ 1|2 · ที่นี่รู้แค่ "ส่งถึงลูกค้าคนนี้ใน FB ได้ไหม"
 *
 * กติกา (ทุกข้อ = ไม่ส่ง และบอกเหตุผลกลับไป):
 *   - ปุ่มเข้าห้องเว็บของ FB ปิดอยู่ → disabled
 *   - หาบัญชี/PSID ไม่ได้ หรือเป็นบัญชีทีมงาน → no_customer  (PSID มาจาก fortune_web_handoffs ที่ผูก thaiprompt_user_id ตอนกดลิงก์)
 *   - แอดมินกำลังเทคโอเวอร์คุยกับลูกค้าคนนี้ → taken_over  (เว็บลองใหม่รอบหน้า)
 *   - ลูกค้าไม่ได้ทักเพจใน 24 ชม. (กติกา Messenger) → no_window
 *   - ทักคนนี้ครบ USER_DAILY_MAX ครั้งใน 24 ชม. แล้ว (ทุกบิลรวมกัน) → too_many
 *   - บิล+จังหวะนี้ส่งไปแล้ว → duplicate  (กันยิงซ้ำเมื่อเว็บส่งคำขอซ้ำ)
 *   - ส่งไม่ออก → failed
 *
 * ⚠️ ข้อความ (WebHandoffCopy::BILL_NUDGES) ไม่มีคำเรื่องเงินเลย — ด่านเงินของ FB web-only ยังคุมชั้นส่งอยู่เหมือนเดิม
 *    ไม่มี QR / เลขบัญชี / ยอดเงินใน Messenger · ลูกค้ากดปุ่ม → ห้องเว็บเปิดบิลเดิมให้เอง
 */
class WebBillNudgeService
{
    public const SENT = 'sent';

    public const DISABLED = 'disabled';

    public const NO_CUSTOMER = 'no_customer';

    public const TAKEN_OVER = 'taken_over';

    public const NO_WINDOW = 'no_window';

    public const DUPLICATE = 'duplicate';

    public const FAILED = 'failed';

    public const TOO_MANY = 'too_many';

    /** กันส่งซ้ำต่อบิล+จังหวะ — บิลเว็บอายุ 48 ชม. เก็บไว้ 3 วันพอ */
    private const SENT_TTL_DAYS = 3;

    /** ทักลูกค้าคนเดียวได้ไม่เกินกี่ครั้งใน 24 ชม. (ทุกบิลรวมกัน) = สองจังหวะของบิลเดียว */
    public const USER_DAILY_MAX = 2;

    public function __construct(private FortuneWebLinkService $links) {}

    /**
     * ทักลูกค้าใน Messenger ให้กลับไปทำบิลที่ค้างบนเว็บต่อ
     *
     * @param  int  $thaipromptUserId  users.id ฝั่ง Thaiprompt (เว็บเก็บไว้ที่ users.thaiprompt_user_id)
     * @param  string  $billRef  เลขบิลเว็บ เช่น TUP-H7VHDNYG (ใช้กันซ้ำ + log เท่านั้น ไม่ส่งถึงลูกค้า)
     * @param  int  $stage  จังหวะ 1|2 (ข้อความต่างกัน)
     * @return string หนึ่งในค่าคงที่ของคลาสนี้
     */
    public function nudge(int $thaipromptUserId, string $billRef, int $stage): string
    {
        $text = WebHandoffCopy::billNudge($stage);
        if ($text === null || ! $this->links->isEnabledFor('facebook')) {
            return self::DISABLED;
        }

        $user = User::find($thaipromptUserId);
        if (! $user instanceof User || FortuneBackOfficeAccount::is($user)) {
            return self::NO_CUSTOMER;
        }

        // PSID ล่าสุดที่ลูกค้าคนนี้ใช้กดลิงก์จากเพจ (thaiprompt_user_id ถูกเติมตอน SSO สำเร็จ)
        $handoff = FortuneWebHandoff::query()
            ->where('platform', FortuneBotMode::FB_WEB_ONLY_PLATFORM)
            ->where('thaiprompt_user_id', $user->id)
            ->whereNotNull('platform_user_id')
            ->latest('id')
            ->first();
        $psid = trim((string) $handoff?->platform_user_id);
        if ($psid === '') {
            return self::NO_CUSTOMER;
        }

        if (TakeoverSendGuard::userIsTakenOver(FortuneBotMode::FB_WEB_ONLY_PLATFORM, $psid)) {
            return self::TAKEN_OVER;
        }

        $pageId = (int) ($handoff->fortune_page_id ?? 0);
        $page = $pageId > 0 ? FortunePage::find($pageId) : null;
        $inPage = fn (callable $fn) => $page ? FortunePageContext::run($page, $fn) : $fn();

        // สร้าง service ภายใต้ context ของเพจ (โทเคนเพจผูกตอนสร้าง) — ผ่าน container เพื่อให้เทสต์สลับตัวส่งได้
        if (! $inPage(fn () => app(FacebookWebhookService::class)->hasOpenMessagingWindow($psid))) {
            return self::NO_WINDOW;
        }

        // เพดานต่อคน — หลายบิลค้างพร้อมกัน (หรือเว็บส่งเลขบิลแปลก ๆ มา) ก็ไม่ทักเกินวันละ USER_DAILY_MAX ครั้ง
        $userKey = 'fbweb:bill_nudge_user:'.$user->id;
        if (RateLimiter::tooManyAttempts($userKey, self::USER_DAILY_MAX)) {
            return self::TOO_MANY;
        }

        $dedupeKey = 'fbweb:bill_nudge:'.$billRef.':'.$stage;
        if (! Cache::add($dedupeKey, 1, now()->addDays(self::SENT_TTL_DAYS))) {
            return self::DUPLICATE;
        }

        try {
            $url = $this->links->generateChatLink(
                FortuneBotMode::FB_WEB_ONLY_PLATFORM, $psid, WebHandoffCopy::BILL_NUDGE_PATH, null, $pageId > 0 ? $pageId : null
            );
            $template = [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'button',
                        'text' => $text,
                        'buttons' => [[
                            'type' => 'web_url',
                            'url' => $url,
                            'title' => WebHandoffCopy::LABEL_WEB_ROOM,
                            'webview_height_ratio' => 'full',
                        ]],
                    ],
                ],
            ];
            $sent = (bool) $inPage(fn () => app(FacebookWebhookService::class)->sendButtonTemplate($psid, $template));
        } catch (\Throwable $e) {
            Log::warning('🧾 WebBillNudge: ส่งไม่สำเร็จ', [
                'bill_ref' => $billRef,
                'stage' => $stage,
                'error' => SafeLog::exceptionMessage($e),
            ]);
            $sent = false;
        }

        if (! $sent) {
            Cache::forget($dedupeKey);

            return self::FAILED;
        }

        RateLimiter::hit($userKey, 86400);
        $this->remember($psid, $text);

        Log::info('🧾 WebBillNudge: แม่หมอทักตามบิลเว็บใน Messenger', [
            'bill_ref' => $billRef,
            'stage' => $stage,
            'thaiprompt_user_id' => $user->id,
            'page_id' => $pageId ?: null,
        ]);

        return self::SENT;
    }

    /**
     * จดลงความจำแชทเพจ — ลูกค้าตอบกลับในเพจ บอทจะรู้ว่าแม่หมอเพิ่งทักเรื่องอะไร (best-effort)
     */
    private function remember(string $psid, string $text): void
    {
        try {
            LineBotConversation::findOrCreateForPlatform($psid, FortuneBotMode::FB_WEB_ONLY_PLATFORM, 1440)
                ->addMessage('assistant', $text);
        } catch (\Throwable $e) {
            Log::debug('🧾 WebBillNudge: จดความจำแชทไม่ได้ (ไม่กระทบการส่ง)', ['error' => SafeLog::exceptionMessage($e)]);
        }
    }
}
