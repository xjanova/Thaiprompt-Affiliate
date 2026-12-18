{{--
    เครื่องคิดเลขแผนปัจจุบัน — ธีม V4
    ข้อมูล: MlmGlobalSettingController@calculator · คำนวณ POST admin.mlm.settings.preview-calculation (สูตรเดียวกับระบบจ่ายจริง ไม่บันทึกอะไร)
    - คอม PV ผังผู้บริโภค: ชั้น 1–5 ตาม ConsumerTreeReadService::rates() × ตัวคูณยศของผู้รับ
    - แบ่งค่า GP ของออเดอร์: แพลตฟอร์ม / CEO / คีย์แมน / ผังผู้บริหาร 20 ชั้น (GpSplitService::config)
    (2026-12-18) รวมกับ claude/Main: ใช้ข้อมูลชุดแผนปัจจุบันแทนชุดเดิม (ยอดขาย × อัตราต่อชั้น + คู่ไบนารี) — Binary เป็นระบบเดิม ไม่อยู่ในหน้านี้
--}}
@extends('layouts.admin-v4')

@section('title', 'เครื่องคิดเลขสายงาน (แผนปัจจุบัน)')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $fmtPct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
    $ratesTotal = (float) collect($consumerRates)->sum('percentage');
    $mgMax = \App\Services\GpSplitService::MAX_LEVELS;
@endphp

@section('content')
<div class="mld" x-data="mldPlanCalc(@js([
        'url' => route('admin.mlm.settings.preview-calculation'),
        'levels' => (int) $maxConsumerLevels,
        'pvRate' => (float) $globalPvRate,
    ]))">

    {{-- ===== หัวหน้า ===== --}}
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · เครื่องคิดเลข</div>
            <h1 class="mld-title">เครื่องคิดเลขสายงาน 🧮</h1>
            <p class="mld-sub">ใส่ยอดขายกับค่า GP ของออเดอร์ แล้วดูว่าคอม PV ผังผู้บริโภค {{ $maxConsumerLevels }} ชั้น และการแบ่ง GP ผังผู้บริหาร {{ $mgMax }} ชั้น จ่ายใครเท่าไร ตามค่าตั้งตอนนี้</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.settings.index') }}" class="tp-btn"><i class="fas fa-sliders"></i> ตั้งค่าคอม PV</a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn"><i class="fas fa-crown"></i> ตั้งการแบ่ง GP</a>
        </div>
    </div>

    {{-- ===== สถานะค่าตั้งที่ทำให้ตัวเลขเป็น 0 / ใช้ไม่ได้ ===== --}}
    @if(! $unilevelEnabled)
        <div class="mld-alert mld-alert--warn">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ตอนนี้ปิดคอม PV ผังผู้บริโภคอยู่ (หน้าตั้งค่าสายงาน) — ยอดคอม PV ในผลลัพธ์จะเป็น 0</div>
        </div>
    @endif
    @if(! $gpConfig['enabled'])
        <div class="mld-alert mld-alert--warn">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ตอนนี้ปิดการแบ่งค่า GP อยู่ — ตัวเลขฝั่ง GP เป็นการจำลองเท่านั้น ยังไม่จ่ายจริง</div>
        </div>
    @endif
    @if($gpConfigErrors !== [])
        <div class="mld-alert mld-alert--bad">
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

    <div class="mld-two">
        {{-- ===== ข้อมูลที่ใช้คำนวณ ===== --}}
        <form class="tp-card mld-card" @submit.prevent="run()" @input="stale = !!res" @change="stale = !!res">
            <div class="mld-h"><span><i class="fas fa-pen-to-square"></i> ข้อมูลที่ใช้คำนวณ</span></div>
            <div class="mld-form">
                <label class="mld-field">
                    <span class="mld-label">ยอดขาย (บาท)</span>
                    <input type="number" class="mld-input" x-model="sales" min="0" step="0.01" inputmode="decimal" placeholder="เช่น 1000" required>
                </label>
                <label class="mld-field">
                    <span class="mld-label">PV ของยอดนี้</span>
                    <input type="number" class="mld-input" x-model="pv" min="0" step="0.01" inputmode="decimal" :placeholder="'เว้นว่าง = ยอดขาย × ' + cfg.pvRate">
                    <span class="mld-hint">สินค้าที่ตั้ง PV เองให้กรอก PV จริง · เว้นว่างใช้อัตรากลาง {{ $fmtPct($globalPvRate) }} PV ต่อบาท</span>
                </label>
                <label class="mld-field">
                    <span class="mld-label">ค่า GP ของออเดอร์ (บาท)</span>
                    <input type="number" class="mld-input" x-model="gp" min="0" step="0.01" inputmode="decimal" placeholder="0">
                    <span class="mld-hint">GP ที่ร้านจ่ายให้แพลตฟอร์มจากออเดอร์นี้ (ไม่ใช่ยอดขาย)</span>
                </label>
                <label class="mld-field">
                    <span class="mld-label">ยศของผู้รับคอม PV</span>
                    <select class="mld-input" x-model="mult">
                        <option value="1">ไม่มียศ (×1)</option>
                        @foreach($ranks as $rank)
                            <option value="{{ (float) $rank->bonus_multiplier }}">{{ $rank->name }} (×{{ $fmtPct($rank->bonus_multiplier) }})</option>
                        @endforeach
                    </select>
                    <span class="mld-hint">คอม PV แต่ละชั้นคูณด้วยยศของคนที่ได้รับเอง (สูงสุด ×{{ $fmtPct($maxRankMultiplier) }})</span>
                </label>
            </div>

            <div class="mld-field mld-gap-t">
                <span class="mld-label">จำนวนคนในแต่ละชั้น (ไม่บังคับ)</span>
                <div class="mld-form">
                    <template x-for="lv in cfg.levels" :key="lv">
                        <label class="mld-field">
                            <span class="mld-hint" x-text="'ชั้น ' + lv"></span>
                            <input type="number" class="mld-input" x-model="counts[lv - 1]" min="0" step="1" inputmode="numeric" placeholder="—">
                        </label>
                    </template>
                </div>
                <span class="mld-hint">สมมติว่าทุกคนในชั้นซื้อยอดนี้ 1 ครั้ง → ดูว่าผู้รับได้รวมเท่าไร</span>
            </div>

            <p class="mld-err" x-show="err" x-text="err" x-cloak></p>
            <div class="mld-actions mld-gap-t">
                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-calculator'"></i>
                    <span x-text="busy ? 'กำลังคำนวณ…' : 'คำนวณ'"></span>
                </button>
            </div>
        </form>

        {{-- ===== ค่าตั้งตอนนี้ (เห็นได้โดยไม่ต้องกดคำนวณ) ===== --}}
        <div class="mld-col">
            <div class="tp-card mld-card mld-card--pv">
                <div class="mld-h"><span><i class="fas fa-leaf"></i> อัตราคอม PV ผังผู้บริโภค</span><small>รวม {{ $fmtPct($ratesTotal) }}%</small></div>
                @if($consumerRates === [])
                    <p class="mld-empty">ยังไม่ได้ตั้ง % คอมต่อชั้น — ไปตั้งที่ <a class="mld-link" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่าสายงาน</a></p>
                @else
                    <ul class="mld-rows">
                        @foreach($consumerRates as $row)
                            <li><span>ชั้น {{ $row['level'] }}</span><span class="amt">{{ $fmtPct($row['percentage']) }}%</span></li>
                        @endforeach
                    </ul>
                @endif
                <div class="mld-strip">
                    <span>คอมต่อ 1 PV <b>฿{{ $fmtPct($commissionPerPv) }}</b></span>
                    <span>อัตรา PV <b>{{ $fmtPct($globalPvRate) }} ต่อบาท</b></span>
                </div>
            </div>

            <div class="tp-card mld-card mld-card--mg">
                <div class="mld-h"><span><i class="fas fa-crown"></i> การแบ่งค่า GP</span><small>{{ $gpConfig['enabled'] ? 'เปิดอยู่' : 'ปิดอยู่' }}</small></div>
                <ul class="mld-rows">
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
        <div class="mld-panel mld-gap-t">
            <p class="mld-note" x-show="stale"><i class="fas fa-rotate"></i> ข้อมูลเปลี่ยนแล้ว — กดคำนวณอีกครั้งเพื่อดูผลใหม่</p>

            {{-- --- คอม PV ผังผู้บริโภค --- --}}
            <div class="mld-kpis">
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-coins"></i></div>
                    <div><div class="mld-kpi__lbl">PV ของยอดนี้</div><div class="mld-kpi__val" x-text="num(res.pv)"></div></div>
                </div>
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-medal"></i></div>
                    <div>
                        <div class="mld-kpi__lbl">ตัวคูณยศที่ใช้</div>
                        <div class="mld-kpi__val" x-text="'×' + num(res.rank_multiplier)"></div>
                        <div class="mld-kpi__sub" x-show="res.rank_multiplier_capped" x-text="'ถูกจำกัดที่ ×' + num(res.max_rank_multiplier)"></div>
                    </div>
                </div>
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-hand-holding-dollar"></i></div>
                    <div>
                        <div class="mld-kpi__lbl">คอม PV รวมต่อ 1 ยอดซื้อ</div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.consumer.per_sale_total)"></div>
                        <div class="mld-kpi__sub" x-show="res.consumer.team_total !== null" x-text="'รวมจากทีมตามจำนวนคนที่กรอก ฿' + money(res.consumer.team_total)"></div>
                    </div>
                </div>
            </div>

            <div class="tp-card mld-card mld-card--pv">
                <div class="mld-h">
                    <span><i class="fas fa-gauge-high"></i> คอม PV เทียบเพดานต่อออเดอร์</span>
                    <small x-text="pct(res.consumer.percent_of_pool) + '% ของกอง PV (฿' + money(res.consumer.pv_pool) + ') · เพดาน ' + pct(res.consumer.max_commission_percentage) + '%'"></small>
                </div>
                <div class="mld-bar" :class="res.consumer.is_over_budget ? 'is-bad' : 'is-pv'">
                    <span :style="'--p:' + budgetWidth() + '%'"></span>
                </div>
                <p class="mld-err" x-show="res.consumer.is_over_budget">เกินเพดาน — ระบบจะลดยอดลงตอนจ่ายจริง ควรลด % ต่อชั้นที่หน้าตั้งค่า</p>
                <p class="mld-note" x-show="!res.unilevel_enabled"><i class="fas fa-power-off"></i> ปิดคอม PV ผังผู้บริโภคอยู่ — ยอดผู้รับเป็น 0 ทุกชั้น</p>

                <div class="mld-scroll mld-gap-t">
                    <table class="mld-table">
                        <thead>
                            <tr><th>ชั้น</th><th class="r">%</th><th class="r">ฐาน (ก่อนคูณยศ)</th><th class="r">ผู้รับได้</th><th class="r">จำนวนคน</th><th class="r">รวมทั้งชั้น</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="row in res.consumer.levels" :key="row.level">
                                <tr>
                                    <td x-text="'ชั้น ' + row.level"></td>
                                    <td class="r" x-text="pct(row.percentage) + '%'"></td>
                                    <td class="r" x-text="'฿' + money(row.base_amount)"></td>
                                    <td class="r">
                                        <b x-text="'฿' + money(row.amount)"></b>
                                        <span class="mld-tag mld-tag--warn" x-show="row.capped">ติดเพดานต่อชั้น</span>
                                    </td>
                                    <td class="r" x-text="row.downline_count ?? '—'"></td>
                                    <td class="r" x-text="row.level_total !== null ? '฿' + money(row.level_total) : '—'"></td>
                                </tr>
                            </template>
                            <tr x-show="!res.consumer.levels.length"><td colspan="6" class="mld-empty">ยังไม่ได้ตั้ง % คอมต่อชั้น</td></tr>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="3"><b>รวมต่อ 1 ยอดซื้อ</b></td><td class="r"><b x-text="'฿' + money(res.consumer.per_sale_total)"></b></td><td></td><td class="r"><b x-text="res.consumer.team_total !== null ? '฿' + money(res.consumer.team_total) : '—'"></b></td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            {{-- --- แบ่งค่า GP --- --}}
            <div class="mld-kpis">
                <div class="tp-card mld-kpi mld-tree-mg">
                    <div class="mld-kpi__ic"><i class="fas fa-building"></i></div>
                    <div>
                        <div class="mld-kpi__lbl" x-text="'แพลตฟอร์ม ' + pct(res.gp.platform.percent) + '%'"></div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.gp.platform.amount)"></div>
                        <div class="mld-kpi__sub">รวมเศษสตางค์ที่ปัดลง</div>
                    </div>
                </div>
                <div class="tp-card mld-kpi mld-tree-mg">
                    <div class="mld-kpi__ic"><i class="fas fa-user-tie"></i></div>
                    <div>
                        <div class="mld-kpi__lbl" x-text="'CEO ' + pct(res.gp.ceo.percent) + '%'"></div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.gp.ceo.amount)"></div>
                        <div class="mld-kpi__sub" x-show="!res.gp.ceo.assigned">ยังไม่ได้ตั้ง CEO → กระเป๋ากลาง</div>
                    </div>
                </div>
                <div class="tp-card mld-kpi mld-tree-mg">
                    <div class="mld-kpi__ic"><i class="fas fa-key"></i></div>
                    <div>
                        <div class="mld-kpi__lbl" x-text="'คีย์แมน ' + pct(res.gp.keymen.percent) + '%'"></div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.gp.keymen.amount)"></div>
                        <div class="mld-kpi__sub" x-text="res.gp.keymen.count > 0 ? res.gp.keymen.count + ' คน · คนละ ฿' + money(res.gp.keymen.each) : 'ยังไม่ได้ตั้งคีย์แมน → กระเป๋ากลาง'"></div>
                    </div>
                </div>
                <div class="tp-card mld-kpi mld-tree-mg">
                    <div class="mld-kpi__ic"><i class="fas fa-crown"></i></div>
                    <div>
                        <div class="mld-kpi__lbl" x-text="'ผังผู้บริหาร ' + pct(res.gp.management.percent) + '%'"></div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.gp.management.amount)"></div>
                    </div>
                </div>
            </div>

            <div class="tp-card mld-card mld-card--mg">
                <div class="mld-h"><span><i class="fas fa-sitemap"></i> ผังผู้บริหาร — ยอดต่อชั้น</span><small x-text="'จาก GP ฿' + money(res.gp.gp)"></small></div>
                <template x-if="res.gp.errors.length">
                    <div class="mld-alert mld-alert--bad">
                        <i class="fas fa-circle-exclamation"></i>
                        <ul><template x-for="e in res.gp.errors" :key="e"><li x-text="e"></li></template></ul>
                    </div>
                </template>
                <div class="mld-scroll mld-scroll-y mld-gap-t">
                    <table class="mld-table">
                        <thead>
                            <tr><th>ชั้น</th><th class="r">สัดส่วน</th><th class="r">% ของ GP</th><th class="r">นักธุรกิจชั้นนี้ได้</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="row in res.gp.management.levels" :key="row.level">
                                <tr>
                                    <td x-text="'ชั้น ' + row.level"></td>
                                    <td class="r" x-text="num(row.weight)"></td>
                                    <td class="r" x-text="pct(row.percent_of_gp) + '%'"></td>
                                    <td class="r"><b x-text="'฿' + money(row.amount)"></b></td>
                                </tr>
                            </template>
                            <tr x-show="!res.gp.management.levels.length"><td colspan="4" class="mld-empty">ยังไม่ได้ตั้งสัดส่วนต่อชั้นของผังผู้บริหาร</td></tr>
                        </tbody>
                    </table>
                </div>
                <ul class="mld-rows mld-gap-t">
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
