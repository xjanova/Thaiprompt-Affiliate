@extends('layouts.admin-royal')

@section('title', 'RAG Admin Q&A')

@section('content')
@php
    // ป้ายหมวดจากโมเดลอาจมีอีโมจินำหน้า
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $tpNull = $stats['category_breakdown']['__null__'] ?? null;
@endphp
<x-royal.page-header title="RAG Admin Q&A" icon="fa-book" sub="คู่คำถามลูกค้ากับคำตอบแอดมินจาก FB Page Inbox — AI ใช้เรียนสไตล์การตอบเมื่อบริบทคล้ายกัน" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'คู่ Q&A ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-database'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'มี embedding', 'value' => number_format($stats['with_embedding']), 'icon' => 'fa-vector-square'],
        ['label' => 'ถูก retrieve รวม', 'value' => number_format($stats['total_hits']), 'icon' => 'fa-bullseye'],
    ]" />

    <section class="tr-card" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }} }">
        <div class="tr-card-h">
            <i class="fas fa-sliders" aria-hidden="true"></i><h2>ตั้งค่าระบบ RAG</h2>
            <button type="button" class="tr-btn tr-btn-sm ml-auto" @click="open = !open" :aria-expanded="open"><i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i> <span x-text="open ? 'ซ่อน' : 'แก้ไข'">แก้ไข</span></button>
        </div>
        <form action="{{ route('admin.fortune.admin-qa.settings') }}" method="POST" class="tr-card-body space-y-4" x-show="open" x-cloak data-once>
            @csrf
            <div class="grid md:grid-cols-2 gap-4">
                <label class="tr-check-row">
                    <input type="hidden" name="admin_qa_capture_enabled" value="0">
                    <input type="checkbox" name="admin_qa_capture_enabled" value="1" class="tr-check" @checked($settings->admin_qa_capture_enabled ?? true)>
                    <span>เปิดการเก็บข้อมูล (Capture)<small class="block tr-hint">เก็บคู่ Q&amp;A อัตโนมัติเมื่อแอดมินตอบใน FB Page Inbox</small></span>
                </label>
                <label class="tr-check-row">
                    <input type="hidden" name="admin_qa_rag_enabled" value="0">
                    <input type="checkbox" name="admin_qa_rag_enabled" value="1" class="tr-check" @checked($settings->admin_qa_rag_enabled ?? true)>
                    <span>เปิดการใช้งาน (RAG inject)<small class="block tr-hint">AI ใช้ Q&amp;A คล้ายเป็น few-shot ตอนตอบลูกค้า</small></span>
                </label>
                <div>
                    <label class="tr-label" for="qa-th">Threshold (0.0-1.0)</label>
                    <input id="qa-th" type="number" step="0.01" min="0" max="1" name="admin_qa_rag_threshold" value="{{ $settings->admin_qa_rag_threshold ?? 0.78 }}" class="tr-input">
                    <p class="tr-help">cosine similarity ≥ ค่านี้ ถึงจะถูกหยิบมาใช้ (แนะนำ 0.78)</p>
                </div>
                <div>
                    <label class="tr-label" for="qa-topk">Top-K examples</label>
                    <input id="qa-topk" type="number" min="1" max="10" name="admin_qa_rag_top_k" value="{{ $settings->admin_qa_rag_top_k ?? 3 }}" class="tr-input">
                    <p class="tr-help">จำนวนตัวอย่างที่ inject ใน prompt (แนะนำ 3)</p>
                </div>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
        </form>
    </section>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.admin-qa.index')" search="search" placeholder="ค้น Q หรือ A...">
            <select name="category" class="tr-select" aria-label="หมวด">
                <option value="">ทุกหมวด</option>
                @foreach($categoryOptions as $catKey => $catLabel)
                    <option value="{{ $catKey }}" @selected($categoryFilter === $catKey)>{{ $tpClean($catLabel) }} ({{ number_format($stats['category_breakdown'][$catKey] ?? 0) }})</option>
                @endforeach
                <option value="__null__" @selected($categoryFilter === '__null__')>ยังไม่จัดหมวด{{ $tpNull ? ' ('.number_format($tpNull).')' : '' }}</option>
            </select>
            <select name="platform" class="tr-select" aria-label="Platform">
                <option value="">ทุก platform</option>
                @foreach(['facebook' => 'Facebook', 'line' => 'LINE', 'telegram' => 'Telegram', 'manual' => 'Manual'] as $v => $label)
                    <option value="{{ $v }}" @selected($platform === $v)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="active" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="1" @selected($activeFilter === '1')>เปิด</option>
                <option value="0" @selected($activeFilter === '0')>ปิด</option>
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>คำถาม / คำตอบ</th><th>หมวด</th><th>แหล่ง</th><th>Embed</th><th class="num">Hits</th><th>สถานะ</th><th><span class="sr-only">จัดการ</span></th></tr></thead>
                <tbody>
                    @forelse($rows as $qa)
                        <tr>
                            <td data-label="คำถาม / คำตอบ">
                                <span class="block break-words">
                                    <a class="tr-link" href="{{ route('admin.fortune.admin-qa.edit', $qa) }}">{{ \Illuminate\Support\Str::limit($qa->q_text, 120) }}</a>
                                    <span class="sub">{{ \Illuminate\Support\Str::limit($qa->a_text, 150) }}</span>
                                    <span class="sub">#{{ $qa->id }} · Q {{ \Illuminate\Support\Str::length($qa->q_text) }} / A {{ \Illuminate\Support\Str::length($qa->a_text) }} ตัวอักษร</span>
                                </span>
                            </td>
                            <td data-label="หมวด"><span>{{ $qa->category ? $tpClean($qa->categoryLabel()) : 'ไม่ระบุ' }}@if($qa->reading_type)<span class="sub">{{ $qa->reading_type }}</span>@endif</span></td>
                            <td data-label="แหล่ง"><span>{{ $qa->source_platform }}@if($qa->source_user_id)<span class="sub">{{ \Illuminate\Support\Str::limit($qa->source_user_id, 12) }}</span>@endif<span class="sub">{{ $qa->created_at?->format('d/m/Y H:i') }} น.</span></span></td>
                            <td data-label="Embed">
                                @if($qa->q_embedding)
                                    <x-royal.status tone="success" icon="fa-circle-check" :label="count($qa->q_embedding).'d'" />
                                @else
                                    <form action="{{ route('admin.fortune.admin-qa.reembed', $qa) }}" method="POST" data-once>
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ว่าง — re-embed</button>
                                    </form>
                                @endif
                            </td>
                            <td data-label="Hits" class="num">{{ number_format($qa->hit_count) }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$qa->is_active ? 'active' : 'inactive'" :label="$qa->is_active ? 'เปิด' : 'ปิด'" /></td>
                            <td data-label="จัดการ">
                                <span class="flex justify-end gap-2">
                                    <form action="{{ route('admin.fortune.admin-qa.toggle', $qa) }}" method="POST" data-once>
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas {{ $qa->is_active ? 'fa-pause' : 'fa-play' }}" aria-hidden="true"></i> {{ $qa->is_active ? 'ปิด' : 'เปิด' }}</button>
                                    </form>
                                    <form action="{{ route('admin.fortune.admin-qa.destroy', $qa) }}" method="POST" data-once
                                          data-confirm="ลบ Q&amp;A นี้ใช่ไหม?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ Q&amp;A #{{ $qa->id }}"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty icon="fa-book" title="ยังไม่มีข้อมูล" text="แอดมินตอบลูกค้าใน FB Page Inbox แล้วระบบจะเก็บอัตโนมัติ" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div>{{ $rows->links('components.royal.pagination') }}</div>
</div>
@endsection
