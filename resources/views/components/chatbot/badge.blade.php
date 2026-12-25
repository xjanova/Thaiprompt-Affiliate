{{-- ป้ายสถานะ · tone ใช้ชื่อเดียวกับ payout_status_color ของ OwnerEarning --}}
@props(['tone' => 'secondary'])

<span {{ $attributes->class(['inline-block px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap', [
    'primary' => 'bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-300',
    'success' => 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400',
    'info' => 'bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-300',
    'warning' => 'bg-amber-100 dark:bg-amber-900/30 text-amber-800 dark:text-amber-300',
    'danger' => 'bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-300',
    'secondary' => 'bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200',
][$tone]]) }}>{{ $slot }}</span>
