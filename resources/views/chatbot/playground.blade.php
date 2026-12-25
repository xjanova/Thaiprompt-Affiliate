@extends('layouts.app')

@section('title', 'ทดสอบ Bot - ' . $bot->display_name)

@section('content')
<x-chatbot.page title="ทดสอบ Bot" icon="fas fa-vial" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)" x-data="botPlayground()">
    <x-slot:actions>
        <button type="button" @click="clearChat()" class="inline-flex items-center justify-center px-5 py-3 rounded-xl border border-red-300 dark:border-red-800 text-red-600 dark:text-red-400 font-medium hover:bg-red-50 dark:hover:bg-red-900/30 transition">
            <i class="fas fa-trash mr-2" aria-hidden="true"></i>ล้างประวัติ
        </button>
    </x-slot:actions>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- ห้องแชท --}}
        <section class="lg:col-span-2 min-w-0 flex flex-col h-[600px] max-h-[80vh] bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden">
            <div class="flex items-center gap-3 px-4 py-3 bg-gradient-to-r from-blue-500 to-purple-600 text-white">
                <div class="w-10 h-10 flex-shrink-0 rounded-full bg-white/20 flex items-center justify-center">
                    <i class="fas fa-robot" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h2 class="font-bold truncate">{{ $bot->display_name }}</h2>
                    <p class="text-sm text-white/80 truncate">{{ $bot->provider->display_name ?? '-' }} / {{ $bot->model->display_name ?? '-' }}</p>
                </div>
            </div>

            <div id="chatMessages" class="flex-1 min-h-0 overflow-y-auto p-4 space-y-4">
                <template x-for="(message, index) in messages" :key="index">
                    <div class="flex flex-col" :class="message.role === 'user' ? 'items-end' : 'items-start'">
                        <div class="max-w-[80%] px-4 py-3 rounded-2xl whitespace-pre-wrap break-words" x-text="message.content"
                             :class="message.role === 'user' ? 'bg-purple-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-white'"></div>
                        <div class="mt-1 text-xs text-gray-600 dark:text-gray-400" x-text="message.time"></div>
                    </div>
                </template>

                {{-- บอทกำลังพิมพ์ --}}
                <template x-if="isTyping">
                    <div class="inline-flex gap-1 px-4 py-4 rounded-2xl bg-gray-100 dark:bg-gray-700">
                        <span class="w-2 h-2 rounded-full bg-gray-500 animate-bounce"></span>
                        <span class="w-2 h-2 rounded-full bg-gray-500 animate-bounce [animation-delay:150ms]"></span>
                        <span class="w-2 h-2 rounded-full bg-gray-500 animate-bounce [animation-delay:300ms]"></span>
                    </div>
                </template>

                <x-chatbot.empty icon="fas fa-comments" title="เริ่มทดสอบ Bot" text="พิมพ์ข้อความเพื่อทดสอบการทำงานของ Bot" x-show="messages.length === 0 && !isTyping" />
            </div>

            <div class="p-4 border-t border-gray-100 dark:border-gray-700">
                <div class="flex gap-3">
                    <textarea rows="2" placeholder="พิมพ์ข้อความ..." aria-label="พิมพ์ข้อความ" x-model="inputMessage" @keydown.ctrl.enter="sendMessage()" :disabled="isTyping"
                              class="flex-1 min-w-0 px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"></textarea>
                    <button type="button" @click="sendMessage()" :disabled="!inputMessage || isTyping" aria-label="ส่งข้อความ"
                            class="inline-flex items-center justify-center w-14 flex-shrink-0 rounded-xl bg-gradient-to-r from-blue-500 to-purple-600 text-white hover:shadow-lg transition disabled:opacity-60 disabled:cursor-not-allowed">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i>
                    </button>
                </div>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">กด Ctrl + Enter เพื่อส่ง</p>
            </div>
        </section>

        <div class="space-y-6 min-w-0">
            <x-chatbot.card title="การตั้งค่า Bot" icon="fas fa-sliders-h">
                <dl class="space-y-3">
                    @foreach([
                        'Temperature' => $bot->temperature ?? '0.7',
                        'Max Tokens' => number_format($bot->max_tokens ?? 2000),
                        'Top P' => $bot->top_p ?? '1.0',
                        'Model' => $bot->model->display_name ?? '-',
                    ] as $label => $value)
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="min-w-0 font-semibold text-right break-words text-gray-900 dark:text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-chatbot.card>

            @if($bot->system_prompt)
                <x-chatbot.card title="System Prompt" icon="fas fa-terminal">
                    <pre class="max-h-[200px] overflow-y-auto p-4 rounded-xl bg-gray-900 text-gray-100 text-sm whitespace-pre-wrap break-words">{{ $bot->system_prompt }}</pre>
                </x-chatbot.card>
            @endif

            <x-chatbot.card title="ทดสอบด่วน" icon="fas fa-bolt">
                <div class="space-y-3">
                    @foreach(['สวัสดี', 'คุณทำอะไรได้บ้าง?', 'ช่วยอธิบายเพิ่มเติม'] as $message)
                        <button type="button" @click="sendQuickMessage(@js($message))" class="w-full px-4 py-3 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 hover:shadow transition">{{ $message }}</button>
                    @endforeach
                </div>
            </x-chatbot.card>
        </div>
    </div>
</x-chatbot.page>
@endsection

@push('scripts')
<script>
function botPlayground() {
    return {
        messages: [],
        inputMessage: '',
        isTyping: false,

        sendMessage() {
            if (!this.inputMessage.trim() || this.isTyping) return;

            const userMessage = this.inputMessage.trim();
            this.messages.push({
                role: 'user',
                content: userMessage,
                time: new Date().toLocaleTimeString('th-TH')
            });

            this.inputMessage = '';
            this.isTyping = true;
            this.scrollToBottom();

            // จำลองการตอบกลับ (ในการใช้งานจริงจะเรียก API)
            setTimeout(() => {
                this.messages.push({
                    role: 'assistant',
                    content: 'นี่คือการทดสอบ Bot สำหรับการพัฒนา API จะถูกเชื่อมต่อในภายหลัง\n\nคุณพิมพ์: "' + userMessage + '"',
                    time: new Date().toLocaleTimeString('th-TH')
                });
                this.isTyping = false;
                this.scrollToBottom();
            }, 1500);
        },

        sendQuickMessage(message) {
            this.inputMessage = message;
            this.sendMessage();
        },

        clearChat() {
            if (confirm('ต้องการล้างประวัติการสนทนา?')) {
                this.messages = [];
            }
        },

        scrollToBottom() {
            this.$nextTick(() => {
                const chatMessages = document.getElementById('chatMessages');
                if (chatMessages) {
                    chatMessages.scrollTop = chatMessages.scrollHeight;
                }
            });
        }
    }
}
</script>
@endpush
