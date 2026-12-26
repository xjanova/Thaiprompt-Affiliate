{{-- คลังองค์ความรู้แม่หมอ (RAG) — FortuneKnowledgeController@index --}}
@extends('layouts.admin-royal')

@section('title', 'คลังความรู้แม่หมอ')

@section('content')
@php
    // ป้ายหมวดใน model มีอีโมจินำหน้า ตัดออกเฉพาะตอนแสดง (ค่า value ไม่เปลี่ยน)
    $knLabels = array_map(fn ($l) => preg_replace('/^[^\p{L}\p{N}]+/u', '', $l), $categoryLabels);
@endphp
<x-royal.page-header title="คลังความรู้แม่หมอ" icon="fa-book" sub="ความรู้ที่แม่หมอ (AI) ดึงไปทำนายตามหน้าไพ่ (RAG) — แก้ไขแล้วใช้ได้ทันที">
    <a href="{{ route('admin.fortune.knowledge.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มองค์ความรู้</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'หมวดที่มีข้อมูล', 'value' => number_format(count($stats['category_breakdown'])), 'icon' => 'fa-tags'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.knowledge.index')" search="search" placeholder="ค้นหา หัวข้อ/เนื้อหา/ไพ่">
            <select name="category" class="tr-select" aria-label="หมวด">
                <option value="">ทุกหมวด</option>
                @foreach($knLabels as $key => $label)
                    <option value="{{ $key }}" @selected($category === $key)>{{ $label }} ({{ number_format($stats['category_breakdown'][$key] ?? 0) }})</option>
                @endforeach
            </select>
            <select name="active" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="1" @selected($active === '1')>เปิดใช้งาน</option>
                <option value="0" @selected($active === '0')>ปิด</option>
            </select>
        </x-royal.toolbar>

        @if($rows->isEmpty())
            <x-royal.empty title="ยังไม่มีองค์ความรู้" text="กดเพิ่มองค์ความรู้เพื่อเริ่ม หรือรัน seeder" icon="fa-inbox">
                <a href="{{ route('admin.fortune.knowledge.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มองค์ความรู้</a>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>หมวด</th><th>หัวข้อ / เนื้อหา</th><th>ไพ่/หัวเรื่อง</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr>
                                <td data-label="หมวด">
                                    <div class="min-w-0">
                                        <span class="tr-pill">{{ $knLabels[$row->category] ?? $row->category }}</span>
                                        @if($row->severity)
                                            <span class="sub text-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $row->severity }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="หัวข้อ" class="max-w-md">
                                    <div class="min-w-0">
                                        <span class="font-semibold text-tr-ink">{{ $row->title }}</span>
                                        <span class="sub">{{ \Illuminate\Support\Str::limit($row->content, 160) }}</span>
                                    </div>
                                </td>
                                <td data-label="ไพ่/หัวเรื่อง">
                                    <div class="min-w-0">
                                        @if($row->card_name)
                                            @php $c = $cardMap[$row->card_name] ?? null; @endphp
                                            <div class="flex items-center gap-3">
                                                @if($c && $c->image_url)
                                                    <img src="{{ $c->image_url }}" alt="{{ $row->card_name }}" loading="lazy" class="w-9 rounded flex-none">
                                                @else
                                                    <i class="fas fa-clone text-tr-gold-ink" aria-hidden="true"></i>
                                                @endif
                                                <div>
                                                    <span class="font-medium text-tr-ink">{{ $c->name_th ?? $row->card_name }}</span>
                                                    <span class="sub">{{ $row->card_name }}</span>
                                                </div>
                                            </div>
                                        @else
                                            {{ $row->subject ?: '—' }}
                                        @endif
                                    </div>
                                </td>
                                <td data-label="สถานะ">
                                    <form method="POST" action="{{ route('admin.fortune.knowledge.toggle', $row) }}">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm" title="{{ $row->is_active ? 'กดเพื่อปิดใช้งาน' : 'กดเพื่อเปิดใช้งาน' }}">
                                            <i class="fas {{ $row->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i> {{ $row->is_active ? 'เปิด' : 'ปิด' }}
                                        </button>
                                    </form>
                                </td>
                                <td data-label="จัดการ" class="act">
                                    <a href="{{ route('admin.fortune.knowledge.edit', $row) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                    <form method="POST" action="{{ route('admin.fortune.knowledge.destroy', $row) }}" class="inline"
                                          data-confirm="ยืนยันลบองค์ความรู้นี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" aria-label="ลบ" title="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if($rows->hasPages())
        {{ $rows->links('components.royal.pagination') }}
    @endif
</div>
@endsection
