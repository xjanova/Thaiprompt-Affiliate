@extends('layouts.admin-royal')

@section('title', 'จัดการหมวดหมู่การทำนาย')

@section('content')
<x-royal.page-header title="หมวดหมู่การทำนาย" icon="fa-folder-open" sub="หมวดที่ลูกค้าเลือกตอนดูดวงไพ่ทาโร่ต์">
    <a href="{{ route('admin.tarot.categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<x-royal.stats :items="[
    ['label' => 'หมวดหมู่ทั้งหมด', 'value' => number_format($categories->count()), 'icon' => 'fa-folder'],
    ['label' => 'เปิดใช้งาน', 'value' => number_format($categories->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ['label' => 'ฟรีครั้งแรก', 'value' => number_format($categories->where('is_free_first', true)->count()), 'icon' => 'fa-gift', 'tone' => 'info'],
    ['label' => 'แบบเสียเงิน', 'value' => number_format($categories->where('price', '>', 0)->count()), 'icon' => 'fa-coins'],
]" />

<section class="tr-card">
    @if($categories->isEmpty())
        <x-royal.empty title="ยังไม่มีหมวดหมู่" text="สร้างหมวดแรกเพื่อให้ลูกค้าเลือกดูดวง" icon="fa-folder-open">
            <a href="{{ route('admin.tarot.categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างหมวดแรก</a>
        </x-royal.empty>
    @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>หมวดหมู่</th><th>คำอธิบาย</th><th class="num">ราคา</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @foreach($categories as $category)
                        <tr>
                            <td data-label="หมวดหมู่">
                                <div class="flex items-center gap-3">
                                    {{-- สีที่แอดมินตั้งเองให้หมวดนี้ --}}
                                    <span class="flex-none w-10 h-10 rounded-xl grid place-items-center text-tr-ink border-2" style="border-color: {{ $category->color ?: 'var(--tr-gold-line)' }};" aria-hidden="true">
                                        <i class="fas {{ str_starts_with((string) $category->icon, 'fa-') ? $category->icon : 'fa-star' }}"></i>
                                    </span>
                                    <div>
                                        <span class="font-medium text-tr-ink">{{ $category->name_th }}</span>
                                        <span class="sub">{{ $category->name_en }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="คำอธิบาย">{{ $category->description_th ? \Illuminate\Support\Str::limit($category->description_th, 80) : '-' }}</td>
                            <td data-label="ราคา" class="num">
                                <div class="min-w-0">
                                    {{ $category->price > 0 ? '฿'.number_format($category->price, 0) : 'ฟรี' }}
                                    @if($category->price > 0 && $category->is_free_first)
                                        <span class="sub text-tr-success"><i class="fas fa-gift" aria-hidden="true"></i> ฟรีครั้งแรกต่อวัน</span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="สถานะ"><x-royal.status :value="$category->is_active ? 'active' : 'inactive'" /></td>
                            <td data-label="จัดการ" class="act">
                                <a href="{{ route('admin.tarot.categories.edit', $category->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                <form action="{{ route('admin.tarot.categories.destroy', $category->id) }}" method="POST" class="inline"
                                      data-confirm="ลบหมวดหมู่ “{{ $category->name_th }}”? ประวัติการดูดวงและคำทำนายของหมวดนี้จะถูกลบไปด้วย กู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
    @endif
</section>
</div>
@endsection
