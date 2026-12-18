@extends('layouts.admin-v3')

@section('title', 'เครื่องคิดเลข MLM (แผนปัจจุบัน)')

{{--
    เครื่องคิดเลขแผนปัจจุบัน (2026-12-18)
    - คอม PV ผังผู้บริโภค: ชั้น 1–5 ตามอัตราที่ตั้ง (ConsumerTreeReadService::rates) × ตัวคูณยศของผู้รับ
    - แบ่งค่า GP ของออเดอร์: แพลตฟอร์ม / CEO / คีย์แมน / ผังผู้บริหาร 20 ชั้น (GpSplitService::config)
    คำนวณที่ฝั่งเซิร์ฟเวอร์ (admin.mlm.settings.preview-calculation) สูตรเดียวกับระบบจ่ายจริง — หน้านี้ไม่บันทึกอะไร
    Binary เป็นระบบเดิม ไม่อยู่ในเครื่องคิดเลขนี้
--}}

@section('content')
@php
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp
<div x-data="mlmPlanCalculator()" class="space-y-6">
    {{-- Header --}}
    <div class="relative overflow-hidden bg-gradient-to-r from-blue-600 via-indigo-600 to-purple-600 dark:from-blue-800 dark:via-indigo-800 dark:to-purple-800 rounded-2xl shadow-2xl p-8">
        <div class="relative z-10 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-6">
            <div class="flex items-center gap-4">
                <div class="glass-fusion p-4 rounded-2xl">
                    <i class="fas fa-calculator text-4xl text-white drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-4xl font-bold text-white drop-shadow-lg">เครื่องคิดเลข MLM</h1>
                    <p class="text-indigo-100 text-lg mt-1">คอม PV ผังผู้บริโภค {{ $maxConsumerLevels }} ชั้น + แบ่งค่า GP ผังผู้บริหาร ตามค่าตั้งปัจจุบัน</p>
                </div>
            </div>
            <a href="{{ route('admin.mlm.settings.index') }}"
               class="glass-fusion hover:bg-white/20 text-white px-6 py-3 rounded-xl font-semibold transition-all flex items-center gap-2 shadow-lg">
                <i class="fas fa-cog"></i>
                ตั้งค่า MLM
            </a>
        </div>
    </div>

    {{-- คำอธิบายแผน --}}
    <div class="bg-gradient-to-r from-blue-50 to-indigo-50 dark:from-blue-900/20 dark:to-indigo-900/20 border-l-4 border-blue-500 dark:border-blue-400 rounded-xl p-6 shadow-lg">
        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-2">แผนปัจจุบันมี 2 ส่วนแยกกัน</h3>
        <ul class="text-sm text-gray-700 dark:text-gray-300 space-y-1 list-disc list-inside">
            <li><strong>คอม PV ผังผู้บริโภค</strong> — จ่ายจาก PV ของยอดซื้อ ขึ้นไปไม่เกิน {{ $maxConsumerLevels }} ชั้นตามสายผู้แนะนำ · ยอดของแต่ละคนคูณด้วยตัวคูณยศของผู้รับเอง</li>
            <li><strong>แบ่งค่า GP</strong> — เมื่อออเดอร์ส่งสำเร็จ แบ่ง GP เป็น แพลตฟอร์ม {{ $pct($gpConfig['platform_percent']) }}% · CEO {{ $pct($gpConfig['ceo_percent']) }}% · คีย์แมน {{ $pct($gpConfig['keymen_percent']) }}% · ผังผู้บริหาร {{ $pct($gpConfig['management_percent']) }}% (เฉพาะนักธุรกิจ ไม่เกิน {{ \App\Services\GpSplitService::MAX_LEVELS }} ชั้น)</li>
        </ul>
        @if (! $unilevelEnabled)
            <p class="mt-3 text-sm font-semibold text-red-600 dark:text-red-400"><i class="fas fa-exclamation-triangle mr-1"></i> ตอนนี้ปิดคอม PV ผังผู้บริโภคอยู่ (ตั้งค่า MLM) — ยอดคอม PV จะเป็น 0</p>
        @endif
        @if (! $gpConfig['enabled'])
            <p class="mt-3 text-sm font-semibold text-red-600 dark:text-red-400"><i class="fas fa-exclamation-triangle mr-1"></i> ตอนนี้ปิดการแบ่งค่า GP อยู่ — ตัวเลขด้านล่างเป็นการจำลองเท่านั้น</p>
        @endif
        @foreach ($gpConfigErrors as $err)
            <p class="mt-3 text-sm font-semibold text-red-600 dark:text-red-400"><i class="fas fa-exclamation-triangle mr-1"></i> {{ $err }}</p>
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- ข้อมูลที่กรอก --}}
        <div class="glass-fusion dark:bg-gray-800 rounded-2xl shadow-xl p-6 border border-gray-200 dark:border-gray-700 space-y-5">
            <h2 class="text-xl font-bold text-gray-900 dark:text-white flex items-center gap-2">
                <i class="fas fa-sliders-h text-blue-600"></i>
                ข้อมูลการคำนวณ
            </h2>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">ยอดขาย (บาท) <span class="text-red-500">*</span></label>
                <input type="number" x-model.number="form.sales_amount" min="0" step="0.01"
                       class="w-full px-4 py-3 bg-white dark:bg-gray-700 border-2 border-gray-300 dark:border-gray-600 text-gray-900 dark:text-white rounded-xl">
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">PV ของยอดนี้</label>
                <input type="number" x-model="form.pv" min="0" step="0.01"
                       :placeholder="`เว้นว่าง = ยอดขาย × ${pvRate}`"
                       class="w-full px-4 py-3 bg-white dark:bg-gray-700 border-2 border-gray-300 dark:border-gray-600 text-gray-900 dark:text-white rounded-xl">
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">สินค้าที่ตั้ง PV เองให้กรอก PV จริง · เว้นว่างใช้อัตรากลาง {{ $globalPvRate }} PV/บาท</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">ค่า GP ของออเดอร์ (บาท)</label>
                <input type="number" x-model.number="form.gp_amount" min="0" step="0.01" placeholder="0"
                       class="w-full px-4 py-3 bg-white dark:bg-gray-700 border-2 border-gray-300 dark:border-gray-600 text-gray-900 dark:text-white rounded-xl">
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">GP ที่ร้านจ่ายให้แพลตฟอร์มจากออเดอร์นี้ (ไม่ใช่ยอดขาย)</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">ตัวคูณยศของผู้รับ</label>
                <select x-model="form.rank_multiplier"
                        class="w-full px-4 py-3 bg-white dark:bg-gray-700 border-2 border-gray-300 dark:border-gray-600 text-gray-900 dark:text-white rounded-xl">
                    <option value="1">ไม่มียศ (×1)</option>
                    @foreach ($ranks as $rank)
                        <option value="{{ (float) $rank->bonus_multiplier }}">{{ $rank->name }} (×{{ $pct($rank->bonus_multiplier) }})</option>
                    @endforeach
                </select>
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">คอม PV ของแต่ละชั้นคูณด้วยยศของคนที่ได้รับเอง (สูงสุด ×{{ $pct($maxRankMultiplier) }})</p>
            </div>

            <div>
                <label class="block text-sm font-semibold text-gray-700 dark:text-gray-300 mb-2">จำนวนคนในแต่ละชั้น (ไม่บังคับ)</label>
                <div class="grid grid-cols-5 gap-2">
                    <template x-for="lv in maxLevels" :key="lv">
                        <div>
                            <label class="text-xs text-gray-600 dark:text-gray-400 block mb-1" x-text="`ชั้น ${lv}`"></label>
                            <input type="number" min="0" step="1" x-model="form.downline_counts[lv - 1]" placeholder="-"
                                   class="w-full px-2 py-1 border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded text-sm">
                        </div>
                    </template>
                </div>
                <p class="text-xs text-gray-600 dark:text-gray-400 mt-1">สมมติว่าทุกคนในชั้นซื้อยอดนี้ 1 ครั้ง → ดูว่าผู้รับได้รวมเท่าไร</p>
            </div>

            <button type="button" @click="calculate()" :disabled="loading"
                    class="w-full px-6 py-3 bg-blue-600 hover:bg-blue-700 disabled:bg-gray-400 text-white font-bold rounded-xl shadow-lg flex items-center justify-center gap-2">
                <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-calculator'"></i>
                <span x-text="loading ? 'กำลังคำนวณ...' : 'คำนวณ'"></span>
            </button>
            <p x-show="error" x-text="error" class="text-sm text-red-600 dark:text-red-400"></p>
        </div>

        {{-- ผลลัพธ์ --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- คอม PV ผังผู้บริโภค --}}
            <div class="glass-fusion dark:bg-gray-800 rounded-2xl shadow-xl overflow-hidden border border-gray-200 dark:border-gray-700">
                <div class="bg-gradient-to-r from-green-600 to-emerald-600 px-6 py-4">
                    <h2 class="text-xl font-bold text-white flex items-center gap-3">
                        <i class="fas fa-layer-group"></i>
                        คอม PV ผังผู้บริโภค ({{ $maxConsumerLevels }} ชั้น)
                    </h2>
                </div>
                <div class="p-6">
                    {{-- อัตราที่ตั้งไว้ตอนนี้ (แสดงทันทีโดยไม่ต้องกดคำนวณ) --}}
                    <div class="flex flex-wrap gap-2 mb-4 text-xs">
                        @forelse ($consumerRates as $rate)
                            <span class="px-3 py-1 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-300 rounded-lg font-semibold">ชั้น {{ $rate['level'] }}: {{ $pct($rate['percentage']) }}%</span>
                        @empty
                            <span class="text-yellow-600">ยังไม่ได้ตั้ง % คอมต่อชั้นในหน้าตั้งค่า MLM</span>
                        @endforelse
                        <span class="px-3 py-1 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg">{{ $commissionPerPv }} บาท/PV</span>
                    </div>

                    <template x-if="!result">
                        <p class="text-sm text-gray-600 dark:text-gray-400">กรอกยอดขายแล้วกด "คำนวณ"</p>
                    </template>
                    <template x-if="result">
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400">PV</p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="fmt(result.pv)"></p>
                                </div>
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400">บาท/PV</p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="result.commission_per_pv"></p>
                                </div>
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400">ตัวคูณยศ</p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="`×${result.rank_multiplier}`"></p>
                                </div>
                                <div class="p-3 bg-green-50 dark:bg-green-900/20 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400">รวมต่อ 1 ยอดซื้อ</p>
                                    <p class="font-bold text-green-600" x-text="`฿${fmt(result.consumer.per_sale_total)}`"></p>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                            <th class="py-2">ชั้น</th>
                                            <th class="py-2">%</th>
                                            <th class="py-2">ฐาน (ก่อนคูณยศ)</th>
                                            <th class="py-2">ผู้รับได้</th>
                                            <th class="py-2">จำนวนคน</th>
                                            <th class="py-2">รวมทั้งชั้น</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="row in result.consumer.levels" :key="row.level">
                                            <tr class="border-b border-gray-100 dark:border-gray-700 text-gray-900 dark:text-white">
                                                <td class="py-2" x-text="row.level"></td>
                                                <td class="py-2" x-text="`${row.percentage}%`"></td>
                                                <td class="py-2" x-text="`฿${fmt(row.base_amount)}`"></td>
                                                <td class="py-2 font-semibold">
                                                    <span x-text="`฿${fmt(row.amount)}`"></span>
                                                    <span x-show="row.capped" class="text-xs text-yellow-600">(ติดเพดานต่อชั้น)</span>
                                                </td>
                                                <td class="py-2" x-text="row.downline_count ?? '-'"></td>
                                                <td class="py-2" x-text="row.level_total !== null ? `฿${fmt(row.level_total)}` : '-'"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <p x-show="result.consumer.team_total !== null" class="text-sm text-gray-700 dark:text-gray-300">
                                รวมจากทีมตามจำนวนคนที่กรอก: <strong class="text-green-600" x-text="`฿${fmt(result.consumer.team_total)}`"></strong>
                            </p>
                            <p x-show="result.rank_multiplier_capped" class="text-xs text-yellow-600" x-text="`ตัวคูณยศถูกจำกัดที่ ×${result.max_rank_multiplier}`"></p>
                            <div class="p-3 rounded-lg text-sm"
                                 :class="result.consumer.is_over_budget ? 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400' : 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400'">
                                <span x-text="`คอม PV รวม = ${result.consumer.percent_of_pool}% ของกอง PV (฿${fmt(result.consumer.pv_pool)}) · เพดานต่อออเดอร์ ${result.consumer.max_commission_percentage}%`"></span>
                                <span x-show="result.consumer.is_over_budget"> — เกินเพดาน ระบบจะลดยอดลงตอนจ่ายจริง</span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- แบ่งค่า GP --}}
            <div class="glass-fusion dark:bg-gray-800 rounded-2xl shadow-xl overflow-hidden border border-gray-200 dark:border-gray-700">
                <div class="bg-gradient-to-r from-purple-600 to-pink-600 px-6 py-4">
                    <h2 class="text-xl font-bold text-white flex items-center gap-3">
                        <i class="fas fa-user-tie"></i>
                        แบ่งค่า GP (ผังผู้บริหาร)
                    </h2>
                </div>
                <div class="p-6">
                    <template x-if="!result">
                        <p class="text-sm text-gray-600 dark:text-gray-400">กรอกค่า GP แล้วกด "คำนวณ"</p>
                    </template>
                    <template x-if="result">
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400" x-text="`แพลตฟอร์ม ${result.gp.platform.percent}%`"></p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="`฿${fmt(result.gp.platform.amount)}`"></p>
                                </div>
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400" x-text="`CEO ${result.gp.ceo.percent}%`"></p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="`฿${fmt(result.gp.ceo.amount)}`"></p>
                                    <p x-show="!result.gp.ceo.assigned" class="text-xs text-yellow-600">ยังไม่ได้ตั้ง CEO → กระเป๋ากลาง</p>
                                </div>
                                <div class="p-3 bg-gray-50 dark:bg-gray-900/50 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400" x-text="`คีย์แมน ${result.gp.keymen.percent}%`"></p>
                                    <p class="font-bold text-gray-900 dark:text-white" x-text="`฿${fmt(result.gp.keymen.amount)}`"></p>
                                    <p class="text-xs text-gray-600 dark:text-gray-400"
                                       x-text="result.gp.keymen.count > 0 ? `${result.gp.keymen.count} คน · คนละ ฿${fmt(result.gp.keymen.each)}` : 'ยังไม่ได้ตั้งคีย์แมน → กระเป๋ากลาง'"></p>
                                </div>
                                <div class="p-3 bg-purple-50 dark:bg-purple-900/20 rounded-lg">
                                    <p class="text-xs text-gray-600 dark:text-gray-400" x-text="`ผังผู้บริหาร ${result.gp.management.percent}%`"></p>
                                    <p class="font-bold text-purple-600" x-text="`฿${fmt(result.gp.management.amount)}`"></p>
                                </div>
                            </div>

                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-left text-gray-600 dark:text-gray-400 border-b border-gray-200 dark:border-gray-700">
                                            <th class="py-2">ชั้นผังผู้บริหาร</th>
                                            <th class="py-2">สัดส่วน</th>
                                            <th class="py-2">% ของ GP</th>
                                            <th class="py-2">นักธุรกิจชั้นนี้ได้</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="row in result.gp.management.levels" :key="row.level">
                                            <tr class="border-b border-gray-100 dark:border-gray-700 text-gray-900 dark:text-white">
                                                <td class="py-2" x-text="row.level"></td>
                                                <td class="py-2" x-text="row.weight"></td>
                                                <td class="py-2" x-text="`${row.percent_of_gp}%`"></td>
                                                <td class="py-2 font-semibold" x-text="`฿${fmt(row.amount)}`"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <ul class="text-xs text-gray-600 dark:text-gray-400 space-y-1 list-disc list-inside">
                                <li>ชั้น 1 = นักธุรกิจคนแรกเหนือผู้ซื้อ แล้วไล่ขึ้นตามแม่ในผังผู้บริหาร (ผู้บริโภคไม่นับชั้น)</li>
                                <li>ชั้นที่ไม่มีนักธุรกิจจริง หรือผู้รับไม่ active → เงินส่วนนั้นเข้ากระเป๋ากลาง</li>
                                <li>คิดเป็นสตางค์ปัดลง เศษตกแพลตฟอร์ม (เศษจากการหารชั้น <span x-text="`฿${fmt(result.gp.management.rounding_to_central)}`"></span> → กระเป๋ากลาง)</li>
                            </ul>
                            <template x-for="err in result.gp.errors">
                                <p class="text-sm text-red-600 dark:text-red-400" x-text="err"></p>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function mlmPlanCalculator() {
    return {
        maxLevels: {{ (int) $maxConsumerLevels }},
        pvRate: {{ (float) $globalPvRate }},
        form: {
            sales_amount: 1000,
            pv: '',
            gp_amount: 100,
            rank_multiplier: '1',
            downline_counts: [],
        },
        result: null,
        loading: false,
        error: '',

        fmt(v) {
            return Number(v || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        async calculate() {
            this.loading = true;
            this.error = '';
            // ส่งเฉพาะช่องจำนวนคนที่กรอก (ช่องว่าง = null)
            const counts = [];
            for (let i = 0; i < this.maxLevels; i++) {
                const n = parseInt(this.form.downline_counts[i]);
                counts.push(Number.isFinite(n) && n >= 0 ? n : null);
            }
            const hasCounts = counts.some(c => c !== null);
            const pv = parseFloat(this.form.pv);

            try {
                const response = await fetch(@js(route('admin.mlm.settings.preview-calculation')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        sales_amount: parseFloat(this.form.sales_amount) || 0,
                        pv: Number.isFinite(pv) ? pv : null,
                        gp_amount: parseFloat(this.form.gp_amount) || 0,
                        rank_multiplier: parseFloat(this.form.rank_multiplier) || 1,
                        downline_counts: hasCounts ? counts : null,
                    }),
                });
                const data = await response.json();
                if (response.ok && data.success) {
                    this.result = data;
                } else {
                    this.error = data.message || 'คำนวณไม่สำเร็จ กรุณาตรวจข้อมูลที่กรอก';
                }
            } catch (e) {
                console.error(e);
                this.error = 'เกิดข้อผิดพลาดในการเชื่อมต่อ';
            } finally {
                this.loading = false;
            }
        },
    };
}
</script>
@endsection
