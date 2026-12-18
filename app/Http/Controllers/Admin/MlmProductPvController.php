<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmGlobalSetting;
use App\Models\MlmPlan;
use App\Models\MlmProductPv;
use App\Models\Product;
use App\Services\MlmPvService;
use Illuminate\Http\Request;

class MlmProductPvController extends Controller
{
    protected $pvService;

    public function __construct()
    {
        $this->pvService = new MlmPvService;
    }

    /**
     * รายการ PV สินค้า — ระบบใช้แผนเดียว จึงไม่มีตัวกรองแผนแล้ว
     */
    public function index(Request $request)
    {
        $query = MlmProductPv::with(['product:id,name,sku,price', 'product.images'])->latest('id');

        // ใช้ filled() — เดิม has() ทำให้กดค้นหาด้วยช่องว่างแล้วได้ where = null → ไม่เจออะไรเลย
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            $query->whereHas('product', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $productPvs = $query->paginate(50)->withQueryString();

        // สถิติทั้งตาราง (เดิมนับเฉพาะหน้าที่แสดงอยู่)
        $stats = [
            'total' => MlmProductPv::count(),
            'avg_pv' => (float) MlmProductPv::avg('pv_value'),
            'global' => MlmProductPv::where('use_global_rate', true)->count(),
            'custom' => MlmProductPv::where('use_global_rate', false)->count(),
        ];

        return view('admin.mlm.product-pv.index', [
            'productPvs' => $productPvs,
            'stats' => $stats,
            'globalRate' => (float) MlmGlobalSetting::get('commission_per_pv', 1),
        ]);
    }

    /**
     * ฟอร์มกำหนด PV — ค้นหาสินค้าที่ยังไม่ได้กำหนด (?q=) แทนการโหลดสินค้าทั้งร้านใส่ dropdown
     */
    public function create(Request $request)
    {
        $q = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->whereDoesntHave('mlmProductPv')
            ->when($q !== '', function ($query) use ($q) {
                $query->where(function ($w) use ($q) {
                    $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%");
                    if (ctype_digit($q)) {
                        $w->orWhere('id', (int) $q);
                    }
                });
            })
            ->latest('id')
            ->limit(30)
            ->get(['id', 'name', 'sku', 'price']);

        return view('admin.mlm.product-pv.create', [
            'products' => $products,
            'q' => $q,
            'selected' => $request->old('product_id') ? Product::find((int) $request->old('product_id'), ['id', 'name', 'sku', 'price']) : null,
            'globalRate' => (float) MlmGlobalSetting::get('commission_per_pv', 1),
            'hasPlan' => $this->planId() !== null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules() + [
            'product_id' => 'required|exists:products,id',
        ], $this->messages() + [
            'product_id.required' => 'เลือกสินค้าก่อน',
            'product_id.exists' => 'ไม่พบสินค้านี้',
        ]);

        $planId = $this->planId();
        if ($planId === null) {
            return back()->withInput()->with('error', 'ยังไม่มีแผนคอมมิชชันในระบบ — ตั้งค่า MLM ก่อน');
        }

        // สินค้าหนึ่งชิ้นมี PV ได้แถวเดียว (ระบบแผนเดียว) — มีแล้วให้ไปแก้แถวเดิม
        $existing = MlmProductPv::where('product_id', $validated['product_id'])->first();
        if ($existing) {
            return redirect()
                ->route('admin.mlm.product-pv.edit', $existing)
                ->with('error', 'สินค้านี้กำหนด PV ไว้แล้ว — แก้ไขที่แถวเดิมได้เลย');
        }

        MlmProductPv::create($this->payload($request, $validated) + [
            'product_id' => (int) $validated['product_id'],
            'mlm_plan_id' => $planId,
        ]);

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'กำหนด PV สินค้าแล้ว');
    }

    public function edit(MlmProductPv $productPv)
    {
        $productPv->load('product:id,name,sku,price');

        return view('admin.mlm.product-pv.edit', [
            'productPv' => $productPv,
            'globalRate' => (float) MlmGlobalSetting::get('commission_per_pv', 1),
        ]);
    }

    public function update(Request $request, MlmProductPv $productPv)
    {
        $validated = $request->validate($this->rules(), $this->messages());

        $productPv->update($this->payload($request, $validated));

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'บันทึก PV สินค้าแล้ว');
    }

    public function destroy(MlmProductPv $productPv)
    {
        $productPv->delete();

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'ลบการกำหนด PV แล้ว — สินค้านี้จะใช้ PV จากข้อมูลสินค้าแทน');
    }

    /**
     * กติกาตรวจฟอร์ม (ใช้ทั้งเพิ่มและแก้)
     */
    private function rules(): array
    {
        return [
            'pv_value' => 'required|numeric|min:0|max:100000000',
            'use_global_rate' => 'nullable|boolean',
            'custom_commission_per_pv' => 'nullable|required_if:use_global_rate,0|numeric|min:0|max:100000',
            'show_pv_on_product_page' => 'nullable|boolean',
            'show_commission_preview' => 'nullable|boolean',
            'pv_description' => 'nullable|string|max:2000',
            'pv_description_th' => 'nullable|string|max:2000',
        ];
    }

    private function messages(): array
    {
        return [
            'pv_value.required' => 'กรอกค่า PV',
            'pv_value.numeric' => 'ค่า PV ต้องเป็นตัวเลข',
            'pv_value.min' => 'ค่า PV ต้องไม่ติดลบ',
            'custom_commission_per_pv.required_if' => 'ไม่ใช้อัตรากลาง ต้องกรอกคอมต่อ PV ของสินค้านี้',
            'custom_commission_per_pv.numeric' => 'คอมต่อ PV ต้องเป็นตัวเลข',
            'custom_commission_per_pv.min' => 'คอมต่อ PV ต้องไม่ติดลบ',
        ];
    }

    /**
     * ค่าที่บันทึก — ช่องติ๊กใช้ boolean() (ฟอร์มส่ง hidden 0 มาด้วย) ติ๊กออกแล้วต้องบันทึกเป็น false จริง
     * (เดิมช่องที่ไม่ได้ติ๊กไม่ถูกส่ง → ค่าเดิมค้างอยู่)
     */
    private function payload(Request $request, array $validated): array
    {
        $useGlobal = $request->boolean('use_global_rate');

        return [
            'pv_value' => (float) $validated['pv_value'],
            'use_global_rate' => $useGlobal,
            'custom_commission_per_pv' => $useGlobal ? null : (float) ($validated['custom_commission_per_pv'] ?? 0),
            'show_pv_on_product_page' => $request->boolean('show_pv_on_product_page'),
            'show_commission_preview' => $request->boolean('show_commission_preview'),
            'pv_description' => $validated['pv_description'] ?? null,
            'pv_description_th' => $validated['pv_description_th'] ?? null,
        ];
    }

    /**
     * แผนที่ใช้เก็บแถว PV — ลำดับเดียวกับฝั่งผู้ขาย (Seller\ProductController)
     */
    private function planId(): ?int
    {
        $id = (int) MlmGlobalSetting::get('default_mlm_plan_id', 0)
            ?: (int) MlmPlan::where('is_default', true)->value('id')
            ?: (int) MlmPlan::where('is_active', true)->value('id');

        return $id > 0 ? $id : null;
    }

    public function preview(Product $product, Request $request)
    {
        $planId = $request->get('plan_id');
        $quantity = $request->get('quantity', 1);

        $plan = MlmPlan::findOrFail($planId);

        $preview = $this->pvService->calculateProductCommissionPreview($product, $plan, $quantity);

        return response()->json([
            'success' => true,
            'preview' => $preview,
        ]);
    }

    public function bulkCreate(Request $request)
    {
        $validated = $request->validate([
            'mlm_plan_id' => 'required|exists:mlm_plans,id',
            'product_ids' => 'required|array',
            'product_ids.*' => 'exists:products,id',
            'use_price_as_pv' => 'boolean',
            'pv_multiplier' => 'nullable|numeric|min:0',
        ]);

        $plan = MlmPlan::findOrFail($validated['mlm_plan_id']);
        $count = 0;

        foreach ($validated['product_ids'] as $productId) {
            $product = Product::find($productId);

            // Skip if already configured
            if (MlmProductPv::where('product_id', $productId)->where('mlm_plan_id', $plan->id)->exists()) {
                continue;
            }

            $pvValue = $validated['use_price_as_pv']
                ? $product->price * ($validated['pv_multiplier'] ?? 1)
                : 0;

            MlmProductPv::create([
                'product_id' => $productId,
                'mlm_plan_id' => $plan->id,
                'pv_value' => $pvValue,
                'use_global_rate' => true,
                'show_pv_on_product_page' => true,
                'show_commission_preview' => true,
            ]);

            $count++;
        }

        return response()->json([
            'success' => true,
            'message' => "{$count} products configured",
            'count' => $count,
        ]);
    }

    public function bulkUpdate(Request $request)
    {
        $validated = $request->validate([
            'product_pv_ids' => 'required|array',
            'product_pv_ids.*' => 'exists:mlm_product_pv,id',
            'action' => 'required|in:toggle_display,update_multiplier,delete',
            'multiplier' => 'nullable|numeric|min:0',
        ]);

        $productPvs = MlmProductPv::whereIn('id', $validated['product_pv_ids'])->get();

        foreach ($productPvs as $productPv) {
            switch ($validated['action']) {
                case 'toggle_display':
                    $productPv->update([
                        'show_pv_on_product_page' => ! $productPv->show_pv_on_product_page,
                    ]);
                    break;

                case 'update_multiplier':
                    if (isset($validated['multiplier'])) {
                        $productPv->update([
                            'pv_value' => $productPv->product->price * $validated['multiplier'],
                        ]);
                    }
                    break;

                case 'delete':
                    $productPv->delete();
                    break;
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Bulk action completed',
        ]);
    }
}
