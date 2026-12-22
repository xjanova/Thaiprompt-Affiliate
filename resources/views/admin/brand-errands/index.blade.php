{{--
 | ฝากซื้อร้านแบรนด์ (admin.brand-errands.index) — ธีม V4
 | ตัวแปรจาก Admin\BrandErrandController@index: $errands, $enabled, $status, $q, $pageTitle
 | เปิด/ปิดและตั้งราคาอยู่ที่ admin.riders.settings กลุ่ม "ฝากซื้อจากสาขาแบรนด์"
 --}}
@extends('layouts.admin-v4')

@section('title', $pageTitle)

@section('content')
@include('admin.riders.partials.v4-kit')
@php $E = \App\Models\BrandErrand::class; @endphp
<div style="display:flex; flex-direction:column; gap:18px;">
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px;">
        <div>
            <div style="font-size:11px; color:var(--ink2); font-weight:600;">หลังบ้าน · ไรเดอร์ · ฝากซื้อร้านแบรนด์</div>
            <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">ฝากซื้อร้านแบรนด์</h1>
            <div style="font-size:12.5px; color:var(--ink2); margin-top:4px;">สถานะบริการ: <b>{{ $enabled ? 'เปิดอยู่' : 'ปิดอยู่ (ลูกค้าเห็นแค่ตำแหน่งสาขา)' }}</b></div>
        </div>
        <a href="{{ route('admin.riders.settings') }}" class="tp-btn tp-btn-sm tp-btn-primary"><i class="fas fa-sliders"></i> เปิดปิดและตั้งราคา</a>
    </div>

    @include('admin.riders.partials.flash')

    <form method="GET" class="tp-card" style="padding:18px; display:flex; flex-wrap:wrap; gap:12px; align-items:end;">
        <label style="flex:1; min-width:180px;"><span style="font-size:12px; color:var(--ink2);">เลขรายการ</span><input type="search" name="q" value="{{ $q }}" class="tp-input"></label>
        <label style="min-width:180px;"><span style="font-size:12px; color:var(--ink2);">สถานะ</span>
            <select name="status" class="tp-input">
                <option value="">ทุกสถานะ</option>
                @foreach($E::STATUS_TEXT as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ str_replace('คุณ', 'ลูกค้า', $label) }}</option>@endforeach
            </select>
        </label>
        <button class="tp-btn tp-btn-primary" type="submit">ค้นหา</button>
    </form>

    @forelse($errands as $errand)
        <article class="tp-card" style="padding:18px; display:flex; flex-direction:column; gap:10px; {{ $errand->status === $E::STATUS_REVIEW ? 'border-left:4px solid var(--w-bad);' : '' }}">
            <div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:10px;">
                <div><b>#{{ $errand->order_number }}</b> · {{ $errand->branchName() }}<div style="font-size:12.5px; color:var(--ink2);">{{ $errand->created_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} · ผู้ซื้อ {{ $errand->buyer?->name ?? '-' }} · ไรเดอร์ {{ $errand->rider?->full_name ?? '-' }}</div></div>
                <b>{{ str_replace('คุณ', 'ลูกค้า', $errand->status_text) }}</b>
            </div>
            <div style="font-size:13px;">{{ $errand->itemsText() }}</div>
            <div style="font-size:13px; color:var(--ink2);">จ่ายไว้ ฿{{ number_format($errand->paid_amount, 2) }} · งบ ฿{{ number_format($errand->budget_amount, 2) }} · ราคาสินค้า {{ $errand->item_price === null ? '-' : '฿'.number_format($errand->item_price, 2) }} · ค่าส่ง ฿{{ number_format($errand->delivery_fee, 2) }} · ทิป ฿{{ number_format($errand->rider_bonus_amount, 2) }} · คืนแล้ว ฿{{ number_format($errand->refunded_amount, 2) }}</div>
            @if($errand->cancel_reason)<div style="font-size:12.5px; color:var(--ink2);">{{ $errand->cancel_reason }}</div>@endif
            <div style="display:flex; flex-wrap:wrap; gap:9px;">
                @if($errand->rider_job_id)<a class="tp-btn tp-btn-sm" href="{{ route('admin.rider-jobs.show', $errand->rider_job_id) }}">งานไรเดอร์ / รูปใบเสร็จ</a>@endif
                @if($errand->evidence_image)<a class="tp-btn tp-btn-sm" target="_blank" rel="noopener" href="{{ route('admin.brand-errands.evidence', $errand) }}">รูปที่แจ้งซื้อไม่ได้</a>@endif
            </div>
            @if($errand->status === $E::STATUS_REVIEW)
                <form method="POST" action="{{ route('admin.brand-errands.resolve', $errand) }}" style="display:flex; flex-wrap:wrap; gap:9px; align-items:center;" onsubmit="return confirm('ยืนยันผลการตัดสิน เงินจะเข้ากระเป๋าทันทีและแก้ไม่ได้')">
                    @csrf
                    <input type="text" name="note" class="tp-input" maxlength="300" placeholder="หมายเหตุ" aria-label="หมายเหตุ" style="flex:1; min-width:180px;">
                    <button class="tp-btn tp-btn-sm tp-btn-primary" name="decision" value="pay_rider">จ่ายค่าสินค้าให้ไรเดอร์ คืนที่เหลือ</button>
                    <button class="tp-btn tp-btn-sm" name="decision" value="refund">คืนผู้ซื้อ ไม่จ่ายค่าสินค้า</button>
                </form>
            @elseif(in_array($errand->status, $E::BEFORE_PICKUP_STATUSES, true))
                <form method="POST" action="{{ route('admin.brand-errands.cancel', $errand) }}" style="display:flex; flex-wrap:wrap; gap:9px; align-items:center;" onsubmit="return confirm('ยกเลิกและคืนเงินผู้ซื้อเต็มจำนวน ถ้าไรเดอร์ซื้อของไปแล้วจะไม่ได้ค่าสินค้าคืน ยืนยันไหม')">
                    @csrf
                    <input type="text" name="reason" class="tp-input" maxlength="300" required placeholder="เหตุผลที่ยกเลิก" aria-label="เหตุผลที่ยกเลิก" style="flex:1; min-width:180px;">
                    <button class="tp-btn tp-btn-sm">ยกเลิก คืนเงินเต็ม</button>
                </form>
            @endif
        </article>
    @empty
        <div class="tp-card" style="padding:34px; text-align:center; color:var(--ink2);">ยังไม่มีรายการฝากซื้อ</div>
    @endforelse
    {{ $errands->links() }}
</div>
@endsection
