{{-- ป้ายสถานะรายงาน — ตัวแปร: $status --}}
@php
    $pillTone = [
        'open' => 'text-tr-warning bg-tr-warning-soft',
        'upheld' => 'text-tr-danger bg-tr-danger-soft',
        'dismissed' => 'text-tr-muted bg-tr-sunken',
        'voided' => 'text-tr-success bg-tr-success-soft',
    ][$status] ?? 'text-tr-muted bg-tr-sunken';
    $pillIcon = ['open' => 'fa-clock', 'upheld' => 'fa-circle-check', 'dismissed' => 'fa-circle-xmark', 'voided' => 'fa-rotate-left'][$status] ?? 'fa-circle-info';
@endphp
<span class="inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $pillTone }}"><i class="fas {{ $pillIcon }} mr-1 self-center" aria-hidden="true"></i>{{ \App\Services\Moderation\PartyCatalog::STATUS_LABELS[$status] ?? $status }}</span>
