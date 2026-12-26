@extends('layouts.admin-royal')

@section('title', 'ร้านแนะนำหน้าแรก')

@php
    $bad = 'var(--tr-danger)';
    $warn = 'var(--tr-warning)';
@endphp

@section('content')
{{-- ร้านแนะนำหน้าแรก (GAP-20) — เดิมใช้ Bootstrap + ปลั๊กอินลากวางรุ่นเก่าที่ layout ไม่ได้โหลด → ย้ายเป็น V4 + SortableJS --}}
<div class="flex flex-col gap-[18px]"
     x-data="{
        saving: false,
        dirty: false,
        orderUrl: @js(route('admin.featured-stores.update-order')),
        init() {
            const el = this.$refs.list;
            if (!el || typeof Sortable === 'undefined') return;
            Sortable.create(el, {
                animation: 160,
                handle: '[data-drag]',
                ghostClass: 'tp-drag-ghost',
                onEnd: () => { this.renumber(); this.save(); },
            });
        },
        renumber() {
            this.$refs.list.querySelectorAll('[data-id]').forEach((node, i) => {
                const badge = node.querySelector('[data-rank]');
                if (badge) badge.textContent = i + 1;
            });
        },
        async save() {
            const order = {};
            this.$refs.list.querySelectorAll('[data-id]').forEach((node, i) => { order[node.dataset.id] = i + 1; });
            this.saving = true;
            try {
                const res = await fetch(this.orderUrl, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ order }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) throw new Error('fail');
                this.$dispatch('notify', { type: 'success', message: data.message || 'บันทึกลำดับแล้ว' });
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: 'บันทึกลำดับไม่สำเร็จ กรุณาลองใหม่' });
            } finally {
                this.saving = false;
            }
        }
     }">

    <x-royal.page-header title="ร้านแนะนำหน้าแรก" icon="fa-award" sub="เลือกร้านที่จะแสดงบนหน้าแรก แล้วลาก เพื่อเรียงลำดับ (บันทึกอัตโนมัติ)">
        <span x-show="saving" x-cloak><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังบันทึก...</span>
            <a href="{{ route('admin.storefront.vendor-stores.index') }}" class="tr-btn"><i class="fas fa-store" aria-hidden="true"></i> ร้านค้าทั้งหมด</a>
            <a href="{{ route('admin.storefront.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าหน้าร้าน</a>
    </x-royal.page-header>

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr))] gap-[16px] items-start">

        {{-- ===== ร้านที่แสดงอยู่ ===== --}}
        <div class="tr-card p-5">
            <div class="flex justify-between items-center gap-[10px] mb-[12px]">
                <div class="text-base font-semibold">แสดงบนหน้าแรก <span class="tr-pill is-warning tr-num">{{ $featuredStores->count() }}</span></div>
                @if($featuredStores->count() > 1)
                    <button type="button" class="tr-btn tr-btn-sm" @click="save()" :disabled="saving"><i class="fas fa-floppy-disk"></i> บันทึกลำดับ</button>
                @endif
            </div>

            @if($featuredStores->count() > 0)
                <div class="flex flex-col gap-[10px]" x-ref="list">
                    @foreach($featuredStores as $store)
                        <div data-id="{{ $store->id }}" class="rounded-lg border border-tr-border bg-tr-sunken [padding:10px_12px] rounded-[15px] flex items-center gap-[10px]">
                            <span data-drag class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![cursor:grab]" title="ลากเพื่อเรียงลำดับ"><i class="fas fa-grip-vertical"></i></span>
                            <span data-rank class="tr-num w-[22px] text-center font-extrabold [color:var(--deep1)]">{{ $loop->iteration }}</span>
                            @if($store->logo_url)
                                <img class="w-[42px] h-[42px] rounded-[12px] object-cover flex-none" src="{{ $store->logo_url }}" alt="" loading="lazy">
                            @else
                                <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[42px] h-[42px] font-extrabold">{{ mb_strtoupper(mb_substr($store->store_name ?: '?', 0, 1)) }}</span>
                            @endif
                            <div class="flex-1 min-w-0">
                                <a class="font-bold text-tr-ink no-underline block overflow-hidden [text-overflow:ellipsis] whitespace-nowrap" href="{{ route('admin.storefront.vendor-stores.show', $store) }}">{{ $store->store_name }}</a>
                                <div class="text-xs text-tr-muted">
                                    <span style="color:{{ $warn }};">★</span> <span class="tr-num">{{ number_format((float) $store->rating_average, 1) }}</span>
                                    · <span class="tr-num">{{ number_format((int) ($store->products_count ?? $store->total_products)) }}</span> สินค้า
                                    @if(! $store->is_active || in_array($store->status, ['suspended', 'closed'], true))
                                        · <span style="color:{{ $bad }};">ร้านปิดอยู่ (ไม่แสดงบนหน้าแรก)</span>
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.featured-stores.remove', $store->id) }}"
                                  data-confirm="{{ 'นำร้าน '.$store->store_name.' ออกจากหน้าแรก?' }}" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" style="color:{{ $bad }};" title="นำออก"><i class="fas fa-xmark"></i></button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-tr-muted [padding:36px_0] text-[13px]">
                    <i class="fas fa-store text-[30px] block mb-[8px] [opacity:.5]"></i>
                    ยังไม่มีร้านแนะนำ — เลือกจากรายการด้านขวา
                </div>
            @endif
        </div>

        {{-- ===== ร้านที่เลือกได้ ===== --}}
        <div class="tr-card p-5" x-data="{ q: '' }">
            <div class="text-base font-semibold mb-[10px]">ร้านที่เลือกได้ <span class="tr-pill tr-num">{{ $availableStores->count() }}</span></div>
            <div class="text-xs text-tr-muted mb-[10px]">แสดงเฉพาะร้านที่เปิดขายและยืนยันแล้ว</div>
            @if($availableStores->count() > 5)
                <input type="text" x-model="q" class="tr-input !mb-[10px]" placeholder="ค้นหาชื่อร้าน">
            @endif
            @if($availableStores->count() > 0)
                <div class="flex flex-col gap-[8px] max-h-[620px] overflow-y-auto p-[2px]">
                    @foreach($availableStores as $store)
                        <div class="rounded-lg border border-tr-border bg-tr-sunken flex [padding:10px_12px] rounded-[15px] items-center gap-[10px]"
                             x-show="q === '' || @js(mb_strtolower($store->store_name)).includes(q.toLowerCase())">
                            @if($store->logo_url)
                                <img class="w-[40px] h-[40px] rounded-[12px] object-cover flex-none" src="{{ $store->logo_url }}" alt="" loading="lazy">
                            @else
                                <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[40px] h-[40px] font-extrabold">{{ mb_strtoupper(mb_substr($store->store_name ?: '?', 0, 1)) }}</span>
                            @endif
                            <div class="flex-1 min-w-0">
                                <div class="font-bold overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">{{ $store->store_name }}</div>
                                <div class="text-xs text-tr-muted">
                                    <span style="color:{{ $warn }};">★</span> <span class="tr-num">{{ number_format((float) $store->rating_average, 1) }}</span>
                                    · <span class="tr-num">{{ number_format((int) ($store->products_count ?? $store->total_products)) }}</span> สินค้า
                                </div>
                            </div>
                            <form method="POST" action="{{ route('admin.featured-stores.add', $store->id) }}" x-data="{ busy: false }" @submit="busy = true">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary" :disabled="busy"><i class="fas fa-plus"></i> เพิ่ม</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="text-center text-tr-muted [padding:36px_0] text-[13px]">
                    <i class="fas fa-circle-check text-[30px] block mb-[8px] [opacity:.5]"></i>
                    ไม่มีร้านอื่นที่เลือกได้ในตอนนี้
                </div>
            @endif
        </div>
    </div>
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
