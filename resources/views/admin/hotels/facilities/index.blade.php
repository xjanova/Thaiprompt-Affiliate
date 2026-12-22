@extends('layouts.admin-v3')

@section('title', 'จัดการสิ่งอำนวยความสะดวก')

@section('content')
<div class="" x-data="facilitiesManager()">
    {{-- Header Section --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6 gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                <i class="fas fa-concierge-bell text-tr-success"></i>
                จัดการสิ่งอำนวยความสะดวก
            </h1>
            <p class="text-tr-muted mt-1">จัดการรายการสิ่งอำนวยความสะดวกของโรงแรม</p>
        </div>
        <button @click="showAddModal = true"
                class="inline-flex items-center gap-2 px-6 py-3 text-white font-semibold rounded-lg transform transition-all bg-tr-success-fill">
            <i class="fas fa-plus"></i>
            <span>เพิ่มสิ่งอำนวยความสะดวก</span>
        </button>
    </div>

    {{-- Statistics Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm">ทั้งหมด</p>
                    <p class="text-3xl font-bold mt-1">{{ $facilities->count() }}</p>
                </div>
                <div class="rounded-full p-3 bg-white/15">
                    <i class="fas fa-list text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm">เปิดใช้งาน</p>
                    <p class="text-3xl font-bold mt-1">{{ $facilities->where('is_active', true)->count() }}</p>
                </div>
                <div class="rounded-full p-3 bg-white/15">
                    <i class="fas fa-check-circle text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm">ปิดใช้งาน</p>
                    <p class="text-3xl font-bold mt-1">{{ $facilities->where('is_active', false)->count() }}</p>
                </div>
                <div class="rounded-full p-3 bg-white/15">
                    <i class="fas fa-times-circle text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm">หมวดหมู่</p>
                    <p class="text-3xl font-bold mt-1">{{ $facilities->unique('category')->count() }}</p>
                </div>
                <div class="rounded-full p-3 bg-white/15">
                    <i class="fas fa-tags text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Main Table Card --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        {{-- Table Header --}}
        <div class="p-6 border-b border-tr-border">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink">รายการสิ่งอำนวยความสะดวก</h3>
                    <p class="text-sm text-tr-muted mt-1">ลากเพื่อเรียงลำดับ</p>
                </div>
                <div class="flex gap-2">
                    <select x-model="filterCategory"
                            class="px-4 py-2 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line transition-all bg-tr-surface">
                        <option value="">ทุกหมวดหมู่</option>
                        <option value="general">ทั่วไป</option>
                        <option value="recreation">สันทนาการ</option>
                        <option value="service">บริการ</option>
                        <option value="food">อาหาร</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider w-20">
                            ลำดับ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider w-24">
                            ไอคอน
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            ชื่อ
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            หมวดหมู่
                        </th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">
                            สถานะ
                        </th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider w-40">
                            จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface" id="sortable">
                    @forelse($facilities as $facility)
                        <tr data-id="{{ $facility->id }}"
                            class="hover:bg-tr-sunken transition-colors group"
                            x-show="filterCategory === '' || filterCategory === '{{ $facility->category }}'">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-grip-vertical text-tr-muted cursor-move hover:text-tr-ink transition-colors"
                                       title="ลากเพื่อเรียงลำดับ"></i>
                                    <span class="text-sm font-medium text-tr-ink">{{ $facility->sort_order }}</span>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center justify-center w-12 h-12 rounded-lg bg-tr-success-soft">
                                    <i class="fas fa-{{ $facility->icon }} text-2xl text-tr-success"></i>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-medium text-tr-ink">{{ $facility->name }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @php
                                    $categoryColors = [
                                        'general' => 'text-tr-info bg-tr-info-soft',
                                        'recreation' => 'text-tr-gold-ink bg-tr-raised',
                                        'service' => 'text-tr-success bg-tr-success-soft',
                                        'food' => 'text-tr-warning bg-tr-warning-soft',
                                    ];
                                    $categoryLabels = [
                                        'general' => 'ทั่วไป',
                                        'recreation' => 'สันทนาการ',
                                        'service' => 'บริการ',
                                        'food' => 'อาหาร',
                                    ];
                                @endphp
                                <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full {{ $categoryColors[$facility->category] ?? 'text-tr-ink bg-tr-sunken' }}">
                                    {{ $categoryLabels[$facility->category] ?? $facility->category }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <label class="relative inline-flex items-center cursor-pointer"
                                       title="{{ $facility->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}">
                                    <input type="checkbox"
                                           class="sr-only peer"
                                           {{ $facility->is_active ? 'checked' : '' }}
                                           onchange="toggleStatus({{ $facility->id }}, this)">
                                    <div class="w-11 h-6 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-tr-gold-line rounded-full peer peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-tr-border after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-tr-border after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-tr-success-fill bg-tr-sunken"></div>
                                </label>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex items-center justify-end gap-2">
                                    <button @click="editFacility({{ $facility->id }}, '{{ $facility->name }}', '{{ $facility->icon }}', '{{ $facility->category }}')"
                                            class="inline-flex items-center gap-1 px-3 py-2 text-tr-info rounded-lg hover:bg-tr-info-soft transition-colors bg-tr-info-soft"
                                            title="แก้ไข">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button @click="deleteFacility({{ $facility->id }})"
                                            class="inline-flex items-center gap-1 px-3 py-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition-colors bg-tr-danger-soft"
                                            title="ลบ">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <i class="fas fa-inbox text-6xl text-tr-muted mb-4"></i>
                                    <p class="text-tr-muted text-lg">ยังไม่มีข้อมูล</p>
                                    <p class="text-tr-muted text-sm mt-1">เพิ่มสิ่งอำนวยความสะดวกใหม่เพื่อเริ่มต้น</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Add Modal --}}
    <div x-show="showAddModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="modal-title"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="showAddModal = false">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            {{-- Background overlay --}}
            <div x-show="showAddModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-opacity-75 dark:bg-opacity-75 transition-opacity bg-tr-surface"
                 @click="showAddModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            {{-- Modal panel --}}
            <div x-show="showAddModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-xl text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">

                <form action="{{ route('admin.hotels.facilities.store') }}" method="POST">
                    @csrf

                    {{-- Modal Header --}}
                    <div class="px-6 py-4 bg-tr-navy">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-semibold text-white flex items-center gap-2">
                                <i class="fas fa-plus-circle"></i>
                                เพิ่มสิ่งอำนวยความสะดวก
                            </h3>
                            <button type="button"
                                    @click="showAddModal = false"
                                    class="text-white hover:text-white/80 transition-colors">
                                <i class="fas fa-times text-xl"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Modal Body --}}
                    <div class="px-6 py-6 space-y-6">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-tag text-tr-success mr-1"></i>
                                ชื่อ <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="name"
                                   required
                                   class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface"
                                   placeholder="เช่น Wi-Fi ฟรี, สระว่ายน้ำ">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-icons text-tr-gold-ink mr-1"></i>
                                ไอคอน (Font Awesome) <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="icon"
                                   required
                                   class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface"
                                   placeholder="wifi, swimming-pool, parking">
                            <p class="mt-2 text-sm text-tr-muted">
                                ดูไอคอนเพิ่มเติมที่ <a href="https://fontawesome.com/icons" target="_blank" class="text-tr-success hover:underline">FontAwesome</a>
                            </p>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-folder text-tr-info mr-1"></i>
                                หมวดหมู่
                            </label>
                            <select name="category"
                                    class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                                <option value="general">🏨 ทั่วไป</option>
                                <option value="recreation">🎯 สันทนาการ</option>
                                <option value="service">🛎️ บริการ</option>
                                <option value="food">🍽️ อาหาร</option>
                            </select>
                        </div>
                    </div>

                    {{-- Modal Footer --}}
                    <div class="px-6 py-4 flex flex-col-reverse sm:flex-row sm:justify-end gap-3 bg-tr-sunken">
                        <button type="button"
                                @click="showAddModal = false"
                                class="w-full sm:w-auto px-6 py-3 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors font-medium bg-tr-sunken">
                            ยกเลิก
                        </button>
                        <button type="submit"
                                class="w-full sm:w-auto px-6 py-3 text-white rounded-lg transition-all font-semibold bg-tr-success-fill">
                            <i class="fas fa-save mr-2"></i>บันทึก
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Edit Modal --}}
    <div x-show="showEditModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         aria-labelledby="modal-title"
         role="dialog"
         aria-modal="true"
         @keydown.escape.window="showEditModal = false">
        <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
            {{-- Background overlay --}}
            <div x-show="showEditModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0"
                 x-transition:enter-end="opacity-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="fixed inset-0 bg-opacity-75 dark:bg-opacity-75 transition-opacity bg-tr-surface"
                 @click="showEditModal = false"></div>

            <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>

            {{-- Modal panel --}}
            <div x-show="showEditModal"
                 x-transition:enter="ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave="ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                 x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                 class="inline-block align-bottom rounded-xl text-left overflow-hidden transform transition-all sm:my-8 sm:align-middle sm:max-w-lg sm:w-full bg-tr-surface">

                <form :action="`{{ url('admin/hotels/facilities') }}/${editId}`" method="POST">
                    @csrf
                    @method('PUT')

                    {{-- Modal Header --}}
                    <div class="px-6 py-4 bg-tr-navy">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-semibold text-white flex items-center gap-2">
                                <i class="fas fa-edit"></i>
                                แก้ไขสิ่งอำนวยความสะดวก
                            </h3>
                            <button type="button"
                                    @click="showEditModal = false"
                                    class="text-white hover:text-white/80 transition-colors">
                                <i class="fas fa-times text-xl"></i>
                            </button>
                        </div>
                    </div>

                    {{-- Modal Body --}}
                    <div class="px-6 py-6 space-y-6">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-tag text-tr-info mr-1"></i>
                                ชื่อ <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="name"
                                   x-model="editName"
                                   required
                                   class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-icons text-tr-gold-ink mr-1"></i>
                                ไอคอน (Font Awesome) <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="icon"
                                   x-model="editIcon"
                                   required
                                   class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                <i class="fas fa-folder text-tr-success mr-1"></i>
                                หมวดหมู่
                            </label>
                            <select name="category"
                                    x-model="editCategory"
                                    class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition-all bg-tr-surface">
                                <option value="general">🏨 ทั่วไป</option>
                                <option value="recreation">🎯 สันทนาการ</option>
                                <option value="service">🛎️ บริการ</option>
                                <option value="food">🍽️ อาหาร</option>
                            </select>
                        </div>
                    </div>

                    {{-- Modal Footer --}}
                    <div class="px-6 py-4 flex flex-col-reverse sm:flex-row sm:justify-end gap-3 bg-tr-sunken">
                        <button type="button"
                                @click="showEditModal = false"
                                class="w-full sm:w-auto px-6 py-3 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors font-medium bg-tr-sunken">
                            ยกเลิก
                        </button>
                        <button type="submit"
                                class="w-full sm:w-auto px-6 py-3 rounded-lg transition-all font-semibold bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-save mr-2"></i>บันทึกการแก้ไข
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
function facilitiesManager() {
    return {
        showAddModal: false,
        showEditModal: false,
        editId: null,
        editName: '',
        editIcon: '',
        editCategory: 'general',
        filterCategory: '',

        init() {
            // Initialize SortableJS
            const el = document.getElementById('sortable');
            if (el) {
                Sortable.create(el, {
                    handle: '.fa-grip-vertical',
                    animation: 150,
                    onEnd: (evt) => {
                        const order = Array.from(el.querySelectorAll('tr[data-id]'))
                            .map(row => row.dataset.id);

                        fetch('{{ route("admin.hotels.facilities.reorder") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ order })
                        });
                    }
                });
            }
        },

        editFacility(id, name, icon, category) {
            this.editId = id;
            this.editName = name;
            this.editIcon = icon;
            this.editCategory = category;
            this.showEditModal = true;
        },

        deleteFacility(id) {
            if (confirm('คุณต้องการลบรายการนี้?')) {
                fetch(`{{ url('admin/hotels/facilities') }}/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                }).then(() => location.reload());
            }
        }
    }
}

function toggleStatus(id, checkbox) {
    fetch(`{{ url('admin/hotels/facilities') }}/${id}/toggle-status`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        }
    }).then(response => {
        if (!response.ok) {
            checkbox.checked = !checkbox.checked;
        }
    });
}
</script>

<style>
[x-cloak] {
    display: none !important;
}
</style>
@endpush
@endsection
