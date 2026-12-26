{{--
    แดชบอร์ดสายงาน (แอดมิน) — Admin\MlmReportController::dashboard → MlmAdminOverviewService::dashboard()

    ดีไซน์ตามหน้าผังของสมาชิก (บอสเลือก 2026-12-17, docs/design/member-trees/) ในธีม V4 นวลทองคำ:
      ระดับสมาชิก (ผู้บริโภค → นักธุรกิจ · คีย์แมน / CEO ที่แอดมินแต่งตั้ง)
      การแบ่งค่า GP + ผู้รับ
      แท็บสองผังแยกกัน: ผังผู้บริโภค (PV · สีเขียว) / ผังผู้บริหาร (GP · มงกุฎม่วง) + ตัวสำรวจผังผู้บริหารทั้งระบบ

    (2026-12-18) เอาออก: ตัวกรองแผน MLM (ระบบใช้แผนเดียว) · ลิงก์ /mlm-documentation.html (ไม่มีไฟล์ = 404)
                 · การ์ด "รายได้รวม" ที่รวมเงินทุกแหล่งปนกัน · ปุ่มแผน MLM · Binary (ปิดใช้ในระบบแล้ว แสดงเฉพาะเมื่อเปิด)

    ตัวแปร: $monthStart, $config, $tiers, $appointees, $gp, $consumer, $management, $checklist, $maxLevels
--}}
@extends('layouts.admin-royal')

@section('title', 'แดชบอร์ดสายงาน')

@php
    $baht = fn ($v) => '฿'.number_format((float) $v, 2);
    $num = fn ($v) => number_format((int) $v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));
    $monthTh = $monthStart->copy()->locale('th')->translatedFormat('F Y');

    $statusTh = ['active' => 'ใช้งาน', 'inactive' => 'ไม่ใช้งาน', 'suspended' => 'ระงับ'];

    $ceo = $appointees['ceo'];
    $keymen = $appointees['keymen'];
    $roles = $gp['roles'];

    // สัดส่วนแบ่ง GP (สีเดียวกับหน้าผังผู้บริหารของสมาชิก)
    $split = [
        ['platform', 'แพลตฟอร์ม', (float) $config['platform_percent'], '#1761A0', 'fa-building-columns', 'แพลตฟอร์มเก็บ'],
        ['ceo', 'CEO', (float) $config['ceo_percent'], '#0F766E', 'fa-star',
            $ceo ? (($ceo['name'] ?? 'ไอดี #'.$ceo['id']).(! $ceo['usable'] ? ' ('.$ceo['problem'].' → กระเป๋ากลาง)' : '')) : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง'],
        ['keyman', 'คีย์แมน / ผู้จัดการเขต', (float) $config['keymen_percent'], '#6B4AA8', 'fa-user-tie',
            count($keymen) ? count($keymen).' คน · ตามเขตของร้าน' : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง'],
        ['management', 'ค่าบริหารสายงาน', (float) $config['management_percent'], '#8A6212', 'fa-crown',
            $tiers['business'] > 0 ? 'นักธุรกิจ '.$num($tiers['business']).' คน · '.$maxLevels.' ชั้น' : 'ยังไม่มีนักธุรกิจ → กระเป๋ากลาง'],
    ];

    $todo = collect($checklist)->whereIn('state', ['warn', 'bad'])->count();
    $stateIcon = ['ok' => 'fa-circle-check', 'warn' => 'fa-triangle-exclamation', 'bad' => 'fa-circle-xmark'];

    $c = $consumer;
    $mg = $management;
@endphp

@push('styles')
@endpush

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5">

    {{-- ================= หัวหน้า ================= --}}
    <x-royal.page-header title="แดชบอร์ดสายงาน" icon="fa-chart-pie" class="!mb-0" :sub="'สองผังแยกกันชัดเจน — ผังผู้บริโภค (PV) สมาชิกทุกคน รับคอมจากคะแนน PV '.(count($c['rates']) ?: 5).' ชั้น · ผังผู้บริหาร (GP) เฉพาะนักธุรกิจ รับค่าบริหารสายงานจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว '.$maxLevels.' ชั้น · CEO และคีย์แมน เป็นตำแหน่งที่แอดมินแต่งตั้ง ไม่อยู่ในผังไหน'">
        <a href="{{ route('admin.pricing.gp-split') }}" class="tr-btn tr-btn-primary"><i class="fas fa-user-tie" aria-hidden="true"></i> ตั้ง CEO · คีย์แมน · แบ่ง GP</a>
        <a href="{{ route('admin.mlm.settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าคอม PV</a>
        @component('admin.users._row-menu', ['small' => false])
            <a href="{{ route('admin.mlm.reports.export-members') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-file-csv" aria-hidden="true"></i> Export สมาชิก</a>
        <a href="{{ route('admin.mlm.reports.export-commissions') }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-file-csv" aria-hidden="true"></i> Export คอม PV</a>
        @endcomponent
    </x-royal.page-header>

    {{-- ================= ความพร้อมของระบบแบ่งเงิน ================= --}}
    <section class="tr-card tr-card-body" aria-labelledby="dash-check-h">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
            <span id="dash-check-h"><i class="fas fa-list-check"></i> ความพร้อมของระบบแบ่งเงิน</span>
            @if($todo > 0)
                <span class="tr-pill is-warning">ต้องดูอีก {{ $todo }} รายการ</span>
            @else
                <span class="tr-pill is-success">ตั้งค่าครบแล้ว</span>
            @endif
        </div>
        <ul class="list-none m-0 p-0 grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,260px),1fr))] [&>li]:flex [&>li]:gap-2 [&>li]:p-3 [&>li]:rounded-lg [&>li]:border [&>li]:border-tr-border [&>li>i]:mt-1 [&>li.is-ok>i]:text-tr-success [&>li.is-warn>i]:text-tr-warning [&>li.is-bad>i]:text-tr-danger">
            @foreach($checklist as $item)
                <li class="is-{{ $item['state'] }}">
                    <i class="fas {{ $stateIcon[$item['state']] }}" aria-hidden="true"></i>
                    <div class="flex-1 min-w-0 [&>b]:block [&>span]:block [&>span]:text-xs [&>span]:text-tr-muted">
                        <b>{{ $item['title'] }}</b>
                        <span>{{ $item['detail'] }}</span>
                    </div>
                    @if($item['route'] && $item['state'] !== 'ok')
                        <a class="flex-none self-center text-xs font-bold text-tr-link" href="{{ route($item['route']) }}">ไปตั้ง <i class="fas fa-arrow-right"></i></a>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ================= ระดับสมาชิก ================= --}}
    <section aria-labelledby="dash-tier-h">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
            <span id="dash-tier-h"><i class="fas fa-layer-group"></i> ระดับสมาชิก</span>
            <small>ผู้บริโภค → นักธุรกิจ (ประเภทสมาชิก) · คีย์แมน / CEO (แอดมินแต่งตั้ง)</small>
        </div>
        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
            <a href="{{ route('admin.mlm.members.index', ['member_type' => 'consumer']) }}" class="tr-card tr-card-body transition hover:border-tr-gold-line relative flex flex-col gap-1 [--tc:var(--tr-success-fill)]">
                <span class="w-10 h-10 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-bag-shopping"></i></span>
                <span class="text-xs font-bold text-tr-muted mt-2">ผู้บริโภค</span>
                <b class="tr-num text-2xl font-bold">{{ $num($tiers['consumer']) }}</b>
                <span class="text-xs text-tr-muted">อยู่ผังผู้บริโภค (PV) อย่างเดียว · รับคอมจาก PV</span>
            </a>
            <a href="{{ route('admin.mlm.members.index', ['member_type' => 'business']) }}" class="tr-card tr-card-body transition hover:border-tr-gold-line relative flex flex-col gap-1 [--tc:var(--tr-violet-fill)]">
                <span class="w-10 h-10 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-crown"></i></span>
                <span class="text-xs font-bold text-tr-muted mt-2">นักธุรกิจ</span>
                <b class="tr-num text-2xl font-bold">{{ $num($tiers['business']) }}</b>
                <span class="text-xs text-tr-muted">
                    อยู่ทั้งสองผัง · รับค่าบริหารสายงาน {{ $maxLevels }} ชั้น
                    @if($tiers['business_new_month'] > 0) · +{{ $num($tiers['business_new_month']) }} เดือนนี้ @endif
                </span>
            </a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tr-card tr-card-body transition hover:border-tr-gold-line relative flex flex-col gap-1 [--tc:var(--tr-violet-fill)]">
                <span class="tr-pill absolute top-3 right-3">แอดมินแต่งตั้ง</span>
                <span class="w-10 h-10 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-user-tie"></i></span>
                <span class="text-xs font-bold text-tr-muted mt-2">คีย์แมน / ผู้จัดการเขต</span>
                <b class="tr-num text-2xl font-bold">{{ $num(count($keymen)) }}</b>
                <span class="text-xs text-tr-muted">
                    @if(count($keymen))
                        ได้ {{ $pct($appointees['keymen_percent']) }} ของยอดที่นำมาแบ่ง เฉพาะในเขตที่ดูแล
                    @else
                        ยังไม่ได้ตั้ง — ส่วน {{ $pct($appointees['keymen_percent']) }} เข้ากระเป๋ากลาง
                    @endif
                </span>
            </a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tr-card tr-card-body transition hover:border-tr-gold-line relative flex flex-col gap-1 [--tc:var(--tr-info-fill)]">
                <span class="tr-pill absolute top-3 right-3">แอดมินแต่งตั้ง</span>
                <span class="w-10 h-10 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-star"></i></span>
                <span class="text-xs font-bold text-tr-muted mt-2">CEO</span>
                <b class="tr-num text-2xl font-bold is-text">{{ $ceo ? ($ceo['name'] ?? 'ไอดี #'.$ceo['id']) : 'ยังไม่ได้ตั้ง' }}</b>
                <span class="text-xs text-tr-muted">
                    @if($ceo)
                        รับ {{ $pct($appointees['ceo_percent']) }} ของยอดที่นำมาแบ่ง
                        @if(! $ceo['usable']) · <span class="text-tr-danger">{{ $ceo['problem'] }}</span> @endif
                    @else
                        ส่วน {{ $pct($appointees['ceo_percent']) }} ของยอดที่นำมาแบ่งเข้ากระเป๋ากลาง
                    @endif
                </span>
            </a>
        </div>
        <div class="flex flex-wrap gap-x-4 gap-y-2 mt-3 text-xs text-tr-muted [&_b]:text-tr-ink" aria-label="สถานะสมาชิก">
            <span><i class="inline-block w-2 h-2 rounded-full mr-1.5 align-middle bg-tr-success"></i>ใช้งาน <b>{{ $num($tiers['status']['active']) }}</b></span>
            <span><i class="inline-block w-2 h-2 rounded-full mr-1.5 align-middle bg-tr-muted"></i>ไม่ใช้งาน <b>{{ $num($tiers['status']['inactive']) }}</b></span>
            <span><i class="inline-block w-2 h-2 rounded-full mr-1.5 align-middle bg-tr-danger"></i>ระงับ <b>{{ $num($tiers['status']['suspended']) }}</b></span>
            <span>สมัครวันนี้ <b>{{ $num($tiers['new_today']) }}</b></span>
            <span>สมัครเดือนนี้ <b>{{ $num($tiers['new_month']) }}</b></span>
            <span>รวมทั้งหมด <b>{{ $num($tiers['total']) }}</b> คน</span>
        </div>
    </section>

    {{-- ================= การแบ่งค่า GP + ผู้รับ ================= --}}
    <section class="tr-card tr-card-body" aria-labelledby="dash-gp-h">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
            <span id="dash-gp-h"><i class="fas fa-chart-pie"></i> การแบ่งค่า GP และผู้รับ</span>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen"></i> แก้สัดส่วน / ตั้งผู้รับ</a>
        </div>
        <p class="text-xs text-tr-muted">
            ค่า GP ของออเดอร์ที่ส่งสำเร็จ (หลังหักแคชแบ็ก/คูปองที่แพลตฟอร์มออก) และครึ่งหนึ่งของส่วนที่หักจากค่าเที่ยวไรเดอร์กับค่าหิ้ว แบ่งตามสัดส่วนนี้ · ส่วนที่ไม่มีผู้รับเข้ากระเป๋ากลางของแพลตฟอร์ม
            @unless($gp['enabled']) · <b class="text-tr-warning">ตอนนี้ปิดการแบ่งอยู่</b> @endunless
        </p>

        <div class="flex h-8 rounded-lg overflow-hidden my-3 [&>span]:flex-[var(--w)_1_0] [&>span]:grid [&>span]:place-items-center [&>span]:text-white [&>span]:text-xs [&>span]:font-bold [&>span]:min-w-0 [&>span]:overflow-hidden" role="img" aria-label="สัดส่วนแบ่งค่า GP">
            @foreach($split as [$key, $label, $p, $color])
                @if($p > 0)
                    <span style="--w: {{ $p }}; background: {{ $color }};">{{ $pct($p) }}</span>{{-- ความกว้าง/สีมาจากค่าตั้งจริง --}}
                @endif
            @endforeach
        </div>

        <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
            <div class="tr-table-wrap">
                <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                    <thead>
                        <tr><th>ส่วนแบ่ง</th><th>ผู้รับ</th><th class="r">เดือนนี้</th><th class="r">สะสม</th></tr>
                    </thead>
                    <tbody>
                        @foreach($split as [$key, $label, $p, $color, $icon, $who])
                            <tr>
                                <td data-label="ส่วนแบ่ง"><i class="inline-block w-2 h-2 rounded-full mr-1.5 align-middle" style="background: {{ $color }}"></i><b>{{ $label }}</b> <span class="tr-num">{{ $pct($p) }}</span></td>
                                <td data-label="ผู้รับ">{{ $who }}</td>
                                <td data-label="เดือนนี้" class="r">{{ $baht($roles[$key]['month']) }}</td>
                                <td data-label="สะสม" class="r">{{ $baht($roles[$key]['all']) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td data-label="ส่วนแบ่ง"><i class="inline-block w-2 h-2 rounded-full mr-1.5 align-middle bg-tr-muted"></i><b>กระเป๋ากลาง</b><small>ส่วนที่ไม่มีผู้รับ</small></td>
                            <td data-label="ผู้รับ">ยอดคงเหลือ <b class="tr-num">{{ $baht($gp['central_balance']) }}</b></td>
                            <td data-label="เดือนนี้" class="r">{{ $baht($roles['central']['month']) }}</td>
                            <td data-label="สะสม" class="r">{{ $baht($roles['central']['all']) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col gap-2.5">
                <p class="text-xs font-bold text-tr-muted">CEO</p>
                @if($ceo)
                    <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line {{ ! $ceo['usable'] ? 'is-bad' : '' }}" style="--ac:#0F766E">
                        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]">{{ $initial($ceo['name']) }}</span>
                        <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                            <b>{{ $ceo['name'] ?? 'ไม่พบผู้ใช้' }}</b>
                            <small>ไอดี #{{ $ceo['id'] }}{{ $ceo['member_code'] ? ' · '.$ceo['member_code'] : '' }}{{ $ceo['email'] ? ' · '.$ceo['email'] : '' }}{{ $ceo['problem'] && ! $ceo['missing'] ? ' · '.$ceo['problem'] : '' }}</small>
                        </div>
                        <div class="tr-num text-right text-xs font-bold whitespace-nowrap [&>small]:block [&>small]:font-medium [&>small]:text-tr-muted">{{ $baht($ceo['received_month']) }}<small>สะสม {{ $baht($ceo['received_all']) }}</small></div>
                    </div>
                @else
                    <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้ง CEO</p>
                @endif

                <p class="text-xs font-bold text-tr-muted">คีย์แมน ({{ count($keymen) }} คน)</p>
                @forelse($keymen as $k)
                    <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line {{ ! $k['usable'] ? 'is-bad' : '' }}" style="--ac:#6B4AA8">
                        <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]">{{ $initial($k['name']) }}</span>
                        <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                            <b>{{ $k['name'] ?? 'ไม่พบผู้ใช้' }}</b>
                            <small>ไอดี #{{ $k['id'] }}{{ $k['member_code'] ? ' · '.$k['member_code'] : '' }}{{ $k['problem'] && ! $k['missing'] ? ' · '.$k['problem'] : '' }}</small>
                        </div>
                        <div class="tr-num text-right text-xs font-bold whitespace-nowrap [&>small]:block [&>small]:font-medium [&>small]:text-tr-muted">{{ $baht($k['received_month']) }}<small>สะสม {{ $baht($k['received_all']) }}</small></div>
                    </div>
                @empty
                    <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้งคีย์แมน</p>
                @endforelse
                <p class="text-xs text-tr-muted">ยอดด้านขวา = เดือนนี้ / สะสม (เฉพาะที่โอนแล้ว ไม่รวมที่ดึงคืนจากการคืนเงิน)</p>
            </div>
        </div>
    </section>

    {{-- ================= สองผัง ================= --}}
    <section x-data="mldTabs()" aria-label="ผังสายงาน">
        <div class="grid sm:grid-cols-2 gap-3" role="tablist" aria-label="สลับผัง">
            <button type="button" role="tab" class="tr-btn !justify-start !h-auto !py-3 !gap-3" :class="tab === 'pv' && 'tr-btn-primary'" :aria-selected="tab === 'pv'" @click="go('pv')">
                <i class="fas fa-bag-shopping text-xl" aria-hidden="true"></i>
                <span class="text-left">ผังผู้บริโภค (PV)<small class="block text-xs font-normal opacity-80">คอมจากคะแนน PV · สมาชิกทุกคน</small></span>
            </button>
            <button type="button" role="tab" class="tr-btn !justify-start !h-auto !py-3 !gap-3" :class="tab === 'mg' && 'tr-btn-primary'" :aria-selected="tab === 'mg'" @click="go('mg')">
                <i class="fas fa-crown text-xl" aria-hidden="true"></i>
                <span class="text-left">ผังผู้บริหาร (GP)<small class="block text-xs font-normal opacity-80">ค่าบริหารสายงาน · เฉพาะนักธุรกิจ</small></span>
            </button>
        </div>

        {{-- ---------- ผังผู้บริโภค (PV) ---------- --}}
        <div x-show="tab === 'pv'" role="tabpanel" aria-label="ผังผู้บริโภค (PV)">
            <p class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold" role="note">
                <i class="fas fa-circle-info"></i>
                <span><b>ผังผู้บริโภค (PV)</b> คิดจากคะแนน PV ของการซื้อสินค้าในทีม {{ count($c['rates']) ?: 5 }} ชั้น ตามผู้แนะนำ</span>
                <span class="y"><i class="fas fa-check"></i> นับสมาชิกทุกคน</span>
                <span class="n"><i class="fas fa-xmark"></i> ไม่นับค่า GP</span>
            </p>

            <div class="space-y-4 [--tc:var(--tr-success-fill)]">
                <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,190px),1fr))]">
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-users"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">สมาชิกในผัง</div><div class="tr-num text-2xl font-bold">{{ $num($c['members']) }}</div><div class="text-xs text-tr-muted">รากของผัง {{ $num($c['roots']) }} คน</div></div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-gem"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">PV ทั้งระบบเดือนนี้</div><div class="tr-num text-2xl font-bold">{{ number_format($c['pv_month'], 0) }}</div><div class="text-xs text-tr-muted">มีคนซื้อ {{ $num($c['buyers_month']) }} คน</div></div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-shield-heart"></i></span>
                        <div>
                            <div class="text-xs font-semibold text-tr-muted">รักษายอดแล้วเดือนนี้</div>
                            @if($c['retention']['enabled'])
                                <div class="tr-num text-2xl font-bold">{{ $num($c['retained_month']) }}</div>
                                <div class="text-xs text-tr-muted">เป้า {{ number_format($c['retention']['required_pv'], 0) }} PV/เดือน · ผ่อนผัน {{ $c['retention']['grace_days'] }} วัน</div>
                            @else
                                <div class="tr-num font-bold text-base">ปิดการรักษายอด</div>
                                <div class="text-xs text-tr-muted">สมาชิกที่ใช้งานรับคอมได้ทุกคน</div>
                            @endif
                        </div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-coins"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">คอม PV เดือนนี้</div><div class="tr-num text-2xl font-bold">{{ $baht($c['commission_month']) }}</div><div class="text-xs text-tr-muted">ตั้งแต่ 1 {{ $monthTh }}</div></div>
                    </div>
                </div>

                <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)_minmax(0,1fr)] items-start">
                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-pvr-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-pvr-h"><i class="fas fa-percent"></i> อัตราคอม PV</span><small>ต่อชั้นของผังผู้บริโภค</small></div>
                            @if($c['rates'] === [])
                                <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้งอัตรารายชั้น</p>
                            @else
                                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                                    @foreach($c['rates'] as $r)
                                        <li><span>ชั้น {{ $r['level'] }}</span><span class="amt">{{ $pct($r['percentage']) }}</span></li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="flex flex-wrap gap-2 mt-2.5" aria-label="ระบบคอมที่เปิดอยู่">
                                <span class="tr-pill {{ $c['engines']['unilevel'] ? 'is-success' : '' }}"><i class="fas {{ $c['engines']['unilevel'] ? 'fa-check' : 'fa-xmark' }}"></i> คอมรายชั้น (Unilevel)</span>
                                <span class="tr-pill {{ $c['engines']['pool'] ? 'is-success' : '' }}"><i class="fas {{ $c['engines']['pool'] ? 'fa-check' : 'fa-xmark' }}"></i> โบนัสกองกลาง (Pool)</span>
                                @if($c['engines']['binary'])
                                    <span class="tr-pill is-success"><i class="fas fa-check"></i> Binary</span>
                                @endif
                            </div>
                            <a href="{{ route('admin.mlm.settings.index') }}" class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold mt-2">ตั้งค่าคอม PV <i class="fas fa-arrow-right"></i></a>
                        </section>
                    </div>

                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-pvs-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-pvs-h"><i class="fas fa-wallet"></i> สถานะคอม PV</span><a href="{{ route('admin.mlm.commissions.index') }}" class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold">จัดการคอมมิชชั่น <i class="fas fa-arrow-right"></i></a></div>
                            <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                                <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.commissions.index', ['status' => 'pending']) }}"><i class="fas fa-clock text-tr-warning"></i> รออนุมัติ</a><span class="amt">{{ $baht($c['commission']['pending']['amount']) }}<small>{{ $num($c['commission']['pending']['count']) }} รายการ</small></span></li>
                                <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.commissions.index', ['status' => 'approved']) }}"><i class="fas fa-circle-check text-tr-success"></i> อนุมัติแล้ว รอจ่าย</a><span class="amt">{{ $baht($c['commission']['approved']['amount']) }}<small>{{ $num($c['commission']['approved']['count']) }} รายการ</small></span></li>
                                <li><span><i class="fas fa-check-double text-tr-gold-ink"></i> จ่ายแล้วทั้งหมด</span><span class="amt">{{ $baht($c['commission']['paid']['amount']) }}<small>{{ $num($c['commission']['paid']['count']) }} รายการ</small></span></li>
                                <li><span><i class="fas fa-calendar-check text-tr-success-fill"></i> จ่ายเดือนนี้</span><span class="amt">{{ $baht($c['commission']['paid_month']) }}</span></li>
                            </ul>
                        </section>

                        <section class="tr-card tr-card-body" aria-labelledby="dash-pvt-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-pvt-h"><i class="fas fa-tags"></i> คอมเดือนนี้แยกประเภท</span></div>
                            @if($c['by_type_month'] === [])
                                <p class="text-center text-tr-muted py-4 px-2">ยังไม่มีคอม PV เกิดขึ้นเดือนนี้</p>
                            @else
                                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                                    @foreach($c['by_type_month'] as $t)
                                        <li><span>{{ $t['label'] }}</span><span class="amt">{{ $baht($t['amount']) }}<small>{{ $num($t['count']) }} รายการ</small></span></li>
                                    @endforeach
                                </ul>
                            @endif
                        </section>
                    </div>

                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-pvtop-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-pvtop-h"><i class="fas fa-ranking-star"></i> ลูกทีมตรงมากที่สุด</span><small>ชั้น 1 ในผังผู้บริโภค</small></div>
                            @if($c['top_sponsors'] === [])
                                <p class="text-center text-tr-muted py-4 px-2">ยังไม่มีการต่อสาย</p>
                            @else
                                <div class="flex flex-col gap-2.5">
                                    @foreach($c['top_sponsors'] as $t)
                                        <a href="{{ route('admin.mlm.members.show', $t['id']) }}" class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line no-underline text-inherit" style="--ac: var(--tr-success-fill)">
                                            <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]">{{ $initial($t['name']) }}</span>
                                            <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted">
                                                <b>{{ $t['name'] }} @if($t['business'])<i class="fas fa-crown text-tr-gold-ink" title="นักธุรกิจ"></i>@endif</b>
                                                <small>{{ $t['code'] }}</small>
                                            </div>
                                            <div class="tr-num text-right text-xs font-bold whitespace-nowrap [&>small]:block [&>small]:font-medium [&>small]:text-tr-muted">{{ $num($t['children']) }}<small>คน</small></div>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <a href="{{ route('admin.mlm.genealogy.index') }}" class="tr-btn tr-btn-sm mt-3 w-full min-h-[44px]"><i class="fas fa-diagram-project"></i> เปิดผังผู้บริโภค (รายคน)</a>
                        </section>
                    </div>
                </div>
            </div>
        </div>

        {{-- ---------- ผังผู้บริหาร (GP) ---------- --}}
        <div x-show="tab === 'mg'" x-cloak role="tabpanel" aria-label="ผังผู้บริหาร (GP)">
            <p class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold" role="note">
                <i class="fas fa-circle-info"></i>
                <span><b>ผังผู้บริหาร</b> คิดจากค่า GP ของออเดอร์ที่ส่งสำเร็จ ค่าเที่ยวไรเดอร์ และค่าหิ้ว ลึก {{ $maxLevels }} ชั้น ไล่ตามแม่ในผังผู้บริหาร</span>
                <span class="y"><i class="fas fa-check"></i> นับเฉพาะนักธุรกิจ</span>
                <span class="n"><i class="fas fa-xmark"></i> ไม่นับคะแนน PV · ไม่ต้องรักษายอด</span>
            </p>

            <div class="space-y-4 [--tc:var(--tr-violet-fill)]">
                <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,190px),1fr))]">
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-crown"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">นักธุรกิจในผัง</div><div class="tr-num text-2xl font-bold">{{ $num($mg['business']) }}</div><div class="text-xs text-tr-muted">+{{ $num($tiers['business_new_month']) }} เดือนนี้</div></div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-sitemap"></i></span>
                        <div>
                            <div class="text-xs font-semibold text-tr-muted">บนสุดของผัง</div><div class="tr-num text-2xl font-bold">{{ $num($mg['tops']) }} <span class="text-sm">คน</span></div>
                            <div class="text-xs text-tr-muted">{{ $mg['root'] ? 'รากกลาง: '.$mg['root']['name'] : 'ยังไม่ได้ตั้งรากกลาง' }}</div>
                        </div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-hand-holding-dollar"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">ค่าบริหารจ่ายเดือนนี้</div><div class="tr-num text-2xl font-bold">{{ $baht($mg['paid_month']) }}</div><div class="text-xs text-tr-muted">ให้นักธุรกิจ {{ $num($mg['earners_month']) }} คน</div></div>
                    </div>
                    <div class="tr-card tr-card-body flex items-center gap-3">
                        <span class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-piggy-bank"></i></span>
                        <div><div class="text-xs font-semibold text-tr-muted">เข้ากระเป๋ากลางเดือนนี้</div><div class="tr-num text-2xl font-bold">{{ $baht($roles['central']['month']) }}</div><div class="text-xs text-tr-muted">ชั้นที่ไม่มีนักธุรกิจ + ผู้รับที่ยังไม่ได้ตั้ง</div></div>
                    </div>
                </div>

                <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)_minmax(0,1fr)] items-start">
                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-mgr-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-mgr-h"><i class="fas fa-award"></i> อัตราค่าบริหาร</span><small>% ของก้อน {{ $pct($config['management_percent']) }}</small></div>
                            @if($mg['levels_set'] === 0)
                                <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้งอัตรารายชั้น</p>
                            @else
                                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                                    @foreach($mg['levels'] as $lv)
                                        @continue($lv['share'] <= 0)
                                        <li><span>ชั้น {{ $lv['level'] }}</span><span class="amt">{{ $pct($lv['share']) }}<small>= {{ $pct($lv['gp_percent']) }} ของ GP</small></span></li>
                                    @endforeach
                                </ul>
                            @endif
                            <a href="{{ route('admin.pricing.gp-split') }}" class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold mt-2">แก้อัตรารายชั้น <i class="fas fa-arrow-right"></i></a>
                        </section>
                    </div>

                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-pyr-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-pyr-h"><i class="fas fa-crown"></i> ค่าบริหารแยกชั้น · เดือนนี้</span><small>ชั้น 1 = นักธุรกิจคนแรกเหนือผู้ซื้อ</small></div>
                            <div class="flex flex-col items-center gap-1" role="list">
                                <div class="flex flex-col items-center gap-1 mb-1.5 [&_i]:text-tr-gold-ink [&_i]:text-xl [&_span]:text-xs [&_span]:font-bold [&_span]:text-tr-muted" aria-hidden="true"><i class="fas fa-crown"></i><span>ผู้ซื้อ → ไล่ขึ้นทีละชั้น</span></div>
                                @foreach($mg['levels'] as $lv)
                                    @php $w = 46 + ($lv['level'] - 1) * (54 / max($maxLevels - 1, 1)); @endphp
                                    <div role="listitem" class="w-[var(--w)] min-w-[min(100%,260px)] flex items-center justify-between gap-2 py-1.5 px-3 rounded-lg border border-tr-border bg-tr-raised text-xs [&.is-off]:bg-transparent [&.is-off]:text-tr-muted [&_b]:whitespace-nowrap [&_.mid]:flex-1 [&_.mid]:text-center [&_.mid]:truncate [&_.mid]:text-tr-muted [&_.amt]:font-bold {{ $lv['share'] <= 0 ? 'is-off' : '' }}" style="--w: {{ round($w, 2) }}%">{{-- ความกว้างแต่ละชั้นต้องคำนวณ --}}
                                        <b>ชั้น {{ $lv['level'] }}</b>
                                        @if($lv['share'] <= 0)
                                            <span class="mid">ไม่จ่ายชั้นนี้ (0%)</span>
                                        @else
                                            <span class="mid">{{ $pct($lv['share']) }} · {{ $num($lv['payouts_month']) }} รายการ</span>
                                            <span class="amt">{{ $baht($lv['paid_month']) }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <p class="text-xs text-tr-muted mt-2.5">ชั้นที่ไม่มีนักธุรกิจ หรือผู้รับไม่ active ส่วนนั้นคืนกระเป๋ากลาง (ไม่เลื่อนให้คนถัดไป)</p>
                        </section>
                    </div>

                    <div class="flex flex-col gap-4 min-w-0">
                        <section class="tr-card tr-card-body" aria-labelledby="dash-mgn-h">
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dash-mgn-h"><i class="fas fa-user-plus"></i> นักธุรกิจล่าสุด</span><a href="{{ route('admin.mlm.members.index', ['member_type' => 'business']) }}" class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold">ทั้งหมด <i class="fas fa-arrow-right"></i></a></div>
                            @if($mg['recent'] === [])
                                <p class="text-center text-tr-muted py-4 px-2">ยังไม่มีนักธุรกิจ — ทุกคนยังเป็นผู้บริโภค<br>เปลี่ยนเป็นนักธุรกิจได้ที่หน้าสมาชิกรายคน หรือสมาชิกกดอัปเกรดเอง</p>
                            @else
                                <div class="flex flex-col gap-2.5">
                                    @foreach($mg['recent'] as $r)
                                        <a href="{{ route('admin.mlm.members.show', $r['id']) }}" class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line no-underline text-inherit" style="--ac: var(--tr-violet-fill)">
                                            <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]">{{ $initial($r['name']) }}</span>
                                            <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted"><b>{{ $r['name'] }}</b><small>{{ $r['code'] }} · {{ $statusTh[$r['status']] ?? $r['status'] }}</small></div>
                                            <div class="tr-num text-right text-xs font-bold whitespace-nowrap [&>small]:block [&>small]:font-medium [&>small]:text-tr-muted"><small>เป็นนักธุรกิจ</small>{{ $r['since']?->locale('th')->translatedFormat('j M y') ?? '-' }}</div>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </section>
                    </div>
                </div>

                @include('admin.mlm.partials.management-browser', ['hasBusiness' => $mg['business'] > 0])
            </div>
        </div>
    </section>

    <p class="text-xs text-tr-muted">
        <i class="fas fa-circle-info"></i>
        ตัวเลขทั้งหมดดึงจากฐานข้อมูลจริงตอนเปิดหน้า · "เดือนนี้" = ตั้งแต่ 1 {{ $monthTh }} ·
        คอม PV อยู่ตาราง mlm_commissions · ค่าบริหารสายงาน / CEO / คีย์แมนอยู่ตาราง gp_split_payouts · fresh_market_gp_split_payouts · rider_fee_split_payouts (คนละแหล่ง ไม่รวมกัน)
    </p>
</div>
@endsection

@push('scripts')
<script>
/**
 * แท็บสองผัง — จำแท็บไว้ใน URL (#pv / #mg) ส่งลิงก์ให้กันแล้วเปิดแท็บเดียวกันได้
 */
function mldTabs() {
    return {
        tab: location.hash === '#mg' ? 'mg' : 'pv',
        go(t) {
            this.tab = t;
            history.replaceState(null, '', '#' + t);
        },
    };
}
</script>
@endpush
