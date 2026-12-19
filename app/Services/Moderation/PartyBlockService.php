<?php

namespace App\Services\Moderation;

use App\Models\PartyBan;
use App\Models\PartyBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * บล็อกข้ามฝ่าย (ผู้ซื้อ · ร้าน · ไรเดอร์)
 *
 * - บล็อกได้ทุกคู่บทบาท (ร้านบล็อกไรเดอร์, ไรเดอร์บล็อกผู้ซื้อ, ผู้ซื้อบล็อกร้าน ฯลฯ)
 * - ไม่บังคับต้องมีธุรกรรมร่วม (บล็อกจากหน้าโปรไฟล์ได้) แต่ถ้าส่ง $source มา ทั้งสองฝ่ายต้องอยู่ในธุรกรรมนั้น
 * - การบล็อกมีผลทั้งสองทางเสมอ (isBlockedEitherWay) — อีกฝ่ายไม่ถูกแจ้งว่าถูกบล็อก
 *
 * ผู้เรียกภายนอก: สตรีมกระจายงานไรเดอร์เรียก excludedRiderUserIds() เพื่อตัดไรเดอร์ที่ห้ามจับคู่ออก
 */
class PartyBlockService
{
    /** บล็อกได้สูงสุดต่อบทบาทของผู้บล็อก (กันใช้บล็อกเป็นเครื่องมือกลั่นแกล้งระบบกระจายงาน) */
    public const MAX_BLOCKS_PER_ROLE = 300;

    public function __construct(private readonly PartyResolver $resolver) {}

    /**
     * บล็อก (idempotent — บล็อกซ้ำได้แถวเดิม อัปเดตเหตุผลถ้าส่งมาใหม่)
     *
     * @throws ModerationException
     */
    public function block(User $actor, string $actorRole, int $targetUserId, string $targetRole, ?string $reason = null, ?Model $source = null): PartyBlock
    {
        $this->assertPair($actor, $actorRole, $targetUserId, $targetRole, $source);

        $reason = $reason !== null ? mb_substr(trim(strip_tags($reason)), 0, 500) : null;
        $reason = $reason === '' ? null : $reason;

        $identity = [
            'blocker_user_id' => (int) $actor->id,
            'blocker_role' => $actorRole,
            'blocked_user_id' => $targetUserId,
            'blocked_role' => $targetRole,
        ];

        $existing = PartyBlock::where($identity)->first();
        if ($existing) {
            if ($reason !== null && $existing->reason !== $reason) {
                $existing->forceFill(['reason' => $reason])->save();
            }

            return $existing;
        }

        $count = PartyBlock::where('blocker_user_id', $actor->id)->where('blocker_role', $actorRole)->count();
        if ($count >= self::MAX_BLOCKS_PER_ROLE) {
            throw ModerationException::make(
                ModerationException::BLOCK_LIMIT,
                'บล็อกได้สูงสุด '.self::MAX_BLOCKS_PER_ROLE.' รายการ กรุณาปลดบล็อกรายการเก่าก่อน',
                422
            );
        }

        try {
            return PartyBlock::create($identity + [
                'reason' => $reason,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
            ]);
        } catch (QueryException $e) {
            // กดพร้อมกัน 2 ครั้ง → ชน unique → คืนแถวที่อีกคำขอสร้างไว้
            $row = PartyBlock::where($identity)->first();
            if ($row) {
                return $row;
            }
            throw $e;
        }
    }

    /**
     * ปลดบล็อก (ไม่มีแถว = false)
     */
    public function unblock(User $actor, string $actorRole, int $targetUserId, string $targetRole): bool
    {
        return PartyBlock::where([
            'blocker_user_id' => (int) $actor->id,
            'blocker_role' => $actorRole,
            'blocked_user_id' => $targetUserId,
            'blocked_role' => $targetRole,
        ])->delete() > 0;
    }

    /**
     * สองฝ่ายนี้บล็อกกันอยู่ไหม (ทางใดทางหนึ่ง)
     */
    public function isBlockedEitherWay(int $userA, string $roleA, int $userB, string $roleB): bool
    {
        return PartyBlock::query()
            ->where(function ($q) use ($userA, $roleA, $userB, $roleB) {
                $q->where(function ($w) use ($userA, $roleA, $userB, $roleB) {
                    $w->where('blocker_user_id', $userA)->where('blocker_role', $roleA)
                        ->where('blocked_user_id', $userB)->where('blocked_role', $roleB);
                })->orWhere(function ($w) use ($userA, $roleA, $userB, $roleB) {
                    $w->where('blocker_user_id', $userB)->where('blocker_role', $roleB)
                        ->where('blocked_user_id', $userA)->where('blocked_role', $roleA);
                });
            })
            ->exists();
    }

    /**
     * user_id ของไรเดอร์ที่ห้ามจับคู่กับฝ่ายเหล่านี้
     *
     * = ไรเดอร์ที่ฝ่ายใดฝ่ายหนึ่งบล็อก + ไรเดอร์ที่บล็อกฝ่ายใดฝ่ายหนึ่ง + ไรเดอร์ที่ถูกแบนบทบาท rider ทั้งแพลตฟอร์ม
     * (3 query เสมอ ไม่ขึ้นกับจำนวนฝ่าย)
     *
     * @param  array<int, array{user_id: int, role: string}>  $parties
     * @return array<int, int>
     */
    public function excludedRiderUserIds(array $parties): array
    {
        $pairs = [];
        foreach ($parties as $party) {
            $userId = (int) ($party['user_id'] ?? 0);
            $role = (string) ($party['role'] ?? '');
            if ($userId > 0 && PartyCatalog::isRole($role)) {
                $pairs[$role.':'.$userId] = [$userId, $role];
            }
        }

        $ids = [];

        if ($pairs !== []) {
            // ฝ่ายเหล่านี้บล็อกไรเดอร์
            $blockedByParties = PartyBlock::query()
                ->where('blocked_role', PartyCatalog::ROLE_RIDER)
                ->where(function ($q) use ($pairs) {
                    foreach ($pairs as [$userId, $role]) {
                        $q->orWhere(fn ($w) => $w->where('blocker_user_id', $userId)->where('blocker_role', $role));
                    }
                })
                ->pluck('blocked_user_id')
                ->all();

            // ไรเดอร์บล็อกฝ่ายเหล่านี้
            $blockingParties = PartyBlock::query()
                ->where('blocker_role', PartyCatalog::ROLE_RIDER)
                ->where(function ($q) use ($pairs) {
                    foreach ($pairs as [$userId, $role]) {
                        $q->orWhere(fn ($w) => $w->where('blocked_user_id', $userId)->where('blocked_role', $role));
                    }
                })
                ->pluck('blocker_user_id')
                ->all();

            $ids = array_merge($blockedByParties, $blockingParties);
        }

        $banned = PartyBan::active()->where('role', PartyCatalog::ROLE_RIDER)->pluck('user_id')->all();

        $ids = array_map('intval', array_merge($ids, $banned));

        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
    }

    /**
     * รายการที่ฉันบล็อก (ใหม่สุดก่อน)
     *
     * @return array<int, array<string, mixed>>
     */
    public function listFor(User $actor, ?string $actorRole = null): array
    {
        $rows = PartyBlock::where('blocker_user_id', $actor->id)
            ->when($actorRole, fn ($q) => $q->where('blocker_role', $actorRole))
            ->latest('id')
            ->limit(self::MAX_BLOCKS_PER_ROLE * 3)
            ->get();

        $names = [];
        foreach ($rows->groupBy('blocked_role') as $role => $group) {
            $names[$role] = $this->resolver->displayNames($group->pluck('blocked_user_id')->all(), (string) $role);
        }

        return $rows->map(fn (PartyBlock $b) => [
            'id' => (int) $b->id,
            'my_role' => $b->blocker_role,
            'target_user_id' => (int) $b->blocked_user_id,
            'target_role' => $b->blocked_role,
            'target_role_label' => PartyCatalog::roleLabel($b->blocked_role),
            'target_name' => $names[$b->blocked_role][$b->blocked_user_id] ?? PartyCatalog::roleLabel($b->blocked_role),
            'reason' => $b->reason,
            'source_type' => PartyCatalog::sourceAlias($b->source_type),
            'source_id' => $b->source_id,
            'created_at' => $b->created_at?->toIso8601String(),
        ])->values()->all();
    }

    /**
     * ตรวจคู่ผู้บล็อก/ผู้ถูกบล็อก
     *
     * @throws ModerationException
     */
    private function assertPair(User $actor, string $actorRole, int $targetUserId, string $targetRole, ?Model $source): void
    {
        if (! PartyCatalog::isRole($actorRole) || ! PartyCatalog::isRole($targetRole)) {
            throw ModerationException::make(ModerationException::INVALID_ROLE, 'บทบาทไม่ถูกต้อง', 422);
        }

        if ((int) $actor->id === $targetUserId) {
            throw ModerationException::make(ModerationException::SELF_ACTION, 'บล็อกตัวเองไม่ได้', 422);
        }

        if (! $this->resolver->hasRole((int) $actor->id, $actorRole)) {
            throw ModerationException::make(ModerationException::NOT_A_PARTY, 'บัญชีของคุณไม่มีบทบาท'.PartyCatalog::roleLabel($actorRole), 403);
        }

        if (! $this->resolver->hasRole($targetUserId, $targetRole)) {
            throw ModerationException::make(ModerationException::TARGET_NOT_FOUND, 'ไม่พบ'.PartyCatalog::roleLabel($targetRole).'ที่ต้องการบล็อก', 404);
        }

        if ($source !== null
            && (! $this->resolver->isParty($source, (int) $actor->id, $actorRole) || ! $this->resolver->isParty($source, $targetUserId, $targetRole))) {
            throw ModerationException::make(ModerationException::NOT_A_PARTY, 'คุณไม่ได้อยู่ในออเดอร์/งานนี้ร่วมกับอีกฝ่าย', 403);
        }
    }
}
