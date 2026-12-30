<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AccountDeletionBlockedException;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Rules\NotReservedEmailDomain;
use App\Services\Analytics\MemberIncome;
use App\Services\AccountDeletionService;
use App\Services\UserSuspensionService;
use App\Support\AdminPermissionCatalog;
use App\Support\MemberDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(private readonly MemberDirectory $directory) {}

    /**
     * รายชื่อผู้ใช้ทั้งหมด
     */
    public function index(Request $request)
    {
        $view = $request->query('view');

        return $this->listing($request, is_string($view) && isset(MemberDirectory::VIEWS[$view]) ? $view : 'all');
    }

    /**
     * ทางลัดจากเมนู: ทีมงานหลังบ้าน
     */
    public function staff(Request $request)
    {
        return $this->listing($request, 'staff');
    }

    /**
     * ทางลัดจากเมนู: บัญชีที่ข้อมูลไม่สอดคล้องกัน
     */
    public function review(Request $request)
    {
        return $this->listing($request, 'review');
    }

    /**
     * หน้ารายชื่อ (ใช้ร่วมทุกแท็บ)
     */
    private function listing(Request $request, string $view)
    {
        $text = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $roles = Role::orderBy('id')->get()->sortBy(fn (Role $role) => $role->isLegacy())->values();

        $query = $this->directory->applyView(User::with('roleModel'), $view);

        $search = mb_substr($text('search'), 0, 100);
        if ($search !== '') {
            $this->directory->applySearch($query, $search);
        }

        $type = isset(MemberDirectory::TYPES[$text('type')]) ? $text('type') : '';
        if ($type !== '') {
            $this->directory->applyType($query, $type);
        }

        // รับทั้งชื่อบทบาทและไอดี (ลิงก์เก่าส่งไอดี) · เทียบกับ users.role ซึ่งเป็นค่าที่ด่านเข้าระบบใช้จริง
        $roleParam = $text('role');
        $role = $roleParam === '' ? null : ($roles->firstWhere('name', $roleParam) ?? $roles->firstWhere('id', (int) $roleParam));
        if ($roleParam !== '') {
            $query->where('users.role', $role?->name ?? $roleParam);
        }

        match ($text('sort')) {
            'oldest' => $query->oldest()->orderBy('id'),
            'name' => $query->orderBy('name')->orderBy('id'),
            default => $query->latest()->orderByDesc('id'),
        };

        // กันค่า per_page เพี้ยน (ตัวอักษร/ติดลบ/ใหญ่เกิน) จาก URL
        $perPage = min(max((int) ($text('per_page') ?: 25), 1), 100);
        $users = $query->paginate($perPage)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'roles' => $roles,
            'view' => $view,
            'search' => $search,
            'type' => $type,
            'role' => $role?->name ?? $roleParam,
            'perPage' => $perPage,
            'badges' => $this->directory->badges($users->getCollection()),
            'directory' => $this->directory,
            'viewCounts' => $this->directory->viewCounts(),
            'typeCounts' => $this->directory->typeCounts(),
        ]);
    }

    /**
     * Show the form for creating a new user
     */
    public function create()
    {
        return view('admin.users.create', ['roles' => $this->assignableRoles()]);
    }

    /**
     * บทบาทที่เลือกได้ในฟอร์ม: ตัดบทบาทรุ่นเก่าออก ยกเว้นคนที่ถืออยู่แล้ว
     */
    private function assignableRoles(?User $user = null)
    {
        return Role::orderBy('id')->get()
            ->reject(fn (Role $role) => $role->isLegacy() && $role->name !== $user?->role)
            ->values();
    }

    /**
     * ห้ามตั้งบทบาท super_admin จากฟอร์มนี้: สิทธิ์สูงสุดจริงมาจากธง is_super_admin
     * ตั้งแค่บทบาทได้บัญชีครึ่ง ๆ กลาง ๆ ที่เข้าหลังบ้านได้แต่จัดการอะไรไม่ได้
     */
    private function rejectSuperAdminRole(Role $role): void
    {
        if ($role->name === 'super_admin') {
            throw ValidationException::withMessages([
                'role_id' => 'แต่งตั้งผู้ดูแลระบบสูงสุดจากหน้านี้ไม่ได้ ให้เลือกผู้ดูแลระบบแล้วกำหนดสิทธิ์รายคนแทน',
            ]);
        }
    }

    /**
     * Store a newly created user
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new NotReservedEmailDomain],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role_id' => ['required', 'exists:roles,id'],
        ]);

        // Get role to set the old role field for backward compatibility
        $role = Role::find($validated['role_id']);

        // ⚠️ SECURITY: กำหนดบทบาทที่สูงกว่าผู้ใช้ทั่วไปได้เฉพาะ Super Admin
        abort_if($role->name !== 'user' && ! auth()->user()->is_super_admin, 403, 'เฉพาะ Super Admin เท่านั้นที่กำหนดบทบาทนี้ได้');
        $this->rejectSuperAdminRole($role);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);
        // role/role_id อยู่ใน $guarded → ใส่ผ่าน create() แล้วถูกทิ้งเงียบๆ ต้องกำหนดตรง
        $user->role_id = $role->id;
        $user->role = $role->name; // Backward compatibility
        $user->save();

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'สร้างผู้ใช้สำเร็จ');
    }

    /**
     * Display the specified user
     */
    public function show(User $user)
    {
        $user->load(['roleModel', 'latestKycVerification', 'currentRank']);
        $badges = $this->directory->badges(collect([$user]))[$user->id] ?? [];

        return view('admin.users.show', [
            'user' => $user,
            'badges' => $badges,
            'issues' => $this->directory->issuesFor($user, $badges),
            'mlmMember' => $user->mlmMembers()->with('originalSponsor.user')->first(),
            'commissionCount' => $user->mlmCommissions()->count(),
            'latestCommissions' => $user->mlmCommissions()->latest()->limit(10)->get(),
            'blockedBy' => $user->blocked_by ? User::withTrashed()->find($user->blocked_by) : null,
            'effectivePermissions' => $user->isStaffAccount() ? AdminPermissionCatalog::effectiveFor($user) : [],
        ]);
    }

    /**
     * แสดงฟอร์มแก้ไข user
     *
     * ⚠️ SECURITY: ตรวจสอบสิทธิ์ด้วย Policy
     */
    public function edit(User $user)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนแก้ไข
        $this->authorize('update', $user);

        $badges = $this->directory->badges(collect([$user]))[$user->id] ?? [];

        return view('admin.users.edit', [
            'user' => $user,
            'roles' => $this->assignableRoles($user),
            'issues' => $this->directory->issuesFor($user, $badges),
        ]);
    }

    /**
     * อัพเดท user
     *
     * ⚠️ SECURITY: ป้องกัน unauthorized update
     */
    public function update(Request $request, User $user)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนอัพเดท (บัญชีทีมงานคนอื่น รวมรหัสผ่าน แก้ได้เฉพาะ Super Admin)
        $this->authorize('update', $user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id,
                // บัญชีที่ระบบสร้างให้ (บอท/LINE) ใช้อีเมล @thaiprompt.local อยู่แล้ว → ไม่ได้เปลี่ยนอีเมลก็ต้องบันทึกชื่อได้
                ...($request->input('email') === $user->email ? [] : [new NotReservedEmailDomain])],
            // ว่าง = คงบทบาทเดิม (ผู้ใช้เก่าที่ role ไม่ตรงกับตาราง roles)
            'role_id' => ['nullable', 'exists:roles,id'],
        ]);

        if ($request->filled('password')) {
            $request->validate([
                'password' => ['confirmed', Password::defaults()],
            ]);
            $validated['password'] = Hash::make($request->password);
        }

        // ⚠️ CRITICAL: การเปลี่ยน role ต้องมีสิทธิ์พิเศษ
        // เทียบจากคอลัมน์ role (ค่าที่ด่านเข้าระบบใช้) เพื่อไม่ให้การแก้ชื่อเฉยๆ ถูกนับเป็นการเปลี่ยนบทบาท
        $newRole = isset($validated['role_id']) ? Role::find($validated['role_id']) : null;
        unset($validated['role_id']);

        if ($newRole && $newRole->name !== $user->role) {
            $this->authorize('changeRole', $user);
            $this->rejectSuperAdminRole($newRole);

            // role/role_id อยู่ใน $guarded → กำหนดตรง (update() จะทิ้งเงียบๆ)
            $user->role_id = $newRole->id;
            $user->role = $newRole->name;
        } elseif ($newRole && $user->role_id !== null && (int) $user->role_id !== (int) $newRole->id && $request->user()->can('changeRole', $user)) {
            // บทบาทสองช่องไม่ตรงกัน → ผูกใหม่ให้ตรงกับบทบาทที่ใช้จริง
            $user->role_id = $newRole->id;
        }

        $user->update($validated);

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'บันทึกข้อมูลผู้ใช้แล้ว');
    }

    /**
     * ลบ user
     *
     * ⚠️ SECURITY: ป้องกัน unauthorized delete
     *
     * 🗑️ (2026-09-25) CC-01: เดิม $user->delete() = ลบถาวร → FK CASCADE ลากออเดอร์/order_items ของ
     *    ผู้ซื้อทุกคนที่เคยซื้อจากร้านนั้น, wallet, ledger, งานไรเดอร์ หายตามไปหมด
     *    ตอนนี้ผ่าน AccountDeletionService: ปกปิด PII + soft delete และบล็อกถ้ายังมีเงิน/ออเดอร์ค้าง
     *    (ถ้าแค่ต้องการหยุดการใช้งาน ให้ใช้ "ระงับบัญชี" แทน — ย้อนกลับได้)
     */
    public function destroy(User $user)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนลบ
        $this->authorize('delete', $user);

        // Policy::before ปล่อย super admin ผ่านทุกอย่าง → กันลบตัวเอง/ลบ super admin ซ้ำที่นี่
        if (auth()->id() === $user->id) {
            return back()->with('error', 'ไม่สามารถลบบัญชีของตัวเองได้');
        }
        if ($user->is_super_admin) {
            return back()->with('error', 'ไม่สามารถลบผู้ดูแลระบบสูงสุดได้');
        }

        try {
            $ref = app(AccountDeletionService::class)->delete($user, 'admin', auth()->user());
        } catch (AccountDeletionBlockedException $e) {
            $reasons = collect($e->blockers())->pluck('message')->implode(' · ');

            return back()->with('error', 'ยังลบบัญชีนี้ไม่ได้: '.$reasons.' (หากต้องการหยุดการใช้งานทันที ให้ใช้ "ระงับบัญชี")');
        } catch (\Throwable $e) {
            Log::error('Admin delete user failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'ลบผู้ใช้ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'ลบบัญชีผู้ใช้และปกปิดข้อมูลส่วนบุคคลเรียบร้อย (อ้างอิง '.$ref.')');
    }

    /**
     * ระงับบัญชีผู้ใช้ (ย้อนกลับได้) — เพิกถอน token แอปทั้งหมด + เว็บจะถูกออกจากระบบใน request ถัดไป
     *
     * POST admin/users/{user}/suspend  body: reason (ไม่บังคับ, สูงสุด 500 ตัวอักษร)
     */
    public function suspend(Request $request, User $user)
    {
        $this->authorize('block', $user);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.max' => 'เหตุผลต้องไม่เกิน 500 ตัวอักษร',
        ]);

        // กติกาการระงับ (ห้ามระงับตัวเอง / super admin · ระงับซ้ำ = แจ้งเฉยๆ) อยู่ที่ UserSuspensionService (ใช้ร่วมกับแอปแอดมิน)
        $result = app(UserSuspensionService::class)->suspend($user, auth()->user(), $validated['reason'] ?? null);

        return back()->with($result['level'], $result['message']);
    }

    /**
     * ยกเลิกการระงับบัญชี
     *
     * POST admin/users/{user}/unsuspend
     */
    public function unsuspend(User $user)
    {
        $this->authorize('block', $user);

        $result = app(UserSuspensionService::class)->unsuspend($user, auth()->user());

        return back()->with($result['level'], $result['message']);
    }

    /**
     * แสดงหน้าจัดการ permissions
     *
     * ⚠️ SECURITY: เฉพาะ Super Admin เท่านั้น
     */
    public function permissions(User $user)
    {
        // ✅ ตรวจสอบสิทธิ์การเปลี่ยน permissions
        $this->authorize('changePermissions', $user);

        $role = Role::with('permissions:id,name')->where('name', $user->role)->first();

        return view('admin.users.permissions', [
            'user' => $user,
            'role' => $role,
            'roleLinked' => $role !== null && (int) $user->role_id === (int) $role->id,
            'rolePermissions' => $role?->permissions->pluck('name')->all() ?? [],
            'availablePermissions' => $this->selectablePermissions($user),
            'permissionLabels' => Permission::pluck('display_name', 'name')->all(),
        ]);
    }

    /**
     * สิทธิ์ที่ติ๊กได้ในหน้ารายคน = รายการมาตรฐาน + สิทธิ์ที่คนนี้มีอยู่แล้ว
     * (บันทึกเป็นการเขียนทับทั้งชุด สิทธิ์เดิมที่ไม่มีช่องติ๊กจะหายไปเงียบ ๆ)
     *
     * @return array<int, string>
     */
    private function selectablePermissions(User $user): array
    {
        return array_values(array_unique(array_merge(User::availablePermissions(), array_filter($user->permissions ?? [], 'is_string'))));
    }

    /**
     * อัพเดท permissions ของ user
     *
     * ⚠️ SECURITY: เฉพาะ Super Admin เท่านั้น
     */
    public function updatePermissions(Request $request, User $user)
    {
        // ✅ ตรวจสอบสิทธิ์การเปลี่ยน permissions
        $this->authorize('changePermissions', $user);

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::in($this->selectablePermissions($user))],
            'use_role_permissions' => ['sometimes', 'boolean'],
        ]);

        $user->permissions = array_values(array_unique($validated['permissions'] ?? []));

        // สิทธิ์ของบทบาทมีผลเมื่อผูก role_id เท่านั้น (User::hasPermission) — บัญชีเก่ายังไม่ผูก จึงให้เลือกเองอย่างชัดเจน
        if (array_key_exists('use_role_permissions', $validated)) {
            $user->role_id = $request->boolean('use_role_permissions')
                ? Role::where('name', $user->role)->value('id')
                : null;
        }
        $user->save();

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'บันทึกสิทธิ์แล้ว');
    }

    /**
     * View user's dashboard (impersonate user view)
     */
    public function viewDashboard(User $user)
    {
        // Get user statistics (MLM Commissions)
        $stats = [
            'total_commissions' => $user->mlmCommissions()->count(),
            'pending_commissions' => $user->mlmCommissions()->where('status', 'pending')->count(),
            'approved_commissions' => $user->mlmCommissions()->where('status', 'approved')->count(),
            'paid_commissions' => $user->mlmCommissions()->where('status', 'paid')->count(),
            'total_earnings' => $user->mlmCommissions()->where('status', 'paid')->sum('commission_amount'),
            'pending_earnings' => $user->mlmCommissions()->whereIn('status', ['pending', 'approved'])->sum('commission_amount'),
        ];

        // Get recent commissions
        $recentCommissions = $user->mlmCommissions()
            ->latest()
            ->limit(10)
            ->get();

        // 6 เดือนเต็มรวมเดือนนี้ เฉพาะที่อนุมัติหรือจ่ายแล้ว หักส่วนที่ดึงคืน (เดือนที่ไม่มีเป็นศูนย์)
        $first = now()->startOfMonth()->subMonthsNoOverflow(5);
        $earned = $user->mlmCommissions()->whereIn('status', ['approved', 'paid'])->where('created_at', '>=', $first)
            ->selectRaw('DATE_FORMAT(created_at, "%Y-%m") as month, COUNT(*) as count, SUM('.MemberIncome::NETWORK_NET.') as total')
            ->groupBy('month')->get()->keyBy('month');
        $chartData = collect(range(0, 5))->map(fn ($i) => $first->copy()->addMonthsNoOverflow($i)->format('Y-m'))
            ->map(fn ($month) => (object) ['month' => $month, 'count' => (int) ($earned[$month]->count ?? 0), 'total' => (float) ($earned[$month]->total ?? 0)]);

        return view('admin.users.dashboard', compact('user', 'stats', 'recentCommissions', 'chartData'));
    }

    /**
     * Generate member number for a user
     */
    public function generateMemberNumber(User $user)
    {
        // Check if user already has a member number
        if ($user->member_number) {
            return back()->with('error', 'ผู้ใช้นี้มีเลขสมาชิกแล้ว');
        }

        // Generate new member number
        $user->member_number = User::generateMemberNumber();
        $user->save();

        return back()->with('success', 'สร้างเลขสมาชิกสำเร็จ: '.$user->member_number);
    }
}
