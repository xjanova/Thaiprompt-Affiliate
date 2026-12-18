{{--
 | 📱 หัวเว็บสำหรับติดตั้งเป็นแอป (PWA) — วางใน <head> ของ layout
 |
 | <x-pwa.head />                      แอปสมาชิก (/manifest.json)
 | <x-pwa.head app="admin" />          แอปหลังบ้าน (/manifest-admin.json)
 | <x-pwa.head theme-color="#070d20" /> สีแถบสถานะของหน้านั้น
 |
 | ลงทะเบียน service worker ด้วย (scope '/' ตัวเดียวกับหน้าสมาชิก — ลงซ้ำไม่เป็นไร เบราว์เซอร์ใช้ตัวเดิม)
 --}}
@props(['app' => 'member', 'themeColor' => '#0C1A33'])
@php
    $pwaRoute = $app === 'admin' ? 'manifest.admin' : 'manifest.json';
    $pwaSite = \App\Models\SiteSetting::getSetting();
    $pwaName = $pwaSite->app_name ?: ($pwaSite->site_name ?: config('app.brand_name', 'Thai Prompt'));
@endphp
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ $app === 'admin' ? 'หลังบ้าน' : $pwaName }}">
<meta name="theme-color" content="{{ $themeColor }}">
@if(\Illuminate\Support\Facades\Route::has($pwaRoute))
    <link rel="manifest" href="{{ route($pwaRoute) }}">
@endif
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/service-worker.js', { scope: '/' }).catch(function () {});
        });
    }
</script>
