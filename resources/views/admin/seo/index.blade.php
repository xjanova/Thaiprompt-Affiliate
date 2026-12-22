@extends('layouts.admin-v4')

@section('title', 'จัดการ SEO')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: จัดการ SEO (ธีม V4 "นวลทองคำ")
     ── รายการ Meta Tags ต่อหน้า + สถิติสรุป + ทางลัดไปตั้งค่า/วิเคราะห์
     ════════════════════════════════════════════════════════════ --}}
<div style="display:flex; flex-direction:column; gap:18px;">

    {{-- ── Header: eyebrow + h1 + ปุ่มการทำงาน ── --}}
    <div style="display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px;">
        <div>
            <div class="tp-muted" style="font-size:.72rem; letter-spacing:.08em; text-transform:uppercase; margin-bottom:4px;">
                หลังบ้าน · การตลาด · SEO
            </div>
            <h1 class="tp-num" style="font-size:clamp(22px,4vw,28px); font-weight:800; color:var(--ink); margin:0; display:flex; align-items:center; gap:10px;">
                <i class="fas fa-magnifying-glass-chart" style="color:var(--accent1);"></i> จัดการ SEO
            </h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:13px; max-width:640px; line-height:1.55;">
                ตั้งค่า Meta Tags, Open Graph, Twitter Card, Structured Data และ robots ของแต่ละหน้า —
                รองรับ Google AI Overviews / Gemini
            </p>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:10px;">
            <a href="{{ route('admin.seo.analysis') }}" class="tp-btn">
                <i class="fas fa-chart-pie"></i> วิเคราะห์
            </a>
            <a href="{{ route('admin.seo.settings') }}" class="tp-btn">
                <i class="fas fa-sliders"></i> ตั้งค่าทั่วเว็บ
            </a>
            <a href="{{ route('admin.seo.create') }}" class="tp-btn tp-btn-primary">
                <i class="fas fa-plus"></i> เพิ่ม SEO Meta
            </a>
        </div>
    </div>

    {{-- ── KPI สรุป ── --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:16px;">
        {{-- ทั้งหมด --}}
        <div class="tp-card" style="display:flex; align-items:center; gap:14px;">
            <div class="tp-tile" style="width:46px; height:46px; border-radius:14px; font-size:19px; flex:0 0 auto;">
                <i class="fas fa-layer-group"></i>
            </div>
            <div>
                <div class="tp-num" style="font-size:26px; font-weight:800; line-height:1;">{{ number_format($stats['total']) }}</div>
                <div class="tp-muted" style="font-size:12px; margin-top:3px;">หน้าที่ตั้งค่าไว้ทั้งหมด</div>
            </div>
        </div>
        {{-- Indexed --}}
        <div class="tp-card" style="display:flex; align-items:center; gap:14px;">
            <div style="width:46px; height:46px; border-radius:14px; font-size:19px; flex:0 0 auto; display:flex; align-items:center; justify-content:center; color:#fff; background:var(--tr-success-fill); box-shadow:var(--raise);">
                <i class="fas fa-eye"></i>
            </div>
            <div>
                <div class="tp-num" style="font-size:26px; font-weight:800; line-height:1;">{{ number_format($stats['indexed']) }}</div>
                <div class="tp-muted" style="font-size:12px; margin-top:3px;">อนุญาตให้ index</div>
            </div>
        </div>
        {{-- Noindex --}}
        <div class="tp-card" style="display:flex; align-items:center; gap:14px;">
            <div style="width:46px; height:46px; border-radius:14px; font-size:19px; flex:0 0 auto; display:flex; align-items:center; justify-content:center; color:#fff; background:var(--tr-warning-fill); box-shadow:var(--raise);">
                <i class="fas fa-eye-slash"></i>
            </div>
            <div>
                <div class="tp-num" style="font-size:26px; font-weight:800; line-height:1;">{{ number_format($stats['noindex']) }}</div>
                <div class="tp-muted" style="font-size:12px; margin-top:3px;">ซ่อนจาก search (noindex)</div>
            </div>
        </div>
        {{-- Structured Data --}}
        <div class="tp-card" style="display:flex; align-items:center; gap:14px;">
            <div style="width:46px; height:46px; border-radius:14px; font-size:19px; flex:0 0 auto; display:flex; align-items:center; justify-content:center; color:#fff; background:var(--tr-info-fill); box-shadow:var(--raise);">
                <i class="fas fa-diagram-project"></i>
            </div>
            <div>
                <div class="tp-num" style="font-size:26px; font-weight:800; line-height:1;">{{ number_format($stats['with_structured']) }}</div>
                <div class="tp-muted" style="font-size:12px; margin-top:3px;">มี Structured Data (JSON-LD)</div>
            </div>
        </div>
    </div>

    {{-- ── ตารางรายการ SEO Meta ── --}}
    <div class="tp-card" style="padding:0; overflow:hidden;">
        <div style="padding:16px 18px; box-shadow:var(--inset-sm); display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap;">
            <div class="tp-section-h" style="display:flex; align-items:center; gap:9px; font-size:14px; font-weight:700;">
                <i class="fas fa-table-list" style="color:var(--accent1);"></i> รายการ Meta Tags ต่อหน้า
            </div>
            <span class="tp-muted" style="font-size:12px;">ทั้งหมด {{ number_format($stats['total']) }} รายการ</span>
        </div>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ประเภทหน้า</th>
                        <th>ภาษา</th>
                        <th>Meta Title</th>
                        <th>Robots</th>
                        <th class="text-center">JSON-LD</th>
                        <th class="num">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($seoMetas as $seo)
                        <tr>
                            <td data-label="ประเภทหน้า"><strong>{{ $seo->page_type }}</strong></td>
                            <td data-label="ภาษา"><span class="tp-pill tp-pill-soft" style="text-transform:uppercase;">{{ $seo->language }}</span></td>
                            <td data-label="Meta Title">{{ Str::limit($seo->meta_title, 64) ?: '—' }}</td>
                            <td data-label="Robots"><span class="{{ $seo->index ? 'text-tr-success' : 'text-tr-danger' }}">{{ $seo->robots }}</span></td>
                            <td data-label="JSON-LD" class="text-center">
                                @if(filled($seo->structured_data))
                                    <i class="fas fa-circle-check text-tr-success" title="มี Structured Data"></i>
                                @else
                                    <i class="fas fa-minus text-tr-muted" title="ยังไม่มี"></i>
                                @endif
                            </td>
                            <td data-label="จัดการ" class="num">
                                <div class="inline-flex gap-2">
                                    <a href="{{ route('admin.seo.edit', $seo) }}" class="tp-icon-btn" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen"></i></a>
                                    <form action="{{ route('admin.seo.destroy', $seo) }}" method="POST"
                                          data-confirm="ยืนยันการลบ SEO Meta ของหน้า {{ $seo->page_type }} ({{ $seo->language }})?" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tp-icon-btn text-tr-danger" title="ลบ" aria-label="ลบ"><i class="fas fa-trash-can"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="full">
                                <x-royal.empty title="ยังไม่มีข้อมูล SEO Meta">
                                    <a href="{{ route('admin.seo.create') }}" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> เพิ่ม SEO Meta แรก</a>
                                </x-royal.empty>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($seoMetas->hasPages())
            <div style="padding:14px 18px; box-shadow:var(--inset-sm);">
                {{ $seoMetas->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
