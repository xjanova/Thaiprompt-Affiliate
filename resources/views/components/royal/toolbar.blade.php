{{--
 | แถวค้นหา/ตัวกรองบรรทัดเดียวเหนือตาราง (แทนการ์ด "กรองข้อมูล" ใบใหญ่)
 |
 | <x-royal.toolbar :action="route('...')" search="q" placeholder="ค้นหาชื่อ รหัส" :keep="['status']">
 |     <select name="type" class="tr-select" aria-label="ประเภท">…</select>
 | </x-royal.toolbar>
 | search = ชื่อ field ของช่องค้นหา (ไม่ใส่ = ไม่มีช่องค้นหา) · keep = query เดิมที่ต้องส่งต่อ (เช่น แท็บที่เลือกอยู่)
 | ปุ่ม "ล้าง" ขึ้นเองเมื่อมีตัวกรองใช้งานอยู่ · slot actions = ปุ่มด้านขวาสุด (ส่งออก ฯลฯ)
 --}}
@props(['action', 'search' => null, 'placeholder' => 'ค้นหา', 'keep' => [], 'actions' => null])
@php
    $trKept = array_filter(request()->only($keep), fn ($v) => is_scalar($v) && $v !== '');
    $trOn = array_filter(request()->except(array_merge($keep, ['page'])), fn ($v) => $v !== null && $v !== '' && $v !== []);
@endphp
<form method="GET" action="{{ $action }}" {{ $attributes->merge(['class' => 'tr-toolbar']) }}>
    @foreach($trKept as $trK => $trV)<input type="hidden" name="{{ $trK }}" value="{{ $trV }}">@endforeach
    @if($search)
        <label class="tr-find"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input type="search" maxlength="100" name="{{ $search }}" value="{{ is_scalar(request($search)) ? request($search) : '' }}" class="tr-input" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}"></label>
    @endif
    {{ $slot }}
    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas {{ $search ? 'fa-magnifying-glass' : 'fa-filter' }}" aria-hidden="true"></i> {{ $search ? 'ค้นหา' : 'กรอง' }}</button>
    @if($trOn)<a href="{{ $action }}{{ $trKept ? '?'.http_build_query($trKept) : '' }}" class="tr-btn tr-btn-ghost"><i class="fas fa-xmark" aria-hidden="true"></i> ล้าง</a>@endif
    @if($actions)<span class="tr-toolbar-act">{{ $actions }}</span>@endif
</form>
