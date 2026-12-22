@extends('layouts.admin-royal')

@section('title', "กระเป๋า: {$wallet->name}")

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$wallet->name" icon="fa-wallet" :sub="$wallet->description" :back="route('admin.platform-revenue.wallets.index')" />

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 min-w-0 space-y-4 md:space-y-5">
    <x-royal.card title="ประวัติธุรกรรม" icon="fa-list" :flush="true">
        @if($transactions->isEmpty())
            <x-royal.empty title="ไม่มีรายการ" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>ประเภท</th><th class="num">จำนวน</th><th class="num">ยอดหลังรายการ</th><th>รายละเอียด</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td data-label="ID" class="tr-num">#{{ $tx->id }}</td>
                                <td data-label="ประเภท">@include('admin.platform-revenue.partials.type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.platform-revenue.partials.amount')</td>
                                <td data-label="ยอดหลังรายการ" class="num">฿{{ number_format($tx->balance_after, 2) }}</td>
                                <td data-label="รายละเอียด">{{ $tx->description }}</td>
                                <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $tx->created_at->format('d/m/Y') }}<span class="sub">{{ $tx->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    {{ $transactions->links('components.royal.pagination') }}
        </div>

        <div class="min-w-0">
            <x-royal.card title="สรุปกระเป๋า" icon="fa-circle-info">
                <div class="tr-total mb-3"><span class="text-tr-muted">ยอดคงเหลือ</span><b>฿{{ number_format($stats['balance'], 2) }}</b></div>
                <dl class="tr-dl">
                    <div><dt>รายได้สะสม</dt><dd class="tr-num text-tr-success">฿{{ number_format($stats['total_income'], 2) }}</dd></div>
                    <div><dt>รายจ่ายสะสม</dt><dd class="tr-num text-tr-danger">฿{{ number_format($stats['total_expense'], 2) }}</dd></div>
                    <div><dt>รายได้วันนี้</dt><dd class="tr-num">+฿{{ number_format($stats['today_income'], 2) }}</dd></div>
                </dl>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
