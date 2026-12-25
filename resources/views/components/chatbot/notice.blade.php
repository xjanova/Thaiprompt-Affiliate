{{-- กล่องข้อความของหน้าจัดการบอท · tone: info (คำอธิบาย) | success (สำเร็จ) | soon (ฟีเจอร์ที่ยังไม่เปิดใช้) --}}
@props(['tone' => 'info'])

@php
    [$colors, $icon] = [
        'info' => ['bg-blue-50 dark:bg-blue-900/30 border-blue-200 dark:border-blue-800 text-blue-800 dark:text-blue-200', 'fas fa-info-circle'],
        'success' => ['bg-green-50 dark:bg-green-900/30 border-green-200 dark:border-green-800 text-green-800 dark:text-green-200', 'fas fa-check-circle'],
        'soon' => ['bg-amber-50 dark:bg-amber-900/30 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200', 'fas fa-tools'],
    ][$tone];
@endphp

<div {{ $attributes->class("flex items-start gap-3 p-4 rounded-2xl border text-sm $colors") }}>
    <i class="{{ $icon }} mt-1" aria-hidden="true"></i>
    <div class="min-w-0 break-words">{{ $slot }}</div>
</div>
