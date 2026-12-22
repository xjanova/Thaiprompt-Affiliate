@extends('layouts.admin-royal')

@section('title', 'ความพึงพอใจ Ticket')

@section('content')
{{-- ความพึงพอใจและ Feedback — คงลิงก์/ข้อมูลเดิม 100% --}}
@php
    $avg = (float) ($stats['average_rating'] ?? 0);
@endphp

<div class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="ความพึงพอใจและ Feedback" icon="fa-star" sub="ติดตามคะแนนและความคิดเห็นจากผู้ใช้งาน" />

    <x-royal.stats :items="[
        ['label' => 'คะแนนเฉลี่ย (เต็ม 5)', 'value' => number_format($avg, 1), 'icon' => 'fa-star', 'tone' => 'warning'],
        ['label' => 'จำนวนรีวิวทั้งหมด', 'value' => number_format($stats['total_ratings'] ?? 0), 'icon' => 'fa-comments'],
        ['label' => 'ความเร็วในการตอบ (เต็ม 5)', 'value' => number_format((float) ($stats['average_response_speed'] ?? 0), 1), 'icon' => 'fa-gauge-high', 'tone' => 'success'],
        ['label' => 'คุณภาพการแก้ปัญหา (เต็ม 5)', 'value' => number_format((float) ($stats['average_solution_quality'] ?? 0), 1), 'icon' => 'fa-circle-check', 'tone' => 'info'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'ratings'])

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['Ticket','ผู้ใช้','คะแนนรวม','ความเร็วตอบ','คุณภาพแก้ปัญหา','ความเป็นมิตร','ความคิดเห็น','วันที่'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($ratings as $rating)
                        <tr
                           >
                            {{-- Ticket --}}
                            <td data-label="Ticket">
                                <a href="{{ route('admin.tickets.show', $rating->ticket_id) }}"
                                   style="color:var(--deep1); font-weight:700; font-family:monospace; font-size:13px; text-decoration:none;">
                                    <i class="fas fa-ticket"></i> {{ $rating->ticket->ticket_number ?? '—' }}
                                </a>
                            </td>
                            {{-- ผู้ใช้ --}}
                            <td data-label="ผู้ใช้">
                                <div style="display:flex; align-items:center; gap:9px;">
                                    <span class="tp-tile" style="width:30px; height:30px; border-radius:50%; font-size:12px; font-weight:800; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:var(--tr-violet-fill);">
                                        {{ mb_strtoupper(mb_substr($rating->user?->name ?: '?', 0, 1)) }}
                                    </span>
                                    <span style="font-size:13px; color:var(--ink);">{{ $rating->user?->name ?: '—' }}</span>
                                </div>
                            </td>
                            {{-- คะแนนรวม --}}
                            <td data-label="คะแนนรวม">
                                <div style="display:flex; align-items:center; gap:7px;">
                                    <span>
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="fas fa-star" style="font-size:12px; color:{{ $i <= $rating->rating ? '#e0a52e' : 'color-mix(in srgb, var(--ink2) 35%, transparent)' }};"></i>
                                        @endfor
                                    </span>
                                    <span style="font-size:12.5px; font-weight:700; color:var(--ink);">{{ $rating->rating }}/5</span>
                                </div>
                            </td>
                            {{-- ความเร็วตอบ --}}
                            <td data-label="ความเร็วตอบ">
                                <span class="tp-pill" style="background:rgba(90,160,126,.18); color:var(--tr-success);">{{ $rating->response_speed ?? '-' }}/5</span>
                            </td>
                            {{-- คุณภาพแก้ปัญหา --}}
                            <td data-label="คุณภาพแก้ปัญหา">
                                <span class="tp-pill" style="background:rgba(86,137,184,.18); color:var(--tr-info);">{{ $rating->solution_quality ?? '-' }}/5</span>
                            </td>
                            {{-- ความเป็นมิตร --}}
                            <td data-label="ความเป็นมิตร">
                                <span class="tp-pill" style="background:rgba(183,154,232,.18); color:var(--tr-violet);">{{ $rating->staff_friendliness ?? '-' }}/5</span>
                            </td>
                            {{-- ความคิดเห็น --}}
                            <td data-label="ความคิดเห็น" style="font-size:13px; color:var(--ink);">
                                @if($rating->feedback)
                                    {{ Str::limit($rating->feedback, 50) }}
                                @else
                                    <span style="color:var(--ink2); font-style:italic;">ไม่มีความคิดเห็น</span>
                                @endif
                            </td>
                            {{-- วันที่ --}}
                            <td data-label="วันที่">
                                <div style="font-size:13px; color:var(--ink);">{{ $rating->created_at->format('d/m/Y') }}</div>
                                <div style="font-size:11.5px; color:var(--ink2);">{{ $rating->created_at->format('H:i') }} น.</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="8">
                                <div style="text-align:center; color:var(--ink2); padding:44px 0;">
                                    <i class="fas fa-star" style="font-size:34px; display:block; margin-bottom:10px; opacity:.5;"></i>
                                    <div style="font-size:14px; font-weight:600;">ยังไม่มีรีวิว</div>
                                    <div style="font-size:12px; margin-top:4px;">คะแนนจะแสดงที่นี่เมื่อลูกค้าให้ความคิดเห็น</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===== Pagination (ถ้า controller ส่งมาเป็น paginator) ===== --}}
    @if($ratings instanceof \Illuminate\Contracts\Pagination\Paginator && $ratings->hasPages())
        <div>{{ $ratings->appends(request()->query())->links('components.royal.pagination') }}</div>
    @endif

</div>
@endsection
