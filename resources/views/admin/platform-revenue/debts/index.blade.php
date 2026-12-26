@extends('layouts.admin-royal')

@section('title', 'หนี้กระเป๋าเงิน')

@section('content')
@php($trSources = ['Manual' => 'สร้างเอง (Manual)', 'Refund' => 'คืนเงิน (Refund)', 'MlmClawback' => 'เรียกคืนคอมมิชชันสายงาน', 'FortuneClawback' => 'เรียกคืนค่าคอมดูดวง'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="หนี้กระเป๋าเงิน" icon="fa-file-invoice-dollar" sub="หนี้และยอดติดลบของผู้ใช้" :back="route('admin.platform-revenue.index')">
        <a href="{{ route('admin.platform-revenue.debts.export') }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i>ส่งออก CSV</a>
        <form method="POST" action="{{ route('admin.platform-revenue.debts.batch-collect') }}"
              data-confirm="ระบบจะหักหนี้ค้างชำระของผู้ใช้ทุกคนจากรายได้ที่ถอนได้ทันที ทำแล้วย้อนกลับไม่ได้" data-confirm-title="เก็บหนี้ Batch" data-confirm-ok="เก็บหนี้">
            @csrf
            <button type="submit" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i>เก็บหนี้ Batch</button>
        </form>
        <a href="{{ route('admin.platform-revenue.debts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i>สร้างหนี้ใหม่</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'หนี้ค้างชำระ', 'value' => number_format($stats['active']['count'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-triangle-exclamation', 'tone' => 'danger', 'note' => '฿'.number_format($stats['active']['amount'] ?? 0, 2)],
        ['label' => 'ชำระแล้ว', 'value' => number_format($stats['paid']['count'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => '฿'.number_format($stats['paid']['amount'] ?? 0, 2)],
        ['label' => 'ยกเว้น', 'value' => number_format($stats['waived']['count'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-hand-holding-dollar', 'tone' => 'warning', 'note' => '฿'.number_format($stats['waived']['amount'] ?? 0, 2)],
        ['label' => 'อัตราเก็บหนี้', 'value' => number_format($stats['collection_rate'] ?? 0, 1).'%', 'icon' => 'fa-percent', 'tone' => 'info', 'note' => 'เก็บได้/ทั้งหมด'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.platform-revenue.debts.index')" :keep="['user_id']">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['active' => 'ค้างชำระ', 'paid' => 'ชำระแล้ว', 'waived' => 'ยกเว้น', 'cancelled' => 'ยกเลิก'] as $value => $text)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $text }}</option>
                @endforeach
            </select>
            <select name="source_type" class="tr-select" aria-label="แหล่งที่มา">
                <option value="">ทุกแหล่งที่มา</option>
                @foreach($trSources as $value => $text)
                    <option value="{{ $value }}" @selected(($filters['source_type'] ?? '') === $value)>{{ $text }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="จากวันที่" title="จากวันที่">
            <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($debts->isEmpty())
            <x-royal.empty title="ไม่พบรายการหนี้" icon="fa-circle-check" />
        @else
            @include('admin.platform-revenue.debts._table', ['rows' => $debts, 'showUser' => true])
        @endif
    </section>

    {{ $debts->links('components.royal.pagination') }}
</div>
@include('admin.platform-revenue.debts._waive')
@endsection
