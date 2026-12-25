@extends('layouts.app')

@section('title', $bot->display_name . ' - ตลาดบอท')

@section('content')
<div class="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:via-gray-900 dark:to-gray-800">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-8 pb-28">
        <nav aria-label="breadcrumb" class="mb-4 text-sm text-gray-600 dark:text-gray-400">
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ route('chatbot.marketplace.index') }}" class="text-purple-600 dark:text-purple-400 hover:underline">ตลาดบอท</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page" class="min-w-0 break-words">{{ $bot->display_name }}</li>
            </ol>
        </nav>

        @if(session('error'))
            <p role="alert" class="mb-4 px-4 py-3 rounded-xl bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300">{{ session('error') }}</p>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
            <div class="lg:col-span-2 space-y-6 min-w-0">
                {{-- ข้อมูลบอท --}}
                <x-chatbot.card>
                    <div class="flex flex-col sm:flex-row gap-6">
                        <div class="w-24 h-24 sm:w-32 sm:h-32 flex-shrink-0 mx-auto sm:mx-0 rounded-full bg-gradient-to-br from-blue-500 to-purple-600 flex items-center justify-center text-5xl sm:text-6xl shadow-lg" aria-hidden="true">🤖</div>
                        <div class="flex-1 min-w-0">
                            <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white mb-2 break-words">{{ $bot->display_name }}</h1>
                            <p class="text-gray-600 dark:text-gray-400 mb-4 break-words">{{ $bot->description }}</p>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 mb-4 text-gray-700 dark:text-gray-300">
                                <p><strong>เจ้าของ:</strong> {{ $bot->owner->name }}</p>
                                <p><strong>AI Provider:</strong> {{ $bot->provider->name }}</p>
                                @if($bot->category)
                                    <p><strong>หมวดหมู่:</strong> {{ $bot->category }}</p>
                                @endif
                                <p><strong>Model:</strong> {{ $bot->model_name }}</p>
                            </div>

                            <div class="text-gray-700 dark:text-gray-300">
                                <strong>ฟีเจอร์:</strong>
                                <div class="flex flex-wrap gap-2 mt-2">
                                    @foreach(array_filter([
                                        $bot->enable_knowledge_base ? '📚 RAG Knowledge Base' : null,
                                        $bot->max_context_messages > 0 ? "💬 Context: {$bot->max_context_messages} messages" : null,
                                        $bot->enable_web_search ? '🔍 Web Search' : null,
                                    ]) as $feature)
                                        <span class="px-3 py-1 rounded-full text-sm bg-gray-100 dark:bg-gray-700">{{ $feature }}</span>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>

                    <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 mt-6 pt-6 border-t border-gray-100 dark:border-gray-700 text-center">
                        @foreach([
                            'ผู้เช่าปัจจุบัน' => $rentalStats['active_rentals'],
                            'เช่าทั้งหมด' => $rentalStats['total_rentals'],
                            'ข้อความ' => number_format($rentalStats['total_messages']),
                            'คะแนน' => '⭐ 0.0',
                        ] as $label => $value)
                            <div class="flex flex-col-reverse">
                                <dt class="text-sm text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                                <dd class="text-xl font-bold text-gray-900 dark:text-white">{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-chatbot.card>

                @if($bot->personality || $bot->instructions)
                    <x-chatbot.card title="📝 บุคลิกและคำสั่ง">
                        <div class="space-y-4 text-gray-700 dark:text-gray-300">
                            @if($bot->personality)
                                <div>
                                    <strong>บุคลิก:</strong>
                                    <p class="break-words">{{ $bot->personality }}</p>
                                </div>
                            @endif
                            @if($bot->instructions)
                                <div>
                                    <strong>คำสั่งพิเศษ:</strong>
                                    <pre class="mt-2 p-4 rounded-xl bg-gray-900 text-gray-100 text-sm whitespace-pre-wrap break-words">{{ $bot->instructions }}</pre>
                                </div>
                            @endif
                        </div>
                    </x-chatbot.card>
                @endif

                @if($bot->enable_knowledge_base && $bot->knowledgeBases->isNotEmpty())
                    <x-chatbot.card title="📚 ฐานความรู้">
                        <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($bot->knowledgeBases as $kb)
                                <li class="flex items-start gap-3 py-3">
                                    <i class="fas fa-book mt-1 text-purple-600 dark:text-purple-400" aria-hidden="true"></i>
                                    <div class="min-w-0">
                                        <strong class="mr-2 break-words text-gray-900 dark:text-white">{{ $kb->name }}</strong>
                                        @if($kb->status === 'completed')
                                            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400">✓ พร้อมใช้</span>
                                        @endif
                                        <p class="text-sm text-gray-600 dark:text-gray-400">{{ $kb->total_chunks }} chunks • {{ number_format($kb->total_tokens) }} tokens</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </x-chatbot.card>
                @endif
            </div>

            <div class="space-y-6 min-w-0">
                @if($existingRental)
                    <x-chatbot.card>
                        <x-chatbot.notice tone="success" class="mb-4 font-bold">คุณกำลังเช่าบอทนี้อยู่</x-chatbot.notice>
                        <dl class="space-y-3 mb-6">
                            @foreach($existingRental->rental_type === 'monthly' ? [
                                'ประเภท:' => 'รายเดือน',
                                'ราคา:' => '฿'.number_format($existingRental->price, 2),
                                'วันหมดอายุ:' => $existingRental->end_date->format('d/m/Y'),
                                'คงเหลือ:' => $existingRental->days_remaining.' วัน',
                            ] : [
                                'ประเภท:' => 'ต่อข้อความ',
                                'ราคา:' => '฿'.number_format($existingRental->price, 2),
                                'ข้อความทั้งหมด:' => number_format($existingRental->total_messages),
                                'ยอดรวม:' => '฿'.number_format($existingRental->total_amount, 2),
                            ] as $label => $value)
                                <div class="flex justify-between gap-4">
                                    <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                                    <dd class="font-semibold text-right text-gray-900 dark:text-white">{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <a href="{{ route('my-rentals.show', $existingRental->id) }}" class="w-full inline-flex items-center justify-center px-6 py-3 rounded-xl bg-gradient-to-r from-blue-500 to-purple-600 text-white font-bold hover:shadow-lg transition">จัดการการเช่า</a>
                    </x-chatbot.card>
                @else
                    {{-- 🔒 (2026-12-25) เจ้าของสั่งปิดการเช่าไว้ก่อน จึงแสดงราคาอย่างเดียว ไม่มีปุ่มเช่า --}}
                    <div class="p-6 bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700">
                        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4">ค่าเช่าบอท</h2>
                        @if($bot->rental_price_per_month)
                            <div class="mb-4">
                                <span class="text-2xl font-bold text-purple-600 dark:text-purple-400">฿{{ number_format($bot->rental_price_per_month, 2) }}</span>
                                <span class="text-gray-600 dark:text-gray-400">ต่อเดือน</span>
                                <x-tpix-price :thb="$bot->rental_price_per_month" class="mt-1" />
                            </div>
                        @endif
                        @if($bot->rental_price_per_message)
                            <div class="mb-4">
                                <span class="text-lg font-bold text-gray-900 dark:text-white">฿{{ number_format($bot->rental_price_per_message, 2) }}</span>
                                <span class="text-gray-600 dark:text-gray-400">ต่อข้อความ</span>
                                <x-tpix-price :thb="$bot->rental_price_per_message" class="mt-1" />
                            </div>
                        @endif
                        <button type="button" disabled
                                class="w-full px-6 py-3 rounded-xl font-medium cursor-not-allowed bg-gray-200 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                            ยังไม่เปิดให้เช่า
                        </button>
                    </div>
                @endif

                <x-chatbot.card title="👤 ติดต่อเจ้าของ">
                    <p class="font-bold text-gray-900 dark:text-white break-words">{{ $bot->owner->name }}</p>
                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-400 break-all">{{ $bot->owner->email }}</p>
                    <a href="mailto:{{ $bot->owner->email }}" class="w-full inline-flex items-center justify-center px-6 py-3 rounded-xl border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 transition">
                        <i class="fas fa-envelope mr-2" aria-hidden="true"></i>ส่งข้อความ
                    </a>
                </x-chatbot.card>
            </div>
        </div>
    </div>
</div>
@endsection
