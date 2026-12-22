@extends('layouts.admin-royal')

@section('title', 'การเข้าชมแยกตามหน้า')

@section('content')
<x-royal.page-header title="การเข้าชมแยกตามหน้า" icon="fa-file-lines" sub="เรียงจากเข้าชมมากที่สุด (ไม่นับบอต)" :back="route('admin.analytics.page-views.index', ['period' => $period])">
    @include('admin.analytics.page-views._period')
</x-royal.page-header>

<x-royal.card flush>
    <div class="tr-table-wrap">
        <table class="tr-table">
            <thead>
                <tr><th>Path</th><th>Route</th><th class="num">Views</th><th class="num">ผู้เข้าชมไม่ซ้ำ</th><th class="num">เวลาตอบสนองเฉลี่ย</th></tr>
            </thead>
            <tbody>
                @forelse($pages as $page)
                    <tr>
                        <td data-label="Path"><b class="break-all">{{ $page->path }}</b></td>
                        <td data-label="Route"><span class="break-all text-tr-muted">{{ $page->route_name ?? '—' }}</span></td>
                        <td data-label="Views" class="num">{{ number_format($page->views) }}</td>
                        <td data-label="ผู้เข้าชมไม่ซ้ำ" class="num">{{ number_format($page->unique_visitors) }}</td>
                        <td data-label="เวลาตอบสนองเฉลี่ย" class="num">{{ $page->avg_response_time === null ? '—' : number_format($page->avg_response_time).' ms' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="full"><x-royal.empty /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($pages->hasPages())
        <div class="px-5 py-4 border-t border-tr-border">
            {{ $pages->appends(['period' => $period])->links('components.royal.pagination') }}
        </div>
    @endif
</x-royal.card>
@endsection
