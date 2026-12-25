@extends('layouts.app')

@section('title', 'Auto Content - ' . $bot->display_name)

@section('content')
{{-- ยังไม่มีระบบบันทึก ช่องกรอกและปุ่มทั้งหมดในหน้านี้จึงใช้งานไม่ได้ --}}
<x-chatbot.page title="Auto Content" icon="fas fa-magic" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <div class="space-y-4 mb-6">
        <x-chatbot.notice>
            <strong>Auto Content</strong> - ตั้งค่าให้ Bot สร้างและส่งเนื้อหาอัตโนมัติตามกำหนดเวลา เช่น ข้อความต้อนรับ, โปรโมชั่นประจำวัน, หรือเนื้อหาที่กำหนดเอง
        </x-chatbot.notice>
        <x-chatbot.notice tone="soon">ฟีเจอร์นี้กำลังพัฒนา</x-chatbot.notice>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <x-chatbot.card title="ข้อความต้อนรับ" icon="fas fa-hand-paper">
                <x-slot:actions>
                    <label class="inline-flex items-center gap-2 min-h-[44px] text-sm text-gray-700 dark:text-gray-300 cursor-not-allowed">
                        <input type="checkbox" disabled class="appearance-auto w-5 h-5 flex-shrink-0 accent-purple-600">เปิดใช้งาน
                    </label>
                </x-slot:actions>
                <label for="welcome-text" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">ข้อความต้อนรับ</label>
                <textarea id="welcome-text" rows="3" disabled placeholder="สวัสดีครับ! ยินดีต้อนรับสู่..."
                          class="w-full px-4 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white cursor-not-allowed opacity-60"></textarea>
                <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">ข้อความที่จะส่งเมื่อผู้ใช้เริ่มสนทนาครั้งแรก</p>
            </x-chatbot.card>

            <x-chatbot.card title="ข้อความตามกำหนดเวลา" icon="fas fa-clock">
                <x-slot:actions>
                    <x-chatbot.soon-button><i class="fas fa-plus mr-2" aria-hidden="true"></i>เพิ่ม</x-chatbot.soon-button>
                </x-slot:actions>
                <x-chatbot.empty icon="fas fa-calendar-alt" title="ยังไม่มีข้อความตามกำหนดเวลา" text="เพิ่มข้อความที่จะส่งอัตโนมัติตามเวลาที่กำหนด" />
            </x-chatbot.card>

            <x-chatbot.card title="Quick Replies" icon="fas fa-reply">
                <x-slot:actions>
                    <x-chatbot.soon-button><i class="fas fa-plus mr-2" aria-hidden="true"></i>เพิ่ม</x-chatbot.soon-button>
                </x-slot:actions>
                <x-chatbot.empty icon="fas fa-comments" title="ยังไม่มี Quick Replies" text="เพิ่มปุ่มตอบกลับด่วนเพื่อให้ผู้ใช้เลือกได้ง่าย" />
            </x-chatbot.card>
        </div>

        <x-chatbot.card title="เคล็ดลับ" icon="fas fa-lightbulb">
            <ul class="space-y-3 text-gray-700 dark:text-gray-300">
                @foreach([
                    'ใช้ข้อความต้อนรับเพื่อแนะนำ Bot',
                    'ตั้งเวลาส่งโปรโมชั่นในช่วงที่ลูกค้าออนไลน์มาก',
                    'ใช้ Quick Replies เพื่อนำทางผู้ใช้',
                    'ทดสอบข้อความก่อนเปิดใช้งานจริง',
                ] as $tip)
                    <li class="flex items-start gap-3"><i class="fas fa-check mt-1 text-green-600 dark:text-green-400" aria-hidden="true"></i><span>{{ $tip }}</span></li>
                @endforeach
            </ul>
        </x-chatbot.card>
    </div>

    <x-chatbot.soon-button class="mt-6 w-full sm:w-auto sm:px-6"><i class="fas fa-save mr-2" aria-hidden="true"></i>บันทึกการตั้งค่า</x-chatbot.soon-button>
</x-chatbot.page>
@endsection
