@extends('layouts.app')

@section('title', 'Platform Integrations - ' . $bot->display_name)

@section('content')
<x-chatbot.page title="Platform Integrations" icon="fas fa-plug" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <div class="space-y-4 mb-6">
        <x-chatbot.notice>
            <strong>Platform Integrations</strong> - เชื่อมต่อ Bot ของคุณกับแพลตฟอร์มต่างๆ เพื่อให้ลูกค้าสามารถสนทนากับ Bot ได้จากทุกช่องทาง
        </x-chatbot.notice>
        <x-chatbot.notice tone="soon">ตอนนี้เชื่อมต่อได้เฉพาะ LINE ช่องทางอื่นกำลังพัฒนา</x-chatbot.notice>
    </div>

    {{-- รายการแพลตฟอร์ม --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-6 mb-6">
        @foreach($platforms as $key => $platform)
            @php($connected = (bool) $bot->platformIntegrations->where('platform_type', $key)->first()?->is_active)
            <x-chatbot.card class="flex flex-col">
                <div class="flex items-center gap-3 mb-4">
                    <i class="{{ $platform['icon'] }} text-3xl w-9 text-center flex-shrink-0 text-purple-600 dark:text-purple-400" aria-hidden="true"></i>
                    <h2 class="min-w-0 text-lg font-bold text-gray-900 dark:text-white">{{ $platform['name'] }}</h2>
                </div>
                @if($connected)
                    <p class="mb-4 text-sm font-medium text-green-700 dark:text-green-400"><i class="fas fa-check-circle mr-2" aria-hidden="true"></i>เชื่อมต่อแล้ว</p>
                @else
                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-400"><i class="fas fa-times-circle mr-2" aria-hidden="true"></i>ยังไม่ได้เชื่อมต่อ</p>
                @endif

                {{-- LINE กรอกค่าเชื่อมต่อได้จริงที่หน้าแก้ไขบอท ช่องทางอื่นยังไม่เปิดใช้ --}}
                @if($key === 'line')
                    <a href="{{ route('chatbot.edit', $bot) }}#line" class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-xl font-medium bg-purple-600 hover:bg-purple-700 text-white transition w-full mt-auto"><i class="fas {{ $connected ? 'fa-cog' : 'fa-link' }} mr-2" aria-hidden="true"></i>{{ $connected ? 'จัดการ' : 'เชื่อมต่อ' }}</a>
                @else
                    <x-chatbot.soon-button class="w-full mt-auto"><i class="fas {{ $connected ? 'fa-cog' : 'fa-link' }} mr-2" aria-hidden="true"></i>{{ $connected ? 'จัดการ' : 'เชื่อมต่อ' }}</x-chatbot.soon-button>
                @endif
            </x-chatbot.card>
        @endforeach
    </div>

    @include('chatbot._line-webhook', ['line' => $bot->lineIntegration])
</x-chatbot.page>
@endsection
