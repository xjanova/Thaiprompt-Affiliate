{{-- ป้ายสถานะรายงาน — ตัวแปร: $status --}}
@php
    $pillTone = [
        'open' => 'text-tr-warning bg-tr-warning-soft',
        'upheld' => 'text-tr-danger bg-tr-danger-soft',
        'dismissed' => 'text-tr-muted bg-tr-sunken',
        'voided' => 'text-tr-success bg-tr-success-soft',
    ][$status] ?? 'text-tr-muted bg-tr-sunken';
@endphp
<span class="inline-flex w-fit rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $pillTone }}">{{ \App\Services\Moderation\PartyCatalog::STATUS_LABELS[$status] ?? $status }}</span>
