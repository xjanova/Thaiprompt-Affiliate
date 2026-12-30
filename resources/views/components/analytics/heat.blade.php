{{-- ช่องความเข้ม · share = 0-100 เทียบกับค่ามากสุด (5 ระดับ) · ตัวเลขอยู่ในช่องเสมอ ไม่ต้องเดาจากสี --}}
@props(['share' => 0, 'title' => null])
@php($anH = match (true) { $share <= 0 => 0, $share < 25 => 0.14, $share < 50 => 0.3, $share < 75 => 0.88, default => 1 })
<span class="is-cell{{ $anH >= 0.88 ? ' is-strong' : '' }}" @if($title) title="{{ $title }}" @endif>@if($anH > 0)<i style="opacity:{{ $anH }}" aria-hidden="true"></i>@endif<b>{{ $slot }}</b></span>
