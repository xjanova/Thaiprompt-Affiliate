@extends('layouts.admin-v4')

@section('title', 'คำขอใบกำกับภาษี '.$req->request_number)

{{-- แอดมิน: ตรวจคำขอใบกำกับภาษี → ออกเลขที่เอกสาร หรือไม่อนุมัติ (ปล่อยรายการให้ร้านขอใหม่) --}}
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 space-y-5">
    @if(session('success'))
        <div class="rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-lg bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 px-4 py-3 text-sm">{{ session('error') }}</div>
    @endif

    <a href="{{ route('admin.tax-invoices.index') }}" class="inline-block px-4 py-2 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200">← กลับ</a>

    <div class="rounded-2xl bg-white dark:bg-gray-800 shadow p-6 space-y-3 text-gray-900 dark:text-gray-100">
        <h1 class="text-xl font-bold">{{ $req->request_number }} · {{ $req->statusLabel() }}</h1>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-sm">
            <div>ร้าน (ผู้ใช้): {{ $req->seller?->name }} ({{ $req->seller?->email }})</div>
            <div>ผู้เสียภาษี: <b>{{ $req->taxpayer_name }}</b> ({{ $req->branch ?: 'สำนักงานใหญ่' }})</div>
            <div>เลขผู้เสียภาษี: <b>{{ $req->tax_id }}</b></div>
            <div>ช่วงภาษี: {{ $periodLabel($req->period_from) }} – {{ $periodLabel($req->period_to->copy()->startOfMonth()) }}</div>
            <div class="md:col-span-2">ที่อยู่: {{ $req->taxpayer_address }}</div>
            <div>ยอดขายรวม VAT: ฿{{ number_format($req->sale_total, 2) }}</div>
            <div>VAT รวม: <b>฿{{ number_format($req->vat_total, 2) }}</b> ({{ number_format($req->record_count) }} รายการ)</div>
            @if($req->document_number)
                <div>เลขที่เอกสาร: <b>{{ $req->document_number }}</b> · {{ $req->issued_at?->format('d/m/Y H:i') }} · โดย {{ $req->issuer?->name }}</div>
            @endif
            @if($req->reject_reason)
                <div class="md:col-span-2 text-red-600 dark:text-red-400">เหตุผลที่ไม่อนุมัติ: {{ $req->reject_reason }}</div>
            @endif
        </div>
    </div>

    @if($req->status === 'pending')
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <form method="POST" action="{{ route('admin.tax-invoices.issue', $req) }}" onsubmit="return confirm('ยืนยันออกเอกสารให้คำขอนี้?')"
                  class="rounded-2xl bg-white dark:bg-gray-800 shadow p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-900 dark:text-white">ออกเอกสาร</h2>
                <textarea name="admin_note" rows="2" placeholder="หมายเหตุ (ไม่บังคับ)"
                          class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"></textarea>
                <button type="submit" class="w-full px-4 py-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">ออกเลขที่เอกสาร</button>
            </form>
            <form method="POST" action="{{ route('admin.tax-invoices.reject', $req) }}" onsubmit="return confirm('ไม่อนุมัติคำขอนี้? รายการ VAT จะกลับไปให้ร้านขอใหม่ได้')"
                  class="rounded-2xl bg-white dark:bg-gray-800 shadow p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-900 dark:text-white">ไม่อนุมัติ</h2>
                <textarea name="reject_reason" rows="2" required placeholder="เหตุผล เช่น เลขผู้เสียภาษีไม่ตรงกับ ภ.พ.20"
                          class="w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"></textarea>
                @error('reject_reason')<p class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                <button type="submit" class="w-full px-4 py-3 rounded-lg bg-red-600 hover:bg-red-700 text-white font-semibold">ไม่อนุมัติ</button>
            </form>
        </div>
    @endif

    <div class="rounded-2xl bg-white dark:bg-gray-800 shadow overflow-x-auto">
        <table class="min-w-full text-sm text-gray-900 dark:text-gray-100">
            <thead class="bg-gray-50 dark:bg-gray-700 text-gray-500 dark:text-gray-300 text-left">
                <tr><th class="px-4 py-2">เดือน</th><th class="px-4 py-2">ที่มา</th><th class="px-4 py-2">เก็บจาก</th><th class="px-4 py-2 text-right">ยอดขาย</th><th class="px-4 py-2 text-right">VAT</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                @foreach($records as $rec)
                    <tr>
                        <td class="px-4 py-2">{{ $periodLabel($rec->tax_period) }}</td>
                        <td class="px-4 py-2">{{ $rec->source_type === 'pos' ? 'POS #'.$rec->source_id : 'ออเดอร์ #'.$rec->source_id }}</td>
                        <td class="px-4 py-2">{{ $rec->collected_from === 'seller' ? 'หักจากเงินร้าน' : 'ลูกค้าจ่ายเพิ่ม' }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($rec->sale_amount, 2) }}</td>
                        <td class="px-4 py-2 text-right">{{ number_format($rec->vat_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
