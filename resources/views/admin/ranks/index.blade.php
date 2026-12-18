{{--
    ยศสมาชิก (Bronze / Silver / ...) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RankController::index ส่ง $ranks (withCount users / requirements / bonuses)
    สิ่งที่เปลี่ยน:
      - เพิ่มลิงก์ไปหน้าเงื่อนไข/รางวัลของแต่ละยศ · การเลื่อนยศ · กรอบอวาต้าร์ (เดิมไม่มีทางเข้าจากหน้านี้)
      - ปุ่มลบมี confirm + กันกดซ้ำ · ยศที่ยังมีสมาชิกถืออยู่ไม่แสดงปุ่มลบ (controller กันซ้ำอีกชั้น)
    คำศัพท์: "ยศ" = Rank — ไม่ใช่ "ระดับสมาชิก" (ผู้บริโภค/นักธุรกิจ ซึ่งตั้งที่หน้าสมาชิก)
--}}
@extends('layouts.admin-v4')

@section('title', 'ยศสมาชิก')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // ตัวเลขทศนิยม: ตัดศูนย์ท้าย (5.00 → 5)
    $fmt = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';
    $topRank = $ranks->sortByDesc('level')->first();
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ยศสมาชิก</div>
            <h1 class="mld-title">ยศสมาชิก 🏅</h1>
            <p class="mld-sub">ยศ (Bronze, Silver, Gold …) กำหนดอัตราคอมและเงื่อนไขการเลื่อนยศ — คนละเรื่องกับระดับสมาชิก ผู้บริโภค/นักธุรกิจ ที่ตั้งในหน้าสมาชิก</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.ranks.promotions.index') }}" class="tp-btn"><i class="fas fa-arrow-up"></i> การเลื่อนยศ</a>
            <a href="{{ route('admin.ranks.avatar-frames') }}" class="tp-btn"><i class="fas fa-image-portrait"></i> กรอบอวาต้าร์</a>
            <a href="{{ route('admin.ranks.create') }}" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> สร้างยศใหม่</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['จำนวนยศ', number_format($ranks->count()), 'fa-medal', 'mld-tree-mg', false],
            ['เปิดใช้งาน', number_format($ranks->where('is_active', true)->count()), 'fa-circle-check', 'mld-tree-pv', false],
            ['สมาชิกที่มียศ', number_format((int) $ranks->sum('users_count')), 'fa-users', 'mld-tc-info', false],
            ['ยศสูงสุด', $topRank ? ($topRank->name_th ?: $topRank->name) : '—', 'fa-crown', 'mld-tc-warn', true],
        ] as [$label, $val, $icon, $tone, $isText])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val {{ $isText ? 'is-text' : '' }}">{{ $val }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        <div class="mld-scroll">
            <table class="mld-table">
                <thead>
                    <tr>
                        <th>ลำดับ</th>
                        <th>ยศ</th>
                        <th class="r">อัตราคอม</th>
                        <th>เงื่อนไขขั้นต่ำ</th>
                        <th class="r">สมาชิก</th>
                        <th>สถานะ</th>
                        <th class="r">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ranks as $rank)
                        @php $rankName = $rank->name_th ?: $rank->name; @endphp
                        <tr>
                            <td class="r"><b>{{ $rank->level }}</b></td>
                            <td>
                                <div class="mld-person mld-person--flat mld-maxw">
                                    <x-rank-icon :rank="$rank" size="md" />
                                    <div class="mld-person__txt">
                                        <b>{{ $rankName }}</b>
                                        <small>{{ $rank->name }} · {{ str_repeat('★', max(1, min(10, (int) ($rank->stars ?? 1)))) }}</small>
                                    </div>
                                </div>
                            </td>
                            <td class="r">
                                <b>{{ $fmt($rank->commission_rate) }}%</b>
                                <small>ตัวคูณโบนัส ×{{ $fmt($rank->bonus_multiplier) }}</small>
                            </td>
                            <td>
                                <span class="mld-nowrap">ยอดขาย ฿{{ number_format((float) $rank->min_sales) }}</span>
                                <small>แนะนำ {{ number_format((int) $rank->min_referrals) }} คน · {{ number_format((int) $rank->min_points) }} คะแนน</small>
                            </td>
                            <td class="r">{{ number_format((int) $rank->users_count) }} คน</td>
                            <td>
                                <span class="mld-tag {{ $rank->is_active ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $rank->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}</span>
                            </td>
                            <td class="r">
                                <div class="mld-actions mld-actions--end">
                                    <a href="{{ route('admin.ranks.settings', $rank) }}" class="tp-btn tp-btn-sm" title="เงื่อนไข รางวัล และสิทธิพิเศษของยศนี้">
                                        <i class="fas fa-list-check"></i> เงื่อนไข · รางวัล
                                        <span class="mld-tag mld-tag--off">{{ (int) $rank->requirements_count }} · {{ (int) $rank->bonuses_count }}</span>
                                    </a>
                                    <a href="{{ route('admin.ranks.edit', $rank) }}" class="tp-btn tp-btn-sm"><i class="fas fa-pen"></i> แก้ไข</a>
                                    @if((int) $rank->users_count === 0)
                                        <form method="POST" action="{{ route('admin.ranks.destroy', $rank) }}"
                                              x-data="{ busy: false }" @pageshow.window="busy = false"
                                              @submit="if (busy || !confirm(@js('ลบยศ '.$rankName.' ? ลบแล้วเงื่อนไขและรางวัลของยศนี้จะหายไปด้วย'))) { $event.preventDefault(); return; } busy = true">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <p class="mld-empty">ยังไม่มียศในระบบ — <a class="mld-link" href="{{ route('admin.ranks.create') }}">สร้างยศแรก</a></p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($ranks->isNotEmpty())
            <p class="mld-muted mld-gap-t">ยศที่ยังมีสมาชิกถืออยู่ลบไม่ได้ — ปิดใช้งานแทนได้ที่ปุ่มแก้ไข</p>
        @endif
    </div>
</div>
@endsection
