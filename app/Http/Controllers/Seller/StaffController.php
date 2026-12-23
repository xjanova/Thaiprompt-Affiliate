<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\PosException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PosClockRecord;
use App\Models\Position;
use App\Models\PosStaffAssignment;
use App\Models\VendorStore;
use App\Models\WorkShift;
use App\Services\Pos\PosCurrentStaffService;
use App\Services\Pos\PosStaffClockService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * StaffController
 *
 * จัดการพนักงานสำหรับเจ้าของร้าน (Seller)
 * ระบบ ERP ฟรีทุกร้าน แยกข้อมูลตาม store_id
 *
 * @author AI Assistant
 *
 * @since 2024-11-27
 */
class StaffController extends Controller
{
    /** สถานะที่ยังทำงานอยู่ = เข้าเครื่อง POS ได้ */
    private const WORKING_STATUSES = ['active', 'probation', 'notice_period'];

    public function __construct(private readonly PosCurrentStaffService $currentStaff) {}

    /**
     * ดึงร้านค้าของ user ปัจจุบัน
     */
    protected function getStore()
    {
        // 🐛 แก้ 2026-12-18: ใช้ "ร้านปัจจุบัน" (แถวล่าสุด) ตัวเดียวกับด่าน has.vendor.store
        return VendorStore::currentFor((int) auth()->id());
    }

    /**
     * หน้าแรก - รายการพนักงาน
     */
    public function index(Request $request)
    {
        $store = $this->getStore();

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาสร้างร้านค้าก่อน');
        }

        $query = Employee::byStore($store->id)
            ->with(['department', 'position', 'posAssignment']);

        // ค้นหา
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name_th', 'like', "%{$search}%")
                    ->orWhere('last_name_th', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('mobile_phone', 'like', "%{$search}%");
            });
        }

        // กรองตามแผนก
        if ($request->filled('department')) {
            $query->where('department_id', $request->department);
        }

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->where('employment_status', $request->status);
        }

        $employees = $query->latest()->paginate(15);
        $departments = Department::byStore($store->id)->where('is_active', true)->get();

        // สถิติ
        $stats = [
            'total' => Employee::byStore($store->id)->count(),
            'active' => Employee::byStore($store->id)->active()->count(),
            'probation' => Employee::byStore($store->id)->where('employment_status', 'probation')->count(),
        ];

        return view('seller.staff.index', compact('employees', 'departments', 'stats', 'store'));
    }

    /**
     * ฟอร์มเพิ่มพนักงานใหม่
     */
    public function create()
    {
        $store = $this->getStore();

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาสร้างร้านค้าก่อน');
        }

        $departments = Department::byStore($store->id)->where('is_active', true)->get();
        $positions = Position::byStore($store->id)->where('is_active', true)->get();
        $workShifts = WorkShift::forStore($store->id)->active()->ordered()->get();

        $ownerConfirm = $this->currentStaff->staffEditConfirm(auth()->user(), $store->id);

        return view('seller.staff.create', compact('departments', 'positions', 'workShifts', 'store', 'ownerConfirm'));
    }

    /**
     * บันทึกพนักงานใหม่
     */
    public function store(Request $request)
    {
        $store = $this->getStore();

        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'first_name_th' => 'nullable|string|max:255',
            'last_name_th' => 'nullable|string|max:255',
            'nickname' => 'nullable|string|max:100',
            'mobile_phone' => 'nullable|string|max:20',
            'personal_email' => 'nullable|email|max:255',
            // 🔒 แผนก/ตำแหน่ง/กะ ต้องเป็นของร้านนี้เท่านั้น (เดิมเช็คแค่ว่ามี id อยู่ในระบบ)
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('store_id', $store->id)],
            'position_id' => ['nullable', Rule::exists('positions', 'id')->where('store_id', $store->id)],
            'hire_date' => 'required|date',
            'employment_type' => 'required|in:full_time,part_time,contract,intern,freelance',
            'basic_salary' => 'nullable|numeric|min:0',
            'work_shift_id' => ['nullable', Rule::exists('work_shifts', 'id')->where('store_id', $store->id)],
            'pin_code' => 'nullable|digits_between:4,6',
            'pos_permissions' => 'nullable|array',
            'pos_permissions.*' => 'in:sales,refund,discount,reports,inventory,drawer',
        ]);

        // ร้านมีพนักงานตั้ง PIN แล้ว → เพิ่มคนที่ใช้เครื่องขายได้ ต้องให้เจ้าของยืนยัน
        if (! empty($validated['pin_code']) && ($refused = $this->refusedByOwnerPin($request, $store))) {
            return $refused;
        }

        DB::beginTransaction();
        try {
            // สร้างรหัสพนักงานอัตโนมัติ
            $employeeId = $this->generateEmployeeId($store);

            // ตรวจสอบว่าต้องสร้าง department/position ก่อนหรือไม่
            if (empty($validated['department_id'])) {
                $department = $this->getOrCreateDefaultDepartment($store);
                $validated['department_id'] = $department->id;
            }

            if (empty($validated['position_id'])) {
                $position = $this->getOrCreateDefaultPosition($store, $validated['department_id']);
                $validated['position_id'] = $position->id;
            }

            // สร้างพนักงาน
            $employee = Employee::create([
                'store_id' => $store->id,
                'employee_id' => $employeeId,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                // ช่องไม่บังคับอาจไม่ถูกส่งมา (เช่นเรียกจากแอป) → ใช้ ?? null กัน "Undefined array key"
                'first_name_th' => $validated['first_name_th'] ?? null,
                'last_name_th' => $validated['last_name_th'] ?? null,
                'nickname' => $validated['nickname'] ?? null,
                'mobile_phone' => $validated['mobile_phone'] ?? null,
                'personal_email' => $validated['personal_email'] ?? null,
                'department_id' => $validated['department_id'],
                'position_id' => $validated['position_id'],
                'hire_date' => $validated['hire_date'],
                'employment_type' => $validated['employment_type'],
                'employment_status' => 'active',
                'basic_salary' => $validated['basic_salary'] ?? 0,
            ]);

            // สร้าง POS Staff Assignment เมื่อเลือกกะ ติ๊กสิทธิ์ หรือใส่ PIN (เหมือนหน้าแก้ไข)
            // ไม่มี PIN = เก็บกะ/สิทธิ์ไว้ก่อน ยังเข้าเครื่องไม่ได้จนกว่าร้านจะตั้ง PIN
            $hasPin = ! empty($validated['pin_code']);
            if ($hasPin || ! empty($validated['work_shift_id']) || ! empty($validated['pos_permissions'])) {
                PosStaffAssignment::create([
                    'store_id' => $store->id,
                    'employee_id' => $employee->id,
                    'staff_code' => $employeeId,
                    // ส่ง PIN ดิบ — PosStaffAssignment::setPinCodeAttribute() hash ให้เอง
                    // (เดิม Hash::make ที่นี่ + mutator hash ซ้ำอีกรอบ → verifyPin ไม่มีวันผ่าน)
                    ...($hasPin ? ['pin_code' => $validated['pin_code']] : []),
                    'work_shift_id' => $validated['work_shift_id'] ?? null,
                    'pos_permissions' => $validated['pos_permissions'] ?? ['sales'],
                    'is_active' => true,
                ]);
            }

            DB::commit();

            return redirect()->route('seller.staff.index')
                ->with('success', "เพิ่มพนักงาน {$employee->full_name} สำเร็จ".($hasPin ? '' : ' (ยังไม่ได้ตั้ง PIN จึงยังเข้าเครื่อง POS ไม่ได้)'));

        } catch (\Exception $e) {
            DB::rollBack();

            // ไม่แสดง exception ดิบให้ผู้ใช้ — เก็บลง log
            \Illuminate\Support\Facades\Log::error('Seller staff store failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            // PIN ห้ามค้างใน session
            return back()->withInput($request->except('pin_code'))
                ->with('error', 'เพิ่มพนักงานไม่สำเร็จ กรุณาตรวจสอบข้อมูลแล้วลองใหม่');
        }
    }

    /**
     * แสดงข้อมูลพนักงาน
     */
    public function show(Employee $employee)
    {
        $store = $this->getStore();

        if ($employee->store_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์ดูข้อมูลพนักงานนี้');
        }

        $employee->load(['department', 'position', 'posAssignment', 'attendanceRecords' => function ($q) {
            $q->orderBy('date', 'desc')->limit(10);
        }]);

        // บันทึกจากเครื่อง POS ของแต่ละวัน (ใช้แก้เวลาที่ลงผิด/ลืมลง)
        $clockRecords = PosClockRecord::query()
            ->where('pos_staff_assignment_id', $employee->posAssignment?->id)
            ->whereIn('work_date', $employee->attendanceRecords->map(fn ($r) => $r->date->toDateString()))
            ->whereNotNull('clock_in_at')
            ->with('modifiedBy')
            ->orderBy('clock_in_at')
            ->get()
            ->groupBy(fn ($r) => $r->work_date->toDateString());

        $ownerConfirm = $this->usesPos($employee) ? $this->currentStaff->staffEditConfirm(auth()->user(), $store->id) : null;

        return view('seller.staff.show', compact('employee', 'store', 'clockRecords', 'ownerConfirm'));
    }

    /**
     * แก้เวลาเข้า-ออกงานของพนักงาน (ลืมลงเวลาออก / ลงผิด) — บันทึกผู้แก้และเหตุผลไว้ทุกครั้ง
     */
    public function updateClockRecord(Request $request, Employee $employee, PosClockRecord $record, PosStaffClockService $clock)
    {
        $store = $this->getStore();

        abort_unless($store && $employee->store_id === $store->id, 403, 'ไม่มีสิทธิ์แก้ไขพนักงานนี้');
        abort_unless($record->clock_in_at && $record->staffAssignment?->employee_id === $employee->id, 404);

        $validated = $request->validate([
            'clock_in_at' => 'required|date_format:Y-m-d\TH:i',
            'clock_out_at' => 'nullable|date_format:Y-m-d\TH:i',
            'reason' => 'required|string|max:255',
        ], [
            'clock_in_at.*' => 'กรุณาใส่วันและเวลาเข้างาน',
            'clock_out_at.*' => 'กรุณาใส่วันและเวลาออกงานให้ถูกต้อง',
            'reason.*' => 'กรุณาใส่เหตุผลที่แก้ (ไม่เกิน 255 ตัวอักษร)',
        ]);

        $clock->correct(
            $record,
            Carbon::parse($validated['clock_in_at']),
            empty($validated['clock_out_at']) ? null : Carbon::parse($validated['clock_out_at']),
            $request->user(),
            $validated['reason'],
        );

        return redirect()->route('seller.staff.show', $employee)
            ->with('success', "แก้เวลาทำงานวันที่ {$record->work_date->format('d/m/Y')} แล้ว");
    }

    /**
     * ฟอร์มแก้ไขพนักงาน
     */
    public function edit(Employee $employee)
    {
        $store = $this->getStore();

        if ($employee->store_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์แก้ไขพนักงานนี้');
        }

        $employee->load('posAssignment');
        $departments = Department::byStore($store->id)->where('is_active', true)->get();
        $positions = Position::byStore($store->id)->where('is_active', true)->get();
        $workShifts = WorkShift::forStore($store->id)->active()->ordered()->get();

        $ownerConfirm = $this->currentStaff->staffEditConfirm(auth()->user(), $store->id);

        return view('seller.staff.edit', compact('employee', 'departments', 'positions', 'workShifts', 'store', 'ownerConfirm'));
    }

    /**
     * อัปเดตพนักงาน
     */
    public function update(Request $request, Employee $employee)
    {
        $store = $this->getStore();

        if ($employee->store_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์แก้ไขพนักงานนี้');
        }

        $validated = $request->validate([
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'first_name_th' => 'nullable|string|max:255',
            'last_name_th' => 'nullable|string|max:255',
            'nickname' => 'nullable|string|max:100',
            'mobile_phone' => 'nullable|string|max:20',
            'personal_email' => 'nullable|email|max:255',
            'department_id' => ['required', Rule::exists('departments', 'id')->where('store_id', $store->id)],
            'position_id' => ['required', Rule::exists('positions', 'id')->where('store_id', $store->id)],
            'employment_type' => 'required|in:full_time,part_time,contract,intern,freelance',
            'employment_status' => 'required|in:active,probation,notice_period,resigned,terminated',
            'basic_salary' => 'nullable|numeric|min:0',
            'work_shift_id' => ['nullable', Rule::exists('work_shifts', 'id')->where('store_id', $store->id)],
            'pin_code' => 'nullable|digits_between:4,6',
            'pos_permissions' => 'nullable|array',
            'pos_permissions.*' => 'in:sales,refund,discount,reports,inventory,drawer',
        ]);

        if ($this->changesPosAccess($employee, $validated) && ($refused = $this->refusedByOwnerPin($request, $store))) {
            return $refused;
        }

        DB::beginTransaction();
        try {
            // อัปเดตพนักงาน
            $employee->update([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'first_name_th' => $validated['first_name_th'] ?? null,
                'last_name_th' => $validated['last_name_th'] ?? null,
                'nickname' => $validated['nickname'] ?? null,
                'mobile_phone' => $validated['mobile_phone'] ?? null,
                'personal_email' => $validated['personal_email'] ?? null,
                'department_id' => $validated['department_id'],
                'position_id' => $validated['position_id'],
                'employment_type' => $validated['employment_type'],
                'employment_status' => $validated['employment_status'],
                'basic_salary' => $validated['basic_salary'] ?? 0,
            ]);

            // อัปเดต/สร้าง POS Staff Assignment
            $posData = [
                'store_id' => $store->id,
                'employee_id' => $employee->id,
                'staff_code' => $employee->employee_id,
                'work_shift_id' => $validated['work_shift_id'] ?? null,
                'pos_permissions' => $validated['pos_permissions'] ?? ['sales'],
                // พนักงานทดลองงาน / แจ้งลาออก ยังทำงานอยู่ → ยังเข้าเครื่อง POS ได้ (ปิดเฉพาะลาออก/เลิกจ้างแล้ว)
                'is_active' => in_array($validated['employment_status'], self::WORKING_STATUSES, true),
            ];

            if (! empty($validated['pin_code'])) {
                // PIN ดิบ — mutator ของโมเดล hash ให้ (กัน hash ซ้ำสองชั้น)
                $posData['pin_code'] = $validated['pin_code'];
            }

            PosStaffAssignment::updateOrCreate(
                ['employee_id' => $employee->id],
                $posData
            );

            DB::commit();

            return redirect()->route('seller.staff.index')
                ->with('success', "อัปเดตข้อมูล {$employee->full_name} สำเร็จ");

        } catch (\Exception $e) {
            DB::rollBack();

            \Illuminate\Support\Facades\Log::error('Seller staff update failed', ['employee_id' => $employee->id, 'error' => $e->getMessage()]);

            // PIN ห้ามค้างใน session
            return back()->withInput($request->except('pin_code'))
                ->with('error', 'บันทึกข้อมูลพนักงานไม่สำเร็จ กรุณาลองใหม่');
        }
    }

    /**
     * ลบพนักงาน
     */
    public function destroy(Request $request, Employee $employee)
    {
        $store = $this->getStore();

        if ($employee->store_id !== $store->id) {
            abort(403, 'ไม่มีสิทธิ์ลบพนักงานนี้');
        }

        if ($this->usesPos($employee) && ($refused = $this->refusedByOwnerPin($request, $store))) {
            return $refused;
        }

        $name = $employee->full_name;

        // Soft delete
        $employee->delete();

        return redirect()->route('seller.staff.index')
            ->with('success', "ลบพนักงาน {$name} สำเร็จ");
    }

    /**
     * พนักงานคนนี้เข้าเครื่อง POS ได้อยู่ (ตั้ง PIN แล้วและยังเปิดใช้)
     */
    private function usesPos(Employee $employee): bool
    {
        return $employee->posAssignment?->is_active && $employee->posAssignment->pin_code;
    }

    /**
     * การแก้ครั้งนี้เปลี่ยนว่าใครทำอะไรบนเครื่องขายได้ไหม — แก้ชื่อ เบอร์ เงินเดือน หรือกะ ไม่นับ
     *
     * @param  array<string, mixed>  $data
     */
    private function changesPosAccess(Employee $employee, array $data): bool
    {
        if (! empty($data['pin_code'])) {
            return true;
        }

        $assignment = $employee->posAssignment;
        if (! $assignment?->pin_code) {
            return false; // ยังไม่มี PIN เข้าเครื่องไม่ได้อยู่แล้ว
        }

        $before = collect((array) $assignment->pos_permissions)->sort()->values()->all();
        $after = collect($data['pos_permissions'] ?? ['sales'])->unique()->sort()->values()->all();

        $working = fn (?string $status) => in_array($status, self::WORKING_STATUSES, true);

        return $before !== $after
            || ($assignment->is_active && $working($employee->employment_status)) !== $working($data['employment_status']);
    }

    /**
     * ให้เจ้าของร้านยืนยันด้วย PIN กระเป๋าเงิน (ช่อง pin) — คืนคำตอบกลับฟอร์มเมื่อยังไม่ผ่าน
     */
    private function refusedByOwnerPin(Request $request, VendorStore $store): ?RedirectResponse
    {
        $pin = $request->input('pin');

        try {
            $this->currentStaff->assertCanEditStaff($request->user(), $store->id, is_string($pin) ? $pin : null);
        } catch (PosException $e) {
            // PIN ห้ามค้างใน session
            return back()->withInput($request->except(['pin_code', 'pin']))->withErrors(['pin' => $e->getMessage()]);
        }

        return null;
    }

    // ========================================
    // DEPARTMENTS MANAGEMENT
    // ========================================

    /**
     * หน้าจัดการแผนก
     */
    public function departments()
    {
        $store = $this->getStore();

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาสร้างร้านค้าก่อน');
        }

        $departments = Department::byStore($store->id)
            ->withCount(['employees' => function ($q) {
                $q->where('employment_status', 'active');
            }])
            ->get();

        return view('seller.staff.departments', compact('departments', 'store'));
    }

    /**
     * บันทึกแผนกใหม่
     */
    public function storeDepartment(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'description' => 'nullable|string',
        ]);

        Department::create([
            'store_id' => $store->id,
            'name' => $validated['name'],
            'code' => $this->makeUniqueCode(Department::class, $store, $validated['code'] ?? $validated['name'], 'DEPT'),
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', "สร้างแผนก {$validated['name']} สำเร็จ");
    }

    /**
     * ลบแผนก
     */
    public function destroyDepartment(Department $department)
    {
        $store = $this->getStore();

        if ($department->store_id !== $store->id) {
            abort(403);
        }

        // ตรวจสอบว่ามีพนักงานอยู่หรือไม่
        if ($department->employees()->exists()) {
            return back()->with('error', 'ไม่สามารถลบแผนกที่มีพนักงานอยู่ได้');
        }

        $department->delete();

        return back()->with('success', 'ลบแผนกสำเร็จ');
    }

    // ========================================
    // POSITIONS MANAGEMENT
    // ========================================

    /**
     * หน้าจัดการตำแหน่ง
     */
    public function positions()
    {
        $store = $this->getStore();

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาสร้างร้านค้าก่อน');
        }

        $positions = Position::byStore($store->id)
            ->with('department')
            ->withCount(['employees' => function ($q) {
                $q->where('employment_status', 'active');
            }])
            ->get();

        $departments = Department::byStore($store->id)->where('is_active', true)->get();

        return view('seller.staff.positions', compact('positions', 'departments', 'store'));
    }

    /**
     * บันทึกตำแหน่งใหม่
     */
    public function storePosition(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'department_id' => ['nullable', Rule::exists('departments', 'id')->where('store_id', $store->id)],
            'min_salary' => 'nullable|numeric|min:0',
            'max_salary' => 'nullable|numeric|min:0|gte:min_salary',
        ], [
            'max_salary.gte' => 'เงินเดือนสูงสุดต้องไม่น้อยกว่าเงินเดือนต่ำสุด',
        ]);

        Position::create([
            'store_id' => $store->id,
            'title' => $validated['title'],
            'code' => $this->makeUniqueCode(Position::class, $store, $validated['code'] ?? $validated['title'], 'POS'),
            // positions.department_id เป็น NOT NULL → ไม่เลือกแผนก = ใช้แผนก "ทั่วไป" ของร้าน
            'department_id' => $validated['department_id'] ?? $this->getOrCreateDefaultDepartment($store)->id,
            'min_salary' => $validated['min_salary'] ?? 0,
            'max_salary' => $validated['max_salary'] ?? 0,
            'is_active' => true,
        ]);

        return back()->with('success', "สร้างตำแหน่ง {$validated['title']} สำเร็จ");
    }

    /**
     * ลบตำแหน่ง
     */
    public function destroyPosition(Position $position)
    {
        $store = $this->getStore();

        if ($position->store_id !== $store->id) {
            abort(403);
        }

        if ($position->employees()->exists()) {
            return back()->with('error', 'ไม่สามารถลบตำแหน่งที่มีพนักงานอยู่ได้');
        }

        $position->delete();

        return back()->with('success', 'ลบตำแหน่งสำเร็จ');
    }

    // ========================================
    // WORK SHIFTS MANAGEMENT
    // ========================================

    /**
     * หน้าจัดการกะการทำงาน
     */
    public function shifts()
    {
        $store = $this->getStore();

        if (! $store) {
            return redirect()->route('seller.store.settings')
                ->with('error', 'กรุณาสร้างร้านค้าก่อน');
        }

        $shifts = WorkShift::forStore($store->id)->ordered()->get();

        return view('seller.staff.shifts', compact('shifts', 'store'));
    }

    /**
     * บันทึกกะใหม่
     */
    public function storeShift(Request $request)
    {
        $store = $this->getStore();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'break_duration_minutes' => 'nullable|integer|min:0',
            'daily_allowance' => 'nullable|numeric|min:0',
            'color' => 'nullable|string|max:20',
        ]);

        // ตรวจสอบว่าเป็นกะข้ามวันหรือไม่
        $crossesMidnight = $validated['start_time'] > $validated['end_time'];

        WorkShift::create([
            'store_id' => $store->id,
            'name' => $validated['name'],
            'code' => $this->makeUniqueCode(WorkShift::class, $store, $validated['code'] ?? $validated['name'], 'SHIFT'),
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'crosses_midnight' => $crossesMidnight,
            'break_duration_minutes' => $validated['break_duration_minutes'] ?? 60,
            'daily_allowance' => $validated['daily_allowance'] ?? 0,
            'color' => $validated['color'] ?? '#3B82F6',
            'is_active' => true,
        ]);

        return back()->with('success', "สร้างกะ {$validated['name']} สำเร็จ");
    }

    /**
     * ลบกะ
     */
    public function destroyShift(WorkShift $shift)
    {
        $store = $this->getStore();

        if ($shift->store_id !== $store->id) {
            abort(403);
        }

        $shift->delete();

        return back()->with('success', 'ลบกะสำเร็จ');
    }

    // ========================================
    // HELPERS
    // ========================================

    /**
     * สร้างรหัสพนักงานอัตโนมัติ
     */
    protected function generateEmployeeId(VendorStore $store): string
    {
        // employee_id เป็น unique ทั้งตาราง → ใส่รหัสร้านด้วย (เดิมร้านที่ slug ขึ้นต้นเหมือนกันได้รหัสชนกัน)
        $prefix = Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $store->store_slug) ?: 'EMP', 0, 3));
        $count = Employee::byStore($store->id)->withTrashed()->count() + 1;

        do {
            $code = $prefix.$store->id.'-'.str_pad((string) $count, 4, '0', STR_PAD_LEFT);
            $count++;
        } while (Employee::withTrashed()->where('employee_id', $code)->exists());

        return $code;
    }

    /**
     * สร้างแผนกเริ่มต้น (ถ้ายังไม่มี)
     */
    protected function getOrCreateDefaultDepartment(VendorStore $store): Department
    {
        // คอลัมน์ code เป็น unique ทั้งตาราง → ผูกรหัสร้านไว้ (เดิมใช้ 'GENERAL' ร่วมกัน ร้านที่สองสร้างไม่ได้)
        return Department::firstOrCreate(
            ['store_id' => $store->id, 'code' => 'S'.$store->id.'-GENERAL'],
            [
                'name' => 'ทั่วไป',
                'description' => 'แผนกทั่วไป',
                'is_active' => true,
            ]
        );
    }

    /**
     * สร้างรหัส (code) ที่ไม่ซ้ำทั้งตาราง โดยขึ้นต้นด้วยรหัสร้าน เช่น S12-SALES
     * (departments / positions / work_shifts มี unique index ที่ code ข้ามทุกร้าน)
     *
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     */
    protected function makeUniqueCode(string $modelClass, VendorStore $store, string $raw, string $fallback): string
    {
        $base = Str::upper(Str::substr(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($raw)) ?: $fallback, 0, 20));
        $prefix = 'S'.$store->id.'-';
        $code = $prefix.$base;
        $n = 2;

        while ($modelClass::withoutGlobalScopes()->where('code', $code)->exists()) {
            $code = $prefix.$base.'-'.$n++;
        }

        return $code;
    }

    /**
     * สร้างตำแหน่งเริ่มต้น (ถ้ายังไม่มี)
     */
    protected function getOrCreateDefaultPosition(VendorStore $store, int $departmentId): Position
    {
        return Position::firstOrCreate(
            ['store_id' => $store->id, 'code' => 'S'.$store->id.'-STAFF'],
            [
                'title' => 'พนักงาน',
                'department_id' => $departmentId,
                'is_active' => true,
            ]
        );
    }
}
