{{--
 | ภาพรวมคอมมิชชั่นดูดวง — โครง "ศูนย์การเงิน/รายงาน"
 | FortuneCommissionController@index: $commissions (paginator), $stats (FortuneCommission::getStats), $filters
 --}}
@extends('layouts.admin-royal')

@section('title', 'ภาพรวมคอมมิชชัน')

@section('content')
@php
    $statusLabels = ['pending' => 'รอดำเนินการ', 'approved' => 'อนุมัติแล้ว', 'paid' => 'จ่ายแล้ว', 'rejected' => 'ปฏิเสธ'];
    // สัดส่วนสถานะ (นับจำนวนรายการ) — สีตามโทนสถานะ
    $shares = [
        ['รอดำเนินการ', $stats['pending_count'], 'var(--tr-gold-line)'],
        ['อนุมัติแล้ว', $stats['approved_count'], 'var(--tr-chart)'],
        ['จ่ายแล้ว', $stats['paid_count'], 'var(--tr-success)'],
        ['ปฏิเสธ', $stats['rejected_count'], 'var(--tr-danger)'],
    ];
    $maxLevel = max($stats['l1_amount'], $stats['l2_amount'], 1);
@endphp

<x-royal.page-header title="ภาพรวมคอมมิชชัน" icon="fa-chart-line" sub="สถิติและประวัติค่าแนะนำดูดวง — L1 สายตรง / L2 ชั้นหลาน">
    <a href="{{ route('admin.fortune.commissions.export', request()->query()) }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออก CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รวมทั้งหมด', 'value' => '฿'.number_format($stats['total_amount'], 2), 'icon' => 'fa-coins', 'note' => number_format($stats['total_count'] - $stats['rejected_count']).' รายการ (ไม่รวมที่ปฏิเสธ)'],
        ['label' => 'รอดำเนินการ', 'value' => '฿'.number_format($stats['pending_amount'], 2), 'icon' => 'fa-clock', 'tone' => 'warning', 'note' => number_format($stats['pending_count']).' รายการ'],
        ['label' => 'อนุมัติแล้ว', 'value' => '฿'.number_format($stats['approved_amount'], 2), 'icon' => 'fa-circle-check', 'tone' => 'info', 'note' => number_format($stats['approved_count']).' รายการ'],
        ['label' => 'จ่ายแล้ว', 'value' => '฿'.number_format($stats['paid_amount'], 2), 'icon' => 'fa-money-bill-transfer', 'tone' => 'success', 'note' => number_format($stats['paid_count']).' รายการ'],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="คอมมิชชันตามชั้น" icon="fa-layer-group">
            @foreach([['L1 สายตรง', $stats['l1_amount'], $stats['l1_count']], ['L2 ชั้นหลาน', $stats['l2_amount'], $stats['l2_count']]] as [$label, $amount, $count])
                <div class="py-2">
                    <div class="flex justify-between gap-3">
                        <span class="font-medium">{{ $label }} <span class="tr-hint">{{ number_format($count) }} รายการ</span></span>
                        <b class="tr-num">฿{{ number_format($amount, 2) }}</b>
                    </div>
                    <span class="block h-2 rounded-full bg-tr-sunken overflow-hidden mt-2"><span class="block h-full rounded-full" style="width:{{ round($amount / $maxLevel * 100) }}%;background:var(--tr-chart)"></span></span>
                </div>
            @endforeach
        </x-royal.card>

        <x-royal.card title="สัดส่วนสถานะ" icon="fa-chart-simple" hint="ตามจำนวนรายการ">
            @if($stats['total_count'] > 0)
                <div class="tr-share" aria-hidden="true">
                    @foreach($shares as [$label, $count, $color])
                        @if($count > 0)<i style="flex:{{ $count }};--c:{{ $color }}" title="{{ $label }} {{ number_format($count) }}"></i>@endif
                    @endforeach
                </div>
                <dl class="tr-dl mt-3">
                    @foreach($shares as [$label, $count, $color])
                        <div><dt><i class="inline-block w-3 h-3 rounded-sm mr-2" style="background:{{ $color }}" aria-hidden="true"></i>{{ $label }}</dt><dd class="tr-num">{{ number_format($count) }}</dd></div>
                    @endforeach
                </dl>
            @else
                <x-royal.empty title="ยังไม่มีรายการ" />
            @endif
        </x-royal.card>
    </div>

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.commissions.index')" search="search" placeholder="ค้นหาชื่อ/อีเมล ผู้รับหรือผู้จ่าย">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="all">ทุกสถานะ</option>
                @foreach($statusLabels as $v => $l)
                    <option value="{{ $v }}" @selected(($filters['status'] ?? '') === $v)>{{ $l }}</option>
                @endforeach
            </select>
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
                    <tr><th>ผู้รับ</th><th>จากผู้ใช้</th><th>บิล</th><th>ชั้น</th><th class="num">อัตรา</th><th class="num">จำนวน</th><th>สถานะ</th><th>วันที่</th><th class="act">รายละเอียด</th></tr>
                </thead>
                <tbody>
                    @forelse($commissions as $c)
                        <tr>
                            <td data-label="ผู้รับ"><x-royal.fortune-recipient :commission="$c" /></td>
                            <td data-label="จากผู้ใช้">{{ Str::limit($c->fromUser?->name ?? '—', 20) }}</td>
                            <td data-label="บิล" class="tr-num">#{{ $c->fortune_reading_id ?? '—' }}</td>
                            <td data-label="ชั้น"><span class="tr-pill">{{ $c->level === 1 ? 'L1 สายตรง' : 'L2 หลาน' }}</span></td>
                            <td data-label="อัตรา" class="num">{{ $c->commission_type === 'percent' ? $c->commission_rate.'%' : '฿'.$c->commission_rate }}</td>
                            <td data-label="จำนวน" class="num"><b>฿{{ number_format($c->amount, 2) }}</b></td>
                            <td data-label="สถานะ"><x-royal.status :value="$c->status" :label="$statusLabels[$c->status] ?? $c->status" /></td>
                            <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $c->created_at?->format('d/m/Y') }}<span class="sub">{{ $c->created_at?->format('H:i') }} น.</span></span></td>
                            <td class="act"><button type="button" class="tr-btn tr-btn-sm" onclick="window.fortuneShowCommissionDetail({{ $c->id }})"><i class="fas fa-eye" aria-hidden="true"></i> รายละเอียด</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="full"><x-royal.empty title="ไม่พบข้อมูลคอมมิชชัน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $commissions->appends(request()->query())->links('components.royal.pagination') }}
</div>

<dialog class="tr-dialog" id="detailModal" aria-labelledby="detailTitle" onclick="if (event.target === this) this.close()">
    <div class="tr-modal-h">
        <i class="fas fa-receipt" aria-hidden="true"></i>
        <h2 id="detailTitle">รายละเอียดคอมมิชชัน</h2>
        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" onclick="this.closest('dialog').close()" aria-label="ปิด" title="ปิด"><i class="fas fa-xmark" aria-hidden="true"></i></button>
    </div>
    <div class="tr-modal-b" id="detailContent"></div>
</dialog>
@endsection

@push('scripts')
<script>
// รายละเอียดคอมมิชชัน (AJAX) — ทุกค่าจากฐานต้องผ่าน esc() ก่อนใส่ innerHTML (ชื่อลูกค้ามาจาก LINE/Facebook)
window.fortuneShowCommissionDetail = function (id) {
    const modal = document.getElementById('detailModal');
    const content = document.getElementById('detailContent');
    const esc = (v) => String(v ?? '-').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const baht = (v) => '฿' + Number(v ?? 0).toLocaleString('th-TH', { minimumFractionDigits: 2 });
    const row = (k, v) => `<div><dt>${k}</dt><dd>${v}</dd></div>`;

    content.innerHTML = '<p class="tr-hint"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังโหลด...</p>';
    modal.showModal();

    fetch(`{{ url('admin/fortune/commissions') }}/${id}`, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then((r) => r.json())
        .then((res) => {
            if (!res.success) {
                content.innerHTML = '<p>โหลดข้อมูลล้มเหลว</p>';
                return;
            }
            const d = res.data;
            const who = (u) => u ? `${esc(u.name)}<span class="tr-hint block">${esc(u.email)}</span>` : '-';
            content.innerHTML = '<dl class="tr-dl">'
                + row('ID / สถานะ', `#${esc(d.id)} — ${esc(d.status_name)}`)
                + row('ผู้รับคอมมิชชัน', d.central_reason
                    ? `<span class="tr-pill is-info"><i class="fas fa-building-columns" aria-hidden="true"></i>${esc(d.recipient_name)}</span><span class="tr-hint block">${esc(d.central_reason)}</span><span class="tr-hint block">${esc(d.user?.email)}</span>`
                    : who(d.user ? { ...d.user, name: d.recipient_name } : null))
                + row('จากผู้ใช้ (คนดูดวง)', who(d.from_user))
                + row('ชั้น', `L${esc(d.level)} (${esc(d.level_name)})`)
                + row('ประเภท / อัตรา', d.commission_type === 'percent' ? esc(d.commission_rate) + '%' : '฿' + esc(d.commission_rate))
                + row('จำนวนเงิน', baht(d.amount))
                + row('ราคาดูดวง', baht(d.reading_price))
                + (d.reading ? row('บิลดูดวง', `#${esc(d.reading.id)} (${esc(d.reading.reading_type)}) — ชำระ ${baht(d.reading.amount_paid)}<span class="tr-hint block">${esc(d.reading.created_at)}</span>`) : '')
                + (d.notes ? row('หมายเหตุ', esc(d.notes)) : '')
                + row('สร้าง', esc(d.created_at))
                + row('อนุมัติ', esc(d.approved_at))
                + row('จ่าย', esc(d.paid_at))
                + '</dl>';
        })
        .catch(() => { content.innerHTML = '<p>เกิดข้อผิดพลาด กรุณาลองใหม่</p>'; });
};
</script>
@endpush
