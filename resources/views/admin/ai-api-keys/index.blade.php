@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: จัดการ AI API Keys (ธีม V4 "นวลทองคำ")
     ── KPI สรุป + การ์ด provider + โหมดการวนใช้ key
     ── คงฟังก์ชัน/AJAX/Alpine/ปุ่ม action เดิม 100%
     ════════════════════════════════════════════════════════════ --}}
<div x-data="aiApiKeysDashboard()" x-init="init()" style="display:flex;flex-direction:column;gap:18px;">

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

    {{-- KPI สรุปรวมทุก provider (ตัวเลขอัปเดตจาก Alpine) --}}
    <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-6 gap-3 md:gap-4">
        @foreach([
            ['Keys ทั้งหมด', 'total_keys', 'fa-key', 'gold'],
            ['Active', 'active_keys', 'fa-circle-check', 'success'],
            ['พร้อมใช้', 'available_keys', 'fa-bolt', 'info'],
            ['Tokens วันนี้', 'tokens_used_today', 'fa-coins', 'warning'],
            ['Tokens เดือนนี้', 'tokens_used_month', 'fa-calendar-days', 'info'],
            ['Requests วันนี้', 'requests_today', 'fa-arrow-trend-up', 'gold'],
        ] as [$label, $field, $icon, $tone])
            <x-royal.kpi :label="$label" :icon="$icon" :tone="$tone"
                :value="number_format($summary[$field])"
                x-effect="$el.querySelector('.tr-kpi-value').textContent = formatNumber(summary.{{ $field }})" />
        @endforeach
    </div>

    {{-- ── Providers ── --}}
    <div>
        <div class="tp-section-h" style="margin-bottom:12px;display:flex;align-items:center;gap:8px;">
            <i class="fas fa-server" style="color:var(--accent1);"></i>
            <span>Providers</span>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;">
            {{-- provider ที่มี key อยู่แล้ว --}}
            @foreach($providers as $provider => $stats)
            <div class="tp-card tp-card-hover" style="display:flex;flex-direction:column;gap:14px;">
                {{-- หัวการ์ด --}}
                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                    <div style="display:flex;align-items:center;gap:12px;min-width:0;">
                        <div class="tp-num" style="width:44px;height:44px;border-radius:12px;flex:none;
                                    display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.95rem;
                                    border:1px solid var(--tr-gold); color:var(--tr-gold-ink);">
                            {{ strtoupper(substr($provider, 0, 2)) }}
                        </div>
                        <div style="min-width:0;">
                            <h3 style="margin:0;font-weight:700;color:var(--ink);font-size:1rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                                {{ $stats['name'] }}
                            </h3>
                            <div class="tp-muted" style="font-size:.78rem;">{{ $stats['total_keys'] }} keys</div>
                        </div>
                    </div>
                    <a href="{{ route('admin.ai-api-keys.provider', $provider) }}" class="tp-icon-btn" title="จัดการ {{ $stats['name'] }}">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </div>

                {{-- badge สถานะ --}}
                <div style="display:flex;flex-wrap:wrap;gap:8px;">
                    <span class="tr-pill is-success">{{ $stats['active_keys'] }} active</span>
                    <span class="tr-pill is-info">{{ $stats['available_keys'] }} พร้อมใช้</span>
                </div>

                {{-- การใช้งาน token / request --}}
                <div class="tp-inset-sm" style="border-radius:12px;padding:12px;display:flex;flex-direction:column;gap:8px;">
                    <div style="display:flex;justify-content:space-between;font-size:.85rem;">
                        <span class="tp-muted">Tokens วันนี้</span>
                        <span class="tp-num" style="font-weight:700;color:var(--ink);">{{ number_format($stats['tokens_used_today']) }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:.85rem;">
                        <span class="tp-muted">Tokens เดือนนี้</span>
                        <span class="tp-num" style="font-weight:700;color:var(--ink);">{{ number_format($stats['tokens_used_month']) }}</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:.85rem;">
                        <span class="tp-muted">Requests วันนี้</span>
                        <span class="tp-num" style="font-weight:700;color:var(--ink);">{{ number_format($stats['requests_today']) }}</span>
                    </div>
                </div>

                {{-- ปุ่ม action --}}
                <div style="display:flex;gap:8px;margin-top:auto;">
                    <a href="{{ route('admin.ai-api-keys.create', $provider) }}" class="tp-btn tp-btn-sm" style="flex:1;justify-content:center;">
                        <i class="fas fa-plus"></i>
                        <span>เพิ่ม Key</span>
                    </a>
                    <a href="{{ route('admin.ai-api-keys.provider', $provider) }}" class="tp-btn tp-btn-primary tp-btn-sm" style="flex:1;justify-content:center;">
                        <i class="fas fa-sliders"></i>
                        <span>จัดการ</span>
                    </a>
                </div>
            </div>
            @endforeach

            {{-- provider ที่ยังไม่มี key (เพิ่มใหม่) --}}
            @foreach(array_diff_key($allProviders, $providers) as $provider => $name)
            <a href="{{ route('admin.ai-api-keys.create', $provider) }}"
               class="tp-card tp-card-hover"
               style="display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;
                      gap:10px;border:2px dashed var(--sd);text-decoration:none;min-height:180px;">
                <div class="tp-inset" style="width:52px;height:52px;border-radius:50%;display:flex;align-items:center;justify-content:center;">
                    <i class="fas fa-plus" style="color:var(--accent1);font-size:1.1rem;"></i>
                </div>
                <h3 style="margin:0;font-weight:600;color:var(--ink2);font-size:.95rem;">{{ $name }}</h3>
                <p class="tp-muted" style="margin:0;font-size:.82rem;">เพิ่ม API Key</p>
            </a>
            @endforeach
        </div>
    </div>

    {{-- ── โหมดการวนใช้ API Keys ── --}}
    <div class="tp-card">
        <div class="tp-section-h" style="margin-bottom:14px;display:flex;align-items:center;gap:8px;">
            <i class="fas fa-arrows-rotate" style="color:var(--accent1);"></i>
            <span>โหมดการวนใช้ API Keys</span>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
            @foreach($rotationModes as $mode => $description)
            <div class="tp-inset-sm" style="border-radius:12px;padding:14px;">
                <h4 style="margin:0 0 4px;font-weight:700;color:var(--ink);font-size:.92rem;">
                    {{ ucfirst(str_replace('_', ' ', $mode)) }}
                </h4>
                <p class="tp-muted" style="margin:0;font-size:.82rem;line-height:1.45;">{{ trim(preg_replace('/\x{2B50}\s*/u', '', $description)) }}</p>
            </div>
            @endforeach
        </div>
    </div>

    {{-- empty state: ไม่มี provider ที่มี key เลย --}}
    @if(count($providers) === 0)
    <div class="tp-card" style="text-align:center;padding:48px 18px;">
        <i class="fas fa-inbox" style="font-size:2.4rem;color:var(--ink2);opacity:.5;"></i>
        <p class="tp-muted" style="margin:14px 0 0;">ยังไม่มี API Key — เริ่มต้นโดยกด "เพิ่ม API Key"</p>
    </div>
    @endif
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
