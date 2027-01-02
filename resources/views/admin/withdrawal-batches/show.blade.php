@extends('layouts.admin-royal')

@section('title', 'ไฟล์โอน '.$batch->batch_ref)

@section('content')
<x-royal.page-header title="ไฟล์โอน {{ $batch->batch_ref }}" icon="fa-file-excel" sub="{{ $batch->product_label }} · สร้างโดย {{ $batch->creator->name ?? '—' }} เมื่อ {{ $batch->created_at->format('d/m/Y H:i') }}">
    <a href="{{ route('admin.withdrawal-batches.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> ไฟล์ทั้งหมด</a>
</x-royal.page-header>

@php
    $downloaded = $batch->first_downloaded_at !== null;
    $lastRow = $firstRow + $batch->items_count - 1;
    $canRecord = $batch->isOpen() && $downloaded;
@endphp
@if($extensionData)
    <script type="application/json" id="scb-batch-data">@json($extensionData)</script>
@endif
<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'สถานะ', 'value' => $batch->status_label, 'icon' => 'fa-flag', 'tone' => $batch->isOpen() ? 'warning' : null],
        ['label' => 'จำนวน', 'value' => number_format($batch->items_count), 'unit' => 'รายการ', 'icon' => 'fa-list'],
        ['label' => 'ยอดรวม', 'value' => '฿'.number_format($batch->total_amount, 2), 'icon' => 'fa-coins'],
        ['label' => 'ดาวน์โหลด', 'value' => number_format($batch->download_count), 'unit' => 'ครั้ง', 'icon' => 'fa-download', 'note' => $batch->first_downloaded_at?->format('d/m/Y H:i')],
    ]" />

    @if($batch->isOpen())
        <x-royal.card title="ส่งไฟล์ให้ธนาคาร" icon="fa-building-columns">
            @if($downloaded)
                <x-royal.alert tone="warning" title="ไฟล์นี้ดาวน์โหลดไปแล้ว" class="mb-4">เช็กใน SCB Business Anywhere ก่อนว่ายังไม่เคยอัปโหลดอ้างอิงกลุ่ม {{ $batch->batch_ref }} อัปโหลดซ้ำเงินจะออกสองรอบ</x-royal.alert>
            @endif
            <ol class="list-decimal pl-5 space-y-2 m-0">
                <li>ดาวน์โหลดไฟล์นี้ และเปิดเทมเพลตของ SCB (เมนู การชำระและโอนเงิน → Import files → ดาวน์โหลดเทมเพลต)</li>
                <li>กรอกหัวเทมเพลตตามตารางด้านล่าง ช่อง System Reference ID ดูได้จากข้อมูลบริษัทใน SCB</li>
                <li>คัดลอกช่อง B{{ $firstRow }} ถึง G{{ $lastRow }} จากไฟล์นี้ ไปวางแบบ "วางเฉพาะค่า" ที่ช่อง B{{ $firstRow }} ของเทมเพลต</li>
                <li>กด Generate Text File แล้วอัปโหลดไฟล์ .txt ที่ได้ในเมนู Import files หรือเลือกไฟล์ในกล่องของส่วนขยายที่มุมขวาล่างของหน้านี้ ส่วนขยายจะตรวจไฟล์แล้วใส่ให้ในหน้า SCB (<a href="{{ route('admin.withdrawal-batches.extension') }}" class="tr-link">ดาวน์โหลดส่วนขยาย</a>)</li>
                <li>ก่อนอนุมัติ ตรวจว่า SCB แสดง <b>{{ number_format($batch->items_count) }} รายการ ยอดรวม ฿{{ number_format($batch->total_amount, 2) }}</b> และชื่อผู้รับถูกต้อง</li>
            </ol>
            <dl class="tr-dl border-t border-tr-gold-line mt-4">
                <div><dt>เลขที่บัญชีตัดเงิน / หักค่าธรรมเนียม</dt><dd class="tr-num">{{ $batch->payer_account_no }}</dd></div>
                <div><dt>วันที่รายการมีผล</dt><dd class="tr-num">{{ $batch->value_date->format('d/m/Y') }}</dd></div>
                <div><dt>อ้างอิงกลุ่มรายการ</dt><dd class="tr-num">{{ $batch->batch_ref }}</dd></div>
                <div><dt>บริการโอน</dt><dd>{{ $product[1] }}@if($product[2]) → {{ $product[2] }}@endif</dd></div>
            </dl>
            <div class="flex flex-wrap gap-3 mt-4">
                {{-- โหลดหน้าใหม่หลังได้ไฟล์ เพื่อให้ส่วนบันทึกผลเปิดขึ้น --}}
                <form method="POST" action="{{ route('admin.withdrawal-batches.download', $batch) }}" x-data @submit="setTimeout(() => location.reload(), 3000)">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลดไฟล์ Excel</button>
                </form>
                @unless($downloaded)
                    <form method="POST" action="{{ route('admin.withdrawal-batches.cancel', $batch) }}" data-confirm="ยกเลิกไฟล์นี้? คำขอทุกรายการจะกลับไปรอโอน" data-confirm-tone="danger" data-confirm-ok="ยกเลิกไฟล์">
                        @csrf
                        <button type="submit" class="tr-btn"><i class="fas fa-ban" aria-hidden="true"></i> ยกเลิกไฟล์</button>
                    </form>
                @endunless
            </div>
        </x-royal.card>
    @endif

    <form method="POST" action="{{ route('admin.withdrawal-batches.results', $batch) }}"
          data-confirm="บันทึกผลตามรายงานธนาคาร? รายการที่สำเร็จจะแจ้งสมาชิกทันที รายการที่ไม่สำเร็จจะโอนใหม่ได้ ตรวจให้แน่ใจว่าเงินไม่ได้ออกจริง" data-confirm-ok="บันทึกผล">
        @csrf
        <x-royal.card title="รายการในไฟล์" icon="fa-list-ol" :hint="$canRecord ? 'เลือกผลตามรายงานสถานะการชำระเงินของ SCB' : null" flush>
            @if($canRecord)
                <x-slot:actions>
                    <button type="button" class="tr-btn" onclick="this.closest('form').querySelectorAll('select[data-result]').forEach(s => { if (!s.value) s.value = 'completed'; })">ที่เหลือสำเร็จทั้งหมด</button>
                </x-slot:actions>
            @endif
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>อ้างอิง</th><th>ชื่อบัญชี</th><th>บัญชีปลายทาง</th><th class="num">ยอดโอน</th><th>ผล</th></tr></thead>
                    <tbody>
                        @foreach($batch->payouts as $p)
                            <tr>
                                <td data-label="ลำดับ" class="tr-num">{{ $loop->iteration }}</td>
                                <td data-label="อ้างอิง"><a href="{{ route('admin.withdrawals.show', $p->withdrawal_request_id) }}" class="tr-link">{{ $p->partner_transaction_id }}</a></td>
                                <td data-label="ชื่อบัญชี">{{ $p->payee_name }}</td>
                                <td data-label="บัญชีปลายทาง"><span>{{ $p->payee_proxy_id ? 'พร้อมเพย์' : ($p->withdrawalRequest->payment_details['bank_name'] ?? $p->payee_bank_code) }}<span class="sub tr-num">{{ $p->payee_account_no ?: $p->payee_proxy_id }}</span></span></td>
                                <td data-label="ยอดโอน" class="num"><b>฿{{ number_format($p->amount, 2) }}</b></td>
                                <td data-label="ผล">
                                    @if($p->isOpen() && $canRecord)
                                        <select name="results[{{ $p->id }}]" data-result class="tr-select" aria-label="ผลโอนของ {{ $p->partner_transaction_id }}">
                                            <option value="">ยังไม่รู้ผล</option>
                                            <option value="completed" @selected(old('results.'.$p->id) === 'completed')>โอนสำเร็จ</option>
                                            <option value="failed" @selected(old('results.'.$p->id) === 'failed')>ไม่สำเร็จ เงินไม่ออก</option>
                                        </select>
                                    @else
                                        <x-royal.status :value="$p->isOpen() ? 'pending' : $p->status" :label="$p->status_label" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($canRecord)
                <div class="p-4 md:p-5 border-t border-tr-border flex flex-col md:flex-row gap-3 md:items-end">
                    <div class="flex-1">
                        <label for="note" class="tr-label">หลักฐานจากธนาคาร</label>
                        <input id="note" name="note" type="text" required minlength="5" maxlength="300" class="tr-input" value="{{ old('note') }}" placeholder="เช่น เลขที่รายการใน SCB และเวลาที่โอน">
                    </div>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> บันทึกผลโอน</button>
                </div>
            @endif
        </x-royal.card>
    </form>
</div>
@endsection
