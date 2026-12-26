{{-- การ์ด: title/icon = หัวพร้อมเส้นทอง · slot actions = ปุ่มขวาหัวการ์ด · flush = ไม่มี padding (ใช้กับตาราง) --}}
@props(['title' => null, 'icon' => null, 'hint' => null, 'flush' => false, 'actions' => null])
<section {{ $attributes->merge(['class' => 'tr-card']) }}>
    @if($title)
        <div class="tr-card-h{{ $flush ? ' pb-3' : '' }}">
            @if($icon)<i class="fas {{ $icon }}" aria-hidden="true"></i>@endif
            <h2>{{ $title }}@if($hint) <span class="tr-hint" style="font-weight:400;">{{ $hint }}</span>@endif</h2>
            @if($actions)<div class="tr-card-act">{{ $actions }}</div>@endif
        </div>
    @endif
    @if($flush){{ $slot }}@else<div class="tr-card-body">{{ $slot }}</div>@endif
</section>
