{{--
 | ออเดอร์ที่ต้องชี้แจง — ออเดอร์ที่ลูกค้าจ่ายเงินแล้วแต่ร้านปฏิเสธ/ยกเลิก/ไม่กดรับ (2026-12-23)
 | หน้าเดียวใช้ทั้งแผงร้าน e-commerce (seller.order-cases.index) และร้านตลาดไทยพร้อม (taladsod.seller.order-cases)
 | Controller: Seller\OrderCaseController — เห็นเฉพาะเรื่องของผู้ขายที่ล็อกอินอยู่
 | ตัวแปร: $layout, $seller (มีค่า = เปิดจากเมนูตลาดไทยพร้อม), $listRoute, $reasonRoute, $cases (paginator),
 |         $filter, $filters [ค่า => ป้าย], $needsReason (จำนวนที่ยังไม่เขียนเหตุผล)
 --}}
@extends($layout)

@section('title', 'ออเดอร์ที่ต้องชี้แจง')

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/taladsod.css') }}?v={{ filemtime(public_path('theme-nova/member/taladsod.css')) }}">@endpush

@php
    $ocTones = ['waiting_reason' => 'warn', 'open' => 'info', 'accepted_reason' => 'ok', 'warned' => 'warn', 'penalized' => 'bad', 'voided' => ''];
    // ฟอร์มที่ส่งไม่ผ่านรอบก่อน (หน้าเดียวมีหลายฟอร์ม — เติมค่าเดิมเฉพาะฟอร์มนั้น)
    $ocOldCase = is_scalar(old('case_id')) ? (int) old('case_id') : 0;
@endphp

@section('content')
<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="oc-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Order cases</div>
            <h1 id="oc-h">ออเดอร์ที่ต้องชี้แจง</h1>
            <p class="nvm-ph__lead">ออเดอร์ที่ลูกค้าจ่ายเงินแล้ว แต่ร้านปฏิเสธ ยกเลิก หรือไม่กดรับ</p>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/icons/bag.webp') }}" alt="" width="200" height="200">
    </div>
</section>

@if($seller)
    @include('taladsod.partials.seller-nav', ['seller' => $seller, 'active' => 'cases'])
@endif

<section data-tour="shop.cases.summary" class="nvm-card nvm-alert {{ $needsReason > 0 ? '' : 'nvm-alert--info' }}">
    <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
    <div class="nvm-alert__txt">
        <b>{{ $needsReason > 0 ? 'มี '.number_format($needsReason).' ออเดอร์ที่ร้านยังไม่เขียนเหตุผล' : 'ร้านเขียนเหตุผลครบแล้ว' }}</b>
        <p>แอดมินตรวจเหตุผลทุกออเดอร์ ถ้าเหตุผลไม่สมควร อาจตักเตือนหรือลดดาวของร้าน ร้านที่ดาวน้อยลงจะแสดงอยู่หลังร้านอื่นในรายการร้าน</p>
    </div>
</section>

@if($errors->any())
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt"><b>ส่งเหตุผลไม่สำเร็จ</b>@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>
    </section>
@endif

<nav data-tour="shop.cases.filters" class="nvm-tabs" aria-label="กรองรายการ">
    @foreach($filters as $ocKey => $ocLabel)
        <a href="{{ route($listRoute, $ocKey === 'all' ? [] : ['filter' => $ocKey]) }}" class="{{ $filter === $ocKey ? 'is-on' : '' }}" @if($filter === $ocKey) aria-current="page" @endif>
            {{ $ocLabel }}@if($ocKey === 'needs_reason' && $needsReason > 0) <span class="nvm-chip nvm-chip--warn nvm-num">{{ $needsReason }}</span>@endif
        </a>
    @endforeach
</nav>

@forelse($cases as $case)
    <article id="case-{{ $case->id }}" class="nvm-card nvm-td-order {{ $case->canGiveReason() ? 'is-new' : '' }}">
        <div class="nvm-td-order__head">
            <div>
                <a href="{{ $case->isFreshMarket() ? route('taladsod.seller.orders.show', $case->source_id) : route('seller.orders.show', $case->source_id) }}">#{{ $case->order_no }}</a>
                <small>{{ $case->shopName() }} · {{ $case->shopTypeLabel() }} · {{ $case->created_at?->format('d/m/Y H:i') }}</small>
            </div>
            <span class="nvm-chip {{ ($ocTones[$case->status] ?? '') !== '' ? 'nvm-chip--'.$ocTones[$case->status] : '' }}">{{ $case->statusLabel() }}</span>
        </div>

        <dl data-tour="shop.cases.detail" class="nvm-kv">
            <dt>เรื่อง</dt><dd>{{ $case->kindLabel() }}</dd>
            <dt>ลูกค้าจ่าย</dt><dd class="nvm-num">฿{{ number_format((float) $case->amount, 2) }}</dd>
            <dt>ลูกค้ารอ</dt><dd>{{ $case->waitedLabel() }} <span class="nvm-td-muted">นับตั้งแต่ลูกค้าจ่ายเงิน รวมช่วงที่ร้านปิด</span></dd>
            <dt>เหตุผลของร้าน</dt><dd>{{ $case->reasonDisplay() ?? 'ยังไม่ได้เขียน' }}</dd>
            @if($case->resolved_at)
                <dt>พิจารณาเมื่อ</dt><dd>{{ $case->resolved_at->format('d/m/Y H:i') }}</dd>
            @endif
        </dl>

        <p class="nvm-desc">{{ $case->sellerMessage() }}</p>
        @if($case->resolved_at && $case->admin_note)
            <div class="nvm-td-lines"><span class="nvm-td-muted">หมายเหตุจากแอดมิน</span>{{ $case->admin_note }}</div>
        @endif

        @if($case->canGiveReason())
            <form data-tour="shop.cases.form" method="POST" action="{{ route($reasonRoute, $case->id) }}" class="nvm-form" x-data="{ busy: false }" x-on:submit="busy = true" x-on:pageshow.window="busy = false">
                @csrf
                <input type="hidden" name="case_id" value="{{ $case->id }}">
                @include('seller.orders.partials.decline-reason-fields', ['fieldId' => 'oc-reason-'.$case->id, 'keepOld' => $ocOldCase === (int) $case->id, 'inputClass' => 'nvm-input', 'labelClass' => 'nvm-label', 'errorClass' => 'nvm-err'])
                <p class="nvm-help">ส่งได้ครั้งเดียว แก้ไขภายหลังไม่ได้</p>
                <div><button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>ส่งเหตุผล</button></div>
            </form>
        @endif
    </article>
@empty
    <section class="nvm-card nvm-empty">
        <img src="{{ asset('images/nova/icons/bag.webp') }}" alt="" width="86" height="86" loading="lazy">
        <b>ไม่มีออเดอร์ในหมวดนี้</b>
        ออเดอร์ที่ลูกค้าจ่ายเงินแล้วแต่ร้านปฏิเสธหรือไม่กดรับจะแสดงที่นี่
    </section>
@endforelse

@if($cases->hasPages())
    <div class="nvm-pager">{{ $cases->links() }}</div>
@endif

</div>
@endsection
