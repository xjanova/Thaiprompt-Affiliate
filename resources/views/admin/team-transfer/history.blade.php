{{--
    ประวัติการย้ายทีมของสมาชิก — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::history ส่ง $requests (หน้าละ 20) · $member (null ถ้าสมาชิกถูกลบ) · $statusCounts นับทั้งหมดของสมาชิก
    🐛 แก้: ตัวเลขสรุปเดิมนับจาก 20 แถวของหน้าปัจจุบัน → นับทุกคำขอของสมาชิก (controller)
    เพิ่ม: หัวหน้าบอกว่าเป็นประวัติของใคร + แม่ทีมปัจจุบันในผังผู้บริโภค
--}}
@extends('layouts.admin-royal')

@section('title', 'ประวัติการย้ายทีม'.($member?->user?->name ? ' · '.$member->user->name : ''))

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warn', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'info', 'fa-thumbs-up'],
        'paid' => ['ชำระเงินแล้ว', 'mg', 'fa-wallet'],
        'processing' => ['กำลังดำเนินการ', 'info', 'fa-gears'],
        'completed' => ['เสร็จสมบูรณ์', 'ok', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'bad', 'fa-circle-xmark'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban'],
    ];
    $count = fn (string ...$keys) => (int) collect($keys)->sum(fn ($k) => (int) ($statusCounts[$k] ?? 0));
    $total = (int) $statusCounts->sum();
    $thDate = fn ($d, string $fmt = 'j M y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $isBiz = (bool) $member?->isBusiness();
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-right-left" :back="route('admin.team-transfer.index')" class="!mb-0" title="ประวัติการย้ายทีม">
        <x-slot:sub>คำขอย้ายทีมทั้งหมดที่สมาชิกคนนี้ส่ง (ย้ายแม่ทีมในผังผู้บริโภค) · การย้ายโดยตรงของแอดมินไม่ได้บันทึกเป็นคำขอ จึงไม่อยู่ในรายการนี้</x-slot:sub>
            @if($member)
                <a href="{{ route('admin.team-transfer.direct', ['member_id' => $member->id]) }}" class="tr-btn"><i class="fas fa-right-left"></i> ย้ายทีมคนนี้โดยตรง</a>
            @endif
    </x-royal.page-header>

    {{-- ===== สมาชิก ===== --}}
    <section class="tr-card tr-card-body flex flex-wrap items-center gap-4" aria-label="สมาชิก">
        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl {{ $isBiz ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $initial($member?->user?->name) }}</span>
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-xl font-bold break-words">{{ $member ? ($member->user?->name ?? 'ไม่พบบัญชีผู้ใช้') : 'ไม่พบข้อมูลสมาชิก' }}</h2>
            <div class="text-xs text-tr-muted mt-1 break-words">
                @if($member)
                    แม่ทีมตอนนี้ (ผังผู้บริโภค):
                    {{ $member->unilevelSponsor ? ($member->unilevelSponsor->user?->name ?? 'ไม่พบบัญชีผู้ใช้').' · '.$member->unilevelSponsor->member_code : 'ไม่มี (บนสุดของผัง)' }}
                @else
                    สมาชิกนี้อาจถูกลบไปแล้ว — ยังดูประวัติคำขอเดิมได้
                @endif
            </div>
            @if($isBiz)
                <div class="flex flex-wrap gap-2 mt-2.5"><span class="tr-pill is-info"><i class="fas fa-crown"></i> นักธุรกิจ</span></div>
            @endif
        </div>
        @if($member)
            <div class="text-right [&>b]:block [&>b]:text-2xl [&>small]:text-xs [&>small]:text-tr-muted">
                <small>รหัสสมาชิก</small>
                <b>{{ $member->member_code }}</b>
                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $member) }}">ดูข้อมูลสมาชิก <i class="fas fa-arrow-right"></i></a>
            </div>
        @endif
    </section>

    <x-royal.stats :items="collect([
        ['คำขอทั้งหมด', $total, 'fa-list', '[--tc:var(--tr-info-fill)]'],
        ['ย้ายสำเร็จ', $count('completed'), 'fa-circle-check', '[--tc:var(--tr-success-fill)]'],
        ['ยังไม่จบ', $count('pending', 'approved', 'paid', 'processing'), 'fa-hourglass-half', '[--tc:var(--tr-warning)]'],
        ['ปฏิเสธ / ยกเลิก', $count('rejected', 'cancelled'), 'fa-circle-xmark', '[--tc:var(--tr-violet-fill)]'],
    ])->map(fn ($r) => ['label' => $r[0], 'value' => number_format($r[1]), 'icon' => $r[2]])->all()" />

    <div class="tr-card tr-card-body">
        <div class="tr-table-wrap">
            <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                <thead>
                    <tr><th>เลขที่</th><th>แม่ทีมในผังผู้บริโภค · เดิม → ใหม่</th><th class="r">ค่าธรรมเนียม</th><th>สถานะ</th><th>ส่งคำขอ</th><th>ย้ายเสร็จ</th><th class="r">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($requests as $item)
                        @php [$stTh, $stTone, $stIcon] = $statusMeta[$item->status] ?? [$item->status_label, 'off', 'fa-circle']; @endphp
                        <tr>
                            <td data-label="เลขที่" class="whitespace-nowrap">#{{ $item->id }}</td>
                            <td data-label="แม่ทีมในผังผู้บริโภค · เดิม → ใหม่">
                                <div class="flex flex-wrap items-center gap-2 [&>i]:text-tr-muted [&>i]:text-xs">
                                    <span>{{ $item->oldSponsor?->user?->name ?? 'ไม่มี' }}<small>{{ $item->oldSponsor?->member_code ?? '-' }}</small></span>
                                    <i class="fas fa-arrow-right" aria-label="ย้ายไป"></i>
                                    <span>{{ $item->newSponsor?->user?->name ?? 'ไม่พบ' }}<small>{{ $item->newSponsor?->member_code ?? '-' }}</small></span>
                                </div>
                            </td>
                            <td data-label="ค่าธรรมเนียม" class="r">฿{{ number_format((float) $item->transfer_fee, 2) }}</td>
                            <td data-label="สถานะ"><span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$stTone] ?? '' }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span></td>
                            <td data-label="ส่งคำขอ" class="whitespace-nowrap">{{ $thDate($item->created_at) }}</td>
                            <td data-label="ย้ายเสร็จ" class="whitespace-nowrap">
                                {{ $thDate($item->processed_at) }}
                                @if($item->processor)<small>{{ $item->processor->name }}</small>@endif
                            </td>
                            <td class="act r">
                                <div class="flex flex-wrap gap-2 justify-end">
                                    <a href="{{ route('admin.team-transfer.show', $item->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-circle-info"></i> รายละเอียด</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="text-center text-tr-muted py-4 px-2">สมาชิกนี้ยังไม่เคยขอย้ายทีม</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($requests->hasPages())
            <div class="mt-3">{{ $requests->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
