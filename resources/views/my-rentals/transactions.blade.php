@extends('layouts.app')

@section('title', 'ประวัติธุรกรรม')

@section('content')
<x-chatbot.page title="💳 ประวัติธุรกรรม" :back="route('my-rentals.index')">
    <div class="space-y-6">
        <section class="flex flex-wrap items-center justify-between gap-4 p-6 rounded-2xl shadow-lg bg-gradient-to-r from-blue-500 to-purple-600 text-white">
            <div>
                <h2 class="text-lg font-bold mb-1">💰 สรุปค่าใช้จ่ายเดือนนี้</h2>
                <p>{{ now()->format('F Y') }}</p>
            </div>
            <p class="text-3xl md:text-4xl font-bold">฿{{ number_format($monthlySummary, 2) }}</p>
        </section>

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="ประเภท" name="type" :value="request('type')" :options="['' => 'ทุกประเภท', 'subscription' => 'Subscription', 'usage' => 'Usage', 'refund' => 'Refund']" />
                <x-chatbot.field label="วันที่เริ่มต้น" name="date_from" type="date" :value="request('date_from')" />
                <x-chatbot.field label="วันที่สิ้นสุด" name="date_to" type="date" :value="request('date_to')" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        <x-chatbot.card title="รายการธุรกรรม">
            <x-slot:actions><x-chatbot.badge>{{ $transactions->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$transactions" empty="ไม่มีรายการธุรกรรม" :columns="['วันที่' => false, 'บอท' => false, 'ประเภท' => false, 'รายละเอียด' => false, 'จำนวนเงิน' => true, 'สถานะ' => false]">
                @foreach($transactions as $transaction)
                    <tr>
                        <td>
                            {{ $transaction->created_at->format('d/m/Y') }}
                            <div class="text-gray-600 dark:text-gray-400">{{ $transaction->created_at->format('H:i') }}</div>
                        </td>
                        <td>
                            <strong>{{ $transaction->rental->botProfile->display_name }}</strong>
                            <div class="text-gray-600 dark:text-gray-400">{{ $transaction->rental->rental_type === 'monthly' ? 'รายเดือน' : 'ต่อข้อความ' }}</div>
                        </td>
                        <td>
                            @if($transaction->type === 'subscription')
                                <x-chatbot.badge tone="primary">📅 Subscription</x-chatbot.badge>
                            @elseif($transaction->type === 'usage')
                                <x-chatbot.badge tone="success">💬 Usage</x-chatbot.badge>
                            @elseif($transaction->type === 'refund')
                                <x-chatbot.badge tone="info">🔄 Refund</x-chatbot.badge>
                            @endif
                        </td>
                        <td>
                            {{ $transaction->description }}
                            @if($transaction->message_count)
                                <div class="text-gray-600 dark:text-gray-400">{{ $transaction->message_count }} ข้อความ @ ฿{{ number_format($transaction->rate_per_message, 2) }}</div>
                            @endif
                            @if($transaction->period_start && $transaction->period_end)
                                <div class="text-gray-600 dark:text-gray-400">{{ $transaction->period_start->format('d/m/Y') }} - {{ $transaction->period_end->format('d/m/Y') }}</div>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <strong class="text-purple-600 dark:text-purple-400">฿{{ number_format($transaction->amount, 2) }}</strong>
                            @if($transaction->platform_commission > 0)
                                <div class="text-gray-600 dark:text-gray-400">ค่าคอมฯ: ฿{{ number_format($transaction->platform_commission, 2) }}</div>
                            @endif
                        </td>
                        <td>
                            @if($transaction->status === 'completed')
                                <x-chatbot.badge tone="success">สำเร็จ</x-chatbot.badge>
                            @elseif($transaction->status === 'pending')
                                <x-chatbot.badge tone="warning">รอดำเนินการ</x-chatbot.badge>
                            @elseif($transaction->status === 'failed')
                                <x-chatbot.badge tone="danger">ล้มเหลว</x-chatbot.badge>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-chatbot.table>
        </x-chatbot.card>

        @if($transactions->isNotEmpty())
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 sm:gap-6">
                <x-chatbot.stat label="Subscription" :value="'฿'.number_format($transactions->where('type', 'subscription')->sum('amount'), 2)" icon="fas fa-calendar-alt" tone="from-blue-500 to-purple-600" />
                <x-chatbot.stat label="Usage" :value="'฿'.number_format($transactions->where('type', 'usage')->sum('amount'), 2)" icon="fas fa-comment-dots" tone="from-green-500 to-emerald-500" />
                <x-chatbot.stat label="Refund" :value="'฿'.number_format($transactions->where('type', 'refund')->sum('amount'), 2)" icon="fas fa-undo" tone="from-amber-500 to-orange-500" />
            </div>
        @endif
    </div>
</x-chatbot.page>
@endsection
