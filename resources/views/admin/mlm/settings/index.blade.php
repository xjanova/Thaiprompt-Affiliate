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

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@section('content')
<div class="mld" x-data="mldSettings(@js([
        'initial' => $initial,
        'binaryOn' => $binaryOn,
        'max' => $maxCommissionPercentage,
        'urls' => [
            'save' => route('admin.mlm.settings.update-placement'),
            'rebuildStatus' => route('admin.mlm.settings.rebuild-status'),
            'startRebuild' => route('admin.mlm.settings.start-rebuild'),
            'cancelRebuild' => route('admin.mlm.settings.cancel-rebuild'),
        ],
    ]))">

    {{-- ===== หัวหน้า ===== --}}
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ตั้งค่า</div>
            <h1 class="mld-title">ตั้งค่าระบบสายงาน ⚙️</h1>
            <p class="mld-sub">อัตราคอม PV ของผังผู้บริโภค · ค่าแนะนำตรง · ระบบรักษายอด — ระบบใช้แผนคอมมิชชันเดียวทั้งระบบ ส่วนค่าบริหารสายงานของผังผู้บริหาร (จาก GP) ตั้งที่หน้าแบ่ง GP</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.calculator') }}" class="tp-btn"><i class="fas fa-calculator"></i> เครื่องคิดเลขคอม PV</a>
            <a href="{{ route('admin.pricing.gp-split') }}" class="tp-btn"><i class="fas fa-crown"></i> แบ่ง GP · ผังผู้บริหาร</a>
        </div>
    </div>

    @foreach(['info' => 'warn', 'success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : ($tone === 'bad' ? 'fa-circle-exclamation' : 'fa-circle-info') }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    {{-- ===== สรุปสัดส่วนคอม ===== --}}
    <div class="tp-card mld-card">
        <div class="mld-h">
            <span><i class="fas fa-gauge-high"></i> สัดส่วนคอมรวมเทียบเพดาน</span>
            <small x-text="pct(total()) + '% จากเพดาน ' + pct(cfg.max) + '%'"></small>
        </div>
        <div class="mld-bar" :class="{ 'is-warn': tone() === 'warn', 'is-bad': tone() === 'bad' }"><span :style="'--p:' + barWidth() + '%'"></span></div>
        <div class="mld-strip">
            <span>คอม PV ผังผู้บริโภค <b x-text="pct(uniTotal() * cpv()) + '%'"></b></span>
            <span>ค่าแนะนำตรง <b x-text="s.genealogy_enabled && s.direct_referral_bonus_type === 'percentage' ? pct(s.direct_referral_commission) + '%' : (s.genealogy_enabled ? '฿' + num(s.direct_referral_bonus_amount) + '/ออเดอร์' : 'ปิด')"></b></span>
            <template x-if="cfg.binaryOn"><span>ไบนารี <b x-text="s.binary_enabled ? pct(s.binary_match_commission * cpv()) + '%' : 'ปิด'"></b></span></template>
        </div>
        <p class="mld-alert mld-alert--bad mld-gap-t" x-show="tone() === 'bad'" x-cloak><i class="fas fa-triangle-exclamation"></i> คอมรวมเกินเพดาน — ลดอัตราต่อชั้นหรือคอมต่อ PV ลง (ระบบอาจไม่ยอมบันทึก)</p>
    </div>

    <div class="mld-gp">
        <div class="mld-col">
            {{-- ===== คอม PV ผังผู้บริโภค (ยูนิเลเวล) ===== --}}
            <div class="tp-card mld-card mld-card--pv">
                <div class="mld-h"><span><i class="fas fa-leaf"></i> คอม PV ผังผู้บริโภค</span><small>ยูนิเลเวล · จ่ายตามชั้น</small></div>
                <label class="mld-check"><input type="checkbox" x-model="s.unilevel_enabled"><span>เปิดจ่ายคอม PV ตามชั้น</span></label>

                <div class="mld-form mld-gap-t">
                    <label class="mld-field">
                        <span class="mld-label">จ่ายลึกกี่ชั้น</span>
                        <select class="mld-input" x-model.number="s.unilevel_levels" @change="resizeLevels()" :disabled="!s.unilevel_enabled">
                            @for($i = 1; $i <= 10; $i++)
                                <option value="{{ $i }}">{{ $i }} ชั้น</option>
                            @endfor
                        </select>
                        <span class="mld-hint" x-show="s.unilevel_levels > {{ $consumerLevels }}" x-cloak>ระบบจ่ายถึงชั้นที่ตั้ง แต่หน้าผังผู้บริโภคแสดงลึกสุด {{ $consumerLevels }} ชั้น</span>
                    </label>
                    <label class="mld-field">
                        <span class="mld-label">ลูกทีมตรงสูงสุดต่อคน</span>
                        <input type="number" class="mld-input" x-model.number="s.unilevel_max_width" min="0" max="100" step="1" :disabled="!s.unilevel_enabled">
                        <span class="mld-hint" x-text="s.unilevel_max_width > 0 ? 'ครบ ' + s.unilevel_max_width + ' คนแล้ว คนใหม่ที่ใช้รหัสเขาจะไหลไปอยู่ใต้ลูกทีมที่ยังมีที่ว่าง' : '0 = ไม่จำกัด ทุกคนอยู่ใต้ผู้แนะนำตรง'"></span>
                    </label>
                </div>

                <div class="mld-sublbl mld-gap-t">อัตราคอมต่อชั้น (% ของกองคอม)</div>
                <div class="mld-form">
                    <template x-for="(p, i) in levels" :key="i">
                        <label class="mld-field">
                            <span class="mld-label" x-text="'ชั้น ' + (i + 1)"></span>
                            <input type="number" class="mld-input" x-model.number="levels[i]" min="0" max="100" step="0.5" inputmode="decimal" :disabled="!s.unilevel_enabled">
                        </label>
                    </template>
                </div>
                <p class="mld-muted mld-gap-t">รวมทุกชั้น <b x-text="pct(uniTotal()) + '%'"></b> × คอมต่อ PV ฿<span x-text="num(cpv())"></span> = <b x-text="pct(uniTotal() * cpv()) + '%'"></b> ของยอด PV</p>

                {{-- จัดเรียงผังใหม่ --}}
                <div class="mld-note">
                    <i class="fas fa-sitemap"></i>
                    <div class="mld-check__txt">
                        <b>จัดเรียงผังผู้บริโภคใหม่</b>
                        <span>วางทุกคนใหม่ตามผู้แนะนำจริงและความกว้างที่ตั้งไว้ — ชั้นของสมาชิกอาจเปลี่ยน คอมครั้งต่อไปจะคิดตามชั้นใหม่ · ทำงานต่อแม้ปิดหน้านี้</span>
                        <template x-if="task && task.status === 'running'">
                            <div class="mld-gap-t">
                                <div class="mld-bar"><span :style="'--p:' + (task.progress_percentage || 0) + '%'"></span></div>
                                <span x-text="'กำลังจัดเรียง ' + (task.processed_items || 0) + ' / ' + (task.total_items || 0) + ' คน' + (task.failed_items > 0 ? ' · ไม่สำเร็จ ' + task.failed_items : '')"></span>
                            </div>
                        </template>
                        <span class="y" x-show="task && task.status === 'completed'" x-text="task && task.completed_at ? 'จัดเรียงเสร็จเมื่อ ' + new Date(task.completed_at).toLocaleString('th-TH') : ''"></span>
                        <span class="n" x-show="task && task.status === 'failed'" x-text="task ? ('จัดเรียงไม่สำเร็จ' + (task.error_message ? ': ' + task.error_message : '')) : ''"></span>
                    </div>
                    <div class="mld-actions">
                        <button type="button" class="tp-btn tp-btn-sm" @click="startRebuild()" :disabled="rebuildBusy || (task && task.status === 'running')">
                            <i class="fas" :class="task && task.status === 'running' ? 'fa-spinner fa-spin' : 'fa-rotate'"></i>
                            <span x-text="task && task.status === 'running' ? 'กำลังจัดเรียง…' : 'จัดเรียงใหม่'"></span>
                        </button>
                        <button type="button" class="tp-btn tp-btn-sm" x-show="task && task.status === 'running'" @click="cancelRebuild()" :disabled="rebuildBusy"><i class="fas fa-stop"></i> หยุด</button>
                    </div>
                </div>
            </div>

            {{-- ===== PV ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-coins"></i> PV และกองคอม</span></div>
                <div class="mld-form">
                    <label class="mld-field">
                        <span class="mld-label">คอมต่อ 1 PV (บาท)</span>
                        <input type="number" class="mld-input" x-model.number="s.commission_per_pv" min="0" max="1000" step="0.01" inputmode="decimal">
                        <span class="mld-hint">1 PV = กองคอมกี่บาท ก่อนแบ่งตามอัตราต่อชั้น</span>
                    </label>
                    <label class="mld-field">
                        <span class="mld-label">PV ต่อยอดขาย 1 บาท</span>
                        <input type="number" class="mld-input" x-model.number="s.global_pv_rate" min="0.01" max="1000" step="0.01" inputmode="decimal">
                        <span class="mld-hint">ใช้กับสินค้าที่ไม่ได้กำหนด PV เอง: PV = ยอดขาย × ค่านี้ · <a class="mld-link" href="{{ route('admin.mlm.product-pv.index') }}">PV สินค้า</a></span>
                    </label>
                </div>
                <p class="mld-note"><i class="fas fa-calculator"></i> ตัวอย่าง: สินค้า 100 PV → กองคอม <b x-text="'฿' + num(100 * cpv())"></b> → ชั้น 1 ได้ <b x-text="'฿' + num(100 * cpv() * (parseFloat(levels[0]) || 0) / 100)"></b></p>
            </div>

            {{-- ===== ค่าแนะนำตรง ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-user-plus"></i> ค่าแนะนำตรง</span><small>จ่ายผู้แนะนำจริงคนเดียว ไม่ไหลตามผัง</small></div>
                <label class="mld-check"><input type="checkbox" x-model="s.genealogy_enabled"><span>เปิดจ่ายค่าแนะนำตรง</span></label>
                <div x-show="s.genealogy_enabled" x-cloak class="mld-gap-t">
                    <div class="mld-radio-cards">
                        <label class="mld-radio-card">
                            <input type="radio" value="percentage" x-model="s.direct_referral_bonus_type">
                            <span><b>เปอร์เซ็นต์</b><small>% ของยอดสั่งซื้อ</small></span>
                        </label>
                        <label class="mld-radio-card">
                            <input type="radio" value="fixed" x-model="s.direct_referral_bonus_type">
                            <span><b>จำนวนคงที่</b><small>บาทต่อออเดอร์ที่ชำระแล้ว</small></span>
                        </label>
                    </div>
                    <div class="mld-form mld-gap-t">
                        <label class="mld-field" x-show="s.direct_referral_bonus_type === 'percentage'">
                            <span class="mld-label">ค่าแนะนำตรง (%)</span>
                            <input type="number" class="mld-input" x-model.number="s.direct_referral_commission" min="0" max="100" step="0.5" inputmode="decimal">
                        </label>
                        <label class="mld-field" x-show="s.direct_referral_bonus_type === 'fixed'">
                            <span class="mld-label">ค่าแนะนำตรง (บาท/ออเดอร์)</span>
                            <input type="number" class="mld-input" x-model.number="s.direct_referral_bonus_amount" min="0" max="100000" step="1" inputmode="decimal">
                        </label>
                    </div>
                </div>
            </div>

            {{-- ===== รักษายอด ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-heart-pulse"></i> ระบบรักษายอด</span><small>PV ส่วนตัวรายเดือน</small></div>
                <label class="mld-check"><input type="checkbox" x-model="s.volume_retention_enabled"><span>ต้องมี PV ตามเกณฑ์จึงรับคอมได้</span></label>
                <div x-show="s.volume_retention_enabled" x-cloak>
                    <div class="mld-form mld-gap-t">
                        <label class="mld-field">
                            <span class="mld-label">PV ขั้นต่ำต่อเดือน</span>
                            <input type="number" class="mld-input" x-model.number="s.volume_retention_monthly_pv" min="0" max="1000000" step="10" inputmode="decimal">
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">ผ่อนผันหลังซื้อครั้งล่าสุด (วัน)</span>
                            <input type="number" class="mld-input" x-model.number="s.volume_retention_grace_days" min="0" max="90" step="1" inputmode="numeric">
                        </label>
                    </div>
                    <ul class="mld-rows mld-gap-t">
                        <li><span>PV เดือนนี้ ≥ <b x-text="num(s.volume_retention_monthly_pv)"></b></span><span class="mld-tag mld-tag--ok">ใช้งาน · รับคอม</span></li>
                        <li><span>ไม่ถึง แต่ซื้อล่าสุดไม่เกิน <b x-text="s.volume_retention_grace_days"></b> วัน</span><span class="mld-tag mld-tag--warn">ผ่อนผัน · ยังรับได้</span></li>
                        <li><span>ไม่ถึงทั้งสองข้อ</span><span class="mld-tag mld-tag--bad">ไม่ใช้งาน · คอมไหลขึ้นคนที่ใช้งาน</span></li>
                    </ul>
                </div>
            </div>

            {{-- ===== อื่น ๆ ===== --}}
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-sliders"></i> อื่น ๆ</span></div>
                <div class="mld-form">
                    <label class="mld-field">
                        <span class="mld-label">PV ขั้นต่ำเพื่อรับคอม</span>
                        <input type="number" class="mld-input" x-model.number="s.min_pv_for_commission" min="0" step="10" inputmode="decimal">
                    </label>
                </div>
            </div>

            @if($binaryOn)
                {{-- ===== ไบนารี — แสดงเฉพาะตอนเปิดอยู่ ให้ปิดได้ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-code-branch"></i> ระบบไบนารี (เปิดอยู่)</span><small>ไม่ได้อยู่ในแผนปัจจุบัน</small></div>
                    <div class="mld-alert mld-alert--warn"><i class="fas fa-triangle-exclamation"></i><div>ระบบตอนนี้ใช้ผังผู้บริโภค (PV) + ผังผู้บริหาร (GP) — แนะนำให้ปิดไบนารี ปิดแล้วการ์ดนี้จะหายไป</div></div>
                    <label class="mld-check mld-gap-t"><input type="checkbox" x-model="s.binary_enabled"><span>เปิดไบนารี</span></label>
                    <div class="mld-form" x-show="s.binary_enabled">
                        <label class="mld-field">
                            <span class="mld-label">คอมจับคู่ (%)</span>
                            <input type="number" class="mld-input" x-model.number="s.binary_match_commission" min="0" max="100" step="0.5">
                        </label>
                        <label class="mld-field">
                            <span class="mld-label">คอมต่อคู่ (บาท)</span>
                            <input type="number" class="mld-input" x-model.number="s.binary_pair_commission" min="0" max="100000" step="1">
                        </label>
                    </div>
                </div>
            @endif

            <div class="mld-actions">
                <button type="button" class="tp-btn tp-btn-primary" @click="save()" :disabled="saving">
                    <i class="fas" :class="saving ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                    <span x-text="saving ? 'กำลังบันทึก…' : 'บันทึกการตั้งค่า'"></span>
                </button>
                <span class="mld-err" x-show="err" x-text="err" x-cloak></span>
                <span class="mld-muted" x-show="savedAt" x-text="'บันทึกแล้ว ' + savedAt" x-cloak></span>
            </div>
        </div>

        {{-- ===== ข้าง: ทางลัด ===== --}}
        <div class="mld-col">
            <div class="tp-card mld-card mld-card--mg">
                <div class="mld-h"><span><i class="fas fa-crown"></i> ผังผู้บริหาร</span></div>
                <p class="mld-muted">ค่าบริหารสายงานของนักธุรกิจมาจาก GP ของออเดอร์ แบ่งตามสัดส่วนแพลตฟอร์ม · CEO · คีย์แมน · ผังผู้บริหาร 20 ชั้น — ตั้งที่หน้าแบ่ง GP</p>
                <div class="mld-actions mld-gap-t">
                    <a class="tp-btn tp-btn-sm" href="{{ route('admin.pricing.gp-split') }}"><i class="fas fa-sliders"></i> แบ่ง GP</a>
                    <a class="tp-btn tp-btn-sm" href="{{ route('admin.mlm.genealogy.management') }}"><i class="fas fa-crown"></i> ดูผังผู้บริหาร</a>
                </div>
            </div>
            <div class="tp-card mld-card">
                <div class="mld-h"><span><i class="fas fa-bolt"></i> ทางลัด</span></div>
                <ul class="mld-rows">
                    <li><a class="mld-link" href="{{ route('admin.mlm.reports.dashboard') }}"><i class="fas fa-chart-pie"></i> แดชบอร์ดสายงาน</a></li>
                    <li><a class="mld-link" href="{{ route('admin.mlm.members.index') }}"><i class="fas fa-users"></i> สมาชิก · ตั้งระดับสมาชิก</a></li>
                    <li><a class="mld-link" href="{{ route('admin.mlm.commissions.index') }}"><i class="fas fa-money-bill-wave"></i> คอมมิชชั่น PV</a></li>
                    <li><a class="mld-link" href="{{ route('admin.mlm.product-pv.index') }}"><i class="fas fa-gem"></i> PV สินค้า</a></li>
                    <li><a class="mld-link" href="{{ route('admin.mlm.calculator') }}"><i class="fas fa-calculator"></i> เครื่องคิดเลขคอม PV</a></li>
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
                min_pv_for_commission: numOr(init.min_pv_for_commission, 0),
                commission_per_pv: numOr(init.commission_per_pv, 1),
                global_pv_rate: numOr(init.global_pv_rate, 1),
                volume_retention_enabled: boolOr(init.volume_retention_enabled, true),
                volume_retention_monthly_pv: numOr(init.volume_retention_monthly_pv, 0),
                volume_retention_grace_days: numOr(init.volume_retention_grace_days, 0),
            },
            saving: false,
            err: '',
            savedAt: '',
            task: null,
            rebuildBusy: false,
            poll: null,

            init() { this.checkRebuild(); },
            destroy() { if (this.poll) clearInterval(this.poll); },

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
                const n = Math.max(1, Math.min(10, parseInt(this.s.unilevel_levels) || 1));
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
                    this.err = (e && e.message) ? e.message : 'บันทึกไม่สำเร็จ กรุณาลองใหม่';
                    this.notify('error', this.err);
                } finally {
                    this.saving = false;
                }
            },

            // ===== จัดเรียงผังใหม่ =====
            async checkRebuild() {
                try {
                    const res = await fetch(this.cfg.urls.rebuildStatus, { headers: { 'Accept': 'application/json' } });
                    const data = await res.json().catch(() => ({}));
                    if (data.success && data.task) {
                        this.task = data.task;
                        if (this.task.status === 'running') this.startPolling();
                    }
                } catch (e) { /* ไม่มีงานค้าง/เครือข่ายสะดุด — ไม่ต้องแจ้ง */ }
            },
            startPolling() {
                if (this.poll) clearInterval(this.poll);
                this.poll = setInterval(async () => {
                    try {
                        const res = await fetch(this.cfg.urls.rebuildStatus, { headers: { 'Accept': 'application/json' } });
                        const data = await res.json().catch(() => ({}));
                        if (!(data.success && data.task)) return;
                        this.task = data.task;
                        if (this.task.status !== 'running') {
                            clearInterval(this.poll);
                            this.poll = null;
                            if (this.task.status === 'completed') this.notify('success', 'จัดเรียงผังเสร็จแล้ว');
                            if (this.task.status === 'failed') this.notify('error', 'จัดเรียงผังไม่สำเร็จ');
                        }
                    } catch (e) { /* ลองใหม่รอบถัดไป */ }
                }, 2000);
            },
            async startRebuild() {
                if (this.rebuildBusy) return;
                if (!confirm('จัดเรียงผังผู้บริโภคใหม่ทั้งระบบ?\n\n• ย้ายสมาชิกไปตามผู้แนะนำจริงและความกว้างที่ตั้งไว้\n• ชั้นของสมาชิกอาจเปลี่ยน คอมครั้งต่อไปคิดตามชั้นใหม่\n• ทำงานต่อแม้ปิดหน้านี้')) return;
                this.rebuildBusy = true;
                try {
                    const res = await fetch(this.cfg.urls.startRebuild, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() } });
                    const data = await res.json().catch(() => ({}));
                    if (!data.success) throw new Error(data.error || data.message || 'เริ่มจัดเรียงไม่ได้');
                    this.task = data.task;
                    this.notify('success', data.message || 'เริ่มจัดเรียงผังแล้ว');
                    this.startPolling();
                } catch (e) {
                    this.notify('error', (e && e.message) ? e.message : 'เริ่มจัดเรียงไม่ได้');
                } finally {
                    this.rebuildBusy = false;
                }
            },
            async cancelRebuild() {
                if (!this.task || this.rebuildBusy) return;
                if (!confirm('หยุดการจัดเรียงผัง? คนที่ย้ายไปแล้วจะอยู่ตำแหน่งใหม่')) return;
                this.rebuildBusy = true;
                try {
                    const res = await fetch(this.cfg.urls.cancelRebuild, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                        body: JSON.stringify({ task_id: this.task.id }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!data.success) throw new Error(data.error || 'หยุดไม่ได้');
                    this.task = data.task;
                    if (this.poll) { clearInterval(this.poll); this.poll = null; }
                    this.notify('success', 'หยุดการจัดเรียงแล้ว');
                } catch (e) {
                    this.notify('error', (e && e.message) ? e.message : 'หยุดไม่ได้');
                } finally {
                    this.rebuildBusy = false;
                }
            },
        };
    }
</script>
@endpush
