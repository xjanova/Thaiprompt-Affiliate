{{--
 | ตั้งค่าระบบไรเดอร์ / ค่าส่ง (admin.riders.settings) — ธีม V4
 | ตัวแปรจาก Admin\RiderController@settings:
 |   $settings [field => value], $spec (RiderController::SETTINGS_SPEC: key,type,min,max,options,label,unit),
 |   $feeExamples (DeliveryFeeCalculator::quoteForDistance ของค่าที่บันทึกแล้ว: 1/3/5/8/12 กม.), $updateUrl, $pageTitle
 | ฟอร์ม POST $updateUrl ฟิลด์ settings[<field>] — boolean ส่ง hidden 0 + checkbox 1
 | ตัวคำนวณค่าส่งสดใช้สูตรเดียวกับ DeliveryFeeCalculator::quoteForDistance (ปัดขึ้นเป็นบาทเต็ม, ไม่ต่ำกว่าค่าส่งขั้นต่ำ)
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ตั้งค่าระบบไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $groups = [
        'fees' => ['title' => 'ค่าส่งและส่วนแบ่งรายได้', 'icon' => 'fa-coins', 'hint' => 'ลูกค้าจ่ายค่าส่งตามสูตรนี้ ไรเดอร์ได้ส่วนแบ่งตามเปอร์เซ็นต์ ที่เหลือระบบหักไว้: ครึ่งหนึ่งเป็นของแพลตฟอร์ม อีกครึ่งแบ่งต่อด้วยสัดส่วนเดียวกับ GP',
            'fields' => ['base_fee', 'free_km', 'per_km_fee', 'min_fee', 'max_distance_km', 'road_factor', 'rider_share_percent']],
        'dispatch' => ['title' => 'การกระจายงาน', 'icon' => 'fa-bullhorn', 'hint' => 'ระบบแจ้งไรเดอร์ใกล้ร้านก่อน ถ้าไม่มีคนรับจะขยายรัศมีตามรอบ แล้วส่งให้แอดมินจัดเอง',
            'fields' => ['dispatch_mode', 'offer_radius_km', 'max_offer_radius_km', 'max_dispatch_rounds', 'rebroadcast_interval_minutes', 'offer_timeout_seconds', 'pending_timeout_minutes', 'max_release_count']],
        'cod' => ['title' => 'เงินประกันไรเดอร์', 'icon' => 'fa-hand-holding-dollar', 'hint' => 'ระบบไม่มีเก็บเงินปลายทางแล้ว — ผู้ซื้อต้องเติมเงินเข้ากระเป๋าแล้วจ่ายก่อนทุกออเดอร์',
            'fields' => ['require_deposit', 'deposit_installment_enabled', 'deposit_target_amount', 'deposit_min_per_bill', 'deposit_max_per_bill', 'deposit_order_multiplier', 'deposit_free_order_limit']],
        'gps' => ['title' => 'GPS และลิงก์ติดตาม', 'icon' => 'fa-location-crosshairs', 'hint' => 'ความสดของพิกัดที่ใช้เลือกไรเดอร์ ระยะเวลาเก็บประวัติ และอายุลิงก์ติดตามของลูกค้า',
            'fields' => ['location_fresh_minutes', 'location_retention_days', 'tracking_expiry_hours', 'tracking_grace_minutes', 'avg_speed_kmh']],
        // ===== ไรเดอร์รอบ 2 (2026-10-04) =====
        'surcharge' => ['title' => 'ค่าส่งเพิ่มตามช่วงเวลา', 'icon' => 'fa-moon', 'hint' => 'บวกเพิ่มจากค่าส่งตามระยะ ผู้ซื้อจ่าย ไรเดอร์ได้ส่วนแบ่งตามเปอร์เซ็นต์เดิม — 0 = ไม่เพิ่ม (เวลาไทย กลางคืนข้ามเที่ยงคืนได้ เช่น 22 → 6)',
            'fields' => ['night_surcharge', 'night_start_hour', 'night_end_hour', 'peak_surcharge']],
        'handover' => ['title' => 'ส่งมอบของและพักเงิน', 'icon' => 'fa-qrcode', 'hint' => 'งานไรเดอร์ต้องจ่ายก่อน ไรเดอร์สแกน QR ของร้านตอนรับของ แล้วเงินพักไว้จนไรเดอร์สแกน QR ของผู้ซื้อที่จุดส่ง (สแกนครั้งเดียวปิดงาน แบ่งเงินทันที) หรือปลดอัตโนมัติหลังไรเดอร์ถ่ายรูปวางของครบ',
            'fields' => ['handover_enabled', 'handover_geofence_m', 'handover_qr_ttl_seconds', 'handover_wait_seconds', 'handover_auto_release_hours', 'handover_buyer_confirmed_release_minutes', 'pickup_scan_required']],
        'social' => ['title' => 'ไรเดอร์ใกล้ฉันและล็อกเรียกไรเดอร์', 'icon' => 'fa-heart', 'hint' => 'ผู้ซื้อเห็นไรเดอร์ใกล้ ๆ แบบเบลอตำแหน่ง และล็อกเรียกไรเดอร์คนโปรดได้เมื่อให้หัวใจครบ',
            'fields' => ['lock_min_hearts', 'lock_offer_seconds', 'nearby_radius_km', 'nearby_fuzz_m']],
        // ===== กติกาตัดเวลา (2026-10-13) =====
        'timeouts' => ['title' => 'ตัดเวลา: หาไรเดอร์ไม่ได้ / GPS หาย', 'icon' => 'fa-stopwatch', 'hint' => 'นับจากรอบหาไรเดอร์ปัจจุบัน (เริ่มใหม่ทุกครั้งที่งานกลับเข้าคิว) — ยกเลิกแล้วคืนเงินผู้ซื้อเต็มจำนวน ร้านไม่ได้เงิน',
            'fields' => ['no_rider_buyer_cancel_minutes', 'no_rider_auto_cancel_minutes', 'gps_lost_release_minutes']],
        // ===== ขนาดของ + โบนัสร้าน (2026-12-16) =====
        'sender_bonus' => ['title' => 'ขนาดของ + โบนัสที่ร้านเติมเอง', 'icon' => 'fa-box-open', 'hint' => 'ร้านเลือกขนาดของตอนเรียกไรเดอร์ และเพิ่มโบนัสระหว่างรอได้ — โบนัสหักจากรายได้ร้านตอนแบ่งเงิน (เฉพาะออเดอร์ที่ชำระก่อน) ไรเดอร์ได้เต็ม',
            'fields' => ['max_order_bonus', 'size_bonus_hint_medium', 'size_bonus_hint_large', 'boost_nudge_minutes']],
        // ===== น้ำหนักของ (2026-12-20) =====
        'weight' => ['title' => 'น้ำหนักของและค่าของหนัก', 'icon' => 'fa-weight-hanging', 'hint' => 'ของหนักเกินน้ำหนักที่ไม่คิดเงิน ร้านต้องเพิ่มโบนัสให้ไรเดอร์อย่างน้อย "ค่าของหนัก" (นับเศษเป็นกิโลเต็ม · ขั้นต่ำ ฿10) — ไรเดอร์ได้เต็ม หักจากรายได้ร้าน · เกินน้ำหนักสูงสุด = เตือนร้านแรง ๆ และไรเดอร์เห็นป้ายหนักมาก',
            'fields' => ['weight_free_kg', 'weight_fee_per_kg', 'weight_max_kg']],
        // ===== ต้นทุนเที่ยววิ่งจาก GPS (2026-12-28) =====
        'trip_cost' => ['title' => 'ต้นทุนเที่ยววิ่งจาก GPS (ยังไม่จ่ายจริง)', 'icon' => 'fa-gas-pump', 'hint' => 'ระบบคิดระยะ GPS จริง เชื้อเพลิงตามเครื่องยนต์ และเวลารถติด แล้วแสดงให้ไรเดอร์กับแอดมินดู ไม่เปลี่ยนรายได้ · วิ่งออกนอกเส้นทางที่คำนวณ = ไม่คิดส่วนเพิ่ม',
            'fields' => ['trip_cost_enabled', 'trip_traffic_free_minutes', 'trip_traffic_rate', 'trip_route_tolerance_m', 'trip_off_route_max_m']],
        'fuel_price' => ['title' => 'ราคาเชื้อเพลิงที่ใช้คำนวณ', 'icon' => 'fa-oil-can', 'hint' => 'ราคาน้ำมันดึงจาก ปตท. (OR) และบางจากทุกวัน (ราคา กทม.) · แก๊ส LPG, NGV และไฟฟ้า กรอกเอง',
            'fields' => ['fuel_price_auto', 'fuel_price_gasohol_95', 'fuel_price_gasohol_91', 'fuel_price_gasoline_95', 'fuel_price_e20', 'fuel_price_e85', 'fuel_price_diesel', 'fuel_price_diesel_b20', 'fuel_price_lpg', 'fuel_price_ngv', 'fuel_price_electricity']],
        // ===== ฝากซื้อจากสาขาแบรนด์ (2026-12-22) =====
        'errand' => ['title' => 'ฝากซื้อจากสาขาแบรนด์', 'icon' => 'fa-bag-shopping', 'hint' => 'ผู้ซื้อจ่ายเต็มก่อน ไรเดอร์ออกเงินซื้อแล้วได้คืนเมื่อส่งถึง — เปิดหลังไรเดอร์อัปเดตแอปรุ่นที่แจ้งราคาได้แล้วเท่านั้น · ค่าเสียเวลาจ่ายเฉพาะเมื่อ GPS ยืนยันว่าไรเดอร์เดินทางจริง',
            'fields' => ['errand_enabled', 'errand_min_fee', 'errand_detour_free_km', 'errand_detour_per_km', 'errand_max_budget', 'errand_max_km', 'errand_far_min_tip', 'errand_approve_minutes', 'errand_cancel_percent']],
    ];
    $grouped = collect($groups)->flatMap(fn ($g) => $g['fields'])->all();
    $others = array_values(array_diff(array_keys($spec), $grouped));
    if ($others !== []) {
        $groups['others'] = ['title' => 'อื่นๆ', 'icon' => 'fa-sliders', 'hint' => null, 'fields' => $others];
    }
    $optionLabels = [
        'dispatch_mode' => [
            'broadcast' => 'แจ้งทุกคนในรัศมี (ใครกดรับก่อนได้งาน)',
            'cascade' => 'เสนอทีละคน (รอตัดสินใจทีละคน)',
        ],
    ];
    $fieldHints = [
        'base_fee' => 'รวมระยะทางช่วงแรกตาม "ระยะที่รวมในค่าส่งเริ่มต้น"',
        'road_factor' => 'ระยะเส้นตรงบนแผนที่ × ตัวคูณนี้ = ระยะถนนจริงโดยประมาณ',
        'rider_share_percent' => 'ไรเดอร์ได้กี่ % ของค่าส่ง ที่เหลือระบบหักไว้ (ครึ่งหนึ่งแบ่งต่อ ดูหน้าแบ่งค่า GP)',
        'pending_timeout_minutes' => 'งานที่ไม่มีคนรับเกินเวลานี้จะขึ้น "ต้องจัดเอง" ในจอมอนิเตอร์',
        'require_deposit' => 'เปิดแล้วไรเดอร์ที่ยังไม่มีเงินประกันจะเปิดรับงานไม่ได้ · ถ้าเปิดผ่อนจากค่าวิ่งด้วย ไรเดอร์ต้องเลือกยอดหักต่อบิลก่อน แล้วรับงานได้ระหว่างผ่อน',
        'deposit_installment_enabled' => 'ไรเดอร์เลือกยอดหักต่อบิลเองในแอปหรือเว็บ ระบบหักทุกบิลจนครบยอด · ไม่หักเกินยอดที่ขาด ไม่เกินรายได้ของบิลนั้น · ครบแล้วขึ้นสีเขียว',
        'deposit_target_amount' => 'ล็อกยอดให้ไรเดอร์แต่ละคนตอนหักบิลแรก เปลี่ยนทีหลังไม่กระทบคนที่เริ่มผ่อนแล้ว',
        'deposit_min_per_bill' => '0 = ไม่กำหนดขั้นต่ำ (เลือกได้ตั้งแต่ 1 บาท)',
        'deposit_max_per_bill' => '0 = ไม่จำกัด (เลือกได้สูงสุดเท่ายอดเงินประกันทั้งหมด)',
        'deposit_order_multiplier' => 'เช่น 2 = วางเงินประกันแล้ว 300 รับงานบิลรวมได้ถึง 600 · ไรเดอร์เติมเงินประกันเองจากกระเป๋าได้ เกินยอดรวมได้ · 0 = ไม่จำกัด · ใช้เมื่อเปิด "บังคับวางเงินประกันก่อนรับงาน"',
        'deposit_free_order_limit' => 'งานที่บิลรวมต่ำกว่ายอดนี้ ไรเดอร์ทุกคนรับได้ แม้เงินประกันยังไม่ครบ',
        'night_start_hour' => 'เริ่ม = สิ้นสุด หมายถึงไม่มีช่วงกลางคืน',
        'handover_enabled' => 'งานที่สร้างก่อนเปิดยังใช้ปุ่มส่งของแบบเดิมได้',
        'pickup_scan_required' => 'ร้านเปิด QR/รหัส 6 หลักในแอปร้าน ไรเดอร์สแกนที่ร้าน (ต้องอยู่ในรัศมีเดียวกับจุดส่ง) · ปิด = ไรเดอร์กดปุ่ม "รับของแล้ว" แบบเดิม · แอดมินบังคับรับของแทนได้ที่หน้ารายละเอียดงาน',
        'lock_min_hearts' => 'ผู้ซื้อคนนั้นต้องให้หัวใจไรเดอร์คนนั้นครบจำนวนนี้ (ค่าเริ่มต้น 11 = มากกว่า 10)',
        'no_rider_auto_cancel_minutes' => 'ระบบยกเลิกออเดอร์ คืนเงินผู้ซื้อ แล้วแจ้งผู้ซื้อ ร้าน และแอดมิน',
        'gps_lost_release_minutes' => 'ก่อนรับของ: คืนงานให้ไรเดอร์คนอื่น (นับเป็นการยกเลิกงาน) · หลังรับของ: แจ้งแอดมินและผู้ซื้อครั้งเดียว',
        'max_order_bonus' => 'รวมโบนัสที่ร้านตั้งไว้ในหน้าร้านแล้ว · ยังถูกจำกัดไม่ให้เกินรายได้สุทธิของร้านจากออเดอร์นั้น',
        'size_bonus_hint_large' => 'แนะนำเท่านั้น ไม่บังคับ — แอปเติมให้เมื่อร้านเลือกขนาดนี้',
        'boost_nudge_minutes' => 'แจ้งในแอป/กล่องแจ้งเตือนครั้งเดียวต่องาน (ไม่ส่ง LINE)',
        'min_fee' => 'ค่าเริ่มต้นของระบบ ฿10 (เจ้าของกำหนด 2026-12-20)',
        'weight_free_kg' => 'ค่าเริ่มต้น 1 กก. — เกินนี้เริ่มคิดค่าของหนัก',
        'weight_fee_per_kg' => 'เช่น ฿5 → ของ 3.2 กก. เกิน 1 กก. = 3 กิโล = ฿15 · 0 = ไม่คิด (ยังแสดงน้ำหนักให้ไรเดอร์)',
        'weight_max_kg' => 'เกินนี้เตือนร้านว่าควรแยกส่ง และไรเดอร์เห็นป้าย "หนักมาก" ก่อนกดรับ (ไม่บล็อกการเรียก)',
    ];
    $autoFuelFields = array_map(fn ($fuel) => 'fuel_price_'.$fuel, \App\Services\Rider\FuelPriceService::AUTO_FUELS);
    $initial = [];
    foreach ($spec as $field => $item) {
        $value = old("settings.{$field}", $settings[$field] ?? null);
        $initial[$field] = match ($item['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            'float' => (float) $value,
            default => (string) $value,
        };
    }
@endphp
<x-royal.page-header title="ตั้งค่าค่าส่งและระบบไรเดอร์" icon="fa-sliders" sub="ปรับตัวเลขแล้วดูผลค่าส่งจริงได้ทันทีก่อนกดบันทึก" :back="route('admin.riders.index')">
    @if (\Illuminate\Support\Facades\Route::has('admin.pricing.settings'))
        <a href="{{ route('admin.pricing.settings') }}" class="tr-btn"><i class="fas fa-percent" aria-hidden="true"></i> ส่วนแบ่งรายได้ & GP</a>
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="w1RiderSettings(@js($initial), @js($settings))">
    <form method="POST" action="{{ $updateUrl }}" @submit="submitting = true">
        @csrf

        <section class="tr-card tp-card !p-0">
        @foreach ($groups as $groupKey => $group)
            <x-royal.section :title="$group['title']" :icon="$group['icon']" :hint="$group['hint']">
                <div class="flex flex-wrap gap-4 items-start">
                    <div class="min-w-0 grid grid-cols-[repeat(auto-fit,minmax(min(100%,210px),1fr))] gap-3.5" style="flex:3 1 420px">
                        @foreach ($group['fields'] as $field)
                            @continue(! isset($spec[$field]))
                            @php
                                $item = $spec[$field];
                                $name = "settings[{$field}]";
                                $hasError = $errors->has("settings.{$field}");
                            @endphp
                            <div class="flex flex-col min-w-0">
                                @if ($item['type'] === 'boolean')
                                    <input type="hidden" name="{{ $name }}" value="0">
                                    <label class="border border-tr-border bg-tr-sunken flex items-center gap-2.5 py-2.5 px-3 rounded-xl cursor-pointer min-h-[44px]">
                                        <input class="tr-check w-[18px] h-[18px]" type="checkbox" name="{{ $name }}" value="1" x-model="s.{{ $field }}">
                                        <span class="text-sm font-semibold">{{ $item['label'] }}</span>
                                    </label>
                                @elseif ($item['type'] === 'string')
                                    <label class="text-xs text-tr-muted font-semibold mb-1.5" for="setting-{{ $field }}">{{ $item['label'] }}</label>
                                    <select id="setting-{{ $field }}" name="{{ $name }}" class="tr-select" x-model="s.{{ $field }}"
                                            @if ($hasError) aria-invalid="true" data-invalid @endif>
                                        @foreach ($item['options'] ?? [] as $option)
                                            <option value="{{ $option }}">{{ $optionLabels[$field][$option] ?? $option }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <label class="text-xs text-tr-muted font-semibold mb-1.5 flex justify-between gap-1.5" for="setting-{{ $field }}">
                                        <span>{{ $item['label'] }} @isset($item['unit'])<span class="font-medium">({{ $item['unit'] }})</span>@endisset</span>
                                        <span x-show="changed('{{ $field }}')" x-cloak class="tr-pill text-xs py-0.5 px-1.5">แก้ไขแล้ว</span>
                                    </label>
                                    <input id="setting-{{ $field }}" type="number" name="{{ $name }}" class="tr-input"
                                           x-model.number="s.{{ $field }}"
                                           step="{{ $item['type'] === 'integer' ? '1' : '0.01' }}"
                                           @isset($item['min']) min="{{ $item['min'] }}" @endisset
                                           @isset($item['max']) max="{{ $item['max'] }}" @endisset
                                           inputmode="decimal"
                                           @if (in_array($field, $autoFuelFields, true)) :readonly="s.fuel_price_auto" :class="s.fuel_price_auto && 'opacity-70'" @endif
                                           @if ($hasError) aria-invalid="true" data-invalid @endif>
                                    @isset($item['min'], $item['max'])
                                        <span class="text-xs text-tr-muted mt-1">ตั้งได้ {{ $item['min'] }} – {{ number_format((float) $item['max']) }}</span>
                                    @endisset
                                @endif
                                @if (! empty($fieldHints[$field]))
                                    <span class="text-xs text-tr-muted mt-0.5">{{ $fieldHints[$field] }}</span>
                                @endif
                                @error("settings.{$field}")
                                    <span class="text-tr-danger text-xs mt-1">{{ $message }}</span>
                                @enderror
                            </div>
                        @endforeach
                    </div>

                    @if ($groupKey === 'fuel_price')
                        <div class="border border-tr-border bg-tr-sunken min-w-0 p-4 rounded-xl text-sm" style="flex:2 1 300px">
                            <div class="font-semibold mb-1.5"><i class="fas fa-rotate" aria-hidden="true"></i> การอัปเดตราคา</div>
                            @if ($fuelStatus['synced_at'])
                                <p>อัปเดตล่าสุด <b class="tr-num">{{ $fuelStatus['synced_at']->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</b> น. จาก {{ implode(' และ ', $fuelStatus['sources']) }}</p>
                            @else
                                <p>ยังไม่เคยดึงราคา ระบบจะดึงให้ในรอบถัดไป</p>
                            @endif
                            @if ($fuelStatus['held'] !== [])
                                <p class="text-tr-danger mt-1.5">คงราคาเดิมไว้เพราะข้อมูลที่ได้ผิดปกติ: {{ implode(', ', $fuelStatus['held']) }}</p>
                            @endif
                            @if ($fuelStatus['stale'])
                                <p class="text-tr-danger mt-1.5" x-show="s.fuel_price_auto">ดึงราคาไม่สำเร็จเกิน 2 วันแล้ว ปิดการดึงอัตโนมัติแล้วกรอกราคาเองได้</p>
                            @endif
                            <p class="text-tr-muted text-xs mt-1.5">ดึงเวลา 05:20, 09:20, 13:20 และ 17:20 น. · ถ้าต้องการกรอกราคาน้ำมันเอง ให้ปิดการดึงอัตโนมัติก่อน</p>
                        </div>
                    @endif

                    @if ($groupKey === 'fees')
                        {{-- ===== ตัวคำนวณค่าส่งสด (ใช้ค่าที่กำลังแก้ ยังไม่บันทึก) ===== --}}
                        <div class="border border-tr-border bg-tr-sunken min-w-0 p-4 rounded-xl" style="flex:2 1 300px">
                            <div class="flex justify-between items-center gap-2 mb-2.5">
                                <div class="font-semibold text-sm"><i class="fas fa-calculator"></i> ทดลองคำนวณค่าส่ง</div>
                                <span class="tr-pill">ค่าที่กำลังแก้</span>
                            </div>
                            <label class="block text-xs text-tr-muted font-semibold">
                                ระยะทางตามถนน: <b class="tr-num text-tr-ink" x-text="km.toFixed(1) + ' กม.'"></b>
                            </label>
                            <input type="range" class="w-full accent-tr-gold mt-2 mb-1" min="0.5" :max="Math.max(5, (Number(s.max_distance_km) || 15) + 5)" step="0.5" x-model.number="km">
                            <div class="text-xs text-tr-muted">
                                = เส้นตรงบนแผนที่ประมาณ <span class="tr-num" x-text="(km / Math.max(1, Number(s.road_factor) || 1)).toFixed(2)"></span> กม. × ตัวคูณ <span class="tr-num" x-text="Number(s.road_factor || 1).toFixed(2)"></span>
                            </div>

                            <div class="gap-x-3 gap-y-1.5 grid grid-cols-[1fr_auto] text-sm mt-3">
                                <span class="text-tr-muted">ค่าส่งเริ่มต้น</span><b class="tr-num" x-text="'฿' + money(quote(km).base_fee)"></b>
                                <span class="text-tr-muted">ค่าระยะทางเพิ่ม</span><b class="tr-num" x-text="'฿' + money(quote(km).distance_fee)"></b>
                                <span class="font-bold">ลูกค้าจ่าย</span><b class="tr-num text-base" x-text="'฿' + money(quote(km).total_fee)"></b>
                            </div>

                            {{-- แท่งส่วนแบ่ง ไรเดอร์ / แพลตฟอร์ม --}}
                            <div class="border border-tr-border bg-tr-sunken flex h-3 rounded-xl overflow-hidden mt-3 mb-1.5">
                                <span :style="{ width: share() + '%', background: 'var(--tr-success-fill)' }"></span>
                                <span :style="{ width: (100 - share()) + '%', background: 'var(--tr-gold)' }"></span>
                            </div>
                            <div class="gap-x-3 gap-y-1.5 grid grid-cols-[1fr_auto] text-sm">
                                <span><i class="text-tr-success fas fa-motorcycle"></i> ไรเดอร์ได้ (<span x-text="share()"></span>%)</span><b class="tr-num" x-text="'฿' + money(quote(km).rider_earnings)"></b>
                                <span><i class="fas fa-building text-tr-gold-ink"></i> ระบบหัก (แบ่งต่อครึ่งหนึ่ง)</span><b class="tr-num" x-text="'฿' + money(quote(km).platform_fee)"></b>
                                <span class="text-tr-muted">เวลาโดยประมาณ</span><b class="tr-num" x-text="quote(km).estimated_duration_minutes + ' นาที'"></b>
                            </div>
                            <div class="text-tr-danger mt-2.5 text-xs" x-show="!quote(km).within_service_area" x-cloak>
                                <i class="fas fa-triangle-exclamation"></i> เกินระยะส่งสูงสุด <span x-text="s.max_distance_km"></span> กม. — ลูกค้าจะสั่งแบบไรเดอร์ไม่ได้
                            </div>

                            <div class="h-px bg-tr-line mt-3.5 mb-2.5"></div>
                            <div class="text-xs font-bold mb-1.5">ตัวอย่างตามระยะ (ค่าที่กำลังแก้)</div>
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-xs">
                                    <thead>
                                        <tr class="text-tr-muted text-right">
                                            <th class="text-left py-1 px-0">ระยะ</th><th class="p-1">ลูกค้าจ่าย</th><th class="p-1">ไรเดอร์</th><th class="py-1 px-0">ระบบหัก</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="d in [1, 3, 5, 8, 12]" :key="d">
                                            <tr class="text-right" :style="{ opacity: quote(d).within_service_area ? 1 : .45 }">
                                                <td class="tr-num text-left py-1 px-0" x-text="d + ' กม.'"></td>
                                                <td class="tr-num p-1" x-text="'฿' + money(quote(d).total_fee)"></td>
                                                <td class="tr-num p-1" x-text="'฿' + money(quote(d).rider_earnings)"></td>
                                                <td class="tr-num py-1 px-0" x-text="'฿' + money(quote(d).platform_fee)"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </x-royal.section>
        @endforeach
        </section>

        {{-- ===== แถบบันทึก ===== --}}
        <div class="tr-savebar">
            <div class="tr-hint flex-1 min-w-0">
                <span x-show="changedCount() === 0">ยังไม่มีการแก้ไข</span>
                <span x-show="changedCount() > 0" x-cloak>แก้ไข <b class="tr-num text-tr-ink" x-text="changedCount()"></b> ค่า — มีผลกับงานใหม่ทันทีหลังบันทึก (งานที่สร้างไปแล้วไม่เปลี่ยน)</span>
            </div>
            <div class="flex gap-2">
                <button type="button" class="tr-btn" @click="reset()" x-show="changedCount() > 0" x-cloak><i class="fas fa-rotate-left"></i> คืนค่าเดิม</button>
                <button type="submit" class="tr-btn tr-btn-primary" :disabled="submitting">
                    <i class="fas" :class="submitting ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                    <span x-text="submitting ? 'กำลังบันทึก...' : 'บันทึกการตั้งค่า'"></span>
                </button>
            </div>
        </div>
    </form>

    {{-- ===== ต้นทุนเที่ยวจาก GPS 30 วัน: ใช้ตัดสินใจก่อนเปิดจ่ายจริง ===== --}}
    <section class="tr-card p-4">
        <div class="text-base font-semibold"><i class="fas fa-gas-pump"></i> ต้นทุนเที่ยวจาก GPS ย้อนหลัง {{ $tripSummary['days'] }} วัน</div>
        <div class="text-xs text-tr-muted mt-0.5 mb-3">เทียบค่าวิ่งที่จ่ายจริงกับต้นทุนที่คำนวณได้ ยังไม่มีการจ่ายส่วนเพิ่ม</div>
        @if ($tripSummary['trips'] === 0)
            <div class="text-sm text-tr-muted">ยังไม่มีเที่ยววิ่งให้คำนวณ</div>
        @else
            <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
                <div><div class="text-xs text-tr-muted">เที่ยวทั้งหมด (GPS ครบ)</div><b class="tr-num">{{ number_format($tripSummary['trips']) }} ({{ number_format($tripSummary['good_trips']) }})</b></div>
                <div><div class="text-xs text-tr-muted">ออกนอกเส้นทาง</div><b class="tr-num">{{ number_format($tripSummary['off_route_trips']) }} เที่ยว</b></div>
                <div><div class="text-xs text-tr-muted">ค่าวิ่งที่แจ้งไว้รวม</div><b class="tr-num">฿{{ number_format($tripSummary['quoted'], 2) }}</b></div>
                <div><div class="text-xs text-tr-muted">ถ้าจ่ายส่วนเพิ่มจะเป็น</div><b class="tr-num">฿{{ number_format($tripSummary['suggested'], 2) }} (+{{ number_format($tripSummary['extra'], 2) }})</b></div>
                <div class="col-span-2 md:col-span-4 text-xs text-tr-muted">ส่วนเพิ่มแยกตามเหตุ: ระยะ ฿{{ number_format($tripSummary['distance_extra'], 2) }} · เชื้อเพลิง ฿{{ number_format($tripSummary['fuel_extra'], 2) }} · รถติด ฿{{ number_format($tripSummary['traffic_extra'], 2) }}</div>
            </div>
        @endif
    </section>

    {{-- ===== ค่าส่งจริงตอนนี้ (ค่าที่บันทึกแล้ว — คำนวณฝั่งเซิร์ฟเวอร์) ===== --}}
    <section class="tr-card !p-0 overflow-hidden">
        <div class="p-4">
            <div class="text-base font-semibold"><i class="fas fa-receipt"></i> ค่าส่งที่ลูกค้าจ่ายจริงตอนนี้</div>
            <div class="text-xs text-tr-muted mt-0.5">คำนวณจากค่าที่บันทึกล่าสุดด้วย DeliveryFeeCalculator (ตัวเดียวกับหน้าชำระเงิน)</div>
        </div>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ระยะทาง</th>
                        <th class="num">ลูกค้าจ่าย</th>
                        <th class="num">ไรเดอร์ได้</th>
                        <th class="num">ระบบหัก</th>
                        <th class="num">เวลาโดยประมาณ</th>
                        <th>พื้นที่บริการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($feeExamples as $example)
                        <tr>
                            <td data-label="ระยะทาง" class="tr-num">{{ number_format((float) $example['distance_km'], 1) }} กม.</td>
                            <td data-label="ลูกค้าจ่าย" class="num font-bold">฿{{ number_format((float) $example['total_fee'], 2) }}</td>
                            <td data-label="ไรเดอร์ได้" class="num text-tr-success">฿{{ number_format((float) $example['rider_earnings'], 2) }}</td>
                            <td data-label="ระบบหัก" class="num">฿{{ number_format((float) $example['platform_fee'], 2) }}</td>
                            <td data-label="เวลาโดยประมาณ" class="num">{{ (int) $example['estimated_duration_minutes'] }} นาที</td>
                            <td data-label="พื้นที่บริการ">
                                @include('admin.riders.partials.pill', ['pillTone' => ! empty($example['within_service_area']) ? 'ok' : 'bad', 'pillText' => ! empty($example['within_service_area']) ? 'ส่งได้' : 'เกินระยะ', 'pillIcon' => null, 'pillTitle' => null])
                            </td>
                        </tr>
                    @empty
                        <tr><td class="full" colspan="6">ยังคำนวณตัวอย่างไม่ได้</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    /* ฟอร์มตั้งค่าไรเดอร์ + ตัวคำนวณค่าส่งสด (สูตรเดียวกับ App\Services\DeliveryFeeCalculator::quoteForDistance) */
    function w1RiderSettings(initial, saved) {
        return {
            s: Object.assign({}, initial),
            saved: Object.assign({}, saved),
            km: 5,
            submitting: false,
            r2(v) {
                return Math.round((Number(v) + Number.EPSILON) * 100) / 100;
            },
            share() {
                return Math.min(100, Math.max(0, Number(this.s.rider_share_percent) || 0));
            },
            quote(distance) {
                const d = this.r2(Math.max(0, Number(distance) || 0));
                const base = this.r2(Math.max(0, Number(this.s.base_fee) || 0));
                const perKm = Math.max(0, Number(this.s.per_km_fee) || 0);
                const freeKm = Math.max(0, Number(this.s.free_km) || 0);
                const minFee = Math.max(0, Number(this.s.min_fee) || 0);
                const raw = Math.max(0, d - freeKm) * perKm;
                let total = Math.ceil(this.r2(Math.max(minFee, base + raw)));
                total = Math.max(total, base);
                const rider = this.r2(total * this.share() / 100);
                const speed = Math.max(5, Number(this.s.avg_speed_kmh) || 25);
                return {
                    base_fee: base,
                    distance_fee: this.r2(total - base),
                    total_fee: total,
                    rider_earnings: rider,
                    platform_fee: this.r2(total - rider),
                    estimated_duration_minutes: Math.ceil(d / speed * 60) + 5,
                    within_service_area: d <= (Number(this.s.max_distance_km) || 0),
                };
            },
            money(v) {
                return (Number(v) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },
            changed(field) {
                const a = this.s[field], b = this.saved[field];
                if (typeof b === 'boolean') return Boolean(a) !== b;
                if (typeof b === 'number') return Number(a) !== b;
                return String(a) !== String(b);
            },
            changedCount() {
                return Object.keys(this.saved).filter((f) => this.changed(f)).length;
            },
            reset() {
                this.s = Object.assign({}, this.saved);
            },
        };
    }
</script>
@endpush
