<?php

namespace App\Http\Controllers\Api\Admin;

use App\Exceptions\AccountAccessException;
use App\Http\Controllers\Api\Admin\Approvals\Concerns\ApprovalResponses;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Policies\RolePolicy;
use App\Services\AccountAccessService;
use App\Services\AdminApp\MemberProfilePresenter;
use App\Support\AdminPermissionCatalog;
use App\Support\MemberDirectory;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 👥 แอปแอดมิน: รายชื่อผู้ใช้ตามประเภทจริง + บทบาทและสิทธิ์ (/api/admin/users/directory · users/{id}/access · roles)
 *
 * ดูได้: แอดมินทุกคน (เหมือนหน้าเว็บ) · แก้ได้: Super Admin เท่านั้น ผ่าน UserPolicy / RolePolicy ชุดเดียวกับเว็บ
 */
class MemberAccessController extends Controller
{
    use ApprovalResponses;

    private const SORTS = ['newest' => 'สมัครล่าสุด', 'oldest' => 'สมัครเก่าสุด', 'name' => 'ชื่อ ก → ฮ'];

    public function __construct(
        private readonly MemberDirectory $directory,
        private readonly MemberProfilePresenter $presenter,
        private readonly AccountAccessService $access,
    ) {}

    /**
     * GET users/directory?view=&type=&role=&rank_id=&search=&sort=newest|oldest|name&page=&per_page=
     */
    public function index(Request $request): JsonResponse
    {
        $data = $this->validateInput($request, [
            'view' => 'nullable|in:'.implode(',', array_keys(MemberDirectory::VIEWS)),
            'type' => 'nullable|in:'.implode(',', array_keys(MemberDirectory::TYPES)),
            'role' => 'nullable|string|max:50',
            'rank_id' => 'nullable|integer|min:1',
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:'.implode(',', array_keys(self::SORTS)),
        ] + $this->pagingRules());

        $query = $this->directory->applyView(User::with(['roleModel', 'currentRank']), $data['view'] ?? 'all');
        if (($search = trim((string) ($data['search'] ?? ''))) !== '') {
            $this->directory->applySearch($query, $search);
        }
        if (filled($data['type'] ?? null)) {
            $this->directory->applyType($query, $data['type']);
        }
        if (filled($data['role'] ?? null)) {
            $query->where('users.role', $data['role']);
        }
        if (filled($data['rank_id'] ?? null)) {
            $query->where('users.current_rank_id', (int) $data['rank_id']);
        }
        match ($data['sort'] ?? 'newest') {
            'oldest' => $query->oldest()->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->latest()->orderByDesc('id'),
        };

        $page = $query->paginate((int) ($data['per_page'] ?? 20));

        // จำนวนต่อแท็บใช้เฉพาะหน้าแรก
        $extra = $page->currentPage() > 1 ? [] : [
            'views' => $this->counted(MemberDirectory::VIEWS, $this->directory->viewCounts()),
            'types' => $this->counted(MemberDirectory::TYPES, $this->directory->typeCounts()),
            'sorts' => collect(self::SORTS)->map(fn (string $label, string $key) => compact('key', 'label'))->values()->all(),
        ];

        return $this->paged($page, $this->presenter->rows($page->getCollection(), $request), $extra);
    }

    /**
     * GET users/{user}/access — ข้อมูลของหน้าแก้บทบาทและสิทธิ์รายคน
     */
    public function access(Request $request, User $user): JsonResponse
    {
        $this->superAdminOnly($request->user()->can('changePermissions', $user));

        return $this->ok($this->accessData($request->user(), $user));
    }

    /**
     * PUT users/{user}/access/role  body: { role, fingerprint }
     */
    public function updateRole(Request $request, User $user): JsonResponse
    {
        $this->superAdminOnly($request->user()->can('changeRole', $user));
        $data = $this->validateInput($request, [
            'role' => 'required|string|max:50',
            'fingerprint' => 'required|string|size:64',
        ], self::messages());

        return $this->save('role', fn () => $this->accessData($request->user(),
            $this->access->changeRole($request->user(), $user, $data['role'], $data['fingerprint'])), 'เปลี่ยนบทบาทแล้ว');
    }

    /**
     * PUT users/{user}/access/permissions  body: { permissions: [ชื่อสิทธิ์ที่มีผลจริง], use_role_permissions, fingerprint }
     */
    public function updatePermissions(Request $request, User $user): JsonResponse
    {
        $this->superAdminOnly($request->user()->can('changePermissions', $user));
        $data = $this->validateInput($request, self::permissionRules() + [
            'use_role_permissions' => 'required|boolean',
        ], self::messages());

        return $this->save('permissions', fn () => $this->accessData($request->user(), $this->access->savePermissions(
            $request->user(), $user, $data['permissions'], $request->boolean('use_role_permissions'), $data['fingerprint']
        )), 'บันทึกสิทธิ์แล้ว');
    }

    /**
     * GET roles — บทบาททั้งหมด เข้าใช้งานส่วนไหนได้ มีกี่คน ให้สิทธิ์อะไรที่มีผลจริง
     */
    public function roles(Request $request): JsonResponse
    {
        return $this->ok([
            'roles' => Role::with('permissions:id,name')->withCount('users')->orderBy('id')->get()
                ->sortBy(fn (Role $role) => $role->isLegacy())
                ->map(fn (Role $role) => $this->roleRow($role))->values()->all(),
            'super_admins' => User::where('is_super_admin', true)->count(),
            'permissions' => $this->catalog(),
            'types' => $this->counted(MemberDirectory::TYPES, $this->directory->typeCounts()),
            'can_edit' => (bool) $request->user()->is_super_admin,
        ]);
    }

    /**
     * PUT roles/{role}/permissions  body: { permissions: [...], fingerprint }
     */
    public function updateRolePermissions(Request $request, Role $role): JsonResponse
    {
        $this->superAdminOnly($request->user()->can('update', $role), RolePolicy::DENIED_MESSAGE);
        $data = $this->validateInput($request, self::permissionRules(), self::messages());

        return $this->save('role_permissions', fn () => $this->roleRow(
            $this->access->saveRolePermissions($request->user(), $role, $data['permissions'], $data['fingerprint'])
                ->load('permissions:id,name')->loadCount('users')
        ), 'บันทึกสิทธิ์ของบทบาทแล้ว');
    }

    /**
     * @return array<string, mixed>
     */
    private function accessData(User $actor, User $user): array
    {
        $roles = $this->access->assignableRoles($user);
        $current = $roles->firstWhere('name', $user->role);
        $direct = array_filter($user->permissions ?? [], 'is_string');

        return [
            'user' => [
                'id' => (int) $user->id,
                'name' => (string) $user->name,
                'member_number' => $user->member_number,
                'role' => $user->role,
                'role_label' => $user->is_super_admin ? 'Super Admin' : $user->getRoleDisplayName(),
            ],
            'locked_reason' => $this->access->lockReason($actor, $user),
            'opens_back_office' => (bool) $current?->opensBackOffice(),
            'roles' => $roles->map(fn (Role $role) => [
                'name' => $role->name,
                'label' => $role->display_name,
                'access' => $role->accessSummary(),
                'opens_back_office' => $role->opensBackOffice(),
                'gives' => $this->enforcedOf($role),
            ])->all(),
            // บทบาทที่ใช้เข้าระบบกับบทบาทที่ใช้คิดสิทธิ์ไม่ตรงกัน → ส่งบทบาทเดิมซ้ำเพื่อผูกให้ตรง
            'needs_relink' => $current !== null && $user->role_id !== null && (int) $user->role_id !== (int) $current->id,
            'follows_role' => $this->access->followsRole($user, $current),
            'permissions' => array_map(fn (array $p) => $p + ['direct' => in_array($p['name'], $direct, true)], $this->catalog()),
            'fingerprint' => $this->access->fingerprint($user),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function roleRow(Role $role): array
    {
        return [
            'id' => (int) $role->id,
            'name' => $role->name,
            'label' => $role->display_name,
            'description' => $role->description,
            'access' => $role->accessSummary(),
            'users' => (int) $role->users_count,
            'is_legacy' => $role->isLegacy(),
            'is_system' => (bool) $role->is_system_role,
            'opens_back_office' => $role->opensBackOffice(),
            // super_admin ได้ทุกสิทธิ์อยู่แล้ว · บทบาทที่เข้าหลังบ้านไม่ได้ ติ๊กไปก็ไม่มีผล
            'editable' => $role->opensBackOffice() && $role->name !== 'super_admin',
            'gives' => $this->enforcedOf($role),
            'fingerprint' => $this->access->roleFingerprint($role),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function enforcedOf(Role $role): array
    {
        return array_values(array_intersect(array_keys(AdminPermissionCatalog::ENFORCED), $role->permissions->pluck('name')->all()));
    }

    /**
     * @return array<int, array{name: string, label: string, what: string}>
     */
    private function catalog(): array
    {
        return collect(AdminPermissionCatalog::ENFORCED)
            ->map(fn (array $info, string $name) => ['name' => $name, 'label' => $info[0], 'what' => $info[1]])->values()->all();
    }

    /**
     * @param  array<string, array<int, string>>  $labels
     * @param  array<string, int>  $counts
     * @return array<int, array{key: string, label: string, count: int}>
     */
    private function counted(array $labels, array $counts): array
    {
        return collect($labels)->map(fn (array $info, string $key) => ['key' => $key, 'label' => $info[0], 'count' => (int) ($counts[$key] ?? 0)])->values()->all();
    }

    private function superAdminOnly(bool $allowed, string $message = 'เปลี่ยนบทบาทและสิทธิ์ได้เฉพาะ Super Admin เท่านั้น'): void
    {
        if (! $allowed) {
            throw new HttpResponseException($this->forbidden($message));
        }
    }

    /**
     * @param  callable(): array<string, mixed>  $work
     */
    private function save(string $action, callable $work, string $done): JsonResponse
    {
        try {
            return $this->ok($work(), $done);
        } catch (AccountAccessException $e) {
            return $this->fail($e->getMessage(), $e->getMessage() === AccountAccessException::CHANGED ? 'STALE' : 'NOT_ALLOWED', 409);
        } catch (\Throwable $e) {
            return $this->serverError($action, $e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function permissionRules(): array
    {
        return [
            'permissions' => 'present|array|max:50',
            'permissions.*' => 'string|in:'.implode(',', array_keys(AdminPermissionCatalog::ENFORCED)),
            'fingerprint' => 'required|string|size:64',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return [
            'fingerprint.*' => 'ข้อมูลหน้านี้ไม่ครบ กรุณาโหลดใหม่',
            'role.*' => 'กรุณาเลือกบทบาท',
            'permissions.*' => 'มีสิทธิ์ที่ระบบไม่รู้จัก กรุณาโหลดใหม่',
            'use_role_permissions.*' => 'กรุณาเลือกว่าจะใช้สิทธิ์ของบทบาทหรือไม่',
        ];
    }
}
