@extends('layouts.admin-royal')

@section('title', 'Analytics ระบบ Ticket')

@section('content')
{{--
    Analytics ระบบ Ticket
    กราฟใช้แถบ CSS ล้วน ไม่พึ่ง Chart.js — คงตัวกรองช่วงวันที่และข้อมูลเดิม 100%
--}}
@php
    $totalTickets = (int) ($analytics['total_tickets'] ?? 0);
    $divisor = $totalTickets > 0 ? $totalTickets : 1;

    $statusColors = [
        'open' => '#5689b8', 'in_progress' => '#e0a52e', 'waiting_customer' => '#b79ae8',
        'resolved' => '#5aa07e', 'closed' => '#9a8f7c',
    ];
    $statusLabels = [
        'open' => 'เปิด', 'in_progress' => 'กำลังดำเนินการ', 'waiting_customer' => 'รอลูกค้า',
        'resolved' => 'แก้ไขแล้ว', 'closed' => 'ปิด',
    ];
    $priorityColors = ['critical' => '#d9534f', 'high' => '#d6824a', 'medium' => '#e0a52e', 'low' => '#5689b8'];
    $priorityLabels = ['critical' => 'วิกฤต', 'high' => 'สูง', 'medium' => 'ปานกลาง', 'low' => 'ต่ำ'];

    $slaCompliance = (float) ($analytics['sla_compliance'] ?? 100);
    $topAgents = $analytics['top_agents'] ?? [];
    $maxResolved = ($topAgents[0]->resolved_count ?? 0) ?: 1;
@endphp

<div class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="Analytics ระบบ Ticket" icon="fa-chart-line" :sub="'ช่วง '.$dateFrom->format('d/m/Y').' – '.$dateTo->format('d/m/Y')" />

    <x-royal.stats :items="[
        ['label' => 'Ticket ทั้งหมด', 'value' => number_format($totalTickets), 'icon' => 'fa-layer-group'],
        ['label' => 'เวลาตอบกลับเฉลี่ย', 'value' => number_format($analytics['avg_response_time'] ?? 0).' นาที', 'icon' => 'fa-hourglass-start', 'tone' => 'info'],
        ['label' => 'เวลาปิดงานเฉลี่ย', 'value' => number_format($analytics['avg_resolution_time'] ?? 0).' นาที', 'icon' => 'fa-hourglass-end', 'tone' => 'success'],
        ['label' => 'ทำได้ตาม SLA', 'value' => number_format($slaCompliance).'%', 'icon' => 'fa-shield-halved', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'analytics'])
        <x-royal.toolbar :action="route('admin.tickets.analytics')">
            <input type="date" name="date_from" value="{{ request('date_from', $dateFrom->format('Y-m-d')) }}" class="tr-input" aria-label="วันที่เริ่มต้น" title="วันที่เริ่มต้น">
            <input type="date" name="date_to" value="{{ request('date_to', $dateTo->format('Y-m-d')) }}" class="tr-input" aria-label="วันที่สิ้นสุด" title="วันที่สิ้นสุด">
        </x-royal.toolbar>
    </section>

    {{-- ===== สัดส่วนตามสถานะ / ความสำคัญ ===== --}}
    <div class="grid lg:grid-cols-2 gap-4 md:gap-5">

        {{-- ตามสถานะ --}}
        <div class="tr-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:16px;"><i class="fas fa-chart-pie"></i> แยกตามสถานะ</div>
            @if(!empty($analytics['tickets_by_status']) && $analytics['tickets_by_status']->isNotEmpty())
                <div style="display:flex; flex-direction:column; gap:13px;">
                    @foreach($analytics['tickets_by_status'] as $status => $count)
                        @php
                            $color = $statusColors[$status] ?? '#9a8f7c';
                            $pct = round(($count / $divisor) * 100);
                        @endphp
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:6px;">
                                <span style="font-size:13px; font-weight:600; color:var(--ink);">{{ $statusLabels[$status] ?? $status }}</span>
                                <span style="font-size:12.5px; color:var(--ink2);">
                                    <strong style="color:var(--ink);">{{ number_format($count) }}</strong> ({{ $pct }}%)
                                </span>
                            </div>
                            <div class="tp-well" style="height:8px; border-radius:99px; overflow:hidden; padding:0;">
                                <div style="height:100%; width:{{ $pct }}%; background:{{ $color }}; border-radius:99px;"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div style="text-align:center; color:var(--ink2); padding:28px 0; font-size:13px;">ไม่มีข้อมูลในช่วงนี้</div>
            @endif
        </div>

        {{-- ตามความสำคัญ --}}
        <div class="tr-card" style="padding:20px;">
            <div class="tp-section-h" style="margin-bottom:16px;"><i class="fas fa-flag"></i> แยกตามความสำคัญ</div>
            @if(!empty($analytics['tickets_by_priority']) && $analytics['tickets_by_priority']->isNotEmpty())
                <div style="display:flex; flex-direction:column; gap:13px;">
                    @foreach($analytics['tickets_by_priority'] as $priority => $count)
                        @php
                            $color = $priorityColors[$priority] ?? '#9a8f7c';
                            $pct = round(($count / $divisor) * 100);
                        @endphp
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:6px;">
                                <span style="font-size:13px; font-weight:600; color:var(--ink);">{{ $priorityLabels[$priority] ?? $priority }}</span>
                                <span style="font-size:12.5px; color:var(--ink2);">
                                    <strong style="color:var(--ink);">{{ number_format($count) }}</strong> ({{ $pct }}%)
                                </span>
                            </div>
                            <div class="tp-well" style="height:8px; border-radius:99px; overflow:hidden; padding:0;">
                                <div style="height:100%; width:{{ $pct }}%; background:{{ $color }}; border-radius:99px;"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div style="text-align:center; color:var(--ink2); padding:28px 0; font-size:13px;">ไม่มีข้อมูลในช่วงนี้</div>
            @endif
        </div>
    </div>

    {{-- ===== เจ้าหน้าที่ที่ปิดงานมากที่สุด ===== --}}
    <div class="tr-card" style="padding:20px;">
        <div class="tp-section-h" style="margin-bottom:16px;"><i class="fas fa-trophy"></i> เจ้าหน้าที่ที่ปิดงานมากที่สุด</div>

        @forelse($topAgents as $index => $agent)
            @php $performance = round(($agent->resolved_count / $maxResolved) * 100); @endphp
            <div style="display:flex; align-items:center; gap:13px; padding:12px 0;{{ $index > 0 ? ' box-shadow:var(--inset-sm);' : '' }}">
                {{-- อันดับ --}}
                <span class="tp-tile" style="width:34px; height:34px; border-radius:50%; font-size:13px; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0;{{ $index === 0 ? '' : ' background:var(--tr-muted);' }}">
                    {{ $index + 1 }}
                </span>

                {{-- ชื่อ --}}
                <div style="flex:1; min-width:0;">
                    <div style="font-size:13.5px; font-weight:700; color:var(--ink); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                        {{ $agent->assignedTo->name ?? '—' }}
                    </div>
                    <div style="font-size:11.5px; color:var(--ink2); overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                        {{ $agent->assignedTo->email ?? '' }}
                    </div>
                    <div class="tp-well" style="height:6px; border-radius:99px; overflow:hidden; padding:0; margin-top:7px;">
                        <div style="height:100%; width:{{ $performance }}%; background:var(--tr-violet-fill); border-radius:99px;"></div>
                    </div>
                </div>

                {{-- ตัวเลข --}}
                <div style="text-align:right; white-space:nowrap;">
                    <div class="tp-num" style="font-size:19px; font-weight:800; color:var(--ink);">{{ number_format($agent->resolved_count) }}</div>
                    <div style="font-size:11.5px; color:var(--ink2);">{{ $performance }}%</div>
                </div>
            </div>
        @empty
            <div style="text-align:center; color:var(--ink2); padding:36px 0;">
                <i class="fas fa-trophy" style="font-size:30px; display:block; margin-bottom:10px; opacity:.5;"></i>
                <div style="font-size:14px; font-weight:600;">ยังไม่มีข้อมูล</div>
                <div style="font-size:12px; margin-top:4px;">สถิติเจ้าหน้าที่จะแสดงเมื่อมี Ticket ถูกปิดงาน</div>
            </div>
        @endforelse
    </div>

</div>
@endsection
