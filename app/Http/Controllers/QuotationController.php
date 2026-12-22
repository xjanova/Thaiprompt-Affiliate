<?php

namespace App\Http\Controllers;

use App\Exceptions\ShopException;
use App\Models\SoftwareProduct;
use App\Models\SoftwareQuotation;
use App\Models\User;
use App\Notifications\NewQuotationNotification;
use App\Services\Ekyc\EkycGate;
use App\Services\QuotationCalculatorService;
use App\Services\Shop\QuotationOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class QuotationController extends Controller
{
    protected QuotationCalculatorService $calculatorService;

    public function __construct(QuotationCalculatorService $calculatorService)
    {
        $this->calculatorService = $calculatorService;
    }

    /**
     * Display user's quotations
     */
    public function index()
    {
        $quotations = SoftwareQuotation::where('user_id', Auth::id())
            ->with('softwareProduct')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('quotations.index', compact('quotations'));
    }

    /**
     * Store a newly created quotation
     */
    public function store(Request $request, SoftwareProduct $product)
    {
        $validated = $request->validate([
            'selections' => 'required|array',
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'nullable|string|max:20',
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string',
            'tax_id' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
        ]);

        $customerInfo = [
            'name' => $validated['customer_name'],
            'email' => $validated['customer_email'],
            'phone' => $validated['customer_phone'] ?? null,
            'company_name' => $validated['company_name'] ?? null,
            'company_address' => $validated['company_address'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
        ];

        $quotation = $this->calculatorService->createQuotation(
            Auth::id(),
            $product,
            $validated['selections'],
            $customerInfo,
            // 🔒 ภาษีและส่วนลดเป็นของแอดมินเท่านั้น (แก้ได้ในหน้าจัดการใบเสนอราคา) — เดิมรับจากคำขอของลูกค้า
            //    ลูกค้าส่ง discount_percentage=100 เองแล้วยอมรับเองได้ = ซื้อซอฟต์แวร์ราคา 0 บาท
            notes: $validated['notes'] ?? null
        );

        // Update status to pending
        $quotation->status = 'pending';
        $quotation->save();

        // Notify admins
        $admins = User::whereIn('role', ['admin', 'super_admin'])->get();
        Notification::send($admins, new NewQuotationNotification($quotation));

        return redirect()
            ->route('quotations.show', $quotation)
            ->with('success', 'สร้างใบเสนอราคาเรียบร้อยแล้ว กรุณารอการติดต่อจากเจ้าหน้าที่');
    }

    /**
     * Display the specified quotation
     */
    public function show(SoftwareQuotation $quotation, QuotationOrderService $orders)
    {
        // Check authorization
        if ($quotation->user_id !== Auth::id() && ! Auth::user()->is_admin) {
            abort(403);
        }

        $quotation->load(['softwareProduct', 'items.selectedOptions', 'order', 'installmentPlan']);

        // วิธีจ่ายของปุ่มสั่งซื้อ — เฉพาะเจ้าของใบที่ยอมรับแล้วและยังไม่ได้สั่ง
        $canConvert = $quotation->user_id === Auth::id()
            && $quotation->status === 'accepted'
            && ! $quotation->order_id;
        $paymentOptions = $canConvert
            ? $orders->paymentOptions(Auth::user(), (float) $quotation->total_amount)
            : [];

        return view('quotations.show', compact('quotation', 'canConvert', 'paymentOptions'));
    }

    /**
     * Accept quotation
     */
    public function accept(SoftwareQuotation $quotation)
    {
        // Check authorization
        if ($quotation->user_id !== Auth::id()) {
            abort(403);
        }

        if (! $quotation->canBeAccepted()) {
            return back()->with('error', 'ไม่สามารถยอมรับใบเสนอราคานี้ได้');
        }

        $quotation->markAsAccepted();

        return redirect()
            ->route('quotations.show', $quotation)
            ->with('success', 'ยอมรับใบเสนอราคาเรียบร้อยแล้ว คุณสามารถดำเนินการสั่งซื้อได้');
    }

    /**
     * Reject quotation
     */
    public function reject(Request $request, SoftwareQuotation $quotation)
    {
        // Check authorization
        if ($quotation->user_id !== Auth::id()) {
            abort(403);
        }

        $quotation->markAsRejected();

        return redirect()
            ->route('quotations.index')
            ->with('success', 'ปฏิเสธใบเสนอราคาเรียบร้อยแล้ว');
    }

    /**
     * แปลงใบเสนอราคาที่ยอมรับแล้วเป็นคำสั่งซื้อ แล้วพาไปหน้าชำระเงิน
     *
     * กติกาและการสร้างออเดอร์อยู่ใน QuotationOrderService (กติกาเดียวกับหน้าร้าน: จ่ายก่อนเสมอ ใบเดียวได้ออเดอร์เดียว)
     */
    public function convertToOrder(Request $request, SoftwareQuotation $quotation, QuotationOrderService $orders)
    {
        // เฉพาะเจ้าของใบเสนอราคา
        if ($quotation->user_id !== Auth::id()) {
            abort(403);
        }

        // แปลงไปแล้ว → พาไปออเดอร์เดิม (ต้องตรวจก่อนสถานะ เพราะแปลงแล้วสถานะเป็น converted ไม่ใช่ accepted)
        if ($quotation->order_id) {
            return $this->redirectToExistingOrder((int) $quotation->order_id);
        }

        if ($quotation->status !== 'accepted') {
            return back()->with('error', 'กรุณายอมรับใบเสนอราคาก่อนสั่งซื้อ');
        }

        // 🪪 ผู้ซื้อต้องยืนยันตัวตน (AI eKYC ในแอป) ก่อนสั่งซื้อ — ด่านเดียวกับ ShopCheckoutService::checkout (2026-10-13)
        if (EkycGate::buyerBlocked(Auth::user())) {
            return back()->with('error', EkycGate::buyerWebMessage())->with(EkycGate::FLASH_KEY, true);
        }

        $method = $request->input('payment_method');

        try {
            $order = $orders->convert(Auth::user(), $quotation, is_string($method) ? $method : null);
        } catch (ShopException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Quotation conversion failed', ['quotation_id' => $quotation->id, 'exception' => $e]);

            return back()->with('error', 'สร้างคำสั่งซื้อไม่สำเร็จ กรุณาลองใหม่อีกครั้ง หากยังไม่ได้กรุณาติดต่อเจ้าหน้าที่');
        }

        // กดพร้อมกันสองครั้ง: คำขอที่สองได้ออเดอร์เดิมกลับมา
        if (! $order->wasRecentlyCreated) {
            return $this->redirectToExistingOrder((int) $order->id);
        }

        return redirect()
            ->route('checkout.payment', $order->id)
            ->with('success', 'สร้างคำสั่งซื้อเรียบร้อยแล้ว กรุณาดำเนินการชำระเงิน');
    }

    /**
     * ใบเสนอราคาที่แปลงไปแล้ว → หน้าออเดอร์เดิม (มีปุ่มชำระเงินต่อถ้ายังไม่จ่าย)
     */
    private function redirectToExistingOrder(int $orderId)
    {
        return redirect()
            ->route('orders.show', $orderId)
            ->with('info', 'ใบเสนอราคานี้ถูกแปลงเป็นคำสั่งซื้อแล้ว');
    }
}
