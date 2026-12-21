<x-mail::message>
{{-- คำทักทาย (ภาษาไทย แทน Hello!/Whoops! ของ Laravel) --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
@if ($level === 'error')
# เกิดข้อผิดพลาด
@else
# สวัสดีค่ะ
@endif
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- ลงท้าย --}}
@if (! empty($salutation))
{{ $salutation }}
@else
ขอบคุณค่ะ<br>
ทีมงาน {{ config('mail.brand.name', 'Thaiprompt') }}
@endif

{{-- ลิงก์สำรองเมื่อกดปุ่มไม่ได้ --}}
@isset($actionText)
<x-slot:subcopy>
กดปุ่ม "{{ $actionText }}" ไม่ได้? คัดลอกลิงก์นี้ไปเปิดในเบราว์เซอร์: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
