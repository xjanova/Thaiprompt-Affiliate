{{-- ตัวเลขจริงของแพลตฟอร์มในหน้าคู่มือ — มาจาก PublicStats ที่เดียว ห้ามพิมพ์เลขเอง --}}
@php
    $publicStats = \App\Support\PublicStats::all();
    $tiles = [
        'ร้านค้าที่เปิดอยู่' => $publicStats['shops'],
        'สินค้าพร้อมขาย' => $publicStats['products'],
        'หมวดหมู่สินค้า' => $publicStats['categories'],
        'สมาชิกทั้งหมด' => $publicStats['members'],
    ];
@endphp
<div class="wiki-grid wiki-grid-4" data-wiki-real-stats>
    @foreach ($tiles as $label => $value)
        <div class="bg-gray-50 dark:bg-gray-800 border-l-4 border-yellow-500 p-6 rounded-lg">
            <div class="text-sm text-gray-600 dark:text-gray-300 mb-2">{{ $label }}</div>
            <h4 class="text-3xl font-extrabold text-gray-900 dark:text-white">{{ number_format($value) }}</h4>
        </div>
    @endforeach
</div>
<p class="text-sm text-gray-500 dark:text-gray-400 mt-3 mb-8">นับจากข้อมูลจริงในระบบ</p>
