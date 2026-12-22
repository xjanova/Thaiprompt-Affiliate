<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * จัดการบทบาทและสิทธิ์ของบทบาท
 *
 * 🔒 ทุก action ที่เปลี่ยนข้อมูล (และหน้าฟอร์มของมัน) ผ่าน RolePolicy = เฉพาะ Super Admin
 */
class RoleController extends Controller
{
    /**
     * Display a listing of roles
     */
    public function index()
    {
        $roles = Role::withCount('users', 'permissions')->get();

        return view('admin.roles.index', compact('roles'));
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
            'name' => 'required|string|max:255|unique:roles,name',
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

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
            'name' => 'required|string|max:255|unique:roles,name,'.$role->id,
            'display_name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'permissions' => 'nullable|array',
            'permissions.*' => 'exists:permissions,id',
        ]);

        // บทบาทระบบถูกอ้างอิงด้วยชื่อในโค้ดหลายจุด → ห้ามเปลี่ยนชื่อ
        if ($role->is_system_role && $validated['name'] !== $role->name) {
            return back()->withInput()->with('error', 'เปลี่ยนชื่อของบทบาทระบบไม่ได้');
        }

        DB::beginTransaction();
        try {
            $role->update([
                'name' => $validated['name'],
                'display_name' => $validated['display_name'],
                'description' => $validated['description'] ?? null,
            ]);

            $role->permissions()->sync($validated['permissions'] ?? []);

            DB::commit();

            return redirect()
                ->route('admin.roles.index')
                ->with('success', 'อัพเดทบทบาทสำเร็จ');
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
        if ($role->users()->count() > 0) {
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
