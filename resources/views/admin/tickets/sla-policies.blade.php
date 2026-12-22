@extends('layouts.admin-royal')

@section('title', 'นโยบาย SLA')

@section('content')
{{--
    นโยบาย SLA

    ปรับปรุงเพิ่มจากของเดิม:
    - ปุ่มแก้ไขเดิมแค่ alert("will be implemented") ทั้งที่ route PUT มีอยู่จริง
      → ต่อสายให้ใช้งานได้จริง (เติมค่าเดิมลงฟอร์ม + ส่ง PUT ไป /{id})
--}}
@php
    $polList = collect($policies ?? []);
    $polPayload = $polList->map(fn ($p) => [
        'id' => $p->id,
        'name' => $p->name,
        'description' => $p->description,
        'category_id' => $p->category_id,
        'priority' => $p->priority,
        'first_response_time' => $p->first_response_time,
        'resolution_time' => $p->resolution_time,
        'business_hours_only' => (bool) $p->business_hours_only,
    ])->values();

    $prioColors = ['critical' => '#d9534f', 'high' => '#d6824a', 'medium' => '#e0a52e', 'low' => '#5689b8'];
    $prioLabels = ['critical' => 'วิกฤต', 'high' => 'สูง', 'medium' => 'ปานกลาง', 'low' => 'ต่ำ'];
@endphp

<div x-data="slaPolicies()" class="space-y-4 md:space-y-5">

    {{-- ===== Header ===== --}}
    <x-royal.page-header title="นโยบาย SLA" icon="fa-clock" sub="กำหนดเวลาตอบกลับและเวลาปิดงานที่รับประกัน">
        <button type="button" class="tr-btn tr-btn-primary" @click="openCreate()">
            <i class="fas fa-plus"></i> เพิ่มนโยบาย
        </button>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'นโยบายทั้งหมด', 'value' => number_format($polList->count()), 'icon' => 'fa-file-contract'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($polList->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'เฉพาะเวลาทำการ', 'value' => number_format($polList->where('business_hours_only', true)->count()), 'icon' => 'fa-business-time', 'tone' => 'warning'],
        ['label' => 'ตอบกลับเฉลี่ย (นาที)', 'value' => number_format(round((float) $polList->avg('first_response_time'))), 'icon' => 'fa-hourglass-start', 'tone' => 'info'],
    ]" />

    {{-- ===== ตาราง ===== --}}
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'sla'])
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        @foreach(['ชื่อนโยบาย','หมวดหมู่','ความสำคัญ','ตอบกลับแรก','ปิดงาน','เวลาทำการ','สถานะ'] as $th)
                            <th>{{ $th }}</th>
                        @endforeach
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($polList as $policy)
                        @php $pc = $prioColors[$policy->priority] ?? '#9a8f7c'; @endphp
                        <tr
                           >
                            {{-- ชื่อ --}}
                            <td data-label="ชื่อนโยบาย">
                                <div class="text-sm font-bold text-tr-ink">{{ $policy->name }}</div>
                                @if($policy->description)
                                    <div class="text-xs text-tr-muted mt-0.5">{{ Str::limit($policy->description, 50) }}</div>
                                @endif
                            </td>
                            {{-- หมวดหมู่ --}}
                            <td data-label="หมวดหมู่">
                                <span class="tr-pill"><i class="fas fa-folder"></i> {{ $policy->category->name ?? 'ทุกหมวดหมู่' }}</span>
                            </td>
                            {{-- ความสำคัญ --}}
                            <td data-label="ความสำคัญ">
                                @if($policy->priority)
                                    <span class="tr-pill is-{{ ['critical' => 'danger', 'high' => 'warning', 'medium' => 'info'][$policy->priority] ?? 'neutral' }}">
                                        <i class="fas fa-flag"></i> {{ $prioLabels[$policy->priority] ?? ucfirst($policy->priority) }}
                                    </span>
                                @else
                                    <span class="tr-pill">ทุกระดับ</span>
                                @endif
                            </td>
                            {{-- ตอบกลับแรก --}}
                            <td class="text-sm" data-label="ตอบกลับแรก">
                                <i class="fas fa-hourglass-start text-tr-info mr-1.5"></i>
                                <strong class="text-tr-ink">{{ number_format($policy->first_response_time) }}</strong>
                                <span class="text-tr-muted text-xs"> นาที</span>
                            </td>
                            {{-- ปิดงาน --}}
                            <td class="text-sm" data-label="ปิดงาน">
                                <i class="fas fa-hourglass-end text-tr-success mr-1.5"></i>
                                <strong class="text-tr-ink">{{ number_format($policy->resolution_time) }}</strong>
                                <span class="text-tr-muted text-xs"> นาที</span>
                            </td>
                            {{-- เวลาทำการ --}}
                            <td data-label="เวลาทำการ">
                                @if($policy->business_hours_only)
                                    <span class="tr-pill bg-tr-warning-soft text-tr-warning"><i class="fas fa-business-time"></i> เฉพาะเวลาทำการ</span>
                                @else
                                    <span class="tr-pill">ตลอด 24 ชม.</span>
                                @endif
                            </td>
                            {{-- สถานะ --}}
                            <td data-label="สถานะ">
                                @if($policy->is_active ?? true)
                                    <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</span>
                                @else
                                    <span class="tr-pill is-neutral"><i class="fas fa-circle-pause" aria-hidden="true"></i> ปิดใช้งาน</span>
                                @endif
                            </td>
                            {{-- จัดการ --}}
                            <td class="act">
                                <div class="inline-flex gap-1.5">
                                    <button type="button" class="tr-btn tr-btn-sm" title="แก้ไข" @click="openEdit({{ $policy->id }})">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                    <form class="inline" action="{{ route('admin.tickets.sla-policies.destroy', $policy->id) }}" method="POST"
                                          data-confirm="ลบนโยบาย &quot;{{ $policy->name }}&quot; ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
                            <td class="full" colspan="8">
                                <div class="text-center text-tr-muted py-11 px-0">
                                    <i class="fas fa-file-contract text-4xl block mb-2.5 opacity-50"></i>
                                    <div class="text-sm font-semibold">ยังไม่มีนโยบาย SLA</div>
                                    <div class="text-xs mt-1">สร้างนโยบายแรกเพื่อกำหนดเวลาตอบกลับที่รับประกัน</div>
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
        <div class="tr-modal-box w-[min(620px,100%)]" role="dialog" aria-modal="true">
                <form :action="formAction" method="POST">
                    @csrf
                    <template x-if="editingId">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="tr-modal-h"><i class="fas fa-clock" aria-hidden="true"></i><h2 x-text="editingId ? 'แก้ไขนโยบาย SLA' : 'เพิ่มนโยบาย SLA'"></h2><button type="button" class="tr-btn tr-btn-sm" @click="open = false" aria-label="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button></div>

                    <div class="tr-modal-b space-y-4">
                        <div>
                            <label class="tr-label">
                                ชื่อนโยบาย <span class="req">*</span>
                            </label>
                            <input class="tr-input" type="text" name="name" x-model="form.name" required>
                        </div>

                        <div>
                            <label class="tr-label">คำอธิบาย</label>
                            <textarea class="tr-textarea" name="description" x-model="form.description" rows="3"></textarea>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="tr-label">หมวดหมู่</label>
                                <select class="tr-select" name="category_id" x-model="form.category_id">
                                        <option value="">ทุกหมวดหมู่</option>
                                        @foreach($categories as $category)
                                            <option value="{{ $category->id }}">{{ $category->name }}</option>
                                        @endforeach
                                    </select>
                            </div>

                            <div>
                                <label class="tr-label">ความสำคัญ</label>
                                <select class="tr-select" name="priority" x-model="form.priority">
                                        <option value="">ทุกระดับ</option>
                                        @foreach($prioLabels as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="tr-label">
                                    <i class="fas fa-hourglass-start"></i> เวลาตอบกลับแรก (นาที) <span class="req">*</span>
                                </label>
                                <input class="tr-input" type="number" name="first_response_time" x-model="form.first_response_time" min="1" required>
                            </div>

                            <div>
                                <label class="tr-label">
                                    <i class="fas fa-hourglass-end"></i> เวลาปิดงาน (นาที) <span class="req">*</span>
                                </label>
                                <input class="tr-input" type="number" name="resolution_time" x-model="form.resolution_time" min="1" required>
                            </div>
                        </div>

                        <label class="flex items-center gap-2.5 p-3 rounded-lg border border-tr-border cursor-pointer">
                            {{-- ส่งค่า 0 เมื่อไม่ติ๊ก ไม่งั้นปิดตัวเลือกนี้ไม่ได้ --}}
                            <input type="hidden" name="business_hours_only" value="0">
                            <input type="checkbox" name="business_hours_only" value="1" x-model="form.business_hours_only" class="tr-check">
                            <span class="font-semibold">
                                <i class="fas fa-business-time"></i>นับเฉพาะเวลาทำการเท่านั้น
                            </span>
                        </label>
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
function slaPolicies() {
    return {
        open: false,
        editingId: null,
        policies: @js($polPayload),
        storeUrl: @js(route('admin.tickets.sla-policies.store')),
        form: { name: '', description: '', category_id: '', priority: '', first_response_time: 60, resolution_time: 1440, business_hours_only: false },

        get formAction() {
            return this.editingId ? (this.storeUrl + '/' + this.editingId) : this.storeUrl;
        },

        openCreate() {
            this.editingId = null;
            this.form = { name: '', description: '', category_id: '', priority: '', first_response_time: 60, resolution_time: 1440, business_hours_only: false };
            this.open = true;
        },

        openEdit(id) {
            const p = this.policies.find(x => x.id === id);
            if (!p) return;
            this.editingId = id;
            this.form = {
                name: p.name || '',
                description: p.description || '',
                category_id: p.category_id || '',
                priority: p.priority || '',
                first_response_time: p.first_response_time || 60,
                resolution_time: p.resolution_time || 1440,
                business_hours_only: !!p.business_hours_only,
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
