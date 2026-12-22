@extends('layouts.admin-royal')

@section('title', 'หมวดหมู่ซอฟต์แวร์')

@section('content')
<x-royal.page-header title="หมวดหมู่ซอฟต์แวร์" icon="fa-tags" sub="จัดการหมวดหมู่ผลิตภัณฑ์ซอฟต์แวร์">
    <a href="{{ route('admin.software-products.index') }}" class="tr-btn"><i class="fas fa-laptop-code" aria-hidden="true"></i> ผลิตภัณฑ์</a>
    <a href="{{ route('admin.software-categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่</a>
</x-royal.page-header>

<x-royal.card title="รายการหมวดหมู่" icon="fa-list" flush>
    @if($categories->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ชื่อหมวดหมู่</th><th>Slug</th><th class="num">สินค้า</th><th class="num">ลำดับ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($categories as $category)
                        <tr>
                            <td data-label="ชื่อหมวดหมู่"><span><b>{{ $category->name }}</b>@if($category->description)<span class="sub">{{ Str::limit($category->description, 80) }}</span>@endif</span></td>
                            <td data-label="Slug"><span class="tr-code">{{ $category->slug }}</span></td>
                            <td data-label="สินค้า" class="num">{{ number_format($category->software_products_count) }}</td>
                            <td data-label="ลำดับ" class="num">{{ $category->sort_order }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$category->is_active ? 'active' : 'inactive'" /></td>
                            <td class="act">
                                <a href="{{ route('admin.software-categories.edit', $category) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                <form action="{{ route('admin.software-categories.destroy', $category) }}" method="POST" class="inline-block"
                                      data-confirm="ลบหมวดหมู่ {{ $category->name }}?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($categories->hasPages())
            <div class="p-4 border-t border-tr-border">{{ $categories->links('components.royal.pagination') }}</div>
        @endif
    @else
        <x-royal.empty icon="fa-tags" title="ยังไม่มีหมวดหมู่">
            <a href="{{ route('admin.software-categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่แรก</a>
        </x-royal.empty>
    @endif
</x-royal.card>
@endsection
