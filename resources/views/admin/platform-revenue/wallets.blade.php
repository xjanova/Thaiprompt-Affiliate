@extends('layouts.admin-royal')

@section('title', 'กระเป๋าเงินแพลตฟอร์ม')

@section('content')
@php
    $trIcons = ['fee' => 'fa-coins', 'vat' => 'fa-receipt', 'mlm_pool' => 'fa-users', 'admin_shop' => 'fa-store', 'admin_services' => 'fa-bell-concierge', 'refund_pool' => 'fa-rotate-left', 'withholding_tax' => 'fa-landmark', 'rank_bonus' => 'fa-gift'];
    $trHelp = [
        'fee' => ['Platform Fee', 'ค่าธรรมเนียมที่แพลตฟอร์มเก็บจากทุกธุรกรรมการซื้อขาย'],
        'vat' => ['VAT', 'ภาษีมูลค่าเพิ่มที่เก็บจากธุรกรรม สำหรับนำส่งสรรพากร'],
        'mlm_pool' => ['กองทุนสายงาน', 'กองทุนสำหรับจ่าย Commission ให้สมาชิกสายงาน'],
        'admin_shop' => ['Admin Shop', 'รายได้จากสินค้าที่แพลตฟอร์มขายเอง'],
        'admin_services' => ['Admin Services', 'รายได้จากบริการต่างๆ เช่น โฆษณา, Premium features'],
        'refund_pool' => ['Refund Pool', 'กองทุนสำรองสำหรับการคืนเงินลูกค้า'],
        'withholding_tax' => ['ภาษีหัก ณ ที่จ่าย', 'ภาษีที่หักตอนสมาชิกถอนเงิน รวมส่วนที่แพลตฟอร์มออกให้ไรเดอร์ รอนำส่งสรรพากร ไม่นับเป็นรายได้'],
        'rank_bonus' => ['กองโบนัสยศ', 'เงินที่กันจากค่าธรรมเนียมไว้จ่ายโบนัสยศ จ่ายเมื่อแอดมินอนุมัติเท่านั้น'],
    ];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="กระเป๋าเงินแพลตฟอร์ม" icon="fa-wallet" sub="กระเป๋าพิเศษของแพลตฟอร์ม: ค่า Fee, VAT, กองทุนสายงาน และอื่นๆ" :back="route('admin.platform-revenue.index')">
        <a href="{{ route('admin.platform-revenue.transactions') }}" class="tr-btn tr-btn-primary"><i class="fas fa-list" aria-hidden="true"></i>รายการธุรกรรม</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'เงินของไทยพร้อม', 'value' => '฿'.number_format($totals['own_balance'], 2), 'icon' => 'fa-wallet'],
        ['label' => 'ถือไว้แทนคนอื่น', 'value' => '฿'.number_format($totals['held_balance'], 2), 'icon' => 'fa-vault', 'note' => 'ผู้ขาย ภาษี และกองทุน'],
        ['label' => 'รายได้วันนี้', 'value' => '฿'.number_format($totals['today_income'], 2), 'icon' => 'fa-arrow-up', 'tone' => 'success'],
        ['label' => 'จ่ายออกวันนี้', 'value' => '฿'.number_format($totals['today_expense'], 2), 'icon' => 'fa-arrow-down', 'tone' => 'danger'],
        ['label' => 'รายได้เดือนนี้', 'value' => '฿'.number_format($totals['month_income'], 2), 'icon' => 'fa-calendar-plus', 'tone' => 'info'],
        ['label' => 'จ่ายออกเดือนนี้', 'value' => '฿'.number_format($totals['month_expense'], 2), 'icon' => 'fa-calendar-minus', 'tone' => 'warning'],
    ]" />

    @if($wallets->isEmpty())
        <section class="tr-card"><x-royal.empty title="ยังไม่มีกระเป๋าแพลตฟอร์ม" icon="fa-wallet" /></section>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @foreach($wallets as $wallet)
                <a href="{{ route('admin.platform-revenue.wallets.show', $wallet) }}" class="tr-card block p-5 hover:border-tr-gold-line">
                    <div class="flex items-center gap-3">
                        <i class="fas {{ $trIcons[$wallet->slug] ?? 'fa-wallet' }} text-2xl text-tr-gold-ink" aria-hidden="true"></i>
                        <span class="flex-1 min-w-0 font-semibold text-tr-ink truncate">{{ $wallet->name }}</span>
                        <i class="fas fa-arrow-right text-tr-muted" aria-hidden="true"></i>
                    </div>
                    <div class="tr-num text-3xl font-bold text-tr-ink mt-3">฿{{ number_format($wallet->balance, 2) }}</div>
                    <dl class="tr-dl mt-3 text-sm">
                        <div><dt>เงินเข้าวันนี้</dt><dd class="tr-num text-tr-success">+฿{{ number_format($wallet->today_income, 2) }}</dd></div>
                        <div><dt>เงินออกวันนี้</dt><dd class="tr-num text-tr-danger">-฿{{ number_format($wallet->today_expense, 2) }}</dd></div>
                        <div><dt>เงินเข้าเดือนนี้</dt><dd class="tr-num text-tr-success">+฿{{ number_format($wallet->month_income, 2) }}</dd></div>
                        <div><dt>เงินออกเดือนนี้</dt><dd class="tr-num text-tr-danger">-฿{{ number_format($wallet->month_expense, 2) }}</dd></div>
                    </dl>
                    @if($wallet->description)<p class="mt-3 text-sm text-tr-muted">{{ $wallet->description }}</p>@endif
                </a>
            @endforeach
        </div>
    @endif

    <x-royal.card title="คำอธิบายกระเป๋าเงินแต่ละประเภท" icon="fa-circle-info">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
            @foreach($trHelp as $slug => [$name, $text])
                <div class="p-3 rounded-lg border border-tr-line">
                    <div class="font-semibold text-tr-ink"><i class="fas {{ $trIcons[$slug] }} text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ $name }}</div>
                    <p class="text-sm text-tr-muted mt-1">{{ $text }}</p>
                </div>
            @endforeach
        </div>
    </x-royal.card>
</div>
@endsection
