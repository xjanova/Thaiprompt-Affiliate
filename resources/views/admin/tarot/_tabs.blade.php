{{-- แท็บของระบบไพ่ทาโรต์ ใช้ร่วมกันทุกหน้า (เมนูมีทางเข้าเดียว จึงต้องเดินระหว่างหน้าจากตรงนี้) --}}
@php
    $tarotTabs = [];
    foreach ([
        ['admin.tarot.index', 'ภาพรวม', 'fa-gauge-high', ['admin.tarot.index', 'admin.tarot.analytics']],
        ['admin.tarot.cards.index', 'ไพ่', 'fa-clone', ['admin.tarot.cards.*']],
        ['admin.tarot.categories.index', 'หมวดหมู่', 'fa-folder-open', ['admin.tarot.categories.*']],
        ['admin.tarot.interpretations.index', 'คำทำนาย', 'fa-book-open', ['admin.tarot.interpretations.*']],
        ['admin.tarot.card-backs.index', 'หลังไพ่', 'fa-layer-group', ['admin.tarot.card-backs.*']],
        ['admin.tarot.spread-types.index', 'รูปแบบการวาง', 'fa-table-cells-large', ['admin.tarot.spread-types.*']],
        ['admin.tarot.readings.index', 'ประวัติ', 'fa-clock-rotate-left', ['admin.tarot.readings.*']],
        ['admin.tarot.settings', 'ตั้งค่า', 'fa-gear', ['admin.tarot.settings']],
    ] as [$tarotRoute, $tarotLabel, $tarotIcon, $tarotMatch]) {
        $tarotTabs[] = ['label' => $tarotLabel, 'href' => route($tarotRoute), 'icon' => $tarotIcon, 'active' => request()->routeIs(...$tarotMatch)];
    }
@endphp
<div class="tr-card">
    <x-royal.tabs label="หน้าของระบบไพ่ทาโรต์" :items="$tarotTabs" />
</div>
