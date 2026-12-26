{{-- พจนานุกรมทำนายฝัน — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'พจนานุกรมฝัน')

@section('content')
<x-royal.page-header title="พจนานุกรมฝัน" icon="fa-bed" sub="สัญลักษณ์ฝันและเลขเด็ดที่แม่หมอใช้ทำนายให้ลูกค้า แก้ไขแล้วใช้ได้ทันที">
    <a href="{{ route('admin.fortune.horoscope-public.dream.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสัญลักษณ์</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        @include('admin.fortune.horoscope-public.dream._tabs', ['current' => 'index'])
        <x-royal.toolbar :action="route('admin.fortune.horoscope-public.dream.index')" search="search" placeholder="ค้นหาสัญลักษณ์">
            <select name="category_id" class="tr-select" aria-label="หมวดหมู่">
                <option value="">ทุกหมวด</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>{{ $cat->icon }} {{ $cat->name_th }}</option>
                @endforeach
            </select>
            <select name="omen" class="tr-select" aria-label="ลางบอกเหตุ">
                <option value="">ทุกลาง</option>
                <option value="good" @selected(request('omen') === 'good')>ลางดี</option>
                <option value="bad" @selected(request('omen') === 'bad')>ลางระวัง</option>
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="active" @selected(request('status') === 'active')>เปิด</option>
                <option value="inactive" @selected(request('status') === 'inactive')>ปิด</option>
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>สัญลักษณ์</th><th>ความหมาย</th><th>หมวด</th><th>ลาง</th><th>เลขเด็ด</th><th class="num">ระดับ</th><th class="num">ค้นหา</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($symbols as $symbol)
                        <tr>
                            <td data-label="สัญลักษณ์"><span><b>ฝันเห็น{{ $symbol->keyword_th }}</b>@unless($symbol->is_active)<span class="sub">ปิดใช้งาน</span>@endunless</span></td>
                            <td data-label="ความหมาย">{{ Str::limit($symbol->meaning_th, 70) }}</td>
                            <td data-label="หมวด">@if($symbol->category)<span class="tr-pill">{{ $symbol->category->icon }} {{ $symbol->category->name_th }}</span>@else — @endif</td>
                            <td data-label="ลาง">
                                @if($symbol->is_good_omen)
                                    <x-royal.status tone="success" icon="fa-circle-check" label="ดี" />
                                @else
                                    <x-royal.status tone="warning" icon="fa-triangle-exclamation" label="ระวัง" />
                                @endif
                            </td>
                            <td data-label="เลขเด็ด" class="tr-num">{{ ! empty($symbol->lucky_numbers) ? implode(' · ', array_slice($symbol->lucky_numbers, 0, 3)) : '—' }}</td>
                            <td data-label="ระดับ" class="num">{{ $symbol->intensity ?? '—' }}/5</td>
                            <td data-label="ค้นหา" class="num">{{ number_format($symbol->search_count) }}</td>
                            <td class="act">
                                <a href="{{ route('admin.fortune.horoscope-public.dream.edit', $symbol) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.fortune.horoscope-public.dream.destroy', $symbol) }}" method="POST" class="inline"
                                      data-confirm="ลบสัญลักษณ์ «{{ $symbol->keyword_th }}»?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full">
                            <x-royal.empty title="ไม่พบสัญลักษณ์ฝัน">
                                <a href="{{ route('admin.fortune.horoscope-public.dream.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสัญลักษณ์</a>
                            </x-royal.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $symbols->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
