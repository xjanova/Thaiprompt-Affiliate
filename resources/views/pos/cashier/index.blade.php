@php
    // ราคาขายหน้าร้าน = ราคาร้าน (ไม่มี GP) · VAT รวมในราคา แพลตฟอร์มนำส่งแทนร้าน (ตลาดไทยพร้อมไม่มี) — เจ้าของสั่ง 2026-12-19
    $posVat = app(\App\Services\Pos\PosPlatformVatService::class);
    $posVatCfg = $posVat->displayConfig($device->store_id);

    // ข้อมูลสินค้าที่หน้านี้ส่งให้ addToCart() — ใช้ทั้งการ์ดสินค้าและการค้นด้วยบาร์โค้ด/SKU (คีย์ = id สินค้า)
    // ⚠️ ห้ามเขียน array นี้ใน @json([...]) ตรง ๆ: Blade แยก argument ของ @json ด้วยจุลภาค → compile เป็น PHP ผิดไวยากรณ์
    $posProducts = $categories->flatMap->products->keyBy('id')->map(function ($p) use ($posVat) {
        $unitPrice = $posVat->unitPrice($p);

        return [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $p->barcode ?? $p->sku,
            'price' => $unitPrice,
            'image' => $p->image_urls[0] ?? $p->main_image_url,
            'stock_quantity' => $p->stock_quantity,
            'track_inventory' => $p->track_inventory,
            // ยิงรหัสของสินค้าหลัก → แสดงตัวเลือกของสินค้านั้นให้แตะ
            'parent_codes' => $p->parentCodes(),
        ];
    });
    $posScanProducts = $posProducts->values();
    // หมวด → id สินค้าในหมวด (ใช้นับว่ามีการ์ดแสดงอยู่ไหมหลังกรองหมวด + คำค้น)
    $posCategoryProductIds = $categories->mapWithKeys(fn ($c) => [$c->id => $c->products->pluck('id')->values()]);
@endphp
<!DOCTYPE html>
<html lang="th" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>POS Cashier - {{ $device->device_name }}</title>

    <!-- Vite Assets -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- ZXing Library สำหรับ Barcode/QR Scanning -->
    <script src="https://unpkg.com/@zxing/library@0.21.3/umd/index.min.js" integrity="sha384-BzBxP10ZE72aitqj5UMmUsbKFliP/DZqA8Wq+BNNhlIJDGoEd1tpkMYXOg9+n6sB" crossorigin="anonymous"></script>

    {{-- Dark Mode System --}}
    <x-dark-mode-init />
    <x-dark-mode-styles />

    <style>
        /* ============================================
         * POS CASHIER - MODERN V3 HIGH-TECH DESIGN
         * ใช้ Tailwind CSS + Custom Animations
         * ============================================ */

        /* Background System */
        .pos-bg-gradient {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
            position: relative;
            overflow: hidden;
        }

        .pos-bg-gradient::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background:
                radial-gradient(circle at 20% 80%, rgba(34, 197, 94, 0.15) 0%, transparent 50%),
                radial-gradient(circle at 80% 20%, rgba(59, 130, 246, 0.15) 0%, transparent 50%),
                radial-gradient(circle at 50% 50%, rgba(168, 85, 247, 0.1) 0%, transparent 50%);
            pointer-events: none;
        }

        /* ลายตารางทับบนไล่สี — ต้องประกาศไล่สีซ้ำที่นี่ ไม่งั้น background-image ตัวหลังลบพื้นหลังเข้ม เหลือตัวหนังสือขาวบนพื้นขาว */
        .pos-grid-pattern {
            background-color: #0f172a;
            background-image:
                linear-gradient(rgba(255,255,255,0.03) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,0.03) 1px, transparent 1px),
                linear-gradient(135deg, #0f172a 0%, #1e293b 50%, #0f172a 100%);
            background-size: 50px 50px, 50px 50px, 100% 100%;
        }

        /* Glassmorphism Cards */
        .glass-panel {
            background: rgba(255, 255, 255, 0.05);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        /* หน้านี้เป็นพื้นเข้มอย่างเดียว — กัน dark-mode-styles เปลี่ยน header เป็นพื้นขาวในโหมดสว่าง (ตัวหนังสือขาวจะหาย) */
        header.glass-panel {
            background-color: rgba(255, 255, 255, 0.05) !important;
            border-color: rgba(255, 255, 255, 0.1) !important;
        }

        /* จอเตี้ย (เช่น 1366×768): รายการสินค้ายังเห็นได้ และเลื่อนคอลัมน์ลงไปถึงปุ่มชำระเงินได้ */
        .cart-items {
            min-height: 10rem;
        }

        .glass-panel-light {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        /* Neon Glow Effects */
        .neon-green {
            box-shadow: 0 0 20px rgba(34, 197, 94, 0.3), 0 0 40px rgba(34, 197, 94, 0.1);
        }

        .neon-blue {
            box-shadow: 0 0 20px rgba(59, 130, 246, 0.3), 0 0 40px rgba(59, 130, 246, 0.1);
        }

        .neon-purple {
            box-shadow: 0 0 20px rgba(168, 85, 247, 0.3), 0 0 40px rgba(168, 85, 247, 0.1);
        }

        /* Product Card 3D Effect */
        .product-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            transform-style: preserve-3d;
        }

        .product-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.4), 0 0 30px rgba(34, 197, 94, 0.2);
        }

        .product-card:active {
            transform: scale(0.98);
        }

        /* Cart Item Animation */
        .cart-item-enter {
            animation: cartItemSlide 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes cartItemSlide {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        /* Pulse Animation for Active Elements */
        .pulse-ring {
            animation: pulseRing 2s ease-out infinite;
        }

        @keyframes pulseRing {
            0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.6); }
            100% { box-shadow: 0 0 0 20px rgba(34, 197, 94, 0); }
        }

        /* Scanning Animation */
        .scan-line {
            position: absolute;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, transparent, #22c55e, transparent);
            animation: scanMove 2s ease-in-out infinite;
        }

        @keyframes scanMove {
            0%, 100% { top: 10%; opacity: 0; }
            50% { top: 90%; opacity: 1; }
        }

        /* Camera Container */
        .camera-container {
            position: relative;
            background: #000;
            border-radius: 1rem;
            overflow: hidden;
        }

        .camera-overlay {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
        }

        .camera-target {
            width: 200px;
            height: 200px;
            border: 3px solid rgba(34, 197, 94, 0.8);
            border-radius: 1rem;
            position: relative;
        }

        .camera-target::before,
        .camera-target::after {
            content: '';
            position: absolute;
            background: #22c55e;
        }

        .camera-target::before {
            top: 50%;
            left: -10px;
            right: -10px;
            height: 2px;
            transform: translateY(-50%);
        }

        .camera-target::after {
            left: 50%;
            top: -10px;
            bottom: -10px;
            width: 2px;
            transform: translateX(-50%);
        }

        /* Total Amount Shine Effect */
        .shine-effect {
            position: relative;
            overflow: hidden;
        }

        .shine-effect::after {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
            animation: shineMove 3s infinite;
        }

        @keyframes shineMove {
            0% { left: -100%; }
            50%, 100% { left: 100%; }
        }

        /* Floating Badge Animation */
        .float-badge {
            animation: floatBadge 3s ease-in-out infinite;
        }

        @keyframes floatBadge {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-5px); }
        }

        /* Success Animation */
        .success-pop {
            animation: successPop 0.5s cubic-bezier(0.4, 0, 0.2, 1);
        }

        @keyframes successPop {
            0% { transform: scale(0); opacity: 0; }
            50% { transform: scale(1.2); }
            100% { transform: scale(1); opacity: 1; }
        }

        /* Scrollbar Styling */
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 3px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 3px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* Fullscreen Optimizations */
        :fullscreen .fullscreen-hide {
            display: none !important;
        }

        :fullscreen .fullscreen-show {
            display: flex !important;
        }

        :fullscreen .product-grid {
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
        }

        /* Print Styles */
        @media print {
            .no-print { display: none !important; }
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            .product-grid {
                grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
                gap: 0.5rem;
            }
        }

        /* Touch Friendly - Larger touch targets */
        .touch-btn {
            min-height: 56px;
            min-width: 56px;
        }

        .touch-btn-lg {
            min-height: 72px;
        }

        /* Hidden Sidebar Menu */
        .sidebar-menu {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: 300px;
            z-index: 100;
            transform: translateX(-100%);
            transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar-menu.open {
            transform: translateX(0);
        }

        .sidebar-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            z-index: 99;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s ease;
        }

        .sidebar-overlay.open {
            opacity: 1;
            pointer-events: auto;
        }

        /* PIN Input Numpad */
        .numpad-btn {
            font-size: 1.5rem;
            font-weight: bold;
            transition: all 0.15s ease;
        }

        .numpad-btn:active {
            transform: scale(0.95);
            background: rgba(255, 255, 255, 0.2);
        }

        /* Staff Clock Animation */
        .clock-pulse {
            animation: clockPulse 2s ease-in-out infinite;
        }

        @keyframes clockPulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.4); }
            50% { box-shadow: 0 0 0 15px rgba(34, 197, 94, 0); }
        }

        /* Menu Item Hover */
        .menu-item {
            position: relative;
            overflow: hidden;
        }

        .menu-item::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 4px;
            background: linear-gradient(180deg, #22c55e, #10b981);
            transform: scaleY(0);
            transition: transform 0.2s ease;
        }

        .menu-item:hover::before,
        .menu-item.active::before {
            transform: scaleY(1);
        }
    </style>
</head>
<body class="pos-bg-gradient pos-grid-pattern min-h-screen text-white overflow-hidden">
    <div class="h-screen flex flex-col" x-data="posSystem()">

        <!-- ========================================
             SIDEBAR OVERLAY
             ======================================== -->
        <div class="sidebar-overlay"
             :class="{ 'open': menuOpen }"
             @click="menuOpen = false">
        </div>

        <!-- ========================================
             HIDDEN SIDEBAR MENU
             เมนูซ่อนสำหรับนำทางไปหน้าอื่น
             ======================================== -->
        <aside class="sidebar-menu glass-panel border-r border-white/10 flex flex-col"
               :class="{ 'open': menuOpen }">

            <!-- Menu Header -->
            <div class="p-6 border-b border-white/10">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-xl font-bold text-white">เมนู</h2>
                    <button @click="menuOpen = false" class="p-2 rounded-xl glass-panel-light hover:bg-white/10 transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                </div>

                <!-- Staff Info Card -->
                <div class="glass-panel-light rounded-xl p-4">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-12 h-12 rounded-full bg-gradient-to-br from-green-500 to-emerald-500 flex items-center justify-center text-xl font-bold">
                            <span x-text="staffInitial">?</span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="font-bold text-white truncate" x-text="staffName || 'ยังไม่ได้ลงเวลา'"></p>
                            <p class="text-xs text-gray-400" x-text="staffCode || (staffList.length ? 'กรุณาลงเวลาเข้างาน' : 'ร้านยังไม่ได้ตั้ง PIN พนักงาน')"></p>
                        </div>
                    </div>

                    <!-- Clock In/Out Button -->
                    <button @click="openClockModal()" data-testid="pos-clock-button"
                            class="w-full py-3 rounded-xl font-bold text-sm transition-all touch-btn"
                            :class="isClockedIn ? 'bg-red-500/20 text-red-400 border border-red-500/30 hover:bg-red-500/30' : 'bg-green-500/20 text-green-400 border border-green-500/30 hover:bg-green-500/30 clock-pulse'">
                        <svg class="w-5 h-5 inline mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                        </svg>
                        <span x-text="isClockedIn ? 'ออกงาน / เปลี่ยนคน' : 'ลงเวลาเข้างาน'"></span>
                    </button>
                </div>
            </div>

            <!-- Menu Items -->
            <nav class="flex-1 py-4 overflow-y-auto custom-scrollbar">
                <div class="space-y-1 px-3">
                    <!-- Main POS -->
                    <a href="{{ route('pos.cashier', ['device_code' => $device->device_code]) }}" class="menu-item active flex items-center gap-3 px-4 py-4 rounded-xl text-white bg-white/5 touch-btn">
                        <svg class="w-6 h-6 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                        </svg>
                        <span class="font-medium">หน้าขาย</span>
                    </a>

                    <!-- Orders History -->
                    <a href="#" @click.prevent="hasPermission('reports') ? window.location.href = '{{ route('seller.pos.transactions') }}' : showPermissionDenied()"
                       class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"></path>
                        </svg>
                        <span>ประวัติรายการ</span>
                    </a>

                    @if($activeSession)
                    <!-- บิลของกะนี้ + คืนเงิน -->
                    <a href="#" @click.prevent="!isClockedIn || hasPermission('refund') || hasPermission('reports') ? window.location.href = @js(route('pos.session.report', $activeSession)) : showPermissionDenied()"
                       class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a5 5 0 015 5v2M3 10l5 5m-5-5l5-5"></path>
                        </svg>
                        <span>บิลกะนี้ / คืนเงิน</span>
                    </a>

                    <!-- เงินเข้า-ออกลิ้นชัก -->
                    <button type="button" @click="hasPermission('drawer') || drawerConfirm ? (menuOpen = false, $dispatch('pos-cash-open', { confirm: drawerConfirm })) : showPermissionDenied()"
                            class="menu-item w-full flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn text-left">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                        </svg>
                        <span>เงินเข้า-ออก</span>
                    </button>
                    @endif

                    <!-- Inventory -->
                    <a href="#" @click.prevent="hasPermission('inventory') ? window.location.href = '{{ route('seller.products.index') }}' : showPermissionDenied()"
                       class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path>
                        </svg>
                        <span>สินค้าคงคลัง</span>
                    </a>

                    <!-- Reports -->
                    <a href="#" @click.prevent="hasPermission('reports') ? window.location.href = '{{ route('seller.pos.analytics') }}' : showPermissionDenied()"
                       class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                        </svg>
                        <span>รายงาน</span>
                    </a>

                    <!-- Settings -->
                    <a href="#" @click.prevent="hasPermission('settings') ? window.location.href = '{{ route('seller.pos.settings') }}' : showPermissionDenied()"
                       class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        <span>ตั้งค่า</span>
                    </a>

                    <div class="border-t border-white/10 my-3"></div>

                    <!-- กลับหลังบ้านร้าน -->
                    <a href="{{ route('seller.pos.index') }}" class="menu-item flex items-center gap-3 px-4 py-4 rounded-xl text-gray-300 hover:text-white hover:bg-white/5 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path>
                        </svg>
                        <span>กลับหลังบ้านร้าน</span>
                    </a>
                </div>
            </nav>

            <!-- Menu Footer -->
            <div class="p-4 border-t border-white/10">
                <div class="text-center text-xs text-gray-500">
                    <p>{{ $device->device_code }}</p>
                    <p class="mt-1">v3.0 - TP POS System</p>
                </div>
            </div>
        </aside>

        <!-- ========================================
             HEADER BAR
             แสดงข้อมูลร้าน ผู้ใช้ และปุ่มปิดกะ
             ======================================== -->
        <header class="glass-panel border-b border-white/10 px-4 py-3 no-print fullscreen-hide z-50">
            <div class="flex items-center justify-between">
                <!-- Left: Menu Button & Device Info -->
                <div class="flex items-center gap-4">
                    <!-- Hamburger Menu Button -->
                    <button @click="menuOpen = !menuOpen"
                            class="p-3 rounded-xl glass-panel-light hover:bg-white/10 transition touch-btn">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                        </svg>
                    </button>

                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-green-500 to-emerald-600 flex items-center justify-center neon-green">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                            </svg>
                        </div>
                        <div>
                            <h1 class="text-lg font-bold text-white">{{ $device->device_name }}</h1>
                            <p class="text-xs text-gray-400">{{ $device->store->store_name ?? 'ร้านค้า' }}</p>
                        </div>
                    </div>

                    @if($activeSession)
                    <div class="flex items-center gap-2 px-3 py-1.5 rounded-full bg-green-500/20 border border-green-500/30">
                        <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
                        <span class="text-sm text-green-400 font-medium">กะเปิด {{ $activeSession->opened_at?->format('d/m H:i') }}</span>
                    </div>
                    @endif
                </div>

                <!-- Right: User & Actions -->
                <div class="flex items-center gap-3">
                    <div class="text-right hidden sm:block">
                        <div class="font-medium text-sm">{{ auth()->user()->name }}</div>
                        <div class="text-xs text-gray-400">{{ auth()->user()->email }}</div>
                    </div>

                    <!-- Camera Toggle Button -->
                    <button @click="toggleCamera()"
                            class="p-2.5 rounded-xl transition-all"
                            :class="cameraActive ? 'bg-green-500 text-white neon-green' : 'glass-panel-light text-gray-400 hover:text-white'">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                    </button>

                    <!-- เปิดหน้าจอลูกค้า (Dual Screen) -->
                    <button @click="openCustomerDisplay()"
                            class="p-2.5 rounded-xl transition-all group relative"
                            :class="customerDisplayWindow && !customerDisplayWindow.closed ? 'bg-purple-500 text-white neon-purple' : 'glass-panel-light text-gray-400 hover:text-white'"
                            title="เปิดหน้าจอลูกค้า (Dual Screen)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                        </svg>
                        <!-- Status Indicator -->
                        <span x-show="customerDisplayWindow && !customerDisplayWindow.closed"
                              class="absolute -top-1 -right-1 w-3 h-3 bg-green-500 rounded-full animate-pulse border-2 border-gray-900"></span>
                    </button>

                    <!-- Dark Mode Toggle -->
                    <button @click="toggleDarkMode()" class="p-2.5 glass-panel-light rounded-xl text-gray-400 hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"></path>
                        </svg>
                    </button>

                    @if($activeSession)
                    <a href="{{ route('pos.session.close', $activeSession) }}"
                       class="px-4 py-2 bg-red-500/20 hover:bg-red-500/30 text-red-400 rounded-xl text-sm font-medium transition border border-red-500/30">
                        <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        ปิดกะ
                    </a>
                    @endif
                </div>
            </div>
        </header>

        {{-- วางหลังหัวหน้าจอ แต่ก่อนหน้าต่างชำระเงิน/ลงเวลา (ชั้น z เท่ากัน ตัวที่มาทีหลังอยู่บน) --}}
        @include('pos.cashier.partials.order-alert', ['selling' => true])

        <!-- ========================================
             MAIN CONTENT
             ======================================== -->
        <div class="flex-1 flex overflow-hidden" :class="isFullscreen ? 'h-screen' : ''">

            <!-- ========================================
                 LEFT: PRODUCTS SECTION
                 ======================================== -->
            <div class="flex-1 flex flex-col overflow-hidden p-4">

                <!-- Search & Camera Section -->
                <div class="mb-4 space-y-4">
                    <!-- Search Bar with Camera Toggle -->
                    <div class="flex gap-3">
                        <div class="flex-1 relative">
                            <input type="text"
                                   x-ref="searchInput"
                                   x-model="searchQuery"
                                   @keydown.enter.prevent="handleBarcodeInput()"
                                   aria-label="ค้นหาสินค้าหรือสแกนบาร์โค้ด"
                                   placeholder="🔍 ค้นหาสินค้า หรือ สแกนบาร์โค้ด..."
                                   class="w-full px-4 py-3.5 pl-12 rounded-xl glass-panel-light text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-green-500/50 border border-white/10">
                            <svg class="absolute left-4 top-4 w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                            </svg>
                        </div>

                        <!-- Scan Button (Mobile) -->
                        <button @click="toggleCamera()"
                                class="md:hidden px-4 py-3 rounded-xl transition-all"
                                :class="cameraActive ? 'bg-green-500 text-white' : 'glass-panel-light text-gray-400'">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                            </svg>
                        </button>
                    </div>

                    <!-- Camera Preview (Expandable) -->
                    <div x-show="cameraActive"
                         x-transition:enter="transition ease-out duration-300"
                         x-transition:enter-start="opacity-0 transform -translate-y-4"
                         x-transition:enter-end="opacity-100 transform translate-y-0"
                         class="camera-container h-64 rounded-2xl overflow-hidden">
                        <video x-ref="cameraVideo" autoplay playsinline muted class="w-full h-full object-cover"></video>
                        <div class="camera-overlay">
                            <div class="camera-target">
                                <div class="scan-line"></div>
                            </div>
                        </div>
                        <div class="absolute bottom-4 left-4 right-4 flex justify-between items-center">
                            <span class="px-3 py-1 rounded-full text-xs font-medium"
                                  :class="scanStatus === 'scanning' ? 'bg-green-500/80 text-white' : 'bg-gray-900/80 text-gray-300'"
                                  x-text="scanStatus === 'scanning' ? '🔍 กำลังสแกน...' : '📷 พร้อมสแกน'">
                            </span>
                            <button @click="switchCamera()" class="p-2 rounded-full bg-white/20 hover:bg-white/30 transition">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Categories -->
                <div class="mb-4 flex gap-2 overflow-x-auto pb-2 custom-scrollbar">
                    <button @click="selectedCategory = null"
                            class="px-4 py-2 rounded-xl text-sm font-medium whitespace-nowrap transition-all"
                            :class="selectedCategory === null ? 'bg-gradient-to-r from-green-500 to-emerald-500 text-white neon-green' : 'glass-panel-light text-gray-300 hover:text-white'">
                        ทั้งหมด
                    </button>
                    @foreach($categories as $category)
                    <button @click="selectedCategory = {{ $category->id }}"
                            class="px-4 py-2 rounded-xl text-sm font-medium whitespace-nowrap transition-all"
                            :class="selectedCategory === {{ $category->id }} ? 'bg-gradient-to-r from-green-500 to-emerald-500 text-white neon-green' : 'glass-panel-light text-gray-300 hover:text-white'">
                        {{ $category->name }}
                    </button>
                    @endforeach
                </div>

                <!-- Products Grid (เว้นท้ายไว้: เลื่อนสุดแล้วกล่องเตือนออเดอร์ไม่ทับการ์ดแถวสุดท้าย) -->
                <div class="flex-1 overflow-y-auto custom-scrollbar md:pb-48">
                    <!-- ไม่มีการ์ดให้แสดง (คำค้น/หมวดที่เลือกไม่มีสินค้า) -->
                    <template x-if="visibleProductCount === 0">
                        <div class="text-center py-12 px-4" data-testid="pos-no-products">
                            <p class="text-gray-300 font-medium break-words" x-text="noProductsMessage"></p>
                            <button x-show="selectedCategory !== null && searchMatches !== null && searchMatches.size > 0"
                                    @click="selectedCategory = null"
                                    class="mt-4 px-4 py-2 rounded-xl glass-panel-light text-sm text-green-400 hover:text-white transition touch-btn">
                                ดูผลการค้นหาจากทุกหมวด
                            </button>
                        </div>
                    </template>

                    <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-3 product-grid">
                        @foreach($categories as $category)
                            @foreach($category->products as $product)
                            <div x-show="isProductVisible({{ $category->id }}, {{ $product->id }})"
                                 @click="addToCart({{ json_encode($posProducts[$product->id]) }})"
                                 class="product-card glass-panel rounded-xl overflow-hidden cursor-pointer group">

                                <!-- Product Image -->
                                <div class="relative h-28 sm:h-32 overflow-hidden">
                                    @if($posProducts[$product->id]['image'])
                                    <img src="{{ asset($posProducts[$product->id]['image']) }}"
                                         alt="{{ $product->name }}"
                                         class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500">
                                    @else
                                    <div class="w-full h-full bg-gradient-to-br from-gray-700 to-gray-800 flex items-center justify-center">
                                        <svg class="w-10 h-10 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                                        </svg>
                                    </div>
                                    @endif

                                    <!-- Stock Badge -->
                                    @if($product->track_inventory)
                                    <div class="absolute top-2 right-2 px-2 py-0.5 rounded-full text-xs font-medium {{ $product->stock_quantity > 10 ? 'bg-green-500/80' : ($product->stock_quantity > 0 ? 'bg-amber-500/80' : 'bg-red-500/80') }}">
                                        {{ $product->stock_quantity }}
                                    </div>
                                    @endif

                                </div>

                                <!-- Product Info -->
                                <div class="p-3">
                                    {{-- ตัวเลือก (สี/ขนาด): ชื่อมีตัวเลือกต่อท้าย ห้ามตัดท้าย ไม่งั้นแยกไม่ออกว่าแบบไหน --}}
                                    <h3 class="font-medium text-sm text-white mb-1 {{ $product->isVariant() ? 'break-words' : 'truncate' }}">{{ $product->name }}</h3>
                                    <p class="text-xs text-gray-400 mb-2">{{ $product->sku }}</p>
                                    <div class="flex items-center justify-between">
                                        <span class="text-green-400 font-bold">฿{{ number_format($posVat->unitPrice($product), 2) }}</span>
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </div>

            <!-- ========================================
                 RIGHT: CART SECTION
                 ======================================== -->
            <div class="w-80 lg:w-96 glass-panel border-l border-white/10 flex flex-col overflow-y-auto custom-scrollbar">

                <!-- Cart Header -->
                <div class="p-4 border-b border-white/10">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-bold flex items-center gap-2">
                            <svg class="w-5 h-5 text-green-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path>
                            </svg>
                            รายการสินค้า
                        </h2>
                        <button @click="clearCart()" x-show="cart.length > 0"
                                class="text-sm text-red-400 hover:text-red-300 transition">
                            <svg class="w-4 h-4 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            ล้าง
                        </button>
                    </div>
                </div>

                <!-- Cart Items -->
                <div class="cart-items flex-1 overflow-y-auto p-4 space-y-2 custom-scrollbar">
                    <template x-if="cart.length === 0">
                        <div class="text-center py-12">
                            <div class="w-20 h-20 mx-auto mb-4 rounded-full glass-panel-light flex items-center justify-center">
                                <svg class="w-10 h-10 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                </svg>
                            </div>
                            <p class="text-gray-500">ไม่มีสินค้าในตะกร้า</p>
                            <p class="text-xs text-gray-600 mt-1">คลิกสินค้าเพื่อเพิ่มลงตะกร้า</p>
                        </div>
                    </template>

                    <template x-for="(item, index) in cart" :key="index">
                        <div class="cart-item-enter glass-panel-light rounded-xl p-3">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex-1 min-w-0">
                                    <h4 class="font-medium text-sm text-white break-words" x-text="item.name"></h4>
                                    <p class="text-xs text-gray-400" x-text="item.sku"></p>
                                </div>
                                <button @click="removeFromCart(index)" class="text-red-400 hover:text-red-300 ml-2 p-1">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                                    </svg>
                                </button>
                            </div>

                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-1">
                                    <button @click="updateQuantity(index, -1)"
                                            class="w-7 h-7 rounded-lg glass-panel flex items-center justify-center hover:bg-white/10 transition">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"></path>
                                        </svg>
                                    </button>
                                    <input type="number"
                                           x-model.number="item.quantity"
                                           @change="normalizeQuantity(item)"
                                           min="1"
                                           class="w-12 text-center px-1 py-1 rounded-lg glass-panel text-white text-sm focus:outline-none focus:ring-1 focus:ring-green-500">
                                    <button @click="updateQuantity(index, 1)"
                                            class="w-7 h-7 rounded-lg glass-panel flex items-center justify-center hover:bg-white/10 transition">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                                        </svg>
                                    </button>
                                </div>
                                <div class="text-right">
                                    <div class="text-xs text-gray-400" x-text="'฿' + parseFloat(item.price).toFixed(2)"></div>
                                    <div class="font-bold text-green-400" x-text="'฿' + (item.price * item.quantity).toFixed(2)"></div>
                                </div>
                            </div>

                        </div>
                    </template>
                </div>

                <!-- Cart Summary -->
                <div class="border-t border-white/10 p-4 space-y-3">
                    <!-- Discount -->
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-gray-400">ส่วนลด (%) <span x-show="!canDiscount" class="text-xs text-amber-400" x-text="isClockedIn ? 'ไม่มีสิทธิ์' : 'ต้องลงเวลาก่อน'"></span></span>
                        <input type="number"
                               x-model.number="discountPercentage"
                               :disabled="!canDiscount"
                               :title="canDiscount ? '' : isClockedIn ? 'พนักงานคนนี้ไม่มีสิทธิ์ให้ส่วนลด' : 'ให้พนักงานที่มีสิทธิ์ให้ส่วนลดลงเวลาก่อน'"
                               @input="calculateTotals()"
                               min="0"
                               max="100"
                               step="0.01"
                               class="disabled:opacity-50 disabled:cursor-not-allowed w-20 px-2 py-1.5 text-right rounded-lg glass-panel text-white text-sm focus:outline-none focus:ring-1 focus:ring-green-500">
                    </div>

                    <!-- Totals -->
                    <div class="space-y-2 text-sm">
                        <div class="flex justify-between text-gray-300">
                            <span>ยอดรวม</span>
                            <span x-text="'฿' + subtotal.toFixed(2)"></span>
                        </div>
                        <div class="flex justify-between text-red-400" x-show="discount > 0">
                            <span>ส่วนลด</span>
                            <span x-text="'-฿' + discount.toFixed(2)"></span>
                        </div>
                        @if($posVatCfg['tax_enabled'])
                        {{-- VAT รวมในราคาแล้ว ไม่บวกเพิ่ม — แพลตฟอร์มหักจากเงินร้านแล้วนำส่งแทน --}}
                        <div class="flex justify-between text-gray-400">
                            <span>รวม VAT {{ rtrim(rtrim(number_format($posVatCfg['tax_percentage'], 2), '0'), '.') }}% แล้ว</span>
                            <span x-text="'฿' + tax.toFixed(2)"></span>
                        </div>
                        @endif
                        @if($posVatCfg['vat_note_th'] !== '')
                        <div class="text-xs text-gray-500">{{ $posVatCfg['vat_note_th'] }}</div>
                        @endif
                        <div class="flex justify-between text-gray-400" x-show="serviceChargeEnabled && serviceChargePercentage > 0">
                            <span x-text="'ค่าบริการ (' + Number(serviceChargePercentage) + '%)'"></span>
                            <span x-text="'฿' + serviceCharge.toFixed(2)"></span>
                        </div>

                        <!-- Grand Total -->
                        <div class="flex justify-between items-center pt-3 border-t border-white/10">
                            <span class="text-lg font-bold">รวมทั้งสิ้น</span>
                            <div class="shine-effect px-4 py-2 rounded-xl bg-gradient-to-r from-green-500 to-emerald-500">
                                <span class="text-2xl font-black text-white" x-text="'฿' + total.toFixed(2)"></span>
                            </div>
                        </div>

                    </div>

                    <!-- Payment Method -->
                    <div>
                        <label class="block text-sm font-medium text-gray-400 mb-2">วิธีชำระเงิน</label>
                        <div class="grid grid-cols-4 gap-2">
                            <button @click="setPaymentMethod('cash')"
                                    :class="paymentMethod === 'cash' ? 'bg-green-500 text-white' : 'glass-panel-light text-gray-400'"
                                    class="p-2 rounded-xl text-center transition">
                                <svg class="w-5 h-5 mx-auto mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                </svg>
                                <span class="text-xs">เงินสด</span>
                            </button>
                            <button @click="setPaymentMethod('card')"
                                    :class="paymentMethod === 'card' ? 'bg-blue-500 text-white' : 'glass-panel-light text-gray-400'"
                                    class="p-2 rounded-xl text-center transition">
                                <svg class="w-5 h-5 mx-auto mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path>
                                </svg>
                                <span class="text-xs">บัตร</span>
                            </button>
                            <button @click="setPaymentMethod('qr')"
                                    :class="paymentMethod === 'qr' ? 'bg-purple-500 text-white' : 'glass-panel-light text-gray-400'"
                                    class="p-2 rounded-xl text-center transition">
                                <svg class="w-5 h-5 mx-auto mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 20h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z"></path>
                                </svg>
                                <span class="text-xs">QR</span>
                            </button>
                            <button @click="setPaymentMethod('e-wallet')"
                                    :class="paymentMethod === 'e-wallet' ? 'bg-orange-500 text-white' : 'glass-panel-light text-gray-400'"
                                    class="p-2 rounded-xl text-center transition">
                                <svg class="w-5 h-5 mx-auto mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                                </svg>
                                <span class="text-xs">E-Wallet</span>
                            </button>
                        </div>
                    </div>

                    <!-- Cash Amount Input -->
                    <div x-show="paymentMethod === 'cash'" x-transition class="space-y-2">
                        <label class="block text-sm font-medium text-gray-400">รับเงิน</label>
                        <input type="number"
                               x-model.number="amountPaid"
                               step="0.01"
                               class="w-full px-3 py-2.5 rounded-xl glass-panel-light text-white text-lg font-bold focus:outline-none focus:ring-2 focus:ring-green-500/50">
                        <div class="flex justify-between text-sm" x-show="amountPaid >= total">
                            <span class="text-gray-400">เงินทอน</span>
                            <span class="font-bold text-yellow-400 text-lg" x-text="'฿' + (amountPaid - total).toFixed(2)"></span>
                        </div>

                        <!-- Quick Amount Buttons -->
                        <div class="grid grid-cols-4 gap-1">
                            <template x-for="amount in [20, 50, 100, 500, 1000]" :key="amount">
                                <button @click="amountPaid = Math.ceil(total / amount) * amount"
                                        class="px-2 py-1.5 rounded-lg glass-panel text-xs text-gray-300 hover:bg-white/10 transition"
                                        x-text="'฿' + amount">
                                </button>
                            </template>
                            <button @click="amountPaid = total"
                                    class="px-2 py-1.5 rounded-lg bg-green-500/20 text-xs text-green-400 hover:bg-green-500/30 transition">
                                พอดี
                            </button>
                        </div>
                    </div>

                    <!-- เงินที่ไม่ใช่เงินสด: ระบบไม่ได้รับเงินแทนร้าน คนขายต้องเห็นเงินเข้าก่อน -->
                    <label x-show="paymentMethod !== 'cash'" data-testid="pos-payment-received"
                           class="flex items-center gap-3 min-h-[52px] px-4 py-3 rounded-xl glass-panel-light cursor-pointer">
                        <input type="checkbox" x-model="paymentReceived" class="w-6 h-6 rounded shrink-0 checked:!bg-green-500">
                        <span class="text-sm font-bold text-white">ได้รับเงินแล้ว
                            <span class="block text-xs font-normal text-gray-400">เช็กเงินเข้าในแอปธนาคารหรือเครื่องรูดบัตรก่อนติ๊ก</span>
                        </span>
                    </label>

                    <!-- Checkout Button -->
                    <button @click="checkout()"
                            :disabled="!canPay || isProcessing"
                            :class="!canPay ? 'bg-gray-600 cursor-not-allowed' : 'bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 neon-green'"
                            class="w-full py-4 rounded-xl font-bold text-lg text-white transition-all relative overflow-hidden">
                        <span x-show="!isProcessing" class="flex items-center justify-center gap-2">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            ชำระเงิน
                        </span>
                        <span x-show="isProcessing" class="flex items-center justify-center gap-2">
                            <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            กำลังประมวลผล...
                        </span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================
             FULLSCREEN TOGGLE BUTTON (Floating)
             ======================================== -->
        <button @click="toggleFullscreen()"
                class="fixed bottom-6 left-6 w-14 h-14 rounded-2xl bg-gradient-to-r from-green-500 to-emerald-500 text-white shadow-lg transition-all hover:scale-110 no-print z-50 neon-green"
                :title="isFullscreen ? 'ออกจากโหมดเต็มจอ' : 'เต็มจอ'">
            <svg x-show="!isFullscreen" class="w-6 h-6 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"></path>
            </svg>
            <svg x-show="isFullscreen" class="w-6 h-6 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9V4.5M9 9H4.5M9 9L3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5l5.25 5.25"></path>
            </svg>
        </button>

        <!-- ========================================
             SUCCESS MODAL
             ======================================== -->
        <div x-show="showSuccessModal"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/80 backdrop-blur-sm flex items-center justify-center z-50"
             @click.self="showSuccessModal = false">
            <div class="glass-panel rounded-3xl p-8 max-w-md mx-4 text-center success-pop">
                <div class="w-24 h-24 mx-auto mb-6 rounded-full bg-gradient-to-r from-green-500 to-emerald-500 flex items-center justify-center neon-green">
                    <svg class="w-12 h-12 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path>
                    </svg>
                </div>
                <h3 class="text-2xl font-bold text-white mb-2" x-text="lastSale?.duplicate ? 'บิลนี้บันทึกไว้แล้ว' : 'บันทึกการขายแล้ว'"></h3>
                <p class="text-gray-400 mb-6" x-text="lastSale?.message"></p>

                <dl class="glass-panel-light rounded-xl p-4 mb-6 space-y-2 text-sm text-left">
                    <div class="flex justify-between gap-3"><dt class="text-gray-400">ใบเสร็จ</dt><dd class="font-medium text-white break-all" x-text="lastSale?.receipt"></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-400">ยอดขาย</dt><dd class="font-bold text-green-400" x-text="'฿' + (lastSale?.total ?? '0.00')"></dd></div>
                    <div class="flex justify-between gap-3" x-show="lastSale?.change > 0"><dt class="text-gray-400">เงินทอน</dt><dd class="font-bold text-yellow-400 text-lg" x-text="'฿' + lastSale?.change"></dd></div>
                </dl>

                <a :href="lastSale?.receiptUrl" target="_blank" rel="noopener"
                   class="block w-full py-3 mb-2 rounded-xl glass-panel-light text-gray-200 font-medium hover:bg-white/10 transition">
                    เปิดใบเสร็จ
                </a>
                <button @click="showSuccessModal = false"
                        class="w-full py-3 rounded-xl bg-gradient-to-r from-green-500 to-emerald-500 text-white font-bold hover:from-green-600 hover:to-emerald-600 transition">
                    ตกลง
                </button>
            </div>
        </div>

        @if($activeSession)
            @include('pos.cashier.partials.cash-drawer-dialog', ['session' => $activeSession, 'confirm' => $staffState['drawer_confirm']])
        @endif

        <!-- ========================================
             CLOCK-IN/OUT MODAL
             ======================================== -->
        <div x-show="showClockModal"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/80 backdrop-blur-sm flex items-center justify-center z-50 p-4"
             @click.self="closeClockModal()">
            <div class="glass-panel rounded-3xl p-6 w-full max-w-sm max-h-full overflow-y-auto success-pop">
                <!-- Header -->
                <div class="text-center mb-6">
                    <h3 class="text-xl font-bold text-white" x-text="clockStaff ? clockStaff.name : 'ลงเวลาพนักงาน'"></h3>
                    <p class="text-gray-400 text-sm mt-1"
                       x-text="clockStaff ? 'กรุณาใส่รหัส PIN 4-6 หลัก' : 'เลือกชื่อของคุณ'"></p>
                </div>

                <!-- ขั้นที่ 1: เลือกชื่อ (PIN ของสองคนซ้ำกันได้ จึงต้องรู้ก่อนว่าเป็นใคร) -->
                <div x-show="!clockStaff" class="space-y-2 mb-6 max-h-96 overflow-y-auto custom-scrollbar">
                    <template x-for="person in staffList" :key="person.id">
                        <button @click="selectClockStaff(person)" data-testid="pos-clock-staff"
                                class="w-full flex items-center justify-between gap-3 px-4 py-3 rounded-xl glass-panel-light hover:bg-white/10 transition touch-btn text-left">
                            <span class="min-w-0">
                                <span class="block font-medium text-white truncate" x-text="person.name"></span>
                                <span class="block text-xs text-gray-400" x-text="person.code"></span>
                            </span>
                            <span class="shrink-0 text-xs" :class="person.since ? 'text-green-400' : 'text-gray-400'"
                                  x-text="person.since ? `เข้างาน ${person.since} น.` : 'ยังไม่เข้างาน'"></span>
                        </button>
                    </template>
                    <div x-show="staffList.length === 0" class="text-center text-gray-400 text-sm py-4">
                        <p>ร้านยังไม่มีพนักงานที่ตั้ง PIN ไว้สำหรับเครื่องนี้</p>
                        <a href="{{ route('seller.staff.index') }}" class="inline-block mt-3 text-blue-300 underline">ไปตั้ง PIN พนักงาน</a>
                    </div>
                </div>

                <!-- ขั้นที่ 2: ใส่ PIN -->
                <div x-show="clockStaff">
                    <!-- เข้างานอยู่แล้ว: เลือกว่าจะออกงาน หรือกลับมาใช้เครื่องนี้ -->
                    <div x-show="clockStaff?.since && clockStaff?.id !== staffId" class="grid grid-cols-2 gap-2 mb-4">
                        <button @click="clockAction = 'in'" class="py-3 rounded-xl text-sm font-medium transition touch-btn"
                                :class="clockAction === 'in' ? 'bg-green-500/20 text-green-400 border border-green-500/30' : 'glass-panel-light text-gray-400'">สลับมาใช้เครื่องนี้</button>
                        <button @click="clockAction = 'out'" class="py-3 rounded-xl text-sm font-medium transition touch-btn"
                                :class="clockAction === 'out' ? 'bg-red-500/20 text-red-400 border border-red-500/30' : 'glass-panel-light text-gray-400'">ออกงาน</button>
                    </div>

                    <!-- PIN Display -->
                    <div class="mb-6">
                        <div class="flex justify-center gap-2 mb-4">
                            <template x-for="i in 6" :key="i">
                                <div class="w-10 h-12 rounded-xl glass-panel-light flex items-center justify-center text-2xl font-bold"
                                     :class="pinCode.length >= i ? 'text-green-400' : 'text-gray-600'">
                                    <span x-text="pinCode.length >= i ? '●' : ''"></span>
                                </div>
                            </template>
                        </div>
                        <p x-show="pinError" role="alert" data-testid="pos-pin-error" class="text-center text-red-400 text-sm" x-text="pinError"></p>
                    </div>

                    <!-- Numpad -->
                    <div class="grid grid-cols-3 gap-3 mb-4">
                        <template x-for="num in ['1','2','3','4','5','6','7','8','9','⌫','0','✓']" :key="num">
                            <button @click="handleNumpad(num)" :disabled="clockBusy"
                                    class="numpad-btn h-14 rounded-xl glass-panel-light hover:bg-white/10 transition touch-btn disabled:opacity-50"
                                    :class="{
                                        'bg-red-500/20 text-red-400': num === '⌫',
                                        'bg-green-500/20 text-green-400': num === '✓',
                                        'text-white': num !== '⌫' && num !== '✓'
                                    }">
                                <span x-text="num"></span>
                            </button>
                        </template>
                    </div>

                    <button @click="submitPin()" :disabled="clockBusy" data-testid="pos-clock-submit"
                            class="w-full py-3 mb-3 rounded-xl font-bold transition touch-btn disabled:opacity-50"
                            :class="clockAction === 'out' ? 'bg-red-500/20 text-red-400 border border-red-500/30' : 'bg-green-500/20 text-green-400 border border-green-500/30'"
                            x-text="clockBusy ? 'กำลังตรวจสอบ...' : clockAction === 'out' ? 'ลงเวลาออกงาน' : clockStaff?.since ? 'สลับมาใช้เครื่องนี้' : 'ลงเวลาเข้างาน'"></button>
                </div>

                <div class="flex gap-3">
                    <button x-show="clockStaff && staffList.length > 1" @click="resetClockForm()" :disabled="clockBusy"
                            class="flex-1 py-3 rounded-xl glass-panel-light text-gray-300 hover:text-white transition">
                        เลือกคนอื่น
                    </button>
                    <button @click="closeClockModal()"
                            class="flex-1 py-3 rounded-xl glass-panel-light text-gray-400 hover:text-white transition">
                        ยกเลิก
                    </button>
                </div>
            </div>
        </div>

        <!-- ========================================
             NOTICE TOAST (ผลการค้นหา/สแกน และข้อความจากหน้าก่อน)
             ======================================== -->
        {{-- ไม่รับการแตะ และจอแคบอยู่ด้านบน → ข้อความที่ค้างนานไม่ขวางปุ่มชำระเงิน --}}
        <div role="status" aria-live="polite" class="pointer-events-none fixed top-20 lg:top-auto lg:bottom-8 left-1/2 -translate-x-1/2 z-50 w-max max-w-[90vw]">
            <template x-if="notice">
                <div class="rounded-xl px-6 py-4 border shadow-lg bg-gray-900 font-medium break-words"
                     :class="notice.type === 'error' ? 'border-red-500/50 text-red-400' : 'border-blue-500/50 text-blue-300'"
                     x-text="notice.message"></div>
            </template>
        </div>

        <!-- ========================================
             PERMISSION DENIED TOAST
             ======================================== -->
        <div x-show="showPermissionToast"
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 transform translate-y-4"
             x-transition:enter-end="opacity-100 transform translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 transform translate-y-0"
             x-transition:leave-end="opacity-0 transform translate-y-4"
             class="fixed bottom-24 left-1/2 -translate-x-1/2 z-[110]">
            <div class="glass-panel rounded-xl px-6 py-4 flex items-center gap-3 border border-red-500/30">
                <svg class="w-6 h-6 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path>
                </svg>
                <span class="text-red-400 font-medium">ไม่มีสิทธิ์เข้าถึงเมนูนี้</span>
            </div>
        </div>
    </div>

    @include('pos.cashier.partials.sale-guard')
    <script>
        // สินค้าทั้งหมดที่ขายได้ในหน้านี้ — ใช้ทั้งค้นด้วยบาร์โค้ด/SKU และกรองการ์ด
        const productsData = @json($posScanProducts);
        const categoryProductIds = @json($posCategoryProductIds);

        /**
         * POS System Alpine.js Component
         *
         * ระบบ POS สมัยใหม่พร้อม:
         * - Camera Barcode/QR Scanning
         * - Real-time sync กับ Customer Display
         * - High-tech animations
         */
        function posSystem() {
            return {
                // ========================================
                // STATE VARIABLES
                // ========================================

                cart: [],
                searchQuery: '',
                pickingOption: false, // ยิงรหัสสินค้าหลักแล้ว รอแตะเลือกสี/ขนาด
                searchMatches: null, // Set ของ id สินค้าที่ตรงคำค้น · null = ไม่ได้ค้นหา
                notice: null, // { type: 'info' | 'error', message }
                noticeTimer: null,
                selectedCategory: null,
                paymentMethod: 'cash',
                discountPercentage: 0,
                amountPaid: 0,
                isFullscreen: false,
                isProcessing: false,
                showSuccessModal: false,

                // Menu & Navigation
                menuOpen: false,

                // Staff / Clock System
                showClockModal: false,
                staffList: [], // [{ id, name, code, since }] · since = เวลาเข้างาน (null = ยังไม่เข้างาน)
                staffId: null, // คนที่กำลังใช้เครื่องนี้
                staffPermissions: [],
                drawerConfirm: null, // ไม่มีใครลงเวลา → เงินเข้า-ออกลิ้นชักต้องยืนยันอย่างไร { pin, note }
                clockStaff: null, // คนที่เลือกในหน้าต่างลงเวลา
                clockAction: 'in',
                clockBusy: false,
                pinCode: '',
                pinError: '',
                showPermissionToast: false,

                // Calculated values
                subtotal: 0,
                discount: 0,
                tax: 0,
                serviceCharge: 0,
                total: 0,

                // บิลล่าสุด (แสดงในหน้าต่างขายสำเร็จ): { receipt, total, change, message, duplicate, receiptUrl }
                lastSale: null,

                // ติ๊กว่าเห็นเงินเข้าแล้ว — บังคับเฉพาะวิธีจ่ายที่ไม่ใช่เงินสด
                paymentReceived: false,
                saleGuard: posSaleGuard(),

                // Camera / Scanner
                cameraActive: false,
                cameraStream: null,
                scanStatus: 'ready',
                codeReader: null,
                currentCameraIndex: 0,
                availableCameras: [],

                // Settings
                // VAT ขายหน้าร้าน: รวมในราคาเสมอ (แพลตฟอร์มนำส่งแทนร้าน · ตลาดไทยพร้อมไม่มี VAT)
                taxEnabled: {{ $posVatCfg['tax_enabled'] ? 'true' : 'false' }},
                taxPercentage: {{ (float) $posVatCfg['tax_percentage'] }},
                taxInclusive: true,
                serviceChargeEnabled: {{ $settings && $settings->service_charge_enabled ? 'true' : 'false' }},
                serviceChargePercentage: {{ $settings ? ($settings->service_charge_percentage ?? 0) : 0 }},

                // Device info
                deviceCode: '{{ $device->device_code }}',
                deviceId: {{ $device->id }},
                sessionId: {{ $activeSession ? $activeSession->id : 'null' }},

                // ========================================
                // INITIALIZATION
                // ========================================

                async init() {
                    this.calculateTotals();

                    // กรองการ์ดสินค้าทุกครั้งที่คำค้นเปลี่ยน (รวมตอนล้างช่องหลังสแกนเจอ)
                    this.$watch('searchQuery', () => this.searchProducts());

                    const flashInfo = @json(session('info') ?? session('success'));
                    if (flashInfo) this.showNotice(flashInfo);

                    // เริ่มต้น BroadcastChannel สำหรับ Dual Screen
                    this.initBroadcastChannel();

                    // พนักงาน + สิทธิ์มาจากเซิร์ฟเวอร์เท่านั้น (ลบข้อมูลลงเวลาแบบเก่าที่เคยเก็บในเบราว์เซอร์)
                    this.applyStaffState(@js($staffState));
                    localStorage.removeItem('pos_staff');

                    // Listen for fullscreen changes
                    const fullscreenHandler = () => {
                        this.isFullscreen = !!document.fullscreenElement;
                    };

                    document.addEventListener('fullscreenchange', fullscreenHandler);
                    document.addEventListener('webkitfullscreenchange', fullscreenHandler);
                    document.addEventListener('mozfullscreenchange', fullscreenHandler);
                    document.addEventListener('msfullscreenchange', fullscreenHandler);

                    // Initialize barcode reader if available
                    if (typeof ZXing !== 'undefined') {
                        this.codeReader = new ZXing.BrowserMultiFormatReader();
                        try {
                            this.availableCameras = await this.codeReader.listVideoInputDevices();
                        } catch (e) {
                            console.warn('Cannot list cameras:', e);
                        }
                    }

                    // Close menu when pressing Escape
                    document.addEventListener('keydown', (e) => {
                        if (e.key === 'Escape') {
                            if (this.menuOpen) this.menuOpen = false;
                            if (this.showClockModal) this.closeClockModal();
                        }
                    });

                    console.log('🖥️ POS System initialized');
                    console.log('📱 Touch-friendly mode enabled');
                },

                // ========================================
                // CART MANAGEMENT
                // ========================================

                addToCart(product) {
                    const existingIndex = this.cart.findIndex(item => item.id === product.id);

                    if (existingIndex > -1) {
                        this.cart[existingIndex].quantity++;
                    } else {
                        this.cart.push({
                            ...product,
                            quantity: 1
                        });
                    }

                    this.calculateTotals();
                    this.syncToCustomerDisplay();

                    // แตะเลือกสี/ขนาดหลังยิงรหัสสินค้าหลักแล้ว → พร้อมยิงชิ้นต่อไป
                    if (this.pickingOption) {
                        this.pickingOption = false;
                        this.searchQuery = '';
                        this.notice = null;
                        this.$nextTick(() => this.$refs.searchInput?.focus());
                    }

                    // Visual feedback
                    this.playAddSound();
                },

                removeFromCart(index) {
                    this.cart.splice(index, 1);
                    this.calculateTotals();
                    this.syncToCustomerDisplay();
                    if (this.cart.length === 0) this.startNewBill();
                },

                // ตะกร้าว่าง = จบบิลเดิม ลูกค้าคนถัดไปที่ซื้อเหมือนกันต้องเป็นบิลใหม่
                startNewBill() {
                    if (this.saleGuard.abandon()) this.showNotice(POS_UNSURE_BILL, 'error', 12000);
                },

                updateQuantity(index, change) {
                    const newQuantity = this.cart[index].quantity + change;
                    if (newQuantity > 0) {
                        this.cart[index].quantity = newQuantity;
                        this.calculateTotals();
                        this.syncToCustomerDisplay();
                    }
                },

                clearCart() {
                    if (confirm('คุณต้องการล้างรายการทั้งหมดหรือไม่?')) {
                        this.cart = [];
                        this.calculateTotals();
                        this.syncToCustomerDisplay();
                        this.startNewBill();
                    }
                },

                // ========================================
                // CALCULATIONS
                // ========================================

                // คิดเป็นสตางค์สูตรเดียวกับเซิร์ฟเวอร์ (PosSaleService::quote) — ยอดบนจอต้องตรงกับบิลทุกสตางค์
                calculateTotals() {
                    const subtotal = this.cart.reduce((sum, item) => sum + posSatang(item.price) * item.quantity, 0);
                    const discount = Math.min(subtotal, posPercent(subtotal, Math.min(100, Math.max(0, Number(this.discountPercentage) || 0))));
                    const afterDiscount = subtotal - discount;
                    const serviceCharge = this.serviceChargeEnabled ? posPercent(afterDiscount, this.serviceChargePercentage) : 0;

                    this.subtotal = subtotal / 100;
                    this.discount = discount / 100;
                    this.serviceCharge = serviceCharge / 100;
                    this.total = (afterDiscount + serviceCharge) / 100;
                    // VAT รวมในราคาแล้ว ไม่บวกเพิ่มที่หน้าร้าน — แสดงส่วน VAT ที่ถอดจากยอดรวม (7/107) ตามที่เซิร์ฟเวอร์คิด
                    this.tax = this.taxEnabled
                        ? this.total * this.taxPercentage / (100 + this.taxPercentage)
                        : 0;

                    // รายการเปลี่ยน = ยอดเปลี่ยน ต้องยืนยันว่าได้รับเงินใหม่
                    this.paymentReceived = false;

                    if (this.paymentMethod !== 'cash') {
                        this.amountPaid = this.total;
                    }
                },

                setPaymentMethod(method) {
                    this.paymentMethod = method;
                    this.paymentReceived = false;
                },

                normalizeQuantity(item) {
                    item.quantity = Math.max(1, Math.floor(Number(item.quantity) || 1));
                    this.calculateTotals();
                    this.syncToCustomerDisplay();
                },

                get canPay() {
                    if (this.cart.length === 0 || !this.sessionId) return false;

                    return this.paymentMethod === 'cash'
                        ? posSatang(this.amountPaid) >= posSatang(this.total)
                        : this.paymentReceived;
                },

                // ========================================
                // CAMERA / BARCODE SCANNING
                // ========================================

                async toggleCamera() {
                    if (this.cameraActive) {
                        this.stopCamera();
                    } else {
                        await this.startCamera();
                    }
                },

                async startCamera() {
                    if (!this.codeReader) {
                        alert('ระบบสแกนบาร์โค้ดไม่พร้อมใช้งาน');
                        return;
                    }

                    try {
                        this.cameraActive = true;
                        this.scanStatus = 'scanning';

                        const videoElement = this.$refs.cameraVideo;
                        const cameraId = this.availableCameras[this.currentCameraIndex]?.deviceId;

                        await this.codeReader.decodeFromVideoDevice(cameraId, videoElement, (result, err) => {
                            if (result) {
                                this.onBarcodeScanned(result.text);
                            }
                        });

                        console.log('📷 Camera started');
                    } catch (error) {
                        console.error('Camera error:', error);
                        this.cameraActive = false;
                        alert('ไม่สามารถเปิดกล้องได้: ' + error.message);
                    }
                },

                stopCamera() {
                    if (this.codeReader) {
                        this.codeReader.reset();
                    }
                    this.cameraActive = false;
                    this.scanStatus = 'ready';
                    console.log('📷 Camera stopped');
                },

                async switchCamera() {
                    if (this.availableCameras.length > 1) {
                        this.currentCameraIndex = (this.currentCameraIndex + 1) % this.availableCameras.length;
                        this.stopCamera();
                        await this.startCamera();
                    }
                },

                onBarcodeScanned(barcode) {
                    console.log('🔍 Barcode scanned:', barcode);

                    // ค้นหาสินค้าจาก barcode/SKU
                    this.searchQuery = barcode;
                    this.handleBarcodeInput();

                    // เสียง feedback
                    this.playBeepSound();
                },

                handleBarcodeInput() {
                    // ค้นหาสินค้าจาก searchQuery (barcode/SKU)
                    const query = this.searchQuery.trim().toLowerCase();
                    if (!query) return;

                    // ค้นหาจาก products ที่โหลดไว้
                    const found = productsData.find(p =>
                        p.sku?.toLowerCase() === query ||
                        p.barcode?.toLowerCase() === query
                    );

                    if (found) {
                        this.addToCart(found);
                        this.searchQuery = '';
                        this.notice = null;
                        return;
                    }

                    // ไม่มีรหัสตรงตัว — บอกแคชเชียร์เสมอ ห้ามเงียบ
                    this.searchProducts();
                    const label = this.searchQuery.trim();
                    if (productsData.some(p => p.parent_codes.includes(query))) {
                        this.selectedCategory = null;
                        this.pickingOption = true;
                        this.showNotice(`"${label}" มีตัวเลือก แตะเลือกสี/ขนาดที่ลูกค้าต้องการ`, 'info', 6000);
                    } else if (this.searchMatches.size > 0) {
                        this.showNotice(`ไม่มีรหัสที่ตรงกับ "${label}" พอดี — แตะเลือกจาก ${this.searchMatches.size} รายการที่พบ`);
                    } else {
                        this.showNotice(`ไม่พบสินค้า "${label}" — อาจหมดสต็อกหรือยังไม่ได้จัดเข้าหมวดของ POS`, 'error');
                    }

                    // เลือกข้อความเดิมไว้ ให้การสแกนครั้งถัดไปพิมพ์ทับ ไม่ต่อท้ายรหัสที่ไม่พบ
                    if (document.activeElement === this.$refs.searchInput) {
                        this.$refs.searchInput.select();
                    }
                },

                // ========================================
                // FULLSCREEN
                // ========================================

                toggleFullscreen() {
                    const elem = document.documentElement;

                    if (!document.fullscreenElement) {
                        if (elem.requestFullscreen) {
                            elem.requestFullscreen();
                        } else if (elem.webkitRequestFullscreen) {
                            elem.webkitRequestFullscreen();
                        } else if (elem.mozRequestFullScreen) {
                            elem.mozRequestFullScreen();
                        } else if (elem.msRequestFullscreen) {
                            elem.msRequestFullscreen();
                        }
                    } else {
                        if (document.exitFullscreen) {
                            document.exitFullscreen();
                        } else if (document.webkitExitFullscreen) {
                            document.webkitExitFullscreen();
                        } else if (document.mozCancelFullScreen) {
                            document.mozCancelFullScreen();
                        } else if (document.msExitFullscreen) {
                            document.msExitFullscreen();
                        }
                    }
                },

                // ========================================
                // CUSTOMER DISPLAY SYNC
                // ========================================

                // BroadcastChannel สำหรับ real-time sync ระหว่าง tabs
                displayChannel: null,
                customerDisplayWindow: null,

                // เริ่มต้น BroadcastChannel
                initBroadcastChannel() {
                    if ('BroadcastChannel' in window) {
                        this.displayChannel = new BroadcastChannel(`pos_display_${this.deviceCode}`);
                        console.log('📡 BroadcastChannel initialized:', `pos_display_${this.deviceCode}`);
                    }
                },

                syncToCustomerDisplay() {
                    // สร้างข้อมูลสำหรับส่ง
                    const displayData = {
                        action: this.cart.length > 0 ? 'update' : 'clear',
                        items: this.cart.map(item => ({
                            name: item.name,
                            quantity: item.quantity,
                            price: item.price
                        })),
                        subtotal: this.subtotal,
                        discount: this.discount,
                        tax: this.tax,
                        serviceCharge: this.serviceCharge,
                        total: this.total,
                        timestamp: Date.now()
                    };

                    // 1. ส่งผ่าน BroadcastChannel (เร็วที่สุด, same-origin)
                    if (this.displayChannel) {
                        this.displayChannel.postMessage(displayData);
                    }

                    // 2. ส่งผ่าน localStorage (fallback สำหรับ browsers เก่า)
                    localStorage.setItem('pos_customer_display', JSON.stringify(displayData));

                    // 3. ส่งผ่าน API (สำหรับ WebSocket broadcast)
                    this.syncViaAPI(displayData);
                },

                // ========================================
                // MULTI-SCREEN MANAGEMENT
                // ระบบจัดการหน้าจอหลัก/รอง อัตโนมัติ
                // ========================================

                availableScreens: [],
                primaryScreen: null,
                secondaryScreen: null,

                // ตรวจจับหน้าจอที่มีอยู่
                async detectScreens() {
                    if ('getScreenDetails' in window) {
                        try {
                            const screenDetails = await window.getScreenDetails();
                            this.availableScreens = screenDetails.screens;

                            // หาหน้าจอหลัก (ที่มี isPrimary = true หรือ จอที่ใหญ่ที่สุด)
                            this.primaryScreen = this.availableScreens.find(s => s.isPrimary) ||
                                                 this.availableScreens.reduce((a, b) =>
                                                     (a.width * a.height) > (b.width * b.height) ? a : b
                                                 );

                            // หน้าจอรอง = หน้าจอที่ไม่ใช่หลัก
                            this.secondaryScreen = this.availableScreens.find(s => s !== this.primaryScreen);

                            console.log('🖥️ ตรวจพบ', this.availableScreens.length, 'หน้าจอ');
                            console.log('📺 หน้าจอหลัก:', this.primaryScreen?.label || 'Primary');
                            console.log('📺 หน้าจอรอง:', this.secondaryScreen?.label || 'ไม่มี');

                            return true;
                        } catch (error) {
                            console.warn('⚠️ ไม่สามารถใช้ Multi-Screen API:', error.message);
                            return false;
                        }
                    }
                    return false;
                },

                // เปิดหน้าจอ Customer Display ในหน้าต่างใหม่ (รองรับ Multi-Screen)
                async openCustomerDisplay() {
                    const displayUrl = `/pos/customer-display?device_code=${this.deviceCode}&auto_fullscreen=1`;

                    // ปิดหน้าต่างเก่าถ้ามี
                    if (this.customerDisplayWindow && !this.customerDisplayWindow.closed) {
                        this.customerDisplayWindow.focus();
                        // ลอง fullscreen หน้าต่างที่เปิดอยู่
                        this.requestCustomerDisplayFullscreen();
                        return;
                    }

                    // ตรวจจับหน้าจอ
                    const hasMultiScreen = await this.detectScreens();

                    let windowFeatures;
                    if (hasMultiScreen && this.secondaryScreen) {
                        // มีหน้าจอรอง - เปิดบนหน้าจอรองเต็มจอ
                        const screen = this.secondaryScreen;
                        windowFeatures = `left=${screen.availLeft},top=${screen.availTop},width=${screen.availWidth},height=${screen.availHeight},resizable=yes,scrollbars=no,toolbar=no,menubar=no,location=no,status=no`;
                        console.log('🖥️ เปิด Customer Display บนหน้าจอรอง:', screen.label);
                    } else {
                        // หน้าจอเดียว - เปิดเป็น popup ขนาดใหญ่
                        const width = Math.min(1280, screen.availWidth * 0.8);
                        const height = Math.min(800, screen.availHeight * 0.8);
                        const left = (screen.availWidth - width) / 2;
                        const top = (screen.availHeight - height) / 2;
                        windowFeatures = `left=${left},top=${top},width=${width},height=${height},resizable=yes,scrollbars=no,toolbar=no,menubar=no,location=no,status=no`;
                        console.log('🖥️ เปิด Customer Display บนหน้าจอเดียวกัน');
                    }

                    this.customerDisplayWindow = window.open(displayUrl, 'POS_CustomerDisplay', windowFeatures);

                    if (this.customerDisplayWindow) {
                        console.log('🖥️ Customer Display window opened');

                        // รอให้หน้าต่างโหลดเสร็จ แล้วทำ fullscreen
                        this.customerDisplayWindow.addEventListener('load', () => {
                            setTimeout(() => {
                                this.requestCustomerDisplayFullscreen();
                                this.syncToCustomerDisplay();
                            }, 500);
                        });

                        // Fallback ถ้า load event ไม่ทำงาน
                        setTimeout(() => {
                            this.syncToCustomerDisplay();
                        }, 1500);
                    } else {
                        alert('ไม่สามารถเปิดหน้าต่าง Customer Display ได้\nกรุณาอนุญาต popup สำหรับเว็บไซต์นี้');
                    }
                },

                // Request fullscreen สำหรับ Customer Display
                requestCustomerDisplayFullscreen() {
                    if (this.customerDisplayWindow && !this.customerDisplayWindow.closed) {
                        try {
                            // ส่ง message ให้ Customer Display ทำ fullscreen
                            if (this.displayChannel) {
                                this.displayChannel.postMessage({
                                    action: 'requestFullscreen'
                                });
                            }
                        } catch (error) {
                            console.warn('⚠️ ไม่สามารถ request fullscreen:', error.message);
                        }
                    }
                },

                // ทำ Cashier เป็น Fullscreen บนหน้าจอหลัก
                async enterPrimaryFullscreen() {
                    const elem = document.documentElement;
                    try {
                        if ('getScreenDetails' in window && this.primaryScreen) {
                            // ใช้ Fullscreen API พร้อม screen option
                            await elem.requestFullscreen({ screen: this.primaryScreen });
                        } else if (elem.requestFullscreen) {
                            await elem.requestFullscreen();
                        } else if (elem.webkitRequestFullscreen) {
                            await elem.webkitRequestFullscreen();
                        } else if (elem.mozRequestFullScreen) {
                            await elem.mozRequestFullScreen();
                        }
                        console.log('🖥️ Cashier fullscreen บนหน้าจอหลัก');
                    } catch (error) {
                        console.warn('⚠️ ไม่สามารถทำ fullscreen:', error.message);
                    }
                },

                // ส่งข้อมูลการชำระเงินสำเร็จ
                sendTransactionCompleted(transaction) {
                    const completedData = {
                        action: 'completed',
                        transactionId: transaction.id,
                        totalAmount: this.total,
                        amountPaid: this.amountPaid,
                        changeAmount: this.amountPaid - this.total,
                        paymentMethod: this.paymentMethod,
                        totalItems: this.cart.length,
                        timestamp: Date.now()
                    };

                    // ส่งผ่าน BroadcastChannel
                    if (this.displayChannel) {
                        this.displayChannel.postMessage(completedData);
                    }

                    // ส่งผ่าน localStorage
                    localStorage.setItem('pos_customer_display', JSON.stringify(completedData));
                },

                async syncViaAPI(data) {
                    try {
                        await fetch('/pos/api/display/cart/update', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                device_code: this.deviceCode,
                                ...data
                            })
                        });
                    } catch (error) {
                        // Silent fail - localStorage fallback will work
                    }
                },

                // ========================================
                // CHECKOUT
                // ========================================

                async checkout() {
                    // กันกดซ้ำระหว่างรอเซิร์ฟเวอร์
                    if (this.isProcessing || !this.canPay) return;

                    const saleId = this.saleGuard.keyFor(JSON.stringify([this.cart.map(item => [item.id, item.quantity, item.price]), this.total]));
                    if (!saleId) return;

                    this.isProcessing = true;
                    const isCash = this.paymentMethod === 'cash';

                    try {
                        const response = await fetch(@js(route('pos.checkout')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                client_sale_id: saleId,
                                device_id: this.deviceId,
                                session_id: this.sessionId,
                                items: this.cart.map(item => ({
                                    product_id: item.id,
                                    quantity: item.quantity,
                                    price: item.price
                                })),
                                payment_method: this.paymentMethod,
                                payment_confirmed: isCash || this.paymentReceived,
                                amount_paid: isCash ? this.amountPaid : this.total,
                                total_amount: this.total,
                                discount_percentage: this.discountPercentage || 0
                            })
                        });
                        const result = await response.json().catch(() => ({}));
                        this.saleGuard.settle(response, result);

                        if (response.ok && result.success) {
                            this.saleGuard.done();
                            this.saleCompleted(result);
                        } else if (result.code === 'PRICE_CHANGED') {
                            // อัปเดตราคาในตะกร้าให้เลย แล้วให้คนขายแจ้งลูกค้าก่อนกดใหม่
                            this.applyNewPrices(result);
                            alert(result.message);
                        } else if (result.code === 'SESSION_CLOSED') {
                            if (confirm(result.message + '\n\nเปิดกะใหม่ตอนนี้ไหม รายการในตะกร้าจะหาย')) window.location.reload();
                        } else {
                            alert(posErrorText(response, result));
                        }
                    } catch (error) {
                        console.error('Checkout error:', error);
                        this.saleGuard.unknown = true;
                        alert('เน็ตหลุด ยังไม่รู้ว่าบันทึกสำเร็จไหม กดชำระเงินอีกครั้งได้เลย ระบบไม่บันทึกซ้ำ');
                    } finally {
                        this.isProcessing = false;
                    }
                },

                saleCompleted(result) {
                    const sale = result.transaction;
                    const receiptUrl = `/pos/receipt/${sale.id}`;

                    // ส่งข้อมูลชำระเงินสำเร็จไปยัง Customer Display
                    this.sendTransactionCompleted(sale);
                    window.open(receiptUrl, '_blank');

                    this.lastSale = {
                        receipt: sale.receipt_number,
                        total: Number(sale.total_amount).toFixed(2),
                        change: Number(sale.change_amount).toFixed(2),
                        message: result.message,
                        duplicate: !!result.duplicate, // ส่งซ้ำหลังเน็ตหลุด — เป็นบิลเดิม ไม่ใช่บิลใหม่
                        receiptUrl
                    };

                    this.cart = [];
                    this.discountPercentage = 0;
                    this.amountPaid = 0;
                    this.calculateTotals();
                    this.showSuccessModal = true;
                    this.playSuccessSound();
                },

                applyNewPrices(result) {
                    const prices = result.unit_prices || {};
                    [...productsData, ...this.cart].forEach(product => {
                        if (prices[product.id] !== undefined) product.price = Number(prices[product.id]);
                    });
                    if (result.service_charge_percentage !== undefined) {
                        this.serviceChargePercentage = Number(result.service_charge_percentage);
                        this.serviceChargeEnabled = this.serviceChargePercentage > 0;
                    }
                    this.calculateTotals();
                    this.syncToCustomerDisplay();
                },

                // ========================================
                // SEARCH
                // ========================================

                // หาสินค้าที่ชื่อ / SKU / บาร์โค้ด มีคำค้นอยู่ (ไม่สนตัวพิมพ์เล็กใหญ่)
                searchProducts() {
                    const query = this.searchQuery.trim().toLowerCase();

                    this.searchMatches = query === '' ? null : new Set(
                        productsData
                            .filter(p => [p.name, p.sku, p.barcode, ...p.parent_codes].some(value => value?.toLowerCase().includes(query)))
                            .map(p => p.id)
                    );
                },

                // การ์ดแสดงเมื่ออยู่ในหมวดที่เลือก และตรงคำค้น
                isProductVisible(categoryId, productId) {
                    return (this.selectedCategory === null || this.selectedCategory === categoryId)
                        && (this.searchMatches === null || this.searchMatches.has(productId));
                },

                get visibleProductCount() {
                    const ids = this.selectedCategory === null
                        ? productsData.map(p => p.id)
                        : (categoryProductIds[this.selectedCategory] ?? []);

                    return ids.filter(id => this.searchMatches === null || this.searchMatches.has(id)).length;
                },

                get noProductsMessage() {
                    if (this.searchMatches === null) {
                        return this.selectedCategory === null ? 'ยังไม่มีสินค้าให้ขายในเครื่องนี้' : 'ยังไม่มีสินค้าในหมวดนี้';
                    }

                    return `ไม่พบสินค้า "${this.searchQuery.trim()}"` + (this.selectedCategory === null ? '' : ' ในหมวดนี้');
                },

                showNotice(message, type = 'info', ms = 4000) {
                    clearTimeout(this.noticeTimer);
                    this.notice = { type, message };
                    this.noticeTimer = setTimeout(() => { this.notice = null; }, ms);
                },

                // ========================================
                // SOUND EFFECTS
                // ========================================

                playAddSound() {
                    // Simple click sound using Web Audio API
                    try {
                        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                        const oscillator = audioContext.createOscillator();
                        const gainNode = audioContext.createGain();

                        oscillator.connect(gainNode);
                        gainNode.connect(audioContext.destination);

                        oscillator.frequency.value = 800;
                        oscillator.type = 'sine';
                        gainNode.gain.value = 0.1;

                        oscillator.start();
                        oscillator.stop(audioContext.currentTime + 0.1);
                    } catch (e) {
                        // Silent fail
                    }
                },

                playBeepSound() {
                    try {
                        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                        const oscillator = audioContext.createOscillator();
                        const gainNode = audioContext.createGain();

                        oscillator.connect(gainNode);
                        gainNode.connect(audioContext.destination);

                        oscillator.frequency.value = 1000;
                        oscillator.type = 'sine';
                        gainNode.gain.value = 0.2;

                        oscillator.start();
                        oscillator.stop(audioContext.currentTime + 0.15);
                    } catch (e) {
                        // Silent fail
                    }
                },

                playSuccessSound() {
                    try {
                        const audioContext = new (window.AudioContext || window.webkitAudioContext)();
                        const notes = [523.25, 659.25, 783.99]; // C5, E5, G5

                        notes.forEach((freq, i) => {
                            const oscillator = audioContext.createOscillator();
                            const gainNode = audioContext.createGain();

                            oscillator.connect(gainNode);
                            gainNode.connect(audioContext.destination);

                            oscillator.frequency.value = freq;
                            oscillator.type = 'sine';
                            gainNode.gain.value = 0.1;

                            oscillator.start(audioContext.currentTime + i * 0.1);
                            oscillator.stop(audioContext.currentTime + i * 0.1 + 0.2);
                        });
                    } catch (e) {
                        // Silent fail
                    }
                },

                // ========================================
                // DARK MODE
                // ========================================

                toggleDarkMode() {
                    const isDark = document.documentElement.classList.contains('dark');
                    if (isDark) {
                        document.documentElement.classList.remove('dark');
                        localStorage.setItem('darkMode', 'light');
                    } else {
                        document.documentElement.classList.add('dark');
                        localStorage.setItem('darkMode', 'dark');
                    }
                },

                // ========================================
                // STAFF / CLOCK SYSTEM
                // ========================================

                get currentStaff() {
                    return this.staffList.find(person => person.id === this.staffId) || null;
                },

                get isClockedIn() {
                    return this.currentStaff !== null;
                },

                get staffName() {
                    return this.currentStaff?.name || null;
                },

                get staffCode() {
                    return this.currentStaff?.code || null;
                },

                get staffInitial() {
                    return this.staffName ? this.staffName.charAt(0).toUpperCase() : '?';
                },

                // สิทธิ์มาจากเซิร์ฟเวอร์: ร้านไม่มีพนักงานตั้ง PIN = ให้ส่วนลดได้ · มีแล้วแต่ไม่มีใครลงเวลา = ต้องลงเวลาก่อน
                get canDiscount() {
                    return this.hasPermission('discount');
                },

                applyStaffState(state) {
                    this.staffList = state.staff;
                    this.staffId = state.current_id;
                    this.staffPermissions = state.permissions;
                    this.drawerConfirm = state.drawer_confirm;

                    // เปลี่ยนเป็นคนที่ให้ส่วนลดไม่ได้ → ส่วนลดที่คนก่อนใส่ค้างไว้ต้องหาย (เซิร์ฟเวอร์ตรวจซ้ำตอนชำระเงิน)
                    if (!this.canDiscount && this.discountPercentage > 0) {
                        this.discountPercentage = 0;
                        this.calculateTotals();
                    }
                },

                openClockModal() {
                    this.resetClockForm();
                    this.notice = null; // ข้อความครั้งก่อนลอยทับปุ่มล่างของหน้าต่าง
                    this.menuOpen = false; // แถบเมนูอยู่ชั้นบนกว่า ถ้าไม่ปิดจะบังหน้าต่าง PIN
                    // มีพนักงานคนเดียวไม่ต้องให้เลือกชื่อ
                    if (this.staffList.length === 1) this.selectClockStaff(this.staffList[0]);
                    this.showClockModal = true;
                },

                closeClockModal() {
                    this.showClockModal = false;
                    this.resetClockForm();
                },

                resetClockForm() {
                    this.clockStaff = null;
                    this.pinCode = '';
                    this.pinError = '';
                },

                selectClockStaff(person) {
                    this.resetClockForm();
                    this.clockStaff = person;
                    // คนที่ใช้เครื่องนี้อยู่ = จะออกงาน · คนอื่น = เข้างาน หรือสลับมาใช้เครื่อง
                    this.clockAction = person.id === this.staffId ? 'out' : 'in';
                },

                handleNumpad(key) {
                    if (key === '⌫') {
                        // Backspace
                        this.pinCode = this.pinCode.slice(0, -1);
                        this.pinError = '';
                    } else if (key === '✓') {
                        // Submit
                        this.submitPin();
                    } else {
                        // Add digit
                        if (this.pinCode.length < 6) {
                            this.pinCode += key;
                            this.pinError = '';
                        }
                    }
                },

                async submitPin() {
                    if (this.clockBusy || !this.clockStaff) return;

                    if (this.pinCode.length < 4) {
                        this.pinError = 'กรุณาใส่ PIN อย่างน้อย 4 หลัก';
                        return;
                    }

                    const person = this.clockStaff;
                    const action = this.clockAction;
                    this.clockBusy = true;
                    this.pinError = '';

                    let error = null;
                    try {
                        const response = await fetch(@js(route('pos.api.staff.clock')), {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                            },
                            body: JSON.stringify({
                                device_id: this.deviceId,
                                staff_id: person.id,
                                action: action,
                                pin: this.pinCode
                            })
                        });

                        if (response.status === 401 || response.status === 419) {
                            error = 'หมดเวลาการเข้าสู่ระบบ กรุณารีเฟรชหน้านี้';
                        } else {
                            const data = await response.json();
                            if (data.state) this.applyStaffState(data.state);

                            if (response.ok && data.success) {
                                this.closeClockModal();
                                this.showNotice(data.message);
                                action === 'in' ? this.playSuccessSound() : this.playBeepSound();
                            } else {
                                error = response.status < 500 && data.message ? data.message : 'ระบบขัดข้อง กรุณาลองใหม่';
                            }
                        }
                    } catch (e) {
                        console.error('Clock request failed:', e);
                        error = 'เชื่อมต่อไม่ได้ ยังไม่แน่ใจว่าลงเวลาสำเร็จ กรุณารีเฟรชหน้านี้เพื่อตรวจสอบ';
                    } finally {
                        this.clockBusy = false;
                    }

                    if (!error) return;

                    this.pinCode = '';
                    if (this.showClockModal) {
                        this.pinError = error;
                    } else {
                        // ปิดหน้าต่างไปก่อนผลกลับมา — ต้องยังรู้ผล
                        this.showNotice(error, 'error');
                    }
                },

                // ========================================
                // PERMISSIONS
                // ========================================

                hasPermission(permission) {
                    // Admin always has all permissions
                    if (this.staffPermissions.includes('all')) {
                        return true;
                    }
                    return this.staffPermissions.includes(permission);
                },

                showPermissionDenied() {
                    this.showPermissionToast = true;
                    setTimeout(() => {
                        this.showPermissionToast = false;
                    }, 3000);
                }
            };
        }
    </script>
</body>
</html>
