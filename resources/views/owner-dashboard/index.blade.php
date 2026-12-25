@extends('layouts.app')

@section('title', 'แดชบอร์ดเจ้าของบอท')

@section('content')
<x-chatbot.page title="📊 แดชบอร์ดเจ้าของบอท">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6 mb-6">
        <x-chatbot.stat label="รายได้เดือนนี้" :value="'฿'.number_format($earningsSummary['total_net'], 2)" icon="fas fa-coins" tone="from-green-500 to-emerald-500" />
        <x-chatbot.stat label="ผู้เช่าปัจจุบัน" :value="$bots->sum('rentals_count')" icon="fas fa-robot" tone="from-blue-500 to-purple-600" />
        <x-chatbot.stat label="ถอนได้" :value="'฿'.number_format($balance['available'], 2)" icon="fas fa-hourglass-half" tone="from-amber-500 to-orange-500" />
        <x-chatbot.stat label="จ่ายแล้ว (ก่อนหักภาษี)" :value="'฿'.number_format($balance['paid'], 2)" icon="fas fa-check" tone="from-blue-500 to-cyan-500" />
    </div>

    <x-chatbot.card title="💎 สรุปรวมทั้งหมด" class="mb-6">
        <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4 text-center">
            @foreach([
                ['รายได้รวม (Gross)', '฿'.number_format($allTimeSummary['total_gross'], 2), 'text-purple-600 dark:text-purple-400'],
                ['ค่าคอมมิชชั่น', '฿'.number_format($allTimeSummary['total_commission'], 2), 'text-red-600 dark:text-red-400'],
                ['รายได้สุทธิ (Net)', '฿'.number_format($allTimeSummary['total_net'], 2), 'text-green-700 dark:text-green-400'],
                ['อัตราค่าคอมฯ เฉลี่ย', number_format($allTimeSummary['commission_rate'], 2).'%', 'text-amber-700 dark:text-amber-400'],
            ] as [$label, $value, $color])
                <div class="min-w-0">
                    <dt class="text-sm text-gray-600 dark:text-gray-400">{{ $label }}</dt>
                    <dd class="text-lg sm:text-xl font-bold break-words {{ $color }}">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
    </x-chatbot.card>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        <div class="lg:col-span-2 space-y-6 min-w-0">
            <x-chatbot.card title="📈 รายได้รายเดือน (12 เดือนล่าสุด)">
                <div class="relative h-64">
                    <canvas x-data="earningsChart({{ Js::from($monthlyEarnings) }})" role="img" aria-label="กราฟรายได้รายเดือน 12 เดือนล่าสุด"></canvas>
                </div>
            </x-chatbot.card>

            <x-chatbot.card title="💳 ธุรกรรมล่าสุด">
                <x-slot:actions><a href="{{ route('owner-dashboard.earnings') }}" class="py-2 font-medium text-purple-600 dark:text-purple-400 hover:underline">ดูทั้งหมด</a></x-slot:actions>
                @if($recentTransactions->isNotEmpty())
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($recentTransactions as $transaction)
                            <li class="flex items-start justify-between gap-4 py-4 text-sm text-gray-600 dark:text-gray-400">
                                <div class="min-w-0 break-words">
                                    <p class="text-base font-bold text-gray-900 dark:text-white">{{ $transaction->rental->botProfile->display_name }}</p>
                                    <p>{{ $transaction->user->name }} • {{ $transaction->created_at->format('d/m/Y H:i') }}</p>
                                    <p>{{ $transaction->description }}</p>
                                </div>
                                <div class="flex-shrink-0 text-right">
                                    <p class="text-base font-bold text-green-700 dark:text-green-400">+฿{{ number_format($transaction->owner_earning, 2) }}</p>
                                    <p>จาก ฿{{ number_format($transaction->amount, 2) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-chatbot.empty icon="fas fa-inbox" text="ยังไม่มีธุรกรรม" />
                @endif
            </x-chatbot.card>
        </div>

        <div class="space-y-6 min-w-0">
            <x-chatbot.card title="🤖 บอทของฉัน">
                <x-slot:actions><a href="{{ route('chatbot.index') }}" class="py-2 font-medium text-purple-600 dark:text-purple-400 hover:underline">จัดการ</a></x-slot:actions>
                @if($botStats->isNotEmpty())
                    <ul class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($botStats as $stat)
                            <li class="py-4">
                                <p class="font-bold break-words text-gray-900 dark:text-white">{{ $stat['bot']->name }}</p>
                                <dl class="grid grid-cols-2 gap-4 mt-2">
                                    <div>
                                        <dt class="text-sm text-gray-600 dark:text-gray-400">ผู้เช่า</dt>
                                        <dd class="font-bold text-gray-900 dark:text-white">{{ $stat['active_rentals'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-sm text-gray-600 dark:text-gray-400">รายได้เดือนนี้</dt>
                                        <dd class="font-bold text-green-700 dark:text-green-400">฿{{ number_format($stat['monthly_earnings'], 2) }}</dd>
                                    </div>
                                </dl>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-chatbot.empty icon="fas fa-robot" text="ยังไม่มีบอทที่เปิดให้เช่า" />
                @endif
            </x-chatbot.card>

            <x-chatbot.card title="⚡ เมนูด่วน">
                <div class="space-y-3">
                    <x-chatbot.button :href="route('owner-dashboard.earnings')" tone="outline" icon="fas fa-chart-line" class="w-full">รายงานรายได้</x-chatbot.button>
                    <x-chatbot.button :href="route('owner-dashboard.rentals')" tone="outline" icon="fas fa-users" class="w-full">จัดการผู้เช่า</x-chatbot.button>
                    <x-chatbot.button :href="route('owner-dashboard.payouts')" tone="outline" icon="fas fa-money-bill-wave" class="w-full">ประวัติการจ่ายเงิน</x-chatbot.button>
                    <x-chatbot.button :href="route('chatbot.create')" tone="outline" icon="fas fa-plus" class="w-full">สร้างบอทใหม่</x-chatbot.button>
                </div>
            </x-chatbot.card>
        </div>
    </div>
</x-chatbot.page>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@3.9.1/dist/chart.min.js"></script>
<script>
/** กราฟเส้นรายได้ 12 เดือนล่าสุด · monthly = { 'YYYY-MM': ยอดรวม } */
function earningsChart(monthly) {
    return {
        init() {
            const labels = [], data = [], today = new Date();
            for (let i = 11; i >= 0; i--) {
                const date = new Date(today.getFullYear(), today.getMonth() - i, 1);
                labels.push(date.toLocaleDateString('th-TH', { month: 'short', year: '2-digit' }));
                // ใช้ปีและเดือนตามเวลาเครื่อง (toISOString เป็นเวลา UTC เที่ยงคืนของไทยจะกลายเป็นเดือนก่อน)
                data.push(monthly[date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0')] || 0);
            }

            const chart = new Chart(this.$el, {
                type: 'line',
                data: {
                    labels,
                    datasets: [{
                        label: 'รายได้ (บาท)', data, tension: 0.4, fill: true,
                        borderColor: 'rgb(75, 192, 192)', backgroundColor: 'rgba(75, 192, 192, 0.2)',
                    }],
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { x: {}, y: { beginAtZero: true, ticks: { callback: (value) => '฿' + value.toLocaleString() } } },
                },
            });

            // สีตัวหนังสือและเส้นตารางตามโหมดมืด/สว่าง แม้สลับโหมดตอนเปิดหน้าอยู่
            const paint = () => {
                const dark = document.documentElement.classList.contains('dark');
                Object.values(chart.options.scales).forEach((scale) => {
                    scale.ticks.color = dark ? '#d1d5db' : '#4b5563';
                    scale.grid.color = dark ? '#374151' : '#e5e7eb';
                });
                chart.update('none');
            };
            paint();
            new MutationObserver(paint).observe(document.documentElement, { attributeFilter: ['class'] });
        },
    };
}
</script>
@endpush
