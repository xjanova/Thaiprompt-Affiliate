{{--
 | กลุ่มช่องตั้งค่า 1 กลุ่ม: ชื่อ+คำอธิบายซ้าย ช่องกรอกขวา — วางซ้อนกันใน <section class="tr-card"> ของฟอร์มเดียว
 |
 | <x-royal.section title="ค่าธรรมเนียม" icon="fa-percent" hint="หักจากยอดถอนทุกครั้ง"> …ช่องกรอก… </x-royal.section>
 --}}
@props(['title', 'icon' => 'fa-sliders', 'hint' => null])
<div {{ $attributes->merge(['class' => 'tr-fset']) }}>
    <div class="tr-fset-h"><h2><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $title }}</h2>@if($hint)<p>{{ $hint }}</p>@endif</div>
    <div class="tr-fset-b space-y-4">{{ $slot }}</div>
</div>
