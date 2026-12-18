<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MlmPlan;
use App\Models\MlmProductPv;
use App\Models\Product;
use Illuminate\Http\Request;

class MlmProductPvController extends Controller
{
    public function index(Request $request)
    {
        // สินค้าที่ถูกลบไปแล้วไม่ต้องแสดง (หน้ารายการอ่าน product->name ตรงๆ)
        $query = MlmProductPv::with(['product', 'plan'])->whereHas('product');

        // Filters
        if ($request->filled('plan_id')) {
            $query->where('mlm_plan_id', $request->plan_id);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('product', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $productPvs = $query->paginate(50);
        $plans = MlmPlan::all();

        return view('admin.mlm.product-pv.index', compact('productPvs', 'plans'));
    }

    public function create()
    {
        $products = Product::whereDoesntHave('mlmProductPv')->get();
        $plans = MlmPlan::active()->get();

        return view('admin.mlm.product-pv.create', compact('products', 'plans'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'mlm_plan_id' => 'required|exists:mlm_plans,id',
            'pv_value' => 'required|numeric|min:0',
            'use_global_rate' => 'boolean',
            'custom_commission_per_pv' => 'nullable|numeric|min:0',
            'show_pv_on_product_page' => 'boolean',
            'show_commission_preview' => 'boolean',
            'pv_description' => 'nullable|string',
            'pv_description_th' => 'nullable|string',
        ]);

        // Check if already exists
        $exists = MlmProductPv::where('product_id', $validated['product_id'])
            ->where('mlm_plan_id', $validated['mlm_plan_id'])
            ->exists();

        if ($exists) {
            return back()
                ->withInput()
                ->with('error', 'PV configuration already exists for this product and plan');
        }

        MlmProductPv::create($validated);

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'Product PV configuration created successfully');
    }

    public function edit(MlmProductPv $productPv)
    {
        $productPv->load('product', 'plan');

        return view('admin.mlm.product-pv.edit', compact('productPv'));
    }

    public function update(Request $request, MlmProductPv $productPv)
    {
        $validated = $request->validate([
            'pv_value' => 'required|numeric|min:0',
            'use_global_rate' => 'boolean',
            'custom_commission_per_pv' => 'nullable|numeric|min:0',
            'show_pv_on_product_page' => 'boolean',
            'show_commission_preview' => 'boolean',
            'pv_description' => 'nullable|string',
            'pv_description_th' => 'nullable|string',
        ]);

        $productPv->update($validated);

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'Product PV configuration updated successfully');
    }

    public function destroy(MlmProductPv $productPv)
    {
        $productPv->delete();

        return redirect()
            ->route('admin.mlm.product-pv.index')
            ->with('success', 'Product PV configuration deleted successfully');
    }
}
