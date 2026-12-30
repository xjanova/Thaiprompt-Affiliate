{{--
 | กราฟเส้นเทียบช่วงก่อน · สลับตัวเลขได้ถ้าส่งหลายชุด
 |
 | <x-analytics.line-chart :labels="[...]" :previous-labels="[...]" :series="[
 |     'sales' => ['label' => 'ยอดขาย', 'unit' => 'baht', 'now' => [...], 'before' => [...]],
 | ]" />
 | open = ช่วงเวลายังไม่จบ (บอกว่าจุดสุดท้ายยังเพิ่มได้)
 | แกน y เดียวเสมอ เริ่มที่ศูนย์ · ชี้หรือแตะดูค่าทีละจุด ลูกศรซ้ายขวาบนคีย์บอร์ดก็ได้ · ปุ่ม "ดูเป็นตาราง" มีครบทุกค่า
 --}}
@props(['labels', 'previousLabels' => [], 'series', 'title' => 'กราฟ', 'open' => false])
@php
    $anTotal = count($labels);
    $anFirst = array_key_first($series);
    // เพดานแกน y เป็นเลขกลม (1, 2, 2.5, 5 × 10^n) แบ่ง 4 ช่อง
    $anTop = function (array $s): float {
        $max = max(array_merge([0], $s['now'], $s['before']));
        if ($max <= 0) {
            return 4.0;
        }
        $step = $max / 4;
        $pow = 10 ** floor(log10($step));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($step <= $m * $pow) {
                $nice = $m * $pow;
                break;
            }
        }

        return max(4.0, $nice * 4);
    };
    $anTick = fn (float $v) => $v >= 1000000 ? rtrim(rtrim(number_format($v / 1000000, 2), '0'), '.').' ล้าน' : ($v >= 10000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'K' : number_format($v));
    $anX = fn (int $i, int $n) => $n > 1 ? round($i / ($n - 1) * 1000, 2) : 500;
    // ช่วงก่อนอาจยาวไม่เท่ากัน (เดือน 30 กับ 31 วัน) → วางตามลำดับวัน ตัดส่วนที่เกินแกน
    $anPoints = fn (array $values, float $top) => implode(' ', array_map(fn ($v, $i) => $anX($i, $anTotal).','.round(240 - $v / $top * 240, 2), $values, array_keys($values)));
    $anData = [];
    foreach ($series as $anK => $s) {
        $s['before'] = array_slice($s['before'], 0, $anTotal);
        $anData[$anK] = $s + ['top' => $anTop($s)];
    }
    $anTicks = $anTotal <= 1 ? [0] : array_values(array_unique(array_map(fn ($i) => (int) round($i * ($anTotal - 1) / min(4, $anTotal - 1)), range(0, min(4, $anTotal - 1)))));
    $anHas = collect($anData)->contains(fn ($s) => array_sum($s['now']) + array_sum($s['before']) > 0);
@endphp
@if(! $anHas)
    <x-royal.empty title="ยังไม่มียอดในช่วงเวลานี้" text="ลองเลือกช่วงเวลาที่ยาวขึ้น" icon="fa-chart-line" />
@else
<div x-data="anLineChart(@js(['labels' => $labels, 'previousLabels' => array_values($previousLabels), 'series' => array_map(fn ($s) => ['now' => $s['now'], 'before' => $s['before'], 'top' => $s['top'], 'unit' => $s['unit'], 'label' => $s['label']], $anData), 'on' => $anFirst]))">
    <div class="an-chart-h">
        @if(count($anData) > 1)
            <div class="an-pills" role="group" aria-label="เลือกตัวเลขที่จะดู">
                @foreach($anData as $anK => $s)
                    <button type="button" class="an-pill" aria-pressed="{{ $anK === $anFirst ? 'true' : 'false' }}" :aria-pressed="on === '{{ $anK }}'" @click="on = '{{ $anK }}'; at = null">{{ $s['label'] }}</button>
                @endforeach
            </div>
        @endif
        <div class="an-legend"><span><i></i>ช่วงนี้</span><span><i class="is-before"></i>ช่วงก่อน</span></div>
    </div>
    @foreach($anData as $anK => $s)
        <div class="an-plot" x-show="on === '{{ $anK }}'" @if($anK !== $anFirst) x-cloak @endif>
            <div class="an-y" aria-hidden="true">@for($t = 4; $t >= 0; $t--)<span>{{ $anTick($s['top'] / 4 * $t) }}</span>@endfor</div>
            <div class="an-area" tabindex="0" role="img" aria-label="{{ $title }}: {{ $s['label'] }} กดลูกศรซ้ายขวาเพื่อดูค่าทีละจุด"
                 @pointermove="point($event)" @pointerdown="point($event)" @pointerleave="at = null" @blur="at = null"
                 @keydown.right.prevent="step(1)" @keydown.left.prevent="step(-1)">
                <svg viewBox="0 0 1000 240" preserveAspectRatio="none" aria-hidden="true">
                    @for($t = 0; $t <= 4; $t++)<line class="an-grid" x1="0" x2="1000" y1="{{ $t * 60 }}" y2="{{ $t * 60 }}" vector-effect="non-scaling-stroke" />@endfor
                    @if(count($s['before']) > 1)<polyline class="an-before" points="{{ $anPoints($s['before'], $s['top']) }}" vector-effect="non-scaling-stroke" />@endif
                    @if($anTotal > 1)
                        <polygon class="an-fill" points="0,240 {{ $anPoints($s['now'], $s['top']) }} {{ $anX(count($s['now']) - 1, $anTotal) }},240" />
                        <polyline class="an-now" points="{{ $anPoints($s['now'], $s['top']) }}" vector-effect="non-scaling-stroke" />
                    @endif
                </svg>
                @if($anTotal === 1)<span class="an-dot" style="left:50%; top:{{ round(100 - $s['now'][0] / $s['top'] * 100, 2) }}%"></span>@endif
                <template x-if="at !== null && on === '{{ $anK }}'">
                    <div>
                        <span class="an-cross" :style="`left:${left()}%`"></span>
                        <span class="an-dot" :style="`left:${left()}%; top:${top()}%`"></span>
                        <div class="an-hint" :style="left() > 55 ? `right:calc(${100 - left()}% + 12px)` : `left:calc(${left()}% + 12px)`">
                            <span x-text="labels[at]"></span><b x-text="show(now())"></b>
                            <span x-show="before() !== null" x-text="`${previousLabels[at]}: ${show(before())}`"></span>
                        </div>
                    </div>
                </template>
            </div>
            <div class="an-x" aria-hidden="true">@foreach($anTicks as $i)<span style="left:{{ $anX($i, $anTotal) / 10 }}%">{{ $labels[$i] }}</span>@endforeach</div>
        </div>
    @endforeach
    @if($open)<p class="an-note">จุดสุดท้ายยังไม่จบ ทั้งสองเส้นนับถึงเวลาเดียวกัน</p>@endif
    <details class="mt-2">
        <summary class="tr-link cursor-pointer inline-flex items-center min-h-[40px]">ดูเป็นตาราง</summary>
        <div class="tr-table-wrap mt-2" style="max-height:340px; overflow:auto;">
            <table class="tr-table">
                <thead><tr><th>เวลา</th>@foreach($anData as $s)<th class="num">{{ $s['label'] }}</th><th class="num">ช่วงก่อน</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($labels as $i => $label)
                        <tr>
                            <td data-label="เวลา">{{ $label }}</td>
                            @foreach($anData as $s)
                                <td data-label="{{ $s['label'] }}" class="num">{{ number_format($s['now'][$i] ?? 0) }}</td>
                                <td data-label="ช่วงก่อน" class="num">{{ isset($s['before'][$i]) ? number_format($s['before'][$i]) : '-' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</div>
@once
@push('scripts')
<script>
window.anLineChart = function (data) {
    return {
        ...data, at: null,
        // จุดที่ใกล้นิ้วหรือเมาส์ที่สุดตามแนวนอน ไม่ต้องแตะโดนเส้น
        point(e) {
            const box = e.currentTarget.getBoundingClientRect();
            const last = this.labels.length - 1;
            this.at = Math.max(0, Math.min(last, Math.round((e.clientX - box.left) / box.width * last)));
        },
        step(n) { this.at = this.at === null ? this.labels.length - 1 : Math.max(0, Math.min(this.labels.length - 1, this.at + n)); },
        left() { return this.labels.length > 1 ? this.at / (this.labels.length - 1) * 100 : 50; },
        now() { return this.series[this.on].now[this.at] ?? 0; },
        before() { return this.series[this.on].before[this.at] ?? null; },
        top() { return 100 - this.now() / this.series[this.on].top * 100; },
        show(v) { return (this.series[this.on].unit === 'baht' ? '฿' : '') + Number(v).toLocaleString('th-TH', { maximumFractionDigits: 0 }); },
    };
};
</script>
@endpush
@endonce
@endif
