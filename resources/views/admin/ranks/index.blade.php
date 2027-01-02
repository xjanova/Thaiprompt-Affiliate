{{--
    ยศสมาชิก (Bronze / Silver / ...) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RankController::index ส่ง $ranks (withCount users / requirements / bonuses)
    สิ่งที่เปลี่ยน:
      - เพิ่มลิงก์ไปหน้าเงื่อนไข/รางวัลของแต่ละยศ · การเลื่อนยศ · กรอบอวาต้าร์ (เดิมไม่มีทางเข้าจากหน้านี้)
      - ปุ่มลบมี confirm + กันกดซ้ำ · ยศที่ยังมีสมาชิกถืออยู่ไม่แสดงปุ่มลบ (controller กันซ้ำอีกชั้น)
    คำศัพท์: "ยศ" = Rank — ไม่ใช่ "ระดับสมาชิก" (ผู้บริโภค/นักธุรกิจ ซึ่งตั้งที่หน้าสมาชิก)
--}}
@extends('layouts.admin-royal')

@section('title', 'ยศสมาชิก')

@php
    // ตัวเลขทศนิยม: ตัดศูนย์ท้าย (5.00 → 5)
    $fmt = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';
    $topRank = $ranks->sortByDesc('level')->first();
@endphp

@section('content')
    <x-royal.page-header title="ยศสมาชิก" icon="fa-medal" sub="ยศ (Bronze, Silver, Gold …) กำหนดอัตราคอมและเงื่อนไขการเลื่อนยศ — คนละเรื่องกับระดับสมาชิก ผู้บริโภค/นักธุรกิจ ที่ตั้งในหน้าสมาชิก">
        <a href="{{ route('admin.ranks.promotions.index') }}" class="tr-btn"><i class="fas fa-arrow-up" aria-hidden="true"></i> การเลื่อนยศ</a>
        <a href="{{ route('admin.ranks.bonus-payouts.index') }}" class="tr-btn"><i class="fas fa-gift" aria-hidden="true"></i> โบนัสยศรออนุมัติ</a>
        <a href="{{ route('admin.ranks.avatar-frames') }}" class="tr-btn"><i class="fas fa-image-portrait" aria-hidden="true"></i> กรอบอวาต้าร์</a>
        <a href="{{ route('admin.ranks.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างยศใหม่</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'จำนวนยศ', 'value' => number_format($ranks->count()), 'icon' => 'fa-medal'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($ranks->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'สมาชิกที่มียศ', 'value' => number_format((int) $ranks->sum('users_count')), 'icon' => 'fa-users', 'tone' => 'info'],
        ['label' => 'ยศสูงสุด', 'value' => $topRank ? ($topRank->name_th ?: $topRank->name) : '—', 'icon' => 'fa-crown', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th class="num">ลำดับ</th>
                        <th>ยศ</th>
                        <th class="num">อัตราคอม</th>
                        <th>เงื่อนไขขั้นต่ำ</th>
                        <th class="num">สมาชิก</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ranks as $rank)
                        @php $rankName = $rank->name_th ?: $rank->name; @endphp
                        <tr>
                            <td data-label="ลำดับ" class="num"><b>{{ $rank->level }}</b></td>
                            <td data-label="ยศ">
                                <div class="flex items-center gap-3 min-w-0">
                                    <x-rank-icon :rank="$rank" size="md" />
                                    <div class="min-w-0">
                                        <b>{{ $rankName }}</b>
                                        <span class="sub">{{ $rank->name }} · {{ str_repeat('★', max(1, min(10, (int) ($rank->stars ?? 1)))) }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="อัตราคอม" class="num">
                                <b>{{ $fmt($rank->commission_rate) }}%</b>
                                <span class="sub">ตัวคูณโบนัส ×{{ $fmt($rank->bonus_multiplier) }}</span>
                            </td>
                            <td data-label="เงื่อนไขขั้นต่ำ">
                                <span class="whitespace-nowrap">ยอดขาย ฿{{ number_format((float) $rank->min_sales) }}</span>
                                <span class="sub">แนะนำ {{ number_format((int) $rank->min_referrals) }} คน · {{ number_format((int) $rank->min_points) }} คะแนน</span>
                            </td>
                            <td data-label="สมาชิก" class="num">{{ number_format((int) $rank->users_count) }} คน</td>
                            <td data-label="สถานะ">
                                <x-royal.status :tone="$rank->is_active ? 'success' : 'neutral'" :icon="$rank->is_active ? 'fa-circle-check' : 'fa-circle-pause'" :label="$rank->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                            </td>
                            <td class="act act">
                                <div class="flex flex-wrap justify-end gap-2">
                                    <a href="{{ route('admin.ranks.settings', $rank) }}" class="tr-btn tr-btn-sm" title="เงื่อนไข รางวัล และสิทธิพิเศษของยศนี้">
                                        <i class="fas fa-list-check"></i> เงื่อนไข · รางวัล
                                        <span class="tr-count">{{ (int) $rank->requirements_count }} · {{ (int) $rank->bonuses_count }}</span>
                                    </a>
                                    @component('admin.users._row-menu')
                                        <a href="{{ route('admin.ranks.edit', $rank) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-pen"></i> แก้ไข</a>
                                        @if((int) $rank->users_count === 0)
                                        <form method="POST" action="{{ route('admin.ranks.destroy', $rank) }}"
                                              x-data="{ busy: false }" @pageshow.window="busy = false"
                                              data-confirm="{{ 'ลบยศ '.$rankName.' ? ลบแล้วเงื่อนไขและรางวัลของยศนี้จะหายไปด้วย' }}" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
                                        </form>
                                    @endif
                                    @endcomponent
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="full">
                                <x-royal.empty icon="fa-medal" title="ยังไม่มียศในระบบ">
                                    <a class="tr-btn tr-btn-primary" href="{{ route('admin.ranks.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> สร้างยศแรก</a>
                                </x-royal.empty>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($ranks->isNotEmpty())
            <p class="tr-hint m-0 p-4">ยศที่ยังมีสมาชิกถืออยู่ลบไม่ได้ — ปิดใช้งานแทนได้ที่ปุ่มแก้ไข</p>
        @endif
    </section>
</div>
@endsection
