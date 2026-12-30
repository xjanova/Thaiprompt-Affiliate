<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ProductReview;
use App\Services\TrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Display user's orders
     */
    public function index(Request $request)
    {
        // รับเฉพาะข้อความ — ?status[]=x (อาร์เรย์) ไม่ควรหลุดเข้า where()
        $status = is_string($request->get('status')) ? $request->get('status') : null;

        $query = Order::with(['items.product'])
            ->where('user_id', auth()->id())
            ->latest();

        if ($status) {
            $query->where('status', $status);
        }

        $orders = $query->paginate(15);

        $statusCounts = [
            'all' => Order::where('user_id', auth()->id())->count(),
            'pending' => Order::where('user_id', auth()->id())->pending()->count(),
            'processing' => Order::where('user_id', auth()->id())->processing()->count(),
            'shipped' => Order::where('user_id', auth()->id())->shipped()->count(),
            'completed' => Order::where('user_id', auth()->id())->completed()->count(),
        ];

        return view('shop.orders.index', compact('orders', 'statusCounts'));
    }

    /**
     * Show order details
     */
    public function show($id)
    {
        $order = Order::with([
            'items.product',
            'items.reviews',
            'shippingAddress',
            'shippingProviderRelation',
            'trackingHistory',
        ])
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        // ✅ AJAX polling จากหน้า payment-processing ต้อง return JSON
        // เพื่อให้ JavaScript ตรวจสอบ payment_status ได้
        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'order' => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => $order->status,
                    'payment_status' => $order->payment_status,
                    'payment_method' => $order->payment_method,
                    'total' => $order->total,
                    'paid_at' => $order->paid_at?->toIso8601String(),
                ],
            ]);
        }

        return view('shop.orders.show', compact('order'));
    }

    /**
     * ยกเลิกคำสั่งซื้อ
     *
     * - pending: ยกเลิก + คืน stock
     * - paid/processing: ยกเลิก + คืน stock + คืนเงิน + clawback commission
     */
    public function cancel(Request $request, $id)
    {
        $order = Order::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if (! $order->canBeCancelled()) {
            return back()->with('error', 'ไม่สามารถยกเลิกคำสั่งซื้อนี้ได้');
        }

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        // 🐛 (2026-09-25) SHOP-06: คืนเงินเฉพาะออเดอร์ที่จ่ายแล้วจริง (Order::cancel ตัดสินจาก payment_status)
        //    คืนเงินล้มเหลว → ShopException แสดงข้อความไทยกลับหน้าเดิม (ออเดอร์ไม่ถูกยกเลิก)
        $result = $order->cancel($request->reason, null, 'buyer');

        // แสดงข้อความที่เหมาะสม
        if ($result['refunded']) {
            return back()->with('success', 'ยกเลิกคำสั่งซื้อเรียบร้อยแล้ว — ระบบดำเนินการคืนเงินเข้า Wallet ให้แล้ว');
        }

        return back()->with('success', 'ยกเลิกคำสั่งซื้อเรียบร้อยแล้ว');
    }

    /**
     * Confirm order received (mark as completed)
     */
    public function confirmReceived($id)
    {
        // 🐛 แก้ 2026-12-18: เดิมอ่านออเดอร์โดยไม่ล็อกแล้ว markAsCompleted() ทับเลย — ถ้าออเดอร์ถูกคืนเงิน/ยกเลิก
        //    แทรกเข้ามาระหว่างนั้น สถานะ refunded/cancelled จะถูกเขียนทับเป็น completed
        //    ตอนนี้ล็อกแถวแบบเดียวกับ API (OrderApiController::confirmReceived) — เงื่อนไข (Order::canConfirmReceived)
        //    ถูกตรวจบนแถวที่ล็อกแล้ว (ไม่ผ่าน = 404 เหมือนเดิม)
        DB::transaction(function () use ($id) {
            $order = Order::where('id', $id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($order->canConfirmReceived(), 404);

            $order->confirmReceivedByBuyer();
        });

        return back()->with('success', 'ยืนยันการรับสินค้าเรียบร้อยแล้ว');
    }

    /**
     * 📦 ส่งของด่วน: ผู้ซื้อเรียกคนส่งของให้คำสั่งซื้อนี้
     */
    public function callCourier(Request $request, int $id)
    {
        $order = Order::where('id', $id)->where('user_id', auth()->id())->firstOrFail();
        $express = app(\App\Services\Shop\ExpressDeliveryService::class);
        $input = $request->validate(...$express->callRules());

        try {
            $result = $express->call($order, $request->user(), $input);
        } catch (\App\Exceptions\ShopException $e) {
            return back()->withInput()->with('error', $e->getMessage())->with('courier_error_code', $e->errorCode);
        }

        return back()->with('success', $express->calledMessage($result));
    }

    /**
     * ชำระเงินใหม่สำหรับคำสั่งซื้อที่ยังไม่ได้ชำระ
     * redirect ไปหน้า payment ซึ่งจะสร้าง transaction ใหม่อัตโนมัติ
     */
    public function retryPayment($id)
    {
        $order = Order::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if (! $order->canRetryPayment()) {
            return back()->with('error', 'ไม่สามารถชำระเงินสำหรับคำสั่งซื้อนี้ได้');
        }

        return redirect()->route('checkout.payment', $order->id);
    }

    /**
     * Show review form for order item
     */
    public function showReviewForm($orderId, $itemId)
    {
        // อนุญาตให้รีวิวได้เมื่อรับสินค้าแล้ว (delivered) หรือยืนยันรับสินค้าแล้ว (completed)
        $order = Order::where('id', $orderId)
            ->where('user_id', auth()->id())
            ->whereIn('status', ['delivered', 'completed'])
            ->firstOrFail();

        $item = $order->items()->findOrFail($itemId);

        // Check if already reviewed
        if ($item->hasReview()) {
            return redirect()->route('orders.show', $orderId)
                ->with('error', 'คุณได้รีวิวสินค้านี้แล้ว');
        }

        return view('shop.orders.review', compact('order', 'item'));
    }

    /**
     * Submit product review
     */
    public function submitReview(Request $request, $orderId, $itemId)
    {
        $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:200',
            'comment' => 'required|string|max:1000',
            'images' => 'nullable|array|max:5',
            'images.*' => 'image|mimes:jpg,jpeg,png,webp,gif|max:2048',
        ]);

        // อนุญาตให้รีวิวได้เมื่อรับสินค้าแล้ว (delivered) หรือยืนยันรับสินค้าแล้ว (completed)
        $order = Order::where('id', $orderId)
            ->where('user_id', auth()->id())
            ->whereIn('status', ['delivered', 'completed'])
            ->firstOrFail();

        $item = $order->items()->findOrFail($itemId);

        // Check if already reviewed
        if ($item->hasReview()) {
            return back()->with('error', 'คุณได้รีวิวสินค้านี้แล้ว');
        }

        // Handle image uploads
        $imageUrls = [];
        if ($request->hasFile('images')) {
            foreach ($request->file('images') as $image) {
                $path = app(\App\Services\ImageUploadService::class)->storeCompressed($image, 'reviews');
                $imageUrls[] = $path;
            }
        }

        // Create review
        $review = ProductReview::create([
            'product_id' => $item->product_id,
            'user_id' => auth()->id(),
            'order_item_id' => $item->id,
            'rating' => $request->rating,
            'title' => $request->title,
            'comment' => $request->comment,
            'images' => $imageUrls,
            'is_verified_purchase' => true,
            'is_approved' => true,
        ]);

        // Update product rating
        $item->product->updateRating();

        // 🔔 แจ้งผู้ขาย (push เข้าแอป)
        app(\App\Services\SellerReviewNotifier::class)->productReview($review);

        return redirect()->route('orders.show', $orderId)
            ->with('success', 'ขอบคุณสำหรับรีวิวของคุณ');
    }

    /**
     * ดึงข้อมูลติดตามพัสดุแบบ realtime (AJAX)
     *
     * @param  int  $id  Order ID
     * @return \Illuminate\Http\JsonResponse
     */
    public function trackingRealtime($id)
    {
        $order = Order::with(['shippingProviderRelation', 'trackingHistory'])
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if (! $order->tracking_number) {
            return response()->json([
                'success' => false,
                'message' => 'คำสั่งซื้อนี้ยังไม่มีเลขพัสดุ',
            ]);
        }

        $trackingService = new TrackingService;
        $forceRefresh = request()->boolean('refresh', false);
        $result = $trackingService->trackOrder($order, $forceRefresh);

        return response()->json($result);
    }
}
