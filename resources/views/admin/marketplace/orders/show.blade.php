@extends('layouts.admin-v3')

@section('title', 'รายละเอียดออเดอร์ - ' . $order->external_order_id)

@push('styles')
<style>
    @keyframes float {
        0%, 100% { transform: translateY(0px) rotate(0deg); }
        50% { transform: translateY(-20px) rotate(5deg); }
    }
    .float-animation {
        animation: float 6s ease-in-out infinite;
    }
</style>
@endpush

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute top-0 right-0 w-64 h-64 rounded-full blur-3xl animate-pulse bg-white/15"></div>
        <div class="absolute bottom-0 left-0 w-48 h-48 rounded-full blur-3xl animate-pulse bg-tr-info-soft" style="animation-delay: 2s;"></div>

        {{-- Floating Icon --}}
        <div class="absolute right-8 top-1/2 -translate-y-1/2 hidden lg:block">
            <div class="w-32 h-32 rounded-xl flex items-center justify-center float-animation bg-white/15">
                <i class="fas fa-receipt text-5xl text-white/80"></i>
            </div>
        </div>

        <div class="relative">
            {{-- Back Button --}}
            <a href="{{ route('admin.marketplace.orders.index') }}"
               class="inline-flex items-center gap-2 text-white/80 hover:text-white transition mb-4">
                <i class="fas fa-arrow-left"></i>
                <span>กลับไปรายการ</span>
            </a>

            <h1 class="text-2xl font-bold text-white mb-2">ออเดอร์ #{{ $order->external_order_id }}</h1>
            <p class="text-white/80 font-mono">{{ $order->order_number }}</p>

            {{-- Status Badges --}}
            <div class="flex flex-wrap items-center gap-2 mt-4">
                @php
                    $statusConfig = [
                        'pending' => ['bg' => 'bg-tr-warning-fill', 'label' => 'รอดำเนินการ'],
                        'processing' => ['bg' => 'bg-tr-info-fill', 'label' => 'กำลังดำเนินการ'],
                        'shipped' => ['bg' => 'bg-tr-navy', 'label' => 'จัดส่งแล้ว'],
                        'delivered' => ['bg' => 'bg-tr-info-fill', 'label' => 'ส่งถึงแล้ว'],
                        'completed' => ['bg' => 'bg-tr-success-fill', 'label' => 'สำเร็จ'],
                        'cancelled' => ['bg' => 'bg-tr-danger-fill', 'label' => 'ยกเลิก'],
                    ];
                    $currentStatus = $statusConfig[$order->order_status] ?? $statusConfig['pending'];
                @endphp
                <span class="px-4 py-1.5 {{ $currentStatus['bg'] }} text-white rounded-full text-sm font-medium">
                    {{ $currentStatus['label'] }}
                </span>

                @if($order->platform)
                    <span class="px-4 py-1.5 rounded-full text-sm font-medium @if($order->platform->slug == 'lazada') text-white bg-tr-warning-fill @elseif($order->platform->slug == 'shopee') text-white bg-tr-danger-fill @elseif($order->platform->slug == 'tiktok') text-white bg-tr-navy @else text-white bg-white/15 @endif">
                        {{ $order->platform->name }}
                    </span>
                @endif

                @if($order->commission_status)
                    @php
                        $commissionConfig = [
                            'pending' => ['bg' => 'bg-tr-surface', 'label' => 'รอคำนวณ'],
                            'calculated' => ['bg' => 'bg-tr-warning-fill', 'label' => 'คำนวณแล้ว'],
                            'approved' => ['bg' => 'bg-tr-info-fill', 'label' => 'อนุมัติแล้ว'],
                            'paid' => ['bg' => 'bg-tr-success-fill', 'label' => 'จ่ายแล้ว'],
                        ];
                        $commStatus = $commissionConfig[$order->commission_status] ?? $commissionConfig['pending'];
                    @endphp
                    <span class="px-4 py-1.5 {{ $commStatus['bg'] }} text-white rounded-full text-sm font-medium">
                        คอมมิชชั่น: {{ $commStatus['label'] }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    @php
        // ── หลักฐานจากลาซาด้า ─────────────────────────────────────────────
        // order_data ถูกเขียนโดย LazadaConversionSyncService ทุกครั้งที่ซิงก์
        //   - lazada_raw = แถวดิบจาก /marketing/conversion/report (ไม่แก้ไข)
        //   - _sync_meta = ผลด่านตรวจ 7 ข้อ + ค่าที่ map ได้ + เหตุผล
        // นี่คือสิ่งที่คนต้องอ่านก่อนกดอนุมัติ/จ่ายเงิน
        $orderData = is_array($order->order_data) ? $order->order_data : [];
        $syncMeta = is_array($orderData['_sync_meta'] ?? null) ? $orderData['_sync_meta'] : [];
        $lazadaRaw = $orderData['lazada_raw'] ?? null;
        $gateChecks = is_array($syncMeta['gate'] ?? null) ? $syncMeta['gate'] : [];
        $mappedValues = is_array($syncMeta['mapped'] ?? null) ? $syncMeta['mapped'] : [];

        // ผ่านครบทุกข้อหรือไม่ (ไม่มีผลตรวจเลย = ยังไม่ผ่าน)
        $gatePassed = $gateChecks !== [] && count(array_filter($gateChecks)) === count($gateChecks);

        $gateLabels = [
            'mapping_verified' => 'แอดมินยืนยันชื่อฟิลด์ของรายงานแล้ว',
            'settled' => 'ลาซาด้าเคลียร์ค่าคอมให้เราแล้ว',
            'payout_positive' => 'มียอดค่าคอมมากกว่า 0',
            'attributed' => 'ระบุตัวผู้แนะนำได้จาก click log',
            'real_order_id' => 'มีเลขออเดอร์จริงจากลาซาด้า',
            'order_time_known' => 'อ่านเวลาออเดอร์ได้',
            'currency_ok' => 'สกุลเงินเป็นบาท (THB)',
        ];

        $mappedLabels = [
            'orderId' => 'เลขออเดอร์',
            'productId' => 'รหัสสินค้า',
            'payout' => 'ค่าคอมที่เคลียร์แล้ว',
            'amount' => 'ยอดออเดอร์',
            'status' => 'สถานะจากลาซาด้า',
            'time' => 'เวลาออเดอร์',
            'currency' => 'สกุลเงิน',
        ];

        // แปลงค่าเป็นข้อความอ่านง่าย (null = ยังไม่รู้ค่า ห้ามแสดงเป็น 0)
        $mappedRows = [];
        foreach ($mappedValues as $mKey => $mVal) {
            if ($mVal === null || $mVal === '') {
                $mText = '— (ไม่รู้ค่า)';
            } elseif (is_bool($mVal)) {
                $mText = $mVal ? 'ใช่' : 'ไม่ใช่';
            } elseif (is_scalar($mVal)) {
                $mText = (string) $mVal;
            } else {
                $mText = (string) json_encode($mVal, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $mappedRows[] = ['label' => $mappedLabels[$mKey] ?? $mKey, 'text' => $mText];
        }

        $rawJson = $lazadaRaw === null
            ? null
            : (string) json_encode($lazadaRaw, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $metaJson = $syncMeta === []
            ? null
            : (string) json_encode($syncMeta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $hasEvidence = $syncMeta !== [] || $lazadaRaw !== null;
    @endphp

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- ══════════════════════════════════════════════════════════
                 หลักฐานจากลาซาด้า — อ่านก่อนอนุมัติ/จ่ายเงินทุกครั้ง
                 ══════════════════════════════════════════════════════════ --}}
            @if($hasEvidence)
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-warning-soft">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-shield-halved text-tr-warning"></i>
                            หลักฐานจากลาซาด้า
                        </h3>
                        <p class="text-sm text-tr-muted mt-1">
                            ค่าคอมจ่ายได้ต่อเมื่อลูกค้าชำระเงินเสร็จ และลาซาด้าโอนค่าคอมให้เราจริงเท่านั้น
                        </p>
                    </div>

                    <div class="p-6 space-y-5">
                        {{-- สรุปผลด่านตรวจ --}}
                        @if($gatePassed)
                            <div class="flex items-start gap-3 p-4 rounded-xl border border-tr-success bg-tr-success-soft">
                                <i class="fas fa-circle-check text-tr-success mt-0.5"></i>
                                <div class="text-sm text-tr-success">
                                    <p class="font-semibold">ผ่านด่านตรวจครบทุกข้อ</p>
                                    <p>{{ $syncMeta['gate_reason'] ?? 'ผ่านครบทุกข้อ' }}</p>
                                </div>
                            </div>
                        @else
                            <div class="flex items-start gap-3 p-4 rounded-xl border border-tr-danger bg-tr-danger-soft">
                                <i class="fas fa-triangle-exclamation text-tr-danger mt-0.5"></i>
                                <div class="text-sm text-tr-danger">
                                    <p class="font-semibold">ยังไม่ผ่านด่านตรวจ — ยังจ่ายค่าคอมไม่ได้</p>
                                    <p>{{ $syncMeta['gate_reason'] ?? 'ไม่พบผลด่านตรวจในออเดอร์นี้' }}</p>
                                </div>
                            </div>
                        @endif

                        {{-- เตือนเรื่องชื่อฟิลด์ที่ยังเป็นการเดา --}}
                        @if(!empty($syncMeta['mapping_fields_are_guessed']))
                            <div class="flex items-start gap-3 p-4 rounded-xl border border-tr-warning bg-tr-warning-soft">
                                <i class="fas fa-circle-question text-tr-warning mt-0.5"></i>
                                <div class="text-sm text-tr-warning">
                                    <p class="font-semibold">ชื่อฟิลด์ของรายงานยังไม่ได้ยืนยัน</p>
                                    <p>ตัวเลขทั้งหมดด้านล่างมาจากการ “เดาชื่อฟิลด์” — ต้องเทียบกับแถวดิบก่อนเชื่อ</p>
                                </div>
                            </div>
                        @endif

                        {{-- รายการผลตรวจทีละข้อ --}}
                        @if($gateChecks !== [])
                            <div>
                                <p class="text-xs font-bold uppercase text-tr-muted mb-3">ผลตรวจทีละข้อ</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                    @foreach($gateChecks as $checkKey => $checkOk)
                                        <div class="flex items-start gap-2 p-3 rounded-xl bg-tr-sunken">
                                            <span class="mt-0.5">{{ $checkOk ? '✅' : '❌' }}</span>
                                            <span class="text-sm {{ $checkOk ? 'text-tr-ink' : 'text-tr-danger font-medium' }}">
                                                {{ $gateLabels[$checkKey] ?? $checkKey }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- ค่าที่ map ได้จากแถวดิบ --}}
                        @if($mappedRows !== [])
                            <div>
                                <p class="text-xs font-bold uppercase text-tr-muted mb-3">ค่าที่อ่านได้จากแถวดิบ</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                    @foreach($mappedRows as $row)
                                        <div class="flex items-center justify-between gap-3 p-3 rounded-xl bg-tr-sunken">
                                            <span class="text-sm text-tr-muted">{{ $row['label'] }}</span>
                                            <span class="text-sm font-semibold text-tr-ink break-all text-right">{{ $row['text'] }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- เหตุผลการจับคู่ผู้แนะนำ + ร่องรอยการซิงก์ --}}
                        <div class="grid grid-cols-1 gap-2">
                            @if(!empty($syncMeta['attribution_reason']))
                                <div class="p-3 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">การจับคู่ผู้แนะนำ</p>
                                    <p class="text-sm text-tr-ink">{{ $syncMeta['attribution_reason'] }}</p>
                                </div>
                            @endif
                            @if(!empty($syncMeta['synced_at']) || !empty($syncMeta['source']))
                                <div class="p-3 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">ที่มาของข้อมูล</p>
                                    <p class="text-sm font-mono text-tr-ink break-all">{{ $syncMeta['source'] ?? '-' }}</p>
                                    <p class="text-xs text-tr-muted mt-1">ซิงก์เมื่อ {{ $syncMeta['synced_at'] ?? '-' }}</p>
                                </div>
                            @endif
                            @if(!empty($syncMeta['synthetic_order_id']))
                                <div class="p-3 rounded-xl text-sm text-tr-warning bg-tr-warning-soft">
                                    <i class="fas fa-triangle-exclamation mr-1"></i>
                                    เลขออเดอร์นี้ระบบสร้างขึ้นเอง (ลาซาด้าไม่ได้ส่งเลขออเดอร์มา) — ห้ามอนุมัติอัตโนมัติ
                                </div>
                            @endif
                        </div>

                        {{-- แถวดิบ / ผลตรวจฉบับเต็ม --}}
                        @if($rawJson !== null)
                            <details class="group rounded-xl overflow-hidden bg-tr-sunken">
                                <summary class="cursor-pointer select-none px-4 py-3 text-sm font-semibold text-tr-ink flex items-center gap-2">
                                    <i class="fas fa-chevron-right transition-transform group-open:rotate-90"></i>
                                    แถวดิบจากลาซาด้า (lazada_raw)
                                </summary>
                                <div class="px-4 pb-4">
                                    <pre class="overflow-x-auto text-xs leading-relaxed p-4 rounded-lg text-white/80 bg-tr-navy">{{ $rawJson }}</pre>
                                </div>
                            </details>
                        @endif

                        @if($metaJson !== null)
                            <details class="group rounded-xl overflow-hidden bg-tr-sunken">
                                <summary class="cursor-pointer select-none px-4 py-3 text-sm font-semibold text-tr-ink flex items-center gap-2">
                                    <i class="fas fa-chevron-right transition-transform group-open:rotate-90"></i>
                                    ผลตรวจฉบับเต็ม (_sync_meta)
                                </summary>
                                <div class="px-4 pb-4">
                                    <pre class="overflow-x-auto text-xs leading-relaxed p-4 rounded-lg text-white/80 bg-tr-navy">{{ $metaJson }}</pre>
                                </div>
                            </details>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Customer Info Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-user text-tr-info"></i>
                        ข้อมูลลูกค้า
                    </h3>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">ชื่อลูกค้า</p>
                            <p class="font-semibold text-tr-ink">{{ $order->customer_name ?? '-' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">อีเมล</p>
                            <p class="font-semibold text-tr-ink">{{ $order->customer_email ?? '-' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">โทรศัพท์</p>
                            <p class="font-semibold text-tr-ink">{{ $order->customer_phone ?? '-' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Tracking Number</p>
                            <p class="font-mono font-semibold text-tr-info">{{ $order->tracking_number ?? '-' }}</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Order Items Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-shopping-basket text-tr-gold-ink"></i>
                        รายการสินค้า
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    @forelse($order->items as $item)
                        <div class="flex items-center gap-4 p-4 rounded-xl hover:bg-tr-sunken transition group bg-tr-sunken">
                            <div class="w-20 h-20 rounded-xl overflow-hidden flex-shrink-0 shadow bg-tr-raised">
                                @if($item->product_image_url)
                                    <img src="{{ $item->product_image_url }}" alt="{{ $item->product_name }}"
                                         class="w-full h-full object-cover transition-transform duration-300">
                                @else
                                    <div class="w-full h-full flex items-center justify-center text-tr-muted">
                                        <i class="fas fa-box text-2xl"></i>
                                    </div>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-tr-ink truncate">{{ $item->product_name }}</p>
                                @if($item->variant_name)
                                    <p class="text-sm text-tr-muted">{{ $item->variant_name }}</p>
                                @endif
                                <p class="text-sm text-tr-muted mt-1">
                                    ฿{{ number_format($item->unit_price, 2) }} × {{ $item->quantity }}
                                </p>
                            </div>
                            <div class="text-right">
                                <p class="font-bold text-lg text-tr-ink">฿{{ number_format($item->total_amount, 2) }}</p>
                                @if($item->discount_amount > 0)
                                    <p class="text-sm text-tr-success">
                                        <i class="fas fa-tag mr-1"></i>-฿{{ number_format($item->discount_amount, 2) }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-8">
                            <div class="w-16 h-16 mx-auto rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                <i class="fas fa-box-open text-tr-muted text-2xl"></i>
                            </div>
                            <p class="text-tr-muted">ไม่มีรายการสินค้า</p>
                        </div>
                    @endforelse

                    {{-- Order Summary --}}
                    <div class="mt-6 pt-6 border-t border-tr-border">
                        <div class="rounded-xl p-4 space-y-3 bg-tr-raised">
                            <div class="flex justify-between text-sm">
                                <span class="text-tr-muted">ยอดสินค้า</span>
                                <span class="text-tr-ink">฿{{ number_format($order->subtotal ?? $order->total_amount, 2) }}</span>
                            </div>
                            @if($order->shipping_fee > 0)
                                <div class="flex justify-between text-sm">
                                    <span class="text-tr-muted">ค่าจัดส่ง</span>
                                    <span class="text-tr-ink">฿{{ number_format($order->shipping_fee, 2) }}</span>
                                </div>
                            @endif
                            @if($order->discount_amount > 0)
                                <div class="flex justify-between text-sm">
                                    <span class="text-tr-muted">ส่วนลด</span>
                                    <span class="text-tr-success">-฿{{ number_format($order->discount_amount, 2) }}</span>
                                </div>
                            @endif
                            <div class="flex justify-between text-xl font-bold pt-3 border-t border-tr-border">
                                <span class="text-tr-ink">ยอดรวม</span>
                                <span class="text-tr-ink">
                                    ฿{{ number_format($order->total_amount, 2) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Commissions Card --}}
            @if($order->commissions->count() > 0)
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-success-soft">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-coins text-tr-success"></i>
                            คอมมิชชั่น
                        </h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-tr-sunken">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase">ผู้รับ</th>
                                    <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">ประเภท</th>
                                    <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">Level</th>
                                    <th class="px-6 py-3 text-right text-xs font-semibold text-tr-muted uppercase">จำนวน</th>
                                    <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">สถานะ</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-tr-line">
                                @foreach($order->commissions as $commission)
                                    <tr class="hover:bg-tr-sunken transition">
                                        <td class="px-6 py-4">
                                            <div class="flex items-center gap-3">
                                                <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink text-xs font-bold bg-tr-raised border border-tr-gold-line">
                                                    {{ strtoupper(substr($commission->user->name ?? 'U', 0, 1)) }}
                                                </div>
                                                <span class="text-sm text-tr-ink">{{ $commission->user->name ?? '-' }}</span>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-center text-sm text-tr-muted">
                                            {{ $commission->commission_type }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            @if($commission->mlm_level)
                                                <span class="px-2 py-1 text-tr-gold-ink rounded text-xs font-medium bg-tr-raised">
                                                    Level {{ $commission->mlm_level }}
                                                </span>
                                            @else
                                                <span class="text-tr-muted">-</span>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-right font-bold text-tr-success">
                                            ฿{{ number_format($commission->commission_amount, 2) }}
                                        </td>
                                        <td class="px-6 py-4 text-center">
                                            @if($commission->status == 'paid')
                                                <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">จ่ายแล้ว</span>
                                            @elseif($commission->status == 'approved')
                                                <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">อนุมัติ</span>
                                            @else
                                                <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">{{ $commission->status }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Actions Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-cog text-tr-info"></i>
                        การจัดการ
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    @if($order->commission_status === 'pending')
                        <button type="button" onclick="calculateCommission()"
                                class="w-full px-4 py-3 text-white rounded-xl transition-all font-medium flex items-center justify-center gap-2 bg-tr-success-fill">
                            <i class="fas fa-calculator"></i>
                            <span>คำนวณคอมมิชชั่น</span>
                        </button>
                    @endif

                    <form action="{{ route('admin.marketplace.orders.update-status', $order) }}" method="POST" class="space-y-3">
                        @csrf
                        @method('PUT')

                        <label class="block text-sm font-medium text-tr-ink">อัพเดทสถานะ</label>
                        <select name="order_status"
                                class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                            <option value="pending" {{ $order->order_status == 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                            <option value="processing" {{ $order->order_status == 'processing' ? 'selected' : '' }}>กำลังดำเนินการ</option>
                            <option value="shipped" {{ $order->order_status == 'shipped' ? 'selected' : '' }}>จัดส่งแล้ว</option>
                            <option value="delivered" {{ $order->order_status == 'delivered' ? 'selected' : '' }}>ส่งถึงแล้ว</option>
                            <option value="completed" {{ $order->order_status == 'completed' ? 'selected' : '' }}>สำเร็จ</option>
                            <option value="cancelled" {{ $order->order_status == 'cancelled' ? 'selected' : '' }}>ยกเลิก</option>
                        </select>

                        <button type="submit"
                                class="w-full px-4 py-3 rounded-xl transition-all font-medium flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-save"></i>
                            <span>บันทึก</span>
                        </button>
                    </form>
                </div>
            </div>

            {{-- Affiliate Info Card --}}
            @if($order->affiliateUser || $order->affiliateLink)
                <div class="overflow-hidden tr-card">
                    <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                        <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                            <i class="fas fa-user-tag text-tr-gold-ink"></i>
                            ข้อมูล Affiliate
                        </h3>
                    </div>
                    <div class="p-6 space-y-4">
                        @if($order->affiliateUser)
                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1">ผู้แนะนำ</p>
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full flex items-center justify-center text-tr-gold-ink text-sm font-bold bg-tr-raised border border-tr-gold-line">
                                        {{ strtoupper(substr($order->affiliateUser->name, 0, 1)) }}
                                    </div>
                                    <span class="font-semibold text-tr-ink">{{ $order->affiliateUser->name }}</span>
                                </div>
                            </div>
                        @endif
                        @if($order->affiliateLink)
                            <div class="p-4 rounded-xl bg-tr-sunken">
                                <p class="text-sm text-tr-muted mb-1">ลิงก์ Affiliate</p>
                                <p class="font-mono text-sm text-tr-info break-all">{{ $order->affiliateLink->short_code }}</p>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Order Info Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-info-circle text-tr-muted"></i>
                        ข้อมูลออเดอร์
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">บัญชี</p>
                        <p class="font-semibold text-tr-ink">{{ $order->account->account_name ?? '-' }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">วันที่สั่งซื้อ</p>
                        <p class="font-semibold text-tr-ink">
                            {{ $order->ordered_at ? \Carbon\Carbon::parse($order->ordered_at)->format('d/m/Y H:i') : '-' }}
                        </p>
                    </div>
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">Sync เมื่อ</p>
                        <p class="font-semibold text-tr-ink">{{ $order->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Toast Notification --}}
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden">
    <div class="flex items-center gap-3 px-6 py-4 rounded-xl" id="toast-content">
        <i id="toast-icon" class="fas"></i>
        <span id="toast-message"></span>
    </div>
</div>

@push('scripts')
<script>
    function showToast(message, type = 'success') {
        const toast = document.getElementById('toast');
        const content = document.getElementById('toast-content');
        const icon = document.getElementById('toast-icon');
        const msg = document.getElementById('toast-message');

        content.className = 'flex items-center gap-3 px-6 py-4 rounded-xl shadow-lg ';
        icon.className = 'fas ';

        if (type === 'success') {
            content.className += 'text-white bg-tr-success-fill';
            icon.className += 'fa-check-circle';
        } else if (type === 'error') {
            content.className += 'text-white bg-tr-danger-fill';
            icon.className += 'fa-exclamation-circle';
        }

        msg.textContent = message;
        toast.classList.remove('hidden');
        setTimeout(() => toast.classList.add('hidden'), 4000);
    }

    function calculateCommission() {
        if (!confirm('ต้องการคำนวณคอมมิชชั่นสำหรับออเดอร์นี้?')) return;

        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>กำลังคำนวณ...</span>';

        fetch(`{{ route('admin.marketplace.orders.calculate-commission', $order) }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('เกิดข้อผิดพลาด: ' + error.message, 'error'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }
</script>
@endpush
@endsection
