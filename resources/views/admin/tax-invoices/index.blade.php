@extends('layouts.admin-royal')

@section('title', 'คำขอใบกำกับภาษี')

{{-- แอดมิน: รายการคำขอใบกำกับภาษีของร้านที่จด VAT (2026-12-19) — ตัวแปร $requests, $status, $pendingCount --}}
@php
    $tone = ['pending' => ['warning', 'fa-clock'], 'issued' => ['success', 'fa-circle-check'], 'rejected' => ['danger', 'fa-circle-xmark'], 'cancelled' => ['neutral', 'fa-ban']];
@endphp

@section('content')
<x-royal.page-header title="คำขอใบกำกับภาษี" icon="fa-file-invoice" sub="VAT ที่แพลตฟอร์มชำระแทนร้าน — 1 รายการ VAT ผูกได้กับคำขอเดียว (กันเคลมซ้ำ)" />

<div class="space-y-4 md:space-y-5">
    @php
        $tabs = [];
        foreach (['pending' => ['รอตรวจสอบ', 'fa-clock'], 'issued' => ['ออกแล้ว', 'fa-circle-check'], 'rejected' => ['ไม่อนุมัติ', 'fa-circle-xmark'], 'cancelled' => ['ยกเลิก', 'fa-ban'], 'all' => ['ทั้งหมด', 'fa-list']] as $key => $meta) {
            $tabs[] = ['label' => $meta[0], 'href' => route('admin.tax-invoices.index', ['status' => $key]), 'active' => $status === $key, 'icon' => $meta[1],
                'count' => $key === 'all' ? $statusCounts->sum() : (int) ($statusCounts[$key] ?? 0), 'hot' => $key === 'pending'];
        }
    @endphp

    <section class="tr-card">
        <x-royal.tabs label="กรองตามสถานะ" :items="$tabs" />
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
    </section>

    {{ $requests->links('components.royal.pagination') }}
</div>
@endsection
