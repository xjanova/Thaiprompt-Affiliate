<?php

namespace App\Services\AdminApp;

use App\Http\Resources\Admin\AdminUserListResource;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Wallet\AdminWalletDirectory;
use App\Support\AccountEmail;
use App\Support\AdminPermissionCatalog;
use App\Support\MemberDirectory;
use App\Support\Wallet\AdminWalletAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * ข้อมูลสมาชิกสำหรับแอปแอดมิน: ประเภท (จากข้อมูลจริง) บทบาท และสิ่งที่ต้องตรวจ — ชุดเดียวกับหน้าเว็บ /admin/users
 *
 * เพิ่มฟิลด์ต่อท้าย AdminUserListResource เดิม แอปรุ่นเก่าจึงอ่านได้เหมือนเดิม
 */
class MemberProfilePresenter
{
    private const KYC_LABELS = [
        'approved' => 'ยืนยันแล้ว', 'pending' => 'รอตรวจ', 'rejected' => 'ไม่ผ่าน', 'expired' => 'หมดอายุ', 'draft' => 'ทำค้างไว้',
    ];

    public function __construct(
        private readonly MemberDirectory $directory,
        private readonly AdminWalletDirectory $wallets,
    ) {}

    /**
     * แถวของหน้ารายชื่อ (query ต่อประเภทครั้งเดียวทั้งหน้า)
     *
     * @param  Collection<int, User>  $users
     * @return array<int, array<string, mixed>>
     */
    public function rows(Collection $users, Request $request): array
    {
        $badges = $this->directory->badges($users);

        return $users->map(fn (User $user) => $this->base($user, $badges[$user->id] ?? [], $request))->values()->all();
    }

    /**
     * ฟิลด์เพิ่มของหน้ารายละเอียดคนเดียว
     *
     * @return array<string, mixed>
     */
    public function detail(User $user, User $viewer, Request $request): array
    {
        $user->loadMissing(['roleModel', 'latestKycVerification']);
        $badges = $this->directory->badges(collect([$user]))[$user->id] ?? [];
        $kyc = $user->kyc_status ?: $user->latestKycVerification?->status;

        return $this->base($user, $badges, $request) + [
            'email_deliverable' => AccountEmail::isDeliverable($user->email),
            'line_connected' => filled($user->line_user_id),
            'kyc' => ['status' => $kyc, 'label' => self::KYC_LABELS[$kyc] ?? 'ยังไม่ได้ส่ง'],
            'blocked_reason' => $user->blocked_reason,
            'blocked_by_name' => $user->blocked_by ? User::withTrashed()->whereKey($user->blocked_by)->value('name') : null,
            'network' => $this->network($user),
            'staff' => $this->staff($user),
            'wallets' => AdminWalletAccess::allows($viewer) ? $this->walletSummary($user) : null,
            'can' => [
                'open_wallet' => AdminWalletAccess::allows($viewer),
                'change_access' => $viewer->can('changePermissions', $user),
            ],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $badges
     * @return array<string, mixed>
     */
    private function base(User $user, array $badges, Request $request): array
    {
        return (new AdminUserListResource($user))->resolve($request) + [
            'member_number' => $user->member_number,
            'role_label' => $user->is_super_admin ? 'Super Admin' : $user->getRoleDisplayName(),
            'is_bot' => (bool) $user->bot_provisioned,
            'types' => array_map(fn (array $b) => [
                'key' => $b['key'], 'label' => $b['label'], 'name' => $b['name'], 'note' => $b['note'],
            ], $badges),
            'issues' => $this->directory->issuesFor($user, $badges),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function network(User $user): ?array
    {
        $member = $user->mlmMembers()->with('originalSponsor.user')->first();
        if (! $member) {
            return null;
        }
        $sponsor = $member->originalSponsor?->user;

        return [
            'member_code' => $member->member_code,
            'level_label' => $member->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค',
            'sponsor' => $sponsor ? ['id' => (int) $sponsor->id, 'name' => (string) $sponsor->name] : null,
            'pv' => (float) $member->total_pv,
            'team_pv' => (float) $member->total_team_pv,
        ];
    }

    /**
     * ทีมงานหลังบ้าน: สิทธิ์ที่มีผลจริงทีละข้อ (null = ไม่ใช่ทีมงาน)
     *
     * @return array<string, mixed>|null
     */
    private function staff(User $user): ?array
    {
        if (! $user->isStaffAccount()) {
            return null;
        }
        $has = AdminPermissionCatalog::effectiveFor($user);

        return [
            'is_super_admin' => (bool) $user->is_super_admin,
            'permissions' => collect(AdminPermissionCatalog::ENFORCED)->map(fn (array $info, string $name) => [
                'name' => $name, 'label' => $info[0], 'what' => $info[1], 'has' => in_array($name, $has, true),
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function walletSummary(User $user): array
    {
        $wallets = $this->wallets->walletsOf((int) $user->id);

        return [
            'total' => round((float) $wallets->sum(fn (Wallet $w) => (float) $w->balance), 2),
            'items' => $wallets->map(fn (Wallet $w) => [
                'id' => (int) $w->id,
                'type' => $w->type,
                'type_label' => $w->type_label,
                'balance' => (float) $w->balance,
                'status' => $w->status,
                'is_locked' => $w->isLocked(),
            ])->all(),
        ];
    }
}
