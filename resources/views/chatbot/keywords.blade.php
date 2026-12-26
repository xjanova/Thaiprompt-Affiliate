@extends('layouts.app')

@section('title', 'จัดการ Keywords - ' . $bot->display_name)

@section('content')
{{-- ยังไม่มีระบบเพิ่ม/แก้ไข/ลบ keyword ปุ่มทั้งหมดในหน้านี้จึงกดไม่ได้ --}}
<x-chatbot.page title="จัดการ Keywords" icon="fas fa-key" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <x-slot:actions>
        <x-chatbot.soon-button><i class="fas fa-plus mr-2" aria-hidden="true"></i>เพิ่ม Keyword</x-chatbot.soon-button>
    </x-slot:actions>

    <div class="space-y-4 mb-6">
        <x-chatbot.notice>
            <strong>Keywords Response</strong> - กำหนดคำตอบอัตโนมัติเมื่อผู้ใช้พิมพ์คำ/ข้อความที่ตรงกับ keyword ที่กำหนดไว้ Bot จะตอบกลับทันทีโดยไม่ต้องใช้ AI ช่วยประหยัดค่าใช้จ่าย
        </x-chatbot.notice>
        <x-chatbot.notice tone="soon">ฟีเจอร์นี้กำลังพัฒนา</x-chatbot.notice>
    </div>

    <x-chatbot.card title="รายการ Keywords" icon="fas fa-list">
        @if($bot->keywordResponses->isNotEmpty())
            <div class="overflow-x-auto -mx-6">
                <table class="w-full min-w-[640px] text-sm text-left">
                    <thead class="text-gray-600 dark:text-gray-400">
                        <tr>
                            @foreach(['Keyword', 'คำตอบ', 'ประเภท', 'สถานะ'] as $column)
                                <th scope="col" class="px-6 py-3 font-medium">{{ $column }}</th>
                            @endforeach
                            <th scope="col" class="px-6 py-3 font-medium text-right">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700 text-gray-900 dark:text-white">
                        @foreach($bot->keywordResponses as $keyword)
                            <tr>
                                <td class="px-6 py-4">
                                    {{-- หนึ่งแถวมีได้หลายคำ --}}
                                    <div class="flex flex-wrap gap-2 max-w-xs">
                                        @forelse(array_filter((array) $keyword->keywords, 'filled') as $word)
                                            <code class="max-w-full px-2 py-1 rounded bg-gray-100 dark:bg-gray-700 break-words">{{ $word }}</code>
                                        @empty
                                            -
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-6 py-4">{{ filled($keyword->response_text) ? Str::limit($keyword->response_text, 50) : '-' }}</td>
                                <td class="px-6 py-4 whitespace-nowrap">{{ ['exact' => 'ตรงทุกตัว', 'partial' => 'มีคำนี้', 'regex' => 'รูปแบบ (Regex)'][$keyword->match_type] ?? $keyword->match_type }}</td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($keyword->is_active)
                                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400">ใช้งาน</span>
                                    @else
                                        <span class="px-3 py-1 rounded-full text-xs font-semibold bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200">ปิด</span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 text-right whitespace-nowrap">
                                    <x-chatbot.soon-button aria-label="แก้ไข"><i class="fas fa-edit" aria-hidden="true"></i></x-chatbot.soon-button>
                                    <x-chatbot.soon-button aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></x-chatbot.soon-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-chatbot.empty icon="fas fa-key" title="ยังไม่มี Keywords" text="เพิ่ม Keywords เพื่อให้ Bot ตอบกลับอัตโนมัติ">
                <x-chatbot.soon-button class="mt-4"><i class="fas fa-plus mr-2" aria-hidden="true"></i>เพิ่ม Keyword แรก</x-chatbot.soon-button>
            </x-chatbot.empty>
        @endif
    </x-chatbot.card>
</x-chatbot.page>
@endsection
