@extends('layouts.admin-royal')

@section('title', 'รีวิวร้าน')

@section('content')
<x-royal.page-header title="รีวิวร้าน" icon="fa-store" sub="คะแนนที่ลูกค้าให้ร้าน e-commerce ทุกร้าน พร้อมคำตอบของร้าน" />

<div class="space-y-4 md:space-y-5">

    @include('admin.ecommerce.reviews.tabs', ['active' => 'store'])

    <section class="tr-card !p-0 !overflow-hidden">
        <x-royal.toolbar :action="route('admin.ecommerce.reviews.index')" search="search" placeholder="ข้อความรีวิวหรือชื่อร้าน" :keep="['type']">
            <select aria-label="คะแนน" name="rating" class="tr-select">
                <option value="">ทุกคะแนน</option>
                @for($i = 5; $i >= 1; $i--)
                    <option value="{{ $i }}" @selected((string) request('rating') === (string) $i)>{{ str_repeat('★', $i) }} ({{ $i }})</option>
                @endfor
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ร้าน</th>
                        <th>ผู้รีวิว</th>
                        <th>คะแนน</th>
                        <th>ความคิดเห็น</th>
                        <th>คำตอบของร้าน</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ratings as $rating)
                        <tr>
                            <td data-label="ร้าน">
                                @if($rating->store)
                                    <a class="font-bold text-tr-ink no-underline" href="{{ route('admin.storefront.vendor-stores.show', $rating->store) }}">{{ $rating->store->store_name }}</a>
                                @else
                                    <span class="text-tr-muted">ร้านถูกลบ</span>
                                @endif
                            </td>
                            <td data-label="ผู้รีวิว">
                                <div class="font-semibold">{{ $rating->user?->name ?? 'ไม่ระบุ' }}</div>
                                <div class="text-xs text-tr-muted">{{ $rating->created_at?->format('d/m/Y') }}{{ $rating->is_anonymous ? ' · หน้าร้านไม่แสดงชื่อ' : '' }}</div>
                            </td>
                            <td class="whitespace-nowrap [color:var(--tr-warning)]" data-label="คะแนน" title="{{ (int) $rating->rating }}/5">
                                {{ str_repeat('★', (int) $rating->rating) }}<span class="text-tr-muted">{{ str_repeat('☆', max(0, 5 - (int) $rating->rating)) }}</span>
                            </td>
                            <td class="max-w-[320px]" data-label="ความคิดเห็น"><div class="[overflow-wrap:anywhere]">{{ $rating->comment ?: '—' }}</div></td>
                            <td class="max-w-[320px]" data-label="คำตอบของร้าน"><div class="[overflow-wrap:anywhere]">{{ $rating->seller_response ?: 'ยังไม่ตอบ' }}</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ยังไม่มีรีวิวร้าน" icon="fa-comment-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if($ratings->hasPages())
        <div>{{ $ratings->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
