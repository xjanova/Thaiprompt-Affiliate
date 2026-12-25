@extends('layouts.app')

@section('title', 'ตลาดบอทแชท')

@section('content')
<div class="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:via-gray-900 dark:to-gray-800">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">

        {{-- หัวหน้า --}}
        <div class="relative overflow-hidden rounded-3xl mb-8 bg-gradient-to-r from-blue-600 via-purple-600 to-pink-600">
            <div class="px-6 py-10 md:px-8 md:py-12 flex flex-col md:flex-row md:items-center md:justify-between gap-6">
                <div>
                    <h1 class="text-3xl md:text-4xl font-bold text-white mb-2">ตลาดบอทแชท</h1>
                    <p class="text-white/80 text-lg">เลือกเช่าบอทที่ร้านอื่นเปิดให้ใช้ แล้วนำไปตอบลูกค้าของคุณ</p>
                </div>
                <a href="{{ route('chatbot.index') }}"
                   class="inline-flex items-center justify-center gap-2 px-6 py-3 bg-white text-purple-600 font-bold rounded-2xl shadow-lg hover:shadow-xl transition">
                    <i class="fas fa-robot"></i>
                    <span>บอทของฉัน</span>
                </a>
            </div>
        </div>

        {{-- ค้นหาและเรียงลำดับ --}}
        <form action="{{ route('chatbot.marketplace.index') }}" method="GET"
              class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8 p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700">
            <div class="md:col-span-2">
                <label for="bot-search" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">ค้นหาบอท</label>
                <input id="bot-search" type="search" name="search" value="{{ $search }}" placeholder="ชื่อหรือคำอธิบายบอท"
                       class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
            </div>
            <div>
                <label for="bot-sort" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">เรียงตาม</label>
                <select id="bot-sort" name="sort_by"
                        class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                    <option value="created_at">ใหม่ล่าสุด</option>
                    <option value="popular" @selected($sortBy === 'popular')>มีคนเช่ามากที่สุด</option>
                    <option value="price" @selected($sortBy === 'price')>ราคาต่ำไปสูง</option>
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit"
                        class="w-full px-6 py-3 bg-gradient-to-r from-blue-500 to-purple-600 text-white font-medium rounded-xl hover:shadow-lg transition">
                    ค้นหา
                </button>
            </div>
        </form>

        {{-- รายการบอท --}}
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
            @forelse($bots as $bot)
                <div class="flex flex-col bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden hover:shadow-2xl transition">
                    <div class="h-2 bg-gradient-to-r from-blue-500 via-purple-500 to-pink-500"></div>
                    <div class="flex flex-col flex-1 p-6">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="w-12 h-12 flex-shrink-0 bg-gradient-to-br from-blue-500 to-purple-600 rounded-xl flex items-center justify-center shadow-lg">
                                <i class="fas fa-robot text-white text-xl"></i>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-lg font-bold text-gray-900 dark:text-white truncate">{{ $bot->display_name }}</h2>
                                <p class="text-sm text-gray-500 dark:text-gray-400 truncate">โดย {{ $bot->owner?->name ?? 'ไม่ระบุเจ้าของ' }}</p>
                            </div>
                        </div>

                        <p class="flex-1 text-sm text-gray-600 dark:text-gray-400 mb-4">
                            {{ Str::limit($bot->description ?: 'ไม่มีคำอธิบาย', 120) }}
                        </p>

                        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">
                            <i class="fas fa-users mr-1"></i>กำลังเช่าอยู่ {{ number_format($bot->active_rentals_count) }} คน
                            @if($bot->model)
                                <span class="block mt-1"><i class="fas fa-microchip mr-1"></i>{{ $bot->model->display_name }}</span>
                            @endif
                        </p>

                        <div class="mb-6">
                            @if($bot->rental_price_per_month)
                                <span class="text-2xl font-bold text-purple-600 dark:text-purple-400">฿{{ number_format($bot->rental_price_per_month) }}</span>
                                <span class="text-gray-500 dark:text-gray-400">ต่อเดือน</span>
                                <x-tpix-price :thb="$bot->rental_price_per_month" class="mt-1" />
                            @endif
                            @if($bot->rental_price_per_message)
                                <p class="text-sm text-gray-600 dark:text-gray-400 mt-1">
                                    {{ $bot->rental_price_per_month ? 'หรือ ' : '' }}฿{{ number_format($bot->rental_price_per_message, 2) }} ต่อข้อความ
                                </p>
                            @endif
                        </div>

                        <a href="{{ route('chatbot.marketplace.show', $bot->id) }}"
                           class="inline-flex items-center justify-center px-4 py-3 bg-gradient-to-r from-blue-500 to-purple-600 text-white font-medium rounded-xl hover:shadow-lg transition">
                            ดูรายละเอียด
                        </a>
                    </div>
                </div>
            @empty
                <div class="col-span-full px-6 py-16 text-center bg-white dark:bg-gray-800 rounded-3xl shadow-lg border border-gray-100 dark:border-gray-700">
                    <i class="fas fa-robot text-5xl text-gray-400 dark:text-gray-500 mb-4"></i>
                    @if($search !== '')
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-2">ไม่พบบอทที่ตรงกับคำค้น</h2>
                        <a href="{{ route('chatbot.marketplace.index') }}" class="text-purple-600 dark:text-purple-400 underline">ดูบอททั้งหมด</a>
                    @else
                        <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-2">ยังไม่มีบอทเปิดให้เช่า</h2>
                        <p class="text-gray-600 dark:text-gray-400">ระหว่างนี้สร้างบอทของร้านเองได้ที่หน้า "บอทของฉัน"</p>
                    @endif
                </div>
            @endforelse
        </div>

        {{ $bots->links() }}
    </div>
</div>
@endsection
