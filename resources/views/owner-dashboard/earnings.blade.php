@extends('layouts.app')

@section('title', 'รายงานรายได้')

@section('content')
<x-chatbot.page title="📊 รายงานรายได้" :back="route('owner-dashboard.index')" x-data="{ method: {{ Js::from(old('payout_method', '')) }} }">
    <x-chatbot.flash />

    <div class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            <x-chatbot.stat label="รายได้รวม (Gross)" :value="'฿'.number_format($summary['total_gross'], 2)" icon="fas fa-money-bill" tone="from-blue-500 to-purple-600" />
            <x-chatbot.stat label="ค่าคอมมิชชั่น" :value="'฿'.number_format($summary['total_commission'], 2)" icon="fas fa-percent" tone="from-red-500 to-orange-500" />
            <x-chatbot.stat label="รายได้สุทธิ (Net)" :value="'฿'.number_format($summary['total_net'], 2)" icon="fas fa-coins" tone="from-green-500 to-emerald-500" />
            <x-chatbot.stat label="ถอนได้" :value="'฿'.number_format($balance['available'], 2)" icon="fas fa-hourglass-half" tone="from-amber-500 to-orange-500" />
        </div>

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="เดือน" name="month" :value="request('month')" :options="['' => 'เดือนปัจจุบัน'] + $availableMonths->mapWithKeys(fn ($month) => [$month => \Carbon\Carbon::parse($month.'-01')->format('F Y')])->all()" />
                <x-chatbot.field label="บอท" name="bot_id" :value="request('bot_id')" :options="['' => 'ทุกบอท'] + $bots->pluck('display_name', 'id')->all()" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        @if(! $kycVerified)
            <x-chatbot.notice tone="warning">
                {{ \App\Services\RentalService::KYC_REQUIRED_MESSAGE }}
                <a href="{{ route('user.kyc.index') }}" class="font-medium underline">ไปหน้ายืนยันตัวตน</a>
            </x-chatbot.notice>
        @elseif($balance['available'] >= \App\Services\RentalService::MIN_PAYOUT)
            <section class="flex flex-wrap items-center justify-between gap-4 p-6 rounded-2xl border bg-blue-50 dark:bg-blue-900/30 border-blue-200 dark:border-blue-800 text-blue-800 dark:text-blue-200">
                <div>
                    <p class="font-bold">คุณมีรายได้ที่ถอนได้ ฿{{ number_format($balance['available'], 2) }}</p>
                    <p class="text-sm">ยอดขั้นต่ำสำหรับขอถอน: ฿100</p>
                </div>
                <x-chatbot.button tone="success" icon="fas fa-money-bill-wave" @click="$refs.payout.showModal()">ขอถอนเงิน</x-chatbot.button>
            </section>
        @endif

        <x-chatbot.card title="รายการรายได้">
            <x-slot:actions><x-chatbot.badge>{{ $earnings->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$earnings" empty="ไม่มีรายการรายได้" :columns="['วันที่' => false, 'บอท' => false, 'รายละเอียด' => false, 'Gross' => true, 'Commission' => true, 'Net' => true]">
                @foreach($earnings as $earning)
                    <tr>
                        <td>{{ \Carbon\Carbon::parse($earning->earning_date)->format('d/m/Y') }}</td>
                        <td>
                            <strong>{{ $earning->botProfile->display_name }}</strong>
                            @if($earning->rental)
                                <div class="text-gray-600 dark:text-gray-400">{{ $earning->rental->rental_type === 'monthly' ? 'รายเดือน' : 'ต่อข้อความ' }}</div>
                            @endif
                        </td>
                        <td>
                            {{ $earning->description }}
                            @if($earning->transaction)
                                <div class="text-gray-600 dark:text-gray-400">Ref: #{{ $earning->transaction->id }}</div>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($earning->gross_amount, 2) }}</td>
                        <td class="text-right whitespace-nowrap text-red-600 dark:text-red-400">
                            -฿{{ number_format($earning->commission, 2) }}
                            <div class="text-gray-600 dark:text-gray-400">({{ number_format($earning->commission_rate, 2) }}%)</div>
                        </td>
                        <td class="text-right whitespace-nowrap font-bold text-green-700 dark:text-green-400">฿{{ number_format($earning->net_amount, 2) }}</td>
                    </tr>
                @endforeach

                <x-slot:foot>
                    <tr>
                        <th scope="row" colspan="3" class="text-right">รวมหน้านี้:</th>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($earnings->sum('gross_amount'), 2) }}</td>
                        <td class="text-right whitespace-nowrap text-red-600 dark:text-red-400">-฿{{ number_format($earnings->sum('commission'), 2) }}</td>
                        <td class="text-right whitespace-nowrap text-green-700 dark:text-green-400">฿{{ number_format($earnings->sum('net_amount'), 2) }}</td>
                    </tr>
                </x-slot:foot>
            </x-chatbot.table>
        </x-chatbot.card>
    </div>

    @if($kycVerified && $balance['available'] >= \App\Services\RentalService::MIN_PAYOUT)
        <x-chatbot.dialog x-ref="payout" title="ขอถอนเงิน" :action="route('owner-dashboard.request-payout')" submit="ส่งคำขอ" tone="success">
            <input type="hidden" name="request_key" value="{{ Str::uuid() }}">
            <x-chatbot.notice>
                <strong>ยอดที่ถอนได้:</strong> ฿{{ number_format($balance['available'], 2) }}
                @if($taxNote)<br>{{ $taxNote }}@endif
            </x-chatbot.notice>
            <x-chatbot.field label="จำนวนเงินที่ต้องการถอน" name="amount" type="number" :min="\App\Services\RentalService::MIN_PAYOUT" :max="$balance['available']" step="0.01" required :value="old('amount')" help="ยอดขั้นต่ำ: ฿100" />
            <x-chatbot.field label="วิธีการจ่าย" name="payout_method" required x-model="method" :value="old('payout_method')" :options="['' => 'เลือกวิธีการ', 'bank_transfer' => 'โอนเข้าบัญชีธนาคาร', 'promptpay' => 'พร้อมเพย์']" />
            <div x-show="method === 'bank_transfer'">
                <x-chatbot.field label="ธนาคาร" name="bank_name" required ::required="method === 'bank_transfer'" :value="old('bank_name')" :options="['' => 'เลือกธนาคาร'] + array_combine(\App\Support\ThaiBankCodes::PAYOUT_BANKS, \App\Support\ThaiBankCodes::PAYOUT_BANKS)" />
            </div>
            <x-chatbot.field label="เลขที่บัญชี/พร้อมเพย์" name="account_number" required inputmode="numeric" maxlength="50" :value="old('account_number')" />
            <x-chatbot.field label="ชื่อบัญชี" name="account_name" required maxlength="255" :value="old('account_name')" help="ใช้บัญชีชื่อเดียวกับที่ยืนยันตัวตน" />
        </x-chatbot.dialog>
    @endif
</x-chatbot.page>
@endsection
