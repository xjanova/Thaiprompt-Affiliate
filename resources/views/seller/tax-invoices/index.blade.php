@extends('layouts.seller-v4')

@section('title', 'ขอใบกำกับภาษี')

{{--
    ร้านค้า: ขอใบกำกับภาษีที่แพลตฟอร์มชำระ VAT แทนแล้ว (เจ้าของสั่ง 2026-12-19)
    ตัวแปร: $store, $canRequest (ร้านจด VAT), $periods (VAT ที่ยังไม่ได้ขอ แยกเดือน), $requests (ประวัติ)
--}}
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">🧾 ขอใบกำกับภาษี</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
            แพลตฟอร์มนำส่ง VAT 7% ของยอดขายร้านแทนให้แล้ว (ขายหน้าร้าน POS หักจากเงินร้าน · ออเดอร์ออนไลน์รวมอยู่ในราคาที่ลูกค้าจ่าย)
            ร้านที่จด VAT ขอเอกสารยืนยันการชำระได้ที่นี่ — แต่ละรายการขอได้ครั้งเดียว เพื่อไม่ให้เคลม VAT ซ้ำ
        </p>
    </div>

    @if(session('success'))
        <div class="rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 px-4 py-3 text-sm">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-lg bg-red-50 dark:bg-red-900/30 text-red-800 dark:text-red-300 px-4 py-3 text-sm">{{ session('error') }}</div>
    @endif

    @unless($canRequest)
        <div data-tour="shop.tax.notice" class="rounded-xl border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 p-4 text-sm text-amber-900 dark:text-amber-200">
            ร้านของคุณยังไม่ได้ตั้งเป็น "จดทะเบียน VAT" — ร้านที่ไม่ได้จด VAT ไม่ต้องขอเอกสารนี้ (ระบบไม่คิด VAT กับลูกค้าของร้าน)
            ถ้าร้านจด VAT แล้ว กรุณาแจ้งแอดมินพร้อมเอกสาร ภ.พ.20
        </div>
    @endunless

    <form method="POST" action="{{ route('seller.tax-invoices.store') }}" x-data="{ picked: [] }"
          class="rounded-2xl bg-white dark:bg-gray-800 shadow p-5 space-y-5">
        @csrf
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white">VAT ที่ยังไม่ได้ขอเอกสาร</h2>

        @if($periods->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">ยังไม่มีรายการ VAT ที่ขอได้</p>
        @else
            <div class="overflow-x-auto" data-tour="shop.tax.periods">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="text-left text-gray-500 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                            <th class="py-2 pr-3">เลือก</th>
                            <th class="py-2 pr-3">เดือนภาษี</th>
                            <th class="py-2 pr-3 text-right">รายการ</th>
                            <th class="py-2 pr-3 text-right">ยอดขายรวม VAT</th>
                            <th class="py-2 pr-3 text-right">มูลค่าก่อน VAT</th>
                            <th class="py-2 text-right">VAT ที่ชำระแล้ว</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($periods as $p)
                            <tr class="text-gray-900 dark:text-gray-100">
                                <td class="py-2 pr-3">
                                    <input type="checkbox" name="periods[]" value="{{ $p['period'] }}" x-model="picked" @disabled(! $canRequest)
                                           class="w-5 h-5 rounded border-gray-300 dark:border-gray-600">
                                </td>
                                <td class="py-2 pr-3">{{ $p['label'] }}</td>
                                <td class="py-2 pr-3 text-right">{{ number_format($p['count']) }}</td>
                                <td class="py-2 pr-3 text-right">฿{{ number_format($p['sale_total'], 2) }}</td>
                                <td class="py-2 pr-3 text-right">฿{{ number_format($p['base_total'], 2) }}</td>
                                <td class="py-2 text-right font-semibold">฿{{ number_format($p['vat_total'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if($canRequest && $periods->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4" data-tour="shop.tax.taxpayer">
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">เลขประจำตัวผู้เสียภาษี (13 หลัก)</span>
                    <input type="text" name="tax_id" inputmode="numeric" maxlength="20" required value="{{ old('tax_id', $store?->tax_id) }}"
                           class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">ชื่อผู้เสียภาษี / ชื่อบริษัท</span>
                    <input type="text" name="taxpayer_name" maxlength="255" required value="{{ old('taxpayer_name', $store?->company_name ?: $store?->store_name) }}"
                           class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                </label>
                <label class="block text-sm md:col-span-2">
                    <span class="text-gray-700 dark:text-gray-300">ที่อยู่ตามทะเบียนภาษี</span>
                    <textarea name="taxpayer_address" rows="2" maxlength="1000" required
                              class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">{{ old('taxpayer_address', $store?->store_address) }}</textarea>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">สำนักงานใหญ่ / สาขา (ถ้ามี)</span>
                    <input type="text" name="branch" maxlength="50" value="{{ old('branch', 'สำนักงานใหญ่') }}"
                           class="mt-1 w-full px-3 py-2 rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                </label>
            </div>
            @if($errors->any())
                <ul class="text-sm text-red-600 dark:text-red-400 list-disc pl-5">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            <button type="submit" data-tour="shop.tax.submit" :disabled="picked.length === 0" x-data="{ sending: false }" @click="sending = true" :class="{ 'opacity-50': picked.length === 0 }"
                    class="w-full md:w-auto px-6 py-3 rounded-lg bg-blue-600 hover:bg-blue-700 dark:bg-blue-500 dark:hover:bg-blue-600 text-white font-semibold transition">
                ส่งคำขอใบกำกับภาษี
            </button>
        @endif
    </form>

    <div class="rounded-2xl bg-white dark:bg-gray-800 shadow p-5" data-tour="shop.tax.history">
        <h2 class="text-lg font-semibold text-gray-900 dark:text-white mb-3">ประวัติคำขอ</h2>
        @forelse($requests as $r)
            <a href="{{ route('seller.tax-invoices.show', $r) }}"
               class="flex flex-col md:flex-row md:items-center justify-between gap-1 py-3 border-b border-gray-100 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700/50 px-2 rounded">
                <span class="font-medium text-gray-900 dark:text-white">{{ $r->request_number }}</span>
                <span class="text-sm text-gray-600 dark:text-gray-400">{{ $r->period_from->format('m/Y') }} – {{ $r->period_to->format('m/Y') }} · VAT ฿{{ number_format($r->vat_total, 2) }}</span>
                <span class="text-sm font-semibold {{ $r->status === 'issued' ? 'text-emerald-600 dark:text-emerald-400' : ($r->status === 'pending' ? 'text-amber-600 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400') }}">{{ $r->statusLabel() }}</span>
            </a>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">ยังไม่มีคำขอ</p>
        @endforelse
        <div class="mt-4">{{ $requests->links() }}</div>
    </div>
</div>
@endsection
