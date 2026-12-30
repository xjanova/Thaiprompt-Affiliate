<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Http\Request;

class MarketplaceController extends Controller
{
    /**
     * Display marketplace products for affiliate marketing
     */
    public function products(Request $request)
    {
        $query = Product::query()
            ->mainRows()
            ->where('is_active', true)
            ->where('is_public_approved', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->with(['category', 'seller', 'images']);

        // Search filter
        if ($request->filled('search') && is_string($request->search)) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%");
            });
        }

        // Category filter
        if ($request->filled('category') && is_numeric($request->category)) {
            $query->where('category_id', $request->category);
        }

        // Price range filter
        if (is_numeric($request->min_price)) {
            $query->where('price', '>=', $request->min_price);
        }

        if (is_numeric($request->max_price)) {
            $query->where('price', '<=', $request->max_price);
        }

        // Commission rate filter
        if (is_numeric($request->min_commission)) {
            $query->where('commission_rate', '>=', $request->min_commission);
        }

        // เรียงลำดับ — รับเฉพาะค่าที่รู้จัก
        // 🐛 เดิมส่ง sort_by/sort_dir จาก URL เข้า orderBy() ตรงๆ:
        //    sort_dir แปลกๆ = InvalidArgumentException (500) · sort_by ชื่อคอลัมน์ที่ไม่มีจริง = SQL error (500)
        $sortBy = is_string($request->get('sort_by')) ? $request->get('sort_by') : 'newest';
        $sortDir = $request->get('sort_dir') === 'asc' ? 'asc' : 'desc';
        if (! in_array($sortBy, ['price_low', 'price_high', 'pv_high', 'commission_high', 'popular', 'newest', 'created_at', 'price', 'name'], true)) {
            $sortBy = 'newest';
        }

        switch ($sortBy) {
            case 'price_low':
                $query->orderBy('price', 'asc');
                break;
            case 'price_high':
                $query->orderBy('price', 'desc');
                break;
            case 'pv_high':
            case 'commission_high':   // ลิงก์เก่า
                $query->orderBy('pv_value', 'desc')->orderBy('id', 'desc');
                break;
            case 'popular':
                $query->orderBy('sales_count', 'desc');
                break;
            case 'newest':
                $query->orderBy('created_at', 'desc');
                break;
            default:
                $query->orderBy($sortBy, $sortDir);
        }

        // Only show products that are in stock
        $query->inStock();

        $products = $query->paginate(12)->withQueryString();

        // Get categories for filter
        $categories = ProductCategory::whereHas('products', function ($q) {
            $q->where('is_active', true)
                ->where('is_public_approved', true)
                ->whereNotNull('published_at')
                ->where('published_at', '<=', now());
        })->get();

        return view('user.marketplace.products', compact('products', 'categories'));
    }
}
