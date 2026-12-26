@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div class="flex flex-col gap-4" x-data="aiApiKeysDashboard()">

    <x-royal.page-header :title="$pageTitle" icon="fa-key" sub="จัดการ API Keys สำหรับ AI Providers ทั้งหมด">
        {{-- รีเฟรชสถิติ (AJAX → stats) --}}
        <button @click="refreshStats()" class="tr-btn" type="button">
            <i class="fas fa-rotate" :class="{ 'fa-spin': loading }"></i> รีเฟรช
        </button>
        <a href="{{ route('admin.ai-api-keys.usage-dashboard') }}" class="tr-btn">
            <i class="fas fa-chart-line"></i> Usage Dashboard
        </a>
        <a href="{{ route('admin.ai-api-keys.create') }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plus"></i> เพิ่ม API Key
        </a>
    </x-royal.page-header>

    {{-- สรุปรวมทุก provider (ตัวเลขอัปเดตจาก Alpine จึงใช้โครง tr-stats ตรง ๆ) --}}
    <div class="tr-card tr-stats">
        <div class="tr-stat">
            <i class="fas fa-key" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">Keys ทั้งหมด</span>
                <span class="tr-stat-v"><b x-text="formatNumber(summary.total_keys)">{{ number_format($summary['total_keys']) }}</b><span class="tr-hint">Active <span x-text="formatNumber(summary.active_keys)">{{ number_format($summary['active_keys']) }}</span> · พร้อมใช้ <span x-text="formatNumber(summary.available_keys)">{{ number_format($summary['available_keys']) }}</span></span></span>
            </span>
        </div>
        @foreach([
            ['Tokens วันนี้', 'tokens_used_today', 'fa-coins', 'warning'],
            ['Tokens เดือนนี้', 'tokens_used_month', 'fa-calendar-days', 'info'],
            ['Requests วันนี้', 'requests_today', 'fa-arrow-trend-up', ''],
        ] as [$label, $field, $icon, $tone])
            <div class="tr-stat{{ $tone ? ' is-'.$tone : '' }}">
                <i class="fas {{ $icon }}" aria-hidden="true"></i>
                <span class="tr-stat-t">
                    <span class="tr-stat-l">{{ $label }}</span>
                    <span class="tr-stat-v"><b x-text="formatNumber(summary.{{ $field }})">{{ number_format($summary[$field]) }}</b></span>
                </span>
            </div>
        @endforeach
    </div>

    {{-- ── Providers: ที่มีคีย์แล้วขึ้นก่อน ตามด้วยที่ยังไม่มีคีย์ ── --}}
    <x-royal.card title="ผู้ให้บริการ" icon="fa-server" flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ให้บริการ</th><th class="num">Keys</th><th>สถานะ</th><th>เครดิตเหลือ</th><th class="num">Tokens วันนี้</th><th class="num">Tokens เดือนนี้</th><th class="num">Requests วันนี้</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($providers as $provider => $stats)
                        <tr>
                            <td data-label="ผู้ให้บริการ"><a href="{{ route('admin.ai-api-keys.provider', $provider) }}" class="tr-link">{{ $stats['name'] }}</a></td>
                            <td data-label="Keys" class="num">{{ number_format($stats['total_keys']) }}</td>
                            <td data-label="สถานะ">
                                <span class="flex flex-wrap gap-1">
                                    <span class="tr-pill is-success">{{ $stats['active_keys'] }} active</span>
                                    <span class="tr-pill is-info">{{ $stats['available_keys'] }} พร้อมใช้</span>
                                </span>
                            </td>
                            <td data-label="เครดิตเหลือ" class="text-sm">
                                @forelse($stats['credits'] as $credit)
                                    <div><span class="text-tr-muted">{{ $credit['name'] }}:</span> <span class="tr-num text-tr-{{ $credit['tone'] }}">{{ $credit['text'] }}</span></div>
                                @empty
                                    <span class="text-tr-muted">{{ \App\Services\ApiKeyCreditService::supports($provider) ? 'ยังไม่มียอด — กดจัดการเพื่อเช็ค' : 'ค่ายนี้เช็คไม่ได้' }}</span>
                                @endforelse
                            </td>
                            <td data-label="Tokens วันนี้" class="num">{{ number_format($stats['tokens_used_today']) }}</td>
                            <td data-label="Tokens เดือนนี้" class="num">{{ number_format($stats['tokens_used_month']) }}</td>
                            <td data-label="Requests วันนี้" class="num">{{ number_format($stats['requests_today']) }}</td>
                            <td class="act">
                                <a href="{{ route('admin.ai-api-keys.create', $provider) }}" class="tr-btn tr-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม Key</a>
                                <a href="{{ route('admin.ai-api-keys.provider', $provider) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-sliders" aria-hidden="true"></i> จัดการ</a>
                            </td>
                        </tr>
                    @endforeach
                    @foreach(array_diff_key($allProviders, $providers) as $provider => $name)
                        <tr>
                            <td data-label="ผู้ให้บริการ" class="text-tr-muted">{{ $name }}</td>
                            <td data-label="Keys" class="num">0</td>
                            <td data-label="สถานะ"><span class="tr-pill">ยังไม่มีคีย์</span></td>
                            <td data-label="เครดิตเหลือ" class="text-tr-muted">-</td>
                            <td data-label="Tokens วันนี้" class="num">-</td>
                            <td data-label="Tokens เดือนนี้" class="num">-</td>
                            <td data-label="Requests วันนี้" class="num">-</td>
                            <td class="act"><a href="{{ route('admin.ai-api-keys.create', $provider) }}" class="tr-btn tr-btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม Key</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-royal.card>

    <x-royal.card title="โหมดการวนใช้ API Keys" icon="fa-arrows-rotate">
        <dl class="tr-dl">
            @foreach($rotationModes as $mode => $description)
                <div><dt>{{ \Illuminate\Support\Str::before($description, ' — ') }}</dt><dd>{{ \Illuminate\Support\Str::after($description, ' — ') }}</dd></div>
            @endforeach
        </dl>
    </x-royal.card>
</div>
@endsection

{{-- scripts stack: Alpine dashboard logic (คง endpoint/payload เดิม) --}}
@push('scripts')
<script>
function aiApiKeysDashboard() {
    return {
        loading: false,
        summary: @json($summary),

        init() {
            // รีเฟรชสถิติอัตโนมัติทุก 30 วินาที
            setInterval(() => this.refreshStats(), 30000);
        },

        async refreshStats() {
            this.loading = true;
            try {
                const response = await fetch('{{ route('admin.ai-api-keys.stats') }}');
                const data = await response.json();
                if (data.success) {
                    this.summary = data.data.summary;
                }
            } catch (error) {
                console.error('Error refreshing stats:', error);
            } finally {
                this.loading = false;
            }
        },

        formatNumber(num) {
            return new Intl.NumberFormat('th-TH').format(num || 0);
        }
    };
}
</script>
@endpush
