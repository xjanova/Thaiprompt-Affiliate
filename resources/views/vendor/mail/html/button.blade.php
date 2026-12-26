{{-- ปุ่มทองไล่เฉดของแบรนด์ (success = เขียว, error = แดง ตามระดับของ notification) --}}
@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    [$bg, $grad, $border, $text] = match ($color) {
        'success' => ['#1E9E5A', 'linear-gradient(180deg,#3CC47C 0%,#1E9E5A 100%)', '#17804A', '#FFFFFF'],
        'error' => ['#C8352B', 'linear-gradient(180deg,#E25B4F 0%,#C8352B 100%)', '#A32A22', '#FFFFFF'],
        default => ['#D4AF52', 'linear-gradient(180deg,#F7DE8E 0%,#D9B356 45%,#B88E2F 100%)', '#A67C22', '#0B1A3F'],
    };
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" bgcolor="{{ $bg }}" style="background-color: {{ $bg }}; background-image: {{ $grad }}; border: 1px solid {{ $border }}; border-radius: 14px; box-shadow: 0 6px 16px rgba(184,142,47,0.30);">
<a href="{{ $url }}" class="button" target="_blank" rel="noopener" style="color: {{ $text }};">{!! $slot !!}&nbsp;&nbsp;›</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
