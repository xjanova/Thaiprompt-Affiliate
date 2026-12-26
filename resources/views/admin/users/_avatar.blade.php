{{-- รูปโปรไฟล์ผู้ใช้ · โหลดรูปไม่ได้ = แสดงตัวอักษรแรก --}}
<span class="tr-page-ic overflow-hidden flex-none" style="width:{{ $size ?? 56 }}px;height:{{ $size ?? 56 }}px;" x-data="{ bad: false }">
    @if($user->profile_picture_url)
        <img src="{{ $user->profile_picture_url }}" alt="" class="w-full h-full object-cover" x-show="!bad" x-on:error="bad = true">
        <span x-show="bad" x-cloak>{{ mb_strtoupper(mb_substr($user->name ?: '?', 0, 1)) }}</span>
    @else
        <span>{{ mb_strtoupper(mb_substr($user->name ?: '?', 0, 1)) }}</span>
    @endif
</span>
