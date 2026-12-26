@extends('layouts.app')

@section('title', $bot->display_name)

@section('content')
<x-chatbot.page :title="$bot->display_name" icon="fas fa-robot" :back="route('chatbot.index')">
    <x-slot:subtitle>
        <code class="mr-2 break-all">{{ $bot->name }}</code>
        @if($bot->is_active)
            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400">ใช้งาน</span>
        @else
            <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200">ปิดใช้งาน</span>
        @endif
    </x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('chatbot.edit', $bot->id) }}" class="inline-flex items-center justify-center px-5 py-3 rounded-xl bg-gradient-to-r from-blue-500 to-purple-600 text-white font-bold hover:shadow-lg transition">
            <i class="fas fa-edit mr-2" aria-hidden="true"></i>แก้ไข
        </a>
    </x-slot:actions>

    @if(session('success'))
        <x-chatbot.notice tone="success" role="status" class="mb-6 font-medium">{{ session('success') }}</x-chatbot.notice>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6">
        <x-chatbot.stat label="บทสนทนา" :value="number_format($bot->conversations_count ?? 0)" icon="fas fa-comments" tone="from-blue-500 to-cyan-500" />
        <x-chatbot.stat label="การเช่า" :value="number_format($bot->active_rentals_count ?? 0)" icon="fas fa-handshake" tone="from-green-500 to-emerald-500" />
        <x-chatbot.stat label="AI Provider" :value="$bot->provider->display_name ?? '-'" icon="fas fa-server" tone="from-purple-500 to-pink-500" text />
        <x-chatbot.stat label="AI Model" :value="$bot->model->display_name ?? '-'" icon="fas fa-brain" tone="from-amber-500 to-orange-500" text />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <x-chatbot.card title="ข้อมูล Bot" icon="fas fa-info-circle">
                <dl class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach(array_filter([
                        'คำอธิบาย' => $bot->description,
                        'Temperature' => $bot->temperature ?? '0.7',
                        'Max Tokens' => number_format($bot->max_tokens ?? 2000),
                        'Top P' => $bot->top_p ?? '1.0',
                        'สร้างเมื่อ' => $bot->created_at->format('d M Y H:i'),
                        'อัปเดตล่าสุด' => $bot->updated_at->diffForHumans(),
                    ], 'filled') as $label => $value)
                        <div class="grid grid-cols-3 gap-4 py-3">
                            <dt class="font-medium text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="col-span-2 min-w-0 break-words text-gray-900 dark:text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-chatbot.card>

            @if($bot->system_prompt)
                <x-chatbot.card title="System Prompt" icon="fas fa-terminal">
                    <pre class="p-4 rounded-xl bg-gray-900 text-gray-100 text-sm whitespace-pre-wrap break-words">{{ $bot->system_prompt }}</pre>
                </x-chatbot.card>
            @endif
        </div>

        <div class="space-y-6 min-w-0">
            <x-chatbot.card title="การจัดการ" icon="fas fa-cog">
                <nav class="space-y-3" aria-label="การจัดการ">
                    @foreach([
                        'keywords' => ['fas fa-key', 'จัดการ Keywords'],
                        'integrations' => ['fas fa-plug', 'Platform Integrations'],
                        'auto-content' => ['fas fa-magic', 'Auto Content'],
                        'analytics' => ['fas fa-chart-line', 'Analytics'],
                        'playground' => ['fas fa-vial', 'ทดสอบ Bot'],
                    ] as $page => [$icon, $label])
                        <a href="{{ route("chatbot.$page", $bot->id) }}" class="flex items-center gap-3 px-4 py-3 rounded-xl border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:bg-gray-50 dark:hover:bg-gray-700 hover:shadow transition">
                            <i class="{{ $icon }} w-5 text-center text-purple-600 dark:text-purple-400" aria-hidden="true"></i>{{ $label }}
                        </a>
                    @endforeach
                </nav>
            </x-chatbot.card>

            @if($bot->lineIntegration)
                <x-chatbot.card title="LINE OA Integration" icon="fab fa-line">
                    <x-chatbot.notice tone="success">
                        <strong>บันทึกค่าเชื่อมต่อ LINE OA แล้ว</strong>
                        <p class="mt-2 break-all"><strong>Channel ID:</strong> {{ $bot->lineIntegration->line_channel_id }}</p>
                    </x-chatbot.notice>
                </x-chatbot.card>
            @endif
        </div>
    </div>
</x-chatbot.page>
@endsection
