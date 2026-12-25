@extends('layouts.seller-v4')

@section('title', 'ใบกำกับภาษี '.$req->request_number)

{{-- ร้านค้า: รายละเอียดคำขอใบกำกับภาษี / เอกสารสำหรับพิมพ์ เมื่อแอดมินออกเลขที่แล้ว --}}
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6 space-y-5">
    @if(session('success'))
        <div class="rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 px-4 py-3 text-sm print:hidden">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-lg bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 px-4 py-3 text-sm print:hidden">{{ session('error') }}</div>
    @endif

    <div data-tour="shop.tax-invoice.actions" class="flex flex-wrap gap-3 print:hidden">
        <a href="{{ route('seller.tax-invoices.index') }}" class="px-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200">← กลับ</a>
        @if($req->status === 'issued')
            <button type="button" onclick="window.print()" class="px-4 py-2 rounded-lg bg-blue-600 hover:bg-blue-700 text-white">พิมพ์ / บันทึก PDF</button>
        @endif
        @if($req->status === 'pending')
            <form method="POST" action="{{ route('seller.tax-invoices.cancel', $req) }}" onsubmit="return confirm('ยกเลิกคำขอนี้? รายการ VAT จะกลับไปขอใหม่ได้')">
                @csrf
                <button type="submit" class="px-4 py-2 rounded-lg bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300">ยกเลิกคำขอ</button>
            </form>
        @endif
    </div>

    <div class="rounded-2xl bg-white dark:bg-gray-800 shadow p-6 space-y-4 text-gray-900 dark:text-gray-100">
        <div data-tour="shop.tax-invoice.head" class="flex flex-col md:flex-row justify-between gap-2">
            <div>
                <h1 class="text-xl font-bold">
                    {{ $req->status === 'issued' ? 'หนังสือรับรองการชำระภาษีมูลค่าเพิ่มแทนผู้ขาย' : 'คำขอใบกำกับภาษี' }}
                </h1>
                <p class="text-sm text-gray-600 dark:text-gray-400">Thai Prompt — แพลตฟอร์มเป็นผู้นำส่ง VAT ของยอดขายด้านล่างแล้ว</p>
            </div>
            <div class="text-sm md:text-right">
                <div>เลขที่คำขอ: <b>{{ $req->request_number }}</b></div>
                @if($req->document_number)
                    <div>เลขที่เอกสาร: <b>{{ $req->document_number }}</b></div>
                    <div>วันที่ออก: {{ $req->issued_at?->format('d/m/Y') }}</div>
                @endif
                <div>สถานะ: <b>{{ $req->statusLabel() }}</b></div>
            </div>
        </div>

        <div data-tour="shop.tax-invoice.taxpayer" class="text-sm grid grid-cols-1 md:grid-cols-2 gap-2">
            <div>ผู้เสียภาษี: <b>{{ $req->taxpayer_name }}</b> ({{ $req->branch ?: 'สำนักงานใหญ่' }})</div>
            <div>เลขประจำตัวผู้เสียภาษี: <b>{{ $req->tax_id }}</b></div>
            <div class="md:col-span-2">ที่อยู่: {{ $req->taxpayer_address }}</div>
            <div class="md:col-span-2">ช่วงภาษี: {{ $periodLabel($req->period_from) }} – {{ $periodLabel($req->period_to->copy()->startOfMonth()) }}</div>
        </div>

        @if($req->status === 'rejected' && $req->reject_reason)
            <div class="rounded-lg bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 px-4 py-3 text-sm">เหตุผลที่ไม่อนุมัติ: {{ $req->reject_reason }}</div>
        @endif

        <div data-tour="shop.tax-invoice.table" class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                        <th class="py-2 pr-3">เดือนภาษี</th>
                        <th class="py-2 pr-3">ที่มา</th>
                        <th class="py-2 pr-3 text-right">ยอดขายรวม VAT</th>
                        <th class="py-2 pr-3 text-right">มูลค่าก่อน VAT</th>
                        <th class="py-2 text-right">VAT</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($records as $rec)
                        <tr>
                            <td class="py-1.5 pr-3">{{ $periodLabel($rec->tax_period) }}</td>
                            <td class="py-1.5 pr-3">{{ $rec->source_type === 'pos' ? 'ขายหน้าร้าน POS #'.$rec->source_id : 'ออเดอร์ #'.$rec->source_id }}</td>
                            <td class="py-1.5 pr-3 text-right">{{ number_format($rec->sale_amount, 2) }}</td>
                            <td class="py-1.5 pr-3 text-right">{{ number_format($rec->base_amount, 2) }}</td>
                            <td class="py-1.5 text-right">{{ number_format($rec->vat_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="font-bold border-t border-gray-300 dark:border-gray-600">
                        <td class="py-2 pr-3" colspan="2">รวม {{ number_format($req->record_count) }} รายการ</td>
                        <td class="py-2 pr-3 text-right">{{ number_format($req->sale_total, 2) }}</td>
                        <td class="py-2 pr-3 text-right">{{ number_format($req->base_total, 2) }}</td>
                        <td class="py-2 text-right">{{ number_format($req->vat_total, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">
            รายการในเอกสารนี้ผูกกับเลขที่คำขอเดียว ใช้ขอซ้ำไม่ได้ — โปรดใช้เอกสารนี้ประกอบการยื่น ภ.พ.30 เพื่อไม่ให้ชำระ/เคลม VAT ซ้ำซ้อน
        </p>
    </div>
</div>
@endsection
