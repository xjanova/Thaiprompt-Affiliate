/**
 * ลองคิดค่าส่ง (แผงไรเดอร์) — Alpine component ของ user/rider/fee-simulator.blade.php
 *
 * ค่าส่ง ค่าเพิ่ม ค่าของหนัก และค่าเชื้อเพลิงต่อ กม. คิดมาแล้วจากเซิร์ฟเวอร์ (App\Services\Rider\RiderFeeSimulator)
 * ไฟล์นี้แค่หยิบช่องที่ตรงกับแถบเลื่อนมาบวกกัน ห้ามพิมพ์อัตราหรือเขียนสูตรค่าส่งไว้ที่นี่
 */
(function () {
    'use strict';

    function num(value) {
        var n = typeof value === 'number' ? value : parseFloat(value);
        return isFinite(n) && n > 0 ? n : 0;
    }
    function round2(value) { return Math.round((value + Number.EPSILON) * 100) / 100; }
    function between(value, min, max) { return Math.min(max, Math.max(min, num(value))); }

    document.addEventListener('alpine:init', function () {
        var Alpine = window.Alpine;

        // แถบเลื่อนของ components/nova/plan-slider (หน้านี้ไม่โหลด income-plan.js)
        Alpine.data('nvmPlanSlider', function (min, max) {
            return {
                value: 0,
                min: min,
                max: max,
                get fill() { return (between(this.value, this.min, this.max) - this.min) / (this.max - this.min) * 100 + '%'; },
                clamp() { this.value = between(this.value, this.min, this.max); }
            };
        });

        Alpine.data('nvmRiderFee', function (sim) {
            var steps = sim.steps_per_km;
            var start = function () {
                return {
                    km: Math.min(3, sim.max_km),
                    hour: sim.now_hour,
                    weight: 0,
                    bonus: 0,
                    shopPays: false,
                    deposit: sim.deposit ? sim.deposit.per_bill : 0,
                    approach: Math.min(1, sim.approach_max_km),
                    traffic: 0
                };
            };
            var startCars = function () {
                var cars = {};
                Object.keys(sim.vehicles).forEach(function (type) { cars[type] = Object.assign({}, sim.vehicles[type].default); });
                if (sim.mine) { cars[sim.mine.type] = { engine: sim.mine.engine, size: sim.mine.size, fuel: sim.mine.fuel }; }
                return cars;
            };

            return {
                v: start(),
                type: sim.mine ? sim.mine.type : 'motorcycle',
                cars: startCars(),

                reset() {
                    this.v = start();
                    this.cars = startCars();
                    this.type = sim.mine ? sim.mine.type : 'motorcycle';
                },

                // ── ระยะทาง ──
                get step() { return Math.round(between(this.v.km, 0, sim.max_km) * steps); },
                get km() { return this.step / steps; },
                get at() { return this.km / sim.max_km * 100; },
                setKm(km) { this.v.km = Math.round(between(km, 0, sim.max_km) * steps) / steps; },

                // ── รถ ──
                get vehicle() { return sim.vehicles[this.type]; },
                get engine() { return this.vehicle.engines[this.cars[this.type].engine] || null; },
                pickEngine(key) {
                    var engine = this.vehicle.engines[key];
                    var car = this.cars[this.type];
                    car.engine = key;
                    if (!engine.sizes.some(function (s) { return s.value === car.size; })) { car.size = engine.sizes[0].value; }
                    if (!engine.fuels.some(function (f) { return f.value === car.fuel; })) { car.fuel = engine.fuels[0].value; }
                },
                /** [บาท/กม., ส่วนที่แพงกว่ารถอ้างอิง, อัตราสิ้นเปลือง, ราคาเชื้อเพลิง] */
                costOf(type) {
                    var car = this.cars[type];
                    var engine = sim.vehicles[type].engines[car.engine];
                    return (engine && engine.costs[car.size + '|' + car.fuel]) || [0, 0, 0, 0];
                },
                carText(type) {
                    var car = this.cars[type];
                    var engine = sim.vehicles[type].engines[car.engine];
                    if (!engine) { return 'ไม่ใช้เชื้อเพลิง'; }
                    var label = function (list, value) { return (list.find(function (o) { return o.value === value; }) || { label: '' }).label; };
                    return [engine.label, label(engine.sizes, car.size), engine.electric ? '' : label(engine.fuels, car.fuel)].filter(Boolean).join(' · ');
                },
                get fuelText() {
                    if (!this.engine) { return ''; }
                    var c = this.costOf(this.type);
                    return this.engine.electric
                        ? this.n(c[3]) + ' บาท/หน่วย × ' + this.n(c[2]) + ' หน่วย/กม.'
                        : this.n(c[3]) + (this.cars[this.type].fuel === 'ngv' ? ' บาท/กก. ÷ ' + this.n(c[2]) + ' กม./กก.' : ' บาท/ลิตร ÷ ' + this.n(c[2]) + ' กม./ลิตร');
                },

                // ── เวลา / น้ำหนัก ──
                get slot() { return sim.hours[Math.round(between(this.v.hour, 0, 23))]; },
                hourText(hour) { return String(Math.round(between(hour, 0, 23))).padStart(2, '0') + ':00'; },
                get heavy() {
                    var row = sim.weight.rows[Math.round(between(this.v.weight, 0, sim.weight.max_input) * sim.weight.steps)];
                    return { bonus: row[0], kg: row[1], over: row[2] };
                },

                /** ใบคิดเงินของงานนี้ — type = ชนิดรถที่ใช้เทียบ (ค่าส่งเท่ากันทุกชนิด) */
                bill(type) {
                    var formula = sim.quotes[this.step][0];
                    var total = round2(formula + this.slot.extra);
                    var share = round2(total * sim.fee.share / 100);
                    var bonus = round2(Math.max(between(this.v.bonus, 0, sim.max_bonus), this.heavy.bonus));
                    var earn = round2(share + bonus);
                    var deposit = sim.deposit ? round2(Math.min(between(this.v.deposit, 0, sim.deposit.max), earn)) : 0;
                    var rodeKm = round2(this.km + between(this.v.approach, 0, sim.approach_max_km));
                    var cost = this.costOf(type);
                    var fuel = round2(rodeKm * cost[0]);
                    var tax = round2(earn * sim.tax_percent / 100);
                    var minutes = sim.vehicles[type].motor ? Math.max(0, num(this.v.traffic) - sim.trial.free_minutes) : 0;
                    var fuelExtra = round2(this.km * cost[1]);
                    var trafficExtra = round2(minutes * sim.trial.rate);

                    return {
                        base: sim.fee.base,
                        overKm: round2(Math.max(0, this.km - sim.fee.free_km)),
                        distance: round2(formula - sim.fee.base),
                        extra: this.slot.extra,
                        total: total,
                        buyer: this.v.shopPays ? 0 : total,
                        shop: round2((this.v.shopPays ? total : 0) + bonus),
                        share: share,
                        platform: round2(total - share),
                        bonus: bonus,
                        earn: earn,
                        deposit: deposit,
                        wallet: round2(earn - deposit),
                        rodeKm: rodeKm,
                        fuel: fuel,
                        tax: tax,
                        net: round2(earn - fuel - tax),
                        minutes: sim.quotes[this.step][1],
                        fuelExtra: fuelExtra,
                        trafficExtra: trafficExtra,
                        trial: round2(earn + fuelExtra + trafficExtra)
                    };
                },
                get b() { return this.bill(this.type); },
                get rows() {
                    var self = this;
                    return Object.keys(sim.vehicles).map(function (type) {
                        var bill = self.bill(type);
                        return { type: type, label: sim.vehicles[type].label, text: self.carText(type), fuel: bill.fuel, net: bill.net, width: bill.earn > 0 ? Math.max(0, bill.net / bill.earn * 100) + '%' : '0%' };
                    });
                },

                // ── กราฟค่าส่งตามระยะ (viewBox 1000 × 200) ──
                get top() { return Math.max(1, sim.quotes[sim.quotes.length - 1][0] + this.slot.extra) * 1.12; },
                y(value) { return 200 - value / this.top * 200; },
                path(percent) {
                    var self = this;
                    var last = sim.quotes.length - 1;
                    return 'M0 200' + sim.quotes.map(function (q, i) {
                        return 'L' + (i / last * 1000).toFixed(1) + ' ' + self.y((q[0] + self.slot.extra) * percent / 100).toFixed(1);
                    }).join('') + 'L1000 200Z';
                },

                n(value) { return Number(value).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
                baht(value) { return Number(value).toLocaleString('th-TH', { minimumFractionDigits: Number.isInteger(value) ? 0 : 2, maximumFractionDigits: 2 }); }
            };
        });
    });
})();
