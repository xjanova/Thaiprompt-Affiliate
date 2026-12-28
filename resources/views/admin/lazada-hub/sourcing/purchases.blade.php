@extends('layouts.admin-royal')

@section('own-errors', '1')
@section('title', $pageTitle)

@php
    use App\Models\Sourcing\SourcingPurchase as P;
    $todo = ($counts[P::WAITING] ?? 0) + ($counts[P::ATTENTION] ?? 0);
    $url = fn ($s) => route('admin.lazada-hub.sourcing.purchases', $s === 'todo' ? [] : ['status' => $s]);
    $tones = [P::WAITING => 'info', P::ATTENTION => 'danger', P::ORDERED => 'warning', P::SHIPPED => 'success', P::CANCELLED => 'neutral'];
@endphp

@section('content')
<x-royal.page-header :title="$pageTitle" icon="fa-cart-shopping" :back="route('admin.lazada-hub.sourcing.index')" sub="ลูกค้าจ่ายเงินให้เราแล้ว สั่งซื้อที่ Lazada โดยใส่ชื่อและที่อยู่ของลูกค้าเป็นผู้รับ" />

<div class="space-y-4">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif
    <div class="tr-card">
        <x-royal.tabs label="สถานะการสั่งซื้อ" :items="[
            ['label' => 'ต้องสั่ง', 'href' => $url('todo'), 'active' => $tab === 'todo', 'count' => $todo, 'hot' => true],
            ['label' => 'รอเลขพัสดุ', 'href' => $url(P::ORDERED), 'active' => $tab === P::ORDERED, 'count' => $counts[P::ORDERED] ?? 0],
            ['label' => 'ส่งแล้ว', 'href' => $url(P::SHIPPED), 'active' => $tab === P::SHIPPED, 'count' => $counts[P::SHIPPED] ?? 0],
            ['label' => 'ยกเลิก', 'href' => $url(P::CANCELLED), 'active' => $tab === P::CANCELLED, 'count' => $counts[P::CANCELLED] ?? 0],
        ]" />
    </div>

    @forelse($purchases as $p)
        @php
            $address = implode("\n", array_filter(P::recipient($p->order)));
            $cost = $p->current_cost ?? $p->expected_cost;
            $open = in_array($p->status, [P::WAITING, P::ATTENTION], true) && ! $p->external_order_no;
            $profit = $p->item && $pricing->shippingIncluded() ? $pricing->profitAt((float) $p->item->total / max(1, $p->quantity), $cost) * $p->quantity : null;
        @endphp
        <article class="tr-card tr-card-body">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 flex-1 basis-[280px]">
                    <strong>{{ $p->item?->product_name ?? 'สินค้า '.$p->item_id }}</strong>
                    <div class="tr-hint">
                        @if($p->variant_label)ตัวเลือก {{ $p->variant_label }} · @endif จำนวน {{ $p->quantity }} ชิ้น ·
                        <a class="tr-link" href="{{ route('admin.ecommerce.orders.show', $p->order_id) }}">ออเดอร์ {{ $p->order?->order_number ?? '#'.$p->order_id }}</a>
                    </div>
                </div>
                <x-royal.status :tone="$tones[$p->status] ?? 'neutral'" icon="fa-circle" :label="P::LABELS[$p->status] ?? $p->status" />
            </div>
            @if($p->note)<x-royal.alert :tone="$p->status === P::ATTENTION ? 'warning' : 'info'" class="mt-3">{{ $p->note }}</x-royal.alert>@endif

            <div class="grid md:grid-cols-2 gap-4 mt-4">
                <div>
                    <div class="tr-label">ส่งถึง</div>
                    <div class="whitespace-pre-line text-sm">{{ $address ?: 'ออเดอร์นี้ไม่มีที่อยู่จัดส่ง' }}</div>
                    @if($address && $p->status !== P::CANCELLED)
                        <button type="button" class="tr-btn tr-btn-sm mt-2" x-data="{ done: false }" @click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($address) }}).then(() => done = true)"><i class="fas fa-copy" aria-hidden="true"></i> <span x-text="done ? 'คัดลอกแล้ว' : 'คัดลอกที่อยู่'">คัดลอกที่อยู่</span></button>
                    @endif
                </div>
                <div class="text-sm space-y-1">
                    <div class="tr-label">เงิน</div>
                    <div>ลูกค้าจ่าย <span class="tr-num">{{ number_format((float) ($p->item?->total ?? 0), 2) }}</span> บาท</div>
                    <div>ทุน{{ $p->current_cost !== null ? 'ล่าสุด' : 'ตอนขาย' }} <span class="tr-num">{{ number_format($cost * $p->quantity, 2) }}</span> บาท</div>
                    @if($open && $profit !== null)<div @class(['text-tr-danger' => $profit < 0])>{{ $profit < 0 ? 'ขาดทุน' : 'กำไรหลังหัก VAT' }} <span class="tr-num">{{ number_format(abs($profit), 2) }}</span> บาท</div>@endif
                    @if($open)<div class="tr-hint">{{ $p->cost_checked_at ? 'ตรวจราคาเมื่อ '.$p->cost_checked_at->diffForHumans() : 'ยังไม่ได้ตรวจราคาหลังลูกค้าจ่าย' }}</div>@endif
                    @if($p->actual_cost !== null)<div>จ่ายจริง <span class="tr-num">{{ number_format($p->actual_cost, 2) }}</span> บาท</div>@endif
                    @if($p->external_order_no)<div>เลขคำสั่งซื้อ Lazada <span class="tr-code">{{ $p->external_order_no }}</span></div>@endif
                    @if($p->tracking_number)<div>พัสดุ {{ $p->carrier }} <span class="tr-code">{{ $p->tracking_number }}</span></div>@endif
                </div>
            </div>

            @if($open)
                <hr class="tr-divider">
                <p class="tr-hint mb-2">ก่อนกดสั่งที่ Lazada ตรวจให้ตรง: ตัวเลือก {{ $p->variant_label ?: 'มีแบบเดียว' }} · จำนวน {{ $p->quantity }} ชิ้น · ชื่อและที่อยู่ลูกค้า · ยอดไม่เกิน {{ number_format($cost * $p->quantity, 2) }} บาทรวมค่าส่ง</p>
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="flex flex-wrap items-end gap-2">
                    @csrf @method('PUT') <input type="hidden" name="action" value="ordered">
                    <a class="tr-btn tr-btn-gold" href="{{ $p->buyUrl() }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้าสั่งซื้อ</a>
                    <input name="external_order_no" class="tr-input flex-1 min-w-[180px]" maxlength="100" required placeholder="เลขคำสั่งซื้อของ Lazada" aria-label="เลขคำสั่งซื้อของ Lazada">
                    <input name="actual_cost" type="number" step="0.01" min="0" class="tr-input tr-num w-[150px]" placeholder="จ่ายจริง (บาท)" aria-label="ยอดที่จ่ายจริง">
                    <button class="tr-btn tr-btn-primary">สั่งแล้ว</button>
                </form>
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="mt-2">
                    @csrf @method('PUT') <input type="hidden" name="action" value="recheck">
                    <button class="tr-btn tr-btn-sm"><i class="fas fa-rotate" aria-hidden="true"></i> ตรวจราคาตอนนี้</button>
                </form>
            @elseif($p->status === P::ORDERED)
                <hr class="tr-divider">
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="flex flex-wrap items-end gap-2">
                    @csrf @method('PUT') <input type="hidden" name="action" value="shipped">
                    <input name="tracking_number" class="tr-input flex-1 min-w-[180px]" maxlength="100" required placeholder="เลขพัสดุ" aria-label="เลขพัสดุ">
                    <input name="carrier" class="tr-input flex-1 min-w-[160px]" maxlength="100" required placeholder="บริษัทขนส่ง" value="Lazada Logistics" aria-label="บริษัทขนส่ง">
                    <button class="tr-btn tr-btn-primary">แจ้งส่งให้ลูกค้า</button>
                </form>
            @endif
            @if($p->status === P::ATTENTION)
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="mt-2" data-confirm="ปิดรายการนี้? ใช้เมื่อคืนเงินลูกค้าหรือจัดการทางอื่นแล้วเท่านั้น" data-confirm-tone="danger">
                    @csrf @method('PUT') <input type="hidden" name="action" value="closed">
                    <button class="tr-btn tr-btn-sm tr-btn-ghost">จัดการแล้ว ปิดรายการ</button>
                </form>
            @endif
        </article>
    @empty
        <div class="tr-card"><x-royal.empty title="ไม่มีรายการ" text="เมื่อลูกค้าจ่ายเงินซื้อของที่มาจาก Lazada รายการจะขึ้นที่นี่ทันที" icon="fa-cart-shopping" /></div>
    @endforelse
    {{ $purchases->links() }}
</div>
@endsection
