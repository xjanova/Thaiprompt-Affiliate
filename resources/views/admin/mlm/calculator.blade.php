{{--
    เครื่องคิดเลขคอม PV (ผังผู้บริโภค) — ธีม V4
    ข้อมูล: MlmGlobalSettingController@calculator (อัตราต่อชั้น · อัตรา PV · คอมต่อ PV · เพดาน) · คำนวณ POST admin.mlm.settings.preview-calculation
    (2026-12-18) เขียนใหม่: เดิมเป็น v3 ฝังเพดาน 50% ในหน้า (ค่าจริงคือ max_commission_percentage) และมีช่องคู่ไบนารีทั้งที่ระบบปิดไบนารี
    ค่าบริหารสายงานของผังผู้บริหารมาจาก GP คิดแยก ไม่อยู่ในหน้านี้
--}}
@extends('layouts.admin-v4')

@section('title', 'เครื่องคิดเลขคอม PV')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $maxLevel = (int) (collect($levels)->max('level') ?? 0);
    $ratesTotal = (float) collect($levels)->sum('percentage');
    $fmtPct = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.') ?: '0';
@endphp

@section('content')
<div class="mld" x-data="mldCalc(@js([
        'url' => route('admin.mlm.settings.preview-calculation'),
        'pvRate' => $pvRate,
        'depth' => $maxLevel,
        'binary' => $binaryEnabled,
        'max' => $maxPercent,
    ]))">

    {{-- ===== หัวหน้า ===== --}}
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · เครื่องคิดเลข</div>
            <h1 class="mld-title">เครื่องคิดเลขคอม PV 🧮</h1>
            <p class="mld-sub">ใส่ยอดขาย แล้วดูว่าคอม PV จ่ายให้ผังผู้บริโภคแต่ละชั้นเท่าไร ตามอัตราที่ตั้งไว้ตอนนี้ — ค่าบริหารสายงานของผังผู้บริหารมาจาก GP คิดแยกที่หน้าแบ่ง GP</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.settings.index') }}" class="tp-btn"><i class="fas fa-sliders"></i> ตั้งค่าอัตราคอม PV</a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn"><i class="fas fa-crown"></i> แบ่ง GP · ผังผู้บริหาร</a>
        </div>
    </div>

    @if($levels === [])
        <div class="mld-alert mld-alert--warn">
            <i class="fas fa-triangle-exclamation"></i>
            <div>ยังไม่ได้ตั้งอัตราคอมต่อชั้น — ไปตั้งที่ <a class="mld-link" href="{{ route('admin.mlm.settings.index') }}">ตั้งค่า MLM</a> ก่อน แล้วค่อยกลับมาคำนวณ</div>
        </div>
    @endif

    <div class="mld-two">
        {{-- ===== ข้อมูลที่ใช้คำนวณ ===== --}}
        <form class="tp-card mld-card mld-card--pv" @submit.prevent="run()" @input="stale = !!res">
            <div class="mld-h"><span><i class="fas fa-pen-to-square"></i> ข้อมูลที่ใช้คำนวณ</span></div>
            <div class="mld-form">
                <label class="mld-field">
                    <span class="mld-label">ยอดขาย (บาท)</span>
                    <input type="number" class="mld-input" x-model="sales" min="0" step="0.01" inputmode="decimal" placeholder="เช่น 10000" required>
                </label>
                <label class="mld-field">
                    <span class="mld-label">อัตรา PV (PV ต่อ 1 บาท)</span>
                    <input type="number" class="mld-input" x-model="pvRate" min="0.01" step="0.01" inputmode="decimal">
                    <span class="mld-hint">ค่าตั้งระบบตอนนี้ {{ $fmtPct($pvRate) }}</span>
                </label>
                <label class="mld-field">
                    <span class="mld-label">คิดถึงชั้นที่</span>
                    <select class="mld-input" x-model.number="depth" @disabled($levels === [])>
                        @for($i = 1; $i <= max(1, $maxLevel); $i++)
                            <option value="{{ $i }}">ชั้น {{ $i }}{{ $i === $maxLevel ? ' (ทุกชั้นที่ตั้งไว้)' : '' }}</option>
                        @endfor
                    </select>
                </label>
                @if($binaryEnabled)
                    {{-- ไบนารีเปิดอยู่เท่านั้นจึงมีช่องนี้ --}}
                    <label class="mld-field">
                        <span class="mld-label">จำนวนคู่ไบนารีวันนี้</span>
                        <input type="number" class="mld-input" x-model="pairs" min="0" step="1" inputmode="numeric">
                    </label>
                @endif
            </div>
            <label class="mld-check mld-gap-t">
                <input type="checkbox" x-model="useCaps">
                <span>ใช้เพดานจ่าย{{ $maxPerLevel !== null ? 'ต่อชั้น (฿'.number_format((float) $maxPerLevel, 2).')' : ' (ตอนนี้ไม่ได้ตั้งเพดานต่อชั้น)' }}</span>
            </label>
            <p class="mld-err" x-show="err" x-text="err" x-cloak></p>
            <div class="mld-actions mld-gap-t">
                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy || {{ $levels === [] ? 'true' : 'false' }}">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-calculator'"></i>
                    <span x-text="busy ? 'กำลังคำนวณ…' : 'คำนวณ'"></span>
                </button>
            </div>
        </form>

        {{-- ===== อัตราที่ตั้งไว้ตอนนี้ ===== --}}
        <div class="tp-card mld-card">
            <div class="mld-h"><span><i class="fas fa-layer-group"></i> อัตราคอม PV ที่ตั้งไว้</span><small>รวม {{ $fmtPct($ratesTotal) }}% ของกองคอม</small></div>
            @if($levels === [])
                <p class="mld-empty">ยังไม่มีอัตราต่อชั้น</p>
            @else
                <ul class="mld-rows">
                    @foreach($levels as $row)
                        <li><span>ชั้น {{ $row['level'] }}</span><span class="amt">{{ $fmtPct($row['percentage']) }}%</span></li>
                    @endforeach
                </ul>
            @endif
            <div class="mld-strip">
                <span>คอมต่อ 1 PV <b>฿{{ $fmtPct($commissionPerPv) }}</b></span>
                <span>เพดานคอมรวม <b>{{ $fmtPct($maxPercent) }}%</b></span>
                <span>ไบนารี <b>{{ $binaryEnabled ? 'เปิด' : 'ปิด' }}</b></span>
            </div>
        </div>
    </div>

    {{-- ===== ผลลัพธ์ ===== --}}
    <template x-if="res">
        <div class="mld-panel">
            <p class="mld-note" x-show="stale"><i class="fas fa-rotate"></i> ข้อมูลเปลี่ยนแล้ว — กดคำนวณอีกครั้งเพื่อดูผลใหม่</p>

            <div class="mld-alert" :class="{ 'mld-alert--ok': res.warning_level === 'safe', 'mld-alert--warn': res.warning_level === 'warning', 'mld-alert--bad': res.warning_level === 'danger' }">
                <i class="fas" :class="res.warning_level === 'safe' ? 'fa-circle-check' : 'fa-triangle-exclamation'"></i>
                <div x-text="statusText()"></div>
            </div>

            <div class="mld-kpis">
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-coins"></i></div>
                    <div><div class="mld-kpi__lbl">PV ที่เกิด</div><div class="mld-kpi__val" x-text="num(res.total_pv)"></div></div>
                </div>
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-box-archive"></i></div>
                    <div><div class="mld-kpi__lbl">กองคอม (PV × คอมต่อ PV)</div><div class="mld-kpi__val" x-text="'฿' + money(res.pv_pool)"></div></div>
                </div>
                <div class="tp-card mld-kpi mld-tree-pv">
                    <div class="mld-kpi__ic"><i class="fas fa-hand-holding-dollar"></i></div>
                    <div>
                        <div class="mld-kpi__lbl">คอมที่จ่ายรวม</div>
                        <div class="mld-kpi__val" x-text="'฿' + money(res.total_commission)"></div>
                        <div class="mld-kpi__sub" x-text="pct(res.total_percentage) + '% ของยอดขาย'"></div>
                    </div>
                </div>
            </div>

            <div class="tp-card mld-card">
                <div class="mld-h">
                    <span><i class="fas fa-gauge-high"></i> สัดส่วนคอมเทียบเพดาน</span>
                    <small x-text="pct(res.total_percentage_of_pv) + '% จากเพดาน ' + pct(res.max_commission_percentage) + '%'"></small>
                </div>
                <div class="mld-bar" :class="{ 'is-warn': res.warning_level === 'warning', 'is-bad': res.warning_level === 'danger' }">
                    <span :style="'--p:' + barWidth() + '%'"></span>
                </div>
            </div>

            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-list-ol"></i> รายละเอียดต่อชั้น</span><small x-show="res.constraints_applied > 0" x-text="'ชนเพดาน ' + res.constraints_applied + ' ครั้ง'"></small></div>
                <div class="mld-scroll">
                    <table class="mld-table">
                        <thead>
                            <tr><th>ชั้น</th><th class="r">อัตรา</th><th class="r">ก่อนเพดาน</th><th>เพดานที่ใช้</th><th class="r">จ่ายจริง</th></tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, i) in (res.breakdown || [])" :key="i">
                                <tr>
                                    <td x-text="row.label"></td>
                                    <td class="r" x-text="pct(row.percentage) + '%'"></td>
                                    <td class="r" x-text="'฿' + money(row.amount_before_constraint)"></td>
                                    <td x-text="row.constraint_used || '—'"></td>
                                    <td class="r"><b x-text="'฿' + money(row.final_amount)"></b></td>
                                </tr>
                            </template>
                            <tr x-show="!(res.breakdown || []).length"><td colspan="5" class="mld-empty">ไม่มีชั้นที่ได้คอม</td></tr>
                        </tbody>
                        <tfoot>
                            <tr><td colspan="4"><b>รวม</b></td><td class="r"><b x-text="'฿' + money(res.total_commission)"></b></td></tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection

@push('scripts')
<script>
    /**
     * เครื่องคิดเลขคอม PV — ส่งค่าไปคำนวณที่ server (สูตรเดียวกับระบบจ่ายจริง)
     * กันกดซ้ำด้วย busy · ข้อมูลเปลี่ยนหลังได้ผล = แจ้งว่าผลเก่า
     */
    function mldCalc(cfg) {
        return {
            sales: '',
            pvRate: cfg.pvRate,
            depth: Math.max(1, cfg.depth || 1),
            pairs: 0,
            useCaps: true,
            busy: false,
            stale: false,
            err: '',
            res: null,

            async run() {
                if (this.busy) return;
                const sales = parseFloat(this.sales);
                const rate = parseFloat(this.pvRate);
                if (!(sales > 0)) { this.err = 'กรอกยอดขายมากกว่า 0'; return; }
                if (!(rate > 0)) { this.err = 'อัตรา PV ต้องมากกว่า 0'; return; }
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
                            pv_rate: rate,
                            member_depth: this.depth,
                            binary_pairs: cfg.binary ? (parseInt(this.pairs, 10) || 0) : 0,
                            use_constraints: this.useCaps,
                            check_overpay: true,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        const first = data.errors ? Object.values(data.errors)[0] : null;
                        throw new Error((first && first[0]) || 'คำนวณไม่สำเร็จ กรุณาลองใหม่');
                    }
                    this.res = data;
                    this.stale = false;
                } catch (e) {
                    this.err = (e && e.message) ? e.message : 'คำนวณไม่สำเร็จ กรุณาลองใหม่';
                } finally {
                    this.busy = false;
                }
            },

            statusText() {
                const p = this.pct(this.res.total_percentage_of_pv);
                const m = this.pct(this.res.max_commission_percentage);
                if (this.res.warning_level === 'danger') return 'เกินเพดาน — คอมรวม ' + p + '% ของกองคอม มากกว่าเพดาน ' + m + '% ควรลดอัตราต่อชั้นที่หน้าตั้งค่า';
                if (this.res.warning_level === 'warning') return 'ใกล้เพดาน — คอมรวม ' + p + '% ของกองคอม (เพดาน ' + m + '%)';
                return 'อยู่ในเกณฑ์ — คอมรวม ' + p + '% ของกองคอม (เพดาน ' + m + '%)';
            },
            barWidth() {
                const max = parseFloat(this.res.max_commission_percentage) || 0;
                const p = parseFloat(this.res.total_percentage_of_pv) || 0;
                return max > 0 ? Math.min(100, (p / max) * 100).toFixed(1) : 0;
            },
            num(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
            money(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            pct(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
        };
    }
</script>
@endpush
