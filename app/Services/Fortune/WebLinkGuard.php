<?php

namespace App\Services\Fortune;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ด่านความปลอดภัยของ Magic Link จากแชท (ใช้ร่วมกัน 2 ทาง)
 *
 * - WebFortuneGatewayController — ลิงก์ main.thaiprompt.online/web-fortune/go (เส้นเดิม)
 * - Api\Juntra\Server\WebLinkController — 🌳 (2026-12-21) ทางลัดตรงไปเว็บจันทรา (จันทรา.online/go/mlm)
 *
 * รวมไว้ที่เดียวเพื่อให้กฎ "ห้ามล็อกอินบัญชีทีมงาน" และ "ลิงก์ FB ใช้ได้ครั้งเดียว" ตรงกันทุกทาง
 */
class WebLinkGuard
{
    /** role ที่ห้าม auto-login จาก Magic Link เด็ดขาด */
    public const DENIED_ROLES = ['admin', 'super_admin', 'staff', 'moderator', 'manager', 'support'];

    protected static ?bool $hasLinkUsesTable = null;

    /**
     * บัญชีที่ห้าม auto-login จาก Magic Link: บัญชีหลังบ้าน (เกณฑ์กลาง) บัญชีที่ถูกระงับ
     * และบัญชีที่ต้องยืนยัน 2 ขั้นตอนตอนล็อกอิน (ด่านเดียวกับ Facebook/Google login — กัน 2FA ถูกข้าม)
     * เช็คไม่ได้ (exception) = ถือว่าห้าม (fail-closed)
     *
     * 🔐 ไม่เหมารวม "มี role_id" — ลูกค้าที่เปิดร้าน (role_id = seller) ยังเข้าเว็บได้
     */
    public function isDeniedAccount(User $user): bool
    {
        try {
            if ($user->isSuperAdmin() || \App\Support\FortuneBackOfficeAccount::is($user)) {
                return true;
            }
            if (in_array((string) ($user->role ?? ''), self::DENIED_ROLES, true)) {
                return true;
            }

            app(\App\Services\Auth\SocialLoginGuard::class)->assertCanSignIn($user, 'web_fortune');

            return false;
        } catch (\Throwable $e) {
            // SocialLoginRefusedException (ระงับ/2FA) หรือเช็คไม่ได้ = ห้าม
            return true;
        }
    }

    // ------------------------------------------------------------
    // jti ใช้ครั้งเดียว — เก็บใน DB (fortune_web_link_uses) · ตารางยังไม่มี = Cache
    // ------------------------------------------------------------

    protected function linkUsesReady(): bool
    {
        if (self::$hasLinkUsesTable === true) {
            return true;
        }

        try {
            return self::$hasLinkUsesTable = Schema::hasTable('fortune_web_link_uses');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * จอง jti — true = คำขอนี้เป็นคนแรก (insert-or-ignore บน unique jti เป็น atomic)
     */
    public function claimJti(string $jti, int $exp): bool
    {
        if (! $this->linkUsesReady()) {
            return Cache::add('wf:jti:'.$jti, 'pending', max(60, $exp - now()->timestamp + 3600));
        }

        // เก็บกวาดแถวหมดอายุเป็นครั้งคราว (ไม่ต้องพึ่ง scheduler)
        if (random_int(1, 100) === 1) {
            try {
                DB::table('fortune_web_link_uses')->where('expires_at', '<', now()->subDay())->delete();
            } catch (\Throwable) {
                // ข้ามได้
            }
        }

        return DB::table('fortune_web_link_uses')->insertOrIgnore([
            'jti' => $jti,
            'user_id' => null,
            'expires_at' => Carbon::createFromTimestamp($exp),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    public function jtiOwner(string $jti): ?int
    {
        $owner = $this->linkUsesReady()
            ? DB::table('fortune_web_link_uses')->where('jti', $jti)->value('user_id')
            : Cache::get('wf:jti:'.$jti);

        return is_numeric($owner) ? (int) $owner : null;
    }

    public function setJtiOwner(string $jti, int $userId): void
    {
        if ($this->linkUsesReady()) {
            DB::table('fortune_web_link_uses')
                ->where('jti', $jti)
                ->update(['user_id' => $userId, 'updated_at' => now()]);

            return;
        }

        Cache::put('wf:jti:'.$jti, $userId, now()->addDays(2));
    }

    /**
     * คืน token ให้ลองใหม่ได้ (ยังไม่มีใครถูก login ด้วย token นี้)
     */
    public function releaseJti(?string $jti): void
    {
        if ($jti === null) {
            return;
        }

        try {
            if ($this->linkUsesReady()) {
                DB::table('fortune_web_link_uses')->where('jti', $jti)->whereNull('user_id')->delete();
            }
            Cache::forget('wf:jti:'.$jti);
        } catch (\Throwable) {
            // ข้ามได้
        }
    }
}
