@extends('layouts.admin-v3')

@section('title', 'Traffic Analytics')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-6 text-white bg-tr-navy">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 flex items-center justify-center tr-card" border border-white/20 dark:border-white/10>
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-bold">Traffic Analytics</h1>
                    <p class="text-white/85 text-sm">Analyze visitor traffic and user behavior patterns</p>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <select id="hoursFilter" class="px-4 py-2 text-tr-warning font-semibold tr-card">
                    <option value="6">Last 6 Hours</option>
                    <option value="24" selected>Last 24 Hours</option>
                    <option value="168">Last 7 Days</option>
                </select>
                <a href="{{ route('admin.dashboard') }}" class="px-4 py-2 text-tr-warning hover:bg-tr-warning-soft transition font-semibold tr-card">
                    Back
                </a>
            </div>
        </div>
    </div>

    <!-- Loading State -->
    <div id="loadingState" class="p-8 text-center tr-card" border border-white/20 dark:border-white/10>
        <div class="inline-block animate-spin rounded-full h-12 w-12 border-b-2 border-tr-warning"></div>
        <p class="mt-4 text-tr-muted">Loading traffic analytics...</p>
    </div>

    <!-- Content -->
    <div id="contentArea" class="hidden space-y-6">
        <!-- Traffic Stats -->
        <div class="grid md:grid-cols-4 gap-4">
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-tr-muted text-sm">Total Requests</span>
                    <span class="text-tr-info text-2xl">🌐</span>
                </div>
                <div class="text-3xl font-bold text-tr-ink" id="totalRequests">-</div>
                <div class="mt-2 text-xs text-tr-muted" id="requestTrend">-</div>
            </div>

            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-tr-muted text-sm">Unique Visitors</span>
                    <span class="text-tr-success text-2xl">👥</span>
                </div>
                <div class="text-3xl font-bold text-tr-ink" id="uniqueVisitors">-</div>
                <div class="mt-2 text-xs text-tr-muted" id="visitorTrend">-</div>
            </div>

            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-tr-muted text-sm">Status 2xx</span>
                    <span class="text-tr-success text-2xl">✅</span>
                </div>
                <div class="text-3xl font-bold text-tr-ink" id="status2xx">-</div>
                <div class="mt-2 text-xs text-tr-muted">Success responses</div>
            </div>

            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <div class="flex items-center justify-between mb-2">
                    <span class="text-tr-muted text-sm">Status 4xx/5xx</span>
                    <span class="text-tr-danger text-2xl">⚠️</span>
                </div>
                <div class="text-3xl font-bold text-tr-ink" id="statusErrors">-</div>
                <div class="mt-2 text-xs text-tr-muted">Error responses</div>
            </div>
        </div>

        <!-- Charts -->
        <div class="grid md:grid-cols-2 gap-6">
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">Traffic Volume</h3>
                <div class="h-64">
                    <canvas id="trafficChart"></canvas>
                </div>
            </div>

            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">HTTP Status Codes</h3>
                <div class="h-64">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">Top Endpoints</h3>
                <div class="h-64">
                    <canvas id="endpointsChart"></canvas>
                </div>
            </div>

            <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                <h3 class="text-lg font-bold text-tr-ink mb-4">Request Methods</h3>
                <div class="h-64">
                    <canvas id="methodsChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Endpoints Table -->
        <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
            <div class="px-6 py-4 border-b border-tr-border">
                <h3 class="text-lg font-bold text-tr-ink">Top Endpoints (by Request Count)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Endpoint</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Requests</th>
                            <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Avg Response (ms)</th>
                        </tr>
                    </thead>
                    <tbody id="endpointsTable" class="divide-y divide-tr-line tr-card">
                        <tr>
                            <td colspan="3" class="px-6 py-4 text-center text-tr-muted">Loading...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Error State -->
    <div id="errorState" class="hidden border border-tr-danger rounded-xl p-6 text-center bg-tr-danger-soft">
        <svg class="w-12 h-12 text-tr-danger mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
        </svg>
        <h3 class="text-lg font-bold text-tr-danger mb-2">Failed to Load Data</h3>
        <p class="text-tr-danger mb-4">Unable to fetch traffic analytics.</p>
        <button onclick="loadData()" class="px-6 py-2 text-white rounded-xl hover:opacity-90 bg-tr-danger-fill">Retry</button>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
let charts = {};

async function loadData() {
    const hours = document.getElementById('hoursFilter').value;
    const loadingState = document.getElementById('loadingState');
    const contentArea = document.getElementById('contentArea');
    const errorState = document.getElementById('errorState');

    loadingState.classList.remove('hidden');
    contentArea.classList.add('hidden');
    errorState.classList.add('hidden');

    try {
        const response = await fetch(`{{ route('admin.analytics.traffic') }}?hours=${hours}&ajax=1`);
        const result = await response.json();

        if (result.success) {
            updateStats(result.data);
            updateCharts(result.data);
            updateEndpointsTable(result.data.top_endpoints || []);
            loadingState.classList.add('hidden');
            contentArea.classList.remove('hidden');
        } else {
            throw new Error('Failed to load data');
        }
    } catch (error) {
        console.error('Error:', error);
        loadingState.classList.add('hidden');
        errorState.classList.remove('hidden');
    }
}

function updateStats(data) {
    document.getElementById('totalRequests').textContent = (data.total_requests || 0).toLocaleString();
    document.getElementById('requestTrend').textContent = data.request_trend || 'No change';
    document.getElementById('uniqueVisitors').textContent = (data.unique_visitors || 0).toLocaleString();
    document.getElementById('visitorTrend').textContent = data.visitor_trend || 'No change';
    document.getElementById('status2xx').textContent = (data.status_2xx || 0).toLocaleString();
    document.getElementById('statusErrors').textContent = ((data.status_4xx || 0) + (data.status_5xx || 0)).toLocaleString();
}

function updateCharts(data) {
    Object.values(charts).forEach(chart => chart.destroy());

    // Traffic Chart
    const trafficCtx = document.getElementById('trafficChart').getContext('2d');
    charts.traffic = new Chart(trafficCtx, {
        type: 'line',
        data: {
            labels: data.timeline || [],
            datasets: [{
                label: 'Requests',
                data: data.request_counts || [],
                borderColor: 'rgb(59, 130, 246)',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true } }
        }
    });

    // Status Chart
    const statusCtx = document.getElementById('statusChart').getContext('2d');
    charts.status = new Chart(statusCtx, {
        type: 'doughnut',
        data: {
            labels: ['2xx Success', '3xx Redirect', '4xx Client Error', '5xx Server Error'],
            datasets: [{
                data: [
                    data.status_2xx || 0,
                    data.status_3xx || 0,
                    data.status_4xx || 0,
                    data.status_5xx || 0
                ],
                backgroundColor: [
                    'rgba(34, 197, 94, 0.8)',
                    'rgba(59, 130, 246, 0.8)',
                    'rgba(251, 191, 36, 0.8)',
                    'rgba(239, 68, 68, 0.8)'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false
        }
    });

    // Endpoints Chart
    const endCtx = document.getElementById('endpointsChart').getContext('2d');
    charts.endpoints = new Chart(endCtx, {
        type: 'bar',
        data: {
            labels: (data.top_endpoints || []).slice(0, 10).map(e => e.path || 'Unknown'),
            datasets: [{
                label: 'Requests',
                data: (data.top_endpoints || []).slice(0, 10).map(e => e.count || 0),
                backgroundColor: 'rgba(251, 146, 60, 0.8)'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true } },
            indexAxis: 'y'
        }
    });

    // Methods Chart
    const methodCtx = document.getElementById('methodsChart').getContext('2d');
    charts.methods = new Chart(methodCtx, {
        type: 'pie',
        data: {
            labels: ['GET', 'POST', 'PUT', 'DELETE', 'PATCH'],
            datasets: [{
                data: [
                    data.method_get || 0,
                    data.method_post || 0,
                    data.method_put || 0,
                    data.method_delete || 0,
                    data.method_patch || 0
                ],
                backgroundColor: [
                    'rgba(59, 130, 246, 0.8)',
                    'rgba(34, 197, 94, 0.8)',
                    'rgba(251, 191, 36, 0.8)',
                    'rgba(239, 68, 68, 0.8)',
                    'rgba(147, 51, 234, 0.8)'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false
        }
    });
}

function updateEndpointsTable(endpoints) {
    const tbody = document.getElementById('endpointsTable');
    if (endpoints.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="px-6 py-4 text-center text-tr-muted">No data available</td></tr>';
        return;
    }

    tbody.innerHTML = endpoints.slice(0, 10).map(e => `
        <tr>
            <td class="px-6 py-4 text-sm text-tr-ink">${e.path || 'N/A'}</td>
            <td class="px-6 py-4 text-sm text-tr-ink">${(e.count || 0).toLocaleString()}</td>
            <td class="px-6 py-4 text-sm text-tr-ink">${(e.avg_response || 0).toFixed(2)}</td>
        </tr>
    `).join('');
}

document.addEventListener('DOMContentLoaded', function() {
    loadData();
    document.getElementById('hoursFilter').addEventListener('change', loadData);
});
</script>
@endpush
@endsection
