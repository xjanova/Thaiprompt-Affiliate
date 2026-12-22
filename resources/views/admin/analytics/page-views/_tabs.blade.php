{{-- แท็บหน้าย่อยสถิติการเข้าชม (คงช่วงเวลาที่เลือกไว้) --}}
@php
    $trQ = isset($period) ? ['period' => $period] : [];
    $trTabs = collect([
        'index' => ['ภาพรวม', 'fa-eye'], 'realtime' => ['เรียลไทม์', 'fa-bolt'], 'pages' => ['หน้าทั้งหมด', 'fa-file-lines'],
        'sources' => ['แหล่งที่มา', 'fa-link'], 'devices' => ['อุปกรณ์', 'fa-mobile-screen'],
    ])->map(fn ($t, $k) => ['label' => $t[0], 'icon' => $t[1], 'href' => route('admin.analytics.page-views.'.$k, $k === 'realtime' ? [] : $trQ), 'active' => request()->routeIs('admin.analytics.page-views.'.$k)])->values()->all();
@endphp
<x-royal.tabs label="รายงานการเข้าชม" :items="$trTabs" class="tr-card" />
