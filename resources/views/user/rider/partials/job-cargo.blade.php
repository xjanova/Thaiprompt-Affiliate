{{--
    ของที่ต้องส่ง + น้ำหนัก (2026-12-20) — ไรเดอร์เห็นก่อนกดรับงาน
    ตัวแปร: $cargo (RiderCargoService::riderPayload — items[{name, quantity, unit, image_url, weight_kg}], item_count,
            weight_kg, weight_known, is_heavy, is_overweight, heavy_surcharge, heavy_text) · $compact (การ์ดรายการงาน = แสดงย่อ)
--}}
@php
    $compact = $compact ?? false;
    $items = $cargo['items'] ?? [];
    $shown = $compact ? array_slice($items, 0, 4) : $items;
    $more = max(0, (int) ($cargo['item_count'] ?? count($items)) - count($shown));
    $weight = $cargo['weight_kg'] ?? null;
    $kgText = $weight !== null ? rtrim(rtrim(number_format((float) $weight, 2), '0'), '.') : null;
@endphp
@if($items !== [] || $weight !== null)
    <div class="mt-2 flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            @if(!empty($cargo['is_overweight']))
                <span class="rounded-full border border-red-300 bg-red-50 px-2.5 py-1 font-bold text-red-700 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300">⚠️ หนักมาก {{ $kgText }} กก.</span>
            @elseif(!empty($cargo['is_heavy']))
                <span class="rounded-full border border-amber-300 bg-amber-50 px-2.5 py-1 font-bold text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300">⚖️ ของหนัก {{ $kgText }} กก.</span>
            @elseif($kgText !== null)
                <span class="rounded-full border border-gray-200 px-2.5 py-1 text-gray-600 dark:border-gray-700 dark:text-gray-300">⚖️ {{ $kgText }} กก.{{ empty($cargo['weight_known']) ? ' (โดยประมาณ)' : '' }}</span>
            @endif
            @if((float) ($cargo['heavy_surcharge'] ?? 0) > 0)
                <span class="rounded-full border border-emerald-300 bg-emerald-50 px-2.5 py-1 font-semibold text-emerald-700 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">+ ค่าของหนัก ฿{{ number_format((float) $cargo['heavy_surcharge'], 0) }} (รวมในโบนัสร้าน)</span>
            @endif
        </div>

        @if($shown !== [])
            <ul class="flex flex-col gap-1.5" aria-label="รายการของที่ต้องส่ง">
                @foreach($shown as $item)
                    <li class="flex items-center gap-2.5">
                        @if(!empty($item['image_url']))
                            <img src="{{ $item['image_url'] }}" alt="{{ $item['name'] }}" loading="lazy"
                                 class="h-10 w-10 flex-none rounded-lg border border-gray-200 object-cover dark:border-gray-700">
                        @else
                            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-gray-100 text-base dark:bg-gray-800" aria-hidden="true">📦</span>
                        @endif
                        <span class="min-w-0 flex-1 text-sm text-gray-800 dark:text-gray-100">
                            <span class="block truncate">{{ $item['name'] }}</span>
                            <small class="text-gray-500 dark:text-gray-400">
                                x{{ (int) $item['quantity'] }}{{ !empty($item['unit']) ? ' '.$item['unit'] : '' }}
                                @if(isset($item['weight_kg']) && $item['weight_kg'] !== null) · {{ rtrim(rtrim(number_format((float) $item['weight_kg'], 2), '0'), '.') }} กก. @endif
                            </small>
                        </span>
                    </li>
                @endforeach
            </ul>
            @if($more > 0)
                <small class="text-gray-500 dark:text-gray-400">และอีก {{ $more }} รายการ</small>
            @endif
        @endif
    </div>
@endif
