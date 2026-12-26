@extends('layouts.admin-royal')

@section('title', 'แก้ไข Admin Q&A #'.$qa->id)

@section('content')
@php
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $embDim = $qa->q_embedding ? count($qa->q_embedding) : 0;
    $tpActive = session()->hasOldInput() ? old('is_active') : $qa->is_active;
@endphp
<x-royal.page-header :title="'แก้ไข Q&A #'.$qa->id" icon="fa-book" :back="route('admin.fortune.admin-qa.index')" />

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <form action="{{ route('admin.fortune.admin-qa.update', $qa) }}" method="POST" class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0" data-once>
        @csrf
        @method('PUT')
        <x-royal.section title="คำถามและคำตอบ" icon="fa-comments">
            <div class="space-y-4">
                <div>
                    <label class="tr-label" for="qa-q">คำถามลูกค้า (Q) <span class="req">*</span></label>
                    <textarea id="qa-q" name="q_text" rows="3" required class="tr-textarea">{{ old('q_text', $qa->q_text) }}</textarea>
                    <p class="tr-help">ถ้าแก้ข้อความนี้ ระบบจะ re-embed ใหม่อัตโนมัติ</p>
                </div>
                <div>
                    <label class="tr-label" for="qa-a">คำตอบแอดมิน (A) <span class="req">*</span></label>
                    <textarea id="qa-a" name="a_text" rows="7" required class="tr-textarea">{{ old('a_text', $qa->a_text) }}</textarea>
                </div>
            </div>
        </x-royal.section>
        <x-royal.section title="การใช้งาน" icon="fa-sliders">
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="qa-cat">หมวด (category)</label>
                    <select id="qa-cat" name="category" class="tr-select">
                        <option value="">ไม่ระบุ (legacy / ทั่วไป)</option>
                        @foreach($categoryOptions as $catKey => $catLabel)
                            <option value="{{ $catKey }}" @selected(old('category', $qa->category) === $catKey)>{{ $tpClean($catLabel) }}</option>
                        @endforeach
                    </select>
                    <p class="tr-help">ระบบจัดให้อัตโนมัติจาก state ตอน capture — แอดมินแก้ได้ถ้าผิด</p>
                </div>
                <div>
                    <label class="tr-label" for="qa-thr">Threshold override</label>
                    <input id="qa-thr" type="number" step="0.01" min="0" max="1" name="similarity_threshold" value="{{ old('similarity_threshold', $qa->similarity_threshold) }}" placeholder="เว้นว่าง = ใช้ค่า global" class="tr-input">
                </div>
                <div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="tr-check-row"><input type="checkbox" name="is_active" value="1" class="tr-check" @checked($tpActive)> เปิดใช้งาน (allow retrieve)</label>
                </div>
            </div>
        </x-royal.section>
        <x-royal.savebar>
            <a href="{{ route('admin.fortune.admin-qa.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
        </x-royal.savebar>
    </form>

    <aside class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="ข้อมูลระเบียน" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>Embedding</dt><dd>{{ $embDim > 0 ? $embDim.'d' : 'ว่าง' }}</dd></div>
                <div><dt>Platform</dt><dd>{{ $qa->source_platform }}</dd></div>
                <div><dt>Customer</dt><dd class="break-all">{{ $qa->source_user_id ?? '-' }}</dd></div>
                @if($qa->page_id)<div><dt>Page ID</dt><dd class="break-all">{{ $qa->page_id }}</dd></div>@endif
                @if($qa->reading_id)<div><dt>Reading</dt><dd>#{{ $qa->reading_id }} ({{ $qa->reading_type ?? '?' }})</dd></div>@endif
                <div><dt>Hits</dt><dd class="tr-num">{{ $qa->hit_count }}</dd></div>
                <div><dt>Last hit</dt><dd>{{ $qa->last_hit_at?->diffForHumans() ?? 'never' }}</dd></div>
                <div><dt>Created</dt><dd class="tr-num">{{ $qa->created_at?->format('d/m/Y H:i') }} น.</dd></div>
            </dl>
        </x-royal.card>

        @if(! empty($qa->context_json['prev_turns']))
            <section class="tr-card" x-data="{ open: false }">
                <div class="tr-card-h">
                    <i class="fas fa-clock-rotate-left" aria-hidden="true"></i><h2>บริบทย้อนหลัง ({{ count($qa->context_json['prev_turns']) }} turn)</h2>
                    <button type="button" class="tr-btn tr-btn-sm ml-auto" @click="open = !open" :aria-expanded="open" aria-label="แสดง/ซ่อนบริบทย้อนหลัง"><i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i></button>
                </div>
                <div class="tr-card-body space-y-2" x-show="open" x-cloak>
                    @foreach($qa->context_json['prev_turns'] as $turn)
                        <p class="break-words"><b>{{ $turn['role'] ?? '?' }}:</b> {{ $turn['content'] ?? '' }}</p>
                    @endforeach
                </div>
            </section>
        @endif

        <x-royal.card title="เครื่องมือ" icon="fa-screwdriver-wrench">
            <div class="space-y-2">
                <form action="{{ route('admin.fortune.admin-qa.reembed', $qa) }}" method="POST" data-once>
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> Re-embed ใหม่</button>
                </form>
                <form action="{{ route('admin.fortune.admin-qa.destroy', $qa) }}" method="POST" data-once
                      data-confirm="ยืนยันลบระเบียนนี้? การลบไม่สามารถกู้คืนได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-block tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบระเบียน</button>
                </form>
            </div>
        </x-royal.card>
    </aside>
</div>
@endsection
