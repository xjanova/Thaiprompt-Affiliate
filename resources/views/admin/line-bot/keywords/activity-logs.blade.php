@extends('layouts.admin-royal')

@section('title', 'บันทึกกิจกรรม Keywords')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="บันทึกกิจกรรม Keywords" icon="fa-clock-rotate-left" sub="ข้อความที่ลูกค้าส่งมาและการตอบของระบบ" :back="route('admin.line-bot.keywords.index')">
        <form action="{{ route('admin.line-bot.keywords.activity.export') }}" method="GET">
            <input type="hidden" name="days" value="{{ request('days', 30) }}">
            <button type="submit" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ดาวน์โหลด CSV</button>
        </form>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'บันทึกทั้งหมด', 'value' => number_format($stats['total_logs']), 'icon' => 'fa-list', 'note' => 'วันนี้ '.number_format($stats['today_logs'])],
        ['label' => 'ตรง Keyword', 'value' => number_format($stats['total_matches']), 'icon' => 'fa-circle-check', 'note' => 'วันนี้ '.number_format($stats['today_matches']), 'tone' => 'success'],
        ['label' => 'ส่งต่อ AI', 'value' => number_format($stats['total_no_match']), 'icon' => 'fa-robot', 'tone' => 'info'],
        ['label' => 'อัตราตรง Keyword', 'value' => $stats['match_rate'], 'unit' => '%', 'icon' => 'fa-percent', 'tone' => 'warning'],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="กิจกรรมรายวัน (30 วัน)" icon="fa-chart-line" class="xl:col-span-2">
            <div class="h-64"><canvas id="dailyActivityChart" role="img" aria-label="กราฟกิจกรรมรายวัน"></canvas></div>
        </x-royal.card>
        <x-royal.card title="สรุป" icon="fa-trophy">
            <dl class="tr-dl">
                <div><dt>ใช้มากที่สุด</dt><dd>{{ $stats['most_used_keyword']['name'] ?? '—' }}</dd></div>
                <div><dt>จำนวนครั้ง</dt><dd class="tr-num">{{ number_format($stats['most_used_keyword']['count'] ?? 0) }}</dd></div>
                <div><dt>ผู้ใช้ไม่ซ้ำ</dt><dd class="tr-num">{{ number_format($stats['unique_users']) }}</dd></div>
            </dl>
        </x-royal.card>
    </div>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.line-bot.keywords.activity.index')">
            <select name="keyword" class="tr-select" aria-label="Keyword">
                <option value="">ทุก Keyword</option>
                @foreach($keywords as $kw)<option value="{{ $kw }}" @selected(request('keyword') == $kw)>{{ $kw }}</option>@endforeach
            </select>
            <select name="action_type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                <option value="matched" @selected(request('action_type') == 'matched')>ตรง Keyword</option>
                <option value="no_match" @selected(request('action_type') == 'no_match')>ส่งต่อ AI</option>
            </select>
            <select name="category" class="tr-select" aria-label="หมวดหมู่">
                <option value="">ทุกหมวดหมู่</option>
                @foreach($categories as $cat)<option value="{{ $cat }}" @selected(request('category') == $cat)>{{ ucfirst($cat) }}</option>@endforeach
            </select>
            <input type="text" name="line_user_id" value="{{ request('line_user_id') }}" class="tr-input" placeholder="LINE User ID (ตรงทั้งรหัส)" aria-label="LINE User ID">
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>
        @if($logs->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันเวลา</th><th>Keyword</th><th>ข้อความผู้ใช้</th><th>ประเภทการตอบ</th><th>หมวดหมู่</th><th>LINE User ID</th></tr></thead>
                    <tbody>
                        @foreach($logs as $log)
                            <tr>
                                <td data-label="วันเวลา">{{ \Carbon\Carbon::parse($log->timestamp)->format('d/m/Y H:i') }}</td>
                                <td data-label="Keyword">@if($log->action_type === 'matched')<x-royal.status tone="success" icon="fa-circle-check" :label="$log->keyword_name ?? 'N/A'" />@else<x-royal.status tone="info" icon="fa-robot" label="ส่งต่อ AI" />@endif</td>
                                <td data-label="ข้อความ"><span class="break-all" title="{{ $log->user_message }}">{{ Str::limit($log->user_message, 80) }}</span></td>
                                <td data-label="ประเภทการตอบ">{{ $log->response_type ?? '—' }}</td>
                                <td data-label="หมวดหมู่">{{ $log->category ?? '—' }}</td>
                                <td data-label="LINE ID"><span class="tr-code">{{ Str::limit($log->line_user_id, 20) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-clock-rotate-left" title="ไม่มีบันทึกกิจกรรม" />
        @endif
    </section>

    {{ $logs->links('components.royal.pagination') }}
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
fetch(@js(route('admin.line-bot.keywords.activity.daily-chart')), { headers: { Accept: 'application/json' } })
    .then((r) => r.json())
    .then((data) => new Chart(document.getElementById('dailyActivityChart'), {
        type: 'line',
        data: { labels: data.labels, datasets: data.datasets },
        options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    }))
    .catch(() => window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'โหลดกราฟไม่สำเร็จ', type: 'error' } })));
</script>
@endpush
