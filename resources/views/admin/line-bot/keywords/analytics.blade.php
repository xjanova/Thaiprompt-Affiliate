@extends('layouts.admin-v3')

@section('title', 'Keyword Analytics & Performance')

@section('content')
<div class="container-fluid">
    {{-- Header --}}
    <div class="mb-8">
        <a href="{{ route('admin.line-bot.keywords.index') }}" class="text-tr-gold-ink hover:text-tr-gold-ink mb-4 inline-block">
            <i class="fas fa-arrow-left mr-2"></i>กลับไปยังรายการ Keywords
        </a>
        <h1 class="text-2xl font-bold text-tr-ink">📊 Keyword Analytics & Performance</h1>
        <p class="text-tr-muted mt-2">วิเคราะห์การใช้งาน Keywords และประสิทธิภาพของ Hybrid Bot</p>
    </div>

    {{-- Statistics Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
        {{-- Total Keywords --}}
        <div class="p-6 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">Keywords ทั้งหมด</p>
                    <h3 class="text-3xl font-bold text-tr-ink">{{ $stats['total_keywords'] }}</h3>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-info-soft">
                    <i class="fas fa-key text-tr-info text-xl"></i>
                </div>
            </div>
        </div>

        {{-- Active Keywords --}}
        <div class="p-6 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">ใช้งานอยู่</p>
                    <h3 class="text-3xl font-bold text-tr-ink">{{ $stats['active_keywords'] }}</h3>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-success-soft">
                    <i class="fas fa-check-circle text-tr-success text-xl"></i>
                </div>
            </div>
        </div>

        {{-- Avg Priority --}}
        <div class="p-6 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">Average Priority</p>
                    <h3 class="text-3xl font-bold text-tr-ink">{{ number_format($stats['avg_priority'], 1) }}</h3>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-raised">
                    <i class="fas fa-arrow-up text-tr-gold-ink text-xl"></i>
                </div>
            </div>
        </div>

        {{-- Categories --}}
        <div class="p-6 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">หมวดหมู่</p>
                    <h3 class="text-3xl font-bold text-tr-ink">{{ $stats['by_category']->count() }}</h3>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-warning-soft">
                    <i class="fas fa-th text-tr-warning text-xl"></i>
                </div>
            </div>
        </div>

        {{-- Response Types --}}
        <div class="p-6 tr-card">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-sm text-tr-muted mb-1">ประเภทการตอบ</p>
                    <h3 class="text-3xl font-bold text-tr-ink">{{ $stats['by_response_type']->count() }}</h3>
                </div>
                <div class="w-12 h-12 rounded-lg flex items-center justify-center bg-tr-raised">
                    <i class="fas fa-reply text-tr-gold-ink text-xl"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts Section --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 mb-8">
        {{-- Category Distribution --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-pie-chart mr-2 text-tr-info"></i>Keywords by Category
            </h2>
            <div class="aspect-square">
                <canvas id="categoryChart"></canvas>
            </div>
            <div class="mt-4 space-y-2">
                @foreach($stats['by_category'] as $category => $count)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-tr-muted">{{ ucfirst($category) }}</span>
                        <span class="font-bold text-tr-ink">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Response Type Distribution --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-chart-bar mr-2 text-tr-success"></i>Response Types
            </h2>
            <div class="aspect-square">
                <canvas id="responseTypeChart"></canvas>
            </div>
            <div class="mt-4 space-y-2">
                @foreach($stats['by_response_type'] as $type => $count)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-tr-muted">{{ ucfirst($type) }}</span>
                        <span class="font-bold text-tr-ink">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Priority Distribution --}}
        <div class="p-8 tr-card">
            <h2 class="text-xl font-bold text-tr-ink mb-6">
                <i class="fas fa-bar-chart mr-2 text-tr-gold-ink"></i>Priority Distribution
            </h2>
            <div class="aspect-square">
                <canvas id="priorityChart"></canvas>
            </div>
            <div class="mt-4 space-y-2">
                @foreach($priorityData['labels'] as $key => $label)
                    <div class="flex items-center justify-between text-sm">
                        <span class="text-tr-muted">{{ $label }}</span>
                        <span class="font-bold text-tr-ink">{{ $priorityData['data'][$key] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Import/Export Section --}}
    <div class="p-8 mb-8 tr-card">
        <h2 class="text-xl font-bold text-tr-ink mb-6">
            <i class="fas fa-exchange-alt mr-2 text-tr-info"></i>Import/Export Keywords
        </h2>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
            {{-- Export --}}
            <div>
                <h3 class="text-lg font-semibold text-tr-ink mb-4">📥 Export Keywords</h3>
                <p class="text-tr-muted mb-4">บันทึก Keywords ทั้งหมดเป็นไฟล์ JSON</p>
                <a href="{{ route('admin.line-bot.keywords.export') }}"
                   class="inline-block px-6 py-3 text-white font-bold rounded-lg transition bg-tr-success-fill">
                    <i class="fas fa-download mr-2"></i>Export JSON
                </a>
            </div>

            {{-- Import --}}
            <div>
                <h3 class="text-lg font-semibold text-tr-ink mb-4">📤 Import Keywords</h3>
                <p class="text-tr-muted mb-4">นำเข้า Keywords จากไฟล์ JSON</p>
                <form method="POST" action="{{ route('admin.line-bot.keywords.import') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <input type="file" name="file" accept=".json" required
                        class="block w-full px-4 py-3 rounded-lg border border-tr-field">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="skip_existing" value="1" class="w-4 h-4">
                        <span class="text-tr-ink">ข้ามถ้า Keyword มีอยู่แล้ว</span>
                    </label>
                    <button type="submit" class="px-6 py-3 font-bold rounded-lg transition bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-upload mr-2"></i>Import JSON
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- Keywords List for Cloning --}}
    <div class="p-8 tr-card">
        <h2 class="text-xl font-bold text-tr-ink mb-6">
            <i class="fas fa-list mr-2 text-tr-info"></i>Keywords List
        </h2>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="border-b border-tr-border bg-tr-raised">
                    <tr>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">Keyword</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">Category</th>
                        <th class="px-6 py-4 text-center text-sm font-semibold text-tr-ink">Priority</th>
                        <th class="px-6 py-4 text-center text-sm font-semibold text-tr-ink">Status</th>
                        <th class="px-6 py-4 text-right text-sm font-semibold text-tr-ink">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($keywords as $keyword)
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-6 py-4 font-semibold text-tr-ink">{{ $keyword->keyword }}</td>
                            <td class="px-6 py-4">
                                <span class="px-3 py-1 rounded-full text-xs font-semibold @if($keyword->category === 'faq') text-tr-info bg-tr-info-soft @elseif($keyword->category === 'support') text-tr-warning bg-tr-warning-soft @elseif($keyword->category === 'product') text-tr-success bg-tr-success-soft @else text-tr-ink bg-tr-sunken @endif">
                                    {{ ucfirst($keyword->category) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                <span class="font-bold text-tr-ink">{{ $keyword->priority }}</span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                @if($keyword->is_active)
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                        ✓ Active
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                        ✗ Inactive
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-right">
                                <a href="{{ route('admin.line-bot.keywords.clone', $keyword) }}"
                                   class="px-4 py-2 text-tr-gold-ink rounded-lg hover:bg-tr-raised transition text-sm font-semibold inline-block bg-tr-raised">
                                    <i class="fas fa-clone mr-1"></i>Clone
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center text-tr-muted">
                                ไม่มี Keywords
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Category Chart
    const categoryCtx = document.getElementById('categoryChart').getContext('2d');
    new Chart(categoryCtx, {
        type: 'doughnut',
        data: {
            labels: @json($categoryData['labels']),
            datasets: [{
                data: @json($categoryData['data']),
                backgroundColor: [
                    '#06B6D4',
                    '#FBBF24',
                    '#10B981',
                    '#8B5CF6',
                ],
                borderColor: ['#ffffff', '#ffffff', '#ffffff', '#ffffff'],
                borderWidth: 2,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false,
                }
            }
        }
    });

    // Response Type Chart
    const responseTypeCtx = document.getElementById('responseTypeChart').getContext('2d');
    new Chart(responseTypeCtx, {
        type: 'bar',
        data: {
            labels: @json($responseTypeData['labels']),
            datasets: [{
                label: 'Count',
                data: @json($responseTypeData['data']),
                backgroundColor: '#10B981',
                borderColor: '#059669',
                borderWidth: 2,
                borderRadius: 8,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: {
                legend: {
                    display: false,
                }
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 1,
                    }
                }
            }
        }
    });

    // Priority Chart
    const priorityCtx = document.getElementById('priorityChart').getContext('2d');
    new Chart(priorityCtx, {
        type: 'doughnut',
        data: {
            labels: @json($priorityData['labels']),
            datasets: [{
                data: @json($priorityData['data']),
                backgroundColor: [
                    '#EF4444',
                    '#F59E0B',
                    '#10B981',
                ],
                borderColor: ['#ffffff', '#ffffff', '#ffffff'],
                borderWidth: 2,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false,
                }
            }
        }
    });
</script>
@endsection
