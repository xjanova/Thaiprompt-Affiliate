@extends('layouts.admin-royal')

@section('own-errors', '1')
@section('title', $pageTitle)

@php
    use App\Models\Sourcing\SourcingPurchase as P;
    use App\Services\Sourcing\SourcingBuyer;
    use App\Support\Carriers;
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

    <div class="tr-card tr-card-body">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 flex-1 basis-[280px]">
                <strong>ให้เครื่องสั่งซื้อแทน</strong>
                <p class="tr-hint">
                    @forelse($machines as $m)เครื่อง {{ $m->name }} จ่ายด้วย{{ SourcingBuyer::PAYMENTS[$m->paymentMethod()] }} · @empty วิธีจ่ายตั้งในส่วนขยายของเครื่องที่รับงาน · @endforelse
                    วันนี้จ่ายไปแล้ว <span class="tr-num">{{ number_format($spent, 2) }}</span> จาก <span class="tr-num">{{ number_format($buying['buy_max_day'], 0) }}</span> บาท
                    @if($buying['buy_mode'] !== 'off' && $machines->isEmpty()) · เครื่อง Chrome ยังไม่พร้อม (ออฟไลน์ พักอยู่ หรือส่วนขยายต่ำกว่ารุ่น {{ SourcingBuyer::MIN_VERSION }})@endif
                </p>
                @if($machines->count() > 1)<p class="tr-hint">เครื่องไหนเตรียมรายการไหน เครื่องนั้นจ่ายและเช็กพัสดุของรายการนั้นจนจบ</p>@endif
            </div>
            @if($buying['buy_mode'] !== 'off')
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.buying') }}">
                    @csrf @method('PUT') <input type="hidden" name="buy_mode" value="off">
                    <button class="tr-btn tr-btn-danger"><i class="fas fa-hand" aria-hidden="true"></i> หยุดสั่งซื้อทันที</button>
                </form>
            @endif
        </div>
        <form method="POST" action="{{ route('admin.lazada-hub.sourcing.buying') }}" class="flex flex-wrap items-end gap-3 mt-3">
            @csrf @method('PUT')
            <label class="flex-1 min-w-[220px]"><span class="tr-label">โหมด</span>
                <select name="buy_mode" class="tr-select w-full">
                    <option value="off" @selected($buying['buy_mode'] === 'off')>ปิด คนสั่งเอง</option>
                    <option value="confirm" @selected($buying['buy_mode'] === 'confirm')>เครื่องเตรียมให้ แอดมินกดอนุมัติจ่าย</option>
                    <option value="auto" @selected($buying['buy_mode'] === 'auto') @disabled(! $proven)>เครื่องจ่ายเองภายในเพดาน{{ $proven ? '' : ' (เปิดได้หลังสั่งสำเร็จ 1 รายการ)' }}</option>
                </select>
            </label>
            <label class="w-[150px]"><span class="tr-label">สูงสุดต่อรายการ (บาท)</span><input name="buy_max_order" type="number" min="0" max="50000" step="1" required class="tr-input tr-num w-full" value="{{ $buying['buy_max_order'] }}"></label>
            <label class="w-[150px]"><span class="tr-label">สูงสุดต่อวัน (บาท)</span><input name="buy_max_day" type="number" min="0" max="500000" step="1" required class="tr-input tr-num w-full" value="{{ $buying['buy_max_day'] }}"></label>
            <button class="tr-btn tr-btn-primary">บันทึก</button>
        </form>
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
                    @if($p->external_order_no)<div>เลขคำสั่งซื้อ Lazada <span class="tr-code">{{ $p->external_order_no }}</span>@if($p->worker) · บัญชีในเครื่อง {{ $p->worker->name }}@endif</div>@endif
                    @if($p->tracking_number)
                        @php $track = Carriers::link($p->carrier, $p->tracking_number); @endphp
                        <div>พัสดุ {{ $p->carrier }} <span class="tr-code">{{ $p->tracking_number }}</span>
                            @if($track) · <a class="tr-link" href="{{ $track }}" target="_blank" rel="noopener noreferrer">ติดตามที่เว็บขนส่ง</a>@endif
                        </div>
                    @endif
                    @if($p->parcel_delivered_at)<div>ถึงผู้รับแล้ว ระบบเห็นเมื่อ {{ $p->parcel_delivered_at->timezone('Asia/Bangkok')->format('d/m/Y H:i') }}</div>
                    @elseif($p->tracking_status)<div>สถานะที่ Lazada {{ $p->tracking_status }}</div>@endif
                    @if($p->tracking_note)<div class="tr-hint">{{ $p->tracking_note }}</div>@endif
                    @if($p->tracking_checked_at)<div class="tr-hint">เช็กที่ Lazada เมื่อ {{ $p->tracking_checked_at->diffForHumans() }}</div>@endif
                    @if($p->canTrack() && ! $p->parcel_delivered_at && $p->worker?->is_active && $p->worker->last_seen_at && ! $machines->contains('id', $p->worker_id))<div class="tr-hint">เครื่อง {{ $p->worker->name }} ยังไม่พร้อม จะเช็กพัสดุต่อเมื่อเครื่องนี้กลับมา</div>@endif
                </div>
            </div>

            @if($open && $buying['buy_mode'] !== 'off' && ! $p->placing_at)
                @php $away = $buyer->waitsForMachine($p); @endphp
                <hr class="tr-divider">
                @if($p->buy_note)
                    <x-royal.alert tone="warning">เครื่องสั่งไม่สำเร็จ: {{ $p->buy_note }}</x-royal.alert>
                @elseif($away)
                    <x-royal.alert tone="warning">อนุมัติจ่ายแล้ว แต่{{ $p->worker ? 'เครื่อง '.$p->worker->name.' ' : 'เครื่องที่เตรียมไว้' }}ยังไม่พร้อม (ออฟไลน์หรือพักอยู่) พอกลับมาจะสั่งซื้อให้เอง ถ้ารอไม่ได้ ให้เครื่องที่พร้อมเตรียมใหม่ แล้วอนุมัติอีกครั้ง</x-royal.alert>
                @elseif($p->approved_at)
                    <x-royal.alert tone="info">อนุมัติจ่ายแล้ว {{ $p->worker ? 'เครื่อง '.$p->worker->name.' ' : 'เครื่อง' }}กำลังจะสั่งซื้อ อย่าสั่งเองซ้ำ</x-royal.alert>
                @elseif($p->prepared_at)
                    @php
                        $problem = $buyer->blocker($p);
                        $method = SourcingBuyer::PAYMENTS[$p->payment_method] ?? SourcingBuyer::PAYMENTS[SourcingBuyer::WALLET];
                    @endphp
                    <p class="text-sm">{{ $p->worker ? 'เครื่อง '.$p->worker->name.' ' : 'เครื่อง' }}เตรียมไว้แล้ว ยอดที่ Lazada <strong class="tr-num">{{ number_format($p->prepared_total, 2) }}</strong> บาทรวมค่าส่ง · จ่ายด้วย{{ $method }}@if($p->wallet_balance !== null) มี <span class="tr-num">{{ number_format((float) $p->wallet_balance, 2) }}</span> บาท@endif</p>
                    @if($problem)
                        <x-royal.alert tone="warning" class="mt-2">{{ $problem }}</x-royal.alert>
                    @else
                        <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="mt-2" data-confirm="ให้เครื่องจ่าย {{ number_format($p->prepared_total, 2) }} บาทด้วย{{ $method }}?">
                            @csrf @method('PUT') <input type="hidden" name="action" value="approve">
                            <button class="tr-btn tr-btn-gold"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติจ่าย {{ number_format($p->prepared_total, 2) }} บาท</button>
                        </form>
                    @endif
                @else
                    <p class="tr-hint">เครื่องกำลังเตรียมคำสั่งซื้อ ปกติไม่เกิน 15 นาที</p>
                @endif
                @if($p->buy_note || $away || ($p->prepared_at && ! $p->approved_at))
                    <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="mt-2">
                        @csrf @method('PUT') <input type="hidden" name="action" value="retry">
                        <button class="tr-btn tr-btn-sm"><i class="fas fa-rotate" aria-hidden="true"></i> ให้เครื่องเตรียมใหม่</button>
                    </form>
                @endif
            @endif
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
                    <input name="carrier" class="tr-input flex-1 min-w-[160px]" maxlength="100" required placeholder="บริษัทขนส่ง เช่น Flash Express" list="carriers" aria-label="บริษัทขนส่ง">
                    <button class="tr-btn tr-btn-primary">แจ้งส่งให้ลูกค้า</button>
                </form>
            @endif
            @if($p->canTrack() && ! $p->parcel_delivered_at)
                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.purchases.update', $p) }}" class="mt-2">
                    @csrf @method('PUT') <input type="hidden" name="action" value="track">
                    <button class="tr-btn tr-btn-sm"><i class="fas fa-truck-fast" aria-hidden="true"></i> เช็กพัสดุตอนนี้</button>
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
    <datalist id="carriers">
        @foreach($carriers as $name)<option value="{{ $name }}"></option>@endforeach
    </datalist>
    {{ $purchases->links() }}
</div>
@endsection
