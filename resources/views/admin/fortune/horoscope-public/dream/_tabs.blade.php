{{-- แท็บของพจนานุกรมฝัน: สัญลักษณ์ / หมวดหมู่ / ผลทำนาย · $current = index|categories|readings --}}
<x-royal.tabs label="ส่วนของพจนานุกรมฝัน" :items="[
    ['label' => 'สัญลักษณ์', 'icon' => 'fa-book-open', 'href' => route('admin.fortune.horoscope-public.dream.index'), 'active' => $current === 'index'],
    ['label' => 'หมวดหมู่', 'icon' => 'fa-folder-tree', 'href' => route('admin.fortune.horoscope-public.dream.categories'), 'active' => $current === 'categories'],
    ['label' => 'ผลทำนาย', 'icon' => 'fa-list-check', 'href' => route('admin.fortune.horoscope-public.dream.readings'), 'active' => $current === 'readings'],
]" />
