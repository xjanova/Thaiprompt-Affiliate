{{--
    ช่องข้อมูลรถ (ใช้ร่วมกัน: ใบสมัครไรเดอร์ + ตั้งค่าไรเดอร์)
    ต้องอยู่ใน x-data ของฟอร์มที่มีตัวแปร vehicle (ประเภทรถที่เลือก)
    ตัวแปร: $rider (Rider|null), $vehicleOptions (VehicleSpec::options())
    ส่ง vehicle_specs=1 → เซิร์ฟเวอร์บังคับเครื่องยนต์/ซีซี/เชื้อเพลิงให้ครบเมื่อเป็นรถมีเครื่องยนต์
--}}
@php
    $vehicleCfg = [
        'types' => $vehicleOptions['types'],
        'engine' => (string) old('vehicle_engine_type', $rider?->vehicle_engine_type),
        'cc' => (string) old('vehicle_engine_cc', $rider?->vehicle_engine_cc),
        'kw' => (string) old('vehicle_motor_kw', $rider?->vehicle_motor_kw),
        'fuel' => (string) old('vehicle_fuel_type', $rider?->vehicle_fuel_type),
        'brand' => (string) old('vehicle_brand', $rider?->vehicle_brand),
    ];
@endphp
<div class="nvm-form nvm-gap-t" x-data="rdVehicleSpec({{ \Illuminate\Support\Js::from($vehicleCfg) }})">
    <input type="hidden" name="vehicle_specs" value="1">

    <div class="nvm-field" x-show="motor" x-cloak data-tour="rider.vehicle.model">
        <label for="vehicle_model_pick" class="nvm-label">เลือกรุ่นยอดนิยม (ช่วยกรอกให้)</label>
        <select id="vehicle_model_pick" class="nvm-input" x-ref="model" @change="pickModel($event.target.value)">
            <option value="">ไม่มีในรายการ กรอกเอง</option>
            <template x-for="m in (type.models || [])" :key="m.name"><option :value="m.name" x-text="m.name" :selected="m.name === brand"></option></template>
        </select>
        <span class="nvm-help">ตรวจให้ตรงกับเล่มทะเบียนรถอีกครั้งก่อนบันทึก</span>
    </div>

    <div class="nvm-rd-grid nvm-rd-grid--3">
        <div class="nvm-field" x-show="motor" x-cloak data-tour="rider.vehicle.plate">
            <label for="vehicle_plate" class="nvm-label">ทะเบียนรถ <em>*</em></label>
            <input id="vehicle_plate" type="text" name="vehicle_plate" maxlength="20" class="nvm-input {{ $errors->has('vehicle_plate') ? 'is-bad' : '' }}"
                   :required="motor" :disabled="!motor" value="{{ old('vehicle_plate', $rider?->vehicle_plate) }}" placeholder="เช่น 1กข 1234">
            @error('vehicle_plate')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field" data-tour="rider.vehicle.brand">
            <label for="vehicle_brand" class="nvm-label">ยี่ห้อ/รุ่น</label>
            <input id="vehicle_brand" type="text" name="vehicle_brand" maxlength="100" class="nvm-input" x-model="brand" value="{{ $vehicleCfg['brand'] }}" placeholder="เช่น Honda Wave110i">
            @error('vehicle_brand')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field" data-tour="rider.vehicle.color">
            <label for="vehicle_color" class="nvm-label">สีรถ</label>
            <input id="vehicle_color" type="text" name="vehicle_color" maxlength="50" list="rd-vehicle-colors" class="nvm-input" value="{{ old('vehicle_color', $rider?->vehicle_color) }}" placeholder="เช่น แดง">
            <datalist id="rd-vehicle-colors">
                @foreach($vehicleOptions['colors'] as $color)<option value="{{ $color }}"></option>@endforeach
            </datalist>
            @error('vehicle_color')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="nvm-rd-grid nvm-rd-grid--3" x-show="motor" x-cloak data-tour="rider.vehicle.engine">
        <div class="nvm-field">
            <label for="vehicle_engine_type" class="nvm-label">ประเภทเครื่องยนต์ <em>*</em></label>
            <select id="vehicle_engine_type" name="vehicle_engine_type" class="nvm-input {{ $errors->has('vehicle_engine_type') ? 'is-bad' : '' }}" :required="motor" :disabled="!motor" @change="engine = $event.target.value; fixFuel()">
                <option value="">เลือกประเภท</option>
                <template x-for="e in (type.engines || [])" :key="vehicle + e.value"><option :value="e.value" x-text="e.label" :selected="e.value === engine"></option></template>
            </select>
            @error('vehicle_engine_type')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field" x-show="engine !== 'electric'">
            <label for="vehicle_engine_cc" class="nvm-label">ขนาดเครื่องยนต์ (ซีซี) <em>*</em></label>
            <input id="vehicle_engine_cc" type="number" name="vehicle_engine_cc" inputmode="numeric" step="1" list="rd-vehicle-cc" class="nvm-input {{ $errors->has('vehicle_engine_cc') ? 'is-bad' : '' }}"
                   x-model="cc" :min="(type.cc_range || [0])[0]" :max="(type.cc_range || [0, 7000])[1]" :required="motor && engine !== 'electric'" :disabled="!motor || engine === 'electric'" placeholder="เช่น 125">
            <datalist id="rd-vehicle-cc"><template x-for="c in (type.cc_choices || [])" :key="c"><option :value="c"></option></template></datalist>
            @error('vehicle_engine_cc')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field" x-show="engine === 'electric'" x-cloak>
            <label for="vehicle_motor_kw" class="nvm-label">กำลังมอเตอร์ (กิโลวัตต์) <em>*</em></label>
            <input id="vehicle_motor_kw" type="number" name="vehicle_motor_kw" inputmode="decimal" step="0.01" class="nvm-input {{ $errors->has('vehicle_motor_kw') ? 'is-bad' : '' }}"
                   x-model="kw" :min="(type.kw_range || [0])[0]" :max="(type.kw_range || [0, 500])[1]" :required="motor && engine === 'electric'" :disabled="!motor || engine !== 'electric'" placeholder="เช่น 3">
            @error('vehicle_motor_kw')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
        <div class="nvm-field">
            <label for="vehicle_fuel_type" class="nvm-label">เชื้อเพลิงที่เติมประจำ <em>*</em></label>
            <select id="vehicle_fuel_type" name="vehicle_fuel_type" class="nvm-input {{ $errors->has('vehicle_fuel_type') ? 'is-bad' : '' }}" :required="motor" :disabled="!motor" @change="fuel = $event.target.value">
                <option value="" x-text="engine ? 'เลือกเชื้อเพลิง' : 'เลือกประเภทเครื่องยนต์ก่อน'"></option>
                <template x-for="f in fuels" :key="engine + f.value"><option :value="f.value" x-text="f.label" :selected="f.value === fuel"></option></template>
            </select>
            @error('vehicle_fuel_type')<span class="nvm-err">{{ $message }}</span>@enderror
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
        window.rdVehicleSpec = function (cfg) {
            return {
                engine: cfg.engine,
                cc: cfg.cc,
                kw: cfg.kw,
                fuel: cfg.fuel,
                brand: cfg.brand,
                init() {
                    // เปลี่ยนประเภทรถ → เครื่องยนต์/ซีซีของคันเดิมใช้ไม่ได้
                    this.$watch('vehicle', () => { this.engine = ''; this.cc = ''; this.kw = ''; this.fuel = ''; });
                },
                get type() { return cfg.types[this.vehicle] || {}; },
                get motor() { return !!this.type.motor; },
                get fuels() {
                    var engine = (this.type.engines || []).find((e) => e.value === this.engine);
                    return engine ? engine.fuels : [];
                },
                // เชื้อเพลิงเดิมเติมกับเครื่องนี้ไม่ได้ → เลือกใหม่ (มีแบบเดียวเลือกให้เลย)
                fixFuel() {
                    if (!this.fuels.some((f) => f.value === this.fuel)) {
                        this.fuel = this.fuels.length === 1 ? this.fuels[0].value : '';
                    }
                },
                pickModel(name) {
                    var model = (this.type.models || []).find((m) => m.name === name);
                    if (!model) { return; }
                    this.brand = model.name;
                    this.engine = model.engine_type;
                    this.cc = String(model.engine_cc);
                    this.kw = '';
                    this.fuel = model.fuel_type;
                }
            };
        };
        </script>
    @endpush
@endonce
