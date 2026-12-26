{{-- แคมเปญโพสดวงรายวันอัตโนมัติ — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'ดวงรายวันอัตโนมัติ')

@section('content')
@php
    $statusMeta = [
        'draft' => ['neutral', 'fa-pen'],
        'active' => ['success', 'fa-circle-check'],
        'paused' => ['warning', 'fa-pause'],
        'cancelled' => ['danger', 'fa-ban'],
    ];
    $curStatus = request('status', '');
@endphp

<x-royal.page-header title="ดวงรายวันอัตโนมัติ" icon="fa-calendar-day" sub="AI สร้างดวงรายวัน แล้วโพสลง Facebook / LINE ตามเวลา">
    <a href="{{ route('admin.fortune.horoscope.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแคมเปญใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'แคมเปญทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-list-check'],
        ['label' => 'กำลังทำงาน', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'เนื้อหาวันนี้', 'value' => number_format($stats['contents_today']), 'icon' => 'fa-robot'],
        ['label' => 'โพสวันนี้', 'value' => number_format($stats['posts_today']), 'icon' => 'fa-paper-plane'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.horoscope.index')" search="search" placeholder="ค้นหาแคมเปญ...">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">สถานะทั้งหมด</option>
                <option value="draft" @selected($curStatus === 'draft')>แบบร่าง</option>
                <option value="active" @selected($curStatus === 'active')>กำลังทำงาน</option>
                <option value="paused" @selected($curStatus === 'paused')>หยุดชั่วคราว</option>
                <option value="cancelled" @selected($curStatus === 'cancelled')>ยกเลิก</option>
            </select>
        </x-royal.toolbar>

        @if($campaigns->isEmpty())
            <x-royal.empty title="ยังไม่มีแคมเปญ" text="สร้างแคมเปญใหม่เพื่อเริ่มโพสดวงรายวันอัตโนมัติ">
                <a href="{{ route('admin.fortune.horoscope.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแคมเปญแรก</a>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แคมเปญ</th><th>แพลตฟอร์ม</th><th>เวลาโพส</th><th>สถานะ</th><th class="num">เนื้อหา / โพส</th><th>โพสล่าสุด</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($campaigns as $campaign)
                            @php [$tone, $icon] = $statusMeta[$campaign->status] ?? ['neutral', 'fa-circle-info']; @endphp
                            <tr>
                                <td data-label="แคมเปญ">
                                    <span>
                                        <b>{{ $campaign->name }}</b>
                                        @if($campaign->description)<span class="sub">{{ \Illuminate\Support\Str::limit($campaign->description, 60) }}</span>@endif
                                        @if($campaign->last_error)<span class="sub text-tr-danger" title="{{ $campaign->last_error }}"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($campaign->last_error, 40) }}</span>@endif
                                    </span>
                                </td>
                                <td data-label="แพลตฟอร์ม">
                                    <span class="inline-flex flex-wrap gap-1">
                                        @if($campaign->post_to_facebook)<span class="tr-pill"><i class="fab fa-facebook" aria-hidden="true"></i> Facebook</span>@endif
                                        @if($campaign->post_to_line)<span class="tr-pill"><i class="fab fa-line" aria-hidden="true"></i> LINE</span>@endif
                                        @if(! $campaign->post_to_facebook && ! $campaign->post_to_line)<span class="tr-hint">ยังไม่ตั้ง</span>@endif
                                    </span>
                                </td>
                                <td data-label="เวลาโพส"><span class="tr-num">{{ $campaign->schedule_time ?? '06:00' }}<span class="sub">{{ $campaign->timezone ?? 'Asia/Bangkok' }}</span></span></td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tone" :icon="$icon" :label="$campaign->status_label" /></td>
                                <td data-label="เนื้อหา / โพส" class="num">{{ number_format($campaign->contents_count) }} / {{ number_format($campaign->posts_count) }}</td>
                                <td data-label="โพสล่าสุด">
                                    @if($campaign->last_posted_at)
                                        <span>{{ $campaign->last_posted_at->format('d/m/Y') }}<span class="sub">{{ $campaign->last_posted_at->format('H:i') }} น.</span></span>
                                    @else
                                        <span class="tr-hint">ยังไม่เคยโพส</span>
                                    @endif
                                </td>
                                <td class="act">
                                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                                        <a href="{{ route('admin.fortune.horoscope.edit', $campaign) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                        <a href="{{ route('admin.fortune.horoscope.content-history', $campaign) }}" class="tr-btn tr-btn-sm" title="ดูเนื้อหา" aria-label="ดูเนื้อหา"><i class="fas fa-robot" aria-hidden="true"></i></a>
                                        <a href="{{ route('admin.fortune.horoscope.post-history', $campaign) }}" class="tr-btn tr-btn-sm" title="ประวัติโพส" aria-label="ประวัติโพส"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i></a>
                                        @if($campaign->status === 'active')
                                            <form action="{{ route('admin.fortune.horoscope.pause', $campaign) }}" method="POST" data-once>
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm" title="หยุดชั่วคราว" aria-label="หยุดชั่วคราว"><i class="fas fa-pause" aria-hidden="true"></i></button>
                                            </form>
                                        @else
                                            <form action="{{ route('admin.fortune.horoscope.activate', $campaign) }}" method="POST" data-once>
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm" title="เปิดใช้งาน" aria-label="เปิดใช้งาน"><i class="fas fa-play" aria-hidden="true"></i></button>
                                            </form>
                                        @endif
                                        <form action="{{ route('admin.fortune.horoscope.generate-now', $campaign) }}" method="POST" data-once data-confirm="ต้องการสร้างเนื้อหา AI ทันทีหรือไม่? อาจใช้เวลา 2-5 นาที">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="สร้างเนื้อหา AI ทันที" aria-label="สร้างเนื้อหา AI ทันที"><i class="fas fa-bolt" aria-hidden="true"></i></button>
                                        </form>
                                        <form action="{{ route('admin.fortune.horoscope.publish-now', $campaign) }}" method="POST" data-once data-confirm="ต้องการโพสเนื้อหาทันทีหรือไม่?">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="โพสทันที" aria-label="โพสทันที"><i class="fas fa-paper-plane" aria-hidden="true"></i></button>
                                        </form>
                                        <form action="{{ route('admin.fortune.horoscope.destroy', $campaign) }}" method="POST" data-confirm="ยืนยันลบแคมเปญ {{ $campaign->name }}?" data-confirm-tone="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($campaigns->hasPages())<div class="p-4">{{ $campaigns->withQueryString()->links('components.royal.pagination') }}</div>@endif
        @endif
    </section>
</div>
@endsection
