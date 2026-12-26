{{--
    รายละเอียดสมาชิก (แอดมิน) — MlmMemberController::show · ธีม admin-royal (tr-*)

    เห็นทั้งสองผังในหน้าเดียว (บอสสั่ง 2026-12-17 ให้แยกสองผังชัดเจน):
      ผังผู้บริโภค (PV · สีเขียว)  — ผู้แนะนำ · ทีม 5 ชั้น · รักษายอด · คอม PV (ตาราง mlm_commissions)
      ผังผู้บริหาร (GP · ม่วง/มงกุฎ) — ระดับสมาชิก + ฟอร์มเลื่อนระดับ/ย้ายแม่ · ทีมนักธุรกิจ 20 ชั้น · ค่าบริหารสายงาน (gp_split_payouts)
      ตำแหน่งที่แอดมินแต่งตั้ง (CEO / คีย์แมน) — ป้าย + ยอดที่ได้รับ · ตั้งที่หน้าแบ่งค่า GP

    (2026-12-18) เอาออก: ชื่อแผน (ใช้แผนเดียวทั้งระบบ) · ป้ายภาษาอังกฤษ · การ์ด "รายได้รวม" ที่ไม่บอกที่มา
                 · Binary แสดงเฉพาะเมื่อเปิด binary_enabled (แก้คอลัมน์ carried_left_pv/right ให้ตรงฐานข้อมูล)

    ตัวแปร: $member, $retentionStatus, $binaryEnabled, $consumerLevels, $consumerTeamTotal, $directStats, $directReferrals,
            $pvCommission, $managementParent, $managementChildrenCount, $management, $suggestedParent, $root, $appointed,
            $gpByRole, $gpIncome, $maxLevels
--}}
@extends('layouts.admin-royal')

@section('title', 'สมาชิก · '.($member->user?->name ?? $member->member_code))

@push('styles')
<style>
.gqr > div { width:148px; height:148px; padding:8px; border:1px solid var(--tr-border); border-radius:10px; background:#fff; }
.gqr svg { display:block; width:100%; height:100%; }
</style>
@endpush

@php
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $thDate = fn ($d, string $fmt = 'j M Y') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));

    $name = $member->user?->name ?? 'ไม่พบบัญชีผู้ใช้';
    $isBiz = $member->isBusiness();
    $isRoot = $root && (int) $root->id === (int) $member->id;

    $statusMeta = [
        'active' => ['ใช้งาน', 'ok'],
        'inactive' => ['ไม่ใช้งาน', 'off'],
        'suspended' => ['ระงับ', 'bad'],
    ];
    [$statusTh, $statusTone] = $statusMeta[$member->status] ?? [$member->status, 'off'];

    $commissionStatus = [
        'pending' => ['รออนุมัติ', 'warn'],
        'approved' => ['อนุมัติแล้ว', 'ok'],
        'paid' => ['จ่ายแล้ว', 'ok'],
        'rejected' => ['ปฏิเสธ', 'bad'],
        'cancelled' => ['ยกเลิก', 'off'],
        'clawback' => ['หักคืน', 'bad'],
    ];
    $pvTypeTh = [
        'purchase' => 'ซื้อสินค้า',
        'adjustment' => 'ปรับยอด',
        'refund' => 'คืนเงิน',
        'reversal' => 'หักคืน',
        'clawback' => 'หักคืน',
        'bonus' => 'โบนัส',
    ];
    $commissionTypeTh = \App\Services\MlmAdminOverviewService::COMMISSION_TYPE_LABELS;

    // รักษายอด PV
    $ret = $retentionStatus;
    [$retTh, $retTone] = match ($ret['status'] ?? null) {
        'active' => ['รักษายอดแล้ว', 'ok'],
        'grace_period' => ['ช่วงผ่อนผัน', 'warn'],
        default => ['ยังไม่ถึงเกณฑ์', 'bad'],
    };
    $retPct = max(0, min(100, (float) ($ret['pv_percentage'] ?? 0)));

    // ผังผู้บริหาร — ชั้นที่มีคน
    $mgLevels = collect($management['levels'] ?? [])->filter(fn ($n) => $n > 0);
    $mgPay = $management['payouts'] ?? ['this_month' => 0, 'all_time' => 0, 'latest' => []];

    // ฟอร์มระดับสมาชิก (ค่าเดิมหลัง validate ไม่ผ่าน)
    $formType = old('member_type', $isBiz ? 'business' : 'consumer');
    // MessageBag ไม่มี only() — รวมข้อความของ 3 ช่องเอง
    $mgErrors = collect(['member_type', 'management_parent_code', 'management_top'])
        ->flatMap(fn ($key) => $errors->get($key))
        ->all();

    $mgPageUrl = route('admin.mlm.genealogy.management', ['member' => $member->id]);
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">

    {{-- หัวข้อ --}}
    <x-royal.page-header title="รายละเอียดสมาชิก" icon="fa-user" class="!mb-0" :back="route('admin.mlm.members.index')">
        <a href="{{ route('admin.mlm.members.genealogy', $member) }}" class="tr-btn"><i class="fas fa-leaf" aria-hidden="true"></i> ผังผู้บริโภคของคนนี้</a>
        @if($isBiz)
            <a href="{{ $mgPageUrl }}" class="tr-btn"><i class="fas fa-crown" aria-hidden="true"></i> ผังผู้บริหารของคนนี้</a>
            {{-- พีระมิด 20 ชั้น หน้าตาเดียวกับหน้าสมาชิก (MlmManagementTreeController) --}}
            <a href="{{ route('admin.mlm.reports.management', ['member' => $member->id]) }}" class="tr-btn"><i class="fas fa-layer-group" aria-hidden="true"></i> ดูแบบพีระมิด</a>
        @endif
    </x-royal.page-header>


    {{-- โปรไฟล์ --}}
    <section class="tr-card tr-card-body flex flex-wrap items-center gap-4" aria-label="ข้อมูลสมาชิก">
        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl {{ $isBiz ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]' }}" aria-hidden="true">{{ $initial($name) }}</span>
        <div class="flex-1 min-w-[220px]">
            <h2 class="text-xl font-bold break-words">{{ $name }}</h2>
            <div class="text-xs text-tr-muted mt-1 break-words">
                {{ $member->user?->email ?? '-' }}@if($member->user?->phone) · {{ $member->user->phone }}@endif
            </div>
            <div class="flex flex-wrap gap-2 mt-2.5">
                @if($isBiz)
                    <span class="tr-pill is-info"><i class="fas fa-crown"></i> นักธุรกิจ</span>
                @else
                    <span class="tr-pill is-success"><i class="fas fa-leaf"></i> ผู้บริโภค</span>
                @endif
                @if($appointed['ceo'])
                    <span class="tr-pill is-info"><i class="fas fa-star"></i> CEO</span>
                @endif
                @if($appointed['keyman'])
                    <span class="tr-pill is-info"><i class="fas fa-user-tie"></i> คีย์แมน / ผู้จัดการเขต</span>
                @endif
                @if($isRoot)
                    <span class="tr-pill is-warning"><i class="fas fa-house"></i> รากกลางผังผู้บริหาร</span>
                @endif
                <span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$statusTone] ?? '' }}"><i class="fas fa-circle"></i> {{ $statusTh }}</span>
                @if($member->is_qualified)
                    <span class="tr-pill is-success"><i class="fas fa-circle-check"></i> ผ่านเกณฑ์รับคอม</span>
                @endif
            </div>
        </div>
        <div class="text-right [&>b]:block [&>b]:text-2xl [&>small]:text-xs [&>small]:text-tr-muted">
            <small>รหัสสมาชิก</small>
            <b>{{ $member->member_code ?: '-' }}</b>
            <small><i class="fas fa-calendar"></i> เข้าร่วม {{ $thDate($member->joined_at ?? $member->created_at) }}</small>
        </div>
    </section>

    {{-- ลิงก์ชวน — แอดมินคัดลอก/ส่ง LINE/บันทึก QR แทนสมาชิกได้ (เจ้าของสั่ง 2026-12-18)
         ลิงก์ชุดเดียวกับหน้า "ลิงก์แนะนำ" ของสมาชิก (ReferralShareService::linkFor) · QR วาดในเซิร์ฟเวอร์ --}}
    @if($inviteUrl)
        @php
            $inviteText = "มาร่วมเป็นส่วนหนึ่งกับเรา!\n".$inviteUrl;
        @endphp
        <section class="tr-card tr-card-body mb-4" aria-labelledby="mm-inv-h"
                 x-data="mldInviteLink(@js($inviteUrl), @js($inviteText), @js($member->member_code))">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="mm-inv-h"><i class="fas fa-link"></i> ลิงก์ชวนของสมาชิกคนนี้</span>
                <small>คนที่สมัครผ่านลิงก์นี้จะอยู่ใต้ {{ $name }} อัตโนมัติ</small>
            </div>
            <div class="flex flex-wrap gap-4 items-start">
                @if($inviteQrSvg)
                    {{-- เทสต์จับ <div class="mld-invite__qr"…><svg จึงจัดขนาดจากกล่องแม่ --}}
                    <div class="flex-none mx-auto sm:mx-0 gqr">
                    <div class="mld-invite__qr" x-ref="qr" role="img" aria-label="QR Code ลิงก์ชวนของ {{ $name }}">{!! $inviteQrSvg !!}</div>
                    </div>
                @endif
                <div class="flex-1 basis-[280px] min-w-0">
                    <label class="tr-label" for="mm-inv-url">ลิงก์สมัคร</label>
                    <div class="flex flex-col sm:flex-row gap-2 mt-1.5">
                        <input id="mm-inv-url" class="tr-input flex-1 min-w-0 font-mono text-xs" type="text" readonly value="{{ $inviteUrl }}" @focus="$event.target.select()">
                        <button type="button" class="tr-btn tr-btn-primary" @click="copy(url, 'link')">
                            <i class="fas" :class="done === 'link' ? 'fa-check' : 'fa-copy'"></i>
                            <span x-text="done === 'link' ? 'คัดลอกแล้ว' : 'คัดลอกลิงก์'">คัดลอกลิงก์</span>
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-2 mt-3">
                        <button type="button" class="tr-btn" @click="copy(text, 'text')">
                            <i class="fas" :class="done === 'text' ? 'fa-check' : 'fa-comment-dots'"></i>
                            <span x-text="done === 'text' ? 'คัดลอกแล้ว' : 'คัดลอกข้อความชวน'">คัดลอกข้อความชวน</span>
                        </button>
                        <button type="button" class="tr-btn" @click="copy(code, 'code')">
                            <i class="fas" :class="done === 'code' ? 'fa-check' : 'fa-hashtag'"></i>
                            <span x-text="done === 'code' ? 'คัดลอกแล้ว' : 'คัดลอกรหัส'">คัดลอกรหัส</span>
                        </button>
                        <a class="tr-btn" href="https://line.me/R/msg/text/?{{ rawurlencode($inviteText) }}" target="_blank" rel="noopener">
                            <i class="fab fa-line"></i> ส่งทาง LINE
                        </a>
                        @if($inviteQrSvg)
                            <button type="button" class="tr-btn" @click="saveQr()">
                                <i class="fas fa-download"></i> บันทึกรูป QR
                            </button>
                        @endif
                    </div>
                    <p class="tr-help mt-3" x-show="err" x-cloak x-text="err" role="alert"></p>
                    <p class="tr-help mt-3">
                        <i class="fas fa-circle-info"></i>
                        จะลองเปิดลิงก์เอง ให้ใช้หน้าต่างไม่ระบุตัวตน — เครื่องที่ล็อกอินอยู่ระบบจะพาไปแดชบอร์ดแทนหน้าสมัคร
                        @unless($isBiz)
                            <br><i class="fas fa-leaf"></i> คนนี้เป็นผู้บริโภค — คนที่สมัครผ่านลิงก์จะต่อในผังผู้บริโภคเท่านั้น ถ้าจะให้ต่อผังผู้บริหารด้วย ให้เลื่อนเป็นนักธุรกิจก่อน
                        @endunless
                    </p>
                </div>
            </div>
        </section>
    @endif

    {{-- ตัวเลขหลัก — แยกแหล่งเงินชัดเจน (คอม PV ≠ ค่าบริหารสายงาน GP) --}}
    <x-royal.stats :items="[
        ['label' => 'PV สะสม', 'value' => number_format((float) $member->total_pv, 2), 'icon' => 'fa-gem', 'note' => 'เดือนนี้ '.number_format((float) ($ret['monthly_pv'] ?? 0), 2).' PV'],
        ['label' => 'คอม PV สะสม (จ่ายแล้ว)', 'value' => $baht($pvCommission['paid']), 'icon' => 'fa-coins', 'note' => 'รอจ่าย '.$baht($pvCommission['waiting'])],
        ['label' => 'ค่าบริหารสายงาน', 'value' => $baht($mgPay['all_time'] ?? 0), 'icon' => 'fa-crown', 'note' => 'เดือนนี้ '.$baht($mgPay['this_month'] ?? 0).' · ส่วนแบ่งทุกบทบาท '.$baht($gpIncome)],
        ['label' => 'ทีมผู้บริโภค 5 ชั้น', 'value' => $num($consumerTeamTotal), 'icon' => 'fa-users', 'note' => 'แนะนำตรง '.$num($directReferrals).' คน'],
        ['label' => 'ทีมนักธุรกิจ '.$maxLevels.' ชั้น', 'value' => $num($management['total_downline'] ?? 0), 'icon' => 'fa-sitemap', 'note' => $isBiz ? 'ลูกตรง '.$num($managementChildrenCount).' คน' : 'ยังไม่อยู่ในผังผู้บริหาร'],
    ]" />

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        {{-- ===== ผังผู้บริโภค (PV) ===== --}}
        <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="mm-pv-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="mm-pv-h"><i class="fas fa-leaf"></i> ผังผู้บริโภค (PV)</span>
                <small>คอมจากคะแนน PV ของสินค้า · 5 ชั้น</small>
            </div>
            <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                <li>
                    <span>ผู้แนะนำในผัง</span>
                    <span class="amt">
                        @if($member->unilevelSponsor)
                            <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $member->unilevelSponsor) }}">{{ $member->unilevelSponsor->user?->name ?? '-' }}</a>
                            <small>{{ $member->unilevelSponsor->member_code }}</small>
                        @else
                            ไม่มี (บนสุดของผัง)
                        @endif
                    </span>
                </li>
                @if($member->originalSponsor && (int) $member->original_sponsor_id !== (int) $member->unilevel_sponsor_id)
                    <li>
                        <span>ผู้แนะนำตัวจริง <small class="text-tr-muted">(รหัสที่ใช้สมัคร)</small></span>
                        <span class="amt">
                            <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $member->originalSponsor) }}">{{ $member->originalSponsor->user?->name ?? '-' }}</a>
                            <small>{{ $member->originalSponsor->member_code }}</small>
                        </span>
                    </li>
                @endif
                <li><span>ชั้นในผังผู้บริโภค</span><span class="amt">ชั้น {{ $num($member->unilevel_level) }}</span></li>
                <li>
                    <span>แนะนำตรง <small class="text-tr-muted">(สมัครด้วยรหัสนี้)</small></span>
                    <span class="amt">{{ $num($directReferrals) }} คน</span>
                </li>
                <li>
                    <span>ลูกในผังชั้น 1 <small class="text-tr-muted">(รวมคนที่ล้นมาวาง)</small></span>
                    <span class="amt">{{ $num($directStats['total']) }} คน<small>ใช้งาน {{ $num($directStats['active']) }} · เดือนนี้ +{{ $num($directStats['this_month']) }}</small></span>
                </li>
            </ul>
            <p class="text-xs font-bold text-tr-muted">จำนวนคนในทีมแต่ละชั้น</p>
            <div class="flex flex-wrap gap-2 mt-2.5">
                @foreach(range(1, \App\Services\ConsumerTreeReadService::MAX_LEVELS) as $lv)
                    <span class="tr-pill {{ ($consumerLevels[$lv] ?? 0) > 0 ? 'is-success' : '' }}">ชั้น {{ $lv }} · {{ $num($consumerLevels[$lv] ?? 0) }}</span>
                @endforeach
            </div>
        </section>

        {{-- ===== ผังผู้บริหาร (GP) + ตั้งระดับสมาชิก ===== --}}
        <section class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill" aria-labelledby="mm-mg-h"
                 x-data="mldMemberType(@js($formType), @js($isBiz), {{ (int) $managementChildrenCount }})" @pageshow.window="busy = false">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="mm-mg-h"><i class="fas fa-crown"></i> ผังผู้บริหาร (GP)</span>
                <small>ค่าบริหารสายงานจาก GP ค่าเที่ยว และค่าหิ้ว · {{ $maxLevels }} ชั้น · เฉพาะนักธุรกิจ</small>
            </div>

            @if($isBiz)
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    <li><span>เป็นนักธุรกิจตั้งแต่</span><span class="amt">{{ $thDate($member->business_since, 'j M Y H:i') }}</span></li>
                    <li>
                        <span>แม่ในผังผู้บริหาร</span>
                        <span class="amt">
                            @if($managementParent)
                                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.show', $managementParent) }}">{{ $managementParent->user?->name ?? '-' }}</a>
                                <small>{{ $managementParent->member_code }}</small>
                            @else
                                ไม่มี (บนสุดของผัง)
                            @endif
                        </span>
                    </li>
                    <li><span>ลูกตรงที่เป็นนักธุรกิจ</span><span class="amt">{{ $num($managementChildrenCount) }} คน</span></li>
                </ul>
                @if($mgLevels->isNotEmpty())
                    <p class="text-xs font-bold text-tr-muted">นักธุรกิจในสายล่างแต่ละชั้น</p>
                    <div class="flex flex-wrap gap-2 mt-2.5">
                        @foreach($mgLevels as $lv => $n)
                            <span class="tr-pill is-info">ชั้น {{ $lv }} · {{ $num($n) }}</span>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-tr-muted">ยังไม่มีนักธุรกิจในสายล่าง</p>
                @endif
            @else
                <p class="text-xs text-tr-muted">
                    ตอนนี้เป็น <b>ผู้บริโภค</b> — อยู่ในผังผู้บริโภคเท่านั้น ยังไม่ได้รับค่าบริหารสายงาน
                    @if($suggestedParent)
                        · ถ้าเลื่อนเป็นนักธุรกิจโดยเว้นรหัสว่าง ระบบจะต่อใต้ <b>{{ $suggestedParent->user?->name ?? '-' }}</b> ({{ $suggestedParent->member_code }}) ซึ่งเป็นนักธุรกิจคนแรกบนสายผู้แนะนำ
                        @if($suggestedParent->status !== 'active')
                            <br><span class="tr-pill is-warning"><i class="fas fa-triangle-exclamation"></i> คนนี้สถานะ{{ $suggestedParent->status === 'suspended' ? 'ถูกระงับ' : 'ไม่ได้ใช้งาน' }}</span>
                            ค่าบริหารชั้น 1 ของสมาชิกนี้จะเข้ากระเป๋ากลางจนกว่าจะกลับมาใช้งาน — ถ้าไม่ต้องการ ให้กรอกรหัสนักธุรกิจคนอื่น หรือเลือกไว้บนสุด
                        @endif
                    @elseif($root)
                        · ถ้าเลื่อนเป็นนักธุรกิจโดยเว้นรหัสว่าง ระบบจะต่อใต้รากกลาง <b>{{ $root->user?->name ?? '-' }}</b> ({{ $root->member_code }})
                    @else
                        · ยังไม่ได้ตั้งรากกลางผังผู้บริหาร — เว้นรหัสว่างจะอยู่บนสุดของผัง
                    @endif
                </p>
            @endif

            <div class="tr-divider mt-3"></div>

            {{-- ฟอร์มระดับสมาชิก → MlmMemberController::updateManagement → ManagementTreeService::setType --}}
            <h3 class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted mt-3"><span><i class="fas fa-user-gear"></i> ตั้งระดับสมาชิก</span></h3>

            @if(count($mgErrors))
                <div class="tr-alert is-danger" role="alert">
                    <i class="fas fa-circle-xmark"></i>
                    <ul>@foreach($mgErrors as $message)<li>{{ $message }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.mlm.members.management', $member) }}" @submit="confirmSubmit($event)">
                @csrf
                <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]" role="radiogroup" aria-label="ระดับสมาชิก">
                    <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                        <input type="radio" name="member_type" value="consumer" x-model="type">
                        <span><b><i class="fas fa-leaf text-tr-muted"></i> ผู้บริโภค</b><small>อยู่ผังผู้บริโภค (PV) อย่างเดียว · ได้คอมจาก PV</small></span>
                    </label>
                    <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                        <input type="radio" name="member_type" value="business" x-model="type">
                        <span><b><i class="fas fa-crown text-tr-muted"></i> นักธุรกิจ</b><small>อยู่ทั้งสองผัง · ได้ค่าบริหารสายงานจาก GP ค่าเที่ยว และค่าหิ้วเพิ่ม</small></span>
                    </label>
                </div>

                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3" x-show="type === 'business'" x-cloak>
                    <div class="flex flex-col gap-1.5 min-w-0">
                        <label for="mm-parent" class="tr-label">{{ $isBiz ? 'ย้ายไปอยู่ใต้รหัสสมาชิก' : 'ต่อใต้รหัสสมาชิก (ไม่บังคับ)' }}</label>
                        {{-- ติ๊ก "บนสุด" = ปิดช่องนี้ (ไม่ส่งรหัส) — กันรหัสค้างแล้วถูกวางใต้รหัสนั้นแทนบนสุด --}}
                        <input id="mm-parent" type="text" name="management_parent_code" maxlength="64" class="tr-input"
                               x-model="code" :disabled="top" autocomplete="off"
                               placeholder="{{ $isBiz ? 'เว้นว่าง = คงแม่เดิม' : 'เว้นว่าง = ระบบหาให้ตามสายผู้แนะนำ' }}">
                        <span class="tr-help">ใช้รหัสสมาชิก / รหัสแนะนำของ <b>นักธุรกิจที่ใช้งานอยู่</b> เท่านั้น และต้องไม่ใช่คนที่อยู่ใต้สมาชิกนี้</span>
                    </div>
                    <div class="flex flex-col gap-1.5 min-w-0">
                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
                            <input type="hidden" name="management_top" value="0">
                            <input type="checkbox" name="management_top" value="1" x-model="top">
                            ไว้บนสุดของผัง (ไม่มีแม่)
                        </label>
                        <span class="tr-help">ใช้กับผู้นำสายใหญ่ที่ไม่ต้องการให้อยู่ใต้ใคร</span>
                    </div>
                </div>

                <p class="tr-help mt-3" x-show="type === 'consumer' && wasBiz" x-cloak>
                    <i class="fas fa-triangle-exclamation"></i>
                    เปลี่ยนเป็นผู้บริโภค → ลูกทีมนักธุรกิจ {{ $num($managementChildrenCount) }} คนย้ายไปอยู่ใต้แม่ของคนนี้ (ผังไม่ขาด) และคนนี้หยุดรับค่าบริหารสายงาน · ผังผู้บริโภค (PV) ไม่เปลี่ยน
                </p>

                <div class="flex flex-wrap gap-2 mt-3">
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                        <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกระดับสมาชิก'">บันทึกระดับสมาชิก</span>
                    </button>
                    <span class="tr-help" x-show="note" x-text="note" role="status"></span>
                </div>
            </form>
        </section>
    </div>

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        {{-- ===== ตำแหน่งที่แอดมินแต่งตั้ง (CEO / คีย์แมน) ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="mm-ap-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="mm-ap-h"><i class="fas fa-user-tie"></i> ตำแหน่งที่แอดมินแต่งตั้ง</span>
                <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.pricing.gp-split') }}"><i class="fas fa-pen"></i> ตั้ง / ถอด CEO · คีย์แมน</a>
            </div>
            <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                <li>
                    <span><i class="fas fa-star text-tr-muted"></i> CEO</span>
                    <span class="amt">
                        {{ $appointed['ceo'] ? 'ใช่' : 'ไม่ใช่' }}
                        @if(($gpByRole['ceo'] ?? 0) > 0)<small>ได้รับรวม {{ $baht($gpByRole['ceo']) }}</small>@endif
                    </span>
                </li>
                <li>
                    <span><i class="fas fa-user-tie text-tr-muted"></i> คีย์แมน / ผู้จัดการเขต</span>
                    <span class="amt">
                        {{ $appointed['keyman'] ? 'ใช่' : 'ไม่ใช่' }}
                        @if(($gpByRole['keyman'] ?? 0) > 0)<small>ได้รับรวม {{ $baht($gpByRole['keyman']) }}</small>@endif
                    </span>
                </li>
            </ul>
            <p class="text-xs text-tr-muted mt-3">CEO และคีย์แมนเป็นโบนัสแยกจากผัง ไม่ใช่ตำแหน่งในผัง · คีย์แมนได้เฉพาะออเดอร์ของร้านในเขตที่ดูแล · ยอดเป็นยอดที่จ่ายแล้วจากการแบ่งค่า GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว</p>
        </section>

        {{-- ===== รักษายอด PV ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="mm-ret-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                <span id="mm-ret-h"><i class="fas fa-heart-pulse"></i> รักษายอด PV</span>
                <small>{{ now()->locale('th')->translatedFormat('F Y') }}</small>
            </div>
            @if(! ($ret['retention_enabled'] ?? false))
                <p class="text-center text-tr-muted py-4 px-2">ระบบรักษายอดปิดอยู่ — สมาชิกที่สถานะใช้งานได้รับคอม PV ทุกคน</p>
            @else
                <div class="flex flex-wrap gap-2 mt-2.5"><span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$retTone] ?? '' }}"><i class="fas fa-circle"></i> {{ $retTh }}</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                    <li><span>PV เดือนนี้ / เป้า</span><span class="amt">{{ number_format((float) $ret['monthly_pv'], 1) }} / {{ number_format((float) $ret['required_pv'], 0) }}</span></li>
                    <li><span>ขาดอีก</span><span class="amt">{{ ($ret['remaining_pv'] ?? 0) > 0 ? number_format((float) $ret['remaining_pv'], 1).' PV' : 'ครบแล้ว' }}</span></li>
                    <li><span>ซื้อล่าสุด</span><span class="amt">{{ ($ret['days_since_last_purchase'] ?? null) !== null ? $num($ret['days_since_last_purchase']).' วันที่แล้ว' : 'ยังไม่เคยซื้อ' }}</span></li>
                </ul>
                <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)] mt-3 {{ $retPct >= 100 ? '' : ($retPct >= 50 ? 'is-warn' : 'is-bad') }}" role="progressbar"
                     aria-valuenow="{{ round($retPct) }}" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้า PV">
                    <span style="--p: {{ $retPct }}%"></span>{{-- ความกว้างจริงต้องส่งผ่านตัวแปร CSS --}}
                </div>
                @if($ret['in_grace_period'] ?? false)
                    <p class="tr-help mt-3"><i class="fas fa-triangle-exclamation"></i> อยู่ในช่วงผ่อนผัน — ยังรับคอมได้อีก {{ $num(max(0, ($ret['grace_days'] ?? 0) - ($ret['days_since_last_purchase'] ?? 0))) }} วัน</p>
                @endif
            @endif
        </section>
    </div>

    {{-- ===== Binary (เฉพาะเมื่อเปิดใช้) ===== --}}
    @if($binaryEnabled)
        <section class="tr-card tr-card-body" aria-labelledby="mm-bin-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="mm-bin-h"><i class="fas fa-code-branch"></i> ผัง Binary</span><small>เปิดใช้อยู่ในตั้งค่าสายงาน</small></div>
            <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                <li>
                    <span>แม่ในผัง Binary</span>
                    <span class="amt">
                        @if($member->binaryParent)
                            {{ $member->binaryParent->user?->name ?? '-' }} <small>{{ $member->binaryParent->member_code }} · ขา{{ $member->binary_position === 'left' ? 'ซ้าย' : 'ขวา' }}</small>
                        @else
                            ไม่มี (บนสุดของผัง)
                        @endif
                    </span>
                </li>
                <li><span>PV ขาซ้าย</span><span class="amt">{{ number_format((float) $member->left_leg_pv, 2) }}<small>{{ $num($member->left_leg_members) }} คน</small></span></li>
                <li><span>PV ขาขวา</span><span class="amt">{{ number_format((float) $member->right_leg_pv, 2) }}<small>{{ $num($member->right_leg_members) }} คน</small></span></li>
                @if((float) $member->carried_left_pv > 0 || (float) $member->carried_right_pv > 0)
                    <li><span>PV ยกยอด ซ้าย / ขวา</span><span class="amt">{{ number_format((float) $member->carried_left_pv, 2) }} / {{ number_format((float) $member->carried_right_pv, 2) }}</span></li>
                @endif
            </ul>
        </section>
    @endif

    {{-- ===== คอม PV ล่าสุด ===== --}}
    <section class="tr-card tr-card-body" aria-labelledby="mm-cm-h">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
            <span id="mm-cm-h"><i class="fas fa-money-bill-wave"></i> คอม PV ล่าสุด</span>
            <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.commissions.index', ['member_id' => $member->id]) }}">ดูทั้งหมด <i class="fas fa-arrow-right"></i></a>
        </div>
        <div class="tr-table-wrap">
            <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                <thead><tr><th>วันที่</th><th>ประเภท</th><th>จาก</th><th class="r">จำนวน</th><th>สถานะ</th></tr></thead>
                <tbody>
                    @forelse($member->commissions as $c)
                        @php [$cTh, $cTone] = $commissionStatus[$c->status] ?? [$c->status, 'off']; @endphp
                        <tr>
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $thDate($c->created_at, 'j M y H:i') }}</td>
                            <td data-label="ประเภท">{{ $commissionTypeTh[$c->type] ?? $c->type }}@if($c->level)<small>ชั้น {{ $c->level }}</small>@endif</td>
                            <td data-label="จาก">{{ $c->fromMember?->user?->name ?? '-' }}</td>
                            <td data-label="จำนวน" class="r">{{ $baht($c->commission_amount) }}</td>
                            <td data-label="สถานะ"><span class="tr-pill {{ ['ok' => 'is-success', 'pv' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'mg' => 'is-info', 'km' => 'is-info', 'ceo' => 'is-info'][$cTone] ?? '' }}">{{ $cTh }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><p class="text-center text-tr-muted py-4 px-2">ยังไม่มีคอม PV</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        {{-- ===== ค่าบริหารสายงานล่าสุด (GP) ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="mm-gp-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="mm-gp-h"><i class="fas fa-crown"></i> ค่าบริหารสายงานล่าสุด</span><small>จากค่า GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว</small></div>
            <div class="tr-table-wrap">
                <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                    <thead><tr><th>วันที่</th><th>ออเดอร์</th><th>ชั้น</th><th class="r">จำนวน</th></tr></thead>
                    <tbody>
                        @forelse($mgPay['latest'] ?? [] as $p)
                            <tr>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $thDate($p['created_at'], 'j M y H:i') }}</td>
                                <td data-label="ออเดอร์">#{{ $p['order_number'] ?? $p['order_id'] }}<small>{{ $p['source_label'] }}</small></td>
                                <td data-label="ชั้น">ชั้น {{ $p['level'] }}</td>
                                <td data-label="จำนวน" class="r">{{ $baht($p['amount']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><p class="text-center text-tr-muted py-4 px-2">{{ $isBiz ? 'ยังไม่มีค่าบริหารสายงาน' : 'ผู้บริโภคไม่ได้รับค่าบริหารสายงาน' }}</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- ===== ธุรกรรม PV ล่าสุด ===== --}}
        <section class="tr-card tr-card-body" aria-labelledby="mm-pvt-h">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="mm-pvt-h"><i class="fas fa-right-left"></i> ธุรกรรม PV ล่าสุด</span></div>
            <div class="tr-table-wrap">
                <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                    <thead><tr><th>วันที่</th><th>ประเภท</th><th class="r">PV</th><th class="r">ยอดขาย</th></tr></thead>
                    <tbody>
                        @forelse($member->pvTransactions as $t)
                            <tr>
                                <td data-label="วันที่" class="whitespace-nowrap">{{ $thDate($t->created_at, 'j M y H:i') }}</td>
                                <td data-label="ประเภท">{{ $pvTypeTh[$t->transaction_type] ?? $t->transaction_type }}@if($t->description)<small>{{ \Illuminate\Support\Str::limit($t->description, 60) }}</small>@endif</td>
                                <td data-label="PV" class="r">{{ number_format((float) $t->pv_amount, 2) }}</td>
                                <td data-label="ยอดขาย" class="r">{{ $baht($t->sales_amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><p class="text-center text-tr-muted py-4 px-2">ยังไม่มีธุรกรรม PV</p></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection

@push('scripts')
<script>
/**
 * ฟอร์มระดับสมาชิก — ยืนยันก่อนส่งตามสิ่งที่จะเกิดจริง · กันกดซ้ำ · ไม่ส่งถ้าไม่มีอะไรเปลี่ยน
 * (ค่ารหัส/บนสุดไม่ดึงจาก old() — ส่งไม่ผ่านแล้วให้กรอกใหม่ ไม่ให้ส่งค่าเดิมซ้ำโดยไม่ตั้งใจ)
 */
/**
 * ลิงก์ชวน — คัดลอก (มีทางสำรองเมื่อไม่มี clipboard API เช่นหน้า http) · บันทึก QR เป็น PNG จาก SVG ในหน้า
 */
function mldInviteLink(url, text, code) {
    return {
        url, text, code, done: '', err: '', timer: null,
        async copy(value, key) {
            this.err = '';
            // ลอง clipboard API ก่อน · ถูกปฏิเสธ (ไม่มีสิทธิ์ / เบราว์เซอร์ในแอป) → ใช้ execCommand สำรอง
            let ok = false;
            if (navigator.clipboard && window.isSecureContext) {
                try { await navigator.clipboard.writeText(value); ok = true; } catch (e) { ok = false; }
            }
            if (! ok) {
                const ta = document.createElement('textarea');
                ta.value = value; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
                document.body.appendChild(ta); ta.select();
                try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                ta.remove();
            }
            if (! ok) {
                this.err = 'คัดลอกไม่สำเร็จ — กดค้างที่ช่องลิงก์แล้วเลือกคัดลอกแทน';
                return;
            }
            this.done = key;
            clearTimeout(this.timer);
            this.timer = setTimeout(() => { this.done = ''; }, 1800);
        },
        saveQr() {
            this.err = '';
            const svg = this.$refs.qr && this.$refs.qr.querySelector('svg');
            if (! svg) { this.err = 'ไม่พบรูป QR'; return; }
            const size = 720, pad = 48;
            const img = new Image();
            img.onload = () => {
                const c = document.createElement('canvas');
                c.width = size; c.height = size;
                const g = c.getContext('2d');
                g.fillStyle = '#ffffff'; g.fillRect(0, 0, size, size);
                g.drawImage(img, pad, pad, size - pad * 2, size - pad * 2);
                const a = document.createElement('a');
                a.download = 'invite-qr-' + this.code + '.png';
                a.href = c.toDataURL('image/png');
                a.click();
            };
            img.onerror = () => { this.err = 'บันทึกรูป QR ไม่สำเร็จ'; };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(svg));
        },
    };
}

function mldMemberType(type, wasBiz, bizChildren) {
    return {
        type, wasBiz, bizChildren, code: '', top: false, busy: false, note: '', agreed: false,
        confirmSubmit(e) {
            if (this.agreed) { this.agreed = false; this.busy = true; return; }
            this.note = '';
            if (this.busy) { e.preventDefault(); return; }
            // ติ๊กบนสุดแล้ว รหัสที่ค้างในช่องไม่ถูกส่ง (ช่องถูกปิด) — ข้อความยืนยันต้องไม่พูดถึงรหัสนั้น
            const code = this.top ? '' : (this.code || '').trim();
            let msg = '';
            if (this.type === 'consumer') {
                if (! this.wasBiz) { e.preventDefault(); this.note = 'สมาชิกนี้เป็นผู้บริโภคอยู่แล้ว ไม่มีอะไรเปลี่ยน'; return; }
                msg = 'เปลี่ยนเป็นผู้บริโภค?\n\nลูกทีมนักธุรกิจ ' + this.bizChildren + ' คนจะย้ายไปอยู่ใต้แม่ของคนนี้ และคนนี้จะหยุดรับค่าบริหารสายงาน';
            } else if (! this.wasBiz) {
                msg = 'เลื่อนเป็นนักธุรกิจ?\n\nต่อเข้าผังผู้บริหาร' + (this.top ? 'ไว้บนสุดของผัง' : (code ? 'ใต้รหัส ' + code : 'ตามสายผู้แนะนำ (ระบบหาให้)')) + ' และเริ่มรับค่าบริหารสายงาน';
            } else if (this.top || code) {
                msg = 'ย้ายแม่ในผังผู้บริหาร?\n\nไป' + (this.top ? 'ไว้บนสุดของผัง' : 'อยู่ใต้รหัส ' + code) + ' — ลูกทีมทั้งสายจะย้ายตามไปด้วย';
            } else {
                e.preventDefault();
                this.note = 'เป็นนักธุรกิจอยู่แล้ว — กรอกรหัสใหม่ หรือเลือก "ไว้บนสุดของผัง" ถ้าต้องการย้ายแม่';
                return;
            }
            // ถามด้วยกล่องกลางก่อน แล้วค่อยส่งฟอร์มซ้ำ
            e.preventDefault();
            const form = e.target, btn = e.submitter;
            trAsk(msg).then((yes) => { if (yes) { this.agreed = true; form.requestSubmit(btn || undefined); } });
        },
    };
}
</script>
@endpush
