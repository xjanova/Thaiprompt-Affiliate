<?php

namespace App\Services;

use App\Models\FortuneMessengerPsid;
use App\Models\FortuneReading;
use App\Models\FortuneReferral;
use App\Models\FortuneTellingSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Models\MlmProspect;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * FortuneAffiliateService
 *
 * จัดการการลงทะเบียนสมาชิกอัตโนมัติสำหรับลูกค้าดูดวง (ทุก platform)
 * - รองรับ LINE + Facebook + platform อื่นๆ
 * - สร้าง User จาก platform profile
 * - สร้าง MlmMember ต่อสายงานคนเชิญ (หรือ Super Admin)
 * - ส่ง Flex Message เชิญชวนเข้าร่วม affiliate (เฉพาะ LINE)
 * - สร้างลิงก์เชิญเพื่อนพร้อม referral tracking
 */
class FortuneAffiliateService
{
    protected FortuneTellingSetting $settings;

    public function __construct(?FortuneTellingSetting $settings = null)
    {
        $this->settings = $settings ?? FortuneTellingSetting::getSettings();
    }

    // ============================================================
    // Entry Point — เรียกจาก FortuneConversationService
    // ============================================================

    /**
     * ข้อความต้อนรับ + ชวนเพื่อนทาง LINE — ส่งหลังบันทึกข้อมูลจริงแล้วเท่านั้น
     *
     * 🐛 (2026-12-22) ตอนรับ SMS โอนเงิน ขั้นนี้อยู่ในธุรกรรมใหญ่ที่ลองใหม่ได้เมื่อฐานข้อมูลชนล็อก
     *    ส่งทันที = ลูกค้าได้ข้อความซ้ำ (กินโควตา push) และรหัสสมาชิกใบแรกเป็นของแถวที่ถูกย้อนไปแล้ว
     */
    private function sendJoinMessagesAfterCommit(string $platformUserId, User $user, MlmMember $member, LineFortuneService $lineService): void
    {
        DB::afterCommit(function () use ($platformUserId, $user, $member, $lineService) {
            try {
                // Flex #1: ข้อความต้อนรับ + รหัสสมาชิก + ปุ่ม LINE Login
                $this->sendWelcomeFlexMessage($platformUserId, $user, $member, $lineService);

                usleep(100000); // เว้น 100ms ให้ข้อความเรียงลำดับ

                // Flex #2: ชวนเพื่อน + ตัวอย่างรายได้ + ลิงก์เชิญ
                $referralLink = $this->generateReferralLink($user, $member);
                $this->sendAffiliateInviteFlexMessage($platformUserId, $user, $referralLink, $lineService);
            } catch (\Throwable $flexErr) {
                Log::warning('Fortune Affiliate: ส่ง Flex Message ไม่สำเร็จ', [
                    'user_id' => $user->id,
                    'error' => $flexErr->getMessage(),
                ]);
            }
        });
    }

    /**
     * ลงทะเบียนลูกค้าดูดวงเป็นสมาชิก Thaiprompt + MLM อัตโนมัติ
     *
     * รองรับทุก platform: LINE, Facebook, และอื่นๆ
     * เรียกหลังจากส่งคำทำนายเชิงลึกสำเร็จ
     * ทุกอย่างอยู่ใน try/catch — ห้าม error กระทบคำทำนาย
     *
     * @param  FortuneReading  $reading  บันทึกการดูดวง
     * @param  string  $platformUserId  User ID ของ platform (LINE/Facebook/etc.)
     * @param  LineFortuneService|null  $lineService  LINE service (เฉพาะ LINE platform)
     * @param  string|null  $platform  ชื่อ platform: 'line', 'facebook', etc.
     */
    public function autoRegisterFromFortune(
        FortuneReading $reading,
        string $platformUserId,
        ?LineFortuneService $lineService = null,
        ?string $platform = null
    ): ?User {
        // Auto-detect platform จาก reading ถ้าไม่ได้ระบุ
        $platform = $platform ?? $reading->platform ?? 'facebook';

        // ตรวจว่าเปิดระบบ affiliate หรือไม่
        if (! $this->settings->isFortuneAffiliateEnabled()) {
            Log::debug('Fortune Affiliate: ระบบ affiliate ปิดอยู่ (fortune_affiliate_enabled = false)', [
                'reading_id' => $reading->id,
                'platform' => $platform,
            ]);

            return null;
        }

        try {
            // ตรวจว่า User มีอยู่แล้วหรือไม่ (ค้นหาตาม platform)
            $existingUser = $this->findExistingUser($platformUserId, $platform, $reading);

            if ($existingUser) {
                // User มีอยู่แล้ว — link FortuneReading
                if (! $reading->user_id) {
                    $reading->update(['user_id' => $existingUser->id]);
                }

                // ตรวจว่ามี MlmMember หรือยัง — ถ้ายังไม่มีต้องสร้างให้
                $existingMember = MlmMember::where('user_id', $existingUser->id)->first();
                if (! $existingMember) {
                    Log::info('Fortune Affiliate: User มีอยู่แล้วแต่ยังไม่มี MlmMember — สร้างให้', [
                        'user_id' => $existingUser->id,
                        'platform_user_id' => $platformUserId,
                    ]);

                    $this->reconnectIfNoOpenTransaction();
                    $existingMember = $this->createMlmMember($existingUser, $platformUserId);

                    // สร้าง Wallet ทันที (เพื่อรองรับการโอนเงินจากกระเป๋าอื่น)
                    $this->ensureWalletExists($existingUser);

                    // ส่ง Flex Messages ถ้าเป็น LINE
                    if ($platform === 'line' && $lineService && $existingMember) {
                        $this->sendJoinMessagesAfterCommit($platformUserId, $existingUser, $existingMember, $lineService);
                    }
                } else {
                    Log::info('Fortune Affiliate: User มีอยู่แล้ว + มี MlmMember แล้ว', [
                        'user_id' => $existingUser->id,
                        'member_id' => $existingMember->id,
                    ]);
                }

                return $existingUser;
            }

            // ดึง profile จาก platform
            $profile = $this->fetchPlatformProfile($platformUserId, $platform, $lineService, $reading);

            // Reconnect DB (กัน stale connection หลัง AI generation นาน)
            $this->reconnectIfNoOpenTransaction();

            $user = null;
            $member = null;

            DB::transaction(function () use (&$user, &$member, $platformUserId, $platform, $profile, $reading) {
                // สร้าง User ตาม platform
                $user = $this->createUserFromPlatform($platformUserId, $platform, $profile, $reading);

                // Link FortuneReading
                $reading->update(['user_id' => $user->id]);

                // สร้าง MlmMember (ต่อสายงานคนเชิญหรือ Super Admin)
                $member = $this->createMlmMember($user, $platformUserId);

                // สร้าง Wallet ทันที (เพื่อรองรับการโอนเงินจากกระเป๋าอื่น)
                $this->ensureWalletExists($user);
            });

            if (! $user) {
                return null;
            }

            // ส่ง Flex Messages (เฉพาะ LINE — นอก transaction เพื่อไม่ rollback ถ้าส่งไม่ได้)
            if ($platform === 'line' && $lineService && $member) {
                $this->sendJoinMessagesAfterCommit($platformUserId, $user, $member, $lineService);
            }

            Log::info('Fortune Affiliate: ลงทะเบียนสมาชิกอัตโนมัติสำเร็จ', [
                'user_id' => $user->id,
                'member_id' => $member?->id,
                'member_code' => $member?->member_code,
                'reading_id' => $reading->id,
                'platform' => $platform,
                'platform_user_id' => $platformUserId,
            ]);

            return $user;

        } catch (\Exception $e) {
            Log::error('Fortune Affiliate: ลงทะเบียนอัตโนมัติล้มเหลว', [
                'platform' => $platform,
                'platform_user_id' => $platformUserId,
                'reading_id' => $reading->id,
                'error' => $e->getMessage(),
                'trace' => mb_substr($e->getTraceAsString(), 0, 500),
            ]);

            return null;
        }
    }

    /**
     * 🔌 ต่อ DB ใหม่กัน connection ค้างหลังงาน AI นาน — เฉพาะตอนไม่มีธุรกรรมเปิดอยู่
     *
     * ⚠️ (2026-10-04) reconnect กลางธุรกรรม = MySQL ทิ้งทุกอย่างที่ยังไม่ commit ทันที
     *   เคส: POST /sms-payment/notify ห่อทั้งก้อนด้วย DB::transaction → ตัดบิล Celtic → สมัครสมาชิกให้ลูกค้าใหม่
     *   → reconnect → การตัดบิล + SMS + nonce หายหมด → 500 ทั้งที่ลูกค้าได้ข้อความ "เริ่มเปิดไพ่" ไปแล้ว
     *   connection ที่มีธุรกรรมค้างอยู่ = เพิ่งใช้งานไป ไม่มีทาง stale
     */
    private function reconnectIfNoOpenTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            DB::reconnect();
        }
    }

    /**
     * 🌐 (2026-07-24) หา/สร้าง User สำหรับทางเข้า "ดูดวงฟรีบนเว็บ" (Magic Link)
     *
     * ใช้โดย WebFortuneGatewayController — ลูกค้ากดลิงก์จากบอทโดยยังไม่มี FortuneReading
     * reuse ระบบ lookup + creation เดิมทั้งหมด (email pattern, facebook_psid, line_user_id)
     *
     * หมายเหตุ: ไม่สร้าง MlmMember ที่นี่ — สิทธิ์รับรายได้เปิดผ่าน flow ปกติ
     * (autoRegisterFromFortune หลังดูดวง หรือหน้า affiliate บนเว็บ)
     *
     * 🪪 (2026-11-03) FB web-only — ตัวตนเดียวข้ามสาขา (invariant M1):
     *   1. หาบัญชีเดิม (คอลัมน์ facebook_psid → ตาราง PSID สำรอง → อีเมลบอท → บิลที่ผูกไว้)
     *      เจอแล้ว (FB) → ผูก PSID ลงตาราง alias พร้อมเพจ (เติมเพจให้แถว backfill / บัญชีที่บอทสร้างเดิม)
     *   2. 🔒 (2026-11-03 รีวิว) ยกเลิก "session alias" — เดิมผูก PSID ใหม่เข้าบัญชีที่ล็อกอินค้างอยู่
     *      แค่เพราะ session มี wf_psid ของเพจอื่น ⇒ เครื่อง/IAB ที่ใช้ร่วมกัน ลิงก์ที่ถูกส่งต่อ หรือ login CSRF
     *      ทำให้ PSID ของคนอื่นถูกผูกเข้าบัญชีนี้ถาวร (bind ไม่ย้ายเจ้าของ) = ยึดบัญชี/วอลเลต/สายงาน
     *      session ไม่ใช่หลักฐานว่าเป็นคนเดียวกัน → สร้างบัญชีแยกไว้ก่อน รวมทีหลังด้วยมือ/ยืนยัน FB
     *   3. ไม่เจอจริง → สร้างบัญชีบอท ตั้งชื่อจาก persona/เครดิต/บิล (ไม่ใช่ 'User')
     *      ชน unique (กดซ้อนพร้อมกัน) → หาใหม่แล้วคืนบัญชีของผู้ชนะ
     *   ครอบ Cache::lock ต่อ PSID อีกชั้น (ผู้เรียกที่ไม่ใช่ gateway ก็ได้ user เดียว)
     *
     * @param  string  $platform  'facebook' | 'line'
     * @param  string  $platformUserId  PSID (FB) หรือ LINE user id
     * @param  int|null  $pageId  fortune_pages.id ของเพจที่ออกลิงก์ (null = เพจหลัก/ไม่ทราบ)
     *
     * @example
     * $user = $service->resolveOrCreateWebUser('facebook', '24680135792468013', 5);
     */
    public function resolveOrCreateWebUser(string $platform, string $platformUserId, ?int $pageId = null): ?User
    {
        $lock = Cache::lock('fortune:web-user:'.$platform.':'.sha1($platformUserId), 15);
        $acquired = false;
        try {
            $acquired = (bool) $lock->block(5);
        } catch (LockTimeoutException) {
            // รอไม่ทัน — ไปต่อโดยไม่มี lock (unique ของ facebook_psid/email/alias ยังกันซ้ำได้)
            Log::warning('Fortune Affiliate: รอ lock สร้างบัญชีเว็บไม่ทัน — ไปต่อด้วย unique guard', [
                'platform' => $platform,
            ]);
        } catch (\Throwable $e) {
            // cache store ไม่รองรับ lock / ล่ม — ไม่ให้ทางเข้าเว็บพังเพราะเรื่องนี้
            Log::warning('Fortune Affiliate: ใช้ lock ไม่ได้', ['error' => $e->getMessage()]);
        }

        try {
            return $this->resolveOrCreateWebUserUnlocked($platform, $platformUserId, $pageId);
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * แกนของ resolveOrCreateWebUser (ไม่มี lock)
     */
    private function resolveOrCreateWebUserUnlocked(string $platform, string $platformUserId, ?int $pageId): ?User
    {
        // 🔁 ของใหม่ทั้งหมด (เติมชื่อ / ตาราง alias) เฉพาะ FB + ธง facebook_web_only เปิด
        //    LINE ทุกกรณี และ FB ตอนธงปิด = พฤติกรรมเดิม (ชื่อ 'User' · ไม่เขียนตาราง alias)
        $webOnlyFb = $platform === 'facebook' && $this->fbWebOnlyOn();

        $existing = $this->findExistingUser($platformUserId, $platform);
        if ($existing) {
            if ($webOnlyFb) {
                $this->refreshPlaceholderName($existing, $platform, $platformUserId);

                // 🪪 ผูก PSID ลงตาราง alias พร้อมเพจ — แถว backfill (fortune_page_id = null) ได้เพจเติม
                //    และบัญชีที่บอทสร้างก่อนมีตาราง alias ก็ได้แถวของตัวเอง (bind ไม่ย้ายเจ้าของเด็ดขาด)
                if (! $this->isPrivilegedAccount($existing)) {
                    FortuneMessengerPsid::bind((int) $existing->id, $platformUserId, $pageId, 'web_gateway');
                }
            }

            return $existing;
        }

        // 🔒 ไม่มี session alias แล้ว (ดู docblock ข้อ 2) — PSID ที่ไม่รู้จัก = บัญชีใหม่เสมอ

        $profile = [
            // ธงปิด / LINE: name = null → createUserFromPlatform ตั้ง 'User' เหมือนเดิม
            'name' => $webOnlyFb ? $this->resolveCustomerName($platform, $platformUserId) : null,
            'picture_url' => null,
        ];

        try {
            $user = DB::transaction(function () use ($platformUserId, $platform, $profile, $pageId, $webOnlyFb) {
                $user = $this->createUserFromPlatform($platformUserId, $platform, $profile);

                // บันทึก PSID พร้อมเพจที่สังกัด — ใช้แยก "คนละคนในเพจเดียวกัน" ตอนพิจารณา alias ครั้งหน้า
                if ($webOnlyFb) {
                    FortuneMessengerPsid::bind($user->id, $platformUserId, $pageId, 'web_gateway');
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException $e) {
            // กดซ้อนพร้อมกัน — อีกคำขอสร้างไปก่อนแล้ว → คืนบัญชีนั้น (ห้ามสร้างใบที่สอง)
            $winner = $this->findExistingUser($platformUserId, $platform);
            if ($winner) {
                Log::info('Fortune Affiliate: ชน unique ตอนสร้างบัญชีเว็บ — ใช้บัญชีที่สร้างก่อน', [
                    'user_id' => $winner->id,
                    'platform' => $platform,
                ]);

                return $winner;
            }

            throw $e;
        }

        return $user;
    }

    /**
     * 🌐 ธง facebook_web_only เปิดอยู่ไหม (นโยบายกลาง FortuneBotMode::fbWebOnly)
     */
    private function fbWebOnlyOn(): bool
    {
        return (new \App\Services\Fortune\FortuneBotMode($this->settings))->fbWebOnly();
    }

    /**
     * บัญชีทีมงาน/แอดมิน — ห้ามรับ PSID ลูกค้าลงตาราง alias
     */
    private function isPrivilegedAccount(User $user): bool
    {
        // เกณฑ์กลาง — role_id ของบทบาทลูกค้า (เช่น seller) ไม่นับเป็นทีมงาน
        return \App\Support\FortuneBackOfficeAccount::is($user);
    }

    /**
     * 🏷️ ชื่อลูกค้าสำหรับบัญชีใหม่ — persona → เครดิต → บิลล่าสุด → 'User'
     */
    private function resolveCustomerName(string $platform, string $platformUserId): string
    {
        $candidates = [];

        try {
            $candidates[] = \App\Models\FortuneCustomerPersona::findByPlatformUser($platform, $platformUserId)?->display_name;
        } catch (\Throwable) {
            // ไม่มีตาราง/คอลัมน์ — ข้าม
        }

        try {
            $candidates[] = \App\Models\FortuneUserCredit::query()
                ->where('facebook_user_id', $platformUserId)
                ->value('facebook_user_name');
        } catch (\Throwable) {
            // ข้าม
        }

        try {
            $candidates[] = FortuneReading::query()
                ->where(function ($q) use ($platformUserId) {
                    $q->where('platform_user_id', $platformUserId)
                        ->orWhere('facebook_user_id', $platformUserId);
                })
                ->whereNotNull('facebook_user_name')
                ->orderByDesc('id')
                ->value('facebook_user_name');
        } catch (\Throwable) {
            // ข้าม
        }

        foreach ($candidates as $name) {
            $name = trim((string) $name);
            if ($name !== '' && $name !== 'User' && \App\Models\FortuneUserCredit::isHumanLikeName($name)) {
                return mb_substr($name, 0, 255);
            }
        }

        return 'User';
    }

    /**
     * บัญชีบอทเดิมที่ยังชื่อ 'User' → เติมชื่อจริงถ้าหาได้ (ไม่แตะบัญชีที่ลูกค้าตั้งชื่อเอง)
     */
    private function refreshPlaceholderName(User $user, string $platform, string $platformUserId): void
    {
        try {
            if ($platform !== 'facebook' || $user->name !== 'User' || ! $user->bot_provisioned) {
                return;
            }

            $name = $this->resolveCustomerName($platform, $platformUserId);
            if ($name !== 'User') {
                $user->forceFill(['name' => $name])->save();
            }
        } catch (\Throwable $e) {
            Log::debug('Fortune Affiliate: เติมชื่อบัญชีไม่สำเร็จ (ข้ามได้)', ['error' => $e->getMessage()]);
        }
    }

    // ============================================================
    // Platform User Lookup & Profile
    // ============================================================

    /**
     * ค้นหา User ที่มีอยู่แล้วจาก platform user ID
     *
     * ค้นหาหลายช่องทาง: line_user_id, facebook_user_id, platform_user_id ใน FortuneReading
     *
     * @param  FortuneReading|null  $reading  ไม่บังคับ — ทางเข้าเว็บ (Magic Link) ไม่มี reading
     *
     * public (F34): webhook ลิงก์เชิญใช้ตัวนี้เช็คว่าคนที่กดลิงก์เป็นสมาชิก/ลูกค้าเดิมหรือเจ้าของลิงก์เอง
     */
    public function findExistingUser(string $platformUserId, string $platform, ?FortuneReading $reading = null): ?User
    {
        // 1. ค้นหาตาม platform-specific column
        if ($platform === 'line') {
            $user = User::where('line_user_id', $platformUserId)->first();
            if ($user) {
                return $user;
            }
        } elseif ($platform === 'facebook') {
            // PSID — ครอบทั้งบัญชีที่บอทสร้าง และบัญชีที่ FB OAuth สร้างแล้ว
            // map PSID ได้ (สัญญา lookup รวมอยู่ที่ User::findByMessengerPsid ที่เดียว)
            $user = User::findByMessengerPsid($platformUserId);
            if ($user) {
                return $user;
            }
        }

        // 2. ค้นหาจาก email pattern (line_{id}@thaiprompt.local หรือ fb_{id}@thaiprompt.local)
        // ✈️ (2026-09-13) สูตรอีเมลกลาง — รู้จัก telegram ('tg_…') ด้วย (เดิมได้ fb_tg_…)
        // 🔒 (2026-09-21) เฉพาะบัญชีที่ระบบสร้าง (bot_provisioned) — อีเมลรูปแบบนี้เดาได้ ใครจองไว้ก่อนจะยึดบัญชีลูกค้าได้
        $user = User::findBotAccountByLocalEmail(\App\Services\Fortune\FortuneRecipient::localEmailFor($platform, $platformUserId));
        if ($user) {
            return $user;
        }

        // 3. ค้นหาจาก FortuneReading ที่ link กับ user อยู่แล้ว
        // 🔒 (2026-11-03) FB + ธง facebook_web_only เปิด: เชื่อเฉพาะบิล FB — PSID ตรงกับ id ของแพลตฟอร์มอื่น
        //    ไม่ได้แปลว่าเป็นคนเดียวกัน (ทางเข้าเว็บ auto-login ตามผลนี้)
        //    แถวเก่าที่ platform เป็น NULL = facebook (ค่าเริ่มต้นของคอลัมน์) — ห้ามตัดทิ้ง ⇒ COALESCE
        //    ธงปิด / LINE / อื่น ๆ = คิวรีเดิมทุกประการ (ไม่กรอง platform)
        $linkedReading = FortuneReading::where(function ($q) use ($platformUserId) {
            $q->where('platform_user_id', $platformUserId)
                ->orWhere('facebook_user_id', $platformUserId);
        })
            ->when(
                $platform === 'facebook' && $this->fbWebOnlyOn(),
                fn ($q) => $q->whereRaw("COALESCE(platform, 'facebook') = ?", ['facebook'])
            )
            ->whereNotNull('user_id')
            ->latest()
            ->first();

        if ($linkedReading && $linkedReading->user_id) {
            return User::find($linkedReading->user_id);
        }

        return null;
    }

    /**
     * ดึง profile จาก platform
     */
    protected function fetchPlatformProfile(
        string $platformUserId,
        string $platform,
        ?LineFortuneService $lineService,
        FortuneReading $reading
    ): array {
        $profile = ['name' => null, 'picture_url' => null];

        // ดึง profile จาก LINE API
        if ($platform === 'line' && $lineService) {
            try {
                $lineProfile = $lineService->getUserProfile($platformUserId);
                $profile = [
                    'name' => $lineProfile['name'] ?? $lineProfile['displayName'] ?? null,
                    'picture_url' => $lineProfile['picture_url'] ?? $lineProfile['pictureUrl'] ?? null,
                ];
            } catch (\Exception $e) {
                Log::debug('Fortune Affiliate: ดึง LINE profile ไม่ได้', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // ใช้ชื่อจาก FortuneReading ถ้าไม่มีจาก platform API
        if (! $profile['name']) {
            $profile['name'] = $reading->facebook_user_name ?? $reading->user_name ?? 'User';
        }

        return $profile;
    }

    // ============================================================
    // User Creation
    // ============================================================

    /**
     * สร้าง User จาก platform profile (LINE / Facebook / อื่นๆ)
     *
     * ใช้ pattern จาก LineSignupService::createUser()
     */
    protected function createUserFromPlatform(
        string $platformUserId,
        string $platform,
        array $profile,
        ?FortuneReading $reading = null
    ): User {
        // กำหนด email ตาม platform
        // ✈️ (2026-09-13) สูตรอีเมลกลาง (line_ / tg_ / fb_) — ต้องตรงกับ findExistingUser()
        $email = \App\Services\Fortune\FortuneRecipient::localEmailFor($platform, $platformUserId);

        // เตรียมข้อมูล base
        // 🔒 (2026-07-16) เดิม Hash::make('12345678') — บัญชีที่บอทสมัครให้ทุกใบรหัสเดียวกัน
        //    + อีเมลเดาได้จากสูตร line_{uid}@thaiprompt.local + LoginController ไม่บล็อก .local
        //    → ใครรู้ LINE UID/FB PSID ของลูกค้า ล็อกอินเป็นคนนั้นได้ พร้อมเข้าถึงวอลเลต
        //    ลูกค้ากลุ่มนี้เข้าเว็บผ่าน /auth/line?redirect=... (OAuth) เสมอ ไม่เคยใช้รหัสผ่าน
        //    → สุ่มรหัสยาวทิ้งไว้ ไม่มีใครรู้ รวมถึงเราเอง
        $userData = [
            'name' => $profile['name'] ?? 'User',
            'email' => $email,
            'password' => Hash::make(Str::random(48)),
        ];

        // เพิ่มข้อมูลเฉพาะ platform
        if ($platform === 'line') {
            $userData['line_user_id'] = $platformUserId;
            if (Schema::hasColumn('users', 'line_display_name')) {
                $userData['line_display_name'] = $profile['name'] ?? null;
            }
            if (Schema::hasColumn('users', 'line_picture_url')) {
                $userData['line_picture_url'] = $profile['picture_url'] ?? null;
            }
            if (Schema::hasColumn('users', 'line_verified')) {
                $userData['line_verified'] = true;
            }
            if (Schema::hasColumn('users', 'line_linked_at')) {
                $userData['line_linked_at'] = now();
            }
        } elseif ($platform === 'facebook' && ctype_digit($platformUserId) && Schema::hasColumn('users', 'facebook_psid')) {
            // เก็บ Messenger PSID เป็นคอลัมน์จริง — เดิมฝังอยู่แค่ในอีเมล
            // fb_{PSID}@thaiprompt.local ทำให้ FB OAuth map กลับมาหาบัญชีนี้ไม่ได้
            // ctype_digit: PSID เป็นตัวเลขล้วน — กัน id แปลกปลอมหลุดเข้า unique column
            // (autoRegisterFromFortune default platform เป็น 'facebook' เมื่อ reading ไม่ระบุ)
            $userData['facebook_psid'] = $platformUserId;
        }

        $user = User::createBotProvisioned($userData);

        // ดึง birth_date จาก FortuneReading (ถ้ามี)
        if ($reading?->birth_date && Schema::hasColumn('users', 'date_of_birth')) {
            $user->update(['date_of_birth' => $reading->birth_date]);
        }

        // ใช้ avatar จาก profile (ถ้ามี)
        if (($profile['picture_url'] ?? null) && Schema::hasColumn('users', 'avatar_url')) {
            $user->update(['avatar_url' => $profile['picture_url']]);
        }

        Log::info('Fortune Affiliate: สร้าง User สำเร็จ', [
            'user_id' => $user->id,
            'name' => $user->name,
            'platform' => $platform,
            'platform_user_id' => $platformUserId,
        ]);

        return $user;
    }

    // ============================================================
    // MLM Member Creation
    // ============================================================

    /**
     * สร้าง MlmMember — ต่อสายงานคนเชิญ (FortuneReferral) หรือ Super Admin
     *
     * สร้าง Wallet ให้ User ทันที (ถ้ายังไม่มี)
     * เพื่อรองรับการรับคอมมิชชั่นและการโอนเงินจากกระเป๋าอื่น
     */
    protected function ensureWalletExists(User $user): Wallet
    {
        return Wallet::personal()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'balance' => 0,
                'currency' => 'THB',
                'status' => 'active',
            ]
        );
    }

    /**
     * ใช้ logic จาก LineSignupService::createMlmMember()
     * รองรับทุก platform — ค้นหา referral จาก platformUserId
     */
    protected function createMlmMember(User $user, string $platformUserId): ?MlmMember
    {
        try {
            // ตรวจว่ามี MlmMember อยู่แล้วหรือไม่
            $existing = MlmMember::where('user_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }

            // หา sponsor จาก FortuneReferral (ถ้ามีคนเชิญ)
            $sponsor = null;
            $referral = FortuneReferral::findActiveByPlatformUserId($platformUserId);

            // 2026-12-16: ผู้เชิญที่ถูกระงับรับสมาชิกใหม่ไม่ได้ → ตกไปผู้แนะนำตั้งต้น
            if ($referral && $referral->referrerMlmMember && $referral->referrerMlmMember->canSponsorNewMembers()) {
                $sponsor = $referral->referrerMlmMember;
                Log::info('Fortune Affiliate: พบ sponsor จากลิงก์เชิญ', [
                    'referral_id' => $referral->id,
                    'sponsor_member_id' => $sponsor->id,
                ]);
            }

            // Fallback: ผู้แนะนำตั้งต้นในหน้าตั้งค่า → Super Admin (user_id = 1)
            // 2026-12-16 (เจ้าของสั่ง): เดิม LINE OA / Facebook ที่ไม่มีรหัสไปใต้ Super Admin ตรงๆ
            // ข้ามค่าตั้งค่า ขณะที่เว็บ/แอป/Google ใช้ค่าตั้งค่าก่อน — ตอนนี้ใช้ลำดับเดียวกันทุกช่องทาง
            if (! $sponsor) {
                $sponsor = $this->signupDefaultSponsor();

                if (! $sponsor) {
                    Log::warning('Fortune Affiliate: ไม่พบ Super Admin MlmMember — ข้าม MLM enrollment');

                    return null;
                }
            }

            $member = $this->enrollUserUnderSponsor($user, $sponsor);
            if (! $member) {
                return null;
            }

            // Mark referral as converted
            if ($referral) {
                $referral->markAsConverted($user);
            }

            Log::info('Fortune Affiliate: สร้าง MlmMember สำเร็จ', [
                'member_id' => $member->id,
                'member_code' => $member->member_code,
                'sponsor_id' => $sponsor->id,
                'from_referral' => $referral !== null,
            ]);

            return $member;

        } catch (\Exception $e) {
            Log::error('Fortune Affiliate: สร้าง MlmMember ล้มเหลว', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * 🔗 (2026-12-24) ต่อสายทันทีที่เพื่อนส่งรหัสจากลิงก์ LINE — ไม่ต้องรอดูดวงบิลแรก
     *
     * เรียกหลัง FortuneReferral::claimFor() (แถวเป็น followed แล้ว) → createMlmMember หาผู้เชิญจากแถวนั้น
     * ทำไม่สำเร็จ = คืน null และแถว followed ยังอยู่ → ต่อสายตอนมีบิลแรกตามทางเดิม (30 วัน)
     * ไม่ส่งข้อความเอง — ผู้เรียกตอบผ่าน reply token (ฟรี)
     *
     * @param  array{name?: string|null, picture_url?: string|null}  $profile
     */
    public function enrollInvitedLineUser(string $lineUserId, array $profile = []): ?MlmMember
    {
        if (! $this->settings->isFortuneAffiliateEnabled()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($lineUserId, $profile) {
                $user = $this->findExistingUser($lineUserId, 'line')
                    ?? $this->createUserFromPlatform($lineUserId, 'line', $profile);
                $member = $this->createMlmMember($user, $lineUserId);
                $this->ensureWalletExists($user);

                return $member;
            });
        } catch (\Throwable $e) {
            Log::error('Fortune Affiliate: ต่อสายทันทีจากลิงก์ LINE ไม่สำเร็จ — จะต่อตอนมีบิลแรก', [
                'line_user_id' => $lineUserId,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * ผู้แนะนำเริ่มต้นของลูกค้าที่ไม่มีคนเชิญ = สมาชิกของ Super Admin (user_id = 1)
     *
     * ค่าแนะนำชั้นนี้ไม่ roll up — FortuneCommissionService ตัดสินเอง (ไม่ active → กระเป๋ากลาง)
     */
    public function defaultSponsor(): ?MlmMember
    {
        $superAdmin = User::find(1);

        return $superAdmin ? MlmMember::where('user_id', $superAdmin->id)->first() : null;
    }

    /**
     * ผู้แนะนำตั้งต้นของคนที่สมัครโดยไม่มีรหัส — ลำดับเดียวกันทุกช่องทาง (เว็บ/LINE/LINE OA/แอป/Google/Facebook)
     * ค่าตั้งค่า default_sponsor_member_code (ถ้าไม่ถูกระงับ) → สมาชิกของ Super Admin
     */
    public function signupDefaultSponsor(): ?MlmMember
    {
        $code = \App\Models\Setting::get('default_sponsor_member_code');
        if (is_string($code) && trim($code) !== '') {
            $member = MlmMember::where('member_code', trim($code))->first();
            if ($member && $member->canSponsorNewMembers()) {
                return $member;
            }
        }

        return $this->defaultSponsor();
    }

    /**
     * ตำแหน่งในผัง unilevel ใต้ผู้แนะนำ ตามกติกาความกว้าง/ล้นผัง (MlmUnilevelService)
     * หาไม่ได้ (ปิดการล้นผังและผู้แนะนำเต็ม) → เป็นลูกตรงของผู้แนะนำ เหมือนหน้าเว็บ
     *
     * @return array{sponsor_id: int, level: int, path: string}
     */
    protected function unilevelPlacementFor(MlmMember $sponsor): array
    {
        try {
            $placement = app(MlmUnilevelService::class)->findUnilevelPlacement($sponsor);
            if (is_array($placement) && isset($placement['sponsor_id'])) {
                return $placement;
            }
        } catch (\Throwable $e) {
            Log::warning('Fortune Affiliate: หาตำแหน่ง unilevel ไม่สำเร็จ — วางเป็นลูกตรงของผู้แนะนำ', [
                'sponsor_id' => $sponsor->id,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'sponsor_id' => $sponsor->id,
            'level' => $sponsor->unilevel_level + 1,
            'path' => $sponsor->unilevel_path.'/'.$sponsor->id,
        ];
    }

    /**
     * ต่อสายงาน: สร้าง MlmMember ให้ $user ใต้ $sponsor ที่ระบุ
     *
     * แกนกลางที่ใช้ร่วมกันระหว่าง auto-register (LINE/FB flow ด้านบน) และ
     * Juntra claim-referral (จันทรา.online/r/{member_code} → juntraweb →
     * POST /api/v1/juntra/mlm/claim-referral). Idempotent: ถ้า user มี
     * MlmMember อยู่แล้ว คืนตัวเดิม — ไม่ re-parent เด็ดขาด (unilevel_path
     * ของทั้ง downline จะพัง + คอมมิชชั่นย้ายสายไม่ได้)
     */
    public function enrollUserUnderSponsor(User $user, MlmMember $sponsor): ?MlmMember
    {
        try {
            $existing = MlmMember::where('user_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }

            // 2026-12-16 (เจ้าของสั่ง): ผู้แนะนำที่ถูกระงับรับสมาชิกใหม่ไม่ได้ทุกช่องทาง → ผู้แนะนำตั้งต้น
            // (กันทางที่ส่งผู้แนะนำมาตรงๆ เช่น users.sponsor_id เดิม, ลิงก์เชิญ LINE OA)
            if (! $sponsor->canSponsorNewMembers()) {
                $blockedSponsorId = $sponsor->id;
                $sponsor = $this->signupDefaultSponsor();
                if (! $sponsor || (int) $sponsor->user_id === (int) $user->id) {
                    Log::warning('Fortune Affiliate: ผู้แนะนำถูกระงับและไม่มีผู้แนะนำตั้งต้น — ข้ามการต่อสาย', [
                        'user_id' => $user->id,
                        'blocked_sponsor_id' => $blockedSponsorId,
                    ]);

                    return null;
                }
                if ((int) $user->sponsor_id === (int) MlmMember::whereKey($blockedSponsorId)->value('user_id')) {
                    $user->forceFill(['sponsor_id' => null])->save();
                }
            }

            // หา default MLM plan → ไม่มีให้ใช้แผนที่เปิดอยู่ → แผนแรก (เดียวกับการสมัครหน้าเว็บ)
            // 🐛 Fix 2026-12-16: เดิมไม่มีแผนที่ติด is_default → ข้ามการต่อสายเงียบๆ ทั้งที่เว็บต่อสายได้
            $defaultPlan = MlmPlan::where('is_default', true)->first()
                ?? MlmPlan::where('is_active', true)->orderBy('id')->first()
                ?? MlmPlan::orderBy('id')->first();
            if (! $defaultPlan) {
                Log::warning('Fortune Affiliate: ไม่พบ MLM plan — ข้าม MLM enrollment');

                return null;
            }

            // ผู้ใช้ยังไม่มีผู้แนะนำ → จดผู้แนะนำ (user id) แบบเดียวกับการสมัครหน้าเว็บ
            // 🐛 Fix 2026-12-16: จดไว้ก่อนเปิด transaction — ถ้าการสร้างสมาชิกล้มแล้วย้อนกลับ
            // การต่อสายรอบหลัง (ReferralShareService::ensureCodeFor) ยังรู้ว่าใครชวนมา ไม่ตกไปผู้แนะนำตั้งต้น
            if (! $user->sponsor_id && $sponsor->user_id && (int) $sponsor->user_id !== (int) $user->id) {
                $user->forceFill(['sponsor_id' => $sponsor->user_id])->save();
            }

            // 🐛 Fix 2026-12-16: สร้างสมาชิก + สถิติผู้แนะนำ + วางผังไบนารี + กระเป๋าเงิน ใน transaction เดียว
            // เดิมสร้างแถวสมาชิกก่อนแล้วค่อยทำส่วนที่เหลือ ถ้าล้มกลางทางจะเหลือสมาชิกครึ่งๆ กลางๆ
            // (ไม่อยู่ในผังไบนารี / ผู้แนะนำไม่ได้นับ) และเรียกซ้ำก็ไม่ซ่อม เพราะเจอแถวเดิมแล้วคืนเลย
            [$member, $placementResult] = DB::transaction(function () use ($user, $sponsor, $defaultPlan) {
                // สร้าง MLM member ก่อน (ยังไม่วาง binary — placeNewMember จะจัดการ)
                // 🐛 Fix 2026-06-12 + 2026-07-24: placement ย้ายไปรวมศูนย์ที่
                // MlmBinaryService::placeNewMember (fallback BFS หา slot ว่างจริง + retry กัน race)
                // — เดิม fallback วางใต้ sponsor ตรงๆ ซึ่ง slot อาจเต็ม → ตำแหน่งซ้ำในผัง
                // 🐛 Fix 2026-12-16: ใช้กติกาความกว้าง/ล้นผังเดียวกับการสมัครหน้าเว็บ
                // เดิมช่องทางนี้ (แอป, LINE OA, Google, Facebook) วางเป็นลูกตรงเสมอ แม้ตั้งความกว้างไว้
                // → สมัครช่องทางต่างกันได้ตำแหน่งต่างกัน ทั้งที่ใช้รหัสผู้แนะนำเดียวกัน
                $placement = $this->unilevelPlacementFor($sponsor);

                $member = MlmMember::create([
                    'user_id' => $user->id,
                    'mlm_plan_id' => $defaultPlan->id,
                    // Unilevel structure (ตำแหน่งในผัง — อาจล้นลงไปใต้คนในสายของผู้แนะนำ)
                    'unilevel_sponsor_id' => $placement['sponsor_id'],
                    'unilevel_level' => $placement['level'],
                    'unilevel_path' => $placement['path'],
                    'original_sponsor_id' => $sponsor->id,
                    // Binary sponsor (ตำแหน่ง parent/position จะถูกวางโดย placeNewMember)
                    'binary_sponsor_id' => $sponsor->id,
                    // Status
                    'status' => 'active',
                    'joined_at' => now(),
                    'member_code' => MlmMember::generateMemberCode(),
                    'is_qualified' => true,
                ]);

                // Update sponsor stats
                $sponsor->increment('total_direct_referrals');

                // วาง binary ผ่านศูนย์กลาง (อัพเดทสถิติ parent/upline ให้ครบในตัว)
                // 🐛 Fix 2026-12-16: เคารพค่า binary_auto_place_on_register แบบเดียวกับการสมัครหน้าเว็บ
                // เดิมหน้าเว็บอ่านค่านี้ แต่ช่องทางแอป/LINE/Google/Facebook วางผังไบนารีเสมอ
                $placementResult = null;
                if (\App\Models\MlmGlobalSetting::get('binary_auto_place_on_register', true)) {
                    $placementResult = app(MlmBinaryService::class)->placeNewMember($member, $sponsor);

                    if (! $placementResult) {
                        Log::warning('Fortune Affiliate: วาง binary ไม่สำเร็จ (member ยังอยู่ใน unilevel ปกติ)', [
                            'member_id' => $member->id,
                            'sponsor_id' => $sponsor->id,
                        ]);
                    }
                }

                // สร้าง Wallet รอไว้รับคอมมิชชั่นทันที
                $this->ensureWalletExists($user);

                return [$member, $placementResult];
            });

            Log::info('Fortune Affiliate: enroll ใต้ sponsor สำเร็จ', [
                'member_id' => $member->id,
                'member_code' => $member->member_code,
                'sponsor_id' => $sponsor->id,
                'binary_position' => $placementResult['position'] ?? null,
            ]);

            return $member;

        } catch (UniqueConstraintViolationException $e) {
            // อีกคำขอของ user เดียวกัน (กดซ้ำ / เปิดสองเครื่อง) สร้างสมาชิกไปก่อนแล้ว → คืนแถวนั้น ไม่ใช่ล้มเหลว
            $existing = MlmMember::where('user_id', $user->id)->first();
            if ($existing) {
                return $existing;
            }

            Log::error('Fortune Affiliate: enroll ใต้ sponsor ล้มเหลว', [
                'user_id' => $user->id,
                'sponsor_id' => $sponsor->id,
                'error' => $e->getMessage(),
            ]);

            return null;

        } catch (\Exception $e) {
            Log::error('Fortune Affiliate: enroll ใต้ sponsor ล้มเหลว', [
                'user_id' => $user->id,
                'sponsor_id' => $sponsor->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    // ============================================================
    // Flex Messages
    // ============================================================

    /**
     * Flex Message #1: ข้อความต้อนรับ + รหัสสมาชิก + ปุ่ม LINE Login
     */
    protected function sendWelcomeFlexMessage(
        string $lineUserId,
        User $user,
        MlmMember $member,
        LineFortuneService $lineService
    ): void {
        $loginUrl = url('/auth/line');
        $primaryColor = $this->settings->getLineFlexPrimaryColor();

        $flex = [
            'type' => 'bubble',
            'size' => 'mega',
            'hero' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    ['type' => 'text', 'text' => '🎉', 'size' => '4xl', 'align' => 'center'],
                ],
                'backgroundColor' => $primaryColor,
                'paddingAll' => 'lg',
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        // 🏬 (2026-08-21) ลูกค้าดูดวงรู้จักแค่ชื่อแม่หมอ — คำว่า "Thaiprompt" ไม่มีความหมายกับเขา
                        'text' => 'ยินดีต้อนรับสู่ทีม'.$this->settings->getFortuneBrandName().'!',
                        'weight' => 'bold',
                        'size' => 'lg',
                        'color' => $primaryColor,
                    ],
                    [
                        'type' => 'text',
                        'text' => 'คุณ'.($user->name ?? 'User').' เป็นสมาชิกแล้ว',
                        'size' => 'sm',
                        'color' => '#999999',
                        'margin' => 'md',
                    ],
                    ['type' => 'separator', 'margin' => 'lg'],
                    // รหัสสมาชิก
                    [
                        'type' => 'box',
                        'layout' => 'vertical',
                        'margin' => 'lg',
                        'spacing' => 'sm',
                        'contents' => [
                            [
                                'type' => 'box',
                                'layout' => 'baseline',
                                'spacing' => 'sm',
                                'contents' => [
                                    ['type' => 'text', 'text' => '🆔', 'size' => 'sm', 'flex' => 1],
                                    ['type' => 'text', 'text' => 'รหัสสมาชิก: '.($member->member_code ?? '-'), 'size' => 'sm', 'color' => '#333333', 'flex' => 5, 'weight' => 'bold'],
                                ],
                            ],
                            // 🔒 (2026-07-16) เอาบรรทัด "รหัสผ่าน: 12345678" ออก
                            //    เดิมบอทประกาศรหัสผ่านให้ลูกค้าเอง และทุกบัญชีใช้รหัสเดียวกัน
                            //    ตอนนี้รหัสถูกสุ่มทิ้ง — เข้าระบบผ่านปุ่ม LINE ด้านล่างอย่างเดียว
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => '🔒 เข้าระบบด้วยปุ่มด้านล่างได้เลย ไม่ต้องใช้รหัสผ่าน',
                        'size' => 'xs',
                        'color' => '#888888',
                        'margin' => 'md',
                        'wrap' => true,
                    ],
                    ['type' => 'separator', 'margin' => 'lg'],
                    [
                        'type' => 'text',
                        'text' => '📝 เข้าระบบเพื่อเพิ่มข้อมูล:',
                        'size' => 'sm',
                        'color' => '#aaaaaa',
                        'margin' => 'lg',
                    ],
                    [
                        'type' => 'text',
                        'text' => '• อีเมล  • เบอร์โทร  • เปลี่ยนรหัสผ่าน',
                        'size' => 'xs',
                        'color' => '#999999',
                        'margin' => 'sm',
                        'wrap' => true,
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            'type' => 'uri',
                            'label' => '🚀 เข้าสู่ระบบด้วย LINE',
                            'uri' => $loginUrl,
                        ],
                    ],
                    [
                        'type' => 'text',
                        'text' => '✅ เข้าได้ทันที ไม่ต้องใช้รหัสผ่าน',
                        'size' => 'xxs',
                        'color' => '#999999',
                        'align' => 'center',
                        'margin' => 'md',
                    ],
                ],
            ],
        ];

        $lineService->sendRichMessage($lineUserId, [
            'alt_text' => '🎉 ยินดีต้อนรับสู่ทีม'.$this->settings->getFortuneBrandName().'!',
            'contents' => $flex,
        ]);
    }

    /**
     * Flex Message #2: ชวนเพื่อนดูดวง → รับคอมมิชชั่น + ตัวอย่างรายได้
     */
    protected function sendAffiliateInviteFlexMessage(
        string $lineUserId,
        User $user,
        string $referralLink,
        LineFortuneService $lineService
    ): void {
        $primaryColor = $this->settings->getLineFlexPrimaryColor();
        $mode = $this->settings->getFortuneCommissionMode();
        $appUrl = config('app.url', 'https://main.thaiprompt.online');

        // ดึงค่าคอมมิชชั่นจาก settings (dynamic)
        // 🐛 (2026-07-15) เดิมอ่าน getFortuneStaticCommissionAmount() = คอลัมน์ "ประตู"
        //    ไม่ใช่คอลัมน์ที่จ่ายจริง + ไม่รู้จักอัตราแยกแพคเกจ → ใช้ helper กลางแทน
        if ($mode === 'static') {
            $commissionText = $this->settings->fortuneLevel1Text(true);
            // ตัวเลขที่เอาไปคูณเป็นตัวอย่างรายได้ — อิงเรต Celtic (แพคเกจหลักที่เราเชียร์)
            // แล้วกำกับไว้ให้ชัดว่าเป็นเคสไหน ห้ามปล่อยให้เข้าใจว่าได้เท่านี้ทุกแพคเกจ
            $commissionAmount = $this->settings->isFortunePackageRatesEnabled()
                ? $this->settings->getFortuneLevel1Amount(0, \App\Models\FortuneReading::READING_TYPE_CELTIC_CROSS)
                : $this->settings->getFortuneLevel1Amount($this->settings->fortuneExampleBillPrice());
            $exampleNote = $this->settings->isFortunePackageRatesEnabled() ? ' (ถ้าเลือก Celtic)' : '';
        } else {
            $preview = $this->settings->calculateFortuneCommissionPreview();
            $level1 = $preview['levels'][0] ?? null;
            $commissionAmount = $level1 ? $level1['amount'] : 0;
            $commissionText = number_format($commissionAmount, 2).' บาท';
        }

        // ข้อความหลัก — ดึงจาก settings หรือใช้ default ที่แปรผันตามค่าคอมมิชชั่น
        $inviteMessage = ! empty($this->settings->fortune_affiliate_invite_message)
            ? $this->settings->fortune_affiliate_invite_message
            : "🌟 แชร์ลิงก์ให้คนอื่น หากเขาดูดวง คุณจะได้รับบิลละ {$commissionText} เข้า Wallet ตลอดไป!";

        $flex = [
            'type' => 'bubble',
            'size' => 'mega',
            'hero' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    ['type' => 'text', 'text' => '💰', 'size' => '4xl', 'align' => 'center'],
                ],
                'backgroundColor' => '#FFB800',
                'paddingAll' => 'lg',
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    [
                        'type' => 'text',
                        'text' => "แชร์ให้เพื่อน รับ {$commissionText} ทุกบิล!",
                        'weight' => 'bold',
                        'size' => 'lg',
                        'color' => '#333333',
                        'wrap' => true,
                    ],
                    [
                        'type' => 'text',
                        'text' => $inviteMessage,
                        'size' => 'xs',
                        'color' => '#888888',
                        'margin' => 'md',
                        'wrap' => true,
                    ],
                    ['type' => 'separator', 'margin' => 'lg'],
                    [
                        'type' => 'text',
                        'text' => '📊 รายได้ของคุณ',
                        'weight' => 'bold',
                        'size' => 'sm',
                        'color' => $primaryColor,
                        'margin' => 'lg',
                    ],
                    [
                        'type' => 'text',
                        'text' => "💎 เพื่อน 1 คนดูดวง = คุณได้ {$commissionText}",
                        'size' => 'xs',
                        'color' => '#333333',
                        'weight' => 'bold',
                        'margin' => 'md',
                        'wrap' => true,
                    ],
                    [
                        'type' => 'text',
                        'text' => '🎯 ชวน 10 คน × ดูดวง 3 ครั้ง = '.number_format($commissionAmount * 10 * 3, 0).' บาท!'.$exampleNote,
                        'size' => 'xs',
                        'color' => '#333333',
                        'margin' => 'sm',
                        'wrap' => true,
                    ],
                    [
                        'type' => 'text',
                        'text' => '✅ ได้เงินเข้า Wallet ทุกครั้งที่เพื่อนดูดวง ตลอดไป!',
                        'size' => 'xs',
                        'color' => '#06C755',
                        'margin' => 'sm',
                        'wrap' => true,
                    ],
                ],
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            'type' => 'uri',
                            'label' => '📢 แชร์ลิงก์เชิญเพื่อน',
                            'uri' => $referralLink,
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'link',
                        'action' => [
                            'type' => 'uri',
                            'label' => '📖 ดูวิธีใช้และรายละเอียดเพิ่มเติม',
                            'uri' => $appUrl.'/user/dashboard',
                        ],
                    ],
                ],
            ],
        ];

        $lineService->sendRichMessage($lineUserId, [
            'alt_text' => "💰 แชร์ให้เพื่อน รับ {$commissionText} ทุกบิลตลอดไป!",
            'contents' => $flex,
        ]);
    }

    // ============================================================
    // Referral Link
    // ============================================================

    /**
     * สร้างลิงก์เชิญเพื่อนพร้อม referral tracking + MlmProspect
     *
     * สร้าง FortuneReferral คู่กับ MlmProspect เพื่อ:
     * 1. จับคู่ 100% ผ่าน LINE deep link (ref_{token})
     * 2. แสดงในหน้า "ผู้มุ่งหวัง" ของ user
     * 3. ลิงก์ไม่หมดอายุ และใช้ได้หลายคน (FortuneReferral::claimFor)
     */
    public function generateReferralLink(User $user, ?MlmMember $member = null): string
    {
        // หา member ถ้าไม่ได้ส่งมา
        if (! $member) {
            $member = MlmMember::where('user_id', $user->id)->first();
        }

        // สร้าง MlmProspect คู่กัน (แสดงในหน้าผู้มุ่งหวัง)
        $prospect = null;
        if ($member) {
            $prospect = MlmProspect::create([
                'sponsor_mlm_member_id' => $member->id,
                'sponsor_user_id' => $user->id,
                'referral_token' => FortuneReferral::generateToken(),
                'status' => 'pending',
                'is_locked' => false,
                'notes' => 'จากระบบเชิญเพื่อนดูดวง',
            ]);
        }

        // สร้าง FortuneReferral record + เชื่อมกับ prospect
        $referral = FortuneReferral::createForUser($user, $member, $prospect?->id);

        // อัพเดท invitation_url ใน prospect
        if ($prospect) {
            $prospect->update([
                'referral_token' => $referral->referral_token,
                'invitation_url' => url('/fortune/invite/'.$referral->referral_token),
            ]);
        }

        return url('/fortune/invite/'.$referral->referral_token);
    }

    // ============================================================
    // Post-Reading Affiliate Promotion — ส่งทุกครั้งหลังดูดวงเสร็จ
    // ============================================================

    /**
     * ส่งข้อความโปรโมทระบบ affiliate หลังดูดวงเสร็จ (ทุกครั้ง)
     *
     * แตกต่างจาก sendAffiliateInviteFlexMessage() ที่ส่งเฉพาะตอน auto-register (ครั้งแรก)
     * method นี้ส่ง **ทุกครั้ง** ที่ดูดวงเสร็จ เพื่อจูงใจให้แชร์ต่อ
     *
     * แสดง:
     * - ค่าแนะนำดึงจาก settings (ไม่ hardcode)
     * - ตัวอย่างรายได้ (เพื่อน 1 คน, ชวน 10 คน)
     * - ปุ่มแชร์ลิงก์ referral
     * - ปุ่มเข้าเว็บ affiliate
     * - ข้อมูลถอนเงินที่เว็บ (KYC)
     *
     * @param  FortuneReading  $reading  บันทึกการดูดวง
     * @param  string  $platformUserId  User ID ของ platform
     * @param  LineFortuneService|null  $lineService  LINE service
     * @param  string|null  $platform  ชื่อ platform
     */
    public function sendPostReadingAffiliatePromotion(
        FortuneReading $reading,
        string $platformUserId,
        ?LineFortuneService $lineService = null,
        ?string $platform = null
    ): void {
        // ตรวจว่าเปิดระบบ affiliate หรือไม่
        if (! $this->settings->isFortuneAffiliateEnabled()) {
            return;
        }

        // ปัจจุบันรองรับเฉพาะ LINE (platform อื่นขยายภายหลัง)
        $platform = $platform ?? $reading->platform ?? 'facebook';
        if ($platform !== 'line' || ! $lineService) {
            return;
        }

        // ✅ จำกัดความถี่: ส่ง promo ไม่เกิน 1 ครั้ง / 24 ชม. ต่อ user
        $cacheKey = "fortune:affiliate_promo:{$platformUserId}";
        if (\Illuminate\Support\Facades\Cache::has($cacheKey)) {
            Log::debug('Fortune Promo: ข้ามเพราะเพิ่งส่งไปไม่ถึง 24 ชม.', [
                'line_user_id' => $platformUserId,
            ]);

            return;
        }

        try {
            // หา User จาก platform user ID
            $user = User::where('line_user_id', $platformUserId)->first();
            if (! $user) {
                Log::debug('Fortune Promo: ไม่พบ User จาก line_user_id ข้ามการส่ง promo', [
                    'line_user_id' => $platformUserId,
                ]);

                return;
            }

            // หา MlmMember
            $member = MlmMember::where('user_id', $user->id)->first();
            if (! $member) {
                Log::debug('Fortune Promo: ไม่พบ MlmMember ข้ามการส่ง promo', [
                    'user_id' => $user->id,
                ]);

                return;
            }

            // สร้าง/ดึง referral link
            $referralLink = $this->generateReferralLink($user, $member);

            // ส่ง Flex Message โปรโมท
            $this->sendPostReadingPromoFlexMessage(
                $platformUserId,
                $user,
                $referralLink,
                $lineService
            );

            // ✅ บันทึกว่าส่งแล้ว (ภายใน 24 ชม. จะไม่ส่งซ้ำ)
            \Illuminate\Support\Facades\Cache::put($cacheKey, true, now()->addHours(24));

            Log::info('Fortune Promo: ส่งข้อความโปรโมทหลังดูดวงสำเร็จ', [
                'user_id' => $user->id,
                'reading_id' => $reading->id,
            ]);

        } catch (\Exception $e) {
            // ไม่ให้ error กระทบ flow หลัก
            Log::warning('Fortune Promo: ส่งข้อความโปรโมทล้มเหลว', [
                'reading_id' => $reading->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Flex Message: โปรโมทหลังดูดวงเสร็จ — แสดงค่าแนะนำ + ตัวอย่างรายได้
     *
     * ดึงค่าคอมมิชชั่นจาก settings:
     * - mode static → getFortuneStaticCommissionAmount()
     * - mode pv → calculateFortuneCommissionPreview() → Level 1 amount
     */
    protected function sendPostReadingPromoFlexMessage(
        string $lineUserId,
        User $user,
        string $referralLink,
        LineFortuneService $lineService
    ): void {
        $primaryColor = $this->settings->getLineFlexPrimaryColor();
        $mode = $this->settings->getFortuneCommissionMode();
        $appUrl = config('app.url', 'https://main.thaiprompt.online');

        // ดึงค่าคอมมิชชั่นจาก settings (dynamic — แปรผันตามที่ตั้งค่าจริง)
        // 🐛 (2026-07-15) เดิมอ่านคอลัมน์ "ประตู" + ไม่รู้จักอัตราแยกแพคเกจ → ใช้ helper กลาง
        if ($mode === 'static') {
            $commissionText = $this->settings->fortuneLevel1Text(true);
            // ตัวเลขที่เอาไปคูณเป็นตัวอย่างรายได้ — อิงเรต Celtic (แพคเกจหลักที่เราเชียร์)
            // แล้วกำกับไว้ให้ชัดว่าเป็นเคสไหน ห้ามปล่อยให้เข้าใจว่าได้เท่านี้ทุกแพคเกจ
            $commissionAmount = $this->settings->isFortunePackageRatesEnabled()
                ? $this->settings->getFortuneLevel1Amount(0, \App\Models\FortuneReading::READING_TYPE_CELTIC_CROSS)
                : $this->settings->getFortuneLevel1Amount($this->settings->fortuneExampleBillPrice());
            $exampleNote = $this->settings->isFortunePackageRatesEnabled() ? ' (ถ้าเลือก Celtic)' : '';
        } else {
            // PV mode: ใช้ Level 1 amount เป็นตัวอย่าง
            $preview = $this->settings->calculateFortuneCommissionPreview();
            $level1 = $preview['levels'][0] ?? null;
            $commissionAmount = $level1 ? $level1['amount'] : 0;
            $commissionText = number_format($commissionAmount, 2).' บาท';
        }

        // คำนวณตัวอย่างรายได้
        $example10Friends = number_format($commissionAmount * 10 * 3, 0);

        // สร้างเนื้อหาตัวอย่างรายได้
        $earningExamples = [
            [
                'type' => 'text',
                'text' => "💎 เพื่อน 1 คนดูดวง = คุณได้ {$commissionText}",
                'size' => 'xs',
                'color' => '#333333',
                'weight' => 'bold',
                'margin' => 'md',
                'wrap' => true,
            ],
            [
                'type' => 'text',
                'text' => "🎯 ชวน 10 คน × ดูดวง 3 ครั้ง = {$example10Friends} บาท!{$exampleNote}",
                'size' => 'xs',
                'color' => '#333333',
                'margin' => 'sm',
                'wrap' => true,
            ],
            [
                'type' => 'text',
                'text' => '✅ ได้เงินเข้า Wallet ทุกครั้งที่เพื่อนดูดวง ตลอดไป!',
                'size' => 'xs',
                'color' => '#06C755',
                'margin' => 'sm',
                'wrap' => true,
            ],
        ];

        // ถ้า PV mode → แสดง multi-level preview
        if ($mode === 'pv') {
            $preview = $preview ?? $this->settings->calculateFortuneCommissionPreview();
            if (count($preview['levels'] ?? []) > 1) {
                $earningExamples[] = ['type' => 'separator', 'margin' => 'md'];
                $levelsToShow = min(3, count($preview['levels']));
                for ($i = 0; $i < $levelsToShow; $i++) {
                    $level = $preview['levels'][$i];
                    $earningExamples[] = [
                        'type' => 'text',
                        'text' => "Level {$level['level']} ({$level['percentage']}%): ".number_format($level['amount'], 2).' บาท',
                        'size' => 'xs',
                        'color' => $i === 0 ? '#333333' : '#888888',
                        'weight' => $i === 0 ? 'bold' : 'regular',
                        'margin' => 'sm',
                    ];
                }
            }
        }

        $flex = [
            'type' => 'bubble',
            'size' => 'mega',
            'hero' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => [
                    ['type' => 'text', 'text' => '💰', 'size' => '4xl', 'align' => 'center'],
                ],
                'backgroundColor' => '#FFB800',
                'paddingAll' => 'lg',
            ],
            'body' => [
                'type' => 'box',
                'layout' => 'vertical',
                'contents' => array_merge(
                    [
                        [
                            'type' => 'text',
                            'text' => "แชร์ให้เพื่อน รับ {$commissionText} ทุกบิล!",
                            'weight' => 'bold',
                            'size' => 'lg',
                            'color' => '#333333',
                            'wrap' => true,
                        ],
                        [
                            'type' => 'text',
                            'text' => "แชร์ลิงก์ให้คนอื่น หากเขาดูดวง คุณจะได้รับบิลละ {$commissionText} เข้า Wallet ตลอดไป!",
                            'size' => 'xs',
                            'color' => '#888888',
                            'margin' => 'md',
                            'wrap' => true,
                        ],
                        ['type' => 'separator', 'margin' => 'lg'],
                        [
                            'type' => 'text',
                            'text' => '📊 ตัวอย่างรายได้',
                            'weight' => 'bold',
                            'size' => 'sm',
                            'color' => $primaryColor,
                            'margin' => 'lg',
                        ],
                    ],
                    $earningExamples,
                    [
                        ['type' => 'separator', 'margin' => 'lg'],
                        [
                            'type' => 'text',
                            'text' => '💸 ถอนเงินได้ที่เว็บไซต์ ดูวิธีใช้และรายละเอียดเพิ่มเติมได้ที่เว็บ',
                            'size' => 'xxs',
                            'color' => '#AAAAAA',
                            'margin' => 'md',
                            'wrap' => true,
                        ],
                    ]
                ),
            ],
            'footer' => [
                'type' => 'box',
                'layout' => 'vertical',
                'spacing' => 'sm',
                'contents' => [
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => $primaryColor,
                        'action' => [
                            'type' => 'uri',
                            'label' => '📢 แชร์ลิงก์เชิญเพื่อน',
                            'uri' => $referralLink,
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'primary',
                        'color' => '#06C755',
                        'action' => [
                            'type' => 'uri',
                            'label' => '📖 ดูวิธีใช้และรายละเอียดเพิ่มเติม',
                            'uri' => $appUrl.'/user/dashboard',
                        ],
                    ],
                    [
                        'type' => 'button',
                        'style' => 'link',
                        'action' => [
                            'type' => 'message',
                            'label' => '🔮 ดูดวงอีกครั้ง',
                            'text' => 'ดูดวง',
                        ],
                    ],
                ],
            ],
        ];

        $lineService->sendRichMessage($lineUserId, [
            'alt_text' => "💰 แชร์ให้เพื่อน รับ {$commissionText} ทุกบิลตลอดไป!",
            'contents' => $flex,
        ]);
    }
}
