@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'จัดการการจัดส่ง #' . $order->order_number)

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'info' => 'var(--tr-info)',
    ];
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
    $row = 'display:flex; justify-content:space-between; gap:12px; font-size:13px; padding:6px 0;';
    $shipping = \App\Services\Shop\ShopPresenter::shipping($order);
    $unreadCount = $order->messages->where('is_read', false)->where('sender_type', '!=', 'admin')->count();
    $trackingLink = ($order->tracking_number && $order->shippingProvider) ? $order->shippingProvider->getTrackingLink($order->tracking_number) : null;
    $historyStatuses = [
        'processing' => 'กำลังเตรียมสินค้า',
        'shipped' => 'จัดส่งแล้ว',
        'in_transit' => 'อยู่ระหว่างขนส่ง',
        'out_for_delivery' => 'กำลังนำส่ง',
        'delivered' => 'ส่งถึงแล้ว',
        'pending' => 'รอดำเนินการ',
    ];
@endphp

@section('content')
<div class="flex flex-col gap-[18px]"
     x-data="{ tab: @js(request('tab') === 'chat' ? 'chat' : 'tracking'), readMarked: false,
               openChat() {
                   this.tab = 'chat';
                   if (this.readMarked) return;
                   this.readMarked = true;
                   fetch(@js(route('admin.ecommerce.orders.messages.read', $order)), {
                       method: 'POST',
                       headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' }
                   }).catch(() => {});
               } }"
     x-init="if (tab === 'chat') { tab = 'tracking'; openChat(); }">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header :title="'จัดการการจัดส่ง #'.($order->order_number)" icon="fa-truck-fast" :sub="'สถานะ: '.($order->status_label).' · ลูกค้า: '.($order->user?->name ?? 'ไม่ระบุ')">
        <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="tr-btn"><i class="fas fa-receipt" aria-hidden="true"></i> รายละเอียดออเดอร์</a>
            <a href="{{ route('admin.ecommerce.orders.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> รายการออเดอร์</a>
    </x-royal.page-header>

    {{-- ===== แท็บ ===== --}}
    <div class="tp-card tp-inset-sm !p-[6px] flex !gap-[6px] !max-w-[420px]">
        <button type="button" class="tp-seg" @click="tab = 'tracking'" :style="{ background: tab === 'tracking' ? 'var(--card-bg)' : '', boxShadow: tab === 'tracking' ? 'var(--raise)' : '' }">
            <i class="fas fa-truck"></i> ข้อมูลการจัดส่ง
        </button>
        <button type="button" class="tp-seg" @click="openChat()" :style="{ background: tab === 'chat' ? 'var(--card-bg)' : '', boxShadow: tab === 'chat' ? 'var(--raise)' : '' }">
            <i class="fas fa-comments"></i> แชทกับลูกค้า
            @if($unreadCount > 0)<span class="tp-pill tp-pill-gold tp-num !ml-[4px]">{{ $unreadCount }}</span>@endif
        </button>
    </div>

    {{-- ===== แท็บจัดส่ง ===== --}}
    <div x-show="tab === 'tracking'" class="flex flex-col gap-[16px]">
        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-[16px]">
            {{-- ฟอร์มเลขพัสดุ --}}
            <div class="tp-card">
                <div class="tp-section-h !mb-[12px]"><i class="fas fa-barcode [color:var(--accent1)]"></i> ข้อมูลพัสดุ</div>
                <form method="POST" action="{{ route('admin.ecommerce.orders.tracking.update', $order) }}" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">บริษัทขนส่ง <span class="[color:var(--tr-danger)]">*</span></label>
                    <select name="shipping_provider_id" class="tp-input" required>
                        <option value="">-- เลือกบริษัทขนส่ง --</option>
                        @foreach($shippingProviders as $provider)
                            <option value="{{ $provider->id }}" @selected((int) old('shipping_provider_id', $order->shipping_provider_id) === (int) $provider->id)>
                                {{ $provider->name }}{{ $provider->name_en ? ' ('.$provider->name_en.')' : '' }}
                            </option>
                        @endforeach
                    </select>

                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">หมายเลขพัสดุ <span class="[color:var(--tr-danger)]">*</span></label>
                    <input type="text" name="tracking_number" class="tp-input tp-num" maxlength="100" required
                           value="{{ old('tracking_number', $order->tracking_number) }}" placeholder="เช่น TH1234567890">

                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">วันที่คาดว่าจะถึง</label>
                    <input type="date" name="estimated_delivery_at" class="tp-input"
                           value="{{ old('estimated_delivery_at', $order->estimated_delivery_at?->format('Y-m-d')) }}">

                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">เพิ่มบันทึกของแอดมิน <span class="font-medium">(ต่อท้ายประวัติเดิม)</span></label>
                    @if($order->admin_notes)
                        <div class="tp-well ![padding:10px_12px] !mb-[8px] !text-[12px] !text-tr-muted !whitespace-pre-wrap ![overflow-wrap:anywhere] !max-h-[140px] !overflow-auto">{{ $order->admin_notes }}</div>
                    @endif
                    <textarea name="admin_notes" rows="3" maxlength="500" class="tp-input" placeholder="ไม่บังคับ — ข้อความใหม่จะต่อท้ายบันทึกเดิม">{{ old('admin_notes') }}</textarea>

                    <button type="submit" class="tp-btn tp-btn-primary !w-full !mt-[12px]" :disabled="busy">
                        <i class="fas fa-floppy-disk"></i> บันทึกข้อมูลการจัดส่ง
                    </button>
                    <div class="text-[11.5px] text-tr-muted mt-[8px]">ออเดอร์ที่ยังไม่ส่งจะเปลี่ยนเป็น "จัดส่งแล้ว" อัตโนมัติ</div>
                </form>
            </div>

            {{-- สรุปการจัดส่ง --}}
            <div class="flex flex-col gap-[16px]">
                <div class="tp-card">
                    <div class="tp-section-h !mb-[10px]"><i class="fas fa-box [color:var(--accent1)]"></i> สถานะปัจจุบัน</div>
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">สถานะ</span><span class="tp-pill tp-pill-soft">{{ $order->status_label }}</span></div>
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">เลขพัสดุ</span><span class="tp-num font-bold">{{ $order->tracking_number ?: '-' }}</span></div>
                    <div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ขนส่ง</span><span>{{ $order->shippingProvider?->name ?? ($order->shipping_provider ?: '-') }}</span></div>
                    @if($order->shipped_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">ส่งเมื่อ</span><span class="tp-num">{{ $order->shipped_at->format('d/m/Y H:i') }}</span></div>@endif
                    @if($order->estimated_delivery_at)<div class="flex justify-between gap-[12px] text-[13px] [padding:6px_0]"><span class="text-tr-muted">คาดว่าถึง</span><span class="tp-num">{{ $order->estimated_delivery_at->format('d/m/Y') }}</span></div>@endif
                    @if($trackingLink)
                        <a href="{{ $trackingLink }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm !mt-[8px]"><i class="fas fa-up-right-from-square"></i> เปิดหน้าติดตามของขนส่ง</a>
                    @endif
                </div>

                <div class="tp-card">
                    <div class="tp-section-h !mb-[10px]"><i class="fas fa-location-dot [color:var(--accent1)]"></i> ที่อยู่จัดส่ง</div>
                    @if($shipping)
                        <div class="text-[13px] [line-height:1.7]">
                            <div class="font-bold">{{ $shipping['name'] ?? '-' }} <span class="tp-num font-medium text-tr-muted">{{ $shipping['phone'] ?? '' }}</span></div>
                            <div>{{ $shipping['full_address'] ?? trim(implode(' ', array_filter([$shipping['address'] ?? null, $shipping['address_line_2'] ?? null, $shipping['subdistrict'] ?? null, $shipping['district'] ?? null, $shipping['province'] ?? null, $shipping['postal_code'] ?? null]))) }}</div>
                        </div>
                    @elseif($order->shippingAddress)
                        <div class="text-[13px] [line-height:1.7]">
                            <div class="font-bold">{{ $order->shippingAddress->recipient_name }} <span class="tp-num font-medium text-tr-muted">{{ $order->shippingAddress->phone_number }}</span></div>
                            <div>{{ $order->shippingAddress->full_address }}</div>
                        </div>
                    @else
                        <div class="text-[13px] text-tr-muted">ไม่มีข้อมูลที่อยู่จัดส่ง</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr))] gap-[16px]">
            {{-- เพิ่มประวัติ --}}
            <div class="tp-card">
                <div class="tp-section-h !mb-[12px]"><i class="fas fa-plus [color:var(--accent1)]"></i> เพิ่มประวัติการจัดส่ง</div>
                <form method="POST" action="{{ route('admin.ecommerce.orders.tracking.history', $order) }}"
                      x-data="{ st: 'in_transit', busy: false }"
                      :data-confirm="st === 'delivered' ? 'ยืนยันว่าสินค้าส่งถึงลูกค้าแล้ว? ระบบจะเปลี่ยนสถานะออเดอร์เป็น ส่งถึงแล้ว' : null" @submit="busy = true">
                    @csrf
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px]">สถานะ <span class="[color:var(--tr-danger)]">*</span></label>
                    <select name="status" x-model="st" class="tp-input" required>
                        @foreach($historyStatuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">รายละเอียด <span class="[color:var(--tr-danger)]">*</span></label>
                    <textarea name="description" rows="3" maxlength="500" required class="tp-input" placeholder="เช่น สินค้าถึงศูนย์กระจายสินค้า กรุงเทพฯ"></textarea>
                    <label class="block text-[12px] text-tr-muted font-semibold mb-[6px] mt-[12px]">สถานที่</label>
                    <input type="text" name="location" maxlength="255" class="tp-input" placeholder="เช่น ศูนย์กระจายสินค้า กรุงเทพฯ">
                    <button type="submit" class="tp-btn tp-btn-primary !w-full !mt-[12px]" :disabled="busy"><i class="fas fa-plus"></i> เพิ่มประวัติ</button>
                </form>
            </div>

            {{-- ไทม์ไลน์ --}}
            <div class="tp-card">
                <div class="tp-section-h !mb-[12px]"><i class="fas fa-timeline [color:var(--accent1)]"></i> ประวัติการจัดส่ง</div>
                @forelse($order->trackingHistory as $history)
                    <div class="flex gap-[12px]">
                        <div class="flex flex-col items-center">
                            <span class="w-[12px] h-[12px] rounded-[50%] mt-[4px] flex-none" style="background:{{ $loop->first ? 'var(--tr-gold)' : 'color-mix(in srgb, var(--ink2) 40%, transparent)' }};"></span>
                            @unless($loop->last)<span class="w-[2px] flex-1 [background:color-mix(in_srgb,var(--ink2)_22%,transparent)]"></span>@endunless
                        </div>
                        <div class="flex-1 pb-[14px] min-w-0">
                            <div class="font-bold text-[13.5px]">{{ $history->status_icon }} {{ $history->title }}</div>
                            @if($history->description)<div class="text-[13px] [overflow-wrap:anywhere]">{{ $history->description }}</div>@endif
                            @if($history->location)<div class="text-[12px] text-tr-muted"><i class="fas fa-location-dot" aria-hidden="true"></i> {{ $history->location }}</div>@endif
                            <div class="text-[11.5px] text-tr-muted mt-[2px]">
                                <span class="tp-num">{{ ($history->tracked_at ?? $history->created_at)?->format('d/m/Y H:i') }}</span>
                                @if($history->creator) · {{ $history->creator->name }} @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-tr-muted [padding:26px_0] text-[13px]">ยังไม่มีประวัติการจัดส่ง</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- ===== แท็บแชท ===== --}}
    <div x-show="tab === 'chat'" x-cloak class="tp-card">
        <div class="tp-section-h !mb-[12px]"><i class="fas fa-comments [color:var(--accent1)]"></i> แชทกับลูกค้า</div>
        <div class="tp-well !h-[380px] !overflow-y-auto !p-[14px] flex !flex-col !gap-[10px]">
            @forelse($order->messages as $message)
                @php $mine = $message->sender_type === 'admin'; @endphp
                <div class="flex" style="justify-content:{{ $mine ? 'flex-end' : 'flex-start' }};">
                    <div class="max-w-[78%] [padding:10px_14px] rounded-[16px]" style="{{ $mine ? 'background:var(--tr-gold); color:#10223F;' : 'background:var(--card-bg); box-shadow:var(--raise); color:var(--ink);' }};">
                        @unless($mine)
                            <div class="text-[11px] font-bold text-tr-muted mb-[3px]">{{ $message->sender_name }}</div>
                        @endunless
                        <div class="text-[13.5px] whitespace-pre-wrap [overflow-wrap:anywhere]">{{ $message->message }}</div>
                        <div class="tp-num text-[10.5px] [opacity:.75] text-right mt-[3px]">{{ $message->created_at?->format('d/m H:i') }}</div>
                    </div>
                </div>
            @empty
                <div class="[margin:auto] text-center text-tr-muted text-[13px]">
                    <i class="fas fa-comment-slash text-[28px] block mb-[8px] [opacity:.5]"></i>
                    ยังไม่มีข้อความ
                </div>
            @endforelse
        </div>
        <form class="flex gap-[10px] mt-[12px]" method="POST" action="{{ route('admin.ecommerce.orders.messages.send', $order) }}"
 x-data="{ busy: false }" @submit="busy = true">
            @csrf
            <input type="text" name="message" maxlength="2000" required class="tp-input" placeholder="พิมพ์ข้อความถึงลูกค้า...">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy"><i class="fas fa-paper-plane"></i> ส่ง</button>
        </form>
    </div>
</div>
@endsection
