@extends('layouts.admin-royal')

@section('title', 'หนังสือรับรอง 50 ทวิ')

{{-- แอดมิน: หนังสือรับรองรายเดือน + ข้อมูลบริษัทผู้หัก — ตัวแปร $certificates, $totals (ต่อสถานะ), $month (Carbon), $status, $payer, $ready --}}
@php
    $sum = fn (string $field) => (float) ($totals['issued'][$field] ?? 0) + (float) ($totals['awaiting'][$field] ?? 0);
    $ym = $month->format('Y-m');
    $tones = ['awaiting' => ['warning', 'fa-clock'], 'issued' => ['success', 'fa-circle-check'], 'cancelled' => ['danger', 'fa-ban']];
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.withholding-certificates.index', ['month' => $ym]), 'active' => $status === 'all', 'count' => $totals->sum('items')]];
    foreach (\App\Models\WithholdingCertificate::STATUS_LABELS as $key => $label) {
        $tabs[] = ['label' => $label, 'icon' => $tones[$key][1], 'href' => route('admin.withholding-certificates.index', ['month' => $ym, 'status' => $key]), 'active' => $status === $key, 'count' => (int) ($totals[$key]['items'] ?? 0), 'hot' => $key === 'awaiting'];
    }
    $textLabels = ['general' => 'รายได้อื่นและค่าแนะนำ', 'fresh' => 'ยอดขายตลาดไทยพร้อม', 'shop_no_vat' => 'ยอดขายร้าน e-commerce (ไม่จด VAT)', 'shop' => 'ยอดขายร้าน e-commerce (จด VAT)', 'rider' => 'รายได้ไรเดอร์', 'own' => 'เงินที่เติมเองหรือได้คืน', 'bot_rental' => 'รายได้เช่าบอท'];
@endphp

@section('content')
<x-royal.page-header title="หนังสือรับรอง 50 ทวิ" icon="fa-file-signature" sub="ระบบออกให้เองเมื่อโอนเงินถอนที่มีการหักภาษีสำเร็จ และผู้รับเงินกรอกข้อมูลครบ" />

<div class="space-y-4 md:space-y-5">
    @unless($ready)
        <x-royal.alert tone="warning">ยังไม่ได้กรอกข้อมูลบริษัทผู้หักภาษี ระบบจึงยังไม่ออกเลขที่ให้ใคร กรอกที่ด้านล่างแล้วใบที่รออยู่จะออกให้เอง</x-royal.alert>
    @endunless

    <x-royal.stats :items="[
        ['label' => 'เงินได้ที่หักภาษี', 'value' => '฿'.number_format($sum('income'), 2), 'icon' => 'fa-coins'],
        ['label' => 'ภาษีที่ต้องนำส่ง', 'value' => '฿'.number_format($sum('tax'), 2), 'icon' => 'fa-receipt', 'tone' => 'info'],
        ['label' => 'ออกแล้ว', 'value' => number_format((int) ($totals['issued']['items'] ?? 0)), 'unit' => 'ใบ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'รอข้อมูล', 'value' => number_format((int) ($totals['awaiting']['items'] ?? 0)), 'unit' => 'ใบ', 'icon' => 'fa-clock', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        <div class="flex flex-wrap items-end gap-3 p-4">
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <div><label class="tr-label" for="wc-month">เดือนที่จ่ายเงิน</label><input id="wc-month" type="month" name="month" value="{{ $ym }}" class="tr-input"></div>
                <button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ดูเดือนนี้</button>
            </form>
            <a class="tr-btn" href="{{ route('admin.withholding-certificates.export', ['kind' => 'individual', 'month' => $ym]) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> ไฟล์ ภ.ง.ด.3</a>
            <a class="tr-btn" href="{{ route('admin.withholding-certificates.export', ['kind' => 'company', 'month' => $ym]) }}"><i class="fas fa-file-csv" aria-hidden="true"></i> ไฟล์ ภ.ง.ด.53</a>
        </div>
        <x-royal.tabs label="กรองตามสถานะ" :items="$tabs" />
        @if($certificates->isEmpty())
            <x-royal.empty title="ไม่มีรายการในเดือนนี้" icon="fa-file-signature" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เลขที่</th><th>ผู้รับเงิน</th><th>วันที่จ่าย</th><th class="num">เงินได้</th><th class="num">ภาษีนำส่ง</th><th>สถานะ</th><th>จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($certificates as $c)
                            <tr>
                                <td data-label="เลขที่"><span>{{ $c->certificate_number ?? '-' }}<span class="sub">{{ $c->formLabel() }}</span></span></td>
                                <td data-label="ผู้รับเงิน"><span>{{ $c->payee_name ?? $c->user?->name ?? 'ไม่พบบัญชี' }}<span class="sub">{{ $c->user?->member_number }}</span></span></td>
                                <td data-label="วันที่จ่าย" class="whitespace-nowrap">{{ $c->paid_on->format('d/m/Y') }}</td>
                                <td data-label="เงินได้" class="num">฿{{ number_format((float) $c->income_total, 2) }}</td>
                                <td data-label="ภาษีนำส่ง" class="num"><span>฿{{ number_format((float) $c->tax_total, 2) }}@if((float) $c->platform_tax > 0)<span class="sub">แพลตฟอร์มออก ฿{{ number_format((float) $c->platform_tax, 2) }}</span>@endif</span></td>
                                <td data-label="สถานะ"><span><x-royal.status :tone="$tones[$c->status][0]" :icon="$tones[$c->status][1]" :label="$c->statusLabel()" />@if($c->cancel_reason)<span class="sub">{{ $c->cancel_reason }}</span>@endif</span></td>
                                <td data-label="จัดการ">
                                    @if($c->status !== 'awaiting')<a class="tr-link" href="{{ route('admin.withholding-certificates.show', $c) }}">เปิดเอกสาร</a>@endif
                                    @if($c->isIssued())
                                        <details class="mt-1">
                                            <summary class="tr-link cursor-pointer">ยกเลิกแล้วออกใหม่</summary>
                                            <form method="POST" action="{{ route('admin.withholding-certificates.reissue', $c) }}" class="mt-2 space-y-2" data-confirm="ยกเลิกใบ {{ $c->certificate_number }} แล้วออกใบใหม่?">
                                                @csrf
                                                <input name="reason" class="tr-input" maxlength="500" required placeholder="เหตุผล เช่น ที่อยู่ผิด" aria-label="เหตุผลที่ยกเลิก">
                                                <button type="submit" class="tr-btn tr-btn-danger-outline">ยืนยัน</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    {{ $certificates->links('components.royal.pagination') }}

    <form method="POST" action="{{ route('admin.withholding-certificates.payer') }}" enctype="multipart/form-data" class="tr-card">
        @csrf
        <x-royal.section title="บริษัทผู้หักภาษี" icon="fa-building" hint="ข้อมูลตาม ภ.พ.20 หรือหนังสือรับรองบริษัท ใบที่ออกไปแล้วจะไม่เปลี่ยนตาม">
            @foreach(['name' => 'ชื่อบริษัท', 'tax_id' => 'เลขประจำตัวผู้เสียภาษี (13 หลัก)', 'address' => 'ที่อยู่บริษัท', 'signer_name' => 'ชื่อผู้มีอำนาจลงนาม', 'signer_position' => 'ตำแหน่งผู้ลงนาม'] as $field => $label)
                <div>
                    <label class="tr-label" for="wp-{{ $field }}">{{ $label }}@if($field !== 'signer_position') <span class="req">*</span>@endif</label>
                    <input id="wp-{{ $field }}" name="{{ $field }}" class="tr-input w-full" maxlength="{{ $field === 'address' ? 500 : 255 }}" value="{{ old($field, $payer[$field]) }}" @required($field !== 'signer_position')>
                    @error($field)<p class="tr-hint text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div>
                <label class="tr-label" for="wp-signature">รูปลายเซ็น (PNG หรือ JPG ไม่เกิน 1 MB)</label>
                <input id="wp-signature" type="file" name="signature" accept="image/png,image/jpeg" class="tr-input w-full">
                <p class="tr-hint">{{ $payer['signature_path'] ? 'มีลายเซ็นแล้ว เลือกไฟล์ใหม่เมื่อต้องการเปลี่ยน' : 'ไม่ใส่ก็ได้ เอกสารจะเว้นที่ไว้ให้เซ็นเอง' }}</p>
                @error('signature')<p class="tr-hint text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
            </div>
        </x-royal.section>
        <x-royal.section title="คำอธิบายเงินได้ในเอกสาร" icon="fa-pen" hint="ข้อความที่พิมพ์ในช่องประเภทเงินได้ ให้นักบัญชียืนยันก่อนใช้จริง">
            @foreach($textLabels as $source => $label)
                <div>
                    <label class="tr-label" for="wt-{{ $source }}">{{ $label }}</label>
                    <input id="wt-{{ $source }}" name="texts[{{ $source }}]" class="tr-input w-full" maxlength="150" value="{{ old('texts.'.$source, $payer['texts'][$source]) }}">
                </div>
            @endforeach
        </x-royal.section>
        <div class="p-4"><button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button></div>
    </form>
</div>
@endsection
