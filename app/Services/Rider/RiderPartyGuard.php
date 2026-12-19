<?php

namespace App\Services\Rider;

use App\Models\RiderJob;
use Illuminate\Support\Facades\Log;

/**
 * ด่านกันไรเดอร์ที่ "แบนกัน" กับคู่กรณีของงาน (ร้าน/ผู้ซื้อ) ออกจากการกระจายงาน (2026-12-19)
 *
 * เจ้าของ: "มีระบบแบนไรเดอร์ของร้านได้ เช่นกัน ผู้ซื้อ หรือไรเดอร์ ก็มีระบบแบน"
 *
 * - ร้านแบนไรเดอร์ / ไรเดอร์แบนร้าน → ไรเดอร์คนนั้นไม่เห็นและรับงานของร้านนั้นไม่ได้
 * - ผู้ซื้อแบนไรเดอร์ / ไรเดอร์แบนผู้ซื้อ → เช่นเดียวกันกับออเดอร์ของผู้ซื้อคนนั้น
 * - ไรเดอร์ที่แอดมินแบนระดับแพลตฟอร์ม → ไม่ได้งานเลย
 *
 * ข้อมูลการแบนอยู่ที่ PartyBlockService (ระบบรายงาน/แบนกลาง) — ถ้าระบบนั้นยังไม่พร้อม (ตารางยังไม่ migrate)
 * ด่านนี้ปล่อยผ่าน (ไม่กันใคร) เพื่อไม่ให้การเรียกไรเดอร์ล่ม
 */
class RiderPartyGuard
{
    private const BLOCK_SERVICE = 'App\\Services\\Moderation\\PartyBlockService';

    /**
     * คีย์ role:user_id ของคู่กรณีในงาน (ใช้เทียบกับ counterpartsBlockedWithRider)
     *
     * @return array<int, string>
     */
    public static function partyKeysOf(RiderJob $job): array
    {
        return array_map(fn ($p) => $p['role'].':'.$p['user_id'], self::partiesOf($job));
    }

    /**
     * คู่กรณีของงาน: ผู้ซื้อ (customer_id) + เจ้าของร้าน (ผู้ขายของออเดอร์ต้นทาง)
     *
     * @return array<int, array{user_id: int, role: string}>
     */
    public static function partiesOf(RiderJob $job): array
    {
        $buyerId = (int) ($job->customer_id ?? 0);
        $parties = [];

        if ($buyerId > 0) {
            $parties[] = ['user_id' => $buyerId, 'role' => 'buyer'];
        }

        foreach ($job->partyUserIds() as $userId) {
            if ((int) $userId !== $buyerId) {
                $parties[] = ['user_id' => (int) $userId, 'role' => 'store'];
            }
        }

        return $parties;
    }

    /**
     * user_id ของไรเดอร์ที่ห้ามได้งานนี้ (แบนกันกับคู่กรณี หรือถูกแบนจากแพลตฟอร์ม)
     *
     * @return array<int, int>
     */
    public function excludedRiderUserIds(RiderJob $job): array
    {
        return $this->excludedForParties(self::partiesOf($job));
    }

    /**
     * @param  array<int, array{user_id: int, role: string}>  $parties
     * @return array<int, int>
     */
    public function excludedForParties(array $parties): array
    {
        if ($parties === [] || ! class_exists(self::BLOCK_SERVICE)) {
            return [];
        }

        try {
            $ids = app(self::BLOCK_SERVICE)->excludedRiderUserIds($parties);

            return array_values(array_unique(array_map('intval', (array) $ids)));
        } catch (\Illuminate\Database\QueryException $e) {
            // ตารางระบบแบนยังไม่ถูก migrate → ไม่กันใคร (การเรียกไรเดอร์ต้องไม่ล่มเพราะระบบเสริม)
            Log::warning('RiderPartyGuard: block lookup failed, allowing all', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * คู่กรณี (role:user_id) ที่แบนกันกับไรเดอร์คนนี้ (ทิศใดก็ได้) — ใช้กรองรายการงานฝั่งไรเดอร์ด้วย query เดียว
     * เทียบทั้งบทบาท ให้ตรงกับ PartyBlockService::excludedRiderUserIds (กติกาเดียวกับตอนเสนองาน)
     *
     * @return array<int, string> เช่น ['store:12', 'buyer:34']
     */
    public function counterpartsBlockedWithRider(int $riderUserId): array
    {
        if ($riderUserId <= 0 || ! \Illuminate\Support\Facades\Schema::hasTable('party_blocks')) {
            return [];
        }

        try {
            $asBlocker = \Illuminate\Support\Facades\DB::table('party_blocks')
                ->where('blocker_user_id', $riderUserId)
                ->where('blocker_role', 'rider')
                ->get(['blocked_user_id as uid', 'blocked_role as role']);
            $asBlocked = \Illuminate\Support\Facades\DB::table('party_blocks')
                ->where('blocked_user_id', $riderUserId)
                ->where('blocked_role', 'rider')
                ->get(['blocker_user_id as uid', 'blocker_role as role']);

            return $asBlocker->merge($asBlocked)
                ->map(fn ($row) => $row->role.':'.(int) $row->uid)
                ->unique()->values()->all();
        } catch (\Illuminate\Database\QueryException $e) {
            Log::warning('RiderPartyGuard: counterpart lookup failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * ไรเดอร์ (user_id) คนนี้ถูกกันออกจากงานนี้หรือไม่
     */
    public function isExcluded(RiderJob $job, int $riderUserId): bool
    {
        return in_array($riderUserId, $this->excludedRiderUserIds($job), true);
    }
}
