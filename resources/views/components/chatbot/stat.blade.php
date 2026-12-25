{{-- การ์ดตัวเลขสรุป · tone = คลาสไล่สีของไอคอน · text = ค่าที่เป็นข้อความ (ตัวเล็กกว่าตัวเลข) --}}
@props(['label', 'value', 'icon', 'tone' => 'from-blue-500 to-purple-600', 'text' => false])

<div class="flex items-center justify-between gap-3 min-w-0 bg-white dark:bg-gray-800 rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 p-4 sm:p-6">
    <div class="min-w-0">
        <p class="text-sm font-medium text-gray-600 dark:text-gray-400 mb-1">{{ $label }}</p>
        <p class="{{ $text ? 'text-base sm:text-lg' : 'text-xl sm:text-3xl' }} font-bold text-gray-900 dark:text-white break-words">{{ $value }}</p>
    </div>
    <div class="hidden sm:flex w-12 h-12 flex-shrink-0 items-center justify-center rounded-2xl shadow-lg bg-gradient-to-br {{ $tone }}">
        <i class="{{ $icon }} text-white text-xl" aria-hidden="true"></i>
    </div>
</div>
