{{-- ป้ายสถานะรายงาน — ตัวแปร: $status --}}
@php
    $pillTone = [
        'open' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
        'upheld' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-200',
        'dismissed' => 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300',
        'voided' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200',
    ][$status] ?? 'bg-gray-100 text-gray-600';
@endphp
<span class="inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $pillTone }}">{{ \App\Services\Moderation\PartyCatalog::STATUS_LABELS[$status] ?? $status }}</span>
