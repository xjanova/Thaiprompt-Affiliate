@extends('layouts.admin-v4')

@section('title', 'หมวดหลักสูตร')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: หมวดหลักสูตรห้องเรียน (หลังบ้าน)
     ข้อมูลจาก Admin\Classroom\ClassroomCategoryController@index: $categories (+ courses_count)
     error bag: category (เพิ่ม) · category_{id} (แก้) · ลบหมวด → คอร์สในหมวดกลายเป็น "ไม่มีหมวด"
     ════════════════════════════════════════════════════════════ --}}
@php
    $newErrors = $errors->getBag('category');
@endphp
<div class="ac-scope" style="max-width:960px;">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน</div>
            <h1 class="ac-h1">🗂️ หมวดหลักสูตร</h1>
            <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">ใช้จัดกลุ่มหลักสูตรในหน้าห้องเรียน · slug เว้นว่างได้ ระบบสร้างให้เอง</p>
        </div>
        <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif

    <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
        <h2 class="ac-h2"><i class="fas fa-folder-tree" style="color:var(--deep1);"></i> หมวดทั้งหมด ({{ $categories->count() }})</h2>

        @forelse($categories as $cat)
            @php
                $bag = $errors->getBag('category_'.$cat->id);
                $editing = $bag->any();
                $deleteConfirm = 'ลบหมวด "'.$cat->name.'" ?'.($cat->courses_count > 0 ? ' หลักสูตร '.$cat->courses_count.' คอร์สในหมวดนี้จะกลายเป็น "ไม่มีหมวด" (หลักสูตรไม่หาย)' : '');
            @endphp
            <div x-data="{ edit: {{ $editing ? 'true' : 'false' }} }" class="tp-inset-sm" style="padding:10px 12px; border-radius:16px; display:flex; flex-direction:column; gap:10px; @if(! $cat->is_active) opacity:.65; @endif">
                <div class="ac-row ac-between">
                    <div class="ac-row" style="gap:10px; flex:1; min-width:200px;">
                        <span class="tp-tile" style="width:40px; height:40px; border-radius:12px; font-size:1.2rem;">{{ $cat->icon ?: '📁' }}</span>
                        <div style="min-width:0;">
                            <div style="font-weight:700; color:var(--ink);">{{ $cat->name }}</div>
                            <div class="tp-muted" style="font-size:.75rem;"><code>{{ $cat->slug }}</code> · ลำดับ {{ $cat->sort_order }} · {{ number_format($cat->courses_count) }} หลักสูตร</div>
                        </div>
                    </div>
                    <div class="ac-row" style="gap:6px;">
                        <span class="tp-pill {{ $cat->is_active ? 'ac-pill-ok' : 'ac-pill-off' }}">{{ $cat->is_active ? 'แสดง' : 'ซ่อน' }}</span>
                        <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> แก้ไข</button>
                        <form method="POST" action="{{ route('admin.classroom.categories.destroy', $cat) }}"
                              x-on:submit="if (!confirm({{ \Illuminate\Support\Js::from($deleteConfirm) }})) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>

                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.categories.update', $cat) }}" style="display:flex; flex-direction:column; gap:10px;">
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
                        ],
                    ])
                    <div class="ac-row" style="justify-content:flex-end;">
                        <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = false">ยกเลิก</button>
                        <button type="submit" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึกหมวด</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="tp-muted" style="margin:0;">ยังไม่มีหมวด — เพิ่มหมวดแรกด้านล่าง</p>
        @endforelse
    </div>

    <form method="POST" action="{{ route('admin.classroom.categories.store') }}" class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
        @csrf
        <h2 class="ac-h2"><i class="fas fa-plus" style="color:var(--deep1);"></i> เพิ่มหมวด</h2>
        @include('admin.classroom.partials.category-fields', [
            'prefix' => 'new_cat',
            'bag' => $newErrors,
            'v' => [
                'name' => $newErrors->any() ? old('name') : '',
                'slug' => $newErrors->any() ? old('slug') : '',
                'icon' => $newErrors->any() ? old('icon') : '',
                'sort_order' => $newErrors->any() ? old('sort_order') : ((int) $categories->max('sort_order') + 1),
                'is_active' => $newErrors->any() ? (bool) old('is_active') : true,
            ],
        ])
        <div class="ac-row" style="justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> เพิ่มหมวด</button>
        </div>
    </form>
</div>
@endsection
