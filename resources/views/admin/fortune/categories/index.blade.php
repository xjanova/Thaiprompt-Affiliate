@extends('layouts.admin-royal')

@section('title', 'หมวดหมู่การทำนาย')

@section('content')
<x-royal.page-header title="หมวดหมู่การทำนาย" icon="fa-layer-group" :sub="'หมวดที่ใช้ในการทำนาย เช่น ความรัก การเงิน สุขภาพ · ทั้งหมด '.number_format($categories->total()).' หมวด'">
    <a href="{{ route('admin.fortune.categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่ใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>หมวดหมู่</th><th>Slug</th><th>สี</th><th class="num">ลำดับ</th><th>สถานะ</th><th><span class="sr-only">จัดการ</span></th></tr></thead>
                <tbody>
                    @forelse($categories as $category)
                        <tr>
                            <td data-label="หมวดหมู่"><span><a class="tr-link" href="{{ route('admin.fortune.categories.edit', $category) }}">
                                @if(\Illuminate\Support\Str::startsWith((string) $category->icon, 'fa-'))<i class="fas {{ $category->icon }}" aria-hidden="true"></i>@else{{ $category->icon }}@endif
                                {{ $category->name }}</a><span class="sub">{{ $category->description ? \Illuminate\Support\Str::limit($category->description, 80) : 'ยังไม่มีคำอธิบาย' }}</span></span></td>
                            <td data-label="Slug"><span class="tr-code break-all">{{ $category->slug }}</span></td>
                            <td data-label="สี" class="whitespace-nowrap"><span class="inline-flex items-center gap-2"><span class="inline-block w-4 h-4 rounded border border-tr-border" style="background:{{ $category->color }};" aria-hidden="true"></span><span class="tr-code">{{ $category->color }}</span></span></td>
                            <td data-label="ลำดับ" class="num">{{ $category->order }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$category->is_active ? 'active' : 'inactive'" :label="$category->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" /></td>
                            <td data-label="จัดการ">
                                <span class="flex justify-end gap-2">
                                    <a href="{{ route('admin.fortune.categories.edit', $category) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                    <form action="{{ route('admin.fortune.categories.destroy', $category) }}" method="POST" data-once
                                          data-confirm="แน่ใจหรือไม่ที่จะลบหมวดหมู่ “{{ $category->name }}”?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบหมวดหมู่" aria-label="ลบหมวดหมู่ {{ $category->name }}"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-layer-group" title="ยังไม่มีหมวดหมู่การทำนาย" text="กด “เพิ่มหมวดหมู่ใหม่” เพื่อสร้างหมวดแรก" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div>{{ $categories->links('components.royal.pagination') }}</div>
</div>
@endsection
