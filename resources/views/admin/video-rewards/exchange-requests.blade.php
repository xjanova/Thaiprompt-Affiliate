{{--
    คำขอแลกเหรียญวิดีโอเป็นเงิน — โต๊ะอนุมัติ
    ข้อมูล: VideoRewardAdminController::exchangeRequests ส่ง $status, $requests (หน้าละ 20), $counts ต่อสถานะ, $pendingSum
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการคำขอแลกเหรียญ')

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-clock'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-check'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-ban'],
        'completed' => ['เสร็จสิ้น', 'success', 'fa-circle-check'],
    ];
    $tabs = [];
    foreach ($statusMeta as $key => [$label, $tone, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.video-rewards.exchange.requests', ['status' => $key]), 'active' => $status === $key, 'count' => (int) ($counts[$key] ?? 0), 'hot' => $key === 'pending'];
    }
    [$stLabel, $stTone, $stIcon] = $statusMeta[$status];
    // เหรียญมีทศนิยมได้ — ตัดศูนย์ท้ายออกให้อ่านง่าย
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.');
@endphp

@section('content')
<x-royal.page-header title="คำขอแลกเหรียญ" icon="fa-right-left" sub="อนุมัติแล้วเงินเข้ากระเป๋าสมาชิก · ปฏิเสธแล้วคืนเหรียญ" :back="route('admin.video-rewards.dashboard')" />

<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format((int) ($counts['pending'] ?? 0)), 'unit' => 'คำขอ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'เงินที่รออนุมัติ', 'value' => '฿'.number_format($pendingSum, 2), 'icon' => 'fa-baht-sign'],
        ['label' => 'จ่ายแล้ว', 'value' => number_format((int) ($counts['completed'] ?? 0)), 'unit' => 'คำขอ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @if($requests->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอแลกเหรียญ" :items="$tabs" />
            <x-royal.empty title="ไม่พบคำขอแลกเหรียญ" icon="fa-inbox" />
        </section>
        {{ $requests->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$requests->pluck('id')" title="คำขอแลกเหรียญ" icon="fa-right-left">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอแลกเหรียญ" :items="$tabs" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th class="num">เหรียญ</th><th class="num">เงิน (THB)</th><th>วันที่</th></tr></thead>
                    <tbody>
                        @foreach($requests as $item)
                            <tr data-row="{{ $item->id }}">
                                <td data-label="ผู้ใช้"><span><button type="button" class="tr-rowlink" data-open="{{ $item->id }}">{{ $item->user?->name ?? 'ไม่ทราบชื่อ' }}</button><span class="sub break-all">{{ $item->user?->email ?? '-' }}</span></span></td>
                                <td data-label="เหรียญ" class="num">{{ $num($item->coins_amount) }}</td>
                                <td data-label="เงิน (THB)" class="num"><b>฿{{ number_format((float) $item->money_amount, 2) }}</b></td>
                                <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $item->created_at?->format('d/m/Y') }}<span class="sub">{{ $item->created_at?->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $requests->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($requests as $item)
                @php $money = '฿'.number_format((float) $item->money_amount, 2); @endphp
                <div data-detail="{{ $item->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $item->id }}</b>
                            <x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stLabel" />
                        </div>
                        <div>
                            <div class="tr-hint">เงิน</div>
                            <div class="tr-num text-3xl font-bold">{{ $money }}</div>
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ผู้ใช้</dt><dd>{{ $item->user?->name ?? 'ไม่ทราบชื่อ' }}<span class="block tr-hint break-all">{{ $item->user?->email ?? '-' }}</span></dd></div>
                            <div><dt>เหรียญ</dt><dd class="tr-num">{{ $num($item->coins_amount) }}</dd></div>
                            <div><dt>อัตราแลก</dt><dd class="tr-num">{{ $num($item->exchange_rate) }}</dd></div>
                            <div><dt>ส่งคำขอ</dt><dd>{{ $item->created_at?->format('d/m/Y H:i') }}</dd></div>
                            @if($item->approved_at)<div><dt>ดำเนินการเมื่อ</dt><dd>{{ $item->approved_at->format('d/m/Y H:i') }}</dd></div>@endif
                            @if($item->approver)<div><dt>ดำเนินการโดย</dt><dd>{{ $item->approver->name }}</dd></div>@endif
                            @if($item->admin_note)<div><dt>หมายเหตุ</dt><dd>{{ $item->admin_note }}</dd></div>@endif
                        </dl>

                        @if($item->canBeApproved())
                            @if($item->status === 'approved')
                                <x-royal.alert tone="warning">อนุมัติแล้วแต่ยังไม่มีรายการเงินเข้ากระเป๋า กดอนุมัติอีกครั้งเพื่อจ่าย</x-royal.alert>
                            @endif
                            <form id="approve-{{ $item->id }}" method="POST" action="{{ route('admin.video-rewards.exchange.approve', $item->id) }}" x-show="! rejecting"
                                  data-confirm="อนุมัติคำขอแลกเหรียญของ {{ $item->user?->name }} ? เงินจะเข้ากระเป๋าสมาชิกทันที" data-confirm-amount="{{ $money }}" data-confirm-ok="อนุมัติ">
                                @csrf
                                <label class="tr-label" for="note-{{ $item->id }}">หมายเหตุ (ถ้ามี)</label>
                                <textarea id="note-{{ $item->id }}" name="note" rows="2" class="tr-textarea"></textarea>
                            </form>
                            <form id="reject-{{ $item->id }}" method="POST" action="{{ route('admin.video-rewards.exchange.reject', $item->id) }}" x-show="rejecting" x-cloak data-once>
                                @csrf
                                <label class="tr-label" for="reason-{{ $item->id }}">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                                <textarea id="reason-{{ $item->id }}" name="note" rows="3" required class="tr-textarea" x-ref="reason"></textarea>
                                <p class="tr-help">เหรียญจะถูกคืนให้ผู้ใช้โดยอัตโนมัติ</p>
                            </form>
                        @endif
                    </div>
                    @if($item->canBeApproved())
                        <div class="tr-desk-f" x-show="! rejecting">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                            <button type="submit" form="approve-{{ $item->id }}" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $item->id }}" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
