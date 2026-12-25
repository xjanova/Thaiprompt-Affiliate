{{-- รายการฝากซื้อของฉัน (taladsod.errands.index) — ธีม V4 · ตัวแปร: $errands (paginator) --}}
@extends('layouts.frontend-v4')

@section('title', 'รายการฝากซื้อของฉัน')
@section('meta')
    <meta name="robots" content="noindex">
@endsection

@section('content')
<x-theme-v4.shop-kit />
@include('taladsod.partials.kit')
<x-theme-v4.public-header active="taladsod" :search="false" />

<main class="ts-scope" style="flex:1; padding-bottom:96px;">
    <div class="sf-wrap">
        @include('taladsod.partials.nav', ['active' => 'brands'])
        <section class="ts-stack" style="padding-top:8px;">
            <h1 class="ts-h1">รายการฝากซื้อของฉัน</h1>
            @forelse($errands as $errand)
                <a data-tour="market.errands.card" href="{{ route('taladsod.errands.show', $errand) }}" class="ts-shop">
                    <span class="ts-avatar" aria-hidden="true"><i class="fas {{ $errand->brand->icon }}"></i></span>
                    <span class="ts-stack" style="flex:1; gap:4px; min-width:0;">
                        <b>{{ $errand->branchName() }}</b>
                        <span class="ts-muted ts-small">{{ \Illuminate\Support\Str::limit($errand->itemsText(), 90) }}</span>
                        <span class="ts-row" style="gap:8px;"><span class="ts-pill ts-tone-{{ $errand->isTerminal() ? 'muted' : 'info' }}">{{ $errand->status_text }}</span><span class="ts-muted ts-small">#{{ $errand->order_number }}</span></span>
                    </span>
                </a>
            @empty
                <div data-tour="market.errands.empty" class="tp-card ts-empty">
                    <span class="tp-tile em" aria-hidden="true"><i class="fas fa-bag-shopping"></i></span>
                    <b>ยังไม่มีรายการฝากซื้อ</b>
                    <a href="{{ route('taladsod.brands.index') }}" class="tp-btn tp-btn-primary">เลือกสาขาใกล้คุณ</a>
                </div>
            @endforelse
            {{ $errands->links() }}
        </section>
    </div>
</main>
<x-theme-v4.public-footer />
@endsection
