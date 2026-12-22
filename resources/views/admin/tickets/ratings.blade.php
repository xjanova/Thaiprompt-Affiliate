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
                                <a class="text-tr-gold-ink font-bold font-mono text-sm no-underline" href="{{ route('admin.tickets.show', $rating->ticket_id) }}"
                                  >
                                    <i class="fas fa-ticket"></i> {{ $rating->ticket->ticket_number ?? '—' }}
                                </a>
                            </td>
                            {{-- ผู้ใช้ --}}
                            <td data-label="ผู้ใช้">
                                <div class="flex items-center gap-2">
                                    <span class="border border-tr-border w-[30px] h-[30px] rounded-full text-xs font-bold flex items-center justify-center shrink-0 bg-tr-violet-fill">
                                        {{ mb_strtoupper(mb_substr($rating->user?->name ?: '?', 0, 1)) }}
                                    </span>
                                    <span class="text-sm text-tr-ink">{{ $rating->user?->name ?: '—' }}</span>
                                </div>
                            </td>
                            {{-- คะแนนรวม --}}
                            <td data-label="คะแนนรวม">
                                <div class="flex items-center gap-1.5">
                                    <span>
                                        @for($i = 1; $i <= 5; $i++)
                                            <i class="fas fa-star text-xs" style="color:{{ $i <= $rating->rating ? '#e0a52e' : 'color-mix(in srgb, var(--ink2) 35%, transparent)' }}"></i>
                                        @endfor
                                    </span>
                                    <span class="text-xs font-bold text-tr-ink">{{ $rating->rating }}/5</span>
                                </div>
                            </td>
                            {{-- ความเร็วตอบ --}}
                            <td data-label="ความเร็วตอบ">
                                <span class="tr-pill bg-tr-success-soft text-tr-success">{{ $rating->response_speed ?? '-' }}/5</span>
                            </td>
                            {{-- คุณภาพแก้ปัญหา --}}
                            <td data-label="คุณภาพแก้ปัญหา">
                                <span class="tr-pill bg-tr-info-soft text-tr-info">{{ $rating->solution_quality ?? '-' }}/5</span>
                            </td>
                            {{-- ความเป็นมิตร --}}
                            <td data-label="ความเป็นมิตร">
                                <span class="tr-pill text-tr-violet" style="background:rgba(183,154,232,.18)">{{ $rating->staff_friendliness ?? '-' }}/5</span>
                            </td>
                            {{-- ความคิดเห็น --}}
                            <td class="text-sm text-tr-ink" data-label="ความคิดเห็น">
                                @if($rating->feedback)
                                    {{ Str::limit($rating->feedback, 50) }}
                                @else
                                    <span class="text-tr-muted italic">ไม่มีความคิดเห็น</span>
                                @endif
                            </td>
                            {{-- วันที่ --}}
                            <td data-label="วันที่">
                                <div class="text-sm text-tr-ink">{{ $rating->created_at->format('d/m/Y') }}</div>
                                <div class="text-xs text-tr-muted">{{ $rating->created_at->format('H:i') }} น.</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="8">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-star text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีรีวิว</div>
                                    <div class="text-xs mt-1">คะแนนจะแสดงที่นี่เมื่อลูกค้าให้ความคิดเห็น</div>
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
