@extends('layouts.app')

@section('title', 'Analytics - ' . $bot->display_name)

@section('content')
<x-chatbot.page title="Analytics" icon="fas fa-chart-line" :subtitle="$bot->display_name" :back="route('chatbot.show', $bot->id)">
    <x-slot:actions>
        {{-- pageshow: กดย้อนกลับแล้วตัวเลือกต้องตรงกับตัวเลขในหน้า --}}
        <form method="GET" action="{{ route('chatbot.analytics', $bot->id) }}" x-data @pageshow.window="$el.reset()">
            <select name="days" aria-label="ช่วงเวลา" @change="$el.form.submit()" class="pl-4 pr-10 py-3 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                @foreach($periods as $period)
                    <option value="{{ $period }}" @selected($period === $days)>{{ $period }} วันที่ผ่านมา</option>
                @endforeach
            </select>
        </form>
    </x-slot:actions>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6">
        <x-chatbot.stat label="บทสนทนา" :value="number_format($stats['total_conversations'] ?? 0)" icon="fas fa-comments" tone="from-blue-500 to-cyan-500" />
        <x-chatbot.stat label="ข้อความ" :value="number_format($stats['total_messages'] ?? 0)" icon="fas fa-paper-plane" tone="from-green-500 to-emerald-500" />
        <x-chatbot.stat label="Tokens ที่ใช้" :value="number_format($stats['total_tokens'] ?? 0)" icon="fas fa-microchip" tone="from-purple-500 to-pink-500" />
        <x-chatbot.stat label="ค่าใช้จ่าย" :value="'$'.number_format($stats['total_cost'] ?? 0, 4)" icon="fas fa-dollar-sign" tone="from-amber-500 to-orange-500" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            @foreach([
                [
                    'key' => 'conversations', 'title' => 'บทสนทนารายวัน', 'icon' => 'fas fa-chart-area', 'unit' => 'บทสนทนา', 'color' => '#3b6fd8',
                    'empty' => 'กราฟบทสนทนา',
                    'note' => 'แต่ละแท่งคือจำนวนบทสนทนาที่มีข้อความในวันนั้น บทสนทนาที่คุยหลายวันนับทุกวันที่คุย ผลรวมของแท่งจึงอาจมากกว่ายอดบทสนทนาด้านบน',
                ],
                [
                    'key' => 'tokens', 'title' => 'การใช้ Token', 'icon' => 'fas fa-chart-bar', 'unit' => 'Tokens', 'color' => '#b8862b',
                    'empty' => 'กราฟการใช้ Token',
                    'note' => 'แต่ละแท่งคือ Tokens ที่ใช้ในวันนั้น ผลรวมของทุกแท่งเท่ากับ Tokens ที่ใช้ด้านบน',
                ],
            ] as $chart)
                <x-chatbot.card :title="$chart['title']" :icon="$chart['icon']">
                    @if($daily->sum($chart['key']) > 0)
                        <div x-data="dailyBars(@js($daily->pluck('label')), @js($daily->pluck($chart['key'])), @js($chart['unit']), @js($chart['color']))">
                            <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">{{ $chart['note'] }}</p>
                            <div class="relative h-64" x-show="ready">
                                <canvas x-ref="canvas" role="img" aria-label="กราฟ{{ $chart['title'] }} {{ $days }} วันที่ผ่านมา ดูตัวเลขได้ในตารางใต้กราฟ"></canvas>
                            </div>
                            <details class="mt-4 text-sm" :open="!ready">
                                <summary class="cursor-pointer py-2 text-gray-700 dark:text-gray-200">ดูเป็นตาราง</summary>
                                <div class="max-h-64 overflow-y-auto" tabindex="0" role="region" aria-label="ตาราง{{ $chart['title'] }}">
                                    <table class="w-full text-left text-gray-900 dark:text-white">
                                        <thead class="text-gray-600 dark:text-gray-400">
                                            <tr>
                                                <th scope="col" class="py-2 font-medium">วันที่</th>
                                                <th scope="col" class="py-2 pr-4 font-medium text-right">{{ $chart['unit'] }}</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                            @foreach($daily->reverse() as $day)
                                                <tr>
                                                    <td class="py-2">{{ $day['label'] }}</td>
                                                    <td class="py-2 pr-4 text-right tabular-nums">{{ number_format($day[$chart['key']]) }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        </div>
                    @else
                        <x-chatbot.empty :icon="$chart['icon']" :title="$chart['empty']" text="ยังไม่มีข้อมูลในช่วงเวลานี้" />
                    @endif
                </x-chatbot.card>
            @endforeach
        </div>

        <div class="space-y-6 min-w-0">
            {{-- แสดงเฉพาะค่าที่วัดได้จริงจาก ai_usage_logs --}}
            <x-chatbot.card title="ประสิทธิภาพ" icon="fas fa-tachometer-alt">
                <dl class="space-y-3">
                    @foreach([
                        'เวลาตอบกลับเฉลี่ย' => $stats['avg_response_time'] === null ? 'ยังไม่มีข้อมูล' : number_format($stats['avg_response_time']).' ms',
                        'อัตราความสำเร็จ' => $stats['success_rate'] === null ? 'ยังไม่มีข้อมูล' : number_format($stats['success_rate'], 1).'%',
                    ] as $label => $value)
                        <div class="flex justify-between gap-4">
                            <dt class="text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                            <dd class="font-semibold text-right text-gray-900 dark:text-white">{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-chatbot.card>
            <x-chatbot.card title="Keywords ยอดนิยม" icon="fas fa-hashtag">
                @if($topKeywords->isNotEmpty())
                    <p class="mb-4 text-sm text-gray-600 dark:text-gray-400">จำนวนครั้งที่ข้อความตรงกับ keyword นับสะสมทั้งหมด ไม่เปลี่ยนตามช่วงเวลาที่เลือก</p>
                    <ol class="space-y-4 text-sm">
                        @foreach($topKeywords as $keyword)
                            <li>
                                <div class="flex justify-between gap-4 text-gray-900 dark:text-white">
                                    {{-- หนึ่งแถวมีได้หลายคำ แถวเก่าอาจเป็น null ลิสต์ว่าง หรือข้อความเดี่ยว --}}
                                    <span class="min-w-0 break-words">{{ Str::limit(implode(', ', array_filter((array) $keyword->keywords, 'filled')), 60) ?: 'ไม่ได้ระบุคำ' }}</span>
                                    <span class="flex-shrink-0 font-semibold">{{ number_format($keyword->usage_count) }} ครั้ง</span>
                                </div>
                                <svg class="mt-1 w-full h-2" aria-hidden="true"><rect width="{{ round($keyword->usage_count / $topKeywords->max('usage_count') * 100, 1) }}%" height="100%" rx="4" fill="#3b6fd8" /></svg>
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-chatbot.empty icon="fas fa-search" text="ยังไม่มีข้อมูล Keywords" />
                @endif
            </x-chatbot.card>
        </div>
    </div>
</x-chatbot.page>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
/** กราฟแท่งรายวัน · ถ้าโหลด Chart.js ไม่ได้ หน้าเปิดตารางให้แทน */
function dailyBars(labels, data, unit, color) {
    return {
        ready: typeof Chart !== 'undefined',

        init() {
            if (!this.ready) return;

            const chart = new Chart(this.$refs.canvas, {
                type: 'bar',
                data: { labels, datasets: [{ data, backgroundColor: color, borderRadius: 4, maxBarThickness: 24 }] },
                options: {
                    animation: false,
                    maintainAspectRatio: false,
                    font: { family: getComputedStyle(this.$el).fontFamily },
                    // แตะตรงไหนของวันก็เห็นตัวเลข ช่วง 90 วันบนมือถือแท่งกว้างแค่ 2-3 px
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: { displayColors: false, callbacks: { label: (bar) => bar.parsed.y.toLocaleString('th-TH') + ' ' + unit } },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { maxRotation: 0, maxTicksLimit: 8, autoSkipPadding: 16 } },
                        y: {
                            beginAtZero: true,
                            ticks: {
                                precision: 0,
                                maxTicksLimit: 6,
                                callback(value) { return value.toLocaleString('th-TH', { notation: this.max < 10000 ? 'standard' : 'compact' }); },
                            },
                        },
                    },
                },
            });

            // สีตัวหนังสือและเส้นตารางตามโหมดมืด/สว่าง แม้สลับโหมดตอนเปิดหน้าอยู่
            const paint = () => {
                const dark = document.documentElement.classList.contains('dark');
                Object.values(chart.options.scales).forEach((scale) => { scale.ticks.color = dark ? '#d1d5db' : '#4b5563'; });
                chart.options.scales.y.grid.color = dark ? '#374151' : '#e5e7eb';
                chart.update('none');
            };
            paint();
            document.fonts.ready.then(paint);
            new MutationObserver(paint).observe(document.documentElement, { attributeFilter: ['class'] });
        },
    };
}
</script>
@endpush
