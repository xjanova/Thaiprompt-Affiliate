@extends('layouts.admin-royal')

@section('title', 'แบนเนอร์หน้าร้าน')

@php
    $c = [
        'ok' => 'var(--tr-success)',
        'bad' => 'var(--tr-danger)',
        'mute' => 'var(--ink2)',
    ];
    $pill = fn (string $color) => "background:color-mix(in srgb, {$color} 16%, transparent); color:{$color};";
@endphp

@section('content')
<div class="flex flex-col gap-[18px]"
     x-data="{
        saving: false,
        reorderUrl: @js(route('admin.storefront.banners.reorder')),
        toggleUrl: @js(route('admin.storefront.banners.toggle', ['banner' => '__ID__'])),
        csrf() { return document.querySelector('meta[name=csrf-token]').content; },
        init() {
            const el = this.$refs.list;
            if (!el || typeof Sortable === 'undefined') return;
            Sortable.create(el, {
                animation: 160,
                handle: '[data-drag]',
                ghostClass: 'tp-drag-ghost',
                onEnd: () => this.saveOrder(),
            });
        },
        async saveOrder() {
            const items = [...this.$refs.list.querySelectorAll('[data-id]')].map((node, index) => ({ id: parseInt(node.dataset.id, 10), sort_order: index }));
            this.saving = true;
            try {
                const res = await fetch(this.reorderUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                    body: JSON.stringify({ banners: items }),
                });
                const data = await res.json().catch(() => ({}));
                this.$dispatch('notify', { type: res.ok && data.success ? 'success' : 'error', message: res.ok && data.success ? 'บันทึกลำดับแบนเนอร์แล้ว' : 'บันทึกลำดับไม่สำเร็จ กรุณาลองใหม่' });
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: 'เชื่อมต่อไม่ได้ กรุณาลองใหม่' });
            } finally {
                this.saving = false;
            }
        },
        async toggle(id, el) {
            try {
                const res = await fetch(this.toggleUrl.replace('__ID__', id), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) throw new Error('fail');
                el.checked = !!data.is_active;
                this.$dispatch('notify', { type: 'success', message: data.is_active ? 'เปิดแสดงแบนเนอร์แล้ว' : 'ปิดแบนเนอร์แล้ว' });
            } catch (e) {
                el.checked = !el.checked;
                this.$dispatch('notify', { type: 'error', message: 'เปลี่ยนสถานะไม่สำเร็จ กรุณาลองใหม่' });
            }
        }
     }">

    <x-royal.page-header title="แบนเนอร์หน้าร้าน" icon="fa-images" sub="ลาก เพื่อเรียงลำดับ ระบบบันทึกให้อัตโนมัติ">
        <span x-show="saving" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังบันทึก...</span>
            <a href="{{ route('admin.storefront.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าหน้าร้าน</a>
            <a href="{{ route('admin.storefront.banners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มแบนเนอร์</a>
    </x-royal.page-header>

    @if($banners->count() > 0)
        <div class="flex flex-col gap-[12px]" x-ref="list">
            @foreach($banners as $banner)
                <div class="tp-card !p-[12px] flex !gap-[14px] !items-center !flex-wrap" data-id="{{ $banner->id }}">
                    <span data-drag class="tp-icon-btn !w-[36px] !h-[36px] ![cursor:grab]" title="ลากเพื่อเรียงลำดับ"><i class="fas fa-grip-vertical"></i></span>
                    <div class="w-[200px] max-w-[100%] [aspect-ratio:16/7] rounded-[14px] overflow-hidden flex-none [background:linear-gradient(120deg,var(--accent1),var(--accent2))] grid place-items-center">
                        @if($banner->image_url)
                            <img class="w-full h-full object-cover" src="{{ $banner->image_url }}" alt="{{ $banner->title }}" loading="lazy">
                        @else
                            <span class="[color:var(--tp-on-accent,#fff)] font-extrabold text-[13px] p-[8px] text-center">{{ $banner->title ?: 'ไม่มีรูป' }}</span>
                        @endif
                    </div>
                    <div class="flex-1 min-w-[200px]">
                        <div class="flex gap-[6px] flex-wrap mb-[4px]">
                            <span class="tp-pill tp-pill-soft">{{ $banner->location === 'homepage' ? 'หน้าแรก' : 'หมวด: '.$banner->category_slug }}</span>
                            @if($banner->badge)<span class="tp-pill tp-pill-gold">{{ $banner->badge }}</span>@endif
                            @if($banner->trashed())<span class="tp-pill" style="{{ $pill($c['bad']) }}">ถูกลบ</span>@endif
                        </div>
                        <div class="font-bold text-[14px]">{{ $banner->title ?: 'ไม่มีหัวข้อ' }}</div>
                        @if($banner->subtitle)<div class="text-[12.5px] text-tr-muted">{{ $banner->subtitle }}</div>@endif
                        <div class="flex gap-[12px] flex-wrap text-[11.5px] text-tr-muted mt-[5px]">
                            <span><i class="fas fa-eye"></i> <span class="tp-num">{{ number_format((int) $banner->view_count) }}</span></span>
                            <span><i class="fas fa-hand-pointer"></i> <span class="tp-num">{{ number_format((int) $banner->click_count) }}</span></span>
                            <span>CTR <span class="tp-num">{{ $banner->ctr }}%</span></span>
                            @if($banner->start_at || $banner->end_at)
                                <span><i class="fas fa-calendar"></i> {{ $banner->start_at?->format('d/m/Y') ?? '...' }} – {{ $banner->end_at?->format('d/m/Y') ?? '...' }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex gap-[8px] items-center">
                        <label class="flex items-center gap-[7px] text-[12.5px] cursor-pointer" title="เปิด/ปิดการแสดง">
                            <input class="[accent-color:var(--accent1)] w-[18px] h-[18px]" type="checkbox" @checked($banner->is_active) @change="toggle({{ $banner->id }}, $event.target)"> แสดง
                        </label>
                        <a href="{{ route('admin.storefront.banners.edit', $banner->id) }}" class="tp-icon-btn !w-[36px] !h-[36px]" title="แก้ไข"><i class="fas fa-pen"></i></a>
                        <form method="POST" action="{{ route('admin.storefront.banners.destroy', $banner->id) }}"
                              data-confirm="ลบแบนเนอร์นี้ถาวร (รวมไฟล์รูป)?" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tp-icon-btn !w-[36px] !h-[36px] ![color:var(--tr-danger)]" title="ลบ"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="tp-card !text-center ![padding:44px_16px] !text-tr-muted">
            <i class="fas fa-images text-[34px] block mb-[10px] [opacity:.5]"></i>
            ยังไม่มีแบนเนอร์
            <div class="mt-[12px]"><a href="{{ route('admin.storefront.banners.create') }}" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> สร้างแบนเนอร์แรก</a></div>
        </div>
    @endif
</div>
@endsection

@push('styles')
<style>
    .tp-drag-ghost { opacity: .45; }
</style>
@endpush

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
@endpush
