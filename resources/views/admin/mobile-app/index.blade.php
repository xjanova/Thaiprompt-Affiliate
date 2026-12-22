@extends('layouts.admin-v3')

@section('title', 'Mobile App Dashboard')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-8">
        <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
            <span class="text-4xl">📱</span>
            Mobile App Dashboard
        </h1>
        <p class="text-tr-muted mt-2">
            จัดการแอพมือถือ - Admin ควบคุมได้ 3 อย่างเท่านั้น
        </p>
    </div>

    {{-- Info Banner --}}
    <div class="rounded-xl p-6 mb-8 text-white bg-tr-navy">
        <div class="flex items-start gap-4">
            <div class="text-4xl">💡</div>
            <div>
                <h3 class="text-xl font-bold mb-2">แอพเป็น Standalone</h3>
                <p class="text-white/85">
                    แอพมือถือถูกออกแบบให้เป็นอิสระจากเซิร์ฟเวอร์ การตั้งค่าส่วนใหญ่อยู่ในแอพโดยตรง
                    Admin ควบคุมได้เฉพาะ: <strong>Push Notifications</strong>, <strong>Banner โฆษณา</strong>,
                    และดู <strong>Device Analytics</strong> เท่านั้น
                </p>
            </div>
        </div>
    </div>

    {{-- Stats Overview --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
        {{-- Device Stats Card --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-tr-ink">📊 Device Analytics</h3>
                <a href="{{ route('admin.mobile-app.analytics.index') }}"
                   class="text-tr-info hover:text-tr-info text-sm font-medium">
                    ดูทั้งหมด →
                </a>
            </div>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">เครื่องทั้งหมด</span>
                    <span class="text-2xl font-bold text-tr-ink">
                        {{ number_format($deviceStats['total'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">Active (7 วัน)</span>
                    <span class="text-lg font-semibold text-tr-success">
                        {{ number_format($deviceStats['active'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">วันนี้</span>
                    <span class="text-lg font-semibold text-tr-info">
                        +{{ number_format($deviceStats['today'] ?? 0) }}
                    </span>
                </div>
                <div class="flex gap-4 mt-4 pt-4 border-t border-tr-border">
                    <div class="flex items-center gap-2">
                        <span class="text-xl"></span>
                        <span class="text-sm text-tr-muted">
                            {{ number_format($deviceStats['ios'] ?? 0) }}
                        </span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="text-xl">🤖</span>
                        <span class="text-sm text-tr-muted">
                            {{ number_format($deviceStats['android'] ?? 0) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Push Notification Stats Card --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-tr-ink">📢 Push Notifications</h3>
                <a href="{{ route('admin.mobile-app.push.index') }}"
                   class="text-tr-info hover:text-tr-info text-sm font-medium">
                    ดูทั้งหมด →
                </a>
            </div>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">ส่งทั้งหมด</span>
                    <span class="text-2xl font-bold text-tr-ink">
                        {{ number_format($pushStats['total_sent'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">เดือนนี้</span>
                    <span class="text-lg font-semibold text-tr-gold-ink">
                        {{ number_format($pushStats['this_month'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">Success Rate</span>
                    <span class="text-lg font-semibold text-tr-success">
                        {{ $pushStats['success_rate'] ?? 0 }}%
                    </span>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-tr-border">
                <a href="{{ route('admin.mobile-app.push.create') }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                    <span>➕</span>
                    <span>ส่ง Push ใหม่</span>
                </a>
            </div>
        </div>

        {{-- Banner Stats Card --}}
        <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-semibold text-tr-ink">🖼️ Banner โฆษณา</h3>
                <a href="{{ route('admin.mobile-app.banners.index') }}"
                   class="text-tr-info hover:text-tr-info text-sm font-medium">
                    ดูทั้งหมด →
                </a>
            </div>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">Active</span>
                    <span class="text-2xl font-bold text-tr-ink">
                        {{ number_format($bannerStats['active'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">Total Views</span>
                    <span class="text-lg font-semibold text-tr-info">
                        {{ number_format($bannerStats['total_views'] ?? 0) }}
                    </span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">CTR</span>
                    <span class="text-lg font-semibold text-tr-success">
                        {{ $bannerStats['ctr'] ?? 0 }}%
                    </span>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-tr-border">
                <a href="{{ route('admin.mobile-app.banners.create') }}"
                   class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-warning-fill">
                    <span>➕</span>
                    <span>สร้าง Banner ใหม่</span>
                </a>
            </div>
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
        <h3 class="text-lg font-semibold text-tr-ink mb-4">⚡ Quick Actions</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <a href="{{ route('admin.mobile-app.push.create') }}"
               class="flex items-center gap-4 p-4 rounded-xl hover:bg-tr-raised transition group bg-tr-raised">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                    📢
                </div>
                <div>
                    <h4 class="font-semibold text-tr-ink group-hover:text-tr-gold-ink">
                        ส่ง Push Notification
                    </h4>
                    <p class="text-sm text-tr-muted">
                        ส่งข้อความถึงผู้ใช้แอพ
                    </p>
                </div>
            </a>

            <a href="{{ route('admin.mobile-app.banners.create') }}"
               class="flex items-center gap-4 p-4 rounded-xl hover:bg-tr-warning-soft transition group bg-tr-warning-soft">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                    🖼️
                </div>
                <div>
                    <h4 class="font-semibold text-tr-ink group-hover:text-tr-warning">
                        สร้าง Banner โฆษณา
                    </h4>
                    <p class="text-sm text-tr-muted">
                        เพิ่ม banner ในหน้าช้อปปิ้ง
                    </p>
                </div>
            </a>

            <a href="{{ route('admin.mobile-app.analytics.export') }}"
               class="flex items-center gap-4 p-4 rounded-xl hover:bg-tr-success-soft transition group bg-tr-success-soft">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                    📥
                </div>
                <div>
                    <h4 class="font-semibold text-tr-ink group-hover:text-tr-success">
                        Export Device Data
                    </h4>
                    <p class="text-sm text-tr-muted">
                        ดาวน์โหลดข้อมูลเครื่องเป็น CSV
                    </p>
                </div>
            </a>
        </div>
    </div>

    {{-- Admin Control Info --}}
    <div class="mt-8 rounded-xl p-6 bg-tr-sunken">
        <h3 class="text-lg font-semibold text-tr-ink mb-4">ℹ️ สิ่งที่ Admin ควบคุมได้</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div class="flex items-start gap-3">
                <span class="text-2xl">✅</span>
                <div>
                    <h4 class="font-medium text-tr-ink">Push Notifications</h4>
                    <p class="text-sm text-tr-muted">
                        ส่งข้อความ, โปรโมชั่น, ข่าวสารถึงผู้ใช้
                    </p>
                </div>
            </div>
            <div class="flex items-start gap-3">
                <span class="text-2xl">✅</span>
                <div>
                    <h4 class="font-medium text-tr-ink">Banner โฆษณา</h4>
                    <p class="text-sm text-tr-muted">
                        จัดการ banner ในหน้าช้อปปิ้ง
                    </p>
                </div>
            </div>
            <div class="flex items-start gap-3">
                <span class="text-2xl">✅</span>
                <div>
                    <h4 class="font-medium text-tr-ink">Device Analytics</h4>
                    <p class="text-sm text-tr-muted">
                        ดูสถิติเครื่องที่ลงทะเบียน, DAU, MAU
                    </p>
                </div>
            </div>
        </div>

        <div class="mt-6 pt-6 border-t border-tr-border">
            <h4 class="font-medium text-tr-ink mb-3">❌ สิ่งที่ Admin ควบคุมไม่ได้ (ตั้งค่าในแอพ)</h4>
            <div class="flex flex-wrap gap-2">
                <span class="px-3 py-1 text-tr-muted rounded-full text-sm bg-tr-sunken">
                    Feature Flags
                </span>
                <span class="px-3 py-1 text-tr-muted rounded-full text-sm bg-tr-sunken">
                    Theme/Colors
                </span>
                <span class="px-3 py-1 text-tr-muted rounded-full text-sm bg-tr-sunken">
                    Rank Configuration
                </span>
                <span class="px-3 py-1 text-tr-muted rounded-full text-sm bg-tr-sunken">
                    Network Settings
                </span>
                <span class="px-3 py-1 text-tr-muted rounded-full text-sm bg-tr-sunken">
                    UI Configuration
                </span>
            </div>
        </div>
    </div>
</div>
@endsection
