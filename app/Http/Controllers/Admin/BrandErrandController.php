<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\FreshMarketException;
use App\Http\Controllers\Controller;
use App\Models\BrandErrand;
use App\Models\ShopBrand;
use App\Services\BrandErrandService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * หลังบ้าน: รายการฝากซื้อจากสาขาแบรนด์ + ตัดสินงานที่ส่งไม่สำเร็จ
 */
class BrandErrandController extends Controller
{
    public function __construct(private readonly BrandErrandService $errands) {}

    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->query('status'), BrandErrand::STATUS_TEXT) ? (string) $request->query('status') : null;
        $q = trim((string) $request->query('q'));

        return view('admin.brand-errands.index', [
            'errands' => BrandErrand::with('brand', 'branch', 'buyer', 'rider', 'riderJob')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->when($q !== '', fn ($query) => $query->where('order_number', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orderByRaw("CASE WHEN status = 'review' THEN 0 ELSE 1 END")
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'enabled' => $this->errands->enabled(),
            'brands' => ShopBrand::withCount('branches')->orderBy('sort_order')->get(),
            'status' => $status,
            'q' => $q,
            'pageTitle' => 'ฝากซื้อร้านแบรนด์',
        ]);
    }

    /**
     * เปิด/เอาออกทั้งแบรนด์ (เช่น เจ้าของแบรนด์ขอ) — ซ่อนจากแผนที่และสั่งใหม่ไม่ได้ทันที งานที่สั่งไปแล้วทำต่อจนจบ
     */
    public function toggleBrand(Request $request, ShopBrand $brand): RedirectResponse
    {
        $active = (bool) $request->validate(['is_active' => 'required|boolean'])['is_active'];
        $brand->update(['is_active' => $active]);
        Log::info('BrandErrand: brand visibility changed', ['brand' => $brand->slug, 'is_active' => $active, 'admin_id' => $request->user()->id]);

        return back()->with('success', $active ? "เปิด {$brand->name} แล้ว" : "เอา {$brand->name} ออกแล้ว ลูกค้าไม่เห็นและสั่งใหม่ไม่ได้");
    }

    /**
     * แก้เมนูหลักที่ลูกค้ากดเลือกได้ + ลิงก์เว็บของแบรนด์
     */
    public function updateMenu(Request $request, ShopBrand $brand): RedirectResponse
    {
        $data = $request->validate([
            'menu' => 'nullable|string|max:8000',
            'official_url' => ['nullable', 'string', 'max:255', 'url:https'],
        ], [
            'menu.*' => 'ข้อความเมนูยาวเกินไป',
            'official_url.*' => 'ลิงก์ต้องขึ้นต้นด้วย https:// และไม่เกิน 255 ตัวอักษร',
        ]);

        try {
            $items = ShopBrand::parseMenu((string) ($data['menu'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['menu' => $e->getMessage()]);
        }
        $brand->update(['menu_items' => $items, 'official_url' => $data['official_url'] ?? null]);

        return back()->with('success', "บันทึกเมนู {$brand->name} แล้ว ".count($items).' รายการ');
    }

    /** รูปที่ไรเดอร์แนบตอนแจ้งซื้อไม่ได้ (private) */
    public function evidence(BrandErrand $errand)
    {
        $disk = Storage::disk(BrandErrandService::PHOTO_DISK);
        abort_unless($errand->evidence_image && $disk->exists($errand->evidence_image), 404);

        return $disk->response($errand->evidence_image, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function cancel(Request $request, BrandErrand $errand): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:300'], ['reason.*' => 'กรุณาระบุเหตุผล']);

        return $this->run('ยกเลิกและคืนเงินผู้ซื้อเต็มจำนวนแล้ว', fn () => $this->errands->cancelByAdmin($request->user(), $errand, 'แอดมินยกเลิก: '.$data['reason']));
    }

    public function resolve(Request $request, BrandErrand $errand): RedirectResponse
    {
        $data = $request->validate(['decision' => 'required|in:pay_rider,refund', 'note' => 'nullable|string|max:300'], ['decision.*' => 'กรุณาเลือกผลการตัดสิน', 'note.*' => 'หมายเหตุยาวเกินไป']);

        return $this->run('บันทึกผลการตัดสินแล้ว', fn () => $this->errands->resolveReview($errand, $data['decision'], $request->user(), $data['note'] ?? null));
    }

    private function run(string $message, callable $do): RedirectResponse
    {
        try {
            $do();
        } catch (FreshMarketException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $message);
    }
}
