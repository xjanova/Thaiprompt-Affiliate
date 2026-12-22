{{--
 |----------------------------------------------------------------------------
 | Admin Layout — แนว C "Thai Prompt Signature" (กรมท่า + ทอง)
 |----------------------------------------------------------------------------
 | โครงเดียวของหลังบ้านทุกหน้า — layouts/admin-v3 และ admin-v4 เป็นตัวห่อของไฟล์นี้
 |
 | - เมนู (config/menus.php), ปักหมุด, แถบบน, โหมดมืด = คอมโพเนนต์ theme-v4 ตัวเดิม
 |   แต่งสีผ่านตัวแปรใน resources/css/admin-royal.css
 | - ข้อความ flash (success/error/warning/info) และ validation error แสดงที่นี่ที่เดียว
 |   หน้าลูกไม่ต้องเขียนซ้ำ · หน้าที่ต้องการวาง error เองใช้ @section('own-errors', '1')
 |   หน้าชุดเดิม (ผ่าน layouts/admin-v4) ใช้ @section('flash', 'toast') เพราะหลายหน้าแสดง flash ในหน้าเองอยู่แล้ว
 | - ฟอร์มที่ต้องยืนยันก่อนส่ง: ใส่ data-confirm="ข้อความ" ที่ <form> (ดู components/royal/confirm)
 |
 | การใช้งาน:  @extends('layouts.admin-royal')  →  @section('content') ... @endsection
 --}}
@php
    // เมนูชุดเดียวใช้ทั้ง sidebar และทางเดินหน้า (หมวด › กลุ่ม › หน้า)
    $trMenuService = app(\App\Services\MenuService::class);
    $trMenus = $trMenuService->getMenuForRole('admin', auth()->user());
    $trHit = $trMenuService->findActive($trMenus, request()->route()?->getName(), rtrim(parse_url(url()->current(), PHP_URL_PATH) ?? '', '/'));
    $trGroup = $trHit['group'] !== null ? $trMenus[$trHit['group']] : null;
    $trItem = $trGroup !== null && $trHit['sub'] !== null ? $trGroup['submenu'][$trHit['sub']] : $trGroup;
    $trSection = config('menus.sections.admin.'.($trGroup['section'] ?? '-').'.label');
@endphp
<!DOCTYPE html>
<html lang="th" class="tr-theme">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'หลังบ้าน') · {{ config('app.brand_name', 'Thai Prompt') }}</title>

    <link rel="icon" type="image/x-icon" href="{{ asset('images/brand/favicon.ico') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <x-pwa.head app="admin" />

    {{-- ฟอนต์: IBM Plex Sans Thai (ข้อความ) + Inter (ตัวเลข) --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Thai:wght@400;500;600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    {{-- Font Awesome 6.5.1 --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />

    @vite(['resources/css/app.css', 'resources/css/theme-v4.css', 'resources/css/admin-royal.css', 'resources/css/admin-royal-skin.css', 'resources/js/app.js'])

    <x-theme-v4.shell-script />

    @stack('styles')
</head>
<body class="tr-root">

    <div class="tr-shell" x-data="tpShell">

        {{-- เมนูซ้าย: จอใหญ่เต็มความสูง / มือถือเป็น drawer --}}
        <div class="tr-side" :class="{ 'is-hidden': sidebarHidden && !isMobile }">
            <a href="{{ route('admin.dashboard') }}" class="tr-side-brand" title="ไทยพร๊อมท์">
                <x-theme-v4.brand-logo :height="38" variant="dark" />
            </a>
            <x-theme-v4.sidebar :menus="$trMenus" />
        </div>

        {{-- ฉากมืดตอนเปิด drawer (มือถือ) --}}
        <div x-show="drawer" x-cloak @click="closeDrawer()" class="fixed inset-0 z-[55] bg-black/50"></div>

        <div class="tr-main">
            <x-theme-v4.topbar />

            <main class="tr-content">
                {{-- ทางเดินหน้า: มาจาก config/menus.php อัตโนมัติ หน้าลูกไม่ต้องเขียนเอง --}}
                @if($trSection)
                    <nav class="tr-crumb" aria-label="ตำแหน่งหน้า">
                        <a href="{{ route('admin.dashboard') }}" aria-label="แดชบอร์ด"><i class="fas fa-house" aria-hidden="true"></i></a>
                        <span>{{ $trSection }}</span>
                        @if($trHit['sub'] !== null)<span>{{ $trGroup['label'] }}</span>@endif
                        @if(rtrim((string) ($trItem['url'] ?? ''), '/') !== rtrim(url()->current(), '/'))
                            <a href="{{ $trItem['url'] ?? '#' }}">{{ $trItem['label'] }}</a>
                        @else
                            <span aria-current="page">{{ $trItem['label'] }}</span>
                        @endif
                    </nav>
                @endif

                {{-- ผลของการทำรายการล่าสุด --}}
                @php $trFlashToast = trim($__env->yieldContent('flash')) === 'toast'; @endphp
                @foreach(['success' => 'fa-circle-check', 'error' => 'fa-circle-xmark', 'warning' => 'fa-triangle-exclamation', 'info' => 'fa-circle-info'] as $trFlash => $trFlashIcon)
                    @if(is_string(session($trFlash)) && session($trFlash) !== '' && $trFlashToast)
                        <div x-data x-init="$nextTick(() => $dispatch('notify', { type: '{{ $trFlash }}', message: @js(session($trFlash)) }))"></div>
                    @elseif(is_string(session($trFlash)) && session($trFlash) !== '')
                        <div class="tr-alert is-{{ $trFlash === 'error' ? 'danger' : $trFlash }} mb-4" role="{{ $trFlash === 'error' ? 'alert' : 'status' }}">
                            <i class="fas {{ $trFlashIcon }}" aria-hidden="true"></i>
                            <div>{{ session($trFlash) }}</div>
                        </div>
                    @endif
                @endforeach

                @if(isset($errors) && $errors->any() && ! trim($__env->yieldContent('own-errors')))
                    <div class="tr-alert is-danger mb-4" role="alert">
                        <i class="fas fa-circle-xmark" aria-hidden="true"></i>
                        <div>
                            <strong>บันทึกไม่ได้ กรุณาตรวจข้อมูลต่อไปนี้</strong>
                            <ul>
                                @foreach($errors->all() as $trError)
                                    <li>{{ $trError }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    {{-- Toast สำหรับ JS ในหน้า: $dispatch('notify', { type, message }) --}}
    <div class="fixed bottom-4 right-4 z-[100] space-y-2" aria-live="polite"
         x-data="{ items: [], seq: 0 }"
         @notify.window="const id = ++seq; items.push({ id, ...$event.detail }); setTimeout(() => items = items.filter(n => n.id !== id), 5000)">
        <template x-for="n in items" :key="n.id">
            <div class="tr-alert max-w-sm" style="box-shadow:var(--tr-shadow-pop)"
                 :class="{ 'is-success': n.type === 'success', 'is-danger': n.type === 'error', 'is-warning': n.type === 'warning', 'is-info': n.type === 'info' }">
                <i class="fas" :class="n.type === 'success' ? 'fa-circle-check' : (n.type === 'error' ? 'fa-circle-xmark' : (n.type === 'warning' ? 'fa-triangle-exclamation' : 'fa-circle-info'))" aria-hidden="true"></i>
                <div x-text="n.message"></div>
            </div>
        </template>
    </div>

    <x-royal.confirm />

    {{-- ปุ่มตั้งค่าด่วน LINE OA: เฉพาะหน้าในหมวด LINE จะได้ไม่บังหน้าอื่น --}}
    @if(request()->is('admin/line*'))
        <x-line.quick-settings-panel />
    @endif

    {{-- 🌸 น้อง Eve — ผู้ช่วย AI (หลังบ้านแอดมิน) --}}
    <x-eve.widget surface="admin" />

    @stack('scripts')
    <x-pwa.install app="admin" />
</body>
</html>
