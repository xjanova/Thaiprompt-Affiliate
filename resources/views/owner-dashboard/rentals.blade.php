@extends('layouts.app')

@section('title', 'จัดการผู้เช่า')

@section('content')
<x-chatbot.page title="👥 จัดการผู้เช่า" :back="route('owner-dashboard.index')">
    <div class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
            <x-chatbot.stat label="การเช่าทั้งหมด" :value="$stats['total_rentals']" icon="fas fa-users" tone="from-blue-500 to-purple-600" />
            <x-chatbot.stat label="Active" :value="$stats['active_rentals']" icon="fas fa-check" tone="from-green-500 to-emerald-500" />
            <x-chatbot.stat label="รายเดือน" :value="$stats['monthly_rentals']" icon="fas fa-calendar-alt" tone="from-amber-500 to-orange-500" />
            <x-chatbot.stat label="ต่อข้อความ" :value="$stats['per_message_rentals']" icon="fas fa-comment-dots" tone="from-blue-500 to-cyan-500" />
        </div>

        <x-chatbot.card>
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
                <x-chatbot.field label="สถานะ" name="status" hide-label :value="request('status')" :options="['' => 'ทุกสถานะ', 'active' => 'Active', 'expired' => 'หมดอายุ', 'cancelled' => 'ยกเลิก']" />
                <x-chatbot.field label="บอท" name="bot_id" hide-label :value="request('bot_id')" :options="['' => 'ทุกบอท'] + $bots->pluck('display_name', 'id')->all()" />
                <x-chatbot.field label="ประเภท" name="type" hide-label :value="request('type')" :options="['' => 'ทุกประเภท', 'monthly' => 'รายเดือน', 'per_message' => 'ต่อข้อความ']" />
                <x-chatbot.button type="submit" icon="fas fa-filter">กรอง</x-chatbot.button>
            </form>
        </x-chatbot.card>

        <x-chatbot.card title="รายการผู้เช่า">
            <x-slot:actions><x-chatbot.badge>{{ $rentals->total() }} รายการ</x-chatbot.badge></x-slot:actions>
            <x-chatbot.table :rows="$rentals" empty="ยังไม่มีผู้เช่า" :columns="['ผู้เช่า' => false, 'บอท' => false, 'ประเภท' => false, 'ราคา' => true, 'วันที่เริ่ม' => false, 'สถานะ' => false, 'Usage' => true]">
                @foreach($rentals as $rental)
                    <tr>
                        <td>
                            <strong>{{ $rental->renter->name }}</strong>
                            <div class="text-gray-600 dark:text-gray-400">{{ $rental->renter->email }}</div>
                        </td>
                        <td class="font-bold">{{ $rental->botProfile->display_name }}</td>
                        <td>
                            @if($rental->rental_type === 'monthly')
                                <x-chatbot.badge tone="primary">รายเดือน</x-chatbot.badge>
                            @else
                                <x-chatbot.badge tone="success">ต่อข้อความ</x-chatbot.badge>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">฿{{ number_format($rental->price, 2) }}</td>
                        <td class="whitespace-nowrap">
                            {{ $rental->start_date->format('d/m/Y') }}
                            @if($rental->rental_type === 'monthly' && $rental->isActive())
                                <div class="text-gray-600 dark:text-gray-400">เหลือ {{ $rental->days_remaining }} วัน</div>
                            @endif
                        </td>
                        <td class="whitespace-nowrap">
                            @if($rental->status === 'active')
                                <x-chatbot.badge tone="success">ACTIVE</x-chatbot.badge>
                            @elseif($rental->status === 'expired')
                                <x-chatbot.badge tone="warning">หมดอายุ</x-chatbot.badge>
                            @elseif($rental->status === 'cancelled')
                                <x-chatbot.badge tone="danger">ยกเลิก</x-chatbot.badge>
                            @endif
                            @if($rental->rental_type === 'monthly' && $rental->auto_renew && $rental->isActive())
                                <div class="mt-1 text-green-700 dark:text-green-400"><i class="fas fa-sync mr-1" aria-hidden="true"></i>Auto-renew</div>
                            @endif
                        </td>
                        <td class="text-right whitespace-nowrap">
                            @if($rental->rental_type === 'per_message')
                                <strong>{{ number_format($rental->total_messages) }}</strong>
                                <div class="text-gray-600 dark:text-gray-400">ข้อความ</div>
                                <div class="text-green-700 dark:text-green-400">฿{{ number_format($rental->total_amount, 2) }}</div>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-chatbot.table>
        </x-chatbot.card>
    </div>
</x-chatbot.page>
@endsection
