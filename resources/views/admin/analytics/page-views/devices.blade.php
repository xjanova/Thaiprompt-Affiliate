{{--
/**
 * หน้า Device & Browser Analytics
 */
--}}

@extends('layouts.admin-v3')

@section('title', 'Device Analytics')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <span class="text-3xl">📱</span>
                อุปกรณ์และ Browser
            </h1>
            <p class="mt-2 text-tr-muted">
                วิเคราะห์อุปกรณ์ที่ผู้เข้าชมใช้
            </p>
        </div>

        <div class="mt-4 md:mt-0 flex items-center gap-4">
            <select onchange="window.location.href = '?period=' + this.value"
                    class="px-4 py-2 border border-tr-field rounded-lg bg-tr-surface">
                <option value="7days" {{ $period === '7days' ? 'selected' : '' }}>7 วันล่าสุด</option>
                <option value="30days" {{ $period === '30days' ? 'selected' : '' }}>30 วันล่าสุด</option>
            </select>

            <a href="{{ route('admin.analytics.page-views.index') }}"
               class="px-4 py-2 hover:bg-tr-sunken rounded-lg flex items-center gap-2 transition bg-tr-surface border border-tr-border text-tr-ink">
                <i class="fas fa-arrow-left"></i>
                <span>กลับ</span>
            </a>
        </div>
    </div>

    {{-- Device Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
        @foreach($deviceStats as $device)
        @php
            $icons = ['desktop' => '🖥️', 'mobile' => '📱', 'tablet' => '📲'];
            $colors = ['desktop' => '', 'mobile' => '', 'tablet' => ''];
            $icon = $icons[$device->device_type] ?? '📟';
            $color = $colors[$device->device_type] ?? '';
        @endphp
        <div class=" {{ $color }} rounded-xl p-6 text-tr-ink">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-lg opacity-90">{{ ucfirst($device->device_type ?? 'Unknown') }}</p>
                    <p class="text-4xl font-bold mt-2">{{ number_format($device->views) }}</p>
                </div>
                <span class="text-5xl">{{ $icon }}</span>
            </div>
        </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Browser Stats --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                    <span>🌐</span>
                    Browser ที่ใช้
                </h3>
            </div>
            <div class="p-6">
                <div class="h-64">
                    <canvas id="browserChart"></canvas>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <tbody class="divide-y divide-tr-line">
                        @foreach($browserStats as $browser)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-3 text-sm text-tr-ink">{{ $browser->browser }}</td>
                            <td class="px-6 py-3 text-right text-sm font-semibold text-tr-info">{{ number_format($browser->views) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Platform Stats --}}
        <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
            <div class="p-6 border-b border-tr-border">
                <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                    <span>💻</span>
                    ระบบปฏิบัติการ
                </h3>
            </div>
            <div class="p-6">
                <div class="h-64">
                    <canvas id="platformChart"></canvas>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full">
                    <tbody class="divide-y divide-tr-line">
                        @foreach($platformStats as $platform)
                        <tr class="hover:bg-tr-sunken">
                            <td class="px-6 py-3 text-sm text-tr-ink">{{ $platform->platform }}</td>
                            <td class="px-6 py-3 text-right text-sm font-semibold text-tr-gold-ink">{{ number_format($platform->views) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const browserData = @json($browserStats);
    new Chart(document.getElementById('browserChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: browserData.map(d => d.browser),
            datasets: [{
                data: browserData.map(d => d.views),
                backgroundColor: ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4', '#84cc16'],
                borderWidth: 0,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'right', labels: { boxWidth: 12 } } }
        }
    });

    const platformData = @json($platformStats);
    new Chart(document.getElementById('platformChart').getContext('2d'), {
        type: 'doughnut',
        data: {
            labels: platformData.map(d => d.platform),
            datasets: [{
                data: platformData.map(d => d.views),
                backgroundColor: ['#8b5cf6', '#ec4899', '#06b6d4', '#84cc16', '#f97316', '#3b82f6', '#10b981', '#ef4444'],
                borderWidth: 0,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'right', labels: { boxWidth: 12 } } }
        }
    });
});
</script>
@endpush
@endsection
