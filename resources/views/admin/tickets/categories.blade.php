@extends('layouts.admin-royal')

@section('title', 'หมวดหมู่ Ticket')

@section('content')
{{--
    หมวดหมู่ Ticket

    ปรับปรุงเพิ่มจากของเดิม:
    - ปุ่มแก้ไขเดิมแค่ alert("will be implemented") ทั้งที่ route PUT มีอยู่จริง
      → ต่อสายให้ใช้งานได้จริง (เติมค่าเดิมลงฟอร์ม + ส่ง PUT)
    - เดิมไม่มีปุ่มลบเลย ทั้งที่ route DELETE มีอยู่จริง → เพิ่มให้ พร้อม confirm
    - เดิม modal ใช้ raw JS + <script> ลอยใน section → ย้ายมาใช้ Alpine + @push('scripts')
--}}
@php
    $catList = collect($categories ?? []);
    // ส่งข้อมูลหมวดหมู่ให้ Alpine ใช้เติมฟอร์มตอนกดแก้ไข
    $catPayload = $catList->map(fn ($c) => [
        'id' => $c->id,
        'name' => $c->name,
        'description' => $c->description,
        'icon' => $c->icon,
        'color' => $c->color ?: '#e0a52e',
        'sort_order' => $c->sort_order ?? 0,
        'is_active' => (bool) ($c->is_active ?? true),
    ])->values();
    $mostUsed = $catList->sortByDesc('tickets_count')->first();
@endphp

<div x-data="ticketCategories()" class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="หมวดหมู่ Ticket" icon="fa-folder" sub="จัดการหมวดหมู่สำหรับระบบ Ticket Support">
        <button type="button" class="tr-btn tr-btn-primary" @click="openCreate()">
            <i class="fas fa-plus"></i> เพิ่มหมวดหมู่
        </button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'หมวดหมู่ทั้งหมด', 'value' => number_format($catList->count()), 'icon' => 'fa-folder'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($catList->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'Ticket ทั้งหมด', 'value' => number_format($catList->sum('tickets_count')), 'icon' => 'fa-ticket', 'tone' => 'info'],
        ['label' => 'ใช้มากที่สุด', 'value' => $mostUsed->name ?? '—', 'icon' => 'fa-star'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'categories'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['ID','ชื่อหมวดหมู่','คำอธิบาย','ไอคอน','จำนวน Ticket','สถานะ'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($catList as $category)
                        <tr
                           >
                            {{-- ID --}}
                            <td data-label="ID">
                                <span class="border border-tr-border bg-tr-surface w-[30px] h-[30px] rounded-full text-xs font-bold inline-flex items-center justify-center">{{ $category->id }}</span>
                            </td>
                            {{-- ชื่อ --}}
                            <td data-label="ชื่อหมวดหมู่">
                                <div class="flex items-center gap-2">
                                    @if($category->color ?? null)
                                        <span class="w-[11px] h-[11px] rounded-full shrink-0" style="background:{{ $category->color }}"></span>
                                    @endif
                                    <span class="text-sm font-bold text-tr-ink">{{ $category->name ?? '—' }}</span>
                                </div>
                            </td>
                            {{-- คำอธิบาย --}}
                            <td class="text-sm text-tr-muted" data-label="คำอธิบาย">
                                {{ Str::limit($category->description ?: 'ไม่มีคำอธิบาย', 50) }}
                            </td>
                            {{-- ไอคอน --}}
                            <td data-label="ไอคอน">
                                @if($category->icon ?? null)
                                    <span class="rounded-lg border border-tr-border bg-tr-surface w-9 h-9 text-sm inline-flex items-center justify-center" style="background:{{ $category->color ?: '#e0a52e' }}">
                                        <i class="{{ $category->icon }} text-white"></i>
                                    </span>
                                @else
                                    <span class="text-tr-muted">—</span>
                                @endif
                            </td>
                            {{-- จำนวน Ticket --}}
                            <td data-label="จำนวน Ticket">
                                <span class="tr-pill bg-tr-info-soft text-tr-info">
                                    <i class="fas fa-ticket"></i> {{ number_format($category->tickets_count ?? 0) }}
                                </span>
                            </td>
                            {{-- สถานะ --}}
                            <td data-label="สถานะ">
                                @if($category->is_active ?? true)
                                    <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                                @else
                                    <span class="tr-pill is-neutral"><i class="fas fa-circle-pause" aria-hidden="true"></i> ปิดใช้งาน</span>
                                @endif
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div class="inline-flex gap-1.5">
                                    <button type="button" class="tr-btn tr-btn-sm" title="แก้ไข"
                                            @click="openEdit({{ $category->id }})">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <form class="inline" method="POST" action="{{ route('admin.tickets.categories.destroy', $category->id) }}"
                                          data-confirm="ลบหมวดหมู่ &quot;{{ $category->name }}&quot; ใช่หรือไม่? Ticket ที่อยู่ในหมวดนี้จะไม่มีหมวดหมู่" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm text-tr-danger" title="ลบ">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="7">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-folder-open text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีหมวดหมู่</div>
                                    <div class="text-xs mt-1">สร้างหมวดหมู่แรกเพื่อจัดระเบียบ Ticket</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===== โมดัลเพิ่ม/แก้ไข ===== --}}
    <div class="tr-modal" x-show="open" x-cloak @click.self="open = false">
        <div class="tr-modal-box w-[min(560px,100%)]" role="dialog" aria-modal="true">
                <form :action="formAction" method="POST">
                    @csrf
                    {{-- ตอนแก้ไขต้องส่ง PUT ตาม route --}}
                    <template x-if="editingId">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    {{-- หัวโมดัล --}}
                    <div class="tr-modal-h"><i class="fas fa-folder-open" aria-hidden="true"></i><h2 x-text="editingId ? 'แก้ไขหมวดหมู่' : 'เพิ่มหมวดหมู่'"></h2><button type="button" class="tr-btn tr-btn-sm" @click="open = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>

                    <div class="tr-modal-b space-y-4">
                        {{-- ชื่อ --}}
                        <div>
                            <label class="tr-label">
                                ชื่อหมวดหมู่ <span class="req">*</span>
                            </label>
                            <input class="tr-input" type="text" name="name" x-model="form.name" required placeholder="เช่น ปัญหาทางเทคนิค">
                        </div>

                        {{-- คำอธิบาย --}}
                        <div>
                            <label class="tr-label">คำอธิบาย</label>
                            <textarea class="tr-textarea" name="description" x-model="form.description" rows="3" placeholder="คำอธิบายสั้นๆ ของหมวดหมู่นี้"></textarea>
                        </div>

                        {{-- ไอคอน + สี --}}
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="tr-label">
                                    <i class="fas fa-icons"></i> คลาสไอคอน
                                </label>
                                <input class="tr-input" type="text" name="icon" x-model="form.icon" placeholder="fas fa-wrench">
                                <p class="tr-help">คลาสของ FontAwesome</p>
                            </div>

                            <div>
                                <label class="tr-label">
                                    <i class="fas fa-palette"></i> สี
                                </label>
                                <input type="color" name="color" x-model="form.color" class="tr-input !p-1 !h-11">
                            </div>
                        </div>

                        {{-- ลำดับ --}}
                        <div>
                            <label class="tr-label">
                                <i class="fas fa-sort"></i> ลำดับการแสดง
                            </label>
                            <input class="tr-input" type="number" name="sort_order" x-model="form.sort_order" min="0">
                            <p class="tr-help">เลขน้อยแสดงก่อน</p>
                        </div>

                        {{-- เปิดใช้งาน --}}
                        <label class="flex items-center gap-2.5 p-3 rounded-lg border border-tr-border cursor-pointer">
                            {{-- hidden 0 นำหน้า: ถ้าไม่ติ๊ก เบราว์เซอร์จะไม่ส่ง is_active มาเลย
                                 controller ใช้ $request->only([...]) → ค่าเดิมจะค้าง ปิดไม่ลง --}}
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" x-model="form.is_active" class="tr-check">
                            <span class="font-semibold">
                                <i class="fas fa-circle-check"></i>เปิดใช้งาน (ผู้ใช้มองเห็น)
                            </span>
                        </label>
                    </div>

                    {{-- ท้ายโมดัล --}}
                    <div class="tr-modal-f">
                        <button type="button" class="tr-btn" @click="open = false">ยกเลิก</button>
                        <button type="submit" class="tr-btn tr-btn-primary">
                            <i class="fas fa-save"></i> บันทึก
                        </button>
                    </div>
                </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
function ticketCategories() {
    return {
        open: false,
        editingId: null,
        categories: @js($catPayload),
        storeUrl: @js(route('admin.tickets.categories.store')),
        // route แก้ไขใช้ id ต่อท้าย — สร้าง URL จาก store แล้วเติม id
        form: { name: '', description: '', icon: '', color: '#e0a52e', sort_order: 0, is_active: true },

        get formAction() {
            return this.editingId ? (this.storeUrl + '/' + this.editingId) : this.storeUrl;
        },

        openCreate() {
            this.editingId = null;
            this.form = { name: '', description: '', icon: '', color: '#e0a52e', sort_order: 0, is_active: true };
            this.open = true;
        },

        openEdit(id) {
            const c = this.categories.find(x => x.id === id);
            if (!c) return;
            this.editingId = id;
            this.form = {
                name: c.name || '',
                description: c.description || '',
                icon: c.icon || '',
                color: c.color || '#e0a52e',
                sort_order: c.sort_order || 0,
                is_active: !!c.is_active,
            };
            this.open = true;
        },

        init() {
            // ปิดโมดัลด้วยปุ่ม Escape
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') this.open = false;
            });
        },
    };
}
</script>
@endpush
@endsection
