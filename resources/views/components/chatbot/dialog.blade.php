{{--
 | กล่องฟอร์มที่เปิดทับหน้า · ปิดด้วย Esc ปุ่มปิด หรือกดนอกกล่อง
 |
 | <x-chatbot.page x-data="{}">
 |     <x-chatbot.button @click="$refs.payout.showModal()">ขอถอนเงิน</x-chatbot.button>
 |     <x-chatbot.dialog x-ref="payout" title="ขอถอนเงิน" :action="..." submit="ส่งคำขอ">ช่องกรอก</x-chatbot.dialog>
 | </x-chatbot.page>
 --}}
@props(['title', 'action', 'submit', 'tone' => 'primary'])

<dialog aria-label="{{ $title }}" @click.self="$el.close()" {{ $attributes->class('w-[calc(100%-2rem)] max-w-lg rounded-2xl shadow-2xl bg-white dark:bg-gray-800 text-gray-900 dark:text-white backdrop:bg-black/60') }}>
    <form method="POST" action="{{ $action }}" class="p-6" x-data="{ sending: false }" @submit="sending = true" @pageshow.window="sending = false">
        @csrf
        <div class="flex items-center justify-between gap-3 mb-4">
            <h2 class="text-lg font-bold">{{ $title }}</h2>
            <button type="button" aria-label="ปิด" @click="$root.closest('dialog').close()" class="w-11 h-11 -mr-3 rounded-xl text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 transition">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>

        <div class="space-y-4">{{ $slot }}</div>

        <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-3 mt-6">
            <x-chatbot.button tone="outline" @click="$root.closest('dialog').close()">ปิด</x-chatbot.button>
            <x-chatbot.button type="submit" :tone="$tone" ::disabled="sending">{{ $submit }}</x-chatbot.button>
        </div>
    </form>
</dialog>
