@extends('layouts.admin-royal')

@section('title', 'คำขอใบกำกับภาษี '.$req->request_number)

{{-- แอดมิน: ตรวจคำขอใบกำกับภาษี → ออกเลขที่เอกสาร หรือไม่อนุมัติ (ปล่อยรายการให้ร้านขอใหม่) --}}
@php($tone = ['pending' => ['warning', 'fa-clock'], 'issued' => ['success', 'fa-circle-check'], 'rejected' => ['danger', 'fa-circle-xmark'], 'cancelled' => ['neutral', 'fa-ban']])

@section('content')
<x-royal.page-header :title="$req->request_number" icon="fa-file-invoice" sub="คำขอใบกำกับภาษี" :back="route('admin.tax-invoices.index')">
    <x-royal.status :tone="$tone[$req->status][0] ?? 'neutral'" :icon="$tone[$req->status][1] ?? 'fa-circle'" :label="$req->statusLabel()" />
</x-royal.page-header>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
    <div class="xl:col-span-2 space-y-5">
        <x-royal.card title="ผู้เสียภาษี" icon="fa-building">
            @if($req->reject_reason)
                <x-royal.alert tone="danger" class="mb-4">เหตุผลที่ไม่อนุมัติ: {{ $req->reject_reason }}</x-royal.alert>
            @endif
            <dl class="tr-dl">
                <div><dt>ร้าน (ผู้ใช้)</dt><dd>{{ $req->seller?->name }} ({{ $req->seller?->email }})</dd></div>
                <div><dt>ผู้เสียภาษี</dt><dd>{{ $req->taxpayer_name }} ({{ $req->branch ?: 'สำนักงานใหญ่' }})</dd></div>
                <div><dt>เลขผู้เสียภาษี</dt><dd class="tr-num">{{ $req->tax_id }}</dd></div>
                <div><dt>ที่อยู่</dt><dd>{{ $req->taxpayer_address }}</dd></div>
                <div><dt>ช่วงภาษี</dt><dd>{{ $periodLabel($req->period_from) }} – {{ $periodLabel($req->period_to->copy()->startOfMonth()) }}</dd></div>
                @if($req->document_number)
                    <div><dt>เลขที่เอกสาร</dt><dd>{{ $req->document_number }} · {{ $req->issued_at?->format('d/m/Y H:i') }} · โดย {{ $req->issuer?->name }}</dd></div>
                @endif
            </dl>
        </x-royal.card>

        <x-royal.card title="รายการ VAT" icon="fa-list" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เดือน</th><th>ที่มา</th><th>เก็บจาก</th><th class="num">ยอดขาย</th><th class="num">VAT</th></tr></thead>
                    <tbody>
                        @forelse($records as $rec)
                            <tr>
                                <td data-label="เดือน">{{ $periodLabel($rec->tax_period) }}</td>
                                <td data-label="ที่มา">{{ $rec->source_type === 'pos' ? 'POS #'.$rec->source_id : 'ออเดอร์ #'.$rec->source_id }}</td>
                                <td data-label="เก็บจาก">{{ $rec->collected_from === 'seller' ? 'หักจากเงินร้าน' : 'ลูกค้าจ่ายเพิ่ม' }}</td>
                                <td data-label="ยอดขาย" class="num">{{ number_format($rec->sale_amount, 2) }}</td>
                                <td data-label="VAT" class="num">{{ number_format($rec->vat_amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-royal.empty title="ไม่มีรายการ VAT ผูกกับคำขอนี้" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>
    </div>

    <div class="space-y-5">
        <div class="tr-total">
            <span class="tr-hint">VAT รวม ({{ number_format($req->record_count) }} รายการ)</span>
            <b>฿{{ number_format($req->vat_total, 2) }}</b>
            <span class="tr-hint">ยอดขายรวม VAT ฿{{ number_format($req->sale_total, 2) }}</span>
        </div>

        @if($req->status === 'pending')
            <x-royal.card title="ออกเอกสาร" icon="fa-stamp">
                <form method="POST" action="{{ route('admin.tax-invoices.issue', $req) }}" class="space-y-3" data-confirm="ยืนยันออกเอกสารให้คำขอนี้?">
                    @csrf
                    <textarea name="admin_note" rows="2" placeholder="หมายเหตุ (ไม่บังคับ)" class="tr-textarea"></textarea>
                    <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-check" aria-hidden="true"></i> ออกเลขที่เอกสาร</button>
                </form>
            </x-royal.card>
            <x-royal.card title="ไม่อนุมัติ" icon="fa-circle-xmark">
                <form method="POST" action="{{ route('admin.tax-invoices.reject', $req) }}" class="space-y-3"
                      data-confirm="ไม่อนุมัติคำขอนี้? รายการ VAT จะกลับไปให้ร้านขอใหม่ได้" data-confirm-tone="danger">
                    @csrf
                    <textarea name="reject_reason" rows="2" required placeholder="เหตุผล เช่น เลขผู้เสียภาษีไม่ตรงกับ ภ.พ.20" class="tr-textarea">{{ old('reject_reason') }}</textarea>
                    @error('reject_reason')<p class="tr-error">{{ $message }}</p>@enderror
                    <button type="submit" class="tr-btn tr-btn-danger tr-btn-block">ไม่อนุมัติ</button>
                </form>
            </x-royal.card>
        @endif
    </div>
</div>
@endsection
