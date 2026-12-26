{{-- ป้ายสถานะ + ออนไลน์ของเครื่องอ่าน --}}
@php
    $rs = ['active' => ['success', 'fa-circle-check', 'เปิดใช้งาน'], 'inactive' => ['neutral', 'fa-circle-xmark', 'ปิดใช้งาน'], 'maintenance' => ['warning', 'fa-wrench', 'ปรับปรุง']][$reader->status] ?? ['neutral', 'fa-circle', $reader->status];
@endphp
<span class="inline-flex flex-wrap gap-1">
    <x-royal.status :value="$reader->status" :tone="$rs[0]" :icon="$rs[1]" :label="$rs[2]" />
    @if($reader->isOnline())<x-royal.status tone="success" icon="fa-wifi" label="ออนไลน์" />
    @else<x-royal.status tone="danger" icon="fa-plug-circle-xmark" label="ออฟไลน์" />@endif
</span>
