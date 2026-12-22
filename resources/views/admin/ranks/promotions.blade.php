{{--
    การเลื่อนยศ — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RankController::promotions ส่ง $promotions (กรอง ?status= ได้) · $statusCounts นับทั้งตาราง · $status ที่เลือก
    อนุมัติ  POST admin.ranks.promotions.approve · ปฏิเสธ POST admin.ranks.promotions.reject (ช่อง reason)
    สิ่งที่เปลี่ยน:
      - สถิติเดิมนับจากหน้าปัจจุบัน 20 แถว → ตอนนี้นับทั้งตาราง (controller)
      - สถานะ "ใช้งานอยู่ / หมดอายุ" เดิมแสดงเป็น "ปฏิเสธ" → แยกป้ายตามจริง
      - ป๊อปอัปปฏิเสธเดิมต่อ URL เอง → ใช้ route() ของแต่ละแถว เปิดเป็นฟอร์มในแถว
      - ปุ่มอนุมัติ/ปฏิเสธมี confirm + กันกดซ้ำ (controller กันคำขอที่ไม่ใช่ "รออนุมัติ" อีกชั้น)
    คำศัพท์: "การเลื่อนยศ" = Rank promotion (ไม่ใช่การเปลี่ยนระดับผู้บริโภค/นักธุรกิจ)
--}}
@extends('layouts.admin-v4')

@section('title', 'การเลื่อนยศ')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warn', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'ok', 'fa-circle-check'],
        'active' => ['ใช้งานอยู่', 'ok', 'fa-bolt'],
        'rejected' => ['ปฏิเสธ', 'bad', 'fa-circle-xmark'],
        'expired' => ['หมดอายุ', 'off', 'fa-clock'],
    ];
    $typeTh = [
        'auto' => 'เลื่อนอัตโนมัติ',
        'manual' => 'ขอเลื่อนเอง',
        'purchase' => 'ซื้อยศ',
        'admin' => 'แอดมินตั้ง',
    ];
    $thDate = fn ($d, string $fmt = 'j M y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $count = fn (string $key) => (int) ($statusCounts[$key] ?? 0);
    $total = (int) $statusCounts->sum();
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ยศสมาชิก · การเลื่อนยศ</div>
            <h1 class="mld-title">การเลื่อนยศ ⬆️</h1>
            <p class="mld-sub">ตรวจและอนุมัติคำขอเลื่อนยศของสมาชิก — อนุมัติแล้วยศของสมาชิกเปลี่ยนทันที (คนละเรื่องกับการเปลี่ยนระดับผู้บริโภค/นักธุรกิจ)</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.ranks.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการยศ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['คำขอทั้งหมด', $total, 'fa-chart-simple', 'mld-tc-info'],
            ['รออนุมัติ', $count('pending'), 'fa-hourglass-half', 'mld-tc-warn'],
            ['อนุมัติแล้ว / ใช้งานอยู่', $count('approved') + $count('active'), 'fa-circle-check', 'mld-tree-pv'],
            ['ปฏิเสธ', $count('rejected'), 'fa-circle-xmark', 'mld-tree-mg'],
        ] as [$label, $val, $icon, $tone])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ number_format($val) }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        {{-- ===== กรองสถานะ ===== --}}
        <nav class="mld-tabs mld-tabs--lg" aria-label="กรองตามสถานะ">
            <a href="{{ route('admin.ranks.promotions.index') }}" class="{{ $status === '' ? 'is-on' : '' }}" @if($status === '') aria-current="page" @endif>ทั้งหมด</a>
            @foreach($statusMeta as $key => [$label, $tone, $icon])
                <a href="{{ route('admin.ranks.promotions.index', ['status' => $key]) }}" class="{{ $status === $key ? 'is-on' : '' }}" @if($status === $key) aria-current="page" @endif>
                    <i class="fas {{ $icon }}"></i> {{ $label }}
                    @if($count($key) > 0)<span class="mld-tag mld-tag--{{ $tone }}">{{ number_format($count($key)) }}</span>@endif
                </a>
            @endforeach
        </nav>

        <div class="mld-scroll mld-gap-t">
            <table class="mld-table">
                <thead>
                    <tr><th>วันที่</th><th>สมาชิก</th><th>เลื่อนจาก → เป็น</th><th>ประเภท</th><th>สถานะ</th><th>ผู้ดำเนินการ</th><th class="r">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($promotions as $promotion)
                        @php
                            [$stTh, $stTone, $stIcon] = $statusMeta[$promotion->status] ?? [$promotion->status, 'off', 'fa-circle'];
                            $user = $promotion->user;
                            $toName = $promotion->toRank ? ($promotion->toRank->name_th ?: $promotion->toRank->name) : 'ยศที่ถูกลบ';
                            $userName = $user?->name ?? 'ไม่พบบัญชีผู้ใช้';
                        @endphp
                        <tr>
                            <td class="mld-nowrap">{{ $thDate($promotion->created_at) }}</td>
                            <td>
                                <div class="mld-person mld-person--flat mld-maxw">
                                    <span class="mld-av" aria-hidden="true">{{ $initial($user?->name) }}</span>
                                    <div class="mld-person__txt">
                                        @if($user)
                                            <b><a class="mld-link" href="{{ route('admin.users.show', $user) }}">{{ $userName }}</a></b>
                                        @else
                                            <b>{{ $userName }}</b>
                                        @endif
                                        <small>{{ $user?->email ?? '-' }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="mld-flow">
                                    @foreach([$promotion->fromRank, $promotion->toRank] as $i => $r)
                                        @if($i === 1)<i class="fas fa-arrow-right" aria-label="เป็น"></i>@endif
                                        <span class="mld-flow">
                                            <x-rank-icon :rank="$r" size="sm" />
                                            <span class="mld-nowrap">{{ $r ? ($r->name_th ?: $r->name) : ($i === 0 ? 'ยังไม่มียศ' : 'ยศที่ถูกลบ') }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td>
                                {{ $typeTh[$promotion->promotion_type] ?? ($promotion->promotion_type ?: '-') }}
                                @if((float) $promotion->purchase_amount > 0)<small>฿{{ number_format((float) $promotion->purchase_amount, 2) }}</small>@endif
                            </td>
                            <td><span class="mld-tag mld-tag--{{ $stTone }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span></td>
                            <td>
                                @if($promotion->status === 'rejected')
                                    <span class="mld-nowrap">{{ $thDate($promotion->rejected_at) }}</span>
                                    @if($promotion->rejection_reason)<small>เหตุผล: {{ \Illuminate\Support\Str::limit($promotion->rejection_reason, 80) }}</small>@endif
                                @elseif($promotion->approved_by)
                                    {{ $promotion->approver?->name ?? 'ผู้ดูแล #'.$promotion->approved_by }}
                                    <small>{{ $thDate($promotion->approved_at) }}</small>
                                @else
                                    <span class="mld-ink2">—</span>
                                @endif
                            </td>
                            <td class="r">
                                @if($promotion->status === 'pending')
                                    <div x-data="{ rejecting: false, busy: false }" @pageshow.window="busy = false">
                                        <div class="mld-actions mld-actions--end">
                                            <form method="POST" action="{{ route('admin.ranks.promotions.approve', $promotion) }}"
                                                  @submit="if (busy || !confirm(@js('อนุมัติให้ '.$userName.' เลื่อนเป็นยศ '.$toName.' ? ยศของสมาชิกจะเปลี่ยนทันที'))) { $event.preventDefault(); return; } busy = true">
                                                @csrf
                                                <button type="submit" class="tp-btn tp-btn-sm tp-btn-primary" :disabled="busy"><i class="fas fa-check"></i> อนุมัติ</button>
                                            </form>
                                            <button type="button" class="tp-btn tp-btn-sm" @click="rejecting = !rejecting" :disabled="busy" :aria-expanded="rejecting.toString()">
                                                <i class="fas fa-xmark"></i> ปฏิเสธ
                                            </button>
                                        </div>
                                        <form method="POST" action="{{ route('admin.ranks.promotions.reject', $promotion) }}" class="mld-inline-form"
                                              x-show="rejecting" x-cloak
                                              @submit="if (busy || !confirm(@js('ปฏิเสธคำขอเลื่อนยศของ '.$userName.' ?'))) { $event.preventDefault(); return; } busy = true">
                                            @csrf
                                            <label class="mld-field">
                                                <span class="mld-label">เหตุผลที่ปฏิเสธ (ไม่บังคับ)</span>
                                                <textarea name="reason" rows="2" maxlength="1000" class="mld-input" placeholder="เช่น ยอดขายยังไม่ถึงเกณฑ์"></textarea>
                                            </label>
                                            <div class="mld-actions mld-actions--end">
                                                <button type="button" class="tp-btn tp-btn-sm" @click="rejecting = false" :disabled="busy">ยกเลิก</button>
                                                <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-ban'"></i> ยืนยันปฏิเสธ</button>
                                            </div>
                                        </form>
                                    </div>
                                @else
                                    <span class="mld-ink2">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <p class="mld-empty">
                                    @if($status !== '')
                                        ไม่มีคำขอสถานะ “{{ $statusMeta[$status][0] ?? $status }}” — <a class="mld-link" href="{{ route('admin.ranks.promotions.index') }}">ดูทั้งหมด</a>
                                    @else
                                        ยังไม่มีคำขอเลื่อนยศ
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($promotions->hasPages())
            <div class="mld-gap-t">{{ $promotions->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
