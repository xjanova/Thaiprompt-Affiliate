{{-- หนึ่งแถว หัวข้อ/ค่า ใน <dl> ของหน้ารายละเอียด --}}
@props(['label'])

<div class="grid grid-cols-5 sm:grid-cols-3 gap-4 py-3">
    <dt class="col-span-2 sm:col-span-1 text-gray-600 dark:text-gray-400">{{ $label }}</dt>
    <dd class="col-span-3 sm:col-span-2 min-w-0 break-words text-gray-900 dark:text-white">{{ $slot }}</dd>
</div>
