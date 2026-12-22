@extends('layouts.admin-v3')

@section('title', 'บันทึกกิจกรรม Keywords')

@section('content')
<div class="container-fluid">
    {{-- Page Header --}}
    <div class="flex justify-between items-center mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink mb-2">
                📊 บันทึกกิจกรรม Keywords
            </h1>
            <p class="text-tr-muted">
                ติดตามการใช้งาน keywords และการตอบสนองของระบบ
            </p>
        </div>
        <div class="flex gap-2">
            <form action="{{ route('admin.line-bot.keywords.activity.export') }}" method="GET" class="inline">
                <input type="hidden" name="days" value="{{ request('days', 30) }}">
                <button type="submit"
                    class="px-4 py-2 hover:opacity-90 text-white rounded-lg transition flex items-center gap-2 bg-tr-success-fill">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                    </svg>
                    ดาวน์โหลด CSV
                </button>
            </form>
        </div>
    </div>

    {{-- Statistics Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        {{-- Total Logs --}}
        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm">รวมบันทึกทั้งหมด</p>
                    <p class="text-3xl font-bold text-tr-ink mt-2">
                        {{ number_format($stats['total_logs']) }}
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center text-2xl bg-tr-info-soft">
                    📋
                </div>
            </div>
        </div>

        {{-- Total Matches --}}
        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm">Keyword Matches</p>
                    <p class="text-3xl font-bold text-tr-success mt-2">
                        {{ number_format($stats['total_matches']) }}
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center text-2xl bg-tr-success-soft">
                    ✅
                </div>
            </div>
        </div>

        {{-- No Match (AI Fallback) --}}
        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm">AI Fallback</p>
                    <p class="text-3xl font-bold text-tr-warning mt-2">
                        {{ number_format($stats['total_no_match']) }}
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center text-2xl bg-tr-warning-soft">
                    🤖
                </div>
            </div>
        </div>

        {{-- Match Rate --}}
        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-tr-muted text-sm">Match Rate</p>
                    <p class="text-3xl font-bold text-tr-gold-ink mt-2">
                        {{ $stats['match_rate'] }}%
                    </p>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center text-2xl bg-tr-raised">
                    📈
                </div>
            </div>
        </div>
    </div>

    {{-- Daily Activity Chart --}}
    <div class="rounded-lg shadow p-6 mb-8 bg-tr-surface">
        <h2 class="text-xl font-bold text-tr-ink mb-4">📊 กิจกรรมรายวัน (30 วันที่ผ่านมา)</h2>
        <div class="h-80">
            <canvas id="dailyActivityChart"></canvas>
        </div>
    </div>

    {{-- Most Used Keywords --}}
    @if($stats['most_used_keyword'])
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-8">
        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <h3 class="text-lg font-bold text-tr-ink mb-4">🏆 Keyword ที่ใช้มากที่สุด</h3>
            <div class="text-center py-4">
                <p class="text-4xl font-bold text-tr-info mb-2">
                    {{ $stats['most_used_keyword']['name'] }}
                </p>
                <p class="text-tr-muted">
                    ใช้แล้ว {{ $stats['most_used_keyword']['count'] }} ครั้ง
                </p>
            </div>
        </div>

        <div class="rounded-lg shadow p-6 bg-tr-surface">
            <h3 class="text-lg font-bold text-tr-ink mb-4">👥 ผู้ใช้และสถิติ</h3>
            <div class="space-y-3">
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">ผู้ใช้ที่ไม่ซ้ำ</span>
                    <span class="text-lg font-bold text-tr-ink">{{ $stats['unique_users'] }}</span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">บันทึกวันนี้</span>
                    <span class="text-lg font-bold text-tr-ink">{{ $stats['today_logs'] }}</span>
                </div>
                <div class="flex justify-between items-center">
                    <span class="text-tr-muted">Matches วันนี้</span>
                    <span class="text-lg font-bold text-tr-success">{{ $stats['today_matches'] }}</span>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Filters --}}
    <div class="rounded-lg shadow p-6 mb-8 bg-tr-surface">
        <h3 class="text-lg font-bold text-tr-ink mb-4">🔍 ตัวกรอง</h3>
        <form method="GET" action="{{ route('admin.line-bot.keywords.activity.index') }}" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                {{-- Keyword Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        Keyword
                    </label>
                    <select name="keyword" class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                        <option value="">-- ทั้งหมด --</option>
                        @foreach($keywords as $kw)
                        <option value="{{ $kw }}" @selected(request('keyword') == $kw)>
                            {{ $kw }}
                        </option>
                        @endforeach
                    </select>
                </div>

                {{-- Action Type Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ประเภท
                    </label>
                    <select name="action_type" class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                        <option value="">-- ทั้งหมด --</option>
                        <option value="matched" @selected(request('action_type') == 'matched')>Keyword Match</option>
                        <option value="no_match" @selected(request('action_type') == 'no_match')>No Match (AI)</option>
                    </select>
                </div>

                {{-- Category Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        หมวดหมู่
                    </label>
                    <select name="category" class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                        <option value="">-- ทั้งหมด --</option>
                        @foreach($categories as $cat)
                        <option value="{{ $cat }}" @selected(request('category') == $cat)>
                            {{ ucfirst($cat) }}
                        </option>
                        @endforeach
                    </select>
                </div>

                {{-- Line User ID Filter --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        LINE User ID
                    </label>
                    <input type="text" name="line_user_id" value="{{ request('line_user_id') }}"
                        placeholder="ค้นหา..."
                        class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink placeholder-tr-muted bg-tr-surface">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                {{-- Date From --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ตั้งแต่วันที่
                    </label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                </div>

                {{-- Date To --}}
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ถึงวันที่
                    </label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink bg-tr-surface">
                </div>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="px-6 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                    🔍 ค้นหา
                </button>
                <a href="{{ route('admin.line-bot.keywords.activity.index') }}"
                    class="px-6 py-2 hover:bg-tr-sunken text-tr-ink rounded-lg transition bg-tr-border">
                    ⟲ รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    {{-- Activity Logs Table --}}
    <div class="rounded-lg shadow overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="border-b border-tr-border bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            วันเวลา
                        </th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            Keyword
                        </th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            ข้อความผู้ใช้
                        </th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            ประเภท
                        </th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            หมวดหมู่
                        </th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">
                            LINE User ID
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($logs as $log)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            <span title="{{ $log->timestamp }}">
                                {{ \Carbon\Carbon::parse($log->timestamp)->format('d/m/Y H:i') }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm">
                            @if($log->action_type === 'matched')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-success bg-tr-success-soft">
                                    ✅ {{ $log->keyword_name ?? 'N/A' }}
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-ink bg-tr-sunken">
                                    No Match
                                </span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            <span title="{{ $log->user_message }}">
                                {{ \Str::limit($log->user_message, 50) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ $log->response_type ?? 'N/A' }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ $log->category ?? '-' }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            <code class="text-xs px-2 py-1 rounded bg-tr-sunken">
                                {{ \Str::limit($log->line_user_id, 20) }}
                            </code>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center text-tr-muted">
                            ไม่มีบันทึกกิจกรรม
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $logs->links('components.royal.pagination') }}
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Daily Activity Chart
    fetch('{{ route("admin.line-bot.keywords.activity.daily-chart") }}')
        .then(response => response.json())
        .then(data => {
            const ctx = document.getElementById('dailyActivityChart').getContext('2d');
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: data.datasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                        },
                    },
                },
            });
        });
</script>
@endpush
@endsection
