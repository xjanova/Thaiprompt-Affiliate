@extends('layouts.admin-v4')

@section('title', 'จัดการ SEO')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: จัดการ SEO (ธีม V4 "นวลทองคำ")
     ── รายการ Meta Tags ต่อหน้า + สถิติสรุป + ทางลัดไปตั้งค่า/วิเคราะห์
     ════════════════════════════════════════════════════════════ --}}
<div class="flex flex-col gap-4">

    <x-royal.page-header title="จัดการ SEO" icon="fa-magnifying-glass-chart" sub="ตั้งค่า Meta Tags, Open Graph, Twitter Card, Structured Data และ robots ของแต่ละหน้า — รองรับ Google AI Overviews / Gemini">
        <a href="{{ route('admin.seo.analysis') }}" class="tr-btn"><i class="fas fa-chart-pie" aria-hidden="true"></i> วิเคราะห์</a>
        <a href="{{ route('admin.seo.settings') }}" class="tr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> ตั้งค่าทั่วเว็บ</a>
        <a href="{{ route('admin.seo.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม SEO Meta</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'หน้าที่ตั้งค่าไว้ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'อนุญาตให้ index', 'value' => number_format($stats['indexed']), 'icon' => 'fa-eye', 'tone' => 'success'],
        ['label' => 'ซ่อนจาก search (noindex)', 'value' => number_format($stats['noindex']), 'icon' => 'fa-eye-slash', 'tone' => 'warning'],
        ['label' => 'มี Structured Data (JSON-LD)', 'value' => number_format($stats['with_structured']), 'icon' => 'fa-diagram-project', 'tone' => 'info'],
    ]" />

    {{-- ── ตารางรายการ SEO Meta ── --}}
    <div class="tr-card p-0 overflow-hidden">
        <div class="py-4 px-4 flex items-center justify-between gap-3 flex-wrap">
            <div class="flex items-center gap-2 text-sm font-bold">
                <i class="fas fa-table-list text-tr-gold-ink"></i> รายการ Meta Tags ต่อหน้า
            </div>
            <span class="text-tr-muted text-xs">ทั้งหมด {{ number_format($stats['total']) }} รายการ</span>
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
                            <td data-label="ภาษา"><span class="tr-pill uppercase">{{ $seo->language }}</span></td>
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
                                    <a href="{{ route('admin.seo.edit', $seo) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen"></i></a>
                                    <form action="{{ route('admin.seo.destroy', $seo) }}" method="POST"
                                          data-confirm="ยืนยันการลบ SEO Meta ของหน้า {{ $seo->page_type }} ({{ $seo->language }})?" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm text-tr-danger" title="ลบ" aria-label="ลบ"><i class="fas fa-trash-can"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="full">
                                <x-royal.empty title="ยังไม่มีข้อมูล SEO Meta">
                                    <a href="{{ route('admin.seo.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่ม SEO Meta แรก</a>
                                </x-royal.empty>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($seoMetas->hasPages())
            <div class="border-t border-tr-line py-3.5 px-4">
                {{ $seoMetas->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
