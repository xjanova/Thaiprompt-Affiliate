{{-- จัดการคอมมิชชั่นดูดวง — โครง "รายการ" (อนุมัติ/ปฏิเสธ/ปรับยอด/จ่าย/สร้างเอง + ตั้งค่าอัตรา) --}}
@extends('layouts.admin-royal')

@section('title', 'จัดการคอมมิชชัน')

@section('content')
@php
    $statusLabels = ['pending' => 'รอดำเนินการ', 'approved' => 'อนุมัติแล้ว', 'paid' => 'จ่ายแล้ว', 'rejected' => 'ปฏิเสธ'];
    $curStatus = $filters['status'] ?? 'all';
    // แท็บสถานะคงตัวกรองอื่นไว้
    $tabUrl = fn ($s) => route('admin.fortune.commissions.manage', array_merge(request()->except('page', 'status'), ['status' => $s]));
    $tabs = [['label' => 'ทั้งหมด', 'href' => $tabUrl('all'), 'active' => $curStatus === 'all', 'icon' => 'fa-layer-group']];
    foreach ([['pending', 'fa-clock'], ['approved', 'fa-circle-check'], ['paid', 'fa-money-bill-transfer'], ['rejected', 'fa-circle-xmark']] as [$s, $icon]) {
        $tabs[] = ['label' => $statusLabels[$s], 'href' => $tabUrl($s), 'active' => $curStatus === $s, 'icon' => $icon];
    }
    // ข้อความสรุปอัตราปัจจุบัน
    $rateText = fn ($type, $amount) => $type === 'percent' ? $amount.'%' : '฿'.$amount;
    $l1Rate = $rateText($settings?->fortune_level1_commission_type, $settings?->fortune_level1_commission_amount ?? 10);
    $l2Rate = $settings?->isFortuneLevel2Enabled() ? $rateText($settings->fortune_level2_commission_type, $settings->fortune_level2_commission_amount ?? 5) : 'ปิด';
    if ($settings?->isFortuneFlatPlanEnabled()) {
        $l1Rate = '฿'.number_format((float) $settings->fortune_flat_l1_amount, 0);
        $l2Rate = '฿'.number_format((float) $settings->fortune_flat_l2_amount, 0).' · '.$settings->fortuneFlatConditionText();
    }
@endphp

<div x-data="commissionManager()">
    <x-royal.page-header title="จัดการคอมมิชชัน" icon="fa-coins" sub="อนุมัติ ปฏิเสธ ปรับยอด จ่ายเงิน และตั้งอัตราค่าแนะนำดูดวง">
        <button type="button" class="tr-btn" @click="showSettings = !showSettings" :aria-expanded="showSettings"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าอัตรา</button>
        <button type="button" class="tr-btn tr-btn-primary" @click="showCreateModal = true"><i class="fas fa-plus" aria-hidden="true"></i> สร้างมือ</button>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        <x-royal.stats :items="[
            ['label' => 'รอดำเนินการ', 'value' => number_format($stats['pending_count']), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'warning', 'note' => '฿'.number_format($stats['pending_amount'], 2)],
            ['label' => 'อนุมัติแล้ว (รอจ่าย)', 'value' => number_format($stats['approved_count']), 'unit' => 'รายการ', 'icon' => 'fa-circle-check', 'tone' => 'info', 'note' => '฿'.number_format($stats['approved_amount'], 2)],
            ['label' => 'จ่ายแล้ว', 'value' => number_format($stats['paid_count']), 'unit' => 'รายการ', 'icon' => 'fa-money-bill-transfer', 'tone' => 'success', 'note' => '฿'.number_format($stats['paid_amount'], 2)],
            ['label' => 'อัตราปัจจุบัน', 'value' => 'L1 '.$l1Rate, 'icon' => 'fa-percent', 'note' => 'L2 '.$l2Rate],
        ]" />

        {{-- ตั้งค่าอัตรา (พับได้) --}}
        <section class="tr-card" x-show="showSettings" x-cloak>
            {{-- 💰 (2026-12-24) แผนอัตราเดียว: เปิดแล้วทับทุกอัตราด้านล่าง --}}
            <x-royal.section title="แผนอัตราเดียวทุกช่องทาง" icon="fa-coins" hint="จ่ายเป็นบาทต่อบิลที่ถึงยอดขั้นต่ำ บิลต่ำกว่านั้นไม่จ่าย — เปิดแล้วทับทุกอัตราด้านล่าง">
                <label class="tr-option">
                    <input type="checkbox" class="tr-switch" x-model="settingsForm.fortune_flat_plan_enabled">
                    <span class="font-semibold">ใช้แผนอัตราเดียว</span>
                </label>
                <div class="grid md:grid-cols-3 gap-4" x-show="settingsForm.fortune_flat_plan_enabled">
                    <div>
                        <label class="tr-label" for="s-fm">บิลขั้นต่ำ (บาท)</label>
                        <input id="s-fm" type="number" step="0.01" min="1" class="tr-input" x-model="settingsForm.fortune_flat_min_bill">
                    </div>
                    <div>
                        <label class="tr-label" for="s-f1">สายตรง (บาท/บิล)</label>
                        <input id="s-f1" type="number" step="0.01" min="0" class="tr-input" x-model="settingsForm.fortune_flat_l1_amount">
                    </div>
                    <div>
                        <label class="tr-label" for="s-f2">ชั้นสอง (บาท/บิล)</label>
                        <input id="s-f2" type="number" step="0.01" min="0" class="tr-input" x-model="settingsForm.fortune_flat_l2_amount">
                    </div>
                </div>
            </x-royal.section>
            <x-royal.section title="Level 1 — สายตรง" icon="fa-user">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="s-l1t">ประเภท</label>
                        <select id="s-l1t" class="tr-select" x-model="settingsForm.fortune_level1_commission_type">
                            <option value="fixed">คงที่ (บาท)</option>
                            <option value="percent">เปอร์เซ็นต์ (%)</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="s-l1a">จำนวน <span x-text="settingsForm.fortune_level1_commission_type === 'percent' ? '(%)' : '(บาท)'"></span></label>
                        <input id="s-l1a" type="number" step="0.01" min="0" class="tr-input" x-model="settingsForm.fortune_level1_commission_amount">
                    </div>
                </div>
            </x-royal.section>
            <x-royal.section title="Level 2 — ชั้นหลาน" icon="fa-users">
                <label class="tr-option">
                    <input type="checkbox" class="tr-switch" x-model="settingsForm.fortune_level2_enabled">
                    <span class="font-semibold">จ่ายคอมมิชชันชั้นหลาน</span>
                </label>
                <div class="grid md:grid-cols-2 gap-4" x-show="settingsForm.fortune_level2_enabled">
                    <div>
                        <label class="tr-label" for="s-l2t">ประเภท</label>
                        <select id="s-l2t" class="tr-select" x-model="settingsForm.fortune_level2_commission_type">
                            <option value="fixed">คงที่ (บาท)</option>
                            <option value="percent">เปอร์เซ็นต์ (%)</option>
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="s-l2a">จำนวน <span x-text="settingsForm.fortune_level2_commission_type === 'percent' ? '(%)' : '(บาท)'"></span></label>
                        <input id="s-l2a" type="number" step="0.01" min="0" class="tr-input" x-model="settingsForm.fortune_level2_commission_amount">
                    </div>
                </div>
                <p class="tr-hint" x-show="!settingsForm.fortune_level2_enabled">Level 2 ปิดอยู่ — ไม่จ่ายคอมมิชชันชั้นหลาน</p>
            </x-royal.section>
            {{-- บิลจากเว็บ/แอพจันทรา: % ของยอดบิล (ราคา 9-129฿ อัตราคงที่จะจ่ายเกินราคาไพ่ถูก) --}}
            <x-royal.section title="บิลเว็บ/แอพจันทรา" icon="fa-moon" hint="คิดเป็น % ของยอดบิล — บิล 99฿ ที่ 10% = 9.90฿">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="s-j1">สายตรง (%)</label>
                        <input id="s-j1" type="number" step="0.01" min="0" max="100" class="tr-input" x-model="settingsForm.fortune_juntra_l1_percent">
                    </div>
                    <div x-show="settingsForm.fortune_juntra_l2_enabled">
                        <label class="tr-label" for="s-j2">ชั้นหลาน (%)</label>
                        <input id="s-j2" type="number" step="0.01" min="0" max="100" class="tr-input" x-model="settingsForm.fortune_juntra_l2_percent">
                    </div>
                </div>
                <label class="tr-option">
                    <input type="checkbox" class="tr-check" x-model="settingsForm.fortune_juntra_l2_enabled">
                    <span>จ่ายชั้นหลานด้วย</span>
                </label>
                <div class="flex justify-end">
                    <button type="button" class="tr-btn tr-btn-primary" @click="saveSettings()" :disabled="savingSettings">
                        <i class="fas" :class="savingSettings ? 'fa-spinner fa-spin' : 'fa-floppy-disk'" aria-hidden="true"></i>
                        <span x-text="savingSettings ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'"></span>
                    </button>
                </div>
            </x-royal.section>
        </section>

        <section class="tr-card">
            <x-royal.tabs label="สถานะคอมมิชชัน" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.fortune.commissions.manage')" search="search" placeholder="ค้นหาชื่อ/อีเมล ผู้รับหรือผู้จ่าย" :keep="['status']">
                <select name="level" class="tr-select" aria-label="ชั้น">
                    <option value="all">ทุกชั้น</option>
                    <option value="1" @selected(($filters['level'] ?? '') == '1')>L1 สายตรง</option>
                    <option value="2" @selected(($filters['level'] ?? '') == '2')>L2 ชั้นหลาน</option>
                </select>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" class="tr-check" @change="toggleAll($event)" aria-label="เลือกทั้งหมด"></th>
                            <th>ผู้รับ</th><th>จากผู้ใช้</th><th>ชั้น</th><th class="num">จำนวน</th><th>สถานะ</th><th>วันที่</th><th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($commissions as $c)
                            <tr>
                                <td data-label="เลือก"><input type="checkbox" class="tr-check" :value="{{ $c->id }}" x-model="selectedIds" aria-label="เลือกรายการ {{ $c->id }}"></td>
                                <td data-label="ผู้รับ"><span>{{ Str::limit($c->user?->name ?? '—', 24) }}<span class="sub">{{ Str::limit($c->user?->email ?? '', 28) }}</span></span></td>
                                <td data-label="จากผู้ใช้">{{ Str::limit($c->fromUser?->name ?? '—', 24) }}</td>
                                <td data-label="ชั้น"><span class="tr-pill">L{{ $c->level }}</span></td>
                                <td data-label="จำนวน" class="num"><b>฿{{ number_format($c->amount, 2) }}</b></td>
                                <td data-label="สถานะ"><x-royal.status :value="$c->status" :label="$statusLabels[$c->status] ?? $c->status" /></td>
                                <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $c->created_at?->format('d/m/Y') }}<span class="sub">{{ $c->created_at?->format('H:i') }} น.</span></span></td>
                                <td class="act">
                                    @if($c->status === 'pending')
                                        <form class="inline" @submit.prevent="approveOne({{ $c->id }})" data-confirm="ต้องการอนุมัติคอมมิชชันนี้?" data-confirm-ok="อนุมัติ" data-confirm-amount="฿{{ number_format($c->amount, 2) }}">
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-success" :disabled="processing"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                                        </form>
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" @click="openRejectModal({{ $c->id }})"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                                    @endif
                                    @if($c->status === 'approved')
                                        <form class="inline" @submit.prevent="payOne({{ $c->id }})" data-confirm="ต้องการจ่ายคอมมิชชันนี้เข้า wallet?" data-confirm-ok="จ่ายเงิน" data-confirm-amount="฿{{ number_format($c->amount, 2) }}">
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary" :disabled="processing"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> จ่าย</button>
                                        </form>
                                    @endif
                                    @if(in_array($c->status, ['pending', 'approved']))
                                        <button type="button" class="tr-btn tr-btn-sm" @click="openAdjustModal({{ $c->id }}, {{ (float) $c->amount }})" title="ปรับยอด" aria-label="ปรับยอด"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="full"><x-royal.empty title="ไม่พบข้อมูลคอมมิชชัน" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{ $commissions->appends(request()->query())->links('components.royal.pagination') }}

        <div class="tr-bulk" x-show="selectedIds.length > 0" x-cloak>
            <span class="flex-1">เลือก <b x-text="selectedIds.length"></b> รายการ</span>
            <button type="button" class="tr-btn tr-btn-sm" @click="selectedIds = []"><i class="fas fa-xmark" aria-hidden="true"></i> ยกเลิกเลือก</button>
            <form @submit.prevent="bulkAction('approve')" :data-confirm="'ต้องการอนุมัติ ' + selectedIds.length + ' รายการ?'" data-confirm-ok="อนุมัติ">
                <button type="submit" class="tr-btn tr-btn-sm tr-btn-success" :disabled="processing"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติที่เลือก</button>
            </form>
            <form @submit.prevent="bulkAction('pay')" :data-confirm="'ต้องการจ่าย ' + selectedIds.length + ' รายการ?'" data-confirm-ok="จ่ายเงิน">
                <button type="submit" class="tr-btn tr-btn-sm tr-btn-gold" :disabled="processing"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> จ่ายที่เลือก</button>
            </form>
        </div>
    </div>

    <div class="tr-modal" x-show="showRejectModal" x-cloak @keydown.escape.window="showRejectModal = false">
        <div class="tr-modal-box" @click.outside="showRejectModal = false" role="dialog" aria-modal="true">
            <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i><h3>ปฏิเสธคอมมิชชัน</h3></div>
            <div class="tr-modal-b">
                <label class="tr-label" for="m-reason">เหตุผล (ไม่บังคับ)</label>
                <textarea id="m-reason" class="tr-textarea" x-model="rejectReason" rows="3" placeholder="ระบุเหตุผลที่ปฏิเสธ..."></textarea>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="showRejectModal = false">ยกเลิก</button>
                <button type="button" class="tr-btn tr-btn-danger" @click="confirmReject()" :disabled="processing"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันปฏิเสธ</button>
            </div>
        </div>
    </div>

    <div class="tr-modal" x-show="showAdjustModal" x-cloak @keydown.escape.window="showAdjustModal = false">
        <div class="tr-modal-box" @click.outside="showAdjustModal = false" role="dialog" aria-modal="true">
            <div class="tr-modal-h"><i class="fas fa-pen" aria-hidden="true"></i><h3>ปรับจำนวนเงิน</h3></div>
            <div class="tr-modal-b space-y-4">
                <div>
                    <label class="tr-label" for="m-amount">จำนวนเงินใหม่ (บาท)</label>
                    <input id="m-amount" type="number" step="0.01" min="0" class="tr-input" x-model="adjustAmount">
                </div>
                <div>
                    <label class="tr-label" for="m-areason">เหตุผล (ไม่บังคับ)</label>
                    <input id="m-areason" type="text" class="tr-input" x-model="adjustReason" placeholder="เหตุผลที่ปรับ...">
                </div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="showAdjustModal = false">ยกเลิก</button>
                <button type="button" class="tr-btn tr-btn-primary" @click="confirmAdjust()" :disabled="processing"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันปรับ</button>
            </div>
        </div>
    </div>

    <div class="tr-modal" x-show="showCreateModal" x-cloak @keydown.escape.window="showCreateModal = false">
        <div class="tr-modal-box" @click.outside="showCreateModal = false" role="dialog" aria-modal="true">
            <div class="tr-modal-h"><i class="fas fa-plus" aria-hidden="true"></i><h3>สร้างคอมมิชชันด้วยมือ</h3></div>
            <div class="tr-modal-b space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="tr-label" for="c-uid">User ID ผู้รับ</label><input id="c-uid" type="number" class="tr-input" x-model="createForm.user_id"></div>
                    <div><label class="tr-label" for="c-from">User ID ผู้จ่าย (คนดูดวง)</label><input id="c-from" type="number" class="tr-input" x-model="createForm.from_user_id"></div>
                    <div>
                        <label class="tr-label" for="c-level">ชั้น</label>
                        <select id="c-level" class="tr-select" x-model="createForm.level">
                            <option value="1">L1 สายตรง</option>
                            <option value="2">L2 ชั้นหลาน</option>
                        </select>
                    </div>
                    <div><label class="tr-label" for="c-amt">จำนวน (บาท)</label><input id="c-amt" type="number" step="0.01" min="0.01" class="tr-input" x-model="createForm.amount" placeholder="0.00"></div>
                </div>
                <div><label class="tr-label" for="c-bill">บิลดูดวง # (บังคับ — ค่าแนะนำต้องผูกกับบิล)</label><input id="c-bill" type="number" class="tr-input" x-model="createForm.fortune_reading_id"></div>
                <div><label class="tr-label" for="c-notes">หมายเหตุ</label><textarea id="c-notes" rows="2" class="tr-textarea" x-model="createForm.notes"></textarea></div>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="showCreateModal = false">ยกเลิก</button>
                <button type="button" class="tr-btn tr-btn-primary" @click="confirmCreate()" :disabled="processing"><i class="fas fa-plus" aria-hidden="true"></i> สร้างคอมมิชชัน</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
/**
 * Alpine.js component สำหรับจัดการคอมมิชชั่น
 * (logic เดิม 100% — แค่ปรับ toast ให้แจ้งเตือนผ่าน $dispatch('notify') ของ layout V4)
 */
function commissionManager() {
    return {
        // สถานะ
        selectedIds: [],
        processing: false,
        showSettings: false,
        savingSettings: false,

        // Modals
        showRejectModal: false,
        showAdjustModal: false,
        showCreateModal: false,

        // ข้อมูล modal
        rejectId: null,
        rejectReason: '',
        adjustId: null,
        adjustAmount: 0,
        adjustReason: '',

        // ฟอร์มสร้างมือ
        createForm: {
            user_id: '',
            from_user_id: '',
            level: '1',
            amount: '',
            fortune_reading_id: '',
            notes: '',
        },

        // การตั้งค่า
        settingsForm: {
            fortune_level1_commission_type: '{{ $settings->fortune_level1_commission_type ?? "fixed" }}',
            fortune_level1_commission_amount: '{{ $settings->fortune_level1_commission_amount ?? 10 }}',
            fortune_level2_enabled: {{ ($settings->fortune_level2_enabled ?? true) ? 'true' : 'false' }},
            fortune_level2_commission_type: '{{ $settings->fortune_level2_commission_type ?? "fixed" }}',
            fortune_level2_commission_amount: '{{ $settings->fortune_level2_commission_amount ?? 5 }}',
            fortune_juntra_l1_percent: '{{ $settings->fortune_juntra_l1_percent ?? 10 }}',
            fortune_juntra_l2_enabled: {{ ($settings->fortune_juntra_l2_enabled ?? true) ? 'true' : 'false' }},
            fortune_juntra_l2_percent: '{{ $settings->fortune_juntra_l2_percent ?? 5 }}',
            fortune_flat_plan_enabled: {{ $settings?->isFortuneFlatPlanEnabled() ? 'true' : 'false' }},
            fortune_flat_min_bill: '{{ $settings->fortune_flat_min_bill ?? 99 }}',
            fortune_flat_l1_amount: '{{ $settings->fortune_flat_l1_amount ?? 20 }}',
            fortune_flat_l2_amount: '{{ $settings->fortune_flat_l2_amount ?? 2 }}',
        },

        /**
         * แสดง toast notification ผ่านระบบ toast ของ layout V4
         */
        showToast(message, type = 'success') {
            this.$dispatch('notify', { type: type, message: message });
        },

        /**
         * เลือก/ยกเลิกเลือกทั้งหมด
         */
        toggleAll(event) {
            if (event.target.checked) {
                this.selectedIds = @json($commissions->pluck('id'));
            } else {
                this.selectedIds = [];
            }
        },

        /**
         * Bulk action (อนุมัติ/จ่าย)
         */
        async bulkAction(action) {
            if (this.selectedIds.length === 0) return;

            this.processing = true;
            try {
                const url = action === 'approve'
                    ? '{{ route("admin.fortune.commissions.approve") }}'
                    : '{{ route("admin.fortune.commissions.pay") }}';

                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ commission_ids: this.selectedIds }),
                });

                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) {
                    setTimeout(() => location.reload(), 1000);
                }
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด กรุณาลองใหม่', 'error');
            }
            this.processing = false;
        },

        /**
         * อนุมัติรายการเดียว
         */
        async approveOne(id) {

            this.processing = true;
            try {
                const res = await fetch('{{ route("admin.fortune.commissions.approve") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ commission_ids: [id] }),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) setTimeout(() => location.reload(), 1000);
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.processing = false;
        },

        /**
         * จ่ายรายการเดียว
         */
        async payOne(id) {

            this.processing = true;
            try {
                const res = await fetch('{{ route("admin.fortune.commissions.pay") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ commission_ids: [id] }),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                if (data.success) setTimeout(() => location.reload(), 1000);
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.processing = false;
        },

        /**
         * เปิด modal ปฏิเสธ
         */
        openRejectModal(id) {
            this.rejectId = id;
            this.rejectReason = '';
            this.showRejectModal = true;
        },

        /**
         * ยืนยันปฏิเสธ
         */
        async confirmReject() {
            this.processing = true;
            try {
                const res = await fetch(`{{ url('admin/fortune/commissions') }}/${this.rejectId}/reject`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ reason: this.rejectReason }),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                this.showRejectModal = false;
                if (data.success) setTimeout(() => location.reload(), 1000);
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.processing = false;
        },

        /**
         * เปิด modal ปรับจำนวนเงิน
         */
        openAdjustModal(id, currentAmount) {
            this.adjustId = id;
            this.adjustAmount = currentAmount;
            this.adjustReason = '';
            this.showAdjustModal = true;
        },

        /**
         * ยืนยันปรับจำนวนเงิน
         */
        async confirmAdjust() {
            this.processing = true;
            try {
                const res = await fetch(`{{ url('admin/fortune/commissions') }}/${this.adjustId}/adjust`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        amount: this.adjustAmount,
                        reason: this.adjustReason,
                    }),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                this.showAdjustModal = false;
                if (data.success) setTimeout(() => location.reload(), 1000);
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.processing = false;
        },

        /**
         * บันทึกการตั้งค่า
         */
        async saveSettings() {
            this.savingSettings = true;
            try {
                const res = await fetch('{{ route("admin.fortune.commissions.update-settings") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.settingsForm),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.savingSettings = false;
        },

        /**
         * สร้างคอมมิชชั่นด้วยมือ
         */
        async confirmCreate() {
            if (!this.createForm.user_id || !this.createForm.from_user_id || !this.createForm.fortune_reading_id || !this.createForm.amount) {
                this.showToast('กรุณากรอก User ID ผู้รับ, ผู้จ่าย, เลขบิล และจำนวนเงิน', 'error');
                return;
            }

            this.processing = true;
            try {
                const res = await fetch('{{ route("admin.fortune.commissions.create-manual") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(this.createForm),
                });
                const data = await res.json();
                this.showToast(data.message, data.success ? 'success' : 'error');
                this.showCreateModal = false;
                if (data.success) setTimeout(() => location.reload(), 1000);
            } catch (e) {
                this.showToast('เกิดข้อผิดพลาด', 'error');
            }
            this.processing = false;
        },
    };
}
</script>
@endpush
