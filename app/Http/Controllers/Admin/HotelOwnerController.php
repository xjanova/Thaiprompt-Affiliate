<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AccountDeletionBlockedException;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\User;
use App\Rules\NotReservedEmailDomain;
use App\Services\AccountDeletionService;
use App\Services\Analytics\HotelAnalytics;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class HotelOwnerController extends Controller
{
    /**
     * แสดงรายการเจ้าของโรงแรมทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = User::where('is_hotel_admin', true)
            ->with(['managedHotel', 'roleModel']); // roleModel ใช้ตรวจสิทธิ์ปุ่มรายแถว

        // ค้นหา
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // กรองตามสถานะ
        if ($request->has('status')) {
            switch ($request->status) {
                case 'active':
                    $query->whereNull('blocked_at');
                    break;
                case 'blocked':
                    $query->whereNotNull('blocked_at');
                    break;
                case 'verified':
                    $query->whereNotNull('email_verified_at');
                    break;
                case 'unverified':
                    $query->whereNull('email_verified_at');
                    break;
            }
        }

        // กรองตามสถานะโรงแรม
        if ($request->has('hotel_status')) {
            $query->whereHas('managedHotel', function ($q) use ($request) {
                if ($request->hotel_status === 'active') {
                    $q->where('is_active', true);
                } elseif ($request->hotel_status === 'inactive') {
                    $q->where('is_active', false);
                }
            });
        }

        // เรียงลำดับ
        // รับเฉพาะคอลัมน์ที่กำหนด — ค่าจาก URL ห้ามต่อเข้า ORDER BY ตรง ๆ
        $sortBy = in_array($request->get('sort_by'), ['created_at', 'name', 'email'], true) ? $request->get('sort_by') : 'created_at';
        $sortOrder = $request->get('sort_order') === 'asc' ? 'asc' : 'desc';

        $query->orderBy($sortBy, $sortOrder);

        $hotelOwners = $query->paginate($request->get('per_page', 20))->withQueryString();

        // เพิ่มสถิติสำหรับแต่ละเจ้าของ
        // เงินที่ลูกค้าจ่ายจริง (ไม่นับใบที่ยังไม่จ่าย ยกเลิก หรือคืนเงิน) ตรงกับหน้าสถิติการจอง
        $paid = $this->paid($hotelOwners->getCollection()->pluck('managed_hotel_id')->filter()->all());
        $hotelOwners->getCollection()->transform(function ($owner) use ($paid) {
            $hotel = $owner->managedHotel;

            if ($hotel) {
                $owner->statistics = [
                    'total_bookings' => $hotel->bookings()->count(),
                    'total_revenue' => $paid[$hotel->id] ?? 0.0,
                    'total_reviews' => $hotel->reviews()->count(),
                    'average_rating' => round($hotel->rating, 2),
                    'total_rooms' => $hotel->roomTypes()->sum('total_rooms'),
                ];
            } else {
                $owner->statistics = null;
            }

            return $owner;
        });

        // คำนวณสถิติรวม
        $stats = [
            'total' => User::where('is_hotel_admin', true)->count(),
            'active' => User::where('is_hotel_admin', true)->whereNull('blocked_at')->count(),
            'blocked' => User::where('is_hotel_admin', true)->whereNotNull('blocked_at')->count(),
            'with_hotel' => User::where('is_hotel_admin', true)->whereNotNull('managed_hotel_id')->count(),
        ];

        return view('admin.hotel-owners.index', compact('hotelOwners', 'stats'));
    }

    /**
     * แสดงรายละเอียดเจ้าของโรงแรม
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function show($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->with(['managedHotel.roomTypes', 'managedHotel.bookings', 'managedHotel.reviews'])
            ->findOrFail($id);

        $hotel = $hotelOwner->managedHotel;

        $statistics = [];
        if ($hotel) {
            $statistics = [
                'total_bookings' => $hotel->bookings()->count(),
                'confirmed_bookings' => $hotel->bookings()->where('status', 'confirmed')->count(),
                'completed_bookings' => $hotel->bookings()->where('status', 'completed')->count(),
                'cancelled_bookings' => $hotel->bookings()->where('status', 'cancelled')->count(),
                'total_revenue' => $this->paid([$hotel->id])[$hotel->id] ?? 0.0,
                'total_reviews' => $hotel->reviews()->count(),
                'approved_reviews' => $hotel->reviews()->where('is_approved', true)->count(),
                'average_rating' => round($hotel->rating, 2),
                'total_rooms' => $hotel->roomTypes()->sum('total_rooms'),
                'active_room_types' => $hotel->roomTypes()->where('is_active', true)->count(),
            ];
        }

        return view('admin.hotel-owners.show', compact('hotelOwner', 'statistics'));
    }

    /**
     * แสดงฟอร์มสร้างเจ้าของโรงแรมใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        // ดึงรายการโรงแรมที่ยังไม่มีเจ้าของ
        $availableHotels = Hotel::whereNull('owner_id')->get();

        return view('admin.hotel-owners.create', compact('availableHotels'));
    }

    /**
     * แสดงฟอร์มแก้ไขเจ้าของโรงแรม
     *
     * @param  int  $id
     * @return \Illuminate\View\View
     */
    public function edit($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->with('managedHotel')
            ->findOrFail($id);

        // 🔒 เจ้าของโรงแรมบางรายเป็นทีมงานด้วย → ใช้กฎบัญชีเดียวกับหน้าจัดการผู้ใช้ (UserPolicy)
        $this->authorize('update', $hotelOwner);

        // ดึงรายการโรงแรมที่ยังไม่มีเจ้าของ หรือเป็นโรงแรมที่เจ้าของคนนี้จัดการอยู่
        $availableHotels = Hotel::where(function ($query) use ($hotelOwner) {
            $query->whereNull('owner_id')
                ->orWhere('owner_id', $hotelOwner->id);
        })->get();

        return view('admin.hotel-owners.edit', compact('hotelOwner', 'availableHotels'));
    }

    /**
     * บันทึกเจ้าของโรงแรมใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'unique:users,email', new NotReservedEmailDomain],
            'phone' => 'nullable|string|max:50',
            'password' => 'required|string|min:8|confirmed',
            'managed_hotel_id' => 'nullable|exists:hotels,id',
        ]);

        $validated['password'] = Hash::make($validated['password']);
        $hotelOwner = User::create($validated);
        // is_hotel_admin อยู่ใน $guarded — ต้อง forceFill ไม่เช่นนั้นบัญชีที่สร้างจะไม่เป็นเจ้าของโรงแรม
        $hotelOwner->forceFill(['is_hotel_admin' => true])->save();

        // อัพเดท hotel owner_id ถ้ามีการกำหนดโรงแรม
        if (isset($validated['managed_hotel_id'])) {
            Hotel::where('id', $validated['managed_hotel_id'])
                ->update(['owner_id' => $hotelOwner->id]);
        }

        return redirect()
            ->route('admin.hotel-owners.index')
            ->with('success', 'สร้างเจ้าของโรงแรมสำเร็จ');
    }

    /**
     * อัพเดทเจ้าของโรงแรม
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, $id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        // 🔒 เจ้าของโรงแรมบางรายเป็นทีมงานด้วย → ใช้กฎบัญชีเดียวกับหน้าจัดการผู้ใช้ (UserPolicy)
        $this->authorize('update', $hotelOwner);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($hotelOwner->id), new NotReservedEmailDomain],
            'phone' => 'nullable|string|max:50',
            'password' => 'nullable|string|min:8|confirmed',
            'managed_hotel_id' => 'nullable|exists:hotels,id',
        ]);

        // เก็บ managed_hotel_id เดิมไว้เปรียบเทียบ
        $oldManagedHotelId = $hotelOwner->managed_hotel_id;

        // hash password ถ้ามีการกรอก
        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $hotelOwner->update($validated);

        // อัพเดท hotel owner_id
        if ($oldManagedHotelId != $validated['managed_hotel_id']) {
            // ลบ owner_id เดิม (ถ้ามี)
            if ($oldManagedHotelId) {
                Hotel::where('id', $oldManagedHotelId)
                    ->update(['owner_id' => null]);
            }

            // เพิ่ม owner_id ใหม่
            if (isset($validated['managed_hotel_id'])) {
                Hotel::where('id', $validated['managed_hotel_id'])
                    ->update(['owner_id' => $hotelOwner->id]);
            }
        }

        return redirect()
            ->route('admin.hotel-owners.index')
            ->with('success', 'อัพเดทเจ้าของโรงแรมสำเร็จ');
    }

    /**
     * Block hotel owner
     */
    public function block($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        // 🔒 เจ้าของโรงแรมบางรายเป็นทีมงานด้วย → ใช้กฎบัญชีเดียวกับหน้าจัดการผู้ใช้ (UserPolicy)
        $this->authorize('update', $hotelOwner);

        if ($hotelOwner->blocked_at) {
            return response()->json([
                'success' => false,
                'message' => 'Hotel owner is already blocked',
            ], 422);
        }

        // กันระงับบัญชีตัวเองหรือบัญชีผู้ดูแลระบบจากหน้านี้
        if ($hotelOwner->id === auth()->id() || $hotelOwner->role === 'admin' || $hotelOwner->is_super_admin) {
            return response()->json([
                'success' => false,
                'message' => 'ระงับบัญชีผู้ดูแลระบบจากหน้านี้ไม่ได้',
            ], 422);
        }

        // blocked_at อยู่ใน $guarded — update() จะไม่บันทึก ต้องใช้ suspend() ของ User
        $hotelOwner->suspend(auth()->user(), 'บล็อกจากหน้าเจ้าของโรงแรม');

        // Also deactivate the managed hotel
        if ($hotelOwner->managedHotel) {
            $hotelOwner->managedHotel->update(['is_active' => false]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Hotel owner blocked successfully',
            'hotel_owner' => $hotelOwner->load('managedHotel'),
        ]);
    }

    /**
     * Unblock hotel owner
     */
    public function unblock($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        // 🔒 เจ้าของโรงแรมบางรายเป็นทีมงานด้วย → ใช้กฎบัญชีเดียวกับหน้าจัดการผู้ใช้ (UserPolicy)
        $this->authorize('update', $hotelOwner);

        if (! $hotelOwner->blocked_at) {
            return response()->json([
                'success' => false,
                'message' => 'Hotel owner is not blocked',
            ], 422);
        }

        $hotelOwner->unsuspend();

        return response()->json([
            'success' => true,
            'message' => 'Hotel owner unblocked successfully',
            'hotel_owner' => $hotelOwner->load('managedHotel'),
        ]);
    }

    /**
     * ลบเจ้าของโรงแรม — ผ่าน AccountDeletionService เหมือน UserController::destroy
     * (ตรวจเงิน/งานค้าง ปกปิดข้อมูลส่วนบุคคล เพิกถอน token และ session ก่อน soft delete)
     *
     * @param  int  $id
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        // 🔒 เจ้าของโรงแรมบางรายเป็นทีมงานด้วย → ใช้กฎบัญชีเดียวกับหน้าจัดการผู้ใช้ (UserPolicy)
        $this->authorize('delete', $hotelOwner);

        // Policy ปล่อย super admin ผ่านทุกอย่าง → กันลบตัวเอง/ลบ super admin ซ้ำที่นี่ (เหมือน UserController::destroy)
        if (auth()->id() === $hotelOwner->id || $hotelOwner->is_super_admin) {
            return back()->with('error', 'ลบบัญชีของตัวเองหรือผู้ดูแลระบบสูงสุดไม่ได้');
        }

        // ตรวจสอบว่ามีโรงแรมที่จัดการอยู่หรือไม่
        if ($hotelOwner->managedHotel) {
            return redirect()
                ->route('admin.hotel-owners.index')
                ->with('error', 'ไม่สามารถลบเจ้าของโรงแรมที่มีโรงแรมในการดูแลได้ กรุณาถอดโรงแรมออกก่อน');
        }

        try {
            $ref = app(AccountDeletionService::class)->delete($hotelOwner, 'admin', auth()->user());
        } catch (AccountDeletionBlockedException $e) {
            $reasons = collect($e->blockers())->pluck('message')->implode(' · ');

            return back()->with('error', 'ยังลบเจ้าของโรงแรมนี้ไม่ได้: '.$reasons.' (หากต้องการหยุดการใช้งานทันที ให้ใช้ "บล็อก")');
        } catch (\Throwable $e) {
            Log::error('Admin delete hotel owner failed', ['user_id' => $hotelOwner->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'ลบเจ้าของโรงแรมไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return redirect()
            ->route('admin.hotel-owners.index')
            ->with('success', 'ลบเจ้าของโรงแรมและปกปิดข้อมูลส่วนบุคคลเรียบร้อย (อ้างอิง '.$ref.')');
    }

    /**
     * Assign hotel to owner
     */
    public function assignHotel(Request $request, $id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        $validated = $request->validate([
            'hotel_id' => 'required|exists:hotels,id',
        ]);

        // Check if hotel is already assigned to another owner
        $existingOwner = User::where('managed_hotel_id', $validated['hotel_id'])
            ->where('id', '!=', $hotelOwner->id)
            ->first();

        if ($existingOwner) {
            return response()->json([
                'success' => false,
                'message' => 'Hotel is already assigned to another owner',
            ], 422);
        }

        $hotelOwner->update(['managed_hotel_id' => $validated['hotel_id']]);

        // Update hotel owner_id
        Hotel::where('id', $validated['hotel_id'])
            ->update(['owner_id' => $hotelOwner->id]);

        return response()->json([
            'success' => true,
            'message' => 'Hotel assigned successfully',
            'hotel_owner' => $hotelOwner->load('managedHotel'),
        ]);
    }

    /**
     * Unassign hotel from owner
     */
    public function unassignHotel($id)
    {
        $hotelOwner = User::where('is_hotel_admin', true)
            ->findOrFail($id);

        if (! $hotelOwner->managed_hotel_id) {
            return response()->json([
                'success' => false,
                'message' => 'Hotel owner does not have an assigned hotel',
            ], 422);
        }

        $hotelId = $hotelOwner->managed_hotel_id;

        $hotelOwner->update(['managed_hotel_id' => null]);

        // Update hotel owner_id
        Hotel::where('id', $hotelId)
            ->update(['owner_id' => null]);

        return response()->json([
            'success' => true,
            'message' => 'Hotel unassigned successfully',
            'hotel_owner' => $hotelOwner,
        ]);
    }

    /**
     * Get statistics for all hotel owners
     */
    public function statistics()
    {
        $totalOwners = User::where('is_hotel_admin', true)->count();
        $activeOwners = User::where('is_hotel_admin', true)
            ->whereNull('blocked_at')
            ->count();
        $blockedOwners = User::where('is_hotel_admin', true)
            ->whereNotNull('blocked_at')
            ->count();

        $ownersWithHotels = User::where('is_hotel_admin', true)
            ->whereNotNull('managed_hotel_id')
            ->count();
        $ownersWithoutHotels = $totalOwners - $ownersWithHotels;

        $totalRevenue = round(array_sum($this->paid(null)), 2);

        $totalBookings = Hotel::join('hotel_bookings', 'hotels.id', '=', 'hotel_bookings.hotel_id')
            ->count();

        return response()->json([
            'success' => true,
            'statistics' => [
                'total_owners' => $totalOwners,
                'active_owners' => $activeOwners,
                'blocked_owners' => $blockedOwners,
                'owners_with_hotels' => $ownersWithHotels,
                'owners_without_hotels' => $ownersWithoutHotels,
                'total_revenue' => $totalRevenue,
                'total_bookings' => $totalBookings,
            ],
        ]);
    }

    /**
     * เงินที่ลูกค้าจ่ายให้แต่ละโรงแรมตั้งแต่เริ่ม
     *
     * @param  array<int, int>|null  $hotelIds
     * @return array<int, float>
     */
    private function paid(?array $hotelIds): array
    {
        return app(HotelAnalytics::class)->byHotel(Carbon::create(2020), now(), $hotelIds)->pluck('guest', 'hotel_id')->all();
    }
}
