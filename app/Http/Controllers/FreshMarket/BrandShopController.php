<?php

namespace App\Http\Controllers\FreshMarket;

use App\Http\Controllers\Controller;
use App\Models\ShopBrand;
use App\Models\ShopBrandBranch;
use App\Services\DeliveryFeeCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * หน้า "ร้านใกล้คุณ" — แสดงตำแหน่งสาขา (การสั่งอยู่ที่ BrandErrandController เปิดด้วย rider.errand_enabled)
 */
class BrandShopController extends Controller
{
    /** จำนวนสาขาสูงสุดต่อครั้ง */
    private const LIMIT = 30;

    /** รัศมีที่ค้นหา (กม.) — ขยายทีละขั้นจนเจอสาขา */
    private const RADIUS_STEPS_KM = [10, 50, 200];

    /**
     * ลิงก์กลาง (เมนู) → แบรนด์แรกที่เปิดอยู่
     */
    public function index(): RedirectResponse
    {
        $first = ShopBrand::where('is_active', true)->orderBy('sort_order')->value('slug');

        return $first ? redirect()->route('taladsod.brands.show', $first) : redirect()->route('taladsod.home');
    }

    /**
     * หน้าแผนที่สาขาของแบรนด์ — แบรนด์ที่ถูกเอาออกแล้ว (ลิงก์/แบนเนอร์เก่า) พาไปแบรนด์อื่น
     */
    public function show(string $slug)
    {
        $brands = ShopBrand::where('is_active', true)->orderBy('sort_order')->get();
        $brand = $brands->firstWhere('slug', $slug);
        if (! $brand) {
            abort_unless(ShopBrand::where('slug', $slug)->exists(), 404);

            return $this->index();
        }

        $provinces = $brand->branches()
            ->where('is_active', true)
            ->whereNotNull('province')
            ->selectRaw('province, COUNT(*) as total')
            ->groupBy('province')
            ->orderBy('province')
            ->pluck('total', 'province');

        $errandEnabled = app(\App\Services\BrandErrandService::class)->enabled();

        return view('taladsod.brand', compact('brands', 'brand', 'provinces', 'errandEnabled'));
    }

    /**
     * สาขาใกล้พิกัด (lat, lng) หรือสาขาในจังหวัด (province) — พิกัดผู้ใช้ใช้คำนวณเท่านั้น ไม่บันทึก
     */
    public function branches(Request $request, string $slug): JsonResponse
    {
        $input = $request->validate([
            'lat' => 'required_without:province|nullable|numeric|between:-90,90',
            'lng' => 'required_without:province|nullable|numeric|between:-180,180',
            'province' => 'nullable|string|max:80',
        ], [
            'lat.*' => 'กรุณาแชร์ตำแหน่งหรือเลือกจังหวัด',
            'lng.*' => 'กรุณาแชร์ตำแหน่งหรือเลือกจังหวัด',
            'province.*' => 'จังหวัดไม่ถูกต้อง',
        ]);

        $brand = ShopBrand::where('is_active', true)->where('slug', $slug)->firstOrFail();

        $rows = ! empty($input['province'])
            ? $brand->branches()->where('is_active', true)->where('province', $input['province'])
                ->orderBy('district')->orderBy('id')->limit(200)->get()
                ->map(fn (ShopBrandBranch $b) => $this->present($brand, $b, null))
            : $this->nearest($brand, (float) $input['lat'], (float) $input['lng']);

        return response()->json(['success' => true, 'data' => ['branches' => $rows->values()], 'message' => 'ดึงข้อมูลสาขาสำเร็จ']);
    }

    /**
     * สาขาใกล้สุดเรียงตามระยะเส้นตรง
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function nearest(ShopBrand $brand, float $lat, float $lng)
    {
        $found = collect();

        foreach (self::RADIUS_STEPS_KM as $km) {
            $dLat = $km / 111.0;
            $dLng = $dLat / max(0.1, cos(deg2rad($lat)));

            $found = $brand->branches()
                ->where('is_active', true)
                ->whereBetween('latitude', [$lat - $dLat, $lat + $dLat])
                ->whereBetween('longitude', [$lng - $dLng, $lng + $dLng])
                ->get()
                ->map(fn (ShopBrandBranch $b) => $this->present($brand, $b, DeliveryFeeCalculator::haversineKm($lat, $lng, $b->latitude, $b->longitude)))
                ->filter(fn (array $b) => $b['distance_km'] <= $km);

            if ($found->isNotEmpty()) {
                break;
            }
        }

        return $found->sortBy('distance_km')->take(self::LIMIT);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ShopBrand $brand, ShopBrandBranch $branch, ?float $distanceKm): array
    {
        return [
            'id' => $branch->id,
            'name' => trim($brand->name.' '.($branch->label ?: ($branch->landmark ?: $branch->district))),
            'area' => implode(' · ', array_filter([$branch->district, $branch->province])),
            'hours' => $branch->hours_text,
            'lat' => $branch->latitude,
            'lng' => $branch->longitude,
            'distance_km' => $distanceKm === null ? null : round($distanceKm, 2),
        ];
    }
}
