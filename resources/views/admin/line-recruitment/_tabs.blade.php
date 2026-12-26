{{-- แท็บหน้าย่อยของรับสมัครผ่าน LINE · $current = คีย์หน้าที่เปิดอยู่ · $aiId = AI ที่ดูอยู่ (หัวข้อ/ความรู้แยกตาม AI) --}}
@php
    // ไม่ได้ระบุ AI = ใช้ตัวแรกที่เปิดรับสมัคร · ยังไม่มีเลย = พาไปหน้าตั้งค่า
    $lrAi = $aiId ?? \App\Models\LineBotAiSetting::forRecruitment()->value('id') ?? \App\Models\LineBotAiSetting::query()->value('id');
    $lrSettings = route('admin.line-recruitment.settings');
    $lrTabs = [
        ['label' => 'ภาพรวม', 'icon' => 'fa-chart-line', 'href' => route('admin.line-recruitment.index'), 'active' => $current === 'index'],
        ['label' => 'บทสนทนา', 'icon' => 'fa-comments', 'href' => route('admin.line-recruitment.conversations'), 'active' => $current === 'conversations'],
        ['label' => 'หัวข้อ', 'icon' => 'fa-filter', 'href' => $lrAi ? route('admin.line-recruitment.topic-boundaries', $lrAi) : $lrSettings, 'active' => $current === 'topics'],
        ['label' => 'ความรู้', 'icon' => 'fa-book', 'href' => $lrAi ? route('admin.line-recruitment.knowledge-base', $lrAi) : $lrSettings, 'active' => $current === 'knowledge'],
        ['label' => 'ตั้งค่า', 'icon' => 'fa-gear', 'href' => $lrSettings, 'active' => $current === 'settings'],
    ];
@endphp
<x-royal.tabs label="หน้าย่อยรับสมัครผ่าน LINE" :items="$lrTabs" />
