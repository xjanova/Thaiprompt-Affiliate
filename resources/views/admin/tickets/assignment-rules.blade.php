@extends('layouts.admin-royal')

@section('title', 'กฎการมอบหมาย Ticket')

@section('content')
{{--
    กฎการมอบหมาย Ticket อัตโนมัติ

    ปรับปรุงเพิ่มจากของเดิม:
    - ปุ่มแก้ไขเดิมแค่ alert("will be implemented") ทั้งที่ route PUT มีอยู่จริง
      → ต่อสายให้ใช้งานได้จริง (เติมค่าเดิมลงฟอร์ม + ส่ง PUT ไป /{id})
    - เพิ่มปุ่มเปิด/ปิดกฎ ต่อกับ route toggle ที่มีอยู่แล้วแต่ไม่เคยถูกเรียกจากหน้าไหน
--}}
@php
    $ruleList = collect($rules ?? []);
    $rulePayload = $ruleList->map(fn ($r) => [
        'id' => $r->id,
        'name' => $r->name,
        'category_id' => $r->category_id,
        'priority_filter' => $r->priority,
        'assign_to_user_id' => $r->specific_user_id,
        'priority' => $r->sort_order,
    ])->values();

    $prioColors = ['critical' => '#d9534f', 'high' => '#d6824a', 'medium' => '#e0a52e', 'low' => '#5689b8'];
    $prioLabels = ['critical' => 'วิกฤต', 'high' => 'สูง', 'medium' => 'ปานกลาง', 'low' => 'ต่ำ'];
@endphp

<div x-data="assignmentRules()" class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="กฎการมอบหมาย" icon="fa-user-check" sub="มอบหมาย Ticket ให้เจ้าหน้าที่โดยอัตโนมัติตามเงื่อนไข">
        <button type="button" class="tr-btn tr-btn-primary" @click="openCreate()">
            <i class="fas fa-plus"></i> เพิ่มกฎ
        </button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'กฎทั้งหมด', 'value' => number_format($ruleList->count()), 'icon' => 'fa-list-check'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($ruleList->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ปิดใช้งาน', 'value' => number_format($ruleList->where('is_active', false)->count()), 'icon' => 'fa-circle-pause'],
        ['label' => 'เจ้าหน้าที่ที่ถูกมอบหมาย', 'value' => number_format($ruleList->pluck('specific_user_id')->filter()->unique()->count()), 'icon' => 'fa-user-check', 'tone' => 'info'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'rules'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['ชื่อกฎ','เงื่อนไข: หมวดหมู่','เงื่อนไข: ความสำคัญ','มอบหมายให้','ลำดับ','สถานะ'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ruleList as $rule)
                        @php $pc = $prioColors[$rule->priority] ?? '#9a8f7c'; @endphp
                        <tr
                           >
                            {{-- ชื่อกฎ --}}
                            <td data-label="ชื่อกฎ">
                                <div class="text-sm font-bold text-tr-ink">{{ $rule->name }}</div>
                            </td>
                            {{-- หมวดหมู่ --}}
                            <td data-label="เงื่อนไข: หมวดหมู่">
                                <span class="tr-pill"><i class="fas fa-folder"></i> {{ $rule->category->name ?? 'ทุกหมวดหมู่' }}</span>
                            </td>
                            {{-- ความสำคัญ --}}
                            <td data-label="เงื่อนไข: ความสำคัญ">
                                @if($rule->priority)
                                    <span class="tr-pill font-bold" style="background:color-mix(in srgb, {{ $pc }} 18%, transparent); color:{{ $pc }}">
                                        <i class="fas fa-flag"></i> {{ $prioLabels[$rule->priority] ?? ucfirst($rule->priority) }}
                                    </span>
                                @else
                                    <span class="tr-pill">ทุกระดับ</span>
                                @endif
                            </td>
                            {{-- มอบหมายให้ --}}
                            <td data-label="มอบหมายให้">
                                @if($rule->specificUser)
                                    <div class="flex items-center gap-2">
                                        <span class="border border-tr-border w-7 h-7 rounded-full text-xs font-bold flex items-center justify-center shrink-0 bg-tr-info-fill">
                                            {{ mb_strtoupper(mb_substr($rule->specificUser->name ?: '?', 0, 1)) }}
                                        </span>
                                        <span class="text-sm text-tr-ink">{{ $rule->specificUser->name }}</span>
                                    </div>
                                @else
                                    <span class="text-tr-muted text-xs italic">ไม่ระบุ</span>
                                @endif
                            </td>
                            {{-- ลำดับ --}}
                            <td data-label="ลำดับ">
                                <span class="tr-pill is-warning">{{ $rule->sort_order }}</span>
                            </td>
                            {{-- สถานะ --}}
                            <td data-label="สถานะ">
                                @if($rule->is_active)
                                    <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                                @else
                                    <span class="tr-pill is-neutral"><i class="fas fa-circle-pause" aria-hidden="true"></i> ปิดใช้งาน</span>
                                @endif
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div class="inline-flex gap-1.5">
                                    <button type="button" class="tr-btn tr-btn-sm" title="แก้ไข" @click="openEdit({{ $rule->id }})">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    @component('admin.users._row-menu')
                                        @if(Route::has('admin.tickets.assignment-rules.toggle'))
                                        <form action="{{ route('admin.tickets.assignment-rules.toggle', $rule->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" title="{{ $rule->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}">
                                                <i class="fas {{ $rule->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }}"></i> {{ $rule->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}
                                            </button>
                                        </form>
                                    @endif
                                        <form action="{{ route('admin.tickets.assignment-rules.destroy', $rule->id) }}" method="POST"
                                          data-confirm="ลบกฎ &quot;{{ $rule->name }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger">
                                            <i class="fas fa-trash"></i> ลบ
                                        </button>
                                    </form>
                                    @endcomponent
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="full" colspan="7">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-user-check text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีกฎการมอบหมาย</div>
                                    <div class="text-xs mt-1">สร้างกฎแรกเพื่อให้ระบบมอบหมาย Ticket อัตโนมัติ</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ===== โมดัลสร้าง/แก้ไข ===== --}}
    <div class="tr-modal" x-show="open" x-cloak @click.self="open = false">
        <div class="tr-modal-box w-[min(600px,100%)]" role="dialog" aria-modal="true">
                <form :action="formAction" method="POST">
                    @csrf
                    <template x-if="editingId">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="tr-modal-h"><i class="fas fa-user-check" aria-hidden="true"></i><h2 x-text="editingId ? 'แก้ไขกฎการมอบหมาย' : 'เพิ่มกฎการมอบหมาย'"></h2><button type="button" class="tr-btn tr-btn-sm" @click="open = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>

                    <div class="tr-modal-b space-y-4">
                        <div>
                            <label class="tr-label">
                                ชื่อกฎ <span class="req">*</span>
                            </label>
                            <input class="tr-input" type="text" name="name" x-model="form.name" required placeholder="เช่น ปัญหาการชำระเงิน → ทีมการเงิน">
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="tr-label">เงื่อนไข: หมวดหมู่</label>
                                <select class="tr-select" name="category_id" x-model="form.category_id">
                                        <option value="">ทุกหมวดหมู่</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                            </div>

                            <div>
                                <label class="tr-label">เงื่อนไข: ความสำคัญ</label>
                                <select class="tr-select" name="priority_filter" x-model="form.priority_filter">
                                        <option value="">ทุกระดับ</option>
                                        @foreach($prioLabels as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                            </div>
                        </div>

                        <div>
                            <label class="tr-label">
                                มอบหมายให้ <span class="req">*</span>
                            </label>
                            <select class="tr-select" name="assign_to_user_id" x-model="form.assign_to_user_id" required>
                                    <option value="">เลือกเจ้าหน้าที่</option>
                                    @foreach($staffUsers as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                        </div>

                        <div>
                            <label class="tr-label">
                                <i class="fas fa-sort"></i> ลำดับการตรวจ
                            </label>
                            <div class="rounded-lg border border-tr-border bg-tr-sunken p-0">
                                {{-- min=1 ตาม validate ของ controller ('required|integer|min:1') — ใส่ 0 จะไม่ผ่าน --}}
                                <input class="w-full bg-transparent border-0 outline-none py-2.5 px-3 text-tr-ink text-sm" type="number" name="priority" x-model="form.priority" min="1" required
                                      >
                            </div>
                            <p class="tr-help">เลขน้อยถูกตรวจก่อน — กฎแรกที่ตรงเงื่อนไขจะถูกใช้ (เริ่มที่ 1)</p>
                        </div>
                    </div>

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
function assignmentRules() {
    return {
        open: false,
        editingId: null,
        rules: @js($rulePayload),
        storeUrl: @js(route('admin.tickets.assignment-rules.store')),
        form: { name: '', category_id: '', priority_filter: '', assign_to_user_id: '', priority: 1 },

        get formAction() {
            return this.editingId ? (this.storeUrl + '/' + this.editingId) : this.storeUrl;
        },

        openCreate() {
            this.editingId = null;
            this.form = { name: '', category_id: '', priority_filter: '', assign_to_user_id: '', priority: 1 };
            this.open = true;
        },

        openEdit(id) {
            const r = this.rules.find(x => x.id === id);
            if (!r) return;
            this.editingId = id;
            this.form = {
                name: r.name || '',
                category_id: r.category_id || '',
                priority_filter: r.priority_filter || '',
                assign_to_user_id: r.assign_to_user_id || '',
                priority: r.priority || 1,
            };
            this.open = true;
        },

        init() {
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') this.open = false;
            });
        },
    };
}
</script>
@endpush
@endsection
