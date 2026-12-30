@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'Lazada Hub')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — แดชบอร์ดภาพรวม (ธีม V4 "นวลทองคำ")
     สรุปการเชื่อมต่อ + สินค้า (affiliate/ขายเอง) + ออเดอร์ + ค่าคอม
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="ศูนย์เชื่อมต่อ Lazada" icon="fa-bag-shopping" sub="จัดการการเชื่อมต่อ · สินค้า · ราคา/กำไร · ออเดอร์ · ค่าคอมมิชชั่น แบบครบวงจร">
        <a href="{{ route('admin.lazada-hub.connections.create') }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plug" aria-hidden="true"></i>
            <span>เพิ่มการเชื่อมต่อ</span>
        </a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    @if($dealsSilentSince)
        <x-royal.alert tone="danger" title="Flash Deals หน้าแรกไม่มีของใหม่มา {{ (int) abs($dealsSilentSince->diffInDays(now())) }} วันแล้ว">
            <a class="underline font-semibold" href="{{ route('admin.lazada-hub.flash-deals.index') }}">ดูสาเหตุและวิธีแก้</a>
        </x-royal.alert>
    @endif

    {{-- ── สถานะการเชื่อมต่อ ── --}}
    @if($stats['connections_total'] === 0)
        <div class="tr-card ![border-left:4px_solid_var(--tr-warning)] p-5">
            <div class="font-bold text-tr-ink mb-[6px]"><i class="fas fa-triangle-exclamation [color:var(--tr-warning)]"></i> ยังไม่ได้เชื่อมต่อ Lazada</div>
            <p class="text-tr-muted [margin:0_0_10px] text-[.86rem] [line-height:1.7]">
                Lazada มี 2 โปรแกรมแยกกัน — เลือกเชื่อมต่อได้ทั้งคู่ ได้อันไหนมาก่อนกรอกอันนั้น:
            </p>
            <ul class="[margin:0_0_12px] pl-[20px] text-tr-muted text-[.84rem] [line-height:1.8]">
                <li><b>Seller (Open Platform)</b> — ดึงสินค้า/ราคา/สต็อก/ออเดอร์ของร้านตัวเอง (เหมาะกับโหมด <b>ขายเองบวกกำไร</b>)</li>
                <li><b>Affiliate (Involve Asia)</b> — สร้างลิงก์ได้ค่าคอม ~6.5% (เหมาะกับโหมด <b>affiliate</b>)</li>
            </ul>
            <p class="text-tr-muted m-0 text-[.8rem]">* ระหว่างที่ยังไม่มี API ใช้ <a class="[color:var(--deep1)]" href="{{ route('admin.ecommerce.lazada-import.form') }}">นำเข้าด้วยการวางลิงก์ (scrape)</a> ไปก่อนได้</p>
        </div>
    @else
        <div class="tr-card flex !flex-wrap !items-center !gap-[16px] p-5">
            <div class="flex items-center gap-[8px] text-[.88rem] text-tr-ink">
                <i class="fas fa-plug [color:var(--deep1)]"></i>
                <b>{{ $stats['connections_active'] }}</b>/{{ $stats['connections_total'] }} การเชื่อมต่อพร้อมใช้งาน
            </div>
            <span class="tr-pill ![color:var(--tr-surface)] !text-xs" style="background:{{ $stats['has_seller'] ? 'var(--tr-success)' : 'var(--ink2)' }};">Seller <i class="fas {{ $stats['has_seller'] ? 'fa-check' : 'fa-minus' }}" aria-hidden="true"></i></span>
            <span class="tr-pill ![color:var(--tr-surface)] !text-xs" style="background:{{ $stats['has_affiliate'] ? 'var(--tr-success)' : 'var(--ink2)' }};">Affiliate <i class="fas {{ $stats['has_affiliate'] ? 'fa-check' : 'fa-minus' }}" aria-hidden="true"></i></span>
            <a href="{{ route('admin.lazada-hub.connections.index') }}" class="tr-btn tr-btn-sm ![margin-left:auto]">
                <i class="fas fa-gear"></i> <span>จัดการการเชื่อมต่อ</span>
            </a>
        </div>
    @endif

    <x-royal.stats :items="[
        ['label' => 'สินค้าทั้งหมด', 'value' => number_format($stats['products_total']), 'icon' => 'fa-box', 'note' => 'เผยแพร่ขึ้นร้าน '.number_format($stats['products_published'])],
        ['label' => 'โหมด Affiliate', 'value' => number_format($stats['products_affiliate']), 'icon' => 'fa-link', 'tone' => 'info', 'note' => 'ขายเอง '.number_format($stats['products_resell'])],
        ['label' => 'ออเดอร์', 'value' => number_format($stats['orders_total']), 'icon' => 'fa-cart-shopping', 'tone' => 'warning', 'note' => 'รอคำนวณค่าคอม '.number_format($stats['orders_pending'])],
        ['label' => 'ค่าคอมรออนุมัติ (฿)', 'value' => number_format((float) $stats['commission_pending'], 2), 'icon' => 'fa-coins', 'tone' => 'warning'],
        ['label' => 'ค่าคอมจ่ายแล้ว (฿)', 'value' => number_format((float) $stats['commission_paid'], 2), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    {{-- ── ทางลัด ── --}}
    <div>
        <div class="text-tr-muted text-xs font-bold [text-transform:uppercase] [letter-spacing:.06em] mb-[10px]">ทางลัด</div>
        <div class="grid [grid-template-columns:repeat(auto-fill,minmax(220px,1fr))] gap-[12px]">
            @php
                $tiles = [
                    ['label' => 'การเชื่อมต่อ', 'desc' => 'กรอก/ทดสอบ API', 'icon' => 'fa-plug', 'route' => route('admin.lazada-hub.connections.index'), 'ready' => true],
                    ['label' => 'นำเข้าสินค้า (วางลิงก์)', 'desc' => 'scrape PDP → ร้านเรา', 'icon' => 'fa-cloud-download-alt', 'route' => route('admin.ecommerce.lazada-import.form'), 'ready' => true],
                    ['label' => 'แคตตาล็อก + ราคา/กำไร', 'desc' => 'ต้นทุน·markup·ราคาเรา', 'icon' => 'fa-layer-group', 'route' => route('admin.lazada-hub.catalog.index'), 'ready' => true],
                    ['label' => 'ค่าคอมมิชชั่น → สายงาน', 'desc' => 'เร็วๆ นี้ (Phase 4)', 'icon' => 'fa-coins', 'route' => null, 'ready' => false],
                ];
            @endphp
            @foreach($tiles as $t)
                @if($t['ready'])
                    <a href="{{ $t['route'] }}" class="tr-card !no-underline flex !items-center !gap-[12px] ![transition:.15s] p-5">
                        <i class="fas {{ $t['icon'] }} [color:var(--deep1)] text-[1.3rem] w-[28px] text-center"></i>
                        <div>
                            <div class="font-bold text-tr-ink text-[.9rem]">{{ $t['label'] }}</div>
                            <div class="text-tr-muted text-xs">{{ $t['desc'] }}</div>
                        </div>
                    </a>
                @else
                    <div class="tr-card flex !items-center !gap-[12px] ![opacity:.55] p-5">
                        <i class="fas {{ $t['icon'] }} text-tr-muted text-[1.3rem] w-[28px] text-center"></i>
                        <div>
                            <div class="font-bold text-tr-ink text-[.9rem]">{{ $t['label'] }}</div>
                            <div class="text-tr-muted text-xs">{{ $t['desc'] }}</div>
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    </div>
</div>
@endsection
