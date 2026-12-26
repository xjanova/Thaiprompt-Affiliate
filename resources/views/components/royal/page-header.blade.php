{{-- หัวหน้า: ไอคอน + ชื่อหน้า + คำอธิบาย + ปุ่มด้านขวา (slot) · back = URL ปุ่มย้อนกลับ --}}
@props(['title', 'icon' => null, 'sub' => null, 'back' => null])
<div {{ $attributes->merge(['class' => 'tr-page-h']) }}>
    <div class="flex items-center gap-3 min-w-0">
        @if($back)
            <a href="{{ $back }}" class="tr-btn" style="width:44px; padding:0;" aria-label="ย้อนกลับ" title="ย้อนกลับ"><i class="fas fa-arrow-left" aria-hidden="true"></i></a>
        @endif
        @if($icon)<span class="tr-page-ic hidden sm:grid" aria-hidden="true"><i class="fas {{ $icon }}"></i></span>@endif
        <div class="min-w-0">
            <h1>{{ $title }}</h1>
            @if($sub)<p>{{ $sub }}</p>@endif
        </div>
    </div>
    @if(trim($slot) !== '')
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
