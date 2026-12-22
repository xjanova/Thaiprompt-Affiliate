@extends('layouts.admin-royal')

@section('title', 'จัดการสิ่งอำนวยความสะดวก')

@section('content')
@php
    $categoryLabels = ['general' => 'ทั่วไป', 'recreation' => 'สันทนาการ', 'service' => 'บริการ', 'food' => 'อาหาร'];
@endphp
<div x-data="facilitiesManager()">
    <x-royal.page-header title="จัดการสิ่งอำนวยความสะดวก" icon="fa-bell-concierge" sub="จัดการรายการสิ่งอำนวยความสะดวกของโรงแรม">
        <button type="button" class="tr-btn tr-btn-primary" @click="$refs.addModal.showModal()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสิ่งอำนวยความสะดวก</button>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
        <x-royal.kpi label="ทั้งหมด" :value="number_format($stats['total'])" icon="fa-list" />
        <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ปิดใช้งาน" :value="number_format($stats['inactive'])" icon="fa-circle-pause" tone="warning" />
        <x-royal.kpi label="หมวดหมู่" :value="number_format($stats['categories'])" icon="fa-tags" tone="info" />
    </div>

    <x-royal.card title="รายการสิ่งอำนวยความสะดวก" icon="fa-grip" flush class="overflow-hidden">
        <x-slot:actions>
            <span class="tr-hint hidden md:inline">ลากเพื่อเรียงลำดับ</span>
            <label class="tr-sr" for="fc-filter">กรองตามหมวดหมู่</label>
            <select id="fc-filter" x-model="filterCategory" class="tr-select w-48">
                <option value="">ทุกหมวดหมู่</option>
                @foreach($categoryLabels as $value => $text)
                    <option value="{{ $value }}">{{ $text }}</option>
                @endforeach
            </select>
        </x-slot:actions>
        @if($facilities->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ลำดับ</th><th>ไอคอน</th><th>ชื่อ</th><th>หมวดหมู่</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody id="sortable">
                        @foreach($facilities as $facility)
                            <tr data-id="{{ $facility->id }}" x-show="filterCategory === '' || filterCategory === @js($facility->category)">
                                <td data-label="ลำดับ"><span><i class="fas fa-grip-vertical drag-handle cursor-move text-tr-muted mr-2" title="ลากเพื่อเรียงลำดับ" aria-hidden="true"></i>{{ $facility->sort_order }}</span></td>
                                <td data-label="ไอคอน"><i class="fas fa-{{ $facility->icon }} text-xl text-tr-gold-ink" aria-hidden="true"></i></td>
                                <td data-label="ชื่อ"><b>{{ $facility->name }}</b></td>
                                <td data-label="หมวดหมู่"><span class="tr-pill">{{ $categoryLabels[$facility->category] ?? $facility->category ?? '-' }}</span></td>
                                <td data-label="สถานะ">
                                    <form method="POST" action="{{ route('admin.hotels.facilities.update', $facility->id) }}">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="name" value="{{ $facility->name }}">
                                        <input type="hidden" name="icon" value="{{ $facility->icon }}">
                                        <input type="hidden" name="category" value="{{ $facility->category }}">
                                        <input type="hidden" name="is_active" value="{{ $facility->is_active ? 0 : 1 }}">
                                        <button type="submit" class="tr-btn tr-btn-sm" title="กดเพื่อ{{ $facility->is_active ? 'ปิด' : 'เปิด' }}ใช้งาน">
                                            <i class="fas {{ $facility->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i>
                                            {{ $facility->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}
                                        </button>
                                    </form>
                                </td>
                                <td class="act">
                                    <button type="button" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"
                                            @click="editFacility(@js(['id' => $facility->id, 'name' => $facility->name, 'icon' => $facility->icon, 'category' => $facility->category]))"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                    <form method="POST" action="{{ route('admin.hotels.facilities.destroy', $facility->id) }}" class="inline"
                                          data-confirm="คุณต้องการลบรายการนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ยังไม่มีข้อมูล" text="เพิ่มสิ่งอำนวยความสะดวกใหม่เพื่อเริ่มต้น" icon="fa-bell-concierge" />
        @endif
    </x-royal.card>

    @if($facilities->hasPages())
        <div class="mt-5">{{ $facilities->links('components.royal.pagination') }}</div>
    @endif

    @foreach(['add', 'edit'] as $mode)
        <dialog class="tr-dialog" x-ref="{{ $mode }}Modal" aria-labelledby="{{ $mode }}Title">
            <form method="POST" @if($mode === 'add') action="{{ route('admin.hotels.facilities.store') }}" @else :action="`{{ url('admin/hotels/facilities') }}/${editId}`" @endif data-once>
                @csrf
                @if($mode === 'edit') @method('PUT') @endif
                <div class="tr-modal-h"><i class="fas {{ $mode === 'add' ? 'fa-plus' : 'fa-pen' }}" aria-hidden="true"></i><h2 id="{{ $mode }}Title">{{ $mode === 'add' ? 'เพิ่ม' : 'แก้ไข' }}สิ่งอำนวยความสะดวก</h2></div>
                <div class="tr-modal-b grid gap-4">
                    <div>
                        <label class="tr-label" for="{{ $mode }}-name">ชื่อ <span class="req">*</span></label>
                        <input type="text" id="{{ $mode }}-name" name="name" class="tr-input" required @if($mode === 'edit') x-model="editName" @else placeholder="เช่น Wi-Fi ฟรี, สระว่ายน้ำ" @endif>
                    </div>
                    <div>
                        <label class="tr-label" for="{{ $mode }}-icon">ไอคอน (Font Awesome) <span class="req">*</span></label>
                        <input type="text" id="{{ $mode }}-icon" name="icon" class="tr-input" required @if($mode === 'edit') x-model="editIcon" @else placeholder="wifi, swimming-pool, parking" @endif>
                        <p class="tr-help">ดูไอคอนเพิ่มเติมที่ <a href="https://fontawesome.com/icons" target="_blank" rel="noopener" class="tr-link">FontAwesome</a></p>
                    </div>
                    <div>
                        <label class="tr-label" for="{{ $mode }}-category">หมวดหมู่</label>
                        <select id="{{ $mode }}-category" name="category" class="tr-select" @if($mode === 'edit') x-model="editCategory" @endif>
                            @foreach($categoryLabels as $value => $text)
                                <option value="{{ $value }}">{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" onclick="this.closest('dialog').close()">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary">{{ $mode === 'add' ? 'บันทึก' : 'บันทึกการแก้ไข' }}</button>
                </div>
            </form>
        </dialog>
    @endforeach
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
function facilitiesManager() {
    return {
        editId: null,
        editName: '',
        editIcon: '',
        editCategory: 'general',
        filterCategory: '',

        init() {
            const el = document.getElementById('sortable');
            // หน้าถัดไปต้องต่อเลขลำดับจากหน้าก่อน
            const offset = @js(($facilities->firstItem() ?? 1) - 1);
            if (el && window.Sortable) {
                Sortable.create(el, {
                    handle: '.drag-handle',
                    animation: 150,
                    onEnd: async () => {
                        if (offset > 0) {
                            window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'warning', message: 'เรียงลำดับได้เฉพาะหน้าแรก' } }));
                            return;
                        }
                        const order = Array.from(el.querySelectorAll('tr[data-id]')).map(row => row.dataset.id);
                        const res = await fetch(@js(route('admin.hotels.facilities.reorder')), {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ order })
                        }).catch(() => null);
                        window.dispatchEvent(new CustomEvent('notify', { detail: res && res.ok
                            ? { type: 'success', message: 'บันทึกลำดับแล้ว' }
                            : { type: 'error', message: 'บันทึกลำดับไม่สำเร็จ' } }));
                    }
                });
            }
        },

        editFacility(f) {
            this.editId = f.id;
            this.editName = f.name;
            this.editIcon = f.icon;
            this.editCategory = f.category || 'general';
            this.$refs.editModal.showModal();
        }
    }
}
</script>
@endpush
