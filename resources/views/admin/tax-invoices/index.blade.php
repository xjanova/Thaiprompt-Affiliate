@extends('layouts.admin-v4')

@section('title', 'คำขอใบกำกับภาษี')

{{-- แอดมิน: รายการคำขอใบกำกับภาษีของร้านที่จด VAT (2026-12-19) — ตัวแปร $requests, $status, $pendingCount --}}
@section('content')
<div class="space-y-5">
    <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">🧾 คำขอใบกำกับภาษี</h1>
        <p class="text-sm text-gray-600 dark:text-gray-400">VAT ที่แพลตฟอร์มชำระแทนร้าน — 1 รายการ VAT ผูกได้กับคำขอเดียว (กันเคลมซ้ำ)</p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach(['pending' => 'รอตรวจสอบ ('.$pendingCount.')', 'issued' => 'ออกแล้ว', 'rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิก', 'all' => 'ทั้งหมด'] as $key => $label)
            <a href="{{ route('admin.tax-invoices.index', ['status' => $key]) }}"
               class="px-4 py-2 rounded-lg text-sm {{ $status === $key ? 'bg-blue-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200' }}">{{ $label }}</a>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white dark:bg-gray-800 shadow overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="bg-gray-50 dark:bg-gray-700">
                <tr class="text-left text-gray-500 dark:text-gray-300">
                    <th class="px-4 py-3">เลขที่คำขอ</th>
                    <th class="px-4 py-3">ร้าน / ผู้เสียภาษี</th>
                    <th class="px-4 py-3">ช่วงภาษี</th>
                    <th class="px-4 py-3 text-right">VAT</th>
                    <th class="px-4 py-3">สถานะ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700 text-gray-900 dark:text-gray-100">
                @forelse($requests as $r)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                        <td class="px-4 py-3"><a class="text-blue-600 dark:text-blue-400 hover:underline" href="{{ route('admin.tax-invoices.show', $r) }}">{{ $r->request_number }}</a></td>
                        <td class="px-4 py-3">{{ $r->taxpayer_name }}<div class="text-xs text-gray-500 dark:text-gray-400">{{ $r->seller?->name }} · {{ $r->tax_id }}</div></td>
                        <td class="px-4 py-3">{{ $r->period_from->format('m/Y') }} – {{ $r->period_to->format('m/Y') }}</td>
                        <td class="px-4 py-3 text-right">฿{{ number_format($r->vat_total, 2) }}</td>
                        <td class="px-4 py-3">{{ $r->statusLabel() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">ไม่มีคำขอ</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $requests->links('components.royal.pagination') }}</div>
</div>
@endsection
