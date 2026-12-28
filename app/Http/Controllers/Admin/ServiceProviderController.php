<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ServiceProviderController - จัดการผู้ให้บริการ (Admin)
 *
 * ดู, อนุมัติ, ปฏิเสธ, ระงับผู้ให้บริการ
 */
class ServiceProviderController extends Controller
{
    /**
     * แสดงรายการผู้ให้บริการทั้งหมด
     *
     * @return \Illuminate\View\View
     */
    public function index(Request $request)
    {
        $query = ServiceProvider::with(['user', 'categories']);

        // กรองตามสถานะการยืนยัน
        if ($request->filled('status')) {
            $query->where('verification_status', $request->status);
        }

        // กรองตามสถานะการใช้งาน
        if ($request->filled('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        // ค้นหา
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', "%{$request->search}%")
                    ->orWhere('email', 'like', "%{$request->search}%")
                    ->orWhere('phone', 'like', "%{$request->search}%")
                    ->orWhereHas('user', function ($q) use ($request) {
                        $q->where('name', 'like', "%{$request->search}%")
                            ->orWhere('email', 'like', "%{$request->search}%");
                    });
            });
        }

        $providers = $query->latest()->paginate(20)->withQueryString();

        // สถิติ
        $stats = [
            'total' => ServiceProvider::count(),
            'pending' => ServiceProvider::where('verification_status', 'pending')->count(),
            'approved' => ServiceProvider::where('verification_status', 'approved')->count(),
            'rejected' => ServiceProvider::where('verification_status', 'rejected')->count(),
            'active' => ServiceProvider::where('is_active', true)->count(),
            'inactive' => ServiceProvider::where('is_active', false)->count(),
        ];

        return view('admin.service-providers.index', [
            'providers' => $providers,
            'stats' => $stats,
            'pageTitle' => 'จัดการผู้ให้บริการ',
        ]);
    }

    /**
     * แสดงฟอร์มสร้างผู้ให้บริการใหม่
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('admin.service-providers.create', [
            'pageTitle' => 'เพิ่มผู้ให้บริการใหม่',
        ]);
    }

    /**
     * บันทึกผู้ให้บริการใหม่
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id', Rule::unique('service_providers', 'user_id')->withoutTrashed()],
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'required|string|max:20',
            'description' => 'nullable|string',
            'id_card_number' => 'nullable|string|max:20',
        ]);

        // แอดมินเพิ่มให้ = เจ้าตัวเป็นเจ้าของบัญชีเอง เหมือนตอนสมัครเอง (owner_id บังคับกรอกในตาราง)
        $validated['owner_id'] = $validated['user_id'];
        $validated['verification_status'] = 'approved';
        $validated['is_active'] = true;

        ServiceProvider::create($validated);

        return redirect()
            ->route('admin.service-providers.index')
            ->with('success', 'เพิ่มผู้ให้บริการสำเร็จ');
    }

    /**
     * แสดงรายละเอียดผู้ให้บริการ
     *
     * @return \Illuminate\View\View
     */
    public function show(ServiceProvider $serviceProvider)
    {
        $serviceProvider->load([
            'user',
            'bookings' => fn ($q) => $q->latest()->limit(10),
        ]);

        return view('admin.service-providers.show', [
            'provider' => $serviceProvider,
            'pageTitle' => 'รายละเอียดผู้ให้บริการ: '.$serviceProvider->name,
        ]);
    }

    /**
     * แสดงฟอร์มแก้ไขผู้ให้บริการ
     *
     * @return \Illuminate\View\View
     */
    public function edit(ServiceProvider $serviceProvider)
    {
        return view('admin.service-providers.edit', [
            'provider' => $serviceProvider,
            'pageTitle' => 'แก้ไขผู้ให้บริการ: '.$serviceProvider->name,
        ]);
    }

    /**
     * อัพเดทผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Request $request, ServiceProvider $serviceProvider)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'required|string|max:20',
            'description' => 'nullable|string',
        ]);

        $serviceProvider->update($validated);

        return redirect()
            ->route('admin.service-providers.index')
            ->with('success', 'อัพเดทผู้ให้บริการสำเร็จ');
    }

    /**
     * ลบผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(ServiceProvider $serviceProvider)
    {
        $serviceProvider->delete();

        return redirect()
            ->route('admin.service-providers.index')
            ->with('success', 'ลบผู้ให้บริการสำเร็จ');
    }

    /**
     * อนุมัติผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function verify(Request $request, ServiceProvider $serviceProvider)
    {
        $serviceProvider->update([
            'verification_status' => 'approved',
            'verified_at' => now(),
            'rejection_reason' => null,
            'is_active' => true,
        ]);

        $this->notifyProvider(
            $serviceProvider,
            'service_provider_approved',
            '🎉 อนุมัติบัญชีช่างแล้ว',
            'เปิดแอปแล้วกด "เปิดรับงาน" เพื่อเริ่มรับงานบริการได้เลย'
        );

        return redirect()
            ->back()
            ->with('success', 'อนุมัติผู้ให้บริการสำเร็จ');
    }

    /**
     * ปฏิเสธผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function reject(Request $request, ServiceProvider $serviceProvider)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $serviceProvider->update([
            'verification_status' => 'rejected',
            'rejection_reason' => $validated['reason'],
        ]);

        $this->notifyProvider(
            $serviceProvider,
            'service_provider_rejected',
            'ใบสมัครช่างยังไม่ผ่าน',
            'เหตุผล: '.$validated['reason']
        );

        return redirect()
            ->back()
            ->with('success', 'ปฏิเสธผู้ให้บริการสำเร็จ');
    }

    /**
     * แจ้งผลการสมัครถึงช่าง (กล่องแจ้งเตือนแอป + push) — ส่งไม่ออกต้องไม่ทำให้การอนุมัติล้ม
     */
    private function notifyProvider(ServiceProvider $provider, string $type, string $title, string $message): void
    {
        try {
            if ($provider->user) {
                app(\App\Services\NotificationService::class)->create(
                    $provider->user,
                    $type,
                    $title,
                    $message,
                    ['provider_id' => $provider->id, 'channel' => 'important'],
                    null,
                    'ดูสถานะ',
                    'high'
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Provider approval notify failed', ['provider_id' => $provider->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * เปิด/ปิดการใช้งานผู้ให้บริการ
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function toggleActive(ServiceProvider $serviceProvider)
    {
        $serviceProvider->update([
            'is_active' => ! $serviceProvider->is_active,
        ]);

        $status = $serviceProvider->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน';

        return redirect()
            ->back()
            ->with('success', "{$status}ผู้ให้บริการสำเร็จ");
    }
}
