<?php

namespace App\Services\Moderation;

use App\Models\PartyBan;
use App\Models\PartyReport;
use App\Models\Rider;
use App\Models\User;
use App\Services\RiderJobService;
use App\Services\RiderNotificationService;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * รายงาน + การตัดสินของแอดมิน + แบนบทบาททั้งแพลตฟอร์ม
 *
 * กติการายงาน
 *   - รายงานได้เฉพาะคนที่มีธุรกรรมร่วมกัน (ออเดอร์ร้านค้า / ออเดอร์ตลาดไทยพร้อม / งานไรเดอร์) ภายใน REPORT_WINDOW_DAYS วัน
 *   - 1 รายงานต่อ ผู้รายงาน + เป้าหมาย + ธุรกรรม · ไม่เกิน MAX_REPORTS_PER_DAY รายงานต่อวันต่อผู้ใช้
 *   - หมวดต้องตรงกับบทบาทของผู้ถูกรายงาน · คะแนนตั้งต้นตามหมวด (แอดมินปรับได้ตอนยืนยัน)
 *
 * การตัดสิน (adminResolve): upheld = ยืนยัน (หักเต็ม) · dismissed = ไม่ผิด · voided = "ปลดคะแนน"
 *
 * แบน (ban/unban) — สิ่งที่บังคับใช้จริง
 *   - rider : ระงับบัญชีไรเดอร์ผ่าน Rider::suspend() + RiderJobService::handleRiderSuspended() (คืนงานค้างเข้าคิว)
 *             และ PartyBlockService::excludedRiderUserIds() คืนไรเดอร์ที่ถูกแบนเสมอ
 *   - buyer : สั่งซื้อไม่ได้ (ShopCheckoutService::checkout + FreshMarketService::buildOrderFromItems ผ่าน orderBlockReason())
 *   - store : ผู้ซื้อสั่งของจากร้านนี้ไม่ได้ (จุดเดียวกัน)
 *
 * แจ้งเตือน = in-app + Expo push ผ่าน RiderNotificationService เท่านั้น — ❗ ห้าม LINE push
 */
class PartyModerationService
{
    public const REPORT_WINDOW_DAYS = 30;

    public const MAX_REPORTS_PER_DAY = 10;

    public const MAX_DETAIL_LENGTH = 1000;

    public const MAX_EVIDENCE_ITEMS = 5;

    /** คำนำหน้าเหตุผลระงับไรเดอร์ที่มาจากระบบแบนนี้ (ใช้ตัดสินว่าปลดแบนแล้วยกเลิกระงับได้ไหม) */
    public const RIDER_SUSPEND_PREFIX = '[แบนจากระบบรายงาน] ';

    public function __construct(
        private readonly PartyResolver $resolver,
        private readonly PartyBlockService $blocks,
        private readonly RiderNotificationService $notifier,
    ) {}

    // =====================================================
    // รายงาน
    // =====================================================

    /**
     * ส่งรายงาน (+ บล็อกอีกฝ่ายพร้อมกันถ้า $alsoBlock)
     *
     * @param  array<int, mixed>  $evidence  ข้อความ/ลิงก์หลักฐาน (สูงสุด 5 รายการ)
     *
     * @throws ModerationException
     */
    public function report(
        User $reporter,
        string $reporterRole,
        int $targetUserId,
        string $targetRole,
        string $category,
        ?string $detail,
        string $sourceType,
        int $sourceId,
        array $evidence = [],
        bool $alsoBlock = false,
    ): PartyReport {
        if (! PartyCatalog::isRole($reporterRole) || ! PartyCatalog::isRole($targetRole)) {
            throw ModerationException::make(ModerationException::INVALID_ROLE, 'บทบาทไม่ถูกต้อง', 422);
        }

        if (! PartyCatalog::isCategory($targetRole, $category)) {
            throw ModerationException::make(ModerationException::INVALID_CATEGORY, 'กรุณาเลือกหัวข้อที่ต้องการรายงาน', 422);
        }

        if ((int) $reporter->id === $targetUserId) {
            throw ModerationException::make(ModerationException::SELF_ACTION, 'รายงานตัวเองไม่ได้', 422);
        }

        $source = $this->resolver->loadSource($sourceType, $sourceId);
        if (! $source) {
            throw ModerationException::make(ModerationException::INVALID_SOURCE, 'ไม่พบออเดอร์หรืองานที่อ้างถึง', 404);
        }

        if (! $this->resolver->isParty($source, (int) $reporter->id, $reporterRole)
            || ! $this->resolver->isParty($source, $targetUserId, $targetRole)) {
            throw ModerationException::make(ModerationException::NOT_A_PARTY, 'รายงานได้เฉพาะคนที่อยู่ในออเดอร์/งานเดียวกับคุณ', 403);
        }

        $createdAt = $source->getAttribute('created_at');
        if ($createdAt instanceof CarbonInterface && $createdAt->lt(now()->subDays(self::REPORT_WINDOW_DAYS))) {
            throw ModerationException::make(
                ModerationException::REPORT_WINDOW_CLOSED,
                'รายงานได้ภายใน '.self::REPORT_WINDOW_DAYS.' วันหลังสั่งซื้อ/รับงาน หากมีปัญหาเร่งด่วนติดต่อทีมงาน',
                422
            );
        }

        $sourceClass = $source->getMorphClass();
        $identity = [
            'reporter_user_id' => (int) $reporter->id,
            'reporter_role' => $reporterRole,
            'target_user_id' => $targetUserId,
            'target_role' => $targetRole,
            'source_type' => $sourceClass,
            'source_id' => (int) $source->getKey(),
        ];

        if (PartyReport::where($identity)->exists()) {
            throw ModerationException::make(ModerationException::ALREADY_REPORTED, 'คุณรายงานคนนี้ในออเดอร์/งานนี้ไปแล้ว ทีมงานกำลังตรวจสอบ', 409);
        }

        $today = PartyReport::where('reporter_user_id', $reporter->id)->where('created_at', '>=', now()->subDay())->count();
        if ($today >= self::MAX_REPORTS_PER_DAY) {
            throw ModerationException::make(ModerationException::RATE_LIMITED, 'วันนี้คุณส่งรายงานครบจำนวนแล้ว ลองใหม่พรุ่งนี้', 429);
        }

        $detail = $detail !== null ? mb_substr(trim(strip_tags($detail)), 0, self::MAX_DETAIL_LENGTH) : null;

        try {
            $report = PartyReport::create($identity + [
                'category' => $category,
                'detail' => $detail === '' ? null : $detail,
                'evidence' => $this->cleanEvidence($evidence) ?: null,
                'status' => PartyCatalog::STATUS_OPEN,
                'penalty_points' => PartyCatalog::categoryPoints($targetRole, $category),
            ]);
        } catch (QueryException $e) {
            // ส่งพร้อมกัน 2 ครั้ง → ชน unique
            if (PartyReport::where($identity)->exists()) {
                throw ModerationException::make(ModerationException::ALREADY_REPORTED, 'คุณรายงานคนนี้ในออเดอร์/งานนี้ไปแล้ว ทีมงานกำลังตรวจสอบ', 409);
            }
            throw $e;
        }

        if ($alsoBlock) {
            try {
                $this->blocks->block($reporter, $reporterRole, $targetUserId, $targetRole, 'บล็อกพร้อมรายงาน: '.PartyCatalog::categoryLabel($targetRole, $category), $source);
            } catch (ModerationException $e) {
                // บล็อกไม่สำเร็จ (เช่นครบโควตา) ไม่ทำให้รายงานล้ม
                Log::info('Moderation: block with report skipped', ['report_id' => $report->id, 'code' => $e->errorCode]);
            }
        }

        $this->notifier->notifyAdmins(
            'มีรายงานใหม่: '.PartyCatalog::roleLabel($targetRole),
            PartyCatalog::roleLabel($reporterRole).'รายงาน'.PartyCatalog::roleLabel($targetRole).' เรื่อง "'.PartyCatalog::categoryLabel($targetRole, $category).'"',
            ['report_id' => (int) $report->id, 'screen' => 'admin_moderation'],
            $this->safeRoute('admin.moderation.reports.show', ['report' => $report->id]),
            'party_report',
        );

        return $report;
    }

    /**
     * แอดมินตัดสินรายงาน (upheld / dismissed / voided) — เปลี่ยนผลภายหลังได้ เช่น upheld → voided = ปลดคะแนน
     *
     * @throws ModerationException
     */
    public function adminResolve(PartyReport $report, User $admin, string $status, ?int $points = null, ?string $note = null): PartyReport
    {
        if (! in_array($status, [PartyCatalog::STATUS_UPHELD, PartyCatalog::STATUS_DISMISSED, PartyCatalog::STATUS_VOIDED], true)) {
            throw ModerationException::make(ModerationException::INVALID_STATUS, 'ผลการตัดสินไม่ถูกต้อง', 422);
        }

        $note = $note !== null ? mb_substr(trim(strip_tags($note)), 0, 1000) : null;

        $before = DB::transaction(function () use ($report, $admin, $status, $points, $note) {
            /** @var PartyReport $locked */
            $locked = PartyReport::whereKey($report->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->status;

            $fill = [
                'status' => $status,
                'admin_id' => $admin->id,
                'admin_note' => $note === '' ? null : $note,
                'resolved_at' => now(),
            ];
            if ($status === PartyCatalog::STATUS_UPHELD && $points !== null) {
                $fill['penalty_points'] = max(0, min(100, $points));
            }

            $locked->forceFill($fill)->save();
            $report->setRawAttributes($locked->getAttributes(), true);

            return $previous;
        });

        Log::info('Moderation: report resolved', [
            'report_id' => $report->id, 'admin_id' => $admin->id, 'from' => $before, 'to' => $status,
        ]);

        $category = PartyCatalog::categoryLabel($report->target_role, $report->category);

        if ($status === PartyCatalog::STATUS_UPHELD && $before !== PartyCatalog::STATUS_UPHELD) {
            $this->notifier->notifyUser(
                $report->target_user_id,
                'party_report',
                'คุณถูกรายงานเรื่อง "'.$category.'"',
                'ทีมงานตรวจสอบแล้วพบว่าเกิดขึ้นจริง คะแนนความน่าไว้ใจ'.PartyCatalog::roleLabel($report->target_role).'ถูกหัก '.$report->penalty_points.' คะแนน กรุณาระวังในครั้งต่อไป',
                ['report_id' => (int) $report->id, 'event' => 'upheld', 'role' => $report->target_role, 'screen' => 'moderation'],
            );
        } elseif ($status === PartyCatalog::STATUS_VOIDED && $before === PartyCatalog::STATUS_UPHELD) {
            $this->notifier->notifyUser(
                $report->target_user_id,
                'party_report',
                'ปลดคะแนนแล้ว',
                'ทีมงานปลดคะแนนที่ถูกหักจากรายงานเรื่อง "'.$category.'" ให้แล้ว',
                ['report_id' => (int) $report->id, 'event' => 'voided', 'role' => $report->target_role, 'screen' => 'moderation'],
            );
        }

        if ($before === PartyCatalog::STATUS_OPEN) {
            $this->notifier->notifyUser(
                $report->reporter_user_id,
                'party_report',
                'ทีมงานตรวจสอบรายงานของคุณแล้ว',
                'รายงานเรื่อง "'.$category.'": '.PartyCatalog::STATUS_LABELS[$status].' ขอบคุณที่ช่วยให้ชุมชนปลอดภัย',
                ['report_id' => (int) $report->id, 'event' => 'resolved', 'screen' => 'moderation'],
            );
        }

        return $report;
    }

    // =====================================================
    // แบนบทบาท
    // =====================================================

    /**
     * แบนผู้ใช้ในบทบาทนี้ ($until = null → ถาวร) — แบนซ้ำ = อัปเดตเหตุผล/วันหมดของแบนเดิม
     *
     * @throws ModerationException
     */
    public function ban(int $userId, string $role, User $admin, string $reason, ?CarbonInterface $until = null): PartyBan
    {
        if (! PartyCatalog::isRole($role)) {
            throw ModerationException::make(ModerationException::INVALID_ROLE, 'บทบาทไม่ถูกต้อง', 422);
        }
        if ($userId === (int) $admin->id) {
            throw ModerationException::make(ModerationException::SELF_ACTION, 'แบนตัวเองไม่ได้', 422);
        }
        if (! User::whereKey($userId)->exists()) {
            throw ModerationException::make(ModerationException::TARGET_NOT_FOUND, 'ไม่พบผู้ใช้', 404);
        }
        if ($until !== null && $until->isPast()) {
            throw ModerationException::make(ModerationException::INVALID_STATUS, 'วันสิ้นสุดการแบนต้องเป็นอนาคต', 422);
        }

        $reason = mb_substr(trim(strip_tags($reason)), 0, 500) ?: 'ละเมิดกติกาของแพลตฟอร์ม';

        $ban = DB::transaction(function () use ($userId, $role, $admin, $reason, $until) {
            $existing = PartyBan::active()->where('user_id', $userId)->where('role', $role)->lockForUpdate()->first();
            if ($existing) {
                $existing->forceFill(['reason' => $reason, 'banned_until' => $until, 'admin_id' => $admin->id])->save();

                return $existing;
            }

            return PartyBan::create([
                'user_id' => $userId,
                'role' => $role,
                'reason' => $reason,
                'banned_until' => $until,
                'admin_id' => $admin->id,
            ]);
        });

        if ($role === PartyCatalog::ROLE_RIDER) {
            $this->suspendRiderFor($userId, $admin, $reason);
        }

        Log::info('Moderation: party banned', ['user_id' => $userId, 'role' => $role, 'admin_id' => $admin->id, 'until' => $until?->toIso8601String()]);

        $this->notifier->notifyUser(
            $userId,
            'party_ban',
            'บัญชี'.PartyCatalog::roleLabel($role).'ของคุณถูกระงับ',
            'เหตุผล: '.$reason.($until ? ' — ถึง '.$until->copy()->timezone(config('app.timezone'))->format('d/m/Y H:i') : ' — จนกว่าทีมงานจะปลด').' ติดต่อทีมงานหากมีข้อสงสัย',
            ['event' => 'banned', 'role' => $role, 'screen' => 'moderation'],
            null,
            'high',
        );

        return $ban;
    }

    /**
     * ปลดแบน (ไม่มีแบนที่มีผล = false) — $admin = null คือระบบปลดเองเมื่อหมดเวลา
     */
    public function unban(int $userId, string $role, ?User $admin = null): bool
    {
        $lifted = PartyBan::whereNull('lifted_at')
            ->where('user_id', $userId)
            ->where('role', $role)
            ->update(['lifted_at' => now(), 'lifted_by' => $admin?->id, 'updated_at' => now()]);

        if ($lifted === 0) {
            return false;
        }

        if ($role === PartyCatalog::ROLE_RIDER) {
            $this->unsuspendRiderFor($userId, $admin);
        }

        Log::info('Moderation: party unbanned', ['user_id' => $userId, 'role' => $role, 'admin_id' => $admin?->id]);

        $this->notifier->notifyUser(
            $userId,
            'party_ban',
            'ปลดการระงับบัญชี'.PartyCatalog::roleLabel($role).'แล้ว',
            'บัญชี'.PartyCatalog::roleLabel($role).'ของคุณกลับมาใช้งานได้แล้ว',
            ['event' => 'unbanned', 'role' => $role, 'screen' => 'moderation'],
        );

        return true;
    }

    /**
     * ถูกแบนบทบาทนี้อยู่หรือไม่
     */
    public function isPlatformBanned(int $userId, string $role): bool
    {
        return PartyBan::active()->where('user_id', $userId)->where('role', $role)->exists();
    }

    /**
     * เหตุผลที่ผู้ซื้อคนนี้สั่งของจากร้านนี้ไม่ได้ (null = สั่งได้) — ใช้ที่จุดสร้างออเดอร์
     */
    public function orderBlockReason(int $buyerUserId, int $storeUserId): ?string
    {
        if ($buyerUserId > 0 && $this->isPlatformBanned($buyerUserId, PartyCatalog::ROLE_BUYER)) {
            return 'บัญชีผู้ซื้อของคุณถูกระงับการสั่งซื้อ กรุณาติดต่อทีมงาน';
        }
        if ($storeUserId > 0 && $this->isPlatformBanned($storeUserId, PartyCatalog::ROLE_STORE)) {
            return 'ร้านนี้ถูกระงับการขายชั่วคราว';
        }
        if ($buyerUserId > 0 && $storeUserId > 0
            && $this->blocks->isBlockedEitherWay($buyerUserId, PartyCatalog::ROLE_BUYER, $storeUserId, PartyCatalog::ROLE_STORE)) {
            return 'ไม่สามารถสั่งซื้อจากร้านนี้ได้ (มีการบล็อกระหว่างคุณกับร้าน)';
        }

        return null;
    }

    /**
     * ปลดแบนที่หมดเวลาแล้ว (คำสั่ง moderation:lift-expired-bans)
     */
    public function liftExpiredBans(int $limit = 200): int
    {
        $expired = PartyBan::whereNull('lifted_at')
            ->whereNotNull('banned_until')
            ->where('banned_until', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'user_id', 'role']);

        $count = 0;
        foreach ($expired as $ban) {
            try {
                // ยังมีแบนอื่นของบทบาทเดียวกันที่ยังไม่หมด → ปลดเฉพาะแถวนี้
                $stillBanned = PartyBan::active()->where('user_id', $ban->user_id)->where('role', $ban->role)->whereKeyNot($ban->id)->exists();
                if ($stillBanned) {
                    PartyBan::whereKey($ban->id)->update(['lifted_at' => now(), 'updated_at' => now()]);
                } else {
                    $this->unban((int) $ban->user_id, (string) $ban->role, null);
                }
                $count++;
            } catch (\Throwable $e) {
                Log::warning('Moderation: lift expired ban failed', ['ban_id' => $ban->id, 'error' => $e->getMessage()]);
            }
        }

        return $count;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    /**
     * แบนไรเดอร์ → ระงับบัญชีไรเดอร์ตามขั้นตอนเดิม (เฉพาะไรเดอร์ที่อนุมัติแล้ว · ถูกระงับอยู่แล้วไม่ทับเหตุผลเดิม)
     */
    private function suspendRiderFor(int $userId, User $admin, string $reason): void
    {
        $rider = Rider::where('user_id', $userId)->first();
        if (! $rider || $rider->status !== 'approved') {
            return;
        }

        try {
            $rider->suspend($admin, self::RIDER_SUSPEND_PREFIX.$reason);
            app(RiderJobService::class)->handleRiderSuspended($rider->fresh());
        } catch (\Throwable $e) {
            Log::error('Moderation: rider suspend on ban failed', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * ปลดแบนไรเดอร์ → ยกเลิกระงับ เฉพาะที่ระงับจากระบบนี้ (ระงับด้วยเหตุผลอื่นของแอดมินไม่แตะ)
     */
    private function unsuspendRiderFor(int $userId, ?User $admin): void
    {
        $rider = Rider::where('user_id', $userId)->first();
        if (! $rider || $rider->status !== 'suspended' || ! str_starts_with((string) $rider->suspension_reason, self::RIDER_SUSPEND_PREFIX)) {
            return;
        }

        try {
            $rider->unsuspend($admin ?? new User);
        } catch (\Throwable $e) {
            Log::error('Moderation: rider unsuspend on unban failed', ['rider_id' => $rider->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * หลักฐาน: เก็บเฉพาะข้อความสั้น/ลิงก์ http(s) ไม่เกิน 5 รายการ
     *
     * @param  array<int, mixed>  $evidence
     * @return array<int, string>
     */
    private function cleanEvidence(array $evidence): array
    {
        $out = [];
        foreach ($evidence as $item) {
            if (! is_string($item)) {
                continue;
            }
            $item = mb_substr(trim(strip_tags($item)), 0, 500);
            if ($item === '' || (str_contains($item, '://') && ! preg_match('#^https?://#i', $item))) {
                continue;
            }
            $out[] = $item;
            if (count($out) >= self::MAX_EVIDENCE_ITEMS) {
                break;
            }
        }

        return $out;
    }

    private function safeRoute(string $name, array $params = []): ?string
    {
        try {
            return route($name, $params);
        } catch (\Throwable) {
            return null;
        }
    }
}
