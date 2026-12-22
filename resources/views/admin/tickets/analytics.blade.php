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
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-4"><i class="fas fa-chart-pie"></i> แยกตามสถานะ</div>
            @if(!empty($analytics['tickets_by_status']) && $analytics['tickets_by_status']->isNotEmpty())
                <div class="flex flex-col gap-3">
                    @foreach($analytics['tickets_by_status'] as $status => $count)
                        @php
                            $color = $statusColors[$status] ?? '#9a8f7c';
                            $pct = round(($count / $divisor) * 100);
                        @endphp
                        <div>
                            <div class="flex justify-between items-center gap-2.5 mb-1.5">
                                <span class="text-sm font-semibold text-tr-ink">{{ $statusLabels[$status] ?? $status }}</span>
                                <span class="text-xs text-tr-muted">
                                    <strong class="text-tr-ink">{{ number_format($count) }}</strong> ({{ $pct }}%)
                                </span>
                            </div>
                            <div class="border border-tr-border bg-tr-sunken h-2 rounded-full overflow-hidden p-0">
                                <div class="h-full rounded-full" style="width:{{ $pct }}%; background:{{ $color }}"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-tr-muted py-7 px-0 text-sm">ไม่มีข้อมูลในช่วงนี้</div>
            @endif
        </div>

        {{-- ตามความสำคัญ --}}
        <div class="tr-card p-5">
            <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-4"><i class="fas fa-flag"></i> แยกตามความสำคัญ</div>
            @if(!empty($analytics['tickets_by_priority']) && $analytics['tickets_by_priority']->isNotEmpty())
                <div class="flex flex-col gap-3">
                    @foreach($analytics['tickets_by_priority'] as $priority => $count)
                        @php
                            $color = $priorityColors[$priority] ?? '#9a8f7c';
                            $pct = round(($count / $divisor) * 100);
                        @endphp
                        <div>
                            <div class="flex justify-between items-center gap-2.5 mb-1.5">
                                <span class="text-sm font-semibold text-tr-ink">{{ $priorityLabels[$priority] ?? $priority }}</span>
                                <span class="text-xs text-tr-muted">
                                    <strong class="text-tr-ink">{{ number_format($count) }}</strong> ({{ $pct }}%)
                                </span>
                            </div>
                            <div class="border border-tr-border bg-tr-sunken h-2 rounded-full overflow-hidden p-0">
                                <div class="h-full rounded-full" style="width:{{ $pct }}%; background:{{ $color }}"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-tr-muted py-7 px-0 text-sm">ไม่มีข้อมูลในช่วงนี้</div>
            @endif
        </div>
    </div>

    {{-- ===== เจ้าหน้าที่ที่ปิดงานมากที่สุด ===== --}}
    <div class="tr-card p-5">
        <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-4"><i class="fas fa-trophy"></i> เจ้าหน้าที่ที่ปิดงานมากที่สุด</div>

        @forelse($topAgents as $index => $agent)
            @php $performance = round(($agent->resolved_count / $maxResolved) * 100); @endphp
            <div class="flex items-center gap-3 py-3 px-0" style="{{ $index > 0 ? ' box-shadow:var(--inset-sm);' : '' }}">
                {{-- อันดับ --}}
                <span class="border border-tr-border bg-tr-surface w-[34px] h-[34px] rounded-full text-sm font-bold flex items-center justify-center shrink-0" style="{{ $index === 0 ? '' : ' background:var(--tr-muted);' }}">
                    {{ $index + 1 }}
                </span>

                {{-- ชื่อ --}}
                <div class="flex-1 min-w-0">
                    <div class="text-sm font-bold text-tr-ink overflow-hidden text-ellipsis whitespace-nowrap">
                        {{ $agent->assignedTo->name ?? '—' }}
                    </div>
                    <div class="text-xs text-tr-muted overflow-hidden text-ellipsis whitespace-nowrap">
                        {{ $agent->assignedTo->email ?? '' }}
                    </div>
                    <div class="border border-tr-border bg-tr-sunken h-1.5 rounded-full overflow-hidden p-0 mt-1.5">
                        <div class="h-full bg-tr-violet-fill rounded-full" style="width:{{ $performance }}%"></div>
                    </div>
                </div>

                {{-- ตัวเลข --}}
                <div class="text-right whitespace-nowrap">
                    <div class="tr-num text-lg font-bold text-tr-ink">{{ number_format($agent->resolved_count) }}</div>
                    <div class="text-xs text-tr-muted">{{ $performance }}%</div>
                </div>
            </div>
        @empty
            <div class="text-center text-tr-muted py-9 px-0">
                <i class="fas fa-trophy text-3xl block mb-2.5 opacity-50"></i>
                <div class="text-sm font-semibold">ยังไม่มีข้อมูล</div>
                <div class="text-xs mt-1">สถิติเจ้าหน้าที่จะแสดงเมื่อมี Ticket ถูกปิดงาน</div>
            </div>
        @endforelse
    </div>

</div>
@endsection
