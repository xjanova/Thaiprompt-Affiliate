@extends('layouts.admin-royal')

@section('title', 'บัญชีตรวจสลิป SlipOK')

@section('content')
{{-- หมุนเวียนหลายบัญชี SlipOK กันโควต้าฟรี (~100/เดือน) ตันทั้งระบบ --}}
<div x-data="slipokPool()">
<x-royal.page-header title="บัญชีตรวจสลิป SlipOK" icon="fa-id-card" sub="หมุนเวียนหลายบัญชี SlipOK กันโควต้าฟรี (~100/เดือน) ตันทั้งระบบ">
    <a href="{{ route('admin.fortune.slip-logs.index') }}" class="tr-btn"><i class="fas fa-receipt" aria-hidden="true"></i> ประวัติตรวจสลิป</a>
    <button type="button" @click="openAdd()" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชี</button>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @php
        // 🧮 สรุปตัวเลขรวมของ pool (คำนวณฝั่ง server ไม่ใช้ chart lib)
        $totalAccounts = $accounts->count();
        $activeAccounts = $accounts->where('is_active', true)->count();
        $threshold = (int) ($settings->slipok_pool_threshold ?? 10);
        $totalRemaining = $accounts->sum(fn ($a) => $a->remainingQuota());
        $totalQuota = $accounts->sum('monthly_quota');
        $totalUsed = $accounts->sum('used_this_month');
        $usedPct = $totalQuota > 0 ? min(100, round($totalUsed / $totalQuota * 100)) : 0;
    @endphp
    <x-royal.stats :items="[
        ['label' => 'บัญชีทั้งหมด', 'value' => number_format($totalAccounts), 'icon' => 'fa-id-card', 'note' => 'เปิดใช้ '.number_format($activeAccounts).' บัญชี'],
        ['label' => 'โควต้าคงเหลือรวม', 'value' => number_format($totalRemaining), 'icon' => 'fa-gauge', 'tone' => $totalRemaining <= $threshold ? 'warning' : 'success', 'note' => 'จาก '.number_format($totalQuota).' โควต้า/เดือน'],
        ['label' => 'ใช้ไปเดือนนี้', 'value' => number_format($totalUsed), 'icon' => 'fa-chart-pie', 'note' => 'ใช้ไป '.$usedPct.'% ของโควต้ารวม'],
        ['label' => 'โหมดปัจจุบัน', 'value' => $modes[$settings->slipok_pool_mode ?? 'near_empty'] ?? ($settings->slipok_pool_mode ?? '—'), 'icon' => 'fa-sliders', 'note' => ($settings->slipok_pool_enabled ?? false) ? 'เปิดใช้ Pool' : 'ปิด Pool'],
    ]" />

    {{-- ===== โหมดการหมุนบัญชี ===== --}}
    <x-royal.card title="โหมดการหมุนบัญชี" icon="fa-sliders">
        <form method="POST" action="{{ route('admin.fortune.slipok-accounts.update-mode') }}" class="grid gap-4 md:grid-cols-4 md:items-end" data-once>
            @csrf
            @method('PUT')
            <label class="flex items-center gap-2 cursor-pointer md:pb-2">
                <input type="checkbox" name="slipok_pool_enabled" value="1" class="tr-switch" @checked($settings->slipok_pool_enabled ?? false)>
                <span class="font-semibold">เปิดใช้ Pool</span>
            </label>
            <div>
                <label class="tr-label" for="slipok_pool_mode">โหมด</label>
                <select name="slipok_pool_mode" id="slipok_pool_mode" class="tr-select w-full">
                    @foreach($modes as $key => $label)
                        <option value="{{ $key }}" @selected(($settings->slipok_pool_mode ?? 'near_empty') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="slipok_pool_threshold">เกณฑ์ใกล้หมด (near-empty)</label>
                <input type="number" name="slipok_pool_threshold" id="slipok_pool_threshold" min="1" value="{{ $settings->slipok_pool_threshold ?? 10 }}" class="tr-input w-full">
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกโหมด</button>
        </form>
        <ul class="tr-hint mt-4 space-y-1">
            <li><b>near-empty</b> · เหลือ &lt; เกณฑ์ → สลับถัดไป</li>
            <li><b>failover</b> · ใช้จนหมด/พังค่อยสลับ</li>
            <li><b>balance</b> · เฉลี่ย เลือกตัวเหลือมากสุด</li>
            <li>ทุกโหมดมี <b>auto-failover</b> เมื่อ API หมดโควต้า/คีย์พังในระหว่างยิง</li>
        </ul>
    </x-royal.card>

    {{-- ===== บัญชีใน Pool ===== --}}
    <section class="tr-card">
        @if($accounts->isEmpty())
            <x-royal.empty title="ยังไม่มีบัญชีใน pool" text="กด “เพิ่มบัญชี” เพื่อเริ่ม" icon="fa-id-card">
                <button type="button" @click="openAdd()" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชี</button>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>ลำดับ</th><th>บัญชี</th><th>Branch ID</th><th>API Key</th><th class="num">ใช้/โควต้า</th><th class="num">คงเหลือ</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($accounts as $a)
                            @php
                                $remaining = $a->remainingQuota();
                                $isExhausted = $a->isExhausted();
                            @endphp
                            <tr>
                                <td data-label="ลำดับ">{{ $a->priority }}</td>
                                <td data-label="บัญชี">
                                    <div class="min-w-0">
                                        <span class="font-semibold">{{ $a->label ?: '—' }}</span>
                                        @if($a->last_error)
                                            <span class="sub text-tr-danger break-words" title="{{ $a->last_error }}"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ Str::limit($a->last_error, 60) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="Branch ID" class="font-mono text-xs">{{ $a->branch_id }}</td>
                                <td data-label="API Key" class="font-mono text-xs text-tr-muted">{{ $a->masked_key }}</td>
                                <td data-label="ใช้/โควต้า" class="num">{{ $a->used_this_month }} / {{ $a->monthly_quota }}</td>
                                <td data-label="คงเหลือ" class="num"><b class="{{ $remaining <= $threshold ? 'text-tr-warning' : 'text-tr-success' }}">{{ $remaining }}</b></td>
                                <td data-label="สถานะ">
                                    @if(!$a->is_active)
                                        <x-royal.status tone="neutral" icon="fa-circle-stop" label="ปิด" />
                                    @elseif($isExhausted)
                                        <x-royal.status tone="warning" icon="fa-hourglass-half" label="พัก" />
                                    @else
                                        <x-royal.status tone="success" icon="fa-circle-check" label="พร้อม" />
                                    @endif
                                </td>
                                <td data-label="จัดการ" class="act">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        <button type="button" @click="testAccount({{ $a->id }})" :disabled="testing === {{ $a->id }}" class="tr-btn tr-btn-sm" title="ทดสอบการเชื่อมต่อ">
                                            <i class="fas" :class="testing === {{ $a->id }} ? 'fa-spinner fa-spin' : 'fa-plug-circle-bolt'" aria-hidden="true"></i> ทดสอบ
                                        </button>
                                        {{-- ครอบ @click ด้วย double-quote: Js::from() ให้ผลที่มี single-quote ข้างใน --}}
                                        <button type="button"
                                                @click="openEdit({{ Js::from([
                                                    'id' => $a->id,
                                                    'label' => $a->label,
                                                    'branch_id' => $a->branch_id,
                                                    'priority' => $a->priority,
                                                    'monthly_quota' => $a->monthly_quota,
                                                    'notes' => $a->notes,
                                                ]) }})"
                                                class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</button>
                                        <form method="POST" action="{{ route('admin.fortune.slipok-accounts.toggle', $a->id) }}" class="inline" data-once>
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm">
                                                <i class="fas {{ $a->is_active ? 'fa-toggle-on' : 'fa-toggle-off' }}" aria-hidden="true"></i> {{ $a->is_active ? 'ปิด' : 'เปิด' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.fortune.slipok-accounts.destroy', $a->id) }}" class="inline"
                                              data-confirm="ลบบัญชี {{ $a->label ?: $a->branch_id }} ?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>

    {{-- ===== หน้าต่างเพิ่ม / แก้ไข ===== --}}
    <div x-show="showModal" x-cloak class="tr-modal" @click.self="showModal = false" @keydown.escape.window="showModal = false" role="dialog" aria-modal="true">
        <div class="tr-modal-box">
            <div class="tr-modal-h">
                <i class="fas fa-id-card" aria-hidden="true"></i>
                <h2 x-text="form.id ? 'แก้ไขบัญชี SlipOK' : 'เพิ่มบัญชี SlipOK'"></h2>
            </div>
            <form :action="form.id
                    ? '{{ url('admin/fortune/slipok-accounts') }}/' + form.id
                    : '{{ route('admin.fortune.slipok-accounts.store') }}'"
                  method="POST" data-once>
                @csrf
                {{-- method spoof แบบมีอยู่ตลอด + bind (x-if บางครั้ง inject ไม่ทัน → 405 → แก้ไขไม่บันทึก) --}}
                <input type="hidden" name="_method" x-bind:value="form.id ? 'PUT' : 'POST'">

                <div class="tr-modal-b space-y-3">
                    <div>
                        <label class="tr-label" for="sk_label">ชื่อเรียก (label)</label>
                        <input type="text" name="label" id="sk_label" x-model="form.label" class="tr-input w-full">
                    </div>
                    <div>
                        <label class="tr-label" for="sk_branch">Branch ID <span class="text-tr-danger">*</span></label>
                        <input type="text" name="branch_id" id="sk_branch" x-model="form.branch_id" required class="tr-input w-full font-mono">
                    </div>
                    <div>
                        <label class="tr-label" for="sk_key">
                            API Key <span x-show="!form.id" class="text-tr-danger">*</span>
                            <span x-show="form.id" class="text-tr-muted">(เว้นว่าง = ไม่เปลี่ยน)</span>
                        </label>
                        <input type="text" name="api_key" id="sk_key" x-ref="apiKey" :required="!form.id" autocomplete="off" placeholder="SLIPOKXXXXXXX" class="tr-input w-full font-mono">
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="tr-label" for="sk_priority">ลำดับ (priority)</label>
                            <input type="number" name="priority" id="sk_priority" x-model="form.priority" min="0" class="tr-input w-full">
                        </div>
                        <div>
                            <label class="tr-label" for="sk_quota">โควต้า/เดือน</label>
                            <input type="number" name="monthly_quota" id="sk_quota" x-model="form.monthly_quota" min="1" class="tr-input w-full">
                        </div>
                    </div>
                    <div>
                        <label class="tr-label" for="sk_notes">หมายเหตุ</label>
                        <input type="text" name="notes" id="sk_notes" x-model="form.notes" class="tr-input w-full">
                    </div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" @click="showModal = false" class="tr-btn">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function slipokPool() {
    return {
        showModal: false,
        testing: null,
        form: { id: null, label: '', branch_id: '', priority: 100, monthly_quota: 100, notes: '' },
        openAdd() {
            this.form = { id: null, label: '', branch_id: '', priority: 100, monthly_quota: 100, notes: '' };
            this.clearKey();
            this.showModal = true;
        },
        openEdit(data) {
            this.form = {
                id: data.id,
                label: data.label || '',
                branch_id: data.branch_id || '',
                priority: data.priority ?? 100,
                monthly_quota: data.monthly_quota ?? 100,
                notes: data.notes || '',
            };
            this.clearKey();
            this.showModal = true;
        },
        // ช่อง API Key ไม่ผูก x-model — ต้องล้างเอง ไม่งั้นคีย์ที่พิมพ์ค้างจากบัญชีก่อนจะไปทับบัญชีถัดไป
        clearKey() {
            if (this.$refs.apiKey) this.$refs.apiKey.value = '';
        },
        toast(type, message) {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
        },
        async testAccount(id) {
            this.testing = id;
            try {
                const res = await fetch('{{ url('admin/fortune/slipok-accounts') }}/' + id + '/test', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json();
                if (data.success) {
                    this.toast('success', 'เชื่อมต่อสำเร็จ · โควต้าคงเหลือ: ' + (data.quota ?? '?') +
                          (data.specialQuota ? ' (+พิเศษ ' + data.specialQuota + ')' : '') +
                          (data.endDate ? ' · หมดอายุ: ' + data.endDate : ''));
                    setTimeout(() => window.location.reload(), 2500);
                } else {
                    this.toast('error', data.message || 'เชื่อมต่อไม่สำเร็จ');
                }
            } catch (e) {
                this.toast('error', 'ทดสอบไม่สำเร็จ: ' + e.message);
            } finally {
                this.testing = null;
            }
        },
    };
}
</script>
@endpush
