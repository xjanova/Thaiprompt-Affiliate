<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminPermissionCatalog;
use App\Support\MemberDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * จัดการบทบาทและสิทธิ์ของบทบาท
 *
 * 🔒 ทุก action ที่เปลี่ยนข้อมูล (และหน้าฟอร์มของมัน) ผ่าน RolePolicy = เฉพาะ Super Admin
 */
class RoleController extends Controller
{
    /** ชื่อบทบาทถูกใช้เทียบตรงตัวในโค้ดและใน route middleware (คั่นด้วยจุลภาค) */
    private const NAME_FORMAT = 'regex:/^[a-z][a-z0-9_]*$/';

    private const NAME_MESSAGES = [
        'name.regex' => 'ชื่อบทบาทใช้ได้เฉพาะ a-z ตัวเล็ก ตัวเลข และ _ โดยขึ้นต้นด้วยตัวอักษร',
        'name.unique' => 'มีบทบาทชื่อนี้อยู่แล้ว',
    ];

    /**
     * Display a listing of roles
     */
    public function index(MemberDirectory $directory)
    {
        return view('admin.roles.index', [
            'roles' => Role::withCount(['users', 'permissions', 'permissions as enforced_count' => fn ($q) => $q->whereIn('name', array_keys(AdminPermissionCatalog::ENFORCED))])
                ->orderBy('id')->get()->sortBy(fn (Role $role) => $role->isLegacy())->values(),
            'superAdmins' => User::where('is_super_admin', true)->count(),
            'typeCounts' => $directory->typeCounts(),
        ]);
    }

    /**
     * Show the form for creating a new role
     */
    public function create()
    {
        $this->authorize('create', Role::class);

        $permissions = Permission::all()->groupBy('category');

        return view('admin.roles.create', compact('permissions'));
    }

    /**
     * Store a newly created role
     */
    public function store(Request $request)
    {
        $this->authorize('create', Role::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', self::NAME_FORMAT, 'unique:roles,name'],
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ], self::NAME_MESSAGES);

        DB::beginTransaction();
        try {
            $role = Role::create([
                'name' => $validated['name'],
                'display_name' => $validated['display_name'],
                'description' => $validated['description'] ?? null,
                'is_system_role' => false,
            ]);

            if (! empty($validated['permissions'])) {
                $role->permissions()->sync($validated['permissions']);
            }

            DB::commit();

            return redirect()
                ->route('admin.roles.index')
                ->with('success', 'สร้างบทบาทสำเร็จ');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()
                ->withInput()
                ->with('error', 'บันทึกบทบาทไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * Display the specified role
     */
    public function show(Role $role)
    {
        $role->load('permissions');
        // บทบาท "ผู้ใช้ทั่วไป" มีสมาชิกจำนวนมาก → แบ่งหน้า ไม่โหลดทั้งหมด
        $users = $role->users()->latest()->paginate(25);

        return view('admin.roles.show', compact('role', 'users'));
    }

    /**
     * Show the form for editing the specified role
     */
    public function edit(Role $role)
    {
        $this->authorize('update', $role);

        $permissions = Permission::all()->groupBy('category');
        $rolePermissions = $role->permissions->pluck('id')->toArray();

        return view('admin.roles.edit', compact('role', 'permissions', 'rolePermissions'));
    }

    /**
     * Update the specified role
     */
    public function update(Request $request, Role $role)
    {
        $this->authorize('update', $role);

        $validated = $request->validate([
            // ชื่อเดิมที่ผิดรูปแบบต้องบันทึกต่อได้ → ตรวจรูปแบบเฉพาะตอนเปลี่ยนชื่อ
            'name' => ['required', 'string', 'max:255', 'unique:roles,name,'.$role->id,
                ...($request->input('name') === $role->name ? [] : [self::NAME_FORMAT])],
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ], self::NAME_MESSAGES);

        // บทบาทระบบถูกอ้างอิงด้วยชื่อในโค้ดหลายจุด → ห้ามเปลี่ยนชื่อ
        if ($role->is_system_role && $validated['name'] !== $role->name) {
            return back()->withInput()->with('error', 'เปลี่ยนชื่อของบทบาทระบบไม่ได้');
        }

        DB::beginTransaction();
        try {
            // users.role เก็บชื่อบทบาทไว้ตรง ๆ → เปลี่ยนชื่อแล้วต้องเปลี่ยนตามทุกบัญชี ไม่งั้นบัญชีหลุดจากบทบาท
            if ($validated['name'] !== $role->name) {
                User::withTrashed()->where('role', $role->name)->update(['role' => $validated['name']]);
            }

            $role->update([
                'name' => $validated['name'],
                'display_name' => $validated['display_name'],
                'description' => $validated['description'] ?? null,
            ]);

            $role->permissions()->sync($validated['permissions'] ?? []);

            DB::commit();

            return redirect()
                ->route('admin.roles.index')
                ->with('success', 'บันทึกบทบาทแล้ว');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()
                ->withInput()
                ->with('error', 'บันทึกบทบาทไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * Remove the specified role
     */
    public function destroy(Role $role)
    {
        $this->authorize('delete', $role);

        // Prevent deletion of system roles
        if ($role->is_system_role) {
            return back()->with('error', 'ไม่สามารถลบบทบาทของระบบได้');
        }

        // Check if role has users
        if (User::withTrashed()->where(fn ($q) => $q->where('role', $role->name)->orWhere('role_id', $role->id))->exists()) {
            return back()->with('error', 'ไม่สามารถลบบทบาทที่มีผู้ใช้งานอยู่ได้');
        }

        $role->delete();

        return redirect()
            ->route('admin.roles.index')
            ->with('success', 'ลบบทบาทสำเร็จ');
    }

    /**
     * Show permissions management for a role
     */
    public function permissions(Role $role)
    {
        $this->authorize('update', $role);

        $permissions = Permission::all()->groupBy('category');
        $rolePermissions = $role->permissions->pluck('id')->toArray();

        return view('admin.roles.permissions', compact('role', 'permissions', 'rolePermissions'));
    }

    /**
     * Update permissions for a role
     */
    public function updatePermissions(Request $request, Role $role)
    {
        $this->authorize('update', $role);

        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        $role->permissions()->sync($validated['permissions'] ?? []);

        return redirect()
            ->route('admin.roles.index')
            ->with('success', 'อัพเดทสิทธิ์สำเร็จ');
    }
}
