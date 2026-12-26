{{-- ไม่มีข้อมูล · slot = ปุ่ม/คำแนะนำต่อ --}}
@props(['title' => 'ยังไม่มีข้อมูล', 'text' => null, 'icon' => 'fa-inbox'])
<div {{ $attributes->merge(['class' => 'tr-empty']) }}>
    <i class="fas {{ $icon }}" aria-hidden="true"></i>
    <strong>{{ $title }}</strong>
    @if($text)<span class="block mt-1">{{ $text }}</span>@endif
    @if(trim($slot) !== '')<div class="mt-4">{{ $slot }}</div>@endif
</div>
