{{--
    เครื่องคิดเลขแผนปัจจุบัน — ธีม V4
    ข้อมูล: MlmGlobalSettingController@calculator · คำนวณ POST admin.mlm.settings.preview-calculation (สูตรเดียวกับระบบจ่ายจริง ไม่บันทึกอะไร)
    - คอม PV ผังผู้บริโภค: ชั้น 1–5 ตาม ConsumerTreeReadService::rates() × ตัวคูณยศของผู้รับ
    - แบ่งค่า GP ของออเดอร์: แพลตฟอร์ม / CEO / คีย์แมน / ผังผู้บริหาร 20 ชั้น (GpSplitService::config)
    (2026-12-18) รวมกับ claude/Main: ใช้ข้อมูลชุดแผนปัจจุบันแทนชุดเดิม (ยอดขาย × อัตราต่อชั้น + คู่ไบนารี) — Binary เป็นระบบเดิม ไม่อยู่ในหน้านี้
--}}
@extends('layouts.admin-v4')

@section('title', 'เครื่องคิดเลขสายงาน (แผนปัจจุบัน)')

@php
    $fmtPct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
    $ratesTotal = (float) collect($consumerRates)->sum('percentage');
    $mgMax = \App\Services\GpSplitService::MAX_LEVELS;
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5" x-data="mldPlanCalc(@js([
        'url' => route('admin.mlm.settings.preview-calculation'),
        'levels' => (int) $maxConsumerLevels,
        'pvRate' => (float) $globalPvRate,
    ]))">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header title="เครื่องคิดเลขสายงาน" icon="fa-calculator" class="!mb-0" :sub="'ใส่ยอดขายกับค่า GP ของออเดอร์ แล้วดูว่าคอม PV ผังผู้บริโภค '.$maxConsumerLevels.' ชั้น และการแบ่ง GP ผังผู้บริหาร '.$mgMax.' ชั้น จ่ายใครเท่าไร ตามค่าตั้งตอนนี้'">
        <a href="{{ route('admin.mlm.settings.index') }}" class="tr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> ตั้งค่าคอม PV</a>
        <a href="{{ route('admin.pricing.gp-split') }}" class="tr-btn"><i class="fas fa-crown" aria-hidden="true"></i> ตั้งการแบ่ง GP</a>
    </x-royal.page-header>

    {{-- ===== สถานะค่าตั้งที่ทำให้ตัวเลขเป็น 0 / ใช้ไม่ได้ ===== --}}
    @if(! $unilevelEnabled)
        <div class="tr-alert is-warning">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ตอนนี้ปิดคอม PV ผังผู้บริโภคอยู่ (หน้าตั้งค่าสายงาน) — ยอดคอม PV ในผลลัพธ์จะเป็น 0</div>
        </div>
    @endif
    @if(! $gpConfig['enabled'])
        <div class="tr-alert is-warning">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ตอนนี้ปิดการแบ่งค่า GP อยู่ — ตัวเลขฝั่ง GP เป็นการจำลองเท่านั้น ยังไม่จ่ายจริง</div>
        </div>
    @endif
    @if($gpConfigErrors !== [])
        <div class="tr-alert is-danger">
            <i class="fas fa-circle-exclamation"></i>
            <div>
                ค่าตั้งการแบ่ง GP ยังไม่ถูกต้อง:
                <ul>
                    @foreach($gpConfigErrors as $e)
                        <li>{{ $e }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2 items-start">
        {{-- ===== ข้อมูลที่ใช้คำนวณ ===== --}}
        <form class="tr-card tr-card-body" @submit.prevent="run()" @input="stale = !!res" @change="stale = !!res">
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-pen-to-square"></i> ข้อมูลที่ใช้คำนวณ</span></div>
            <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">ยอดขาย (บาท)</span>
                    <input type="number" class="tr-input" x-model="sales" min="0" step="0.01" inputmode="decimal" placeholder="เช่น 1000" required>
                </label>
                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">PV ของยอดนี้</span>
                    <input type="number" class="tr-input" x-model="pv" min="0" step="0.01" inputmode="decimal" :placeholder="'เว้นว่าง = ยอดขาย × ' + cfg.pvRate">
                    <span class="tr-help">สินค้าที่ตั้ง PV เองให้กรอก PV จริง · เว้นว่างใช้อัตรากลาง {{ $fmtPct($globalPvRate) }} PV ต่อบาท</span>
                </label>
                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">ค่า GP ของออเดอร์ (บาท)</span>
                    <input type="number" class="tr-input" x-model="gp" min="0" step="0.01" inputmode="decimal" placeholder="0">
                    <span class="tr-help">GP ที่ร้านจ่ายให้แพลตฟอร์มจากออเดอร์นี้ (ไม่ใช่ยอดขาย)</span>
                </label>
                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">ยศของผู้รับคอม PV</span>
                    <select class="tr-select" x-model="mult">
                        <option value="1">ไม่มียศ (×1)</option>
                        @foreach($ranks as $rank)
                            <option value="{{ (float) $rank->bonus_multiplier }}">{{ $rank->name }} (×{{ $fmtPct($rank->bonus_multiplier) }})</option>
                        @endforeach
                    </select>
                    <span class="tr-help">คอม PV แต่ละชั้นคูณด้วยยศของคนที่ได้รับเอง (สูงสุด ×{{ $fmtPct($maxRankMultiplier) }})</span>
                </label>
            </div>

            <div class="flex flex-col gap-1.5 min-w-0 mt-3">
                <span class="tr-label">จำนวนคนในแต่ละชั้น (ไม่บังคับ)</span>
                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                    <template x-for="lv in cfg.levels" :key="lv">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-help" x-text="'ชั้น ' + lv"></span>
                            <input type="number" class="tr-input" x-model="counts[lv - 1]" min="0" step="1" inputmode="numeric" placeholder="—">
                        </label>
                    </template>
                </div>
                <span class="tr-help">สมมติว่าทุกคนในชั้นซื้อยอดนี้ 1 ครั้ง → ดูว่าผู้รับได้รวมเท่าไร</span>
            </div>

            <p class="tr-error" x-show="err" x-text="err" x-cloak></p>
            <div class="flex flex-wrap gap-2 mt-3">
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-calculator'"></i>
                    <span x-text="busy ? 'กำลังคำนวณ…' : 'คำนวณ'"></span>
                </button>
            </div>
        </form>

        {{-- ===== ค่าตั้งตอนนี้ (เห็นได้โดยไม่ต้องกดคำนวณ) ===== --}}
        <div class="flex flex-col gap-4 min-w-0">
            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-leaf"></i> อัตราคอม PV ผังผู้บริโภค</span><small>รวม {{ $fmtPct($ratesTotal) }}%</small></div>
                @if($consumerRates === [])
                    <p class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้ง % คอมต่อชั้น — ไปตั้งที่ <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่าสายงาน</a></p>
                @else
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                        @foreach($consumerRates as $row)
                            <li><span>ชั้น {{ $row['level'] }}</span><span class="amt">{{ $fmtPct($row['percentage']) }}%</span></li>
                        @endforeach
                    </ul>
                @endif
                <div class="flex flex-wrap gap-x-4 gap-y-2 mt-3 text-xs text-tr-muted [&_b]:text-tr-ink">
                    <span>คอมต่อ 1 PV <b>฿{{ $fmtPct($commissionPerPv) }}</b></span>
                    <span>อัตรา PV <b>{{ $fmtPct($globalPvRate) }} ต่อบาท</b></span>
                </div>
            </div>

            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-crown"></i> การแบ่งค่า GP</span><small>{{ $gpConfig['enabled'] ? 'เปิดอยู่' : 'ปิดอยู่' }}</small></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    <li><span>แพลตฟอร์ม</span><span class="amt">{{ $fmtPct($gpConfig['platform_percent']) }}%</span></li>
                    <li><span>CEO</span><span class="amt">{{ $fmtPct($gpConfig['ceo_percent']) }}%<small>{{ $gpConfig['ceo_user_id'] !== null ? 'ตั้งแล้ว' : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง' }}</small></span></li>
                    <li><span>คีย์แมน</span><span class="amt">{{ $fmtPct($gpConfig['keymen_percent']) }}%<small>{{ count($gpConfig['keymen_user_ids']) > 0 ? count($gpConfig['keymen_user_ids']).' คน แบ่งเท่ากัน' : 'ยังไม่ได้ตั้ง → กระเป๋ากลาง' }}</small></span></li>
                    <li><span>ผังผู้บริหาร (นักธุรกิจ)</span><span class="amt">{{ $fmtPct($gpConfig['management_percent']) }}%<small>ไม่เกิน {{ $mgMax }} ชั้น</small></span></li>
                </ul>
            </div>
        </div>
    </div>

    {{-- ===== ผลลัพธ์ ===== --}}
    <template x-if="res">
        <div class="space-y-4 mt-3">
            <p class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold" x-show="stale"><i class="fas fa-rotate"></i> ข้อมูลเปลี่ยนแล้ว — กดคำนวณอีกครั้งเพื่อดูผลใหม่</p>

            {{-- --- คอม PV ผังผู้บริโภค --- --}}
            <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,190px),1fr))]">
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-success-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-coins"></i></div>
                    <div><div class="text-xs font-semibold text-tr-muted">PV ของยอดนี้</div><div class="tr-num text-2xl font-bold" x-text="num(res.pv)"></div></div>
                </div>
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-success-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-medal"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted">ตัวคูณยศที่ใช้</div>
                        <div class="tr-num text-2xl font-bold" x-text="'×' + num(res.rank_multiplier)"></div>
                        <div class="text-xs text-tr-muted" x-show="res.rank_multiplier_capped" x-text="'ถูกจำกัดที่ ×' + num(res.max_rank_multiplier)"></div>
                    </div>
                </div>
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-success-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-hand-holding-dollar"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted">คอม PV รวมต่อ 1 ยอดซื้อ</div>
                        <div class="tr-num text-2xl font-bold" x-text="'฿' + money(res.consumer.per_sale_total)"></div>
                        <div class="text-xs text-tr-muted" x-show="res.consumer.team_total !== null" x-text="'รวมจากทีมตามจำนวนคนที่กรอก ฿' + money(res.consumer.team_total)"></div>
                    </div>
                </div>
            </div>

            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                    <span><i class="fas fa-gauge-high"></i> คอม PV เทียบเพดานต่อออเดอร์</span>
                    <small x-text="pct(res.consumer.percent_of_pool) + '% ของกอง PV (฿' + money(res.consumer.pv_pool) + ') · เพดาน ' + pct(res.consumer.max_commission_percentage) + '%'"></small>
                </div>
                <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)]" :class="res.consumer.is_over_budget ? 'is-bad' : 'is-pv'">
                    <span :style="'--p:' + budgetWidth() + '%'"></span>
                </div>
                <p class="tr-error" x-show="res.consumer.is_over_budget">เกินเพดาน — ระบบจะลดยอดลงตอนจ่ายจริง ควรลด % ต่อชั้นที่หน้าตั้งค่า</p>
                <p class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold" x-show="!res.unilevel_enabled"><i class="fas fa-power-off"></i> ปิดคอม PV ผังผู้บริโภคอยู่ — ยอดผู้รับเป็น 0 ทุกชั้น</p>

                <div class="tr-table-wrap mt-3">
                    <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                        <thead>
                            <tr><th>ชั้น</th><th class="r">%</th><th class="r">ฐาน (ก่อนคูณยศ)</th><th class="r">ผู้รับได้</th><th class="r">จำนวนคน</th><th class="r">รวมทั้งชั้น</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="row in res.consumer.levels" :key="row.level">
                                <tr>
                                    <td data-label="ชั้น" x-text="'ชั้น ' + row.level"></td>
                                    <td data-label="%" class="r" x-text="pct(row.percentage) + '%'"></td>
                                    <td data-label="ฐาน (ก่อนคูณยศ)" class="r" x-text="'฿' + money(row.base_amount)"></td>
                                    <td data-label="ผู้รับได้" class="r">
                                        <b x-text="'฿' + money(row.amount)"></b>
                                        <span class="tr-pill is-warning" x-show="row.capped">ติดเพดานต่อชั้น</span>
                                    </td>
                                    <td data-label="จำนวนคน" class="r" x-text="row.downline_count ?? '—'"></td>
                                    <td data-label="รวมทั้งชั้น" class="r" x-text="row.level_total !== null ? '฿' + money(row.level_total) : '—'"></td>
                                </tr>
                            </template>
                            <tr x-show="!res.consumer.levels.length"><td colspan="6" class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้ง % คอมต่อชั้น</td></tr>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="3"><b>รวมต่อ 1 ยอดซื้อ</b></td><td data-label="%" class="r"><b x-text="'฿' + money(res.consumer.per_sale_total)"></b></td><td data-label="ฐาน (ก่อนคูณยศ)"></td><td data-label="ผู้รับได้" class="r"><b x-text="res.consumer.team_total !== null ? '฿' + money(res.consumer.team_total) : '—'"></b></td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            {{-- --- แบ่งค่า GP --- --}}
            <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,190px),1fr))]">
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-violet-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-building"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted" x-text="'แพลตฟอร์ม ' + pct(res.gp.platform.percent) + '%'"></div>
                        <div class="tr-num text-2xl font-bold" x-text="'฿' + money(res.gp.platform.amount)"></div>
                        <div class="text-xs text-tr-muted">รวมเศษสตางค์ที่ปัดลง</div>
                    </div>
                </div>
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-violet-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-user-tie"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted" x-text="'CEO ' + pct(res.gp.ceo.percent) + '%'"></div>
                        <div class="tr-num text-2xl font-bold" x-text="'฿' + money(res.gp.ceo.amount)"></div>
                        <div class="text-xs text-tr-muted" x-show="!res.gp.ceo.assigned">ยังไม่ได้ตั้ง CEO → กระเป๋ากลาง</div>
                    </div>
                </div>
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-violet-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-key"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted" x-text="'คีย์แมน ' + pct(res.gp.keymen.percent) + '%'"></div>
                        <div class="tr-num text-2xl font-bold" x-text="'฿' + money(res.gp.keymen.amount)"></div>
                        <div class="text-xs text-tr-muted" x-text="res.gp.keymen.count > 0 ? res.gp.keymen.count + ' คน · คนละ ฿' + money(res.gp.keymen.each) : 'ยังไม่ได้ตั้งคีย์แมน → กระเป๋ากลาง'"></div>
                    </div>
                </div>
                <div class="tr-card tr-card-body flex items-center gap-3 [--tc:var(--tr-violet-fill)]">
                    <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-white bg-[var(--tc,var(--tr-navy))]"><i class="fas fa-crown"></i></div>
                    <div>
                        <div class="text-xs font-semibold text-tr-muted" x-text="'ผังผู้บริหาร ' + pct(res.gp.management.percent) + '%'"></div>
                        <div class="tr-num text-2xl font-bold" x-text="'฿' + money(res.gp.management.amount)"></div>
                    </div>
                </div>
            </div>

            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-sitemap"></i> ผังผู้บริหาร — ยอดต่อชั้น</span><small x-text="'จาก GP ฿' + money(res.gp.gp)"></small></div>
                <template x-if="res.gp.errors.length">
                    <div class="tr-alert is-danger">
                        <i class="fas fa-circle-exclamation"></i>
                        <ul><template x-for="e in res.gp.errors" :key="e"><li x-text="e"></li></template></ul>
                    </div>
                </template>
                <div class="tr-table-wrap max-h-[360px] overflow-y-auto pr-1 mt-3">
                    <table class="tr-table [&_td_small]:block [&_td_small]:text-xs [&_td_small]:text-tr-muted">
                        <thead>
                            <tr><th>ชั้น</th><th class="r">สัดส่วน</th><th class="r">% ของ GP</th><th class="r">นักธุรกิจชั้นนี้ได้</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="row in res.gp.management.levels" :key="row.level">
                                <tr>
                                    <td data-label="ชั้น" x-text="'ชั้น ' + row.level"></td>
                                    <td data-label="สัดส่วน" class="r" x-text="num(row.weight)"></td>
                                    <td data-label="% ของ GP" class="r" x-text="pct(row.percent_of_gp) + '%'"></td>
                                    <td data-label="นักธุรกิจชั้นนี้ได้" class="r"><b x-text="'฿' + money(row.amount)"></b></td>
                                </tr>
                            </template>
                            <tr x-show="!res.gp.management.levels.length"><td colspan="4" class="text-center text-tr-muted py-4 px-2">ยังไม่ได้ตั้งสัดส่วนต่อชั้นของผังผู้บริหาร</td></tr>
                        </tbody>
                    </table>
                </div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                    <li><span>ชั้น 1 = นักธุรกิจคนแรกเหนือผู้ซื้อ แล้วไล่ขึ้นตามแม่ในผังผู้บริหาร (ผู้บริโภคไม่นับชั้น)</span></li>
                    <li><span>ชั้นที่ไม่มีนักธุรกิจจริง หรือผู้รับไม่ active → เงินส่วนนั้นเข้ากระเป๋ากลาง</span></li>
                    <li><span>เศษสตางค์จากการหารชั้นเข้ากระเป๋ากลาง</span><span class="amt" x-text="'฿' + money(res.gp.management.rounding_to_central)"></span></li>
                </ul>
            </div>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
    /**
     * เครื่องคิดเลขแผนปัจจุบัน — ส่งค่าไปคำนวณที่ server (สูตรเดียวกับระบบจ่ายจริง)
     * กันกดซ้ำด้วย busy · ข้อมูลเปลี่ยนหลังได้ผล = แจ้งว่าผลเก่า
     */
    function mldPlanCalc(cfg) {
        return {
            cfg,
            sales: '',
            pv: '',
            gp: '',
            mult: '1',
            counts: [],
            busy: false,
            stale: false,
            err: '',
            res: null,

            async run() {
                if (this.busy) return;
                const sales = parseFloat(this.sales);
                if (!(sales >= 0) || this.sales === '') { this.err = 'กรอกยอดขาย (0 ขึ้นไป)'; return; }
                const pv = parseFloat(this.pv);
                const gp = parseFloat(this.gp);
                // ช่องจำนวนคนที่ว่าง = null · ไม่กรอกเลยสักช่อง = ไม่ส่ง
                const counts = [];
                for (let i = 0; i < cfg.levels; i++) {
                    const n = parseInt(this.counts[i], 10);
                    counts.push(Number.isFinite(n) && n >= 0 ? n : null);
                }
                this.err = '';
                this.busy = true;
                try {
                    const res = await fetch(cfg.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({
                            sales_amount: sales,
                            pv: Number.isFinite(pv) && pv >= 0 ? pv : null,
                            gp_amount: Number.isFinite(gp) && gp >= 0 ? gp : 0,
                            rank_multiplier: parseFloat(this.mult) || 1,
                            downline_counts: counts.some((c) => c !== null) ? counts : null,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        const first = data.errors ? Object.values(data.errors)[0] : null;
                        throw new Error((first && first[0]) || 'คำนวณไม่สำเร็จ กรุณาตรวจข้อมูลที่กรอก');
                    }
                    this.res = data;
                    this.stale = false;
                } catch (e) {
                    // fetch ล้มระดับเครือข่าย = TypeError ข้อความอังกฤษจากเบราว์เซอร์ → แสดงข้อความไทยแทน
                    this.err = (e instanceof TypeError || !(e && e.message)) ? 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ กรุณาลองใหม่' : e.message;
                } finally {
                    this.busy = false;
                }
            },

            budgetWidth() {
                const max = parseFloat(this.res.consumer.max_commission_percentage) || 0;
                const p = parseFloat(this.res.consumer.percent_of_pool) || 0;
                return max > 0 ? Math.min(100, (p / max) * 100).toFixed(1) : 0;
            },
            num(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
            money(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            pct(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 4 }); },
        };
    }
</script>
@endpush
