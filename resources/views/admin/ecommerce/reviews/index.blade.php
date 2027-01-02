@extends('layouts.admin-royal')

@section('title', 'รีวิวสินค้า')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'warn' => 'var(--tr-warning)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
    $th = 'padding:12px 14px; text-align:left; font-size:11px; font-weight:700; color:var(--ink2); letter-spacing:.3px; white-space:nowrap;';
    $td = 'padding:12px 14px; font-size:13px; color:var(--ink); vertical-align:middle;';
    $lbl = 'display:block; font-size:12px; color:var(--ink2); font-weight:600; margin-bottom:6px;';
@endphp

@section('content')
<x-royal.page-header title="รีวิวสินค้า" icon="fa-star" sub="อนุมัติ ซ่อน หรือลบรีวิวที่ไม่เหมาะสม" />

<div class="space-y-4 md:space-y-5">

    @include('admin.ecommerce.reviews.tabs', ['active' => 'product'])

    <section class="tr-card tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.reviews.index')" search="search" placeholder="ข้อความรีวิวหรือชื่อสินค้า">
            <select aria-label="คะแนน" name="rating" class="tr-select">
                    <option value="">ทุกคะแนน</option>
                    @for($i = 5; $i >= 1; $i--)
                        <option value="{{ $i }}" @selected((string) request('rating') === (string) $i)>{{ str_repeat('★', $i) }} ({{ $i }})</option>
                    @endfor
                </select>
            <select aria-label="สถานะ" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="approved" @selected(request('status') === 'approved')>อนุมัติแล้ว</option>
                    <option value="pending" @selected(request('status') === 'pending')>ยังไม่อนุมัติ / ซ่อน</option>
                </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สินค้า</th>
                        <th>ผู้รีวิว</th>
                        <th>คะแนน</th>
                        <th>ความคิดเห็น</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($reviews as $review)
                        <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                            <td data-label="สินค้า">
                                @if($review->product)
                                    <a class="font-bold text-tr-ink no-underline block max-w-[200px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.ecommerce.products.show', $review->product) }}">{{ $review->product->name }}</a>
                                    <div class="text-xs text-tr-muted">SKU: {{ $review->product->sku ?: '-' }}</div>
                                @else
                                    <span class="text-tr-muted">สินค้าถูกลบ</span>
                                @endif
                            </td>
                            <td data-label="ผู้รีวิว">
                                <div class="font-semibold">{{ $review->user?->name ?? 'ไม่ระบุ' }}</div>
                                <div class="text-xs text-tr-muted">{{ $review->created_at?->format('d/m/Y') }}</div>
                            </td>
                            <td class="whitespace-nowrap [color:var(--tr-warning)]" data-label="คะแนน" title="{{ (int) $review->rating }}/5">
                                {{ str_repeat('★', (int) $review->rating) }}<span class="text-tr-muted">{{ str_repeat('☆', max(0, 5 - (int) $review->rating)) }}</span>
                            </td>
                            <td class="max-w-[320px]" data-label="ความคิดเห็น">
                                <div class="[overflow-wrap:anywhere]">{{ \Illuminate\Support\Str::limit((string) $review->comment, 140) ?: '—' }}</div>
                            </td>
                            <td data-label="สถานะ">
                                <span class="tr-pill" style="{{ $pill($review->is_approved ? $c['ok'] : $c['mute']) }}">{{ $review->is_approved ? 'แสดงอยู่' : 'ซ่อน' }}</span>
                            </td>
                            <td class="act whitespace-nowrap">
                                <div class="inline-flex gap-[6px]">
                                    <form method="POST" action="{{ route('admin.ecommerce.reviews.status.update', $review) }}">
                                        @csrf
                                        <input type="hidden" name="is_approved" value="{{ $review->is_approved ? 0 : 1 }}">
                                        <button type="submit" class="tr-btn tr-btn-sm {{ $review->is_approved ? '' : 'tr-btn-primary' }}">
                                            <i class="fas {{ $review->is_approved ? 'fa-eye-slash' : 'fa-check' }}"></i> {{ $review->is_approved ? 'ซ่อน' : 'อนุมัติ' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.ecommerce.reviews.delete', $review) }}"
                                          data-confirm="ลบรีวิวนี้ถาวร?" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![color:var(--tr-danger)]" title="ลบ"><i class="fas fa-trash"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ไม่พบรีวิว" icon="fa-comment-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($reviews->hasPages())
        <div>{{ $reviews->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
