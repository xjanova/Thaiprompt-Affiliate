{{-- หมวดหมู่ทำนายฝัน — โครง "รายการ" --}}
@extends('layouts.admin-royal')

@section('title', 'หมวดหมู่ทำนายฝัน')

@section('content')
<x-royal.page-header title="หมวดหมู่ทำนายฝัน" icon="fa-folder-tree" sub="จัดกลุ่มสัญลักษณ์ฝันในพจนานุกรม">
    <a href="{{ route('admin.fortune.horoscope-public.dream.categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        @include('admin.fortune.horoscope-public.dream._tabs', ['current' => 'categories'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th class="num">ลำดับ</th><th>หมวดหมู่</th><th>สี</th><th class="num">สัญลักษณ์ (เปิด / ทั้งหมด)</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($categories as $category)
                        <tr>
                            <td data-label="ลำดับ" class="num">{{ $category->sort_order }}</td>
                            <td data-label="หมวดหมู่"><span><b>{{ $category->icon }} {{ $category->name_th }}</b><span class="sub">{{ $category->slug }}</span></span></td>
                            {{-- สีหมวดเป็นค่าที่ผู้ใช้ตั้งเอง แสดงสีจริง --}}
                            <td data-label="สี"><span class="inline-flex items-center gap-2"><span class="inline-block w-5 h-5 rounded border border-tr-border" style="background:{{ $category->color_hex }}" aria-hidden="true"></span><span class="tr-code">{{ $category->color_hex }}</span></span></td>
                            <td data-label="สัญลักษณ์" class="num">{{ number_format($category->active_symbols_count) }} / {{ number_format($category->dream_symbols_count) }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$category->is_active ? 'active' : 'inactive'" :label="$category->is_active ? 'เปิด' : 'ปิด'" /></td>
                            <td class="act">
                                <a href="{{ route('admin.fortune.horoscope-public.dream.categories.edit', $category) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.fortune.horoscope-public.dream.categories.destroy', $category) }}" method="POST" class="inline"
                                      data-confirm="ลบหมวดหมู่ «{{ $category->name_th }}»?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full">
                            <x-royal.empty title="ไม่พบหมวดหมู่">
                                <a href="{{ route('admin.fortune.horoscope-public.dream.categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่แรก</a>
                            </x-royal.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $categories->links('components.royal.pagination') }}
</div>
@endsection
