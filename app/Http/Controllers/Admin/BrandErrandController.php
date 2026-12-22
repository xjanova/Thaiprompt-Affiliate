<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\FreshMarketException;
use App\Http\Controllers\Controller;
use App\Models\BrandErrand;
use App\Services\BrandErrandService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'status' => $status,
            'q' => $q,
            'pageTitle' => 'ฝากซื้อร้านแบรนด์',
        ]);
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
