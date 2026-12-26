{{--
 | หมวดหมู่สินค้าตลาดไทยพร้อม (admin.fresh-market.categories) — ธีม V4 + SortableJS
 | ตัวแปรจาก Admin\FreshMarketController@categories: $categories (withCount listings, เรียง sort_order)
 | ฟอร์ม: POST categories.store / PUT categories.update {name*, icon, description, is_active (hidden 0 + checkbox 1)}
 |        PATCH categories.toggle/{category} · DELETE categories.destroy/{category} (มีสินค้า/หมวดย่อยอยู่ = ลบไม่ได้)
 | ลากเรียง: POST categories.reorder JSON {order: [id, id, ...]} (ส่งเป็นอาร์เรย์ของ id ตามลำดับใหม่)
--}}
@extends('layouts.admin-royal')

@section('title', 'หมวดหมู่ตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
<div class="flex flex-col gap-[18px]" x-data="w1CategoryManager()">

    {{-- ===== หัวเรื่อง ===== --}}
    <x-royal.page-header title="หมวดหมู่สินค้า" icon="fa-tags" sub="ลากที่ เพื่อเรียงลำดับที่ผู้ซื้อเห็น" :back="route('admin.fresh-market.dashboard')">
        <button type="button" class="tr-btn tr-btn-primary" @click="openCreate()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่</button>
    </x-royal.page-header>

    <div x-show="orderMessage" x-cloak class="tr-card ![padding:10px_16px] !text-[13px]" :style="{ borderLeft: '4px solid var(' + (orderOk ? '--w-ok' : '--w-bad') + ')' }">
        <i class="fas" :class="orderOk ? 'fa-circle-check' : 'fa-circle-exclamation'" :style="{ color: 'var(' + (orderOk ? '--w-ok' : '--w-bad') + ')' }"></i>
        <span x-text="orderMessage"></span>
    </div>

    <div class="tr-card !p-0 !overflow-hidden">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th></th>
                        <th>หมวดหมู่</th>
                        <th>คำอธิบาย</th>
                        <th class="text-center">สินค้า</th>
                        <th class="text-center">สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody x-ref="list">
                    @forelse ($categories as $category)
                        <tr class="w1-row [box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]" data-id="{{ $category->id }}">
                            <td class="w1-handle text-tr-muted [cursor:grab]" title="ลากเพื่อเรียงลำดับ"><i class="fas fa-grip-vertical"></i></td>
                            <td data-label="หมวดหมู่">
                                <div class="flex items-center gap-[10px]">
                                    <span class="rounded-lg border border-tr-border bg-tr-sunken w-[40px] h-[40px] rounded-[12px] grid place-items-center text-[20px] flex-none">@if($category->icon){{ $category->icon }}@else<i class="fas fa-tag" aria-hidden="true"></i>@endif</span>
                                    <div>
                                        <div class="font-bold">{{ $category->name }}</div>
                                        @if ($category->slug)<div class="text-xs text-tr-muted">{{ $category->slug }}</div>@endif
                                    </div>
                                </div>
                            </td>
                            <td class="text-tr-muted max-w-[320px]" data-label="คำอธิบาย">{{ \Illuminate\Support\Str::limit((string) $category->description, 80) ?: '-' }}</td>
                            <td class="text-center" data-label="สินค้า">
                                <a href="{{ route('admin.fresh-market.listings', ['category_id' => $category->id]) }}" class="w1-link tr-num">{{ number_format((int) $category->listings_count) }}</a>
                            </td>
                            <td class="text-center" data-label="สถานะ">
                                <form class="inline" method="POST" action="{{ route('admin.fresh-market.categories.toggle', $category) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="border-0 [background:none] cursor-pointer p-0" type="submit" title="กดเพื่อสลับเปิด/ปิด">
                                        @include('admin.riders.partials.pill', ['pillTone' => $category->is_active ? 'ok' : 'mute', 'pillText' => $category->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่', 'pillIcon' => $category->is_active ? 'fa-toggle-on' : 'fa-toggle-off', 'pillTitle' => null])
                                    </button>
                                </form>
                            </td>
                            <td class="act">
                                <div class="flex justify-end gap-[7px]">
                                    <button type="button" class="tr-btn tr-btn-sm" @click="openEdit(@js(['id' => $category->id, 'name' => $category->name, 'icon' => $category->icon, 'description' => $category->description, 'is_active' => (bool) $category->is_active]))">
                                        <i class="fas fa-pen"></i> แก้ไข
                                    </button>
                                    <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px] ![color:var(--w-bad)]" title="ลบ"
                                            @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.categories.destroy', $category), 'title' => 'ลบหมวดหมู่ '.$category->name, 'message' => (int) $category->listings_count > 0 ? 'หมวดนี้มีสินค้า '.(int) $category->listings_count.' รายการ ระบบจะไม่ยอมให้ลบ — ย้ายสินค้าออกก่อน' : 'ลบแล้วกู้คืนไม่ได้', 'reason' => 'none', 'confirm' => 'ลบหมวดหมู่', 'tone' => 'bad', 'icon' => 'fa-trash', 'fields' => ['_method' => 'DELETE']]))">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ยังไม่มีหมวดหมู่ กด &quot;เพิ่มหมวดหมู่&quot; เพื่อเริ่มต้น" icon="fa-folder-open" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ===== โมดัลเพิ่ม/แก้ไข ===== --}}
    <div x-show="modal" x-cloak @keydown.escape.window="modal = false">
        <div class="[position:fixed] [inset:0] [z-index:85] flex items-center justify-center p-[16px] [background:rgba(0,0,0,.5)]" @click.self="modal = false">
            <form method="POST" :action="editingId ? updateUrl.replace('__ID__', editingId) : storeUrl" class="tr-card !w-full !max-w-[480px] !p-[22px] ![max-height:calc(100vh_-_32px)] !overflow-y-auto"

                  @submit="saving = true">
                @csrf
                <template x-if="editingId">
                    <input type="hidden" name="_method" value="PUT">
                </template>
                <div class="flex justify-between items-center gap-[10px] mb-[16px]">
                    <div class="text-base font-semibold text-[16px]" x-text="editingId ? 'แก้ไขหมวดหมู่' : 'เพิ่มหมวดหมู่ใหม่'"></div>
                    <button type="button" class="tr-btn tr-btn-sm !w-[34px] !h-[34px]" @click="modal = false" title="ปิด"><i class="fas fa-xmark"></i></button>
                </div>
                <div class="flex flex-col gap-[14px]">
                    <div class="grid [grid-template-columns:90px_1fr] gap-[12px]">
                        <label>
                            <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ไอคอน</span>
                            <input type="text" name="icon" x-model="form.icon" maxlength="10" class="tr-input !text-center !text-[20px] !p-[8px]" placeholder="🥬">
                        </label>
                        <label>
                            <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">ชื่อหมวดหมู่ <span class="[color:var(--w-bad)]">*</span></span>
                            <input type="text" name="name" x-model="form.name" required maxlength="100" class="tr-input" placeholder="เช่น ผักสด ผลไม้ อาหารปรุงสำเร็จ">
                        </label>
                    </div>
                    <label>
                        <span class="block text-[12.5px] text-tr-muted font-semibold mb-[6px]">คำอธิบาย</span>
                        <textarea name="description" x-model="form.description" rows="3" maxlength="500" class="tr-textarea ![resize:vertical]" placeholder="คำอธิบายสั้นๆ ของหมวดนี้"></textarea>
                    </label>
                    <label class="flex items-center gap-[10px] cursor-pointer text-[13px]">
                        <input type="hidden" name="is_active" value="0">
                        <input class="w-[18px] h-[18px] [accent-color:var(--accent1)]" type="checkbox" name="is_active" value="1" x-model="form.is_active">
                        เปิดให้ผู้ซื้อเห็นหมวดนี้
                    </label>
                </div>
                <div class="flex gap-[10px] mt-[18px]">
                    <button type="button" class="tr-btn !flex-1" @click="modal = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary !flex-1" :disabled="saving">
                        <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                        <span x-text="editingId ? 'บันทึกการแก้ไข' : 'สร้างหมวดหมู่'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
    /* จัดการหมวดหมู่ตลาดไทยพร้อม: โมดัลเพิ่ม/แก้ไข + ลากเรียงลำดับด้วย SortableJS */
    function w1CategoryManager() {
        return {
            storeUrl: @js(route('admin.fresh-market.categories.store')),
            updateUrl: @js(route('admin.fresh-market.categories.update', ['category' => '__ID__'])),
            reorderUrl: @js(route('admin.fresh-market.categories.reorder')),
            modal: false,
            saving: false,
            editingId: null,
            form: { icon: '', name: '', description: '', is_active: true },
            orderMessage: '',
            orderOk: true,
            init() {
                this.$nextTick(() => {
                    if (!window.Sortable || !this.$refs.list || !this.$refs.list.querySelector('tr[data-id]')) return;
                    Sortable.create(this.$refs.list, {
                        animation: 160,
                        handle: '.w1-handle',
                        draggable: 'tr[data-id]',
                        onEnd: () => this.saveOrder(),
                    });
                });
            },
            openCreate() {
                this.editingId = null;
                this.form = { icon: '', name: '', description: '', is_active: true };
                this.saving = false;
                this.modal = true;
            },
            openEdit(category) {
                this.editingId = category.id;
                this.form = { icon: category.icon || '', name: category.name || '', description: category.description || '', is_active: !!category.is_active };
                this.saving = false;
                this.modal = true;
            },
            async saveOrder() {
                const order = Array.from(this.$refs.list.querySelectorAll('tr[data-id]')).map((row) => parseInt(row.dataset.id, 10));
                try {
                    const res = await fetch(this.reorderUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ order: order }),
                    });
                    const json = await res.json().catch(() => ({}));
                    this.orderOk = res.ok && json.success !== false;
                    this.orderMessage = this.orderOk ? (json.message || 'บันทึกลำดับหมวดหมู่แล้ว') : 'บันทึกลำดับไม่สำเร็จ กรุณารีเฟรชหน้าแล้วลองใหม่';
                } catch (e) {
                    this.orderOk = false;
                    this.orderMessage = 'บันทึกลำดับไม่สำเร็จ ตรวจการเชื่อมต่อแล้วลองใหม่';
                }
                setTimeout(() => { this.orderMessage = ''; }, 3500);
            },
        };
    }
</script>
@endpush
