@extends('layouts.admin-royal')

@section('title', 'คอมมิชชั่นค่าแนะนำ (สายงาน)')

@php
    // สถานะ → [ข้อความ, โทนสีของป้าย, ไอคอน]
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-clock'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-check'],
        'paid' => ['จ่ายแล้ว', 'success', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-ban'],
        'cancelled' => ['ยกเลิก', 'neutral', 'fa-circle-minus'],
        'clawback' => ['ดึงคืน', 'danger', 'fa-rotate-left'],
        // F8: เงินโรลอัพที่ไม่มีผู้รับ อยู่ในกองกลาง — อนุมัติ/จ่ายไม่ได้
        'pooled' => ['อยู่ในกองกลาง', 'neutral', 'fa-vault'],
    ];
    // ค่าตรงกับ enum mlm_commissions.type (ตัวกรองเดิมใช้ unilevel/binary ที่ไม่มีใน DB → กรองแล้วไม่เจออะไร)
    $typeMeta = [
        'unilevel_direct' => 'ยูนิเลเวล (ชั้นตรง)',
        'unilevel_indirect' => 'ยูนิเลเวล (ชั้นลึก)',
        'unilevel_rollup' => 'ยูนิเลเวล (Roll-up)',
        'binary_pair' => 'ไบนารี (จับคู่)',
        'binary_matching' => 'ไบนารี (Matching)',
        'sponsor_bonus' => 'โบนัสผู้แนะนำ',
        'rank_bonus' => 'โบนัสตำแหน่ง',
        'leadership_bonus' => 'โบนัสผู้นำ',
        'matching_bonus' => 'Matching โบนัส',
        'pool_bonus' => 'โบนัสกองกลาง',
    ];
    $pageIds = $commissions->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->values();
@endphp

@section('content')
<div class="space-y-4 md:space-y-5"
     x-data="{
        selected: [],
        pageIds: @js($pageIds),
        busy: false,
        rejectIds: [],
        rejectReason: '',
        urls: { approve: @js(route('admin.mlm.commissions.approve')), pay: @js(route('admin.mlm.commissions.pay')), bulk: @js(route('admin.mlm.commissions.bulk-action')) },
        get allChecked() { return this.pageIds.length > 0 && this.selected.length === this.pageIds.length; },
        toggleAll(on) { this.selected = on ? [...this.pageIds] : []; },
        async run(action, ids, reason = null) {
            ids = ids || this.selected;
            if (!ids.length) { this.$dispatch('notify', { type: 'warning', message: 'กรุณาเลือกคอมมิชชั่นก่อน' }); return; }
            if (action === 'reject') {
                // ปฏิเสธต้องมีเหตุผล → เปิดกล่องกรอกก่อน แล้วค่อยยิงจากปุ่มในกล่อง
                reason = (reason || '').trim();
                if (!reason) { this.rejectIds = [...ids]; this.rejectReason = ''; this.$nextTick(() => this.$refs.rejectReason.focus()); return; }
                this.rejectIds = [];
            } else {
                const label = action === 'approve' ? 'อนุมัติ' : 'จ่ายเงิน';
                if (!await trAsk(label + 'คอมมิชชั่น ' + ids.length + ' รายการ?' + (action === 'pay' ? ' (เงินเข้ากระเป๋าสมาชิกทันที)' : ''), { ok: label })) return;
            }
            const fd = new FormData();
            fd.append('_token', document.querySelector('meta[name=csrf-token]').content);
            fd.append('action', action);
            ids.forEach(id => fd.append('commission_ids[]', id));
            if (reason) fd.append('reason', reason);
            const url = action === 'reject' ? this.urls.bulk : this.urls[action];
            this.busy = true;
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json' }, body: fd });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.success) throw new Error(data.message || 'fail');
                this.$dispatch('notify', { type: 'success', message: data.message || 'สำเร็จ' });
                setTimeout(() => window.location.reload(), 700);
            } catch (e) {
                this.$dispatch('notify', { type: 'error', message: (e && e.message && e.message !== 'fail') ? e.message : 'ดำเนินการไม่สำเร็จ กรุณาลองใหม่' });
            } finally {
                this.busy = false;
            }
        }
     }">

    <x-royal.page-header title="คอมมิชชั่นค่าแนะนำ" icon="fa-money-bill-wave" sub="จ่ายจากกองทุนผู้แนะนำที่หักจากยอดขายสินค้าที่มี PV — ตรวจ อนุมัติ แล้วจ่ายเข้ากระเป๋าสมาชิก">
        @if(($stats['pending_count'] ?? 0) > 0)
            <form method="POST" action="{{ route('admin.mlm.commissions.approve-all') }}"
                  data-confirm="อนุมัติคอมมิชชั่นที่รออนุมัติทั้งหมด {{ number_format($stats['pending_count']) }} รายการ?" data-confirm-ok="อนุมัติ">
                @csrf
                <button type="submit" class="tr-btn"><i class="fas fa-check-double" aria-hidden="true"></i> อนุมัติทั้งหมด</button>
            </form>
        @endif
        @if(($stats['approved_count'] ?? 0) > 0)
            <form method="POST" action="{{ route('admin.mlm.commissions.pay-all') }}"
                  data-confirm="จ่ายคอมมิชชั่นที่อนุมัติแล้วทั้งหมด {{ number_format($stats['approved_count']) }} รายการ?" data-confirm-amount="฿{{ number_format($stats['approved_amount'], 2) }}" data-confirm-ok="จ่ายเงิน">
                @csrf
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> จ่ายทั้งหมด</button>
            </form>
        @endif
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => '฿'.number_format((float) ($stats['pending_amount'] ?? 0), 2), 'icon' => 'fa-clock', 'tone' => 'warning', 'note' => number_format((int) ($stats['pending_count'] ?? 0)).' รายการ', 'href' => route('admin.mlm.commissions.index', ['status' => 'pending'])],
        ['label' => 'อนุมัติแล้ว (รอจ่าย)', 'value' => '฿'.number_format((float) ($stats['approved_amount'] ?? 0), 2), 'icon' => 'fa-hourglass-half', 'tone' => 'info', 'note' => number_format((int) ($stats['approved_count'] ?? 0)).' รายการ', 'href' => route('admin.mlm.commissions.index', ['status' => 'approved'])],
        ['label' => 'จ่ายแล้ว', 'value' => '฿'.number_format((float) ($stats['paid_amount'] ?? 0), 2), 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => number_format((int) ($stats['paid_count'] ?? 0)).' รายการ', 'href' => route('admin.mlm.commissions.index', ['status' => 'paid'])],
    ]" />

    <section class="tr-card tr-card-body space-y-2" x-show="rejectIds.length" x-cloak>
        <label class="tr-label" for="reject-reason" x-text="'เหตุผลที่ปฏิเสธ (' + rejectIds.length + ' รายการ)'"></label>
        <input id="reject-reason" type="text" class="tr-input" x-ref="rejectReason" x-model="rejectReason" maxlength="500" @keydown.enter.prevent="rejectReason.trim() && run('reject', rejectIds, rejectReason)">
        <div class="flex justify-end gap-2">
            <button type="button" class="tr-btn" @click="rejectIds = []">ยกเลิก</button>
            <button type="button" class="tr-btn tr-btn-danger" :disabled="busy || !rejectReason.trim()" @click="run('reject', rejectIds, rejectReason)"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันปฏิเสธ</button>
        </div>
    </section>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.mlm.commissions.index')">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($statusMeta as $value => [$label])
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                @foreach($typeMeta as $value => $label)
                    {{-- ยูนิเลเวลแสดงเสมอ · ประเภทอื่นแสดงเมื่อมีรายการจริง (ไบนารีปิดอยู่) --}}
                    @continue(! str_starts_with($value, 'unilevel_') && ! in_array($value, $typesInUse ?? [], true) && request('type') !== $value)
                    <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" value="{{ request('date_from') }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="date_to" value="{{ request('date_to') }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
            {{-- คงตัวกรองสมาชิกไว้ (ลิงก์ "ดูทั้งหมด" จากหน้าสมาชิกส่ง member_id มา) --}}
            @if(request('member_id'))<input type="hidden" name="member_id" value="{{ request('member_id') }}">@endif
        </x-royal.toolbar>
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 md:px-[22px] py-3 border-b border-tr-border">
            <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" class="tr-check" :checked="allChecked" @change="toggleAll($event.target.checked)">
                เลือกทั้งหน้า <span class="tr-pill" x-show="selected.length" x-cloak x-text="selected.length + ' รายการ'"></span>
            </label>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="tr-btn tr-btn-sm" @click="run('approve')" :disabled="busy"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติที่เลือก</button>
                <button type="button" class="tr-btn tr-btn-sm tr-btn-primary" @click="run('pay')" :disabled="busy"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> จ่ายที่เลือก</button>
                <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" @click="run('reject')" :disabled="busy"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธที่เลือก</button>
            </div>
        </div>
        @if($commissions->isEmpty())
            <x-royal.empty title="ไม่พบคอมมิชชั่นตามเงื่อนไขนี้" icon="fa-money-bill-wave" />
        @else
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th><span class="sr-only">เลือก</span></th><th>สมาชิก</th><th>ประเภท</th><th>จาก</th>
                        <th class="num">จำนวน</th><th>สถานะ</th><th>วันที่</th><th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($commissions as $commission)
                        @php
                            [$sLabel, $sTone, $sIcon] = $statusMeta[$commission->status] ?? [$commission->status, 'neutral', 'fa-circle'];
                            $memberName = $commission->member?->user?->name ?? $commission->user?->name ?? 'ไม่ระบุ';
                        @endphp
                        <tr>
                            <td><input type="checkbox" class="tr-check" value="{{ $commission->id }}" x-model.number="selected" aria-label="เลือกคอมมิชชั่น #{{ $commission->id }}"></td>
                            <td data-label="สมาชิก">
                                <span>{{ $memberName }}<span class="sub tr-num">{{ $commission->member?->member_code ?? '-' }}</span></span>
                            </td>
                            <td data-label="ประเภท">
                                <span>{{ $typeMeta[$commission->type] ?? $commission->type }}@if($commission->level)<span class="sub">ชั้น {{ $commission->level }}</span>@endif</span>
                            </td>
                            <td data-label="จาก">
                                @if($commission->fromMember)
                                    <span>{{ $commission->fromMember->user?->name ?? '-' }}<span class="sub tr-num">{{ $commission->fromMember->member_code }}</span></span>
                                @else
                                    <span class="text-tr-muted">—</span>
                                @endif
                            </td>
                            <td data-label="จำนวน" class="num">
                                <span><b>฿{{ number_format((float) $commission->commission_amount, 2) }}</b>@if((float) $commission->pv_amount > 0)<span class="sub">{{ number_format((float) $commission->pv_amount, 2) }} PV</span>@endif</span>
                            </td>
                            <td data-label="สถานะ">
                                <span>
                                    <x-royal.status :tone="$sTone" :icon="$sIcon" :label="$sLabel" />
                                    {{-- F9: แถวที่จ่ายไม่ได้ต้องเห็นเหตุผล ไม่ใช่ค้างเงียบ --}}
                                    @if($commission->status === 'approved' && $commission->payout_blocked_reason)
                                        <span class="block text-xs text-tr-danger mt-1 md:max-w-[220px]" title="{{ $commission->payout_blocked_at?->format('d/m/Y H:i') }}">
                                            <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $commission->payout_blocked_label }}
                                        </span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="วันที่"><span class="tr-num whitespace-nowrap">{{ $commission->created_at?->format('d/m/Y') }}<span class="sub">{{ $commission->created_at?->format('H:i') }}</span></span></td>
                            <td class="act">
                                @if($commission->status === 'pending')
                                    <button type="button" class="tr-btn tr-btn-sm" @click="run('approve', [{{ $commission->id }}])" :disabled="busy"><i class="fas fa-check text-tr-success" aria-hidden="true"></i> อนุมัติ</button>
                                @elseif($commission->status === 'approved')
                                    <button type="button" class="tr-btn tr-btn-sm" @click="run('pay', [{{ $commission->id }}])" :disabled="busy"><i class="fas fa-money-bill-transfer text-tr-info" aria-hidden="true"></i> จ่าย</button>
                                @endif
                                <a href="{{ route('admin.mlm.commissions.show', $commission) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </section>

    @if($commissions->hasPages())
        <div>{{ $commissions->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
