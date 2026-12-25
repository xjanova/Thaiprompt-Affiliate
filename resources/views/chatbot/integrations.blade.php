@extends('layouts.app')

@section('title', 'Platform Integrations - ' . $bot->display_name)

@section('content')
<x-chatbot.page title="Platform Integrations" icon="fas fa-plug" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <div class="space-y-4 mb-6">
        <x-chatbot.notice>
            <strong>Platform Integrations</strong> - เชื่อมต่อ Bot ของคุณกับแพลตฟอร์มต่างๆ เพื่อให้ลูกค้าสามารถสนทนากับ Bot ได้จากทุกช่องทาง
        </x-chatbot.notice>
        <x-chatbot.notice tone="soon">ฟีเจอร์นี้กำลังพัฒนา</x-chatbot.notice>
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
                    <x-chatbot.soon-button class="w-full mt-auto"><i class="fas fa-cog mr-2" aria-hidden="true"></i>จัดการ</x-chatbot.soon-button>
                @else
                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-400"><i class="fas fa-times-circle mr-2" aria-hidden="true"></i>ยังไม่ได้เชื่อมต่อ</p>
                    <x-chatbot.soon-button class="w-full mt-auto"><i class="fas fa-link mr-2" aria-hidden="true"></i>เชื่อมต่อ</x-chatbot.soon-button>
                @endif
            </x-chatbot.card>
        @endforeach
    </div>

    {{-- Webhook URL --}}
    <x-chatbot.card title="Webhook URL" icon="fas fa-link" x-data="webhookUrl()">
        <label for="webhook-url" class="block text-sm text-gray-600 dark:text-gray-400 mb-3">ใช้ URL นี้สำหรับตั้งค่า Webhook ในแต่ละแพลตฟอร์ม:</label>
        <div class="flex gap-3">
            <input id="webhook-url" x-ref="url" type="text" readonly value="{{ url('/webhook/chatbot/' . $bot->id) }}"
                   class="flex-1 min-w-0 px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
            <button type="button" @click="copy()" aria-label="คัดลอก URL" class="inline-flex items-center justify-center w-12 flex-shrink-0 rounded-xl bg-gradient-to-r from-blue-500 to-purple-600 text-white hover:shadow-lg transition">
                <i class="fas fa-copy" aria-hidden="true"></i>
            </button>
        </div>
    </x-chatbot.card>
</x-chatbot.page>
@endsection

@push('scripts')
<script>
function webhookUrl() {
    return {
        // เลือกข้อความแล้วสั่งคัดลอก ใช้ได้ทั้งหน้า http และ https
        copy() {
            this.$refs.url.select();
            document.execCommand('copy');
            alert('คัดลอก URL แล้ว');
        }
    };
}
</script>
@endpush
