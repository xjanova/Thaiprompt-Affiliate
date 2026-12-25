@extends('layouts.app')

@section('title', 'แก้ไข ' . $bot->display_name)

@section('content')
<div class="min-h-screen bg-gradient-to-br from-slate-50 via-blue-50 to-purple-50 dark:from-gray-900 dark:via-gray-900 dark:to-gray-800">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
            <div class="min-w-0">
                <h1 class="text-2xl md:text-3xl font-bold text-gray-900 dark:text-white">แก้ไขบอท</h1>
                <p class="text-gray-600 dark:text-gray-400 break-words">{{ $bot->display_name }}</p>
            </div>
            <a href="{{ route('chatbot.show', $bot->id) }}" class="inline-flex items-center justify-center px-5 py-3 rounded-xl bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-200 font-medium hover:shadow transition">กลับ</a>
        </div>

        @include('chatbot._form', ['bot' => $bot, 'action' => route('chatbot.update', $bot->id), 'cancelUrl' => route('chatbot.show', $bot->id), 'submitLabel' => 'บันทึก'])
    </div>
</div>
@endsection
