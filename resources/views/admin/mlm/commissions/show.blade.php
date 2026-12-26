@extends('layouts.admin-royal')

@section('title', 'รายละเอียดคอมมิชชั่น #' . $commission->id)

@php
    // สถานะ → [ข้อความ, โทนสีของป้าย, ไอคอน]
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-clock'],
        'approved' => ['อนุมัติแล้ว รอจ่าย', 'info', 'fa-check'],
        'paid' => ['จ่ายแล้ว', 'success', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-ban'],
        'cancelled' => ['ยกเลิก', 'neutral', 'fa-circle-minus'],
        'clawback' => ['ดึงคืน', 'danger', 'fa-rotate-left'],
        'pooled' => ['อยู่ในกองกลาง', 'neutral', 'fa-vault'],
    ];
    [$sLabel, $sTone, $sIcon] = $statusMeta[$commission->status] ?? [$commission->status, 'neutral', 'fa-circle'];
    $row = 'flex justify-between gap-3 py-2 border-t border-tr-line';
    $typeMeta = [
        'unilevel_direct' => 'ยูนิเลเวล (ชั้นตรง)', 'unilevel_indirect' => 'ยูนิเลเวล (ชั้นลึก)', 'unilevel_rollup' => 'ยูนิเลเวล (Roll-up)',
        'binary_pair' => 'ไบนารี (จับคู่)', 'binary_matching' => 'ไบนารี (Matching)', 'sponsor_bonus' => 'โบนัสผู้แนะนำ',
        'rank_bonus' => 'โบนัสตำแหน่ง', 'leadership_bonus' => 'โบนัสผู้นำ', 'matching_bonus' => 'Matching โบนัส', 'pool_bonus' => 'โบนัสกองกลาง',
    ];
    $member = $commission->member;
    $from = $commission->fromMember;
    $isOrderSource = in_array($commission->source_type, ['Order', \App\Models\Order::class], true) && $commission->source_id;
@endphp

@section('content')
<div class="space-y-4 md:space-y-5"
     x-data="{
        busy: false,
        showReject: false,
        async run(action) {
            const label = action === 'approve' ? 'อนุมัติ' : 'จ่ายเงิน';
            if (!await trAsk(label + 'คอมมิชชั่นนี้?' + (action === 'pay' ? ' (เงินเข้ากระเป๋าสมาชิกทันที)' : ''), { ok: label })) return;
            const fd = new FormData();
            fd.append('_token', document.querySelector('meta[name=csrf-token]').content);
            fd.append('commission_ids[]', {{ (int) $commission->id }});
            this.busy = true;
            try {
                const url = action === 'approve' ? @js(route('admin.mlm.commissions.approve')) : @js(route('admin.mlm.commissions.pay'));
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

    <x-royal.page-header :title="'คอมมิชชั่น #'.$commission->id" icon="fa-money-bill-wave" :back="route('admin.mlm.commissions.index')">
        @if($commission->status === 'pending')
            <button type="button" class="tr-btn tr-btn-primary" @click="run('approve')" :disabled="busy"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
            <button type="button" class="tr-btn tr-btn-danger-outline" @click="showReject = !showReject"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
        @elseif($commission->status === 'approved')
            <button type="button" class="tr-btn tr-btn-primary" @click="run('pay')" :disabled="busy"><i class="fas fa-money-bill-transfer" aria-hidden="true"></i> จ่ายเข้ากระเป๋า</button>
        @endif
    </x-royal.page-header>

    <section class="tr-card tr-card-body">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <span class="tr-num text-3xl font-bold">฿{{ number_format((float) $commission->commission_amount, 2) }}</span>
            <x-royal.status :tone="$sTone" :icon="$sIcon" :label="$sLabel" />
            <span class="tr-pill"><i class="fas fa-layer-group" aria-hidden="true"></i>{{ $typeMeta[$commission->type] ?? $commission->type }}{{ $commission->level ? ' · ชั้น '.$commission->level : '' }}</span>
            @if($commission->is_rollup)<span class="tr-pill">Roll-up</span>@endif
        </div>
        <form x-show="showReject" x-cloak method="POST" action="{{ route('admin.mlm.commissions.reject', $commission) }}" class="flex flex-wrap items-start gap-3 mt-4"
              data-confirm="ยืนยันปฏิเสธคอมมิชชั่นนี้?" data-confirm-tone="danger" data-confirm-ok="ปฏิเสธ">
            @csrf
            <textarea name="reason" rows="2" maxlength="500" required class="tr-textarea flex-1 min-w-[220px]" placeholder="เหตุผลที่ปฏิเสธ" aria-label="เหตุผลที่ปฏิเสธ"></textarea>
            <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันปฏิเสธ</button>
        </form>
    </section>

    <div class="grid md:grid-cols-2 2xl:grid-cols-4 gap-4 items-start">
        <div class="tr-card">
            <div class="tr-card-h"><i class="fas fa-calculator" aria-hidden="true"></i><h2>ที่มาของคอมมิชชั่น</h2></div>
            <div class="tr-card-body">
            {{-- (2026-12-18) แถว "แผน" → "ชั้นในผังผู้บริโภค" — ระบบมีแผนเดียว ชั้นที่ได้คอมมีประโยชน์กว่า --}}
            <div class="{{ $row }}"><span class="text-tr-muted">ชั้นในผังผู้บริโภค</span><span class="tr-num">{{ $commission->level ? 'ชั้น '.$commission->level : '-' }}</span></div>
            <div class="{{ $row }}"><span class="text-tr-muted">PV ที่ใช้คิด</span><span class="tr-num">{{ number_format((float) $commission->pv_amount, 2) }}</span></div>
            <div class="{{ $row }}"><span class="text-tr-muted">ยอดขายต้นทาง</span><span class="tr-num">฿{{ number_format((float) $commission->sales_amount, 2) }}</span></div>
            <div class="{{ $row }}"><span class="text-tr-muted">อัตรา</span><span class="tr-num">{{ rtrim(rtrim(number_format((float) $commission->percentage, 2), '0'), '.') ?: '0' }}%</span></div>
            @if($commission->source_type)
                <div class="{{ $row }}"><span class="text-tr-muted">แหล่งที่มา</span>
                    <span>
                        @if($isOrderSource && \App\Models\Order::whereKey($commission->source_id)->exists())
                            <a href="{{ route('admin.ecommerce.orders.show', $commission->source_id) }}" class="tr-link">ออเดอร์ #{{ $commission->source_id }}</a>
                        @else
                            {{ class_basename($commission->source_type) }} #{{ $commission->source_id }}
                        @endif
                    </span>
                </div>
            @endif
            @if($commission->notes)<div class="{{ $row }}"><span class="text-tr-muted">หมายเหตุ</span><span class="text-right max-w-[60%]">{{ $commission->notes }}</span></div>@endif
            </div>
        </div>

        <div class="tr-card">
            <div class="tr-card-h"><i class="fas fa-user" aria-hidden="true"></i><h2>ผู้รับคอมมิชชั่น</h2></div>
            <div class="tr-card-body">
            @if($member)
                <div class="{{ $row }}"><span class="text-tr-muted">ชื่อ</span><span class="text-right">{{ $member->user?->name ?? '-' }}<div class="text-xs text-tr-muted">{{ $member->user?->email }}</div></span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">รหัสสมาชิก</span><span class="tr-num">{{ $member->member_code }}</span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">PV สะสม</span><span class="tr-num">{{ number_format((float) $member->total_pv, 2) }}</span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">รายได้สะสม</span><span class="tr-num">฿{{ number_format((float) $member->total_earnings, 2) }}</span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">แนะนำตรง</span><span class="tr-num">{{ number_format((int) $member->total_direct_referrals) }} คน</span></div>
                <div class="flex flex-wrap gap-2 mt-3">
                    <a href="{{ route('admin.mlm.members.show', $member) }}" class="tr-btn tr-btn-sm"><i class="fas fa-user" aria-hidden="true"></i> ข้อมูลสมาชิก</a>
                    <a href="{{ route('admin.mlm.genealogy.index', ['member' => $member->id]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-sitemap" aria-hidden="true"></i> ผังสายงาน</a>
                </div>
            @else
                <div class="text-tr-muted">{{ $commission->user?->name ?? 'ไม่พบข้อมูลสมาชิก' }}</div>
            @endif
            </div>
        </div>

        <div class="tr-card">
            <div class="tr-card-h"><i class="fas fa-user-group" aria-hidden="true"></i><h2>มาจากการซื้อของ</h2></div>
            <div class="tr-card-body">
            @if($from)
                <div class="{{ $row }}"><span class="text-tr-muted">ชื่อ</span><span>{{ $from->user?->name ?? '-' }}</span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">รหัสสมาชิก</span><span class="tr-num">{{ $from->member_code }}</span></div>
                <a href="{{ route('admin.mlm.members.show', $from) }}" class="tr-btn tr-btn-sm mt-3"><i class="fas fa-user" aria-hidden="true"></i> ข้อมูลสมาชิก</a>
            @else
                <div class="text-tr-muted">ไม่ระบุ</div>
            @endif
            </div>
        </div>

        <div class="tr-card">
            <div class="tr-card-h"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i><h2>ลำดับเหตุการณ์</h2></div>
            <div class="tr-card-body">
            <div class="{{ $row }}"><span class="text-tr-muted">สร้าง</span><span class="tr-num">{{ $commission->created_at?->format('d/m/Y H:i') }}</span></div>
            @if($commission->approved_at)<div class="{{ $row }}"><span class="text-tr-muted">อนุมัติ</span><span class="tr-num">{{ $commission->approved_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($commission->paid_at)<div class="{{ $row }}"><span class="text-tr-muted">จ่ายเงิน</span><span class="tr-num">{{ $commission->paid_at->format('d/m/Y H:i') }}</span></div>@endif
            @if($commission->rejected_at)
                <div class="{{ $row }}"><span class="text-tr-muted">ปฏิเสธ</span><span class="tr-num">{{ $commission->rejected_at->format('d/m/Y H:i') }}</span></div>
                <div class="{{ $row }}"><span class="text-tr-muted">เหตุผล</span><span class="text-right max-w-[60%] text-tr-danger">{{ $commission->rejection_reason ?: '-' }}</span></div>
            @endif
            @if($commission->walletTransaction)
                <div class="{{ $row }}"><span class="text-tr-muted">รายการกระเป๋า</span><span class="tr-num">#{{ $commission->walletTransaction->id }} · ฿{{ number_format((float) $commission->walletTransaction->amount, 2) }}</span></div>
            @endif
            </div>
        </div>
    </div>
</div>
@endsection
