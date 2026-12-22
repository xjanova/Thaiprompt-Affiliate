{{--
    รายงานภาพรวมผู้บริหาร (Executive Summary)
    แสดงข้อมูลสรุปทุกระบบพร้อมกราฟและ Export
--}}
@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'รายงานภาพรวมผู้บริหาร')

@section('content')
<div x-data="executiveReport()" class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <nav class="flex mb-3" aria-label="Breadcrumb">
                        <ol class="inline-flex items-center space-x-2">
                            <li><a href="{{ route('admin.unified-reports.index') }}"
                                   class="text-tr-muted hover:text-tr-info">
                                ศูนย์รายงาน</a></li>
                            <li><span class="text-tr-muted">/</span></li>
                            <li class="text-tr-ink font-medium">ภาพรวมผู้บริหาร</li>
                        </ol>
                    </nav>
                    <h1 class="text-2xl font-bold text-tr-ink">
                        {{ $pageTitle ?? 'รายงานภาพรวมผู้บริหาร' }}
                    </h1>
                    <p class="mt-2 text-tr-muted">
                        ช่วงเวลา: {{ $summary['period']['start'] ?? '-' }} ถึง {{ $summary['period']['end'] ?? '-' }}
                    </p>
                </div>

                {{-- Controls --}}
                <div class="flex flex-wrap gap-3">
                    {{-- Period Selector --}}
                    <select x-model="selectedPeriod" @change="changePeriod()"
                            class="px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        <option value="today">วันนี้</option>
                        <option value="week">7 วันที่ผ่านมา</option>
                        <option value="month" selected>30 วันที่ผ่านมา</option>
                        <option value="quarter">3 เดือนที่ผ่านมา</option>
                        <option value="year">1 ปีที่ผ่านมา</option>
                    </select>

                    {{-- Export Buttons --}}
                    <div class="flex gap-2">
                        <a href="{{ route('admin.unified-reports.export', ['type' => 'executive', 'period' => $period]) }}"
                           class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white font-medium rounded-lg shadow transition-colors bg-tr-success-fill">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            Excel
                        </a>
                        <a href="{{ route('admin.unified-reports.export-csv', ['type' => 'executive', 'period' => $period]) }}"
                           class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken font-medium rounded-lg shadow transition-colors bg-tr-surface border border-tr-border text-tr-ink">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                            CSV
                        </a>
                    </div>
                </div>
            </div>
        </div>

        {{-- Quick Stats Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
            {{-- Total Users --}}
            <div class="rounded-xl p-6 border border-tr-border transform transition-all duration-300 bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">ผู้ใช้ทั้งหมด</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">
                            {{ number_format($summary['users']['total'] ?? 0) }}
                        </p>
                        <p class="text-sm text-tr-success mt-1">
                            +{{ number_format($summary['users']['new'] ?? 0) }} ใหม่
                        </p>
                    </div>
                    <div class="w-14 h-14 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-7 h-7 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                    </div>
                </div>
            </div>

            {{-- Total Revenue --}}
            <div class="rounded-xl p-6 border border-tr-border transform transition-all duration-300 bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">รายได้รวม</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">
                            ฿{{ number_format($summary['revenue']['total'] ?? 0, 2) }}
                        </p>
                        <p class="text-sm text-tr-muted mt-1">ในช่วงเวลานี้</p>
                    </div>
                    <div class="w-14 h-14 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-7 h-7 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
            </div>

            {{-- MLM Affiliates --}}
            <div class="rounded-xl p-6 border border-tr-border transform transition-all duration-300 bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">สมาชิกสายงาน</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">
                            {{ number_format($summary['mlm']['total_affiliates'] ?? 0) }}
                        </p>
                        <p class="text-sm text-tr-success mt-1">
                            +{{ number_format($summary['mlm']['new_affiliates'] ?? 0) }} ใหม่
                        </p>
                    </div>
                    <div class="w-14 h-14 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-7 h-7 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                </div>
            </div>

            {{-- Orders --}}
            <div class="rounded-xl p-6 border border-tr-border transform transition-all duration-300 bg-tr-surface">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-tr-muted">คำสั่งซื้อ</p>
                        <p class="text-3xl font-bold text-tr-ink mt-2">
                            {{ number_format($summary['ecommerce']['total_orders'] ?? 0) }}
                        </p>
                        <p class="text-sm text-tr-muted mt-1">
                            {{ number_format($summary['ecommerce']['completed_orders'] ?? 0) }} สำเร็จ
                        </p>
                    </div>
                    <div class="w-14 h-14 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                        <svg class="w-7 h-7 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                </div>
            </div>
        </div>

        {{-- Charts Section --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
            {{-- Revenue Trend Chart --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-tr-success" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                    </svg>
                    แนวโน้มรายได้
                </h3>
                <div class="h-72">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            {{-- Users Trend Chart --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    แนวโน้มผู้ใช้ใหม่
                </h3>
                <div class="h-72">
                    <canvas id="usersChart"></canvas>
                </div>
            </div>
        </div>

        {{-- Revenue Breakdown --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">
            {{-- Revenue by Source --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">รายได้ตามแหล่ง</h3>
                <div class="h-64">
                    <canvas id="revenueSourceChart"></canvas>
                </div>
            </div>

            {{-- Commission Summary --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">คอมมิชชั่นสายงาน</h3>
                <div class="space-y-4">
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-muted">คอมมิชชั่นรวม</span>
                        <span class="font-semibold text-tr-ink">
                            ฿{{ number_format($summary['mlm']['total_commissions'] ?? 0, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-success-soft">
                        <span class="text-tr-success">จ่ายแล้ว</span>
                        <span class="font-semibold text-tr-success">
                            ฿{{ number_format($summary['mlm']['paid_commissions'] ?? 0, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-warning-soft">
                        <span class="text-tr-warning">รอจ่าย</span>
                        <span class="font-semibold text-tr-warning">
                            ฿{{ number_format($summary['mlm']['pending_commissions'] ?? 0, 2) }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- Wallet Summary --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">กระเป๋าเงิน</h3>
                <div class="space-y-4">
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-sunken">
                        <span class="text-tr-muted">ยอดคงเหลือรวม</span>
                        <span class="font-semibold text-tr-ink">
                            ฿{{ number_format($summary['wallet']['total_balance'] ?? 0, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-info-soft">
                        <span class="text-tr-info">ฝากรวม</span>
                        <span class="font-semibold text-tr-info">
                            ฿{{ number_format($summary['wallet']['total_deposits'] ?? 0, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-danger-soft">
                        <span class="text-tr-danger">ถอนรวม</span>
                        <span class="font-semibold text-tr-danger">
                            ฿{{ number_format($summary['wallet']['total_withdrawals'] ?? 0, 2) }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-lg bg-tr-raised">
                        <span class="text-tr-gold-ink">Net Flow</span>
                        <span class="font-semibold text-tr-gold-ink">
                            ฿{{ number_format($summary['wallet']['net_flow'] ?? 0, 2) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Detailed Tables --}}
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- System Summary Table --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">สรุปตามระบบ</h3>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead>
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase">ระบบ</th>
                                <th class="px-4 py-3 text-right text-xs font-medium text-tr-muted uppercase">รายได้</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line">
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-ink">E-commerce</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-ink">
                                    ฿{{ number_format($summary['revenue']['ecommerce'] ?? 0, 2) }}
                                </td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-ink">โรงแรม</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-ink">
                                    ฿{{ number_format($summary['revenue']['hotel'] ?? 0, 2) }}
                                </td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-ink">POS</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-ink">
                                    ฿{{ number_format($summary['revenue']['pos'] ?? 0, 2) }}
                                </td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-ink">บริการ</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-ink">
                                    ฿{{ number_format($summary['revenue']['service'] ?? 0, 2) }}
                                </td>
                            </tr>
                            <tr class="font-semibold bg-tr-sunken">
                                <td class="px-4 py-3 text-sm text-tr-ink">รวมทั้งหมด</td>
                                <td class="px-4 py-3 text-sm text-right text-tr-info">
                                    ฿{{ number_format($summary['revenue']['total'] ?? 0, 2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Other Systems Status --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4">ระบบอื่นๆ</h3>
                <div class="space-y-4">
                    {{-- AI Bot --}}
                    <div class="flex items-center justify-between p-4 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised">
                                <svg class="w-5 h-5 text-tr-gold-ink" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <div>
                                <p class="font-medium text-tr-ink">AI Bot</p>
                                <p class="text-sm text-tr-muted">
                                    {{ $summary['ai_bot']['total_bots'] ?? 0 }} bots
                                </p>
                            </div>
                        </div>
                        <span class="text-sm font-medium text-tr-success">
                            {{ $summary['ai_bot']['active_bots'] ?? 0 }} active
                        </span>
                    </div>

                    {{-- Hotel --}}
                    <div class="flex items-center justify-between p-4 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-info-soft">
                                <svg class="w-5 h-5 text-tr-info" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                </svg>
                            </div>
                            <div>
                                <p class="font-medium text-tr-ink">โรงแรม</p>
                                <p class="text-sm text-tr-muted">
                                    {{ $summary['hotel']['total_bookings'] ?? 0 }} การจอง
                                </p>
                            </div>
                        </div>
                        <span class="text-sm font-medium text-tr-muted">
                            ฿{{ number_format($summary['hotel']['total_revenue'] ?? 0, 0) }}
                        </span>
                    </div>

                    {{-- POS --}}
                    <div class="flex items-center justify-between p-4 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                                <svg class="w-5 h-5 text-tr-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                            </div>
                            <div>
                                <p class="font-medium text-tr-ink">POS</p>
                                <p class="text-sm text-tr-muted">
                                    {{ $summary['pos']['total_transactions'] ?? 0 }} transactions
                                </p>
                            </div>
                        </div>
                        <span class="text-sm font-medium text-tr-muted">
                            ฿{{ number_format($summary['pos']['total_revenue'] ?? 0, 0) }}
                        </span>
                    </div>

                    {{-- Crypto --}}
                    <div class="flex items-center justify-between p-4 rounded-lg bg-tr-sunken">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                                <svg class="w-5 h-5 text-tr-warning" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div>
                                <p class="font-medium text-tr-ink">Crypto/TPIX</p>
                                <p class="text-sm text-tr-muted">
                                    {{ $summary['crypto']['total_transactions'] ?? 0 }} transactions
                                </p>
                            </div>
                        </div>
                        <span class="text-sm font-medium text-tr-muted">
                            {{ number_format($summary['crypto']['total_volume'] ?? 0, 4) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Footer --}}
        <div class="mt-8 text-center text-sm text-tr-muted">
            รายงานสร้างเมื่อ: {{ $summary['generated_at'] ?? now()->toIso8601String() }}
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
function executiveReport() {
    return {
        selectedPeriod: '{{ $period }}',

        init() {
            this.initCharts();
        },

        changePeriod() {
            window.location.href = '{{ route("admin.unified-reports.executive") }}?period=' + this.selectedPeriod;
        },

        initCharts() {
            // Revenue Trend Chart
            const revenueTrends = @json($trends['revenue'] ?? []);
            const revenueCtx = document.getElementById('revenueChart');
            if (revenueCtx && revenueTrends.length > 0) {
                new Chart(revenueCtx, {
                    type: 'line',
                    data: {
                        labels: revenueTrends.map(item => item.date),
                        datasets: [{
                            label: 'รายได้',
                            data: revenueTrends.map(item => item.total),
                            borderColor: '#10B981',
                            backgroundColor: 'rgba(16, 185, 129, 0.1)',
                            fill: true,
                            tension: 0.4,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    callback: function(value) {
                                        return '฿' + value.toLocaleString();
                                    }
                                }
                            }
                        }
                    }
                });
            }

            // Users Trend Chart
            const userTrends = @json($trends['users'] ?? []);
            const usersCtx = document.getElementById('usersChart');
            if (usersCtx && userTrends.length > 0) {
                new Chart(usersCtx, {
                    type: 'bar',
                    data: {
                        labels: userTrends.map(item => item.date),
                        datasets: [{
                            label: 'ผู้ใช้ใหม่',
                            data: userTrends.map(item => item.count),
                            backgroundColor: 'rgba(79, 70, 229, 0.8)',
                            borderRadius: 8,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true
                            }
                        }
                    }
                });
            }

            // Revenue Source Chart (Doughnut)
            const revenueSourceCtx = document.getElementById('revenueSourceChart');
            if (revenueSourceCtx) {
                const revenueData = @json($summary['revenue'] ?? []);
                new Chart(revenueSourceCtx, {
                    type: 'doughnut',
                    data: {
                        labels: ['E-commerce', 'โรงแรม', 'POS', 'บริการ'],
                        datasets: [{
                            data: [
                                revenueData.ecommerce || 0,
                                revenueData.hotel || 0,
                                revenueData.pos || 0,
                                revenueData.service || 0
                            ],
                            backgroundColor: [
                                '#6366F1',
                                '#10B981',
                                '#F59E0B',
                                '#EC4899'
                            ],
                            borderWidth: 0,
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '60%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    padding: 20,
                                    usePointStyle: true,
                                }
                            }
                        }
                    }
                });
            }
        }
    }
}
</script>
@endpush
@endsection
