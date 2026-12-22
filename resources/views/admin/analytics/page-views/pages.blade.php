{{--
/**
 * หน้ารายละเอียด Pages Analytics
 */
--}}

@extends('layouts.admin-v3')

@section('title', 'Page Views - รายละเอียดหน้า')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <span class="text-3xl">📄</span>
                รายละเอียดหน้าที่เข้าชม
            </h1>
            <p class="mt-2 text-tr-muted">
                สถิติการเข้าชมแยกตามแต่ละหน้า
            </p>
        </div>

        <div class="mt-4 md:mt-0 flex items-center gap-4">
            <select onchange="window.location.href = '?period=' + this.value"
                    class="px-4 py-2 border border-tr-field rounded-lg bg-tr-surface">
                <option value="today" {{ $period === 'today' ? 'selected' : '' }}>วันนี้</option>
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

    {{-- Table --}}
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-medium text-tr-muted uppercase">Path</th>
                        <th class="px-6 py-4 text-left text-xs font-medium text-tr-muted uppercase">Route</th>
                        <th class="px-6 py-4 text-right text-xs font-medium text-tr-muted uppercase">Views</th>
                        <th class="px-6 py-4 text-right text-xs font-medium text-tr-muted uppercase">Unique</th>
                        <th class="px-6 py-4 text-right text-xs font-medium text-tr-muted uppercase">Avg Time</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($pages as $page)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4">
                            <span class="text-sm font-medium text-tr-ink">{{ $page->path }}</span>
                        </td>
                        <td class="px-6 py-4">
                            <span class="text-sm text-tr-muted">{{ $page->route_name ?? '-' }}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <span class="text-sm font-semibold text-tr-info">{{ number_format($page->views) }}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <span class="text-sm text-tr-muted">{{ number_format($page->unique_visitors) }}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <span class="text-sm text-tr-muted">{{ round($page->avg_response_time, 0) }} ms</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-tr-muted">
                            ไม่มีข้อมูล
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="px-6 py-4 border-t border-tr-border">
            {{ $pages->appends(['period' => $period])->links('components.royal.pagination') }}
        </div>
    </div>
</div>
@endsection
