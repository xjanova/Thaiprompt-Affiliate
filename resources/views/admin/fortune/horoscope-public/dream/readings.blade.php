{{-- ผลทำนายฝัน — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'ผลทำนายฝัน')

@section('content')
<x-royal.page-header title="ผลทำนายฝัน" icon="fa-list-check" sub="ผลทำนายฝันที่ AI ตอบผู้ใช้ทั้งหมด" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-cloud-moon'],
        ['label' => 'วันนี้', 'value' => number_format($stats['today']), 'icon' => 'fa-calendar-day'],
        ['label' => 'ใช้ฟรี', 'value' => number_format($stats['free']), 'icon' => 'fa-gift'],
        ['label' => 'ยอดเข้าชมรวม', 'value' => number_format($stats['views']), 'icon' => 'fa-eye'],
    ]" />

    <section class="tr-card">
        @include('admin.fortune.horoscope-public.dream._tabs', ['current' => 'readings'])
        <x-royal.toolbar :action="route('admin.fortune.horoscope-public.dream.readings')" search="search" placeholder="ค้นหาตามเรื่องฝัน" />
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>เลขที่</th><th>เรื่องฝัน</th><th class="num">คำสำคัญ</th><th>เลขเด็ด</th><th>AI</th><th class="num">เข้าชม</th><th>วันที่</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($readings as $reading)
                        <tr>
                            <td data-label="เลขที่"><a class="tr-link" href="{{ route('admin.fortune.horoscope-public.dream.readings.show', $reading) }}">#{{ $reading->id }}</a></td>
                            <td data-label="เรื่องฝัน">{{ Str::limit($reading->dream_description, 60) }}</td>
                            <td data-label="คำสำคัญ" class="num">{{ count($reading->matched_keywords ?? []) }}</td>
                            <td data-label="เลขเด็ด" class="tr-num">{{ ! empty($reading->lucky_numbers) ? implode(' · ', array_slice($reading->lucky_numbers, 0, 3)) : '—' }}</td>
                            <td data-label="AI">{{ $reading->ai_provider_used ?? '—' }}</td>
                            <td data-label="เข้าชม" class="num">{{ number_format($reading->view_count) }}</td>
                            <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $reading->created_at->format('d/m/Y') }}<span class="sub">{{ $reading->created_at->format('H:i') }} น.</span></span></td>
                            <td class="act">
                                <a href="{{ route('admin.fortune.horoscope-public.dream.readings.show', $reading) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.fortune.horoscope-public.dream.readings.destroy', $reading) }}" method="POST" class="inline"
                                      data-confirm="ลบผลทำนาย #{{ $reading->id }}?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty title="ยังไม่มีผลทำนายฝัน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $readings->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
