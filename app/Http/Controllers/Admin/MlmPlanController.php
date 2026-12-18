<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmPlan;
use Illuminate\Http\Request;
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
     * แสดงผังสายงานแบบ Classic
     *
     * @return \Illuminate\View\View
     */
    public function genealogy()
    {
        $members = \App\Models\MlmMember::with('user')->orderBy('created_at', 'desc')->limit(100)->get();

        return view('admin.mlm.genealogy.index', compact('members'));
    }

    /**
     * แสดงผังสายงานแบบ Workflow (n8n style)
     * รองรับการลาก nodes และเส้นเชื่อมต่อได้อิสระ
     *
     * @return \Illuminate\View\View
     */
    public function genealogyWorkflow()
    {
        $members = \App\Models\MlmMember::with('user')->orderBy('created_at', 'desc')->limit(100)->get();

        return view('admin.mlm.genealogy.workflow', compact('members'));
    }

    /**
     * แสดงผังสายเลือด (Bloodline) แบบ Classic
     * แสดงเส้นทางจาก root (บริษัท) ลงมาถึงสมาชิกที่เลือก
     *
     * @return \Illuminate\View\View
     */
    public function bloodline()
    {
        $members = \App\Models\MlmMember::with('user')->orderBy('created_at', 'desc')->limit(100)->get();

        return view('admin.mlm.genealogy.bloodline', compact('members'));
    }

    /**
     * แสดงผังสายเลือด (Bloodline) แบบ Workflow (n8n style)
     * แสดงเส้นทางจาก root (บริษัท) ลงมาถึงสมาชิกที่เลือก
     * รองรับการลาก nodes และเส้นเชื่อมต่อได้อิสระ
     *
     * @return \Illuminate\View\View
     */
    public function bloodlineWorkflow()
    {
        $members = \App\Models\MlmMember::with('user')->orderBy('created_at', 'desc')->limit(100)->get();

        return view('admin.mlm.genealogy.bloodline-workflow', compact('members'));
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
