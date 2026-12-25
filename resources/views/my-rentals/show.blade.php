@extends('layouts.app')

@section('title', 'รายละเอียดการเช่า')

@section('content')
@php
    $monthly = $rental->rental_type === 'monthly';
@endphp
<x-chatbot.page title="รายละเอียดการเช่า" x-data="{}">
    <x-slot:subtitle>
        <nav aria-label="breadcrumb" class="mt-1 text-sm">
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ route('my-rentals.index') }}" class="text-purple-600 dark:text-purple-400 hover:underline">การเช่าของฉัน</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page">รายละเอียด</li>
            </ol>
        </nav>
    </x-slot:subtitle>

    <x-chatbot.flash />

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <x-chatbot.card title="🤖 ข้อมูลบอท">
                <div class="flex flex-col sm:flex-row gap-6">
                    <div class="w-24 h-24 flex-shrink-0 mx-auto sm:mx-0 rounded-full bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center text-5xl shadow-lg" aria-hidden="true">🤖</div>
                    <div class="flex-1 min-w-0 space-y-1 text-gray-700 dark:text-gray-300">
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white break-words">{{ $rental->botProfile->display_name }}</h3>
                        <p class="pb-2 text-gray-600 dark:text-gray-400 break-words">{{ $rental->botProfile->description }}</p>
                        <p><strong>เจ้าของ:</strong> {{ $rental->botProfile->owner->name }}</p>
                        <p><strong>Provider:</strong> {{ $rental->botProfile->provider->name }}</p>
                    </div>
                </div>
            </x-chatbot.card>

            <x-chatbot.card title="💼 รายละเอียดการเช่า">
                <dl class="divide-y divide-gray-100 dark:divide-gray-700">
                    <x-chatbot.row label="ประเภท:">
                        <x-chatbot.badge :tone="$monthly ? 'primary' : 'success'">{{ $monthly ? 'รายเดือน' : 'ต่อข้อความ' }}</x-chatbot.badge>
                    </x-chatbot.row>
                    <x-chatbot.row label="สถานะ:">
                        @if($rental->status === 'active')
                            <x-chatbot.badge tone="success">ACTIVE</x-chatbot.badge>
                        @elseif($rental->status === 'expired')
                            <x-chatbot.badge tone="warning">หมดอายุ</x-chatbot.badge>
                        @elseif($rental->status === 'cancelled')
                            <x-chatbot.badge tone="danger">ยกเลิก</x-chatbot.badge>
                        @endif
                    </x-chatbot.row>
                    <x-chatbot.row label="ราคา:">
                        <strong class="text-purple-600 dark:text-purple-400">฿{{ number_format($rental->price, 2) }}</strong>
                        <span class="text-sm text-gray-600 dark:text-gray-400">/ {{ $monthly ? 'เดือน' : 'ข้อความ' }}</span>
                    </x-chatbot.row>

                    @if($monthly)
                        <x-chatbot.row label="วันที่เริ่ม:">{{ $rental->start_date->format('d/m/Y H:i') }}</x-chatbot.row>
                        <x-chatbot.row label="วันหมดอายุ:">
                            {{ $rental->end_date->format('d/m/Y H:i') }}
                            @if($rental->isActive())
                                <span class="text-sm text-gray-600 dark:text-gray-400">(เหลืออีก {{ $rental->days_remaining }} วัน)</span>
                            @endif
                        </x-chatbot.row>
                        <x-chatbot.row label="ต่ออายุอัตโนมัติ:">
                            <div class="flex flex-wrap items-center gap-3">
                                <x-chatbot.badge :tone="$rental->auto_renew ? 'success' : 'secondary'">{{ $rental->auto_renew ? 'เปิด' : 'ปิด' }}</x-chatbot.badge>
                                @if($rental->isActive() && $rental->auto_renew)
                                    <form method="POST" action="{{ route('my-rentals.toggle-auto-renew', $rental->id) }}">
                                        @csrf
                                        <x-chatbot.button type="submit" tone="outline" aria-label="ปิดการต่ออายุอัตโนมัติ">ปิด</x-chatbot.button>
                                    </form>
                                @endif
                            </div>
                        </x-chatbot.row>
                        @if($rental->next_billing_date)
                            <x-chatbot.row label="วันชำระครั้งถัดไป:">{{ $rental->next_billing_date->format('d/m/Y') }}</x-chatbot.row>
                        @endif
                    @endif

                    @if($rental->rental_type === 'per_message')
                        <x-chatbot.row label="ข้อความทั้งหมด:"><strong>{{ number_format($rental->total_messages) }}</strong></x-chatbot.row>
                        <x-chatbot.row label="ยอดรวม:"><strong class="text-green-700 dark:text-green-400">฿{{ number_format($rental->total_amount, 2) }}</strong></x-chatbot.row>
                    @endif

                    <x-chatbot.row label="อัตราค่าคอมมิชชั่น:">{{ number_format($rental->commission_rate, 2) }}%</x-chatbot.row>
                    @if($rental->cancelled_at)
                        <x-chatbot.row label="วันที่ยกเลิก:">{{ $rental->cancelled_at->format('d/m/Y H:i') }}</x-chatbot.row>
                    @endif
                    @if($rental->cancellation_reason)
                        <x-chatbot.row label="เหตุผลที่ยกเลิก:">{{ $rental->cancellation_reason }}</x-chatbot.row>
                    @endif
                </dl>
            </x-chatbot.card>

            <x-chatbot.card title="💳 ประวัติธุรกรรม">
                <x-slot:actions><x-chatbot.badge>{{ $transactions->total() }} รายการ</x-chatbot.badge></x-slot:actions>
                @if($transactions->isNotEmpty())
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($transactions as $transaction)
                            <li class="flex items-start justify-between gap-4 py-4">
                                <div class="min-w-0 break-words text-sm text-gray-600 dark:text-gray-400">
                                    <p class="text-base font-bold text-gray-900 dark:text-white">
                                        {{ ['subscription' => '📅 ค่าเช่ารายเดือน', 'usage' => '💬 ค่าใช้จ่ายต่อข้อความ', 'refund' => '🔄 คืนเงิน'][$transaction->type] ?? '' }}
                                    </p>
                                    <p>{{ $transaction->created_at->format('d/m/Y H:i') }}</p>
                                    @if($transaction->description)
                                        <p>{{ $transaction->description }}</p>
                                    @endif
                                </div>
                                <div class="flex-shrink-0 text-right">
                                    <p class="mb-1 font-bold text-purple-600 dark:text-purple-400">฿{{ number_format($transaction->amount, 2) }}</p>
                                    <x-chatbot.badge :tone="$transaction->status === 'completed' ? 'success' : 'warning'">{{ strtoupper($transaction->status) }}</x-chatbot.badge>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if($transactions->hasPages())
                        <div class="mt-4">{{ $transactions->links() }}</div>
                    @endif
                @else
                    <x-chatbot.empty icon="fas fa-inbox" text="ยังไม่มีธุรกรรม" />
                @endif
            </x-chatbot.card>
        </div>

        <div class="space-y-6 min-w-0">
            <x-chatbot.card title="⚙️ การจัดการ">
                <div class="space-y-3">
                    @if($rental->isActive())
                        <x-chatbot.button tone="danger" icon="fas fa-times" class="w-full" @click="$refs.cancel.showModal()">ยกเลิกการเช่า</x-chatbot.button>
                    @else
                        <x-chatbot.button :href="route('marketplace.show', $rental->bot_profile_id)" icon="fas fa-robot" class="w-full">ดูหน้าบอท</x-chatbot.button>
                    @endif
                    <x-chatbot.button :href="route('my-rentals.index')" tone="outline" icon="fas fa-arrow-left" class="w-full">กลับไปรายการ</x-chatbot.button>
                </div>
            </x-chatbot.card>

            <x-chatbot.card title="📊 สรุป">
                <dl class="space-y-4">
                    @foreach(array_filter([
                        'ค่าใช้จ่ายรวม' => '฿'.number_format($rental->total_amount ?? $rental->price, 2),
                        'จำนวนข้อความ' => $rental->rental_type === 'per_message' ? number_format($rental->total_messages) : null,
                        'ราคาเฉลี่ย/ข้อความ' => $rental->rental_type === 'per_message' ? '฿'.number_format($rental->price, 2) : null,
                        'ค่าใช้จ่ายต่อเดือน' => $monthly && $rental->isActive() ? '฿'.number_format($rental->price, 2) : null,
                    ], 'filled') as $label => $value)
                        <div>
                            <dt class="text-sm text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                            <dd @class(['font-bold', $loop->first ? 'text-2xl text-purple-600 dark:text-purple-400' : 'text-xl text-gray-900 dark:text-white'])>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>

                @if($monthly && $rental->isActive())
                    @php
                        // Carbon 3 คืนค่าเป็นทศนิยม จึงปัดเป็นจำนวนวันเต็มก่อนแสดง
                        $totalDays = (int) $rental->start_date->diffInDays($rental->end_date);
                        $usedDays = (int) $rental->start_date->diffInDays(now());
                        $percentage = $totalDays > 0 ? min(100, round($usedDays / $totalDays * 100)) : 0;
                    @endphp
                    <div class="mt-4 h-3 rounded-full overflow-hidden bg-gray-200 dark:bg-gray-700" role="progressbar" aria-label="ใช้ไปแล้ว" aria-valuenow="{{ $percentage }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full rounded-full bg-gradient-to-r from-blue-500 to-purple-600" style="width: {{ $percentage }}%"></div>
                    </div>
                    <div class="flex justify-between gap-4 mt-2 text-sm text-gray-600 dark:text-gray-400">
                        <span>ใช้ไปแล้ว {{ $usedDays }}/{{ $totalDays }} วัน</span>
                        <span>{{ $percentage }}%</span>
                    </div>
                @endif
            </x-chatbot.card>
        </div>
    </div>

    @if($rental->isActive())
        <x-chatbot.dialog x-ref="cancel" title="ยกเลิกการเช่า" :action="route('my-rentals.cancel', $rental->id)" submit="ยืนยันยกเลิก" tone="danger">
            <p>คุณแน่ใจหรือไม่ที่จะยกเลิกการเช่านี้?</p>
            <x-chatbot.notice tone="warning">หลังจากยกเลิก คุณจะไม่สามารถใช้งานบอทนี้ได้อีก</x-chatbot.notice>
            <div>
                <label for="cancel-reason" class="block mb-2 text-sm font-medium text-gray-700 dark:text-gray-300">เหตุผล (ไม่บังคับ)</label>
                <textarea id="cancel-reason" name="reason" rows="3" maxlength="500" class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">{{ old('reason') }}</textarea>
            </div>
        </x-chatbot.dialog>
    @endif
</x-chatbot.page>
@endsection
