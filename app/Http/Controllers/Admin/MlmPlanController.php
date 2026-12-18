<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmGlobalSetting;
use App\Models\MlmMember;
use App\Models\MlmPlan;
use App\Services\ReferralShareService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class MlmPlanController extends Controller
{
    /**
     * แผน MLM → หน้าตั้งค่า MLM (ระบบใช้แผนเดียวทั้งระบบ ตั้งอัตรา/ชั้นที่นั่นที่เดียว)
     *
     * (2026-12-18) หน้าเดิมบรรยาย Binary · 10 ระดับ · Matching · Placement 4 แบบ ซึ่งไม่ตรงระบบที่ใช้อยู่แล้ว
     */
    public function index()
    {
        return redirect()->route('admin.mlm.settings.index')
            ->with('info', 'ระบบใช้แผนคอมมิชชันเดียวทั้งระบบ — ตั้งอัตราคอม PV และจำนวนชั้นได้ที่หน้านี้');
    }

    /**
     * ผังผู้บริโภค (PV) — มุมมองหลัก (การ์ดสมาชิก ลาก/ซูม/เจาะสายงาน)
     *
     * @return \Illuminate\View\View
     */
    public function genealogy(Request $request)
    {
        return view('admin.mlm.genealogy.index', $this->treePageData($request));
    }

    /**
     * ผังผู้บริโภค (PV) — มุมมองผังงาน (ลากโหนดได้อิสระ แบบ n8n)
     *
     * @return \Illuminate\View\View
     */
    public function genealogyWorkflow(Request $request)
    {
        return view('admin.mlm.genealogy.workflow', $this->treePageData($request));
    }

    /**
     * สายเลือด — เส้นทางจากบนสุดของสายลงมาถึงสมาชิกที่เลือก
     *
     * @return \Illuminate\View\View
     */
    public function bloodline(Request $request)
    {
        return view('admin.mlm.genealogy.bloodline', $this->treePageData($request));
    }

    /**
     * สายเลือดแบบผังงาน — เส้นทางเดียวกับหน้าสายเลือด แต่ลากโหนดได้อิสระ
     *
     * @return \Illuminate\View\View
     */
    public function bloodlineWorkflow(Request $request)
    {
        return view('admin.mlm.genealogy.bloodline-workflow', $this->treePageData($request));
    }

    /**
     * ข้อมูลร่วมของหน้าผังทั้ง 4 มุมมอง (ผังหลัก / ผังงาน / สายเลือด / สายเลือดแบบผังงาน)
     *
     * - รายชื่อในช่องค้นหา = สมาชิกล่าสุด 100 คน (+ คนที่ระบุใน ?member= ถ้าไม่อยู่ในรายชื่อ)
     * - ?member= รับได้ทั้ง id และรหัสสมาชิก (รหัสแบบสั้นที่แอปแสดงก็ได้) — ไม่พบ = แจ้งในหน้า แล้วเปิดคนล่าสุดแทน
     * - binaryEnabled: ตัวเลือก/ป้ายไบนารีแสดงเฉพาะเมื่อเปิดในตั้งค่า MLM
     * - managementUrl: ลิงก์ "ผังผู้บริหาร" (หน้าเฉพาะยังไม่มี → ไปแท็บผังผู้บริหารในแดชบอร์ด)
     */
    private function treePageData(Request $request): array
    {
        $members = MlmMember::with('user')->orderBy('created_at', 'desc')->limit(100)->get();

        // อ่าน ?member= อย่างปลอดภัย (กัน ?member[]=… และค่ายาวผิดปกติ)
        $raw = $request->query('member');
        $wanted = is_string($raw) ? Str::limit(trim($raw), 40, '') : '';

        $focus = null;
        $memberNotFound = null;
        if ($wanted !== '') {
            if (ctype_digit($wanted)) {
                $focus = MlmMember::with('user')->find((int) $wanted);
            }
            if (! $focus) {
                $focus = MlmMember::with('user')
                    ->where('member_code', ReferralShareService::fullMemberCode($wanted))
                    ->first();
            }

            if (! $focus) {
                $memberNotFound = $wanted;
            } elseif (! $members->contains('id', $focus->id)) {
                $members->prepend($focus);
            }
        }

        $memberSearchList = $members->map(fn (MlmMember $m) => [
            'id' => $m->id,
            'code' => $m->member_code,
            'name' => $m->user->name ?? 'ไม่ระบุชื่อ',
            'business' => $m->isBusiness(),
        ])->values()->all();

        return [
            'members' => $members,
            'memberSearchList' => $memberSearchList,
            'focusMemberId' => $focus?->id,
            'memberNotFound' => $memberNotFound,
            'binaryEnabled' => filter_var(MlmGlobalSetting::get('binary_enabled', false), FILTER_VALIDATE_BOOLEAN),
            'managementUrl' => Route::has('admin.mlm.genealogy.management')
                ? route('admin.mlm.genealogy.management')
                : route('admin.mlm.reports.dashboard').'#mg',
        ];
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'name_th' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'description_th' => 'nullable|string',
            'color' => 'nullable|string|max:20',
            'icon' => 'nullable|string|max:50',
            'joining_fee' => 'nullable|numeric|min:0',
            'sort_order' => 'nullable|integer|min:0',
            'requires_joining_fee' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'products' => 'nullable|array',
            'products.*.id' => 'required|exists:products,id',
            'products.*.quantity' => 'required|integer|min:1',
            'products.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'products.*.sort_order' => 'nullable|integer|min:0',
        ]);

        // Generate slug
        $validated['slug'] = Str::slug($validated['name']);

        // Set default type to 'hybrid' (uses global MLM settings)
        $validated['type'] = 'hybrid';

        // Create the plan
        $plan = MlmPlan::create($validated);

        // Attach products if any
        if (! empty($validated['products'])) {
            foreach ($validated['products'] as $product) {
                $plan->products()->attach($product['id'], [
                    'quantity' => $product['quantity'],
                    'discount_percentage' => $product['discount_percentage'] ?? 0,
                    'sort_order' => $product['sort_order'] ?? 0,
                ]);
            }
        }

        // If this is set as default, unset other defaults
        if ($plan->is_default) {
            MlmPlan::where('id', '!=', $plan->id)->update(['is_default' => false]);
        }

        return redirect()
            ->route('admin.mlm.plans.index')
            ->with('success', 'MLM Package created successfully');
    }

    // Note: Edit และ Update ถูกลบออก เพราะแผน MLM หลักไม่ควรแก้ไขผ่าน UI
    // หากต้องการแก้ไข ให้แก้ผ่าน Seeder หรือ Database โดยตรง

    public function destroy(MlmPlan $plan)
    {
        if ($plan->members()->count() > 0) {
            return back()->with('error', 'Cannot delete plan with existing members');
        }

        $plan->delete();

        return redirect()
            ->route('admin.mlm.plans.index')
            ->with('success', 'MLM Plan deleted successfully');
    }

    public function toggleStatus(MlmPlan $plan)
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return response()->json([
            'success' => true,
            'is_active' => $plan->is_active,
        ]);
    }

    public function setDefault(MlmPlan $plan)
    {
        MlmPlan::where('is_default', true)->update(['is_default' => false]);
        $plan->update(['is_default' => true]);

        return redirect()
            ->route('admin.mlm.plans.index')
            ->with('success', 'Default plan updated');
    }
}
