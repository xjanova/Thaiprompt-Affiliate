{{--
 | ฟอร์มเวลาเปิด-ปิดร้านรายวัน (ใช้ทั้งร้านช้อปปิ้งและร้านอาหาร/ตลาดไทยพร้อม — รูปแบบข้อมูลเดียวกัน App\Support\Shop\StoreHours)
 |
 | <x-seller.opening-hours :value="$store->opening_hours" />
 | ส่งไปกับฟอร์ม: opening_mode = always | custom · opening_hours[mon][open|from|to] ... (เฉพาะโหมด custom)
 --}}
@props(['value' => null])
@php
    $ohMode = old('opening_mode', $value === null ? 'always' : 'custom') === 'custom' ? 'custom' : 'always';
    $ohSource = old('opening_hours', $value);
    $ohDays = [];
    foreach (\App\Support\Shop\StoreHours::DAYS as $ohDay) {
        $ohRow = is_array($ohSource) && is_array($ohSource[$ohDay] ?? null) ? $ohSource[$ohDay] : null;
        $ohTime = fn (string $key, string $default): string => is_string($ohRow[$key] ?? null) && $ohRow[$key] !== '' ? $ohRow[$key] : $default;
        $ohDays[$ohDay] = [
            'open' => $ohRow === null ? ! is_array($ohSource) : filter_var($ohRow['open'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'from' => $ohTime('from', '08:00'),
            'to' => $ohTime('to', '20:00'),
        ];
    }
@endphp
<div x-data="{ mode: @js($ohMode), days: @js($ohDays),
               copyFirst() { const f = this.days.mon; Object.values(this.days).forEach((d) => { d.open = f.open; d.from = f.from; d.to = f.to; }); } }"
     {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2" role="radiogroup" aria-label="เวลาเปิดร้าน">
        @foreach(['always' => ['เปิดตลอด', 'รับออเดอร์ได้ทุกเวลา'], 'custom' => ['ตั้งเวลาเปิด-ปิดเอง', 'นอกเวลาลูกค้าสั่งซื้อไม่ได้']] as $ohKey => [$ohTitle, $ohHint])
            <label class="flex min-h-[44px] cursor-pointer items-center gap-3 rounded-xl border px-3 py-2"
                   :class="mode === '{{ $ohKey }}' ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-900/30' : 'border-gray-200 dark:border-gray-700'">
                <input type="radio" name="opening_mode" value="{{ $ohKey }}" x-model="mode" @checked($ohMode === $ohKey) class="h-5 w-5 flex-none">
                <span><span class="block text-sm font-bold">{{ $ohTitle }}</span><span class="block text-xs opacity-70">{{ $ohHint }}</span></span>
            </label>
        @endforeach
    </div>

    <div x-show="mode === 'custom'" @if($ohMode !== 'custom') x-cloak @endif class="flex flex-col gap-2">
        @foreach(\App\Support\Shop\StoreHours::DAY_LABELS as $ohDay => $ohLabel)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-xl border border-gray-200 px-3 py-2 dark:border-gray-700">
                <label class="flex min-h-[44px] w-32 cursor-pointer items-center gap-2 text-sm font-bold">
                    <input type="hidden" name="opening_hours[{{ $ohDay }}][open]" value="0" :disabled="mode !== 'custom'">
                    <input type="checkbox" name="opening_hours[{{ $ohDay }}][open]" value="1" x-model="days.{{ $ohDay }}.open" :disabled="mode !== 'custom'"
                           @checked($ohDays[$ohDay]['open']) class="h-5 w-5 flex-none">
                    {{ $ohLabel }}
                </label>
                <div class="flex flex-1 items-center gap-2" x-show="days.{{ $ohDay }}.open">
                    <input type="time" name="opening_hours[{{ $ohDay }}][from]" value="{{ $ohDays[$ohDay]['from'] }}" x-model="days.{{ $ohDay }}.from"
                           :disabled="mode !== 'custom' || ! days.{{ $ohDay }}.open" :required="mode === 'custom' && days.{{ $ohDay }}.open" aria-label="วัน{{ $ohLabel }} เปิดกี่โมง"
                           class="min-h-[44px] w-full min-w-0 max-w-[9rem] rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                    <span class="text-sm">ถึง</span>
                    <input type="time" name="opening_hours[{{ $ohDay }}][to]" value="{{ $ohDays[$ohDay]['to'] }}" x-model="days.{{ $ohDay }}.to"
                           :disabled="mode !== 'custom' || ! days.{{ $ohDay }}.open" :required="mode === 'custom' && days.{{ $ohDay }}.open" aria-label="วัน{{ $ohLabel }} ปิดกี่โมง"
                           class="min-h-[44px] w-full min-w-0 max-w-[9rem] rounded-lg border border-gray-300 bg-white px-2 text-sm text-gray-900 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                </div>
                <span class="text-sm opacity-60" x-show="! days.{{ $ohDay }}.open" @if($ohDays[$ohDay]['open']) x-cloak @endif>หยุด</span>
            </div>
        @endforeach
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="min-h-[44px] rounded-xl border border-gray-300 px-4 py-2 text-sm font-bold hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800" @click="copyFirst()">ใช้เวลาวันจันทร์กับทุกวัน</button>
            <span class="text-xs opacity-70">เปิดข้ามคืนได้ เช่น 18:00 ถึง 02:00 · เปิดถึงเที่ยงคืนใส่ 23:59</span>
        </div>
    </div>

    @foreach(array_unique(array_merge($errors->get('opening_hours'), \Illuminate\Support\Arr::flatten($errors->get('opening_hours.*')), $errors->get('opening_mode'))) as $ohError)
        <p class="m-0 text-sm font-bold text-red-600 dark:text-red-400" role="alert">{{ $ohError }}</p>
    @endforeach
</div>
