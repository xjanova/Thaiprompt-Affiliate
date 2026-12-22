<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * ServiceController - จัดการบริการ (Admin)
 *
 * CRUD สำหรับบริการ
 */
class ServiceController extends Controller
{
    /**
     * แสดงรายการบริการทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = Service::with(['category', 'owner']);

        // ค้นหา
        if ($request->filled('search')) {
            $query->search($request->search);
        }

        // กรองตามหมวดหมู่
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // กรองตามสถานะ
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->active();
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            } elseif ($request->status === 'featured') {
                $query->featured();
            }
        }

        $services = $query->latest()->paginate(15)->withQueryString();
        $categories = ServiceCategory::active()->ordered()->get();

        // จำนวนต่อแท็บสถานะ
        $counts = [
            'all' => Service::count(),
            'active' => Service::active()->count(),
            'inactive' => Service::where('is_active', false)->count(),
            'featured' => Service::featured()->count(),
        ];

        return view('admin.services.index', [
            'counts' => $counts,
            'services' => $services,
            'categories' => $categories,
            'pageTitle' => 'จัดการบริการ',
        ]);
    }

    /**
     * แสดงฟอร์มสร้างบริการใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $categories = ServiceCategory::active()->ordered()->get();

        return view('admin.services.create', [
            'categories' => $categories,
            'pageTitle' => 'สร้างบริการใหม่',
        ]);
    }

    /**
     * บันทึกบริการใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:service_categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'nullable|string|max:255|unique:services,slug',
            'description' => 'nullable|string',
            'base_price' => 'required|numeric|min:0',
            'duration_minutes' => 'required|integer|min:1',
            'images' => 'nullable|array',
            'images.*' => 'string|max:500',
            'options' => 'nullable|array',
            'requires_location' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'min_booking_hours' => 'nullable|integer|min:0',
            'max_bookings_per_day' => 'nullable|integer|min:1',
            'cancellation_hours' => 'nullable|integer|min:0',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            // ช่องค่าธรรมเนียม/PV ในฟอร์ม — เดิมไม่อยู่ในกติกา ค่าที่กรอกจึงถูกทิ้งเงียบ ๆ
            'platform_fee_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'provider_pv_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'cashback_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'vat_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'pv_value' => 'sometimes|required|numeric|min:0|max:99999999',
        ], [], [
            'platform_fee_percentage' => 'ค่าแพลตฟอร์ม', 'provider_pv_percentage' => 'Provider PV', 'cashback_percentage' => 'Cashback',
            'vat_percentage' => 'VAT', 'pv_value' => 'PV Value',
        ]);

        // เจ้าของบริการ (admin)
        $validated['owner_id'] = auth()->id();

        // สร้าง slug อัตโนมัติ (ชื่อภาษาไทยล้วน Str::slug ได้ค่าว่าง จึงต้องมีตัวสำรอง)
        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']) ?: 'service-'.Str::lower(Str::random(8));
        }

        $service = Service::create($validated);

        return redirect()
            ->route('admin.services.index')
            ->with('success', 'สร้างบริการสำเร็จ');
    }

    /**
     * แสดงรายละเอียดบริการ
     *
     * @return \Illuminate\View\View
     */
    public function show(Service $service)
    {
        // ยังไม่มีหน้ารายละเอียดแยก — ใช้หน้าแก้ไขแทน (เดิมล้มด้วย 500 เพราะไม่มี view)
        return redirect()->route('admin.services.edit', $service);
    }

    /**
     * แสดงฟอร์มแก้ไข
     *
     * @return \Illuminate\View\View
     */
    public function edit(Service $service)
    {
        $categories = ServiceCategory::active()->ordered()->get();
        $service->loadCount('bookings');

        return view('admin.services.edit', [
            'service' => $service,
            'categories' => $categories,
            'pageTitle' => 'แก้ไขบริการ: '.$service->name,
        ]);
    }

    /**
     * อัพเดทบริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, Service $service)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:service_categories,id',
            'name' => 'required|string|max:255',
            'slug' => 'required|string|max:255|unique:services,slug,'.$service->id,
            'description' => 'nullable|string',
            'base_price' => 'required|numeric|min:0',
            'duration_minutes' => 'required|integer|min:1',
            'images' => 'nullable|array',
            'images.*' => 'string|max:500',
            'options' => 'nullable|array',
            'requires_location' => 'boolean',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'min_booking_hours' => 'nullable|integer|min:0',
            'max_bookings_per_day' => 'nullable|integer|min:1',
            'cancellation_hours' => 'nullable|integer|min:0',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            // ช่องค่าธรรมเนียม/PV ในฟอร์ม — เดิมไม่อยู่ในกติกา ค่าที่กรอกจึงถูกทิ้งเงียบ ๆ
            'platform_fee_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'provider_pv_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'cashback_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'vat_percentage' => 'sometimes|required|numeric|min:0|max:100',
            'pv_value' => 'sometimes|required|numeric|min:0|max:99999999',
        ], [], [
            'platform_fee_percentage' => 'ค่าแพลตฟอร์ม', 'provider_pv_percentage' => 'Provider PV', 'cashback_percentage' => 'Cashback',
            'vat_percentage' => 'VAT', 'pv_value' => 'PV Value',
        ]);

        $service->update($validated);

        return redirect()
            ->route('admin.services.index')
            ->with('success', 'อัพเดทบริการสำเร็จ');
    }

    /**
     * ลบบริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Service $service)
    {
        // ตรวจสอบว่ามีการจองหรือไม่
        if ($service->bookings()->count() > 0) {
            return redirect()
                ->back()
                ->with('error', 'ไม่สามารถลบบริการได้ เนื่องจากมีการจองแล้ว');
        }

        $service->delete();

        return redirect()
            ->route('admin.services.index')
            ->with('success', 'ลบบริการสำเร็จ');
    }

    /**
     * เปลี่ยนสถานะ active/inactive
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleActive(Service $service)
    {
        $service->is_active = ! $service->is_active;
        $service->save();

        return response()->json([
            'success' => true,
            'is_active' => $service->is_active,
            'message' => $service->is_active ? 'เปิดใช้งานแล้ว' : 'ปิดใช้งานแล้ว',
        ]);
    }

    /**
     * เปลี่ยนสถานะ featured
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function toggleFeatured(Service $service)
    {
        $service->is_featured = ! $service->is_featured;
        $service->save();

        return response()->json([
            'success' => true,
            'is_featured' => $service->is_featured,
            'message' => $service->is_featured ? 'ตั้งเป็นแนะนำแล้ว' : 'ยกเลิกแนะนำแล้ว',
        ]);
    }

    /**
     * คำนวณราคาตัวอย่างตามระยะทาง
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculatePrice(Request $request, Service $service)
    {
        $validated = $request->validate([
            'distance_km' => 'required|numeric|min:0',
        ]);

        $totalPrice = $service->calculateTotalPrice($validated['distance_km']);

        return response()->json([
            'success' => true,
            'base_price' => $service->base_price,
            'distance_km' => $validated['distance_km'],
            'distance_price' => $service->calculateDistancePrice($validated['distance_km']),
            'total_price' => $totalPrice,
        ]);
    }

    /**
     * บล็อกบริการ (Admin)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function blockService(Request $request, Service $service)
    {
        $validated = $request->validate([
            'block_reason' => 'required|string|max:1000',
        ]);

        try {
            // อัปเดตสถานะบล็อก
            $service->update([
                'is_blocked' => true,
                'blocked_at' => now(),
                'blocked_by' => auth()->id(),
                'block_reason' => $validated['block_reason'],
                'is_active' => false, // ปิดการแสดงบริการอัตโนมัติ
            ]);

            // ส่งการแจ้งเตือนให้ผู้ให้บริการ
            if ($service->owner) {
                $service->owner->notify(new \App\Notifications\ServiceBlockedNotification($service));
            }

            // บันทึก Activity Log
            activity()
                ->performedOn($service)
                ->causedBy(auth()->user())
                ->withProperties([
                    'reason' => $validated['block_reason'],
                    'owner_id' => $service->owner_id,
                ])
                ->log('บล็อกบริการ');

            return redirect()->back()->with('success', 'บล็อกบริการเรียบร้อยแล้ว และแจ้งเตือนผู้ให้บริการแล้ว');

        } catch (\Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ปลดบล็อกบริการ (Admin)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function unblockService(Service $service)
    {
        try {
            // อัปเดตสถานะปลดบล็อก
            $service->update([
                'is_blocked' => false,
                'unblocked_at' => now(),
                'unblocked_by' => auth()->id(),
                // หมายเหตุ: ไม่ต้องเปิด is_active อัตโนมัติ ให้ผู้ให้บริการเปิดเอง
            ]);

            // ส่งการแจ้งเตือนให้ผู้ให้บริการ
            if ($service->owner) {
                $service->owner->notify(new \App\Notifications\ServiceUnblockedNotification($service));
            }

            // บันทึก Activity Log
            activity()
                ->performedOn($service)
                ->causedBy(auth()->user())
                ->withProperties([
                    'owner_id' => $service->owner_id,
                ])
                ->log('ปลดบล็อกบริการ');

            return redirect()->back()->with('success', 'ปลดบล็อกบริการเรียบร้อยแล้ว และแจ้งเตือนผู้ให้บริการแล้ว');

        } catch (\Exception $e) {
            return redirect()->back()->with('error', AdminErrorText::from($e));
        }
    }
}
