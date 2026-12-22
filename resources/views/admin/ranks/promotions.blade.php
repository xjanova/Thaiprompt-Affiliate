{{--
    การเลื่อนยศ — โต๊ะอนุมัติ
    ข้อมูล: RankController::promotions ส่ง $promotions (กรอง ?status= ได้) · $statusCounts นับทั้งตาราง · $status ที่เลือก
    อนุมัติ  POST admin.ranks.promotions.approve · ปฏิเสธ POST admin.ranks.promotions.reject (ช่อง reason)
    คำศัพท์: "การเลื่อนยศ" = Rank promotion (ไม่ใช่การเปลี่ยนระดับผู้บริโภค/นักธุรกิจ)
--}}
@extends('layouts.admin-royal')

@section('title', 'การเลื่อนยศ')

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'success', 'fa-circle-check'],
        'active' => ['ใช้งานอยู่', 'success', 'fa-bolt'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-circle-xmark'],
        'expired' => ['หมดอายุ', 'neutral', 'fa-clock'],
    ];
    $typeTh = [
        'auto' => 'เลื่อนอัตโนมัติ',
        'manual' => 'ขอเลื่อนเอง',
        'purchase' => 'ซื้อยศ',
        'admin' => 'แอดมินตั้ง',
    ];
    $count = fn (string $key) => (int) ($statusCounts[$key] ?? 0);
    $total = (int) $statusCounts->sum();
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.ranks.promotions.index'), 'active' => $status === '', 'count' => $total]];
    foreach ($statusMeta as $key => [$label, $tone, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.ranks.promotions.index', ['status' => $key]), 'active' => $status === $key, 'count' => $count($key), 'hot' => $key === 'pending'];
    }
    $rankName = fn ($rank, string $fallback) => $rank ? ($rank->name_th ?: $rank->name) : $fallback;
    $emptyTitle = $status !== '' ? 'ไม่มีคำขอสถานะ “'.($statusMeta[$status][0] ?? $status).'”' : 'ยังไม่มีคำขอเลื่อนยศ';
@endphp

@section('content')
<x-royal.page-header title="การเลื่อนยศ" icon="fa-circle-up" sub="อนุมัติแล้วยศของสมาชิกเปลี่ยนทันที (คนละเรื่องกับการเปลี่ยนระดับผู้บริโภค/นักธุรกิจ)" :back="route('admin.ranks.index')" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format($count('pending')), 'unit' => 'คำขอ', 'icon' => 'fa-hourglass-half', 'tone' => 'info'],
        ['label' => 'อนุมัติแล้ว / ใช้งานอยู่', 'value' => number_format($count('approved') + $count('active')), 'unit' => 'คำขอ', 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ปฏิเสธ', 'value' => number_format($count('rejected')), 'unit' => 'คำขอ', 'icon' => 'fa-circle-xmark'],
    ]" />

    @if($promotions->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอเลื่อนยศ" :items="$tabs" />
            <x-royal.empty :title="$emptyTitle" icon="fa-circle-up">
                @if($status !== '')<a href="{{ route('admin.ranks.promotions.index') }}" class="tr-btn">ดูทั้งหมด</a>@endif
            </x-royal.empty>
        </section>
        {{ $promotions->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$promotions->pluck('id')" title="ตรวจคำขอเลื่อนยศ" icon="fa-circle-up">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอเลื่อนยศ" :items="$tabs" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สมาชิก</th><th>เลื่อนเป็น</th><th>ประเภท</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($promotions as $promotion)
                            @php [$stTh, $stTone, $stIcon] = $statusMeta[$promotion->status] ?? [$promotion->status, 'neutral', 'fa-circle']; @endphp
                            <tr data-row="{{ $promotion->id }}">
                                <td data-label="สมาชิก"><span><button type="button" class="tr-rowlink" data-open="{{ $promotion->id }}">{{ $promotion->user?->name ?? 'ไม่พบบัญชีผู้ใช้' }}</button><span class="sub">{{ $promotion->created_at?->format('d/m/Y H:i') }} น.</span></span></td>
                                <td data-label="เลื่อนเป็น"><span class="inline-flex items-center gap-2"><x-rank-icon :rank="$promotion->toRank" size="sm" /><span>{{ $rankName($promotion->toRank, 'ยศที่ถูกลบ') }}<span class="sub">จาก {{ $rankName($promotion->fromRank, 'ยังไม่มียศ') }}</span></span></span></td>
                                <td data-label="ประเภท"><span>{{ $typeTh[$promotion->promotion_type] ?? ($promotion->promotion_type ?: '-') }}@if((float) $promotion->purchase_amount > 0)<span class="sub tr-num">฿{{ number_format((float) $promotion->purchase_amount, 2) }}</span>@endif</span></td>
                                <td data-label="สถานะ"><x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $promotions->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($promotions as $promotion)
                @php
                    [$stTh, $stTone, $stIcon] = $statusMeta[$promotion->status] ?? [$promotion->status, 'neutral', 'fa-circle'];
                    $user = $promotion->user;
                    $userName = $user?->name ?? 'ไม่พบบัญชีผู้ใช้';
                    $toName = $rankName($promotion->toRank, 'ยศที่ถูกลบ');
                @endphp
                <div data-detail="{{ $promotion->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $promotion->id }}</b>
                            <x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" />
                        </div>

                        <div class="flex items-center justify-center gap-4 rounded-lg border border-tr-border bg-tr-sunken p-4 text-center">
                            <div class="min-w-0 flex flex-col items-center gap-1"><x-rank-icon :rank="$promotion->fromRank" size="sm" /><span class="tr-hint">{{ $rankName($promotion->fromRank, 'ยังไม่มียศ') }}</span></div>
                            <i class="fas fa-arrow-right text-tr-gold-ink" aria-label="เป็น"></i>
                            <div class="min-w-0 flex flex-col items-center gap-1"><x-rank-icon :rank="$promotion->toRank" size="sm" /><b>{{ $toName }}</b></div>
                        </div>

                        <dl class="tr-dl">
                            <div><dt>สมาชิก</dt><dd>
                                @if($user)<a class="tr-link" href="{{ route('admin.users.show', $user) }}">{{ $userName }}</a>@else {{ $userName }} @endif
                                <span class="block tr-hint break-all">{{ $user?->email ?? '-' }}</span>
                            </dd></div>
                            <div><dt>ประเภท</dt><dd>{{ $typeTh[$promotion->promotion_type] ?? ($promotion->promotion_type ?: '-') }}</dd></div>
                            @if((float) $promotion->purchase_amount > 0)<div><dt>ยอดซื้อยศ</dt><dd class="tr-num">฿{{ number_format((float) $promotion->purchase_amount, 2) }}</dd></div>@endif
                            <div><dt>ส่งคำขอ</dt><dd>{{ $promotion->created_at?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                            @if($promotion->status === 'rejected')
                                <div><dt>ปฏิเสธเมื่อ</dt><dd>{{ $promotion->rejected_at ? \Illuminate\Support\Carbon::parse($promotion->rejected_at)->format('d/m/Y H:i') : '-' }}</dd></div>
                                @if($promotion->rejection_reason)<div><dt>เหตุผล</dt><dd>{{ $promotion->rejection_reason }}</dd></div>@endif
                            @elseif($promotion->approved_by)
                                <div><dt>ผู้ดำเนินการ</dt><dd>{{ $promotion->approver?->name ?? 'ผู้ดูแล #'.$promotion->approved_by }}<span class="block tr-hint">{{ $promotion->approved_at ? \Illuminate\Support\Carbon::parse($promotion->approved_at)->format('d/m/Y H:i') : '-' }}</span></dd></div>
                            @endif
                        </dl>

                        @if($promotion->status === 'pending')
                            <form id="reject-{{ $promotion->id }}" method="POST" action="{{ route('admin.ranks.promotions.reject', $promotion) }}" x-show="rejecting" x-cloak
                                  data-confirm="{{ 'ปฏิเสธคำขอเลื่อนยศของ '.$userName.' ?' }}" data-confirm-tone="danger" data-confirm-ok="ปฏิเสธ">
                                @csrf
                                <label class="tr-label" for="reason-{{ $promotion->id }}">เหตุผลที่ปฏิเสธ (ไม่บังคับ)</label>
                                <textarea id="reason-{{ $promotion->id }}" name="reason" rows="3" maxlength="1000" class="tr-textarea" placeholder="เช่น ยอดขายยังไม่ถึงเกณฑ์" x-ref="reason"></textarea>
                            </form>
                        @endif
                    </div>
                    @if($promotion->status === 'pending')
                        <div class="tr-desk-f" x-show="! rejecting">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                            <form method="POST" action="{{ route('admin.ranks.promotions.approve', $promotion) }}"
                                  data-confirm="{{ 'อนุมัติให้ '.$userName.' เลื่อนเป็นยศ '.$toName.' ? ยศของสมาชิกจะเปลี่ยนทันที' }}" data-confirm-ok="อนุมัติ">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                            </form>
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $promotion->id }}" class="tr-btn tr-btn-danger">ยืนยันปฏิเสธ</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
