@extends('layouts.app')

@section('title', 'Analytics - ' . $bot->display_name)

@section('content')
<x-chatbot.page title="Analytics" icon="fas fa-chart-line" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <x-slot:actions>
        {{-- pageshow: กดย้อนกลับแล้วตัวเลือกต้องตรงกับตัวเลขในหน้า --}}
        <form method="GET" action="{{ route('chatbot.analytics', $bot->id) }}" x-data @pageshow.window="$el.reset()">
            <select name="days" aria-label="ช่วงเวลา" @change="$el.form.submit()" class="pl-4 pr-10 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                @foreach($periods as $period)
                    <option value="{{ $period }}" @selected($period === $days)>{{ $period }} วันที่ผ่านมา</option>
                @endforeach
            </select>
        </form>
    </x-slot:actions>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6">
        <x-chatbot.stat label="บทสนทนา" :value="number_format($stats['total_conversations'] ?? 0)" icon="fas fa-comments" tone="from-blue-500 to-cyan-500" />
        <x-chatbot.stat label="ข้อความ" :value="number_format($stats['total_messages'] ?? 0)" icon="fas fa-paper-plane" tone="from-green-500 to-emerald-500" />
        <x-chatbot.stat label="Tokens ที่ใช้" :value="number_format($stats['total_tokens'] ?? 0)" icon="fas fa-microchip" tone="from-purple-500 to-pink-500" />
        <x-chatbot.stat label="ค่าใช้จ่าย" :value="'$'.number_format($stats['total_cost'] ?? 0, 4)" icon="fas fa-dollar-sign" tone="from-amber-500 to-orange-500" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <x-chatbot.card title="บทสนทนารายวัน" icon="fas fa-chart-area">
                <x-chatbot.empty icon="fas fa-chart-line" title="กราฟบทสนทนา" text="ข้อมูลกราฟจะแสดงที่นี่" />
            </x-chatbot.card>
            <x-chatbot.card title="การใช้ Token" icon="fas fa-chart-bar">
                <x-chatbot.empty icon="fas fa-chart-bar" title="กราฟการใช้ Token" text="ข้อมูลกราฟจะแสดงที่นี่" />
            </x-chatbot.card>
        </div>

        <div class="space-y-6 min-w-0">
            {{-- แสดงเฉพาะค่าที่วัดได้จริงจาก ai_usage_logs --}}
            <x-chatbot.card title="ประสิทธิภาพ" icon="fas fa-tachometer-alt">
                <dl class="space-y-3">
                    @foreach([
                        'เวลาตอบกลับเฉลี่ย' => $stats['avg_response_time'] === null ? 'ยังไม่มีข้อมูล' : number_format($stats['avg_response_time']).' ms',
                        'อัตราความสำเร็จ' => $stats['success_rate'] === null ? 'ยังไม่มีข้อมูล' : number_format($stats['success_rate'], 1).'%',
                    ] as $label => $value)
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="font-semibold text-right text-gray-900 dark:text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-chatbot.card>
            <x-chatbot.card title="Keywords ยอดนิยม" icon="fas fa-hashtag">
                <x-chatbot.empty icon="fas fa-search" text="ยังไม่มีข้อมูล Keywords" />
            </x-chatbot.card>
        </div>
    </div>
</x-chatbot.page>
@endsection
