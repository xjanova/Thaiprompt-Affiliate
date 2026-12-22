{{-- ประวัติการโพสดวงรายวัน — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'ประวัติโพส - '.$campaign->name)

@section('content')
@php
    $totalPosts = $posts->total();
    $postedCount = $campaign->posts()->posted()->count();
    $failedCount = $campaign->posts()->where('status', 'failed')->count();
    $pendingCount = $campaign->posts()->where('status', 'pending')->count();
    $postStatusMeta = [
        'posted' => ['success', 'fa-circle-check', 'โพสแล้ว'],
        'posting' => ['info', 'fa-spinner', 'กำลังโพส'],
        'pending' => ['warning', 'fa-clock', 'รอ'],
        'failed' => ['danger', 'fa-circle-xmark', 'ล้มเหลว'],
    ];
@endphp

<x-royal.page-header title="ประวัติการโพส" icon="fa-clock-rotate-left" :sub="'แคมเปญ: '.$campaign->name" :back="route('admin.fortune.horoscope.index')">
    <a href="{{ route('admin.fortune.horoscope.content-history', $campaign) }}" class="tr-btn"><i class="fas fa-robot" aria-hidden="true"></i> ดูเนื้อหา</a>
    <form action="{{ route('admin.fortune.horoscope.publish-now', $campaign) }}" method="POST" data-once data-confirm="ต้องการโพสเนื้อหาทันทีหรือไม่?">
        @csrf
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> โพสทันที</button>
    </form>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($totalPosts), 'icon' => 'fa-layer-group'],
        ['label' => 'สำเร็จ', 'value' => number_format($postedCount), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ล้มเหลว', 'value' => number_format($failedCount), 'icon' => 'fa-circle-xmark', 'tone' => 'danger'],
        ['label' => 'รอดำเนินการ', 'value' => number_format($pendingCount), 'icon' => 'fa-clock', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        @if($posts->isEmpty())
            <x-royal.empty title="ยังไม่มีประวัติการโพส" text='สร้างเนื้อหาแล้วกด "โพสทันที" หรือรอ scheduler ทำงาน' />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th>แพลตฟอร์ม</th><th>สถานะ</th><th>เนื้อหา</th><th>โพสเมื่อ</th><th>ลิงก์</th></tr></thead>
                    <tbody>
                        @foreach($posts as $post)
                            @php [$tone, $icon, $label] = $postStatusMeta[$post->status] ?? ['neutral', 'fa-circle-info', $post->status]; @endphp
                            <tr>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $post->target_date ? $post->target_date->format('d/m/Y') : '-' }}</td>
                                <td data-label="แพลตฟอร์ม">
                                    @if($post->platform === 'facebook')<span class="tr-pill"><i class="fab fa-facebook" aria-hidden="true"></i> Facebook</span>
                                    @elseif($post->platform === 'line')<span class="tr-pill"><i class="fab fa-line" aria-hidden="true"></i> LINE</span>
                                    @else{{ $post->platform }}@endif
                                </td>
                                <td data-label="สถานะ">
                                    <span>
                                        <x-royal.status :tone="$tone" :icon="$icon" :label="$label" />
                                        @if($post->error_message)<span class="sub text-tr-danger" title="{{ $post->error_message }}">{{ \Illuminate\Support\Str::limit($post->error_message, 40) }}</span>@endif
                                    </span>
                                </td>
                                <td data-label="เนื้อหา" title="{{ $post->post_content }}">
                                    <span>{{ \Illuminate\Support\Str::limit($post->post_content, 80) }}
                                    @if(! empty($post->image_urls))<span class="sub"><i class="fas fa-image" aria-hidden="true"></i> {{ count($post->image_urls) }} รูป</span>@endif</span>
                                </td>
                                <td data-label="โพสเมื่อ">
                                    @if($post->published_at)
                                        <span>{{ $post->published_at->format('d/m/Y') }}<span class="sub">{{ $post->published_at->format('H:i:s') }}</span></span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td data-label="ลิงก์">
                                    @if($post->platform_post_url)
                                        <a href="{{ $post->platform_post_url }}" target="_blank" rel="noopener" class="tr-link">ดูโพส</a>
                                    @elseif($post->platform_post_id)
                                        <span class="tr-code">{{ \Illuminate\Support\Str::limit($post->platform_post_id, 15) }}</span>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($posts->hasPages())<div class="p-4">{{ $posts->links('components.royal.pagination') }}</div>@endif
        @endif
    </section>
</div>
@endsection
