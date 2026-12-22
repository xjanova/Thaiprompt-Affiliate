@extends('layouts.admin-royal')

@section('title', 'คำขอใบกำกับภาษี')

{{-- แอดมิน: รายการคำขอใบกำกับภาษีของร้านที่จด VAT (2026-12-19) — ตัวแปร $requests, $status, $pendingCount --}}
@php($tone = ['pending' => ['warning', 'fa-clock'], 'issued' => ['success', 'fa-circle-check'], 'rejected' => ['danger', 'fa-circle-xmark'], 'cancelled' => ['neutral', 'fa-ban']])

@section('content')
<x-royal.page-header title="คำขอใบกำกับภาษี" icon="fa-file-invoice" sub="VAT ที่แพลตฟอร์มชำระแทนร้าน — 1 รายการ VAT ผูกได้กับคำขอเดียว (กันเคลมซ้ำ)" />

<div class="space-y-5">
    <nav class="tr-tabs" aria-label="กรองตามสถานะ">
        @foreach(['pending' => 'รอตรวจสอบ ('.$pendingCount.')', 'issued' => 'ออกแล้ว', 'rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิก', 'all' => 'ทั้งหมด'] as $key => $label)
            <a href="{{ route('admin.tax-invoices.index', ['status' => $key]) }}" class="tr-tab no-underline{{ $status === $key ? ' is-active' : '' }}" @if($status === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <x-royal.card flush>
        @if($requests->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>เลขที่คำขอ</th><th>ร้าน / ผู้เสียภาษี</th><th>ช่วงภาษี</th><th class="num">VAT</th><th>สถานะ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($requests as $r)
                            <tr>
                                <td data-label="เลขที่คำขอ"><a class="tr-link" href="{{ route('admin.tax-invoices.show', $r) }}">{{ $r->request_number }}</a></td>
                                <td data-label="ร้าน / ผู้เสียภาษี"><div>{{ $r->taxpayer_name }}<span class="sub">{{ $r->seller?->name }} · {{ $r->tax_id }}</span></div></td>
                                <td data-label="ช่วงภาษี">{{ $r->period_from->format('m/Y') }} – {{ $r->period_to->format('m/Y') }}</td>
                                <td data-label="VAT" class="num">฿{{ number_format($r->vat_total, 2) }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tone[$r->status][0] ?? 'neutral'" :icon="$tone[$r->status][1] ?? 'fa-circle'" :label="$r->statusLabel()" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ไม่มีคำขอ" icon="fa-file-invoice" />
        @endif
    </x-royal.card>

    {{ $requests->links('components.royal.pagination') }}
</div>
@endsection
