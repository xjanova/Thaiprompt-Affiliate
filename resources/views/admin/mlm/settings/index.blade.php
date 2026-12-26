{{--
    ตั้งค่าระบบสายงาน (MLM) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: MlmGlobalSettingController@index ส่งค่าตั้งจริง ($initial) มากับหน้า · บันทึก POST admin.mlm.settings.update-placement (JSON)
    สิ่งที่เปลี่ยน:
      - ค่าตั้งมากับหน้า ไม่โหลด AJAX ทีหลัง (เดิมกดบันทึกก่อนโหลดเสร็จ = ค่าเริ่มต้นในหน้าทับของจริง เช่นเปิดไบนารี)
      - ค่า 0 ที่ตั้งไว้คงเป็น 0 (เดิมใช้ || ทำให้ 0 กลายเป็นค่าเริ่มต้น แล้วถูกบันทึกทับ)
      - การ์ดไบนารี + กลยุทธ์วางตำแหน่ง แสดงเฉพาะตอนไบนารีเปิดอยู่ (ระบบใช้ผังผู้บริโภค + ผังผู้บริหาร) — ค่าเดิมถูกส่งกลับไปเหมือนเดิม ไม่เปลี่ยน
      - ค่าบริหารสายงาน (ผังผู้บริหาร) ตั้งที่หน้าแบ่ง GP ไม่ใช่หน้านี้
--}}
@extends('layouts.admin-v4')

@section('title', 'ตั้งค่าระบบสายงาน')

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5" x-data="mldSettings(@js([
        'initial' => $initial,
        'binaryOn' => $binaryOn,
        'max' => $maxCommissionPercentage,
        'maxLevels' => $consumerLevels,
        'urls' => [
            'save' => route('admin.mlm.settings.update-placement'),
        ],
    ]))">

    {{-- ===== หัวหน้า ===== --}}
    <x-royal.page-header title="ตั้งค่าระบบสายงาน" icon="fa-gear" class="!mb-0" sub="อัตราคอม PV ของผังผู้บริโภค · ค่าแนะนำตรง · ระบบรักษายอด — ระบบใช้แผนคอมมิชชันเดียวทั้งระบบ ส่วนค่าบริหารสายงานของผังผู้บริหาร (จาก GP ค่าเที่ยว ค่าหิ้ว) ตั้งที่หน้าแบ่ง GP">
        <a href="{{ route('admin.mlm.calculator') }}" class="tr-btn"><i class="fas fa-calculator" aria-hidden="true"></i> เครื่องคิดเลขคอม PV</a>
        <a href="{{ route('admin.pricing.gp-split') }}" class="tr-btn"><i class="fas fa-crown" aria-hidden="true"></i> แบ่ง GP · ผังผู้บริหาร</a>
    </x-royal.page-header>


    {{-- ===== สรุปสัดส่วนคอม ===== --}}
    <div class="tr-card tr-card-body">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
            <span><i class="fas fa-gauge-high"></i> สัดส่วนคอมรวมเทียบเพดาน</span>
            <small x-text="pct(total()) + '% จากเพดาน ' + pct(cfg.max) + '%'"></small>
        </div>
        <div class="h-2.5 rounded-full overflow-hidden bg-tr-sunken [&>span]:block [&>span]:h-full [&>span]:rounded-full [&>span]:w-[var(--p)] [&>span]:bg-[var(--bc,var(--tr-success-fill))] [&.is-warn]:[--bc:var(--tr-warning)] [&.is-bad]:[--bc:var(--tr-danger)] [&.is-pv]:[--bc:var(--tr-success-fill)] [&.is-mg]:[--bc:var(--tr-violet-fill)] [&.is-info]:[--bc:var(--tr-info-fill)] [&.is-off]:[--bc:var(--tr-muted)]" :class="{ 'is-warn': tone() === 'warn', 'is-bad': tone() === 'bad' }"><span :style="'--p:' + barWidth() + '%'"></span></div>
        <div class="flex flex-wrap gap-x-4 gap-y-2 mt-3 text-xs text-tr-muted [&_b]:text-tr-ink">
            <span>คอม PV ผังผู้บริโภค <b x-text="pct(uniTotal() * cpv()) + '%'"></b></span>
            <span>ค่าแนะนำตรง <b x-text="s.genealogy_enabled && s.direct_referral_bonus_type === 'percentage' ? pct(s.direct_referral_commission) + '%' : (s.genealogy_enabled ? '฿' + num(s.direct_referral_bonus_amount) + '/ออเดอร์' : 'ปิด')"></b></span>
            <template x-if="cfg.binaryOn"><span>ไบนารี <b x-text="s.binary_enabled ? pct(s.binary_match_commission * cpv()) + '%' : 'ปิด'"></b></span></template>
        </div>
        <p class="tr-alert is-danger mt-3" x-show="tone() === 'bad'" x-cloak><i class="fas fa-triangle-exclamation"></i> คอมรวมเกินเพดาน — ลดอัตราต่อชั้นหรือคอมต่อ PV ลง (ระบบอาจไม่ยอมบันทึก)</p>
    </div>

    <div class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start">
        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== คอม PV ผังผู้บริโภค (ยูนิเลเวล) ===== --}}
            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-leaf"></i> คอม PV ผังผู้บริโภค</span><small>ยูนิเลเวล · จ่ายตามชั้น</small></div>
                <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" x-model="s.unilevel_enabled"><span>เปิดจ่ายคอม PV ตามชั้น</span></label>

                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3">
                    <label class="flex flex-col gap-1.5 min-w-0">
                        <span class="tr-label">จ่ายลึกกี่ชั้น</span>
                        <select class="tr-select" x-model.number="s.unilevel_levels" @change="resizeLevels()" :disabled="!s.unilevel_enabled">
                            @for($i = 1; $i <= $consumerLevels; $i++)
                                <option value="{{ $i }}">{{ $i }} ชั้น</option>
                            @endfor
                        </select>
                        <span class="tr-help">ผังผู้บริโภคจ่ายคอม PV ได้ลึกสุด {{ $consumerLevels }} ชั้น</span>
                    </label>
                    <label class="flex flex-col gap-1.5 min-w-0">
                        <span class="tr-label">ลูกทีมตรงสูงสุดต่อคน</span>
                        <input type="number" class="tr-input" x-model.number="s.unilevel_max_width" min="0" max="100" step="1" :disabled="!s.unilevel_enabled">
                        <span class="tr-help" x-text="s.unilevel_max_width > 0 ? 'ครบ ' + s.unilevel_max_width + ' คนแล้ว คนใหม่ที่ใช้รหัสเขาจะไหลไปอยู่ใต้ลูกทีมที่ยังมีที่ว่าง' : '0 = ไม่จำกัด ทุกคนอยู่ใต้ผู้แนะนำตรง'"></span>
                    </label>
                </div>

                <div class="text-xs font-bold text-tr-muted mt-3">อัตราคอมต่อชั้น (% ของกองคอม)</div>
                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                    <template x-for="(p, i) in levels" :key="i">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label" x-text="'ชั้น ' + (i + 1)"></span>
                            <input type="number" class="tr-input" x-model.number="levels[i]" min="0" max="100" step="0.5" inputmode="decimal" :disabled="!s.unilevel_enabled">
                        </label>
                    </template>
                </div>
                <p class="text-xs text-tr-muted mt-3">รวมทุกชั้น <b x-text="pct(uniTotal()) + '%'"></b> × คอมต่อ PV ฿<span x-text="num(cpv())"></span> = <b x-text="pct(uniTotal() * cpv()) + '%'"></b> ของยอด PV</p>
                {{-- ปุ่ม "จัดเรียงผังใหม่" ถูกถอดออก (claude/Main) — การจัดเรียงใหม่ไม่ตรงกับการวางตำแหน่งตอนสมัคร (ReferralShareService) --}}
            </div>

            {{-- ===== PV ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-coins"></i> PV และกองคอม</span></div>
                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                    <label class="flex flex-col gap-1.5 min-w-0">
                        <span class="tr-label">คอมต่อ 1 PV (บาท)</span>
                        <input type="number" class="tr-input" x-model.number="s.commission_per_pv" min="0" max="1000" step="0.01" inputmode="decimal">
                        <span class="tr-help">1 PV = กองคอมกี่บาท ก่อนแบ่งตามอัตราต่อชั้น</span>
                    </label>
                    <label class="flex flex-col gap-1.5 min-w-0">
                        <span class="tr-label">PV ต่อยอดขาย 1 บาท</span>
                        <input type="number" class="tr-input" x-model.number="s.global_pv_rate" min="0.01" max="1000" step="0.01" inputmode="decimal">
                        <span class="tr-help">ใช้กับสินค้าที่ไม่ได้กำหนด PV เอง: PV = ยอดขาย × ค่านี้ · <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.product-pv.index') }}">PV สินค้า</a></span>
                    </label>
                </div>
                <p class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold"><i class="fas fa-calculator"></i> ตัวอย่าง: สินค้า 100 PV → กองคอม <b x-text="'฿' + num(100 * cpv())"></b> → ชั้น 1 ได้ <b x-text="'฿' + num(100 * cpv() * (parseFloat(levels[0]) || 0) / 100)"></b></p>
            </div>

            {{-- ===== ค่าแนะนำตรง ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-user-plus"></i> ค่าแนะนำตรง</span><small>จ่ายผู้แนะนำจริงคนเดียว ไม่ไหลตามผัง</small></div>
                <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" x-model="s.genealogy_enabled"><span>เปิดจ่ายค่าแนะนำตรง</span></label>
                <div x-show="s.genealogy_enabled" x-cloak class="mt-3">
                    <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
                        <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                            <input type="radio" value="percentage" x-model="s.direct_referral_bonus_type">
                            <span><b>เปอร์เซ็นต์</b><small>% ของยอดสั่งซื้อ</small></span>
                        </label>
                        <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                            <input type="radio" value="fixed" x-model="s.direct_referral_bonus_type">
                            <span><b>จำนวนคงที่</b><small>บาทต่อออเดอร์ที่ชำระแล้ว</small></span>
                        </label>
                    </div>
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3">
                        <label class="flex flex-col gap-1.5 min-w-0" x-show="s.direct_referral_bonus_type === 'percentage'">
                            <span class="tr-label">ค่าแนะนำตรง (%)</span>
                            <input type="number" class="tr-input" x-model.number="s.direct_referral_commission" min="0" max="100" step="0.5" inputmode="decimal">
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0" x-show="s.direct_referral_bonus_type === 'fixed'">
                            <span class="tr-label">ค่าแนะนำตรง (บาท/ออเดอร์)</span>
                            <input type="number" class="tr-input" x-model.number="s.direct_referral_bonus_amount" min="0" max="100000" step="1" inputmode="decimal">
                        </label>
                    </div>
                </div>
            </div>

            {{-- ===== รักษายอด ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-heart-pulse"></i> ระบบรักษายอด</span><small>PV ส่วนตัวรายเดือน</small></div>
                <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" x-model="s.volume_retention_enabled"><span>ต้องมี PV ตามเกณฑ์จึงรับคอมได้</span></label>
                <div x-show="s.volume_retention_enabled" x-cloak>
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">PV ขั้นต่ำต่อเดือน</span>
                            <input type="number" class="tr-input" x-model.number="s.volume_retention_monthly_pv" min="0" max="1000000" step="10" inputmode="decimal">
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">ผ่อนผันหลังซื้อครั้งล่าสุด (วัน)</span>
                            <input type="number" class="tr-input" x-model.number="s.volume_retention_grace_days" min="0" max="90" step="1" inputmode="numeric">
                        </label>
                    </div>
                    <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted mt-3">
                        <li><span>PV เดือนนี้ ≥ <b x-text="num(s.volume_retention_monthly_pv)"></b></span><span class="tr-pill is-success">ใช้งาน · รับคอม</span></li>
                        <li><span>ไม่ถึง แต่ซื้อล่าสุดไม่เกิน <b x-text="s.volume_retention_grace_days"></b> วัน</span><span class="tr-pill is-warning">ผ่อนผัน · ยังรับได้</span></li>
                        <li><span>ไม่ถึงทั้งสองข้อ</span><span class="tr-pill is-danger">ไม่ใช้งาน · คอมไหลขึ้นคนที่ใช้งาน</span></li>
                    </ul>
                </div>
            </div>

            {{-- ===== ค่าธรรมเนียมย้ายทีม (ข้อ 13 เจ้าของตัดสิน 2026-12-19 — เดิม 100 บาทตายตัว) ===== --}}
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-people-arrows"></i> ค่าธรรมเนียมย้ายทีม</span><small>ใช้กับคำขอที่ส่งหลังบันทึก</small></div>
                <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
                    <label class="flex flex-col gap-1.5 min-w-0">
                        <span class="tr-label">ค่าธรรมเนียม (บาท)</span>
                        <input type="number" class="tr-input" x-model.number="s.team_transfer_fee" min="0" max="100000" step="1" inputmode="decimal">
                    </label>
                </div>
            </div>

            {{-- ช่อง "PV ขั้นต่ำเพื่อรับคอม" ถูกถอดออก (2026-12-18) — ไม่มี engine อ่าน min_pv_for_commission และ server ไม่บันทึกค่า
                 ตัวกรองคนที่ได้คอมจริงคือระบบรักษายอดด้านบน --}}

            @if($binaryOn)
                {{-- ===== ไบนารี — แสดงเฉพาะตอนเปิดอยู่ ให้ปิดได้ ===== --}}
                <div class="tr-card tr-card-body">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-code-branch"></i> ระบบไบนารี (เปิดอยู่)</span><small>ไม่ได้อยู่ในแผนปัจจุบัน</small></div>
                    <div class="tr-alert is-warning"><i class="fas fa-triangle-exclamation"></i><div>ระบบตอนนี้ใช้ผังผู้บริโภค (PV) + ผังผู้บริหาร (GP) — แนะนำให้ปิดไบนารี ปิดแล้วการ์ดนี้จะหายไป</div></div>
                    <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px] mt-3"><input type="checkbox" x-model="s.binary_enabled"><span>เปิดไบนารี</span></label>
                    <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]" x-show="s.binary_enabled">
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คอมจับคู่ (%)</span>
                            <input type="number" class="tr-input" x-model.number="s.binary_match_commission" min="0" max="100" step="0.5">
                        </label>
                        <label class="flex flex-col gap-1.5 min-w-0">
                            <span class="tr-label">คอมต่อคู่ (บาท)</span>
                            <input type="number" class="tr-input" x-model.number="s.binary_pair_commission" min="0" max="100000" step="1">
                        </label>
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-2">
                <button type="button" class="tr-btn tr-btn-primary" @click="save()" :disabled="saving">
                    <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                    <span x-text="saving ? 'กำลังบันทึก…' : 'บันทึกการตั้งค่า'"></span>
                </button>
                <span class="tr-error" x-show="err" x-text="err" x-cloak></span>
                <span class="text-xs text-tr-muted" x-show="savedAt" x-text="'บันทึกแล้ว ' + savedAt" x-cloak></span>
            </div>
        </div>

        {{-- ===== ข้าง: ทางลัด ===== --}}
        <div class="flex flex-col gap-4 min-w-0">
            <div class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-crown"></i> ผังผู้บริหาร</span></div>
                <p class="text-xs text-tr-muted">ค่าบริหารสายงานของนักธุรกิจมาจาก GP ของออเดอร์ ค่าเที่ยวไรเดอร์ และค่าหิ้ว แบ่งตามสัดส่วนแพลตฟอร์ม · CEO · คีย์แมน · ผังผู้บริหาร 20 ชั้น — ตั้งที่หน้าแบ่ง GP</p>
                <div class="flex flex-wrap gap-2 mt-3">
                    <a class="tr-btn tr-btn-sm" href="{{ route('admin.pricing.gp-split') }}"><i class="fas fa-sliders"></i> แบ่ง GP</a>
                    <a class="tr-btn tr-btn-sm" href="{{ route('admin.mlm.genealogy.management') }}"><i class="fas fa-crown"></i> ดูผังผู้บริหาร</a>
                </div>
            </div>
            <div class="tr-card tr-card-body">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-bolt"></i> ทางลัด</span></div>
                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted">
                    <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.reports.dashboard') }}"><i class="fas fa-chart-pie"></i> แดชบอร์ดสายงาน</a></li>
                    <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.members.index') }}"><i class="fas fa-users"></i> สมาชิก · ตั้งระดับสมาชิก</a></li>
                    <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.commissions.index') }}"><i class="fas fa-money-bill-wave"></i> คอมมิชชั่น PV</a></li>
                    <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.product-pv.index') }}"><i class="fas fa-gem"></i> PV สินค้า</a></li>
                    <li><a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" href="{{ route('admin.mlm.calculator') }}"><i class="fas fa-calculator"></i> เครื่องคิดเลขคอม PV</a></li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    /**
     * หน้าตั้งค่าระบบสายงาน — ค่าเริ่มต้นมาจาก server (ไม่มีช่วงที่ค่าในหน้ายังไม่ตรงของจริง)
     * ค่าที่ว่าง/ไม่มีในระบบเท่านั้นที่ใช้ค่าเริ่มต้น — ค่า 0 ที่ตั้งไว้คงเป็น 0
     */
    function mldSettings(cfg) {
        const init = cfg.initial || {};
        const has = (v) => v !== null && v !== undefined && v !== '';
        const numOr = (v, d) => (has(v) && Number.isFinite(parseFloat(v))) ? parseFloat(v) : d;
        const numOrNull = (v) => numOr(v, null);
        const boolOr = (v, d) => {
            if (!has(v)) return d;
            if (typeof v === 'boolean') return v;
            return ['1', 'true', 'on', 'yes'].includes(String(v).toLowerCase());
        };

        // อัตราต่อชั้น — unilevel_levels [{level, percentage}] คือของจริงที่ engine อ่าน
        let levels = [];
        if (Array.isArray(init.unilevel_levels) && init.unilevel_levels.length) {
            levels = init.unilevel_levels
                .slice()
                .sort((a, b) => (parseInt(a.level) || 0) - (parseInt(b.level) || 0))
                .map(l => numOr(l.percentage, 0));
        } else if (has(init.unilevel_percentages)) {
            try {
                const parsed = typeof init.unilevel_percentages === 'string' ? JSON.parse(init.unilevel_percentages) : init.unilevel_percentages;
                if (Array.isArray(parsed)) levels = parsed.map(v => numOr(v, 0));
            } catch (e) { levels = []; }
        }
        if (!levels.length) levels = [5, 3, 2, 1, 1];
        // ผังผู้บริโภคจ่ายลึกสุด cfg.maxLevels ชั้น (server ตอบ 422 ถ้าส่งเกิน) — ค่าเก่าที่เกินตัดทิ้ง
        levels = levels.slice(0, cfg.maxLevels);

        let strategy = init.auto_placement_strategy || init.auto_placement_type || 'balanced';
        if (strategy === 'left_to_right') strategy = 'left_first';

        return {
            cfg,
            levels,
            s: {
                // ไบนารี — ส่งค่าเดิมกลับไป (ไม่มีค่า = null → server ไม่เขียน)
                binary_enabled: boolOr(init.binary_enabled, false),
                binary_match_commission: numOrNull(has(init.binary_match_percentage) ? init.binary_match_percentage : init.binary_match_commission),
                binary_pair_commission: numOrNull(init.binary_pair_commission),
                auto_placement_type: strategy,
                auto_placement: boolOr(has(init.auto_placement_enabled) ? init.auto_placement_enabled : init.auto_placement, true),
                unilevel_enabled: boolOr(init.unilevel_enabled, true),
                unilevel_levels: levels.length,
                unilevel_max_width: numOr(init.unilevel_max_width, 0),
                // ค่าแนะนำตรงจ่ายเมื่อทั้งสองคีย์เปิด (MlmReferralBonusService)
                genealogy_enabled: boolOr(init.genealogy_enabled, true) && boolOr(init.direct_referral_bonus_enabled, true),
                direct_referral_commission: numOr(has(init.direct_referral_bonus_percentage) ? init.direct_referral_bonus_percentage : init.direct_referral_commission, 0),
                direct_referral_bonus_type: init.direct_referral_bonus_type === 'percentage' ? 'percentage' : 'fixed',
                direct_referral_bonus_amount: numOr(init.direct_referral_bonus_amount, 0),
                commission_per_pv: numOr(init.commission_per_pv, 1),
                global_pv_rate: numOr(init.global_pv_rate, 1),
                volume_retention_enabled: boolOr(init.volume_retention_enabled, true),
                volume_retention_monthly_pv: numOr(init.volume_retention_monthly_pv, 0),
                volume_retention_grace_days: numOr(init.volume_retention_grace_days, 0),
                team_transfer_fee: numOr(init.team_transfer_fee, @js(\App\Services\MlmTeamTransferService::DEFAULT_TRANSFER_FEE)),
            },
            saving: false,
            err: '',
            savedAt: '',

            // ===== คำนวณสรุป =====
            cpv() { return numOr(this.s.commission_per_pv, 0); },
            uniTotal() { return this.s.unilevel_enabled ? this.levels.reduce((t, v) => t + (parseFloat(v) || 0), 0) : 0; },
            total() {
                let pvBased = this.uniTotal();
                if (this.cfg.binaryOn && this.s.binary_enabled) pvBased += numOr(this.s.binary_match_commission, 0);
                const direct = (this.s.genealogy_enabled && this.s.direct_referral_bonus_type === 'percentage') ? numOr(this.s.direct_referral_commission, 0) : 0;
                return pvBased * this.cpv() + direct;
            },
            tone() {
                const t = this.total(), m = parseFloat(this.cfg.max) || 0;
                if (m > 0 && t > m) return 'bad';
                if (m > 0 && t > m * 0.8) return 'warn';
                return 'ok';
            },
            barWidth() { const m = parseFloat(this.cfg.max) || 0; return m > 0 ? Math.min(100, (this.total() / m) * 100).toFixed(1) : 0; },
            resizeLevels() {
                const n = Math.max(1, Math.min(this.cfg.maxLevels, parseInt(this.s.unilevel_levels) || 1));
                const next = this.levels.slice(0, n);
                while (next.length < n) next.push(0);
                this.levels = next;
            },
            num(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
            pct(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
            csrf() { return document.querySelector('meta[name="csrf-token"]').content; },
            notify(type, message) { this.$dispatch('notify', { type, message }); },

            // ===== บันทึก =====
            async save() {
                if (this.saving) return;
                this.err = '';
                this.saving = true;
                try {
                    const res = await fetch(this.cfg.urls.save, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                        body: JSON.stringify({
                            ...this.s,
                            unilevel_levels: this.levels.length,
                            unilevel_percentages: JSON.stringify(this.levels.map(v => parseFloat(v) || 0)),
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        const first = data.errors ? Object.values(data.errors)[0] : null;
                        throw new Error(data.error || (first && first[0]) || 'บันทึกไม่สำเร็จ กรุณาลองใหม่');
                    }
                    this.savedAt = new Date().toLocaleTimeString('th-TH', { hour: '2-digit', minute: '2-digit' });
                    this.notify('success', 'บันทึกการตั้งค่าแล้ว');
                } catch (e) {
                    // fetch ล้มระดับเครือข่าย = TypeError ข้อความอังกฤษจากเบราว์เซอร์ → แสดงข้อความไทยแทน
                    this.err = (e instanceof TypeError || !(e && e.message)) ? 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ ยังไม่ได้บันทึก กรุณาลองใหม่' : e.message;
                    this.notify('error', this.err);
                } finally {
                    this.saving = false;
                }
            },
        };
    }
</script>
@endpush
