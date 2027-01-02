@extends('layouts.admin-royal')

@section('title', 'รายละเอียดกระเป๋าเงิน')

@php
    // ไอคอนตามประเภทธุรกรรม (แทนอีโมจิของโมเดล)
    $typeIcons = [
        'deposit' => 'fa-money-bill-wave', 'withdrawal' => 'fa-money-bill-transfer', 'transfer_in' => 'fa-arrow-down', 'transfer_out' => 'fa-arrow-up',
        'commission' => 'fa-coins', 'refund' => 'fa-rotate-left', 'fee' => 'fa-credit-card', 'bonus' => 'fa-gift', 'cashback' => 'fa-percent',
    ];
@endphp

@php
    // เปิดแผงจากลิงก์ (?panel=credit|debit|refund|transfer) หรือกลับมาหลังกรอกไม่ผ่าน
    $askedPanel = is_string(request('panel')) ? request('panel') : null;
    $openPanel = old('_panel', in_array($askedPanel, ['credit', 'debit'], true) ? 'adjust' : $askedPanel);
    $openDirection = old('direction', $askedPanel === 'debit' ? 'debit' : 'credit');
    // ร้าน/ไรเดอร์ใช้ไม่ได้เพราะกระเป๋าส่วนตัวถูกระงับ → ต้องไปปลดที่ใบนั้น
    $personalWallet = $siblings->firstWhere('type', \App\Models\Wallet::TYPE_PERSONAL);
    $blockedByPersonal = ! $wallet->isPersonal() && $wallet->status === 'active' && $personalWallet && $personalWallet->status !== 'active';
    $isOwnWallet = (int) $wallet->user_id === (int) auth()->id();
    $ownerDeleted = (bool) $wallet->user?->deleted_at;
    $ownerName = $wallet->user->name ?? 'ผู้ใช้ #'.$wallet->user_id;
@endphp

@section('content')
<x-royal.page-header :title="$ownerName" icon="fa-wallet" :sub="$wallet->type_label" :back="route('admin.wallet.member', $wallet->user_id)">
    @if($wallet->isActive())
        <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งานได้" />
    @elseif($blockedByPersonal)
        <x-royal.status tone="danger" icon="fa-pause" label="ใช้ไม่ได้ตามกระเป๋าส่วนตัว" />
    @elseif($wallet->isLocked())
        <x-royal.status tone="danger" icon="fa-lock" label="ถูกล็อก" />
    @elseif($wallet->status == 'suspended')
        <x-royal.status tone="danger" icon="fa-pause" label="ระงับชั่วคราว" />
    @else
        <x-royal.status tone="neutral" icon="fa-circle-question" :label="$wallet->status" />
    @endif
    <a href="{{ route('admin.wallet.member', $wallet->user_id) }}" class="tr-btn"><i class="fas fa-users-viewfinder" aria-hidden="true"></i> การเงินทั้งหมดของสมาชิก</a>
    @if($ownerDeleted)
        <x-royal.status tone="danger" icon="fa-user-slash" label="บัญชีถูกลบแล้ว" />
    @else
        <a href="{{ route('admin.users.show', $wallet->user_id) }}" class="tr-btn"><i class="fas fa-user" aria-hidden="true"></i> โปรไฟล์</a>
    @endif
</x-royal.page-header>

@include('admin.wallet._nav', ['current' => 'members'])

{{-- ผลการทำรายการเงิน (success/info/error และ validation) แสดงค้างไว้ที่ layout --}}
<div class="space-y-4 md:space-y-5">
    @include('admin.wallet._wallet-cards', ['wallets' => $siblings, 'activeId' => $wallet->id])

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        {{-- ประวัติ (ซ้าย) --}}
        <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
            {{-- x-data ว่างเพื่อให้ปุ่ม "ย้อน" ใช้ $dispatch ได้ → ส่งไปหน้าต่างยืนยันในคอมโพเนนต์จัดการเงิน --}}
            <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left" flush x-data="">
                <x-slot:actions><a class="tr-link" href="{{ route('admin.wallet.all-transactions', ['wallet_id' => $wallet->id]) }}">ดูทั้งหมด</a></x-slot:actions>
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>ประเภท</th><th class="num">จำนวน</th><th>รายละเอียด</th><th>วันที่</th><th class="act">จัดการ</th></tr></thead>
                        <tbody>
                            @forelse($recentTransactions as $transaction)
                                <tr>
                                    <td data-label="ประเภท" class="whitespace-nowrap">
                                        <span><i class="fas {{ $typeIcons[$transaction->type] ?? 'fa-receipt' }} w-5 text-center text-tr-gold-ink" aria-hidden="true"></i> {{ $transaction->type_label }}</span>
                                    </td>
                                    <td data-label="จำนวน" class="num">
                                        <b class="{{ $transaction->isIncoming() ? 'text-tr-success' : 'text-tr-danger' }}">{{ $transaction->formatted_amount }}</b>
                                    </td>
                                    <td data-label="รายละเอียด"><span title="{{ $transaction->description }}">{{ Str::limit($transaction->description, 60) }}@include('admin.wallet._tx-link')</span></td>
                                    <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                    <td class="act">
                                        {{-- ย้อนได้เฉพาะรายการที่แอดมินเติม/หักเอง (คำนวณใน controller ด้วยกติกาเดียวกับ service) --}}
                                        @if(in_array((int) $transaction->id, $rollbackableIds ?? [], true))
                                            <button type="button"
                                                @click="$dispatch('wallet-rollback', { id: {{ (int) $transaction->id }}, txid: @js($transaction->transaction_id), amount: {{ json_encode(round((float) $transaction->amount, 2)) }}, isCredit: {{ in_array($transaction->type, \App\Services\WalletService::CREDIT_TYPES, true) ? 'true' : 'false' }} })"
                                                class="tr-btn tr-btn-sm tr-btn-danger-outline">
                                                <i class="fas fa-rotate-left" aria-hidden="true"></i> ย้อน
                                            </button>
                                        @elseif(in_array((int) $transaction->id, $rolledBackIds ?? [], true))
                                            <span class="tr-hint">ย้อนแล้ว</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="full"><x-royal.empty icon="fa-receipt" title="ไม่มีธุรกรรม" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-royal.card>

            {{-- ประวัติการปรับยอดโดยแอดมิน (audit trail) --}}
            <x-royal.card title="ประวัติการปรับยอดโดยแอดมิน" icon="fa-user-shield">
                <x-slot:actions><a class="tr-link" href="{{ route('admin.wallet.adjustments', ['wallet_id' => $wallet->id]) }}">ดูทั้งหมด</a></x-slot:actions>
                @forelse($adminAdjustments as $adj)
                    <div class="flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-3 py-3 {{ $loop->first ? '' : 'border-t border-tr-border' }}">
                        <b class="tr-num sm:w-32 shrink-0 {{ $adj->is_credit ? 'text-tr-success' : 'text-tr-danger' }}">
                            {{ $adj->is_credit ? '+' : '−' }}฿{{ number_format((float) $adj->amount, 2) }}
                        </b>
                        <div class="flex-1 min-w-0">
                            <p class="m-0 break-words"><b>{{ $adj->action_label }}</b> · {{ $adj->reason }}</p>
                            <p class="m-0 tr-hint">
                                {{ $adj->admin_name ?? 'ไม่ทราบ' }} · {{ $adj->created_at->format('d/m/Y H:i:s') }}
                                · <span class="tr-num">฿{{ number_format((float) $adj->balance_before, 2) }} → ฿{{ number_format((float) $adj->balance_after, 2) }}</span>
                            </p>
                        </div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-user-shield" title="ยังไม่มีการปรับยอดโดยแอดมิน" />
                @endforelse
            </x-royal.card>

            <x-royal.card title="บันทึกกิจกรรม" icon="fa-clipboard-list">
                <x-slot:actions><a class="tr-link" href="{{ route('admin.wallet.all-logs', ['wallet_id' => $wallet->id]) }}">ดูทั้งหมด</a></x-slot:actions>
                @forelse($recentLogs as $log)
                    <div class="flex items-start gap-3 py-3 {{ $loop->first ? '' : 'border-t border-tr-border' }}">
                        @if($log->severity == 'critical')
                            <i class="fas fa-circle-exclamation mt-1 text-tr-danger" role="img" aria-label="วิกฤต"></i>
                        @elseif($log->severity == 'warning')
                            <i class="fas fa-triangle-exclamation mt-1 text-tr-gold-ink" role="img" aria-label="คำเตือน"></i>
                        @else
                            <i class="fas fa-circle-info mt-1 text-tr-muted" role="img" aria-label="ข้อมูล"></i>
                        @endif
                        <div class="flex-1 min-w-0">
                            <p class="m-0 break-words">{{ $log->description }}</p>
                            <p class="m-0 tr-hint">{{ $log->created_at->format('d/m/Y H:i:s') }}</p>
                        </div>
                    </div>
                @empty
                    <x-royal.empty icon="fa-clipboard-list" title="ไม่มีบันทึกกิจกรรม" />
                @endforelse
            </x-royal.card>
        </div>

        {{-- แผงดำเนินการ (ขวา) --}}
        <div class="space-y-4 md:space-y-5 min-w-0">
            {{-- สรุปกระเป๋า --}}
            <x-royal.card title="สรุปกระเป๋า" icon="fa-circle-info">
                <div class="tr-total mb-3">
                    <span class="text-tr-muted">ยอดคงเหลือ ({{ $wallet->currency }})</span>
                    <b>฿{{ number_format($wallet->balance, 2) }}</b>
                </div>
                <dl class="tr-dl">
                    <div><dt>อีเมลเจ้าของ</dt><dd>{{ $wallet->user->email ?? '—' }}</dd></div>
                    <div><dt>Wallet Address</dt><dd class="tr-code">{{ $wallet->wallet_address }}</dd></div>
                    <div><dt>รายรับทั้งหมด</dt><dd class="tr-num text-tr-success">฿{{ number_format($statistics['total_income'] ?? 0, 2) }}</dd></div>
                    <div><dt>รายรับ 30 วัน</dt><dd class="tr-num">฿{{ number_format($statistics['last_30_days_income'] ?? 0, 2) }}</dd></div>
                    <div><dt>รายจ่ายทั้งหมด</dt><dd class="tr-num text-tr-danger">฿{{ number_format($statistics['total_expense'] ?? 0, 2) }}</dd></div>
                    <div><dt>รายจ่าย 30 วัน</dt><dd class="tr-num">฿{{ number_format($statistics['last_30_days_expense'] ?? 0, 2) }}</dd></div>
                    <div><dt>ธุรกรรมทั้งหมด</dt><dd class="tr-num">{{ number_format($statistics['transactions_count'] ?? 0) }} รายการ</dd></div>
                    <div><dt>PIN กระเป๋า</dt><dd class="{{ $wallet->hasPIN() ? 'text-tr-success' : 'text-tr-danger' }}">{{ $wallet->hasPIN() ? 'ตั้งแล้ว' : 'ยังไม่ตั้ง' }}</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $wallet->created_at->format('d/m/Y H:i') }}</dd></div>
                    <div><dt>อัปเดตล่าสุด</dt><dd>{{ $wallet->updated_at->format('d/m/Y H:i') }}</dd></div>
                    @if($wallet->two_factor_enabled)
                        <div><dt>Two-Factor Authentication</dt><dd class="text-tr-success">เปิดใช้งาน</dd></div>
                    @endif
                </dl>
            </x-royal.card>

            <script>
                // 🛡️ คอมโพเนนต์จัดการเงินโดยแอดมิน — ประกาศก่อน element (สคริปต์ inline รันก่อน Alpine เริ่ม)
                window.walletAdminActions = window.walletAdminActions || function (opts) {
                    return {
                        balance: Number(opts.balance) || 0,
                        maxAmount: Number(opts.maxAmount) || 1000000,
                        panel: ['adjust', 'refund', 'transfer'].includes(opts.oldPanel) ? opts.oldPanel : null,
                        submitting: false,
                        errors: { adjust: '', refund: '', transfer: '', confirm: '' },
                        adjust: { direction: 'credit', amount: '', reason: '' },
                        refund: { txId: '', amount: '', reason: '' },
                        refundables: Array.isArray(opts.refundables) ? opts.refundables : [],
                        transfer: { q: '', results: [], to: null, loading: false, searched: false, amount: '', reason: '', seq: 0 },
                        rollback: { tx: null, reason: '' },
                        confirm: { open: false, form: null, title: '', amount: 0, after: 0, isCredit: true, reason: '', target: '', checked: false },

                        init() {
                            // validation ไม่ผ่าน → เปิดแผงเดิมพร้อมค่าที่กรอกไว้ (ไม่ต้องพิมพ์ใหม่)
                            if (this.panel && opts.old) {
                                this[this.panel].amount = opts.old.amount || '';
                                this[this.panel].reason = opts.old.reason || '';
                                if (this.panel === 'adjust' && ['credit', 'debit'].includes(opts.old.direction)) this.adjust.direction = opts.old.direction;
                                if (this.panel === 'refund') this.refund.txId = String(opts.old.transaction_id || '');
                            }
                            // กลับมาจากหน้าเดิม (bfcache) → ปลดล็อกปุ่ม ไม่งั้นค้าง "กำลังบันทึก..."
                            window.addEventListener('pageshow', () => { this.submitting = false; this.confirm.open = false; });
                        },
                        toggle(name) { this.panel = this.panel === name ? null : name; },
                        fmt(n) { return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },

                        // ตรวจจำนวนเงิน: ตัวเลข > 0 ทศนิยมไม่เกิน 2 ตำแหน่ง ไม่เกินเพดาน
                        parseAmount(raw) {
                            const s = String(raw || '').replace(/,/g, '').trim();
                            if (!/^\d+(\.\d{1,2})?$/.test(s)) return { err: 'กรุณากรอกจำนวนเงินเป็นตัวเลข ทศนิยมไม่เกิน 2 ตำแหน่ง' };
                            const v = Math.round(parseFloat(s) * 100) / 100;
                            if (!(v > 0)) return { err: 'จำนวนเงินต้องมากกว่า 0' };
                            if (v > this.maxAmount) return { err: 'จำนวนเงินเกินเพดานต่อครั้ง (฿' + this.fmt(this.maxAmount) + ')' };
                            return { v };
                        },
                        checkReason(r) { return String(r || '').trim().length >= 3 ? '' : 'กรุณาระบุเหตุผลอย่างน้อย 3 ตัวอักษร'; },

                        review(form) {
                            this.errors[form] = '';
                            const data = this[form];
                            const a = this.parseAmount(data.amount);
                            if (a.err) { this.errors[form] = a.err; return; }
                            const rErr = this.checkReason(data.reason);
                            if (rErr) { this.errors[form] = rErr; return; }

                            let isCredit = true, title = '', target = '';
                            if (form === 'adjust') {
                                isCredit = data.direction === 'credit';
                                title = isCredit ? 'ยืนยันเติมเงิน' : 'ยืนยันหักเงิน';
                            } else if (form === 'refund') {
                                const src = this.refundSource();
                                if (!src) { this.errors.refund = 'กรุณาเลือกรายการหักเงินที่ต้องการคืน'; return; }
                                if (a.v - src.remaining >= 0.005) { this.errors.refund = 'คืนเงินได้สูงสุด ฿' + this.fmt(src.remaining) + ' สำหรับรายการนี้'; return; }
                                title = 'ยืนยันคืนเงิน';
                                target = 'คืนให้รายการ ' + src.txid;
                            } else if (form === 'transfer') {
                                if (!data.to) { this.errors.transfer = 'กรุณาเลือกกระเป๋าปลายทาง'; return; }
                                isCredit = false;
                                title = 'ยืนยันโอนเงินโดยแอดมิน';
                                target = data.to.user_name + ' · ' + data.to.type_label + ' (' + data.to.wallet_address + ')';
                            }
                            const after = Math.round((isCredit ? this.balance + a.v : this.balance - a.v) * 100) / 100;
                            if (after < 0) { this.errors[form] = 'ยอดเงินไม่พอ (คงเหลือ ฿' + this.fmt(this.balance) + ')'; return; }

                            this.confirm = { open: true, form, title, amount: a.v, after, isCredit, reason: data.reason.trim(), target, checked: false };
                            this.errors.confirm = '';
                        },

                        refundSource() { return this.refundables.find(r => String(r.id) === String(this.refund.txId)) || null; },

                        openRollback(tx) {
                            this.rollback = { tx, reason: '' };
                            const isCredit = !tx.isCredit; // ย้อนรายการเงินเข้า = หัก
                            const after = Math.round((isCredit ? this.balance + tx.amount : this.balance - tx.amount) * 100) / 100;
                            this.confirm = { open: true, form: 'rollback', title: 'ยืนยันย้อนรายการ ' + tx.txid, amount: tx.amount, after, isCredit, reason: '', target: '', checked: false };
                            this.errors.confirm = after < 0 ? 'ยอดเงินคงเหลือไม่พอสำหรับย้อนรายการนี้' : '';
                        },

                        submitConfirmed() {
                            if (this.submitting || !this.confirm.checked) return; // กันกดซ้ำ
                            if (this.confirm.form === 'rollback') {
                                const rErr = this.checkReason(this.rollback.reason);
                                if (rErr) { this.errors.confirm = rErr; return; }
                                if (this.confirm.after < 0) return;
                            }
                            this.submitting = true;
                            // ส่งจำนวนเงินที่ตรวจแล้ว (ตัดคอมมา "1,000" → "1000.00") ให้ตรงกับที่แสดงในหน้าต่างยืนยัน
                            if (this.confirm.form !== 'rollback') this[this.confirm.form].amount = Number(this.confirm.amount).toFixed(2);
                            // รอ Alpine อัปเดตค่าใน hidden input ก่อนส่ง
                            this.$nextTick(() => this.$refs[this.confirm.form + 'Form'].submit());
                        },

                        async searchWallets() {
                            const q = this.transfer.q.trim();
                            const seq = ++this.transfer.seq;
                            if (q.length < 2) { this.transfer.results = []; this.transfer.searched = false; return; }
                            this.transfer.loading = true;
                            try {
                                const url = opts.searchUrl + '?q=' + encodeURIComponent(q) + '&exclude=' + opts.walletId;
                                const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                                const json = await res.json();
                                if (seq !== this.transfer.seq) return; // ผลเก่ามาถึงทีหลัง → ทิ้ง
                                this.transfer.results = (json && json.data) ? json.data : [];
                            } catch (e) {
                                if (seq === this.transfer.seq) { this.transfer.results = []; this.errors.transfer = 'ค้นหากระเป๋าไม่สำเร็จ กรุณาลองใหม่'; }
                            } finally {
                                if (seq === this.transfer.seq) { this.transfer.loading = false; this.transfer.searched = true; }
                            }
                        },
                    };
                };
            </script>
            {{--
                🛡️ (2026-11-04) จัดการเงินโดยแอดมิน — ทุกฟอร์มต้องผ่าน "หน้าต่างยืนยัน" ที่แสดงยอดก่อน → หลัง
                - ทิศทาง (เติม/หัก) ส่งแยกจากจำนวนเงิน (ฟอร์มเดิมเลือก "หัก" แล้วพิมพ์จำนวนทีหลัง = เติมเงินแทน)
                - idempotency_key ต่อฟอร์ม: กดซ้ำ/ย้อนกลับแล้วส่งเดิม ระบบไม่ทำซ้ำ
                - expected_balance: ยอดเปลี่ยนระหว่างยืนยัน → ระบบปฏิเสธให้ยืนยันใหม่
            --}}
            <section x-data="walletAdminActions({
                    balance: {{ json_encode(round((float) $wallet->balance, 2)) }},
                    maxAmount: {{ (int) \App\Services\WalletService::ADMIN_MAX_AMOUNT }},
                    walletId: {{ (int) $wallet->id }},
                    searchUrl: @js(route('admin.wallet.wallets-dropdown')),
                    oldPanel: @js($openPanel),
                    old: { direction: @js($openDirection), amount: @js((string) old('amount', '')), reason: @js((string) old('reason', '')), transaction_id: @js((string) old('transaction_id', '')) },
                    refundables: @js($refundableDebits->map(fn ($d) => ['id' => (int) $d->id, 'txid' => $d->transaction_id, 'remaining' => round((float) $d->refundable_remaining, 2)])->values()),
                })"
                @wallet-rollback.window="openRollback($event.detail)"
                class="tr-card">
                <div class="tr-card-h">
                    <i class="fas fa-sack-dollar" aria-hidden="true"></i>
                    <h2>การจัดการเงิน (Admin)</h2>
                </div>
                <div class="tr-card-body">
                    <p class="tr-help mt-0 mb-3">ทุกรายการถูกบันทึกชื่อแอดมิน เวลา ยอดก่อน/หลัง และเหตุผล</p>

                    @if($isOwnWallet)
                        <x-royal.alert tone="warning" class="mb-3">นี่คือกระเป๋าของคุณเอง — ปรับยอดเองไม่ได้ ต้องให้แอดมินคนอื่นทำแทน</x-royal.alert>
                    @endif

                    @if(! $wallet->isActive())
                        <x-royal.alert tone="warning" class="mb-3">
                            {{ $wallet->lockMessage() }} — แอดมินยังปรับยอดได้ แต่เจ้าของใช้เงินไม่ได้จนกว่าจะปลดล็อก
                        </x-royal.alert>
                    @endif

                    <div class="tr-tabs" role="tablist" aria-label="ประเภทการทำรายการ">
                        <button type="button" role="tab" class="tr-tab" @click="toggle('adjust')" :aria-selected="panel === 'adjust'"><i class="fas fa-money-bill-wave" aria-hidden="true"></i> เติม/หัก</button>
                        <button type="button" role="tab" class="tr-tab" @click="toggle('refund')" :aria-selected="panel === 'refund'"><i class="fas fa-rotate-left" aria-hidden="true"></i> คืนเงิน</button>
                        <button type="button" role="tab" class="tr-tab" @click="toggle('transfer')" :aria-selected="panel === 'transfer'"><i class="fas fa-right-left" aria-hidden="true"></i> โอนเงิน</button>
                    </div>
                    <p class="tr-help mb-0" x-show="!panel">เลือกรายการที่ต้องการทำจากแท็บด้านบน</p>

                    {{-- เติม / หัก --}}
                    <div x-show="panel === 'adjust'" x-cloak x-transition class="pt-4" role="tabpanel">
                        <form x-ref="adjustForm" action="{{ route('admin.wallet.adjust-balance', $wallet->id) }}" method="POST" class="space-y-4" @submit.prevent="review('adjust')" novalidate>
                            @csrf
                            <input type="hidden" name="_panel" value="adjust">
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <input type="hidden" name="expected_balance" :value="balance.toFixed(2)">
                            <input type="hidden" name="confirmed" value="1">
                            <input type="hidden" name="direction" :value="adjust.direction">

                            <div>
                                <span class="tr-label">ประเภท</span>
                                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="ประเภท">
                                    <button type="button" role="radio" :aria-checked="adjust.direction === 'credit'" @click="adjust.direction = 'credit'"
                                        class="tr-btn" :class="adjust.direction === 'credit' && 'tr-btn-success'"><i class="fas fa-plus" aria-hidden="true"></i> เติมเงิน</button>
                                    <button type="button" role="radio" :aria-checked="adjust.direction === 'debit'" @click="adjust.direction = 'debit'"
                                        class="tr-btn" :class="adjust.direction === 'debit' && 'tr-btn-danger'"><i class="fas fa-minus" aria-hidden="true"></i> หักเงิน</button>
                                </div>
                            </div>
                            <div>
                                <label for="adjust_amount" class="tr-label">จำนวนเงิน (บาท)</label>
                                <div class="tr-affix">
                                    <span>฿</span>
                                    <input id="adjust_amount" type="text" inputmode="decimal" name="amount" x-model.trim="adjust.amount" autocomplete="off" class="tr-input tr-num" placeholder="0.00">
                                </div>
                            </div>
                            <div>
                                <label for="adjust_reason" class="tr-label">เหตุผล / หมายเหตุ <span class="req">*</span></label>
                                <textarea id="adjust_reason" name="reason" rows="2" maxlength="500" x-model="adjust.reason" class="tr-textarea" placeholder="เช่น ชดเชยออเดอร์ #1234 ที่ระบบตัดเงินซ้ำ"></textarea>
                            </div>
                            <p x-show="errors.adjust" x-text="errors.adjust" class="tr-error" role="alert"></p>
                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">ตรวจสอบก่อนยืนยัน <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        </form>
                    </div>

                    {{-- คืนเงิน --}}
                    <div x-show="panel === 'refund'" x-cloak x-transition class="pt-4" role="tabpanel">
                        <form x-ref="refundForm" action="{{ route('admin.wallet.refund', $wallet->id) }}" method="POST" class="space-y-4" @submit.prevent="review('refund')" novalidate>
                            @csrf
                            <input type="hidden" name="_panel" value="refund">
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <input type="hidden" name="expected_balance" :value="balance.toFixed(2)">
                            <input type="hidden" name="confirmed" value="1">
                            {{-- คืนเงินต้องอ้างรายการหักของกระเป๋านี้ คืนรวมไม่เกินยอดที่หัก (เซิร์ฟเวอร์ตรวจซ้ำหลัง lock) --}}
                            <div>
                                <label for="refund_tx" class="tr-label">คืนเงินให้รายการหักเงิน <span class="req">*</span></label>
                                @if($refundableDebits->isEmpty())
                                    <p class="tr-help">ไม่มีรายการหักค่าบริการ/หักโดยแอดมินที่ยังคืนได้ — รายการถอนเงิน ชำระออเดอร์ และโอน มีขั้นตอนคืนเงินของตัวเอง</p>
                                @else
                                    <select id="refund_tx" name="transaction_id" x-model="refund.txId" class="tr-select">
                                        <option value="">— เลือกรายการ —</option>
                                        @foreach($refundableDebits as $debit)
                                            <option value="{{ $debit->id }}">{{ $debit->created_at->format('d/m/Y H:i') }} · {{ Str::limit($debit->description, 40) }} · คืนได้ ฿{{ number_format((float) $debit->refundable_remaining, 2) }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                            <div>
                                <label for="refund_amount" class="tr-label">จำนวนเงินคืน (บาท)</label>
                                <div class="tr-affix">
                                    <span>฿</span>
                                    <input id="refund_amount" type="text" inputmode="decimal" name="amount" x-model.trim="refund.amount" autocomplete="off" class="tr-input tr-num" placeholder="0.00">
                                </div>
                            </div>
                            <div>
                                <label for="refund_reason" class="tr-label">เหตุผล <span class="req">*</span></label>
                                <textarea id="refund_reason" name="reason" rows="2" maxlength="500" x-model="refund.reason" class="tr-textarea" placeholder="ระบุเหตุผลในการคืนเงิน..."></textarea>
                            </div>
                            <p x-show="errors.refund" x-text="errors.refund" class="tr-error" role="alert"></p>
                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">ตรวจสอบก่อนยืนยัน <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        </form>
                    </div>

                    {{-- โอนโดยแอดมิน --}}
                    <div x-show="panel === 'transfer'" x-cloak x-transition class="pt-4" role="tabpanel">
                        <form x-ref="transferForm" action="{{ route('admin.wallet.admin-transfer') }}" method="POST" class="space-y-4" @submit.prevent="review('transfer')" novalidate>
                            @csrf
                            <input type="hidden" name="_panel" value="transfer">
                            <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                            <input type="hidden" name="expected_balance" :value="balance.toFixed(2)">
                            <input type="hidden" name="confirmed" value="1">
                            <input type="hidden" name="from_wallet_id" value="{{ $wallet->id }}">
                            <input type="hidden" name="to_wallet_id" :value="transfer.to ? transfer.to.id : ''">
                            <div>
                                <label for="transfer_q" class="tr-label">โอนไปยังกระเป๋า</label>
                                <template x-if="transfer.to">
                                    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl border border-tr-border bg-tr-sunken">
                                        <div class="min-w-0">
                                            <p class="m-0 font-semibold truncate" x-text="transfer.to.user_name + ' · ' + transfer.to.type_label"></p>
                                            <p class="m-0 tr-code text-tr-muted truncate" x-text="transfer.to.wallet_address"></p>
                                        </div>
                                        <button type="button" @click="transfer.to = null" class="tr-btn tr-btn-sm shrink-0">เปลี่ยน</button>
                                    </div>
                                </template>
                                <div x-show="!transfer.to" class="relative">
                                    <input id="transfer_q" type="search" x-model="transfer.q" @input.debounce.350ms="searchWallets()" autocomplete="off" class="tr-input" placeholder="ชื่อ อีเมล เบอร์โทร เลขสมาชิก หรือ Wallet Address">
                                    <p x-show="transfer.loading" class="tr-help">กำลังค้นหา...</p>
                                    <p x-show="transfer.searched && !transfer.loading && transfer.results.length === 0" class="tr-help">ไม่พบกระเป๋าที่ตรงกับคำค้น</p>
                                    <ul x-show="transfer.results.length" class="mt-1 max-h-56 overflow-y-auto rounded-xl border border-tr-border bg-tr-surface" style="list-style:none; padding:0;">
                                        <template x-for="w in transfer.results" :key="w.id">
                                            <li class="border-b border-tr-border">
                                                <button type="button" @click="transfer.to = w; transfer.results = []" class="tr-btn tr-btn-ghost tr-btn-block" style="display:block; text-align:left; white-space:normal;">
                                                    <span class="block text-tr-ink" x-text="w.user_name + ' · ' + w.type_label"></span>
                                                    <span class="block tr-code text-tr-muted" x-text="w.wallet_address + ' · ฿' + w.balance + (w.status !== 'active' ? ' · ' + w.status : '')"></span>
                                                </button>
                                            </li>
                                        </template>
                                    </ul>
                                </div>
                            </div>
                            <div>
                                <label for="transfer_amount" class="tr-label">จำนวนเงิน (บาท)</label>
                                <div class="tr-affix">
                                    <span>฿</span>
                                    <input id="transfer_amount" type="text" inputmode="decimal" name="amount" x-model.trim="transfer.amount" autocomplete="off" class="tr-input tr-num" placeholder="0.00">
                                </div>
                                <p class="tr-help">ยอดคงเหลือ: ฿<span x-text="fmt(balance)"></span></p>
                                <p x-show="transfer.to && transfer.to.user_id === {{ (int) $wallet->user_id }}" class="tr-help !text-tr-danger">ปลายทางเป็นกระเป๋าอีกใบของคนเดียวกัน — สมาชิกย้ายเข้ากระเป๋าส่วนตัวเองได้ (มีค่าธรรมเนียม) ตรงนี้ใช้เฉพาะตอนแก้เงินที่เข้าผิดกระเป๋า</p>
                            </div>
                            <div>
                                <label for="transfer_reason" class="tr-label">เหตุผล <span class="req">*</span></label>
                                <textarea id="transfer_reason" name="reason" rows="2" maxlength="500" x-model="transfer.reason" class="tr-textarea" placeholder="ระบุเหตุผลในการโอน..."></textarea>
                            </div>
                            <p x-show="errors.transfer" x-text="errors.transfer" class="tr-error" role="alert"></p>
                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">ตรวจสอบก่อนยืนยัน <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
                        </form>
                    </div>

                    {{-- ฟอร์มย้อนรายการ (เปิดจากปุ่มในตารางธุรกรรม) --}}
                    <form x-ref="rollbackForm" action="{{ route('admin.wallet.rollback-transaction', $wallet->id) }}" method="POST" class="hidden">
                        @csrf
                        <input type="hidden" name="_panel" value="rollback">
                        <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <input type="hidden" name="expected_balance" :value="balance.toFixed(2)">
                        <input type="hidden" name="confirmed" value="1">
                        <input type="hidden" name="transaction_id" :value="rollback.tx ? rollback.tx.id : ''">
                        <input type="hidden" name="reason" :value="rollback.reason">
                    </form>
                </div>

                {{-- หน้าต่างยืนยัน (teleport ไป body — กัน position:fixed ติดอยู่ใน card) --}}
                <template x-teleport="body">
                    <div x-show="confirm.open" x-cloak x-transition.opacity
                        class="tr-modal"
                        role="dialog" aria-modal="true" aria-labelledby="wallet-confirm-title"
                        @keydown.escape.window="if (!submitting) confirm.open = false">
                        <div @click.outside="if (!submitting) confirm.open = false" class="tr-modal-box">
                            <div class="tr-modal-h" :class="confirm.isCredit ? '' : 'is-danger'">
                                <i class="fas fa-circle-question" aria-hidden="true"></i>
                                <h2 id="wallet-confirm-title" x-text="confirm.title"></h2>
                            </div>

                            <div class="tr-modal-b space-y-4">
                                <dl class="tr-dl">
                                    <div>
                                        <dt>เจ้าของกระเป๋า</dt>
                                        <dd>{{ $ownerName }} · {{ $wallet->type_label }}</dd>
                                    </div>
                                    <template x-if="confirm.target">
                                        <div>
                                            <dt>ผู้รับ</dt>
                                            <dd x-text="confirm.target"></dd>
                                        </div>
                                    </template>
                                    <div>
                                        <dt>จำนวน</dt>
                                        <dd class="tr-num text-lg" :class="confirm.isCredit ? 'text-tr-success' : 'text-tr-danger'"
                                            x-text="(confirm.isCredit ? '+' : '−') + '฿' + fmt(confirm.amount)"></dd>
                                    </div>
                                    <div>
                                        <dt>ยอดก่อน → ยอดหลัง</dt>
                                        <dd class="tr-num">฿<span x-text="fmt(balance)"></span> → ฿<span x-text="fmt(confirm.after)"></span></dd>
                                    </div>
                                </dl>

                                <template x-if="confirm.form === 'rollback'">
                                    <div>
                                        <label for="rollback_reason" class="tr-label">เหตุผลที่ย้อนรายการ <span class="req">*</span></label>
                                        <textarea id="rollback_reason" rows="2" maxlength="500" x-model="rollback.reason" class="tr-textarea" placeholder="เช่น ระบบเติมเงินผิดออเดอร์"></textarea>
                                    </div>
                                </template>
                                <template x-if="confirm.form !== 'rollback'">
                                    <p class="m-0 break-words"><b>เหตุผล:</b> <span x-text="confirm.reason"></span></p>
                                </template>

                                <label class="tr-option">
                                    <input type="checkbox" x-model="confirm.checked" class="tr-check">
                                    <span>ฉันตรวจสอบจำนวนเงินและกระเป๋าแล้ว รายการนี้มีผลทันทีและถูกบันทึกในชื่อของฉัน</span>
                                </label>
                                <p x-show="errors.confirm" x-text="errors.confirm" class="tr-error" role="alert"></p>
                            </div>

                            <div class="tr-modal-f">
                                <button type="button" @click="confirm.open = false" :disabled="submitting" class="tr-btn">ยกเลิก</button>
                                <button type="button" @click="submitConfirmed()" :disabled="submitting || !confirm.checked"
                                    class="tr-btn" :class="confirm.isCredit ? 'tr-btn-success' : 'tr-btn-danger'">
                                    <span x-show="!submitting">ยืนยันทำรายการ</span>
                                    <span x-show="submitting">กำลังบันทึก...</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </section>

            {{-- ล็อก / ระงับ / รีเซ็ต PIN --}}
            <x-royal.card title="ความปลอดภัยกระเป๋า" icon="fa-shield-halved" x-data="{ showSuspend: false }">
                <div class="space-y-3">
                    @if($blockedByPersonal)
                        <p class="tr-help m-0">ใบนี้ไม่ได้ถูกล็อกเอง แต่กระเป๋าส่วนตัวของเจ้าของถูกระงับหรือล็อกอยู่ ทุกใบจึงใช้ไม่ได้</p>
                        <a href="{{ route('admin.wallet.show', $personalWallet->id) }}" class="tr-btn tr-btn-block"><i class="fas fa-arrow-right" aria-hidden="true"></i> ไปปลดที่กระเป๋าส่วนตัว</a>
                    @elseif($wallet->isActive())
                        <form action="{{ route('admin.wallet.lock-user', $wallet->id) }}" method="POST"
                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการล็อกกระเป๋าเงินนี้?" data-confirm-tone="danger">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-lock" aria-hidden="true"></i> ล็อกกระเป๋าเงิน</button>
                        </form>
                    @elseif($wallet->isLocked())
                        <form action="{{ route('admin.wallet.unlock-user', $wallet->id) }}" method="POST"
                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการปลดล็อกกระเป๋าเงินนี้?">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดล็อกกระเป๋าเงิน</button>
                        </form>
                    @endif

                    @if($wallet->status != 'suspended' && $wallet->isActive())
                        <button type="button" @click="showSuspend = !showSuspend" :aria-expanded="showSuspend" class="tr-btn tr-btn-danger-outline tr-btn-block">
                            <i class="fas fa-pause" aria-hidden="true"></i> ระงับกระเป๋าชั่วคราว
                        </button>

                        <div x-show="showSuspend" x-cloak x-transition>
                            <form action="{{ route('admin.wallet.suspend-user', $wallet->id) }}" method="POST" class="space-y-3"
                                  data-confirm="คุณแน่ใจหรือไม่ว่าต้องการระงับกระเป๋าเงินนี้?" data-confirm-tone="danger">
                                @csrf
                                <div>
                                    <label for="suspend_reason" class="tr-label">เหตุผลในการระงับ <span class="req">*</span></label>
                                    <textarea id="suspend_reason" name="reason" rows="2" required class="tr-textarea" placeholder="ระบุเหตุผลในการระงับ..."></textarea>
                                </div>
                                <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-pause" aria-hidden="true"></i> ยืนยันการระงับ</button>
                            </form>
                        </div>
                    @elseif($wallet->status == 'suspended')
                        <form action="{{ route('admin.wallet.unsuspend-user', $wallet->id) }}" method="POST"
                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการยกเลิกการระงับกระเป๋าเงินนี้?">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-play" aria-hidden="true"></i> ยกเลิกการระงับ</button>
                        </form>
                    @endif

                    {{-- รีเซ็ต PIN (Super Admin เท่านั้น) --}}
                    @if(auth()->user()->isSuperAdmin() && $wallet->hasPIN())
                        <hr class="tr-divider">
                        <form action="{{ route('admin.wallet.reset-pin', $wallet->id) }}" method="POST"
                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการรีเซ็ต PIN? PIN นี้ใช้ร่วมกันทุกกระเป๋าของสมาชิก ผู้ใช้จะต้องตั้ง PIN ใหม่" data-confirm-tone="danger">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-key" aria-hidden="true"></i> รีเซ็ต PIN</button>
                        </form>
                    @endif
                </div>
            </x-royal.card>

            <x-royal.card title="ลิงก์ด่วน" icon="fa-bolt">
                <div class="space-y-2">
                    <a href="{{ route('admin.wallet.all-transactions', ['wallet_id' => $wallet->id]) }}" class="tr-btn tr-btn-block"><i class="fas fa-list" aria-hidden="true"></i> ดูธุรกรรมทั้งหมด</a>
                    <a href="{{ route('admin.wallet.all-logs', ['wallet_id' => $wallet->id]) }}" class="tr-btn tr-btn-block"><i class="fas fa-clipboard-list" aria-hidden="true"></i> ดู Activity Logs</a>
                    <a href="{{ route('admin.withdrawals.index', ['user_id' => $wallet->user_id, 'wallet_type' => $wallet->type]) }}" class="tr-btn tr-btn-block"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> คำขอถอนจากกระเป๋านี้</a>
                    <a href="{{ route('admin.platform-revenue.debts.index', ['user_id' => $wallet->user_id]) }}" class="tr-btn tr-btn-block"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i> หนี้ของสมาชิก</a>
                    <a href="{{ route('admin.wallet.all') }}" class="tr-btn tr-btn-block"><i class="fas fa-wallet" aria-hidden="true"></i> กระเป๋าทั้งหมด</a>
                </div>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
