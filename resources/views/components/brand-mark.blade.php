{{--
 | เครื่องหมายแบรนด์ที่เราวาดเอง (ไม่ใช่โลโก้ทางการ) — แบรนด์ที่ยังไม่มีใช้ไอคอนหมวดแทน
 | ⚠️ ห้ามลอกทรงตัวอักษร/ภาพ/ลายของโลโก้จริง
 | ใช้: <x-brand-mark slug="kfc" icon="fa-drumstick-bite" :height="22" />
 --}}
@props(['slug', 'icon' => 'fa-store', 'height' => 22])
@if($slug === 'kfc')
    <svg {{ $attributes }} viewBox="0 0 108 48" height="{{ (int) $height }}" width="{{ (int) round($height * 108 / 48) }}" role="img" aria-label="KFC" style="display:inline-block; flex:none; vertical-align:middle;">
        <rect width="108" height="48" rx="11" fill="#fff"/>
        <g fill="none" stroke="#d9141e" stroke-width="7.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M14 11v26M34 11 15 25l19 12"/>
            <path d="M47 37V11h17M47 24h14"/>
            <path d="M95 15a13 13 0 1 0 0 18"/>
        </g>
    </svg>
@else
    <i {{ $attributes->class(['fas', $icon]) }} aria-hidden="true"></i>
@endif
