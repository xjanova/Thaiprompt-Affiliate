{{-- แท็บหน้าย่อยของระบบ Ticket (เมนูมีทางเข้าเดียว) · $current = คีย์ของหน้าที่เปิดอยู่ · $openCount ส่งมาเฉพาะหน้ารายการ --}}
@php
    $tkTabs = [];
    foreach ([
        'index' => ['admin.tickets.index', 'fa-ticket', 'รายการ'],
        'analytics' => ['admin.tickets.analytics', 'fa-chart-line', 'สถิติ'],
        'ratings' => ['admin.tickets.ratings', 'fa-star', 'คะแนน'],
        'categories' => ['admin.tickets.categories.index', 'fa-folder', 'หมวดหมู่'],
        'canned' => ['admin.tickets.canned-responses.index', 'fa-comment-dots', 'คำตอบสำเร็จรูป'],
        'sla' => ['admin.tickets.sla-policies.index', 'fa-clock', 'SLA'],
        'rules' => ['admin.tickets.assignment-rules.index', 'fa-user-check', 'กติกามอบหมาย'],
        'kb' => ['admin.tickets.kb-articles.index', 'fa-book', 'คลังความรู้'],
        'settings' => ['admin.tickets.settings', 'fa-gear', 'ตั้งค่า'],
    ] as $tkKey => [$tkRoute, $tkIcon, $tkLabel]) {
        $tkTab = ['label' => $tkLabel, 'href' => route($tkRoute), 'icon' => $tkIcon, 'active' => $current === $tkKey];
        if ($tkKey === 'index' && isset($openCount)) {
            $tkTab += ['count' => $openCount, 'hot' => true];
        }
        $tkTabs[] = $tkTab;
    }
@endphp
<x-royal.tabs label="หน้าย่อยระบบ Ticket" :items="$tkTabs" />
