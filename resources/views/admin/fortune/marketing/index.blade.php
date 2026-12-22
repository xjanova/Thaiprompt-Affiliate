@extends('layouts.admin-royal')

@section('title', 'การตลาดดูดวงอัตโนมัติ')

@section('content')
{{-- แคมเปญการตลาดอัตโนมัติ — โต๊ะจัดการ: เลือกแคมเปญทางซ้าย คำสั่ง (ส่ง/หยุด/แก้/ลบ) ในแผงขวา --}}
@php
    $tpStatus = [
        'draft' => ['แบบร่าง', 'neutral', 'fa-pen-ruler'],
        'scheduled' => ['ตั้งเวลา', 'warning', 'fa-clock'],
        'sending' => ['กำลังส่ง', 'info', 'fa-paper-plane'],
        'completed' => ['ส่งเสร็จ', 'success', 'fa-circle-check'],
        'paused' => ['หยุดชั่วคราว', 'neutral', 'fa-pause'],
        'cancelled' => ['ยกเลิก', 'danger', 'fa-xmark'],
    ];
    $tpSchedule = ['once' => 'ส่งครั้งเดียว', 'daily' => 'ทุกวัน', 'weekly' => 'ทุกสัปดาห์'];
@endphp
<x-royal.page-header title="การตลาดดูดวงอัตโนมัติ" icon="fa-bullhorn" sub="ตั้งแคมเปญ AI สร้างข้อความ + ส่งหาผู้ใช้เก่าอัตโนมัติตามเวลา">
    <a href="{{ route('admin.fortune.marketing.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแคมเปญใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'แคมเปญทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'กำลังทำงาน', 'value' => number_format($stats['active']), 'icon' => 'fa-clock', 'tone' => 'warning'],
        ['label' => 'ส่งเสร็จแล้ว', 'value' => number_format($stats['completed']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ส่งทั้งหมด', 'value' => number_format($stats['total_sent']), 'unit' => 'ข้อความ', 'icon' => 'fa-paper-plane'],
        ['label' => 'แบบร่าง', 'value' => number_format($stats['draft']), 'icon' => 'fa-pen-ruler'],
    ]" />

    <x-royal.desk :ids="$campaigns->pluck('id')" title="จัดการแคมเปญ" icon="fa-bullhorn">
        <section class="tr-card">
            <x-royal.toolbar :action="route('admin.fortune.marketing.index')" search="search" placeholder="ค้นหาชื่อแคมเปญ หรือหัวข้อ...">
                <select name="status" class="tr-select" aria-label="สถานะ">
                    <option value="">ทุกสถานะ</option>
                    @foreach(['draft' => 'แบบร่าง', 'scheduled' => 'ตั้งเวลาแล้ว', 'sending' => 'กำลังส่ง', 'completed' => 'ส่งเสร็จ', 'paused' => 'หยุดชั่วคราว'] as $v => $label)
                        <option value="{{ $v }}" @selected(request('status') === $v)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แคมเปญ</th><th>เป้าหมาย</th><th>ตารางส่ง</th><th>สถานะ</th><th class="num">ส่งแล้ว</th></tr></thead>
                    <tbody>
                        @forelse($campaigns as $campaign)
                            @php [$sLabel, $sTone, $sIcon] = $tpStatus[$campaign->status] ?? [$campaign->status, 'neutral', 'fa-circle']; @endphp
                            <tr data-row="{{ $campaign->id }}">
                                <td data-label="แคมเปญ"><span><button type="button" class="tr-rowlink text-left" data-open="{{ $campaign->id }}">{{ $campaign->name }}</button>@if($campaign->topic)<span class="sub">หัวข้อ: {{ $campaign->topic }}</span>@endif</span></td>
                                <td data-label="เป้าหมาย"><span>{{ $campaign->target_label }}<span class="sub">{{ $campaign->target_platform === 'all' ? 'ทุก Platform' : strtoupper($campaign->target_platform) }}</span></span></td>
                                <td data-label="ตารางส่ง"><span>{{ $tpSchedule[$campaign->schedule_type] ?? $campaign->schedule_type }}@if($campaign->scheduled_at)<span class="sub">{{ $campaign->scheduled_at->format('d/m/Y H:i') }} น.</span>@endif</span></td>
                                <td data-label="สถานะ"><span><x-royal.status :tone="$sTone" :icon="$sIcon" :label="$sLabel" />@if($campaign->last_error)<span class="sub text-tr-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> มีข้อผิดพลาด</span>@endif</span></td>
                                <td data-label="ส่งแล้ว" class="num"><span>{{ number_format($campaign->sent_count) }}@if($campaign->failed_count > 0)<span class="sub text-tr-danger">ล้มเหลว {{ number_format($campaign->failed_count) }}</span>@endif</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="full"><x-royal.empty icon="fa-bullhorn" title="ยังไม่มีแคมเปญการตลาด" text="กด “สร้างแคมเปญใหม่” เพื่อเริ่มต้น" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $campaigns->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($campaigns as $campaign)
                <div data-detail="{{ $campaign->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <b class="block break-words">{{ $campaign->name }}</b>
                        @if($campaign->last_error)
                            <x-royal.alert tone="danger" title="ข้อผิดพลาดล่าสุด">{{ $campaign->last_error }}</x-royal.alert>
                        @endif
                        <dl class="tr-dl">
                            <div><dt>ข้อความ</dt><dd>{{ $campaign->use_ai_generate ? 'AI สร้างข้อความ' : 'กำหนดเอง' }}</dd></div>
                            <div><dt>เป้าหมาย</dt><dd>{{ $campaign->target_label }}@if($campaign->target_limit) · สูงสุด {{ $campaign->target_limit }} คน @endif</dd></div>
                            @if($campaign->next_run_at)<div><dt>ส่งครั้งถัดไป</dt><dd>{{ $campaign->next_run_at->diffForHumans() }}</dd></div>@endif
                            @if($campaign->last_run_at)<div><dt>ส่งล่าสุด</dt><dd>{{ $campaign->last_run_at->diffForHumans() }}</dd></div>@endif
                        </dl>
                        @if($campaign->getMessageToSend())
                            <div>
                                <span class="tr-hint">ข้อความที่จะส่ง</span>
                                <p class="break-words" style="white-space:pre-wrap;">{{ $campaign->getMessageToSend() }}</p>
                            </div>
                        @endif
                        <div class="space-y-2">
                            @if($campaign->use_ai_generate)
                                <form action="{{ route('admin.fortune.marketing.generate-message', $campaign) }}" method="POST" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-robot" aria-hidden="true"></i> AI สร้างข้อความใหม่</button>
                                </form>
                            @endif
                            @if($campaign->status === 'scheduled')
                                <form action="{{ route('admin.fortune.marketing.pause', $campaign) }}" method="POST" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-pause" aria-hidden="true"></i> หยุดชั่วคราว</button>
                                </form>
                            @endif
                            <form action="{{ route('admin.fortune.marketing.destroy', $campaign) }}" method="POST" data-once
                                  data-confirm="ยืนยันลบแคมเปญ “{{ $campaign->name }}”?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-block tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                            </form>
                        </div>
                    </div>
                    <div class="tr-desk-f">
                        <a href="{{ route('admin.fortune.marketing.edit', $campaign) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                        @if(in_array($campaign->status, ['draft', 'paused']))
                            <form action="{{ route('admin.fortune.marketing.activate', $campaign) }}" method="POST" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-play" aria-hidden="true"></i> เปิดใช้งาน</button>
                            </form>
                        @endif
                        @if($campaign->status === 'scheduled')
                            <form action="{{ route('admin.fortune.marketing.send-now', $campaign) }}" method="POST" data-once
                                  data-confirm="ยืนยันส่งแคมเปญ “{{ $campaign->name }}” ทันที?" data-confirm-ok="ส่งทันที">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งทันที</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>
@endsection
