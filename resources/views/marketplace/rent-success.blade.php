@extends('layouts.app')

@section('title', 'เช่าบอทสำเร็จ')

@section('content')
@php
    $monthly = $rental->rental_type === 'monthly';
@endphp
<div class="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:via-gray-900 dark:to-gray-800">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 pb-28 space-y-6">
        <div class="text-center">
            <i class="fas fa-check-circle text-7xl mb-4 text-green-600 dark:text-green-400" aria-hidden="true"></i>
            <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-2">🎉 เช่าบอทสำเร็จ!</h1>
            <p class="text-gray-600 dark:text-gray-400">คุณสามารถเริ่มใช้งานบอทได้ทันที</p>
        </div>

        <x-chatbot.card title="รายละเอียดการเช่า">
            <dl class="divide-y divide-gray-100 dark:divide-gray-700">
                <x-chatbot.row label="บอท:"><strong>{{ $rental->botProfile->display_name }}</strong></x-chatbot.row>
                <x-chatbot.row label="ประเภทการเช่า:">
                    <x-chatbot.badge :tone="$monthly ? 'primary' : 'success'">{{ $monthly ? 'รายเดือน' : 'ต่อข้อความ' }}</x-chatbot.badge>
                </x-chatbot.row>
                <x-chatbot.row label="ราคา:">
                    <strong class="text-purple-600 dark:text-purple-400">฿{{ number_format($rental->price, 2) }}</strong>
                    <span class="text-sm text-gray-600 dark:text-gray-400">/ {{ $monthly ? 'เดือน' : 'ข้อความ' }}</span>
                </x-chatbot.row>
                @if($monthly)
                    <x-chatbot.row label="วันที่เริ่ม:">{{ $rental->start_date->format('d/m/Y H:i') }}</x-chatbot.row>
                    <x-chatbot.row label="วันหมดอายุ:">
                        {{ $rental->end_date->format('d/m/Y H:i') }}
                        <span class="text-sm text-gray-600 dark:text-gray-400">({{ $rental->days_remaining }} วัน)</span>
                    </x-chatbot.row>
                    <x-chatbot.row label="ต่ออายุอัตโนมัติ:">
                        <x-chatbot.badge :tone="$rental->auto_renew ? 'success' : 'secondary'">{{ $rental->auto_renew ? 'เปิด' : 'ปิด' }}</x-chatbot.badge>
                    </x-chatbot.row>
                @endif
                <x-chatbot.row label="สถานะ:"><x-chatbot.badge tone="success">{{ strtoupper($rental->status) }}</x-chatbot.badge></x-chatbot.row>
            </dl>
        </x-chatbot.card>

        <x-chatbot.card title="📋 ขั้นตอนถัดไป">
            <ol class="list-decimal pl-5 space-y-2 text-gray-700 dark:text-gray-300">
                <li>
                    <strong>เริ่มใช้งาน:</strong> ไปที่หน้า <a href="{{ route('my-rentals.index') }}" class="text-purple-600 dark:text-purple-400 underline">การเช่าของฉัน</a> เพื่อดูรายละเอียดและเริ่มสนทนากับบอท
                </li>
                <li><strong>ตั้งค่า:</strong> คุณสามารถปรับแต่งการตั้งค่าการเช่าได้ตามต้องการ</li>
                @if($monthly)
                    <li><strong>ต่ออายุ:</strong> การเช่าจะต่ออายุอัตโนมัติทุกเดือน คุณสามารถยกเลิกได้ทุกเวลา</li>
                @endif
                <li><strong>ติดตาม:</strong> ดูประวัติการใช้งานและค่าใช้จ่ายได้ที่หน้าการเช่า</li>
            </ol>
        </x-chatbot.card>

        <div class="flex flex-col sm:flex-row justify-center gap-3">
            <x-chatbot.button :href="route('my-rentals.show', $rental->id)" icon="fas fa-eye">ดูรายละเอียดการเช่า</x-chatbot.button>
            <x-chatbot.button :href="route('chatbot.marketplace.index')" tone="outline" icon="fas fa-store">กลับไปตลาด</x-chatbot.button>
        </div>
    </div>
</div>
@endsection
