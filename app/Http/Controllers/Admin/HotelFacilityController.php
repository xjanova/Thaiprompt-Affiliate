<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HotelFacility;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;

class HotelFacilityController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'role:admin']);
    }

    /**
     * Display a listing of the facilities
     */
    public function index()
    {
        $facilities = HotelFacility::ordered()->paginate(50);

        // นับจากทั้งตาราง ไม่ใช่เฉพาะหน้าปัจจุบัน
        $stats = [
            'total' => HotelFacility::count(),
            'active' => HotelFacility::where('is_active', true)->count(),
            'inactive' => HotelFacility::where('is_active', false)->count(),
            'categories' => HotelFacility::distinct()->count('category'),
        ];

        return view('admin.hotels.facilities.index', compact('facilities', 'stats'));
    }

    /**
     * Store a newly created facility
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ]);

        // ฟอร์มเพิ่มไม่มีช่องสถานะ — ค่าเริ่มต้นคือเปิดใช้งาน
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['sort_order'] = $validated['sort_order'] ?? HotelFacility::max('sort_order') + 1;

        try {
            HotelFacility::create($validated);

            return back()->with('success', 'เพิ่มสิ่งอำนวยความสะดวกแล้ว');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Update the specified facility
     */
    public function update(Request $request, $id)
    {
        $facility = HotelFacility::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'icon' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'sort_order' => 'nullable|integer',
        ]);

        // เปลี่ยนสถานะเฉพาะเมื่อส่งช่อง is_active มา (ฟอร์มแก้ไขไม่มีช่องนี้)
        if ($request->has('is_active')) {
            $validated['is_active'] = $request->boolean('is_active');
        }

        try {
            $facility->update($validated);

            return back()->with('success', 'บันทึกสิ่งอำนวยความสะดวกแล้ว');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Remove the specified facility
     */
    public function destroy($id)
    {
        $facility = HotelFacility::findOrFail($id);

        // Check if facility is in use
        if ($facility->hotels()->count() > 0) {
            return back()->with('error', 'ลบไม่ได้ มีโรงแรมใช้สิ่งอำนวยความสะดวกนี้อยู่');
        }

        try {
            $facility->delete();

            return back()->with('success', 'ลบสิ่งอำนวยความสะดวกแล้ว');
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * Reorder facilities
     */
    public function reorder(Request $request)
    {
        $validated = $request->validate([
            'order' => 'required|array',
            'order.*' => 'required|integer|exists:hotel_facilities,id',
        ]);

        try {
            foreach ($validated['order'] as $index => $facilityId) {
                HotelFacility::where('id', $facilityId)->update(['sort_order' => $index + 1]);
            }

            return response()->json(['success' => true, 'message' => 'Facilities reordered successfully']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => AdminErrorText::from($e)], 500);
        }
    }
}
