{{-- แอดมิน: ประวัติสายโทรในระบบ — ค้นหา กรอง ส่งออก (ตัวแปร $calls = paginator, $rows = CallStats::rows) --}}
@extends('layouts.admin-royal')

@section('title', 'ประวัติการโทร')

@section('content')
@php
    use App\Services\Analytics\CallStats;

    $keep = array_filter(['type' => request('type'), 'q' => request('q')], fn ($v) => is_string($v) && $v !== '') + $period->query();
    $tabs = [];
    foreach (['all' => ['ทั้งหมด', 'fa-list'], 'talked' => ['ได้คุย', 'fa-phone-volume'], 'unanswered' => ['ไม่ได้รับ', 'fa-phone-slash'], 'failed' => ['ต่อไม่ติดหรือหลุด', 'fa-signal'], 'active' => ['กำลังโทรอยู่', 'fa-tower-broadcast']] as $key => [$label, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'count' => $counts[$key], 'active' => ($group ?? 'all') === $key,
            'href' => route('admin.calls.history', ($key === 'all' ? [] : ['group' => $key]) + $keep)];
    }
    $tone = ['ended' => ['success', 'fa-phone-volume'], 'accepted' => ['info', 'fa-phone-volume'], 'ringing' => ['warning', 'fa-bell'], 'missed' => ['danger', 'fa-phone-slash'], 'declined' => ['danger', 'fa-phone-slash'], 'cancelled' => ['neutral', 'fa-ban'], 'failed' => ['danger', 'fa-signal']];
@endphp
<x-royal.page-header title="ประวัติการโทร" icon="fa-clock-rotate-left" sub="ใครโทรหาใคร เมื่อไร และคุยนานเท่าไร" :back="route('admin.calls.index', $period->query())">
    <a href="{{ route('admin.calls.history', ['export' => 'csv'] + ($group ? ['group' => $group] : []) + $keep) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
    <a href="{{ route('admin.order-chat.recordings') }}" class="tr-btn"><i class="fas fa-headphones" aria-hidden="true"></i> เสียงสายที่บันทึก</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-analytics.period :period="$period" :keep="['group', 'type', 'q']" />

    <section class="tr-card">
        <x-royal.tabs label="ผลของสาย" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.calls.history')" search="q" placeholder="ชื่อคนโทร คนรับ หรือเลขออเดอร์" :keep="['group', 'period', 'start_date', 'end_date']">
            <select name="type" class="tr-select" aria-label="โทรเรื่องอะไร">
                <option value="">ทุกเรื่อง</option>
                @foreach(CallStats::TYPE_LABELS as $key => $label)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>@endforeach
            </select>
        </x-royal.toolbar>
        @if($rows === [])
            <x-royal.empty title="ไม่พบสายตามที่เลือก" text="ลองเปลี่ยนช่วงเวลาหรือล้างตัวกรอง" icon="fa-phone" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>เวลาโทร</th><th>ผู้โทร</th><th>ผู้รับ</th><th>เรื่อง</th><th>ผล</th><th class="num">คุยนาน</th></tr></thead>
                <tbody>
                    @foreach($rows as $r)
                        <tr>
                            <td data-label="เวลาโทร"><div>{{ $r['started_at'] }}<span class="sub">สายที่ {{ $r['id'] }}</span></div></td>
                            <td data-label="ผู้โทร"><div>{{ $r['caller'] }}<span class="sub">{{ $r['caller_role'] }}</span></div></td>
                            <td data-label="ผู้รับ"><div>{{ $r['callee'] }}<span class="sub">{{ $r['callee_role'] }}</span></div></td>
                            <td data-label="เรื่อง"><div>@if($r['url'])<a class="tr-link" href="{{ $r['url'] }}">{{ $r['subject'] }}</a>@else{{ $r['subject'] }}@endif<span class="sub">{{ $r['type_label'] }}</span></div></td>
                            <td data-label="ผล"><div><x-royal.status :tone="$tone[$r['status']][0] ?? 'neutral'" :icon="$tone[$r['status']][1] ?? 'fa-circle'" :label="$r['status_text']" />@if($r['reason'])<span class="sub">{{ $r['reason'] }}</span>@endif</div></td>
                            <td data-label="คุยนาน" class="num">{{ $r['seconds'] > 0 ? CallStats::clock($r['seconds']) : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    {{ $calls->links('components.royal.pagination') }}
</div>
@endsection
