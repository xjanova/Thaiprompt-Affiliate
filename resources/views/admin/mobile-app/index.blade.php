@extends('layouts.admin-royal')

@section('title', 'แอปมือถือ')

@section('content')
<x-royal.page-header title="แอปมือถือ" icon="fa-mobile-screen" sub="จัดการแอปมือถือ — แอดมินควบคุมได้ 3 อย่างเท่านั้น" />

<div class="space-y-4 md:space-y-5">
    <x-royal.alert tone="info" title="แอปเป็น Standalone">
        แอปมือถือถูกออกแบบให้เป็นอิสระจากเซิร์ฟเวอร์ การตั้งค่าส่วนใหญ่อยู่ในแอปโดยตรง
        แอดมินควบคุมได้เฉพาะ <strong>Push Notifications</strong>, <strong>แบนเนอร์โฆษณา</strong> และดู <strong>Device Analytics</strong> เท่านั้น
    </x-royal.alert>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-5">
        {{-- เครื่องที่ลงทะเบียน --}}
        <x-royal.card title="Device Analytics" icon="fa-chart-line" class="flex flex-col">
            <x-slot:actions><a href="{{ route('admin.mobile-app.analytics.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูทั้งหมด</a></x-slot:actions>
            <dl class="tr-dl">
                <div><dt>เครื่องทั้งหมด</dt><dd class="tr-num text-xl">{{ number_format($deviceStats['total'] ?? 0) }}</dd></div>
                <div><dt>ใช้งานใน 7 วัน</dt><dd class="tr-num text-tr-success">{{ number_format($deviceStats['active'] ?? 0) }}</dd></div>
                <div><dt>ลงทะเบียนวันนี้</dt><dd class="tr-num text-tr-info">+{{ number_format($deviceStats['today'] ?? 0) }}</dd></div>
                <div><dt><i class="fab fa-apple" aria-hidden="true"></i> iOS</dt><dd class="tr-num">{{ number_format($deviceStats['ios'] ?? 0) }}</dd></div>
                <div><dt><i class="fab fa-android" aria-hidden="true"></i> Android</dt><dd class="tr-num">{{ number_format($deviceStats['android'] ?? 0) }}</dd></div>
            </dl>
        </x-royal.card>

        {{-- Push --}}
        <x-royal.card title="Push Notifications" icon="fa-bullhorn">
            <x-slot:actions><a href="{{ route('admin.mobile-app.push.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูทั้งหมด</a></x-slot:actions>
            <dl class="tr-dl">
                <div><dt>ส่งทั้งหมด</dt><dd class="tr-num text-xl">{{ number_format($pushStats['total_sent'] ?? 0) }}</dd></div>
                <div><dt>เดือนนี้</dt><dd class="tr-num">{{ number_format($pushStats['this_month'] ?? 0) }}</dd></div>
                <div><dt>อัตราส่งสำเร็จ</dt><dd class="tr-num text-tr-success">{{ $pushStats['success_rate'] ?? 0 }}%</dd></div>
            </dl>
            <a href="{{ route('admin.mobile-app.push.create') }}" class="tr-btn tr-btn-primary tr-btn-block mt-4"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่ง Push ใหม่</a>
        </x-royal.card>

        {{-- แบนเนอร์ --}}
        <x-royal.card title="แบนเนอร์โฆษณา" icon="fa-images">
            <x-slot:actions><a href="{{ route('admin.mobile-app.banners.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูทั้งหมด</a></x-slot:actions>
            <dl class="tr-dl">
                <div><dt>เปิดใช้งาน</dt><dd class="tr-num text-xl">{{ number_format($bannerStats['active'] ?? 0) }}</dd></div>
                <div><dt>ยอดเข้าชม</dt><dd class="tr-num">{{ number_format($bannerStats['total_views'] ?? 0) }}</dd></div>
                <div><dt>อัตราคลิก (CTR)</dt><dd class="tr-num text-tr-success">{{ $bannerStats['ctr'] ?? 0 }}%</dd></div>
            </dl>
            <a href="{{ route('admin.mobile-app.banners.create') }}" class="tr-btn tr-btn-primary tr-btn-block mt-4"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแบนเนอร์ใหม่</a>
        </x-royal.card>
    </div>

    <x-royal.card title="ทางลัด" icon="fa-bolt">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <a href="{{ route('admin.mobile-app.push.create') }}" class="tr-option no-underline text-tr-ink">
                <i class="fas fa-paper-plane mt-1 text-tr-gold-ink" aria-hidden="true"></i>
                <span><b class="block">ส่ง Push Notification</b><span class="tr-hint">ส่งข้อความถึงผู้ใช้แอป</span></span>
            </a>
            <a href="{{ route('admin.mobile-app.banners.create') }}" class="tr-option no-underline text-tr-ink">
                <i class="fas fa-image mt-1 text-tr-gold-ink" aria-hidden="true"></i>
                <span><b class="block">สร้างแบนเนอร์โฆษณา</b><span class="tr-hint">เพิ่มแบนเนอร์ในหน้าช้อปปิ้ง</span></span>
            </a>
            <a href="{{ route('admin.mobile-app.analytics.export') }}" class="tr-option no-underline text-tr-ink">
                <i class="fas fa-file-export mt-1 text-tr-gold-ink" aria-hidden="true"></i>
                <span><b class="block">ส่งออกข้อมูลเครื่อง</b><span class="tr-hint">ดาวน์โหลดข้อมูลเครื่องเป็น CSV</span></span>
            </a>
        </div>
    </x-royal.card>

    <x-royal.card title="ขอบเขตที่แอดมินควบคุมได้" icon="fa-circle-info">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach([
                ['Push Notifications', 'ส่งข้อความ โปรโมชั่น ข่าวสารถึงผู้ใช้'],
                ['แบนเนอร์โฆษณา', 'จัดการแบนเนอร์ในหน้าช้อปปิ้ง'],
                ['Device Analytics', 'ดูเครื่องที่ลงทะเบียน เวอร์ชันแอป และเปิดแอปล่าสุดเมื่อไร'],
            ] as [$name, $desc])
                <div class="flex items-start gap-3">
                    <i class="fas fa-circle-check mt-1 text-tr-success" aria-hidden="true"></i>
                    <div><b class="block">{{ $name }}</b><span class="tr-hint">{{ $desc }}</span></div>
                </div>
            @endforeach
        </div>
        <hr class="tr-divider">
        <p class="font-semibold mb-2"><i class="fas fa-ban text-tr-danger" aria-hidden="true"></i> สิ่งที่แอดมินควบคุมไม่ได้ (ตั้งค่าในแอป)</p>
        <div class="flex flex-wrap gap-2">
            @foreach(['Feature Flags', 'Theme/Colors', 'Rank Configuration', 'Network Settings', 'UI Configuration'] as $item)
                <span class="tr-pill">{{ $item }}</span>
            @endforeach
        </div>
    </x-royal.card>
</div>
@endsection
