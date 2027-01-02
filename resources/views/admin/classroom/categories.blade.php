@extends('layouts.admin-royal')

@section('title', 'หมวดหลักสูตร')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: หมวดหลักสูตรห้องเรียน (หลังบ้าน)
     ข้อมูลจาก Admin\Classroom\ClassroomCategoryController@index: $categories (+ courses_count)
     error bag: category (เพิ่ม) · category_{id} (แก้) · ลบหมวด → คอร์สในหมวดกลายเป็น "ไม่มีหมวด"
     ════════════════════════════════════════════════════════════ --}}
@php
    $newErrors = $errors->getBag('category');
@endphp
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-folder-tree" :back="route('admin.classroom.index')" class="!mb-0" title="หมวดหลักสูตร">
        <x-slot:sub>ใช้จัดกลุ่มหลักสูตรในหน้าห้องเรียน · slug เว้นว่างได้ ระบบสร้างให้เอง</x-slot:sub>
    </x-royal.page-header>


    <section class="tr-card">
        <x-royal.section :title="'หมวดทั้งหมด ('.$categories->count().')'" icon="fa-folder-tree">
        <div class="flex flex-col gap-3">

        @forelse($categories as $cat)
            @php
                $bag = $errors->getBag('category_'.$cat->id);
                $editing = $bag->any();
                $deleteConfirm = 'ลบหมวด "'.$cat->name.'" ?'.($cat->courses_count > 0 ? ' หลักสูตร '.$cat->courses_count.' คอร์สในหมวดนี้จะกลายเป็น "ไม่มีหมวด" (หลักสูตรไม่หาย)' : '');
            @endphp
            <div x-data="{ edit: {{ $editing ? 'true' : 'false' }} }" class="rounded-lg border border-tr-border bg-tr-sunken" style="padding:10px 12px; border-radius:16px; display:flex; flex-direction:column; gap:10px; @if(! $cat->is_active) opacity:.65; @endif">
                <div class="flex flex-wrap items-center gap-2.5 justify-between">
                    <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-[200px]">
                        <span class="border border-tr-border bg-tr-surface w-10 h-10 rounded-xl text-xl">@if($cat->icon){{ $cat->icon }}@else<i class="fas fa-folder" aria-hidden="true"></i>@endif</span>
                        <div class="min-w-0">
                            <div class="font-bold text-tr-ink">{{ $cat->name }}</div>
                            <div class="text-tr-muted text-xs"><code>{{ $cat->slug }}</code> · ลำดับ {{ $cat->sort_order }} · {{ number_format($cat->courses_count) }} หลักสูตร{{ $cat->is_extra ? ' · ชั้นเสริมความรู้' : '' }}</div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="tr-pill {{ $cat->is_active ? 'is-success' : '' }}">{{ $cat->is_active ? 'แสดง' : 'ซ่อน' }}</span>
                        <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> แก้ไข</button>
                        <form method="POST" action="{{ route('admin.classroom.categories.destroy', $cat) }}"
                              data-confirm="{{ $deleteConfirm }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>

                <form class="flex flex-col gap-2.5" x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.categories.update', $cat) }}">
                    @csrf
                    @method('PUT')
                    @include('admin.classroom.partials.category-fields', [
                        'prefix' => 'cat_'.$cat->id,
                        'bag' => $bag,
                        'v' => [
                            'name' => $editing ? old('name') : $cat->name,
                            'slug' => $editing ? old('slug') : $cat->slug,
                            'icon' => $editing ? old('icon') : $cat->icon,
                            'sort_order' => $editing ? old('sort_order') : $cat->sort_order,
                            'is_active' => $editing ? (bool) old('is_active') : (bool) $cat->is_active,
                            'is_extra' => $editing ? (bool) old('is_extra') : (bool) $cat->is_extra,
                        ],
                    ])
                    <div class="flex flex-wrap items-center gap-2.5 justify-end">
                        <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = false">ยกเลิก</button>
                        <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึกหมวด</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="text-tr-muted m-0">ยังไม่มีหมวด — เพิ่มหมวดแรกด้านล่าง</p>
        @endforelse
        </div>
        </x-royal.section>
    </section>

    <form method="POST" action="{{ route('admin.classroom.categories.store') }}" class="tr-card min-w-0">
        @csrf
        <x-royal.section title="เพิ่มหมวด" icon="fa-plus">
        <div class="flex flex-col gap-3">
        @include('admin.classroom.partials.category-fields', [
            'prefix' => 'new_cat',
            'bag' => $newErrors,
            'v' => [
                'name' => $newErrors->any() ? old('name') : '',
                'slug' => $newErrors->any() ? old('slug') : '',
                'icon' => $newErrors->any() ? old('icon') : '',
                'sort_order' => $newErrors->any() ? old('sort_order') : ((int) $categories->max('sort_order') + 1),
                'is_active' => $newErrors->any() ? (bool) old('is_active') : true,
                'is_extra' => $newErrors->any() && (bool) old('is_extra'),
            ],
        ])
        <div class="flex justify-end">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่มหมวด</button>
        </div>
        </div>
        </x-royal.section>
    </form>
</div>
@endsection
