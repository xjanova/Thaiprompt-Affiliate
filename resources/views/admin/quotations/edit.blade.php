@extends('layouts.admin-royal')

@section('title', 'แก้ไขใบเสนอราคา '.$softwareQuotation->quotation_number)

@php($q = $softwareQuotation)

@section('content')
<x-royal.page-header :title="'แก้ไข '.$q->quotation_number" icon="fa-pen" :sub="$q->customer_name" :back="route('admin.software-quotations.show', $q)" />

<form method="POST" action="{{ route('admin.software-quotations.update', $q) }}" data-once class="grid grid-cols-1 xl:grid-cols-3 gap-5 items-start">
    @csrf
    @method('PUT')
    <div class="xl:col-span-2">
        <x-royal.card title="ส่วนลด ภาษี และระยะยืนราคา" icon="fa-percent">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div><label class="tr-label" for="e-discount">ส่วนลด (%)</label><input id="e-discount" type="number" name="discount_percentage" min="0" max="100" step="0.01" value="{{ old('discount_percentage', $q->discount_percentage) }}" class="tr-input"></div>
                <div><label class="tr-label" for="e-tax">อัตราภาษี (%)</label><input id="e-tax" type="number" name="tax_rate" min="0" max="100" step="0.01" value="{{ old('tax_rate', $q->tax_rate) }}" class="tr-input"></div>
                <div><label class="tr-label" for="e-valid">ยืนราคาถึง</label><input id="e-valid" type="date" name="valid_until" value="{{ old('valid_until', $q->valid_until?->format('Y-m-d')) }}" class="tr-input"></div>
            </div>
            <div class="mt-4">
                <label class="tr-label" for="e-notes">หมายเหตุของแอดมิน</label>
                <textarea id="e-notes" name="admin_notes" rows="5" class="tr-textarea">{{ old('admin_notes', $q->admin_notes) }}</textarea>
            </div>
        </x-royal.card>
    </div>
    <div class="space-y-4">
        <div class="tr-total"><span class="tr-hint">ยอดสุทธิปัจจุบัน</span><b>฿{{ number_format($q->total_amount, 2) }}</b><span class="tr-hint">บันทึกแล้วระบบคำนวณยอดใหม่จากส่วนลดและภาษี</span></div>
        <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
        <a href="{{ route('admin.software-quotations.show', $q) }}" class="tr-btn tr-btn-block">ยกเลิก</a>
    </div>
</form>
@endsection
