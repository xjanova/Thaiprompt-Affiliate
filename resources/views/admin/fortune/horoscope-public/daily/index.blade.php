{{-- ดวงรายวัน 7+1 วันเกิด — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'ดวงรายวันตามวันเกิด')

@section('content')
@php
    // วันนี้ครบหรือยัง — ตัวเลขที่ต้องมองทุกเช้า
    $rows = collect($predictions->items());
    $todayComplete = $readyToday >= $expectedToday;
@endphp
<x-royal.page-header title="ดวงรายวันตามวันเกิด" icon="fa-calendar-day" sub="ระบบสร้างให้ทุกวัน 00:01 น. และตรวจซ้ำ 00:20 กับ 06:00" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ดวงวันนี้', 'value' => $readyToday.'/'.$expectedToday, 'icon' => $todayComplete ? 'fa-circle-check' : 'fa-triangle-exclamation', 'tone' => $todayComplete ? 'success' : 'warning'],
        ['label' => 'ทั้งหมดในระบบ', 'value' => number_format($predictions->total()), 'icon' => 'fa-layer-group'],
        ['label' => 'สร้างแล้ว (หน้านี้)', 'value' => number_format($rows->where('status', 'generated')->count()), 'icon' => 'fa-circle-check'],
        ['label' => 'ยอดวิว (หน้านี้)', 'value' => number_format($rows->sum('view_count')), 'icon' => 'fa-eye'],
    ]" />

    <x-royal.card title="สร้างดวงรายวันด้วยมือ" icon="fa-robot">
        <form action="{{ route('admin.fortune.horoscope-public.daily.generate') }}" method="POST" class="flex flex-wrap items-end gap-3"
              data-once data-confirm="สั่งสร้างดวงรายวันของวันที่เลือก? (ใบที่มีอยู่แล้วจะถูกข้าม)">
            @csrf
            <div>
                <label class="tr-label" for="f-date">วันที่</label>
                <input id="f-date" type="date" name="target_date" value="{{ today()->format('Y-m-d') }}" class="tr-input">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> สร้างดวงรายวัน</button>
            <p class="tr-hint flex-1 min-w-0" style="min-width:240px;">ใช้เมื่อรอบอัตโนมัติล้ม — ใบที่มีอยู่แล้วจะถูกข้าม ไม่ยิง AI ซ้ำ (ถ้าอยากให้สร้างใหม่จริง ให้ลบใบนั้นก่อน)</p>
        </form>
    </x-royal.card>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.horoscope-public.daily.index')">
            <input type="date" name="date" value="{{ request('date') }}" class="tr-input" aria-label="วันที่" title="วันที่">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach(['generated' => 'สร้างแล้ว', 'generating' => 'กำลังสร้าง', 'pending' => 'รอดำเนินการ', 'failed' => 'ล้มเหลว'] as $v => $l)
                    <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>วันที่</th><th>วันเกิด</th><th class="num">คะแนนรวม</th><th class="num">เข้าชม</th><th>AI</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($predictions as $pred)
                        <tr>
                            <td data-label="วันที่" class="whitespace-nowrap">{{ \Carbon\Carbon::parse($pred->target_date)->format('d/m/Y') }}</td>
                            {{-- birth_day 7 = พุธกลางคืน --}}
                            <td data-label="วันเกิด">วัน{{ \App\Services\Fortune\DailyArticleMirror::dayName((int) $pred->birth_day) }}</td>
                            <td data-label="คะแนนรวม" class="num">{{ $pred->overall_score ?? '—' }}/5</td>
                            <td data-label="เข้าชม" class="num">{{ number_format($pred->view_count) }}</td>
                            <td data-label="AI">{{ $pred->ai_provider_used ?? '—' }}</td>
                            <td data-label="สถานะ">
                                @if($pred->status === 'generated')
                                    <x-royal.status tone="success" icon="fa-circle-check" label="สร้างแล้ว" />
                                @elseif(in_array($pred->status, ['pending', 'generating'], true))
                                    <x-royal.status tone="warning" icon="fa-clock" :label="$pred->status === 'generating' ? 'กำลังสร้าง' : 'รอ'" />
                                @else
                                    <x-royal.status value="failed" label="ล้มเหลว" />
                                @endif
                            </td>
                            <td class="act">
                                <form action="{{ route('admin.fortune.horoscope-public.daily.destroy', $pred) }}" method="POST" class="inline"
                                      data-confirm="ลบดวงใบนี้? รอบถัดไปจะสร้างใหม่ให้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบรายการ" aria-label="ลบรายการ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ยังไม่มีดวงรายวันตามเงื่อนไขที่กรอง" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $predictions->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
