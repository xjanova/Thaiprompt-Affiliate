/**
 * เครื่องคำนวณแผนรายได้ — ใช้ร่วมกันระหว่างหน้าจำลองรายได้และหน้าจำลองปันผล
 *
 * ทุกอัตรามาจาก window.NVM_PLAN (App\Services\IncomePlanRates อ่านจากค่าตั้งจริง) ห้ามพิมพ์อัตราไว้ในไฟล์นี้
 * สูตรต้องตรงกับตัวที่จ่ายเงินจริง:
 *   ค่าส่ง        = DeliveryFeeCalculator::quoteForDistance + split
 *   ค่าแนะนำ 5 ชั้น = MlmCommissionService::levelAmountFor (ปัดลงเป็นสตางค์)
 *   ส่วนแบ่ง GP     = GpSplitService::planForBuyer (ปัดลงเป็นสตางค์ต่อชั้น)
 *   ค่าส่ง/ค่าหิ้ว   = GpSplitService::splitRiderFee (ครึ่งหนึ่งของส่วนที่ระบบหัก แบ่งด้วยสัดส่วนเดียวกับ GP)
 *   ถอนเงิน       = WalletSetting::calculateWithdrawalFee + WithdrawalTaxService (ภาษีตามที่มาของเงิน)
 *
 * NVM_PLAN.gp มีบางคีย์หรือไม่มีก็ได้ ทุกสูตรต้องรับทั้งสองแบบ (ดู IncomePlanRates::forAudience)
 *
 * ส่วนบนเป็นฟังก์ชันล้วน (ไม่แตะหน้าเว็บ) ส่วนล่างเป็น Alpine component
 */
(function (root) {
    'use strict';

    /** เพดานจำนวนคนทั้งทีมในแบบจำลอง — กันตัวเลขทวีคูณจนไม่มีอยู่จริง */
    var MAX_TEAM = 10000;

    /** ค่าที่ผู้ใช้พิมพ์ → ตัวเลขไม่ติดลบ (ว่าง/ผิดรูป = 0) */
    function num(value) {
        var n = typeof value === 'number' ? value : parseFloat(value);
        return isFinite(n) && n > 0 ? n : 0;
    }
    function round2(value) { return Math.round((value + Number.EPSILON) * 100) / 100; }
    /** ปัดลงเป็นสตางค์ (กันเศษทศนิยมลอยก่อนปัด) */
    function floor2(value) { return Math.floor(Math.round(value * 1e8) / 1e6) / 100; }

    /** ค่าส่งหนึ่งงาน และส่วนที่ไรเดอร์ได้ */
    function riderJob(rates, km) {
        var fee = Math.ceil(round2(Math.max(rates.min, rates.base + Math.max(0, num(km) - rates.free_km) * rates.per_km)));
        fee = Math.max(fee, rates.base);
        return { fee: fee, rider: round2(fee * rates.share / 100) };
    }

    /** ราคาที่ลูกค้าเห็นและจ่าย จากราคาร้านหนึ่งออเดอร์ · ร้านที่จด VAT ราคานี้รวม VAT แล้ว ไม่บวกเพิ่มตอนจ่าย */
    function shopPrice(rates, price, gpRate, vatShop) {
        var beforeVat = round2(num(price) * (1 + gpRate / 100));
        // ปัดทีละขั้นเหมือน PricingEngine::onlinePrice (GP ก่อน แล้วจึง VAT) และตัดเศษทศนิยมลอยก่อนปัด
        var online = vatShop ? round2(Math.round(beforeVat * (100 + rates.buyer_vat) * 1e4) / 1e6) : beforeVat;
        return { online: online, gp: round2(beforeVat - num(price)), vat: round2(online - beforeVat) };
    }

    /** จำนวนคนต่อชั้น: ชวนตรง → แต่ละคนชวนต่อ → ลึกกี่ชั้น (ตัดเมื่อครบเพดานทั้งทีม) */
    function teamSizes(direct, spread, depth, maxDepth) {
        var out = [], people = Math.round(num(direct)), left = MAX_TEAM, capped = false;
        for (var level = 1; level <= maxDepth; level++) {
            if (level > num(depth)) people = 0;
            var use = Math.min(people, left);
            if (use < people) capped = true;
            out.push(use);
            left -= use;
            people = Math.round(use * num(spread));
        }
        return { levels: out, total: out.reduce(function (a, b) { return a + b; }, 0), capped: capped };
    }

    /** PV สูงสุดที่ร้านตั้งได้สำหรับราคานี้ = SellerProductService::maxSellerPv */
    function maxPv(shop, price) { return floor2(num(price) * shop.pv_max_percent / 100); }

    /** GP ก้อนหนึ่งแบ่งตามสัดส่วน + ส่วนของแต่ละชั้นในก้อนสายงาน · เศษสตางค์อยู่กับ system · ปิดการแบ่งอยู่ = ทั้งก้อนอยู่กับ system */
    function splitGp(rates, gp) {
        var shared = rates.enabled === false ? 0 : gp;
        var zone = floor2(shared * num(rates.zone) / 100);
        var lead = floor2(shared * num(rates.lead) / 100);
        var team = floor2(shared * rates.team / 100);
        return {
            gp: gp,
            zone: zone,
            lead: lead,
            team: team,
            system: round2(gp - zone - lead - team),
            levels: rates.levels.map(function (row) { return { level: row.level, share: row.share, amount: floor2(team * row.share / 100) }; })
        };
    }

    /** ค่าเที่ยวหรือค่าหิ้วหนึ่งงาน: ไรเดอร์ได้ก่อน แล้วครึ่งหนึ่งของส่วนที่ระบบหักแบ่งด้วยสัดส่วนเดียวกับ GP */
    function splitTrip(plan, fee) {
        fee = round2(num(fee));
        var rider = round2(fee * plan.rider.share / 100);
        var kept = round2(fee - rider);
        var pool = plan.trip.enabled ? Math.floor(Math.round(kept * 100) * plan.trip.pool / 100) / 100 : 0;
        var split = splitGp(plan.gp, pool);
        split.fee = fee;
        split.rider = rider;
        split.kept = kept;
        split.pool = pool;
        split.system = round2(kept - split.zone - split.lead - split.team);
        return split;
    }

    /**
     * หนึ่งออเดอร์ เงินแต่ละก้อนไปหาใครเท่าไร (คิดแบบทุกชั้นมีคนรับครบ)
     *
     * kind: online = ร้าน e-commerce · fresh = ตลาดไทยพร้อม (ไม่มี PV) · errand = ฝากซื้อ (ไม่มี GP และ PV)
     * @returns {{gpRate, gross, base, fee, sources, to, levels, pv, shopGets}} pv = PV ที่ใช้คิดจริง (ไม่เกินเพดานของราคา) · sources[ก้อนเงิน][ผู้รับ] = บาท · to[ผู้รับ] = บาทรวม
     */
    function orderFlow(plan, order) {
        var shop = order.kind !== 'errand';
        var pkg = plan.shop.packages.find(function (p) { return p.slug === order.pkg; }) || plan.shop.packages[0];
        var gpRate = !shop || order.firstMonth ? 0 : (order.kind === 'fresh' ? plan.shop.fresh_rate : pkg.rate);
        var price = shopPrice(plan.shop, order.price, gpRate, false);
        var gross = shop ? price.gp : 0;
        var base = round2(Math.max(0, gross - num(order.promo)));
        // ร้าน e-commerce ใช้ส่งของด่วน (งานช่าง ค่าวิ่งจ่ายกันเอง) จึงไม่มีค่าส่งไรเดอร์ให้แบ่ง
        var hasTrip = !shop || (order.kind === 'fresh' && order.rider);
        var fee = hasTrip ? riderJob(plan.rider, order.km).fee : 0;
        if (!shop) fee = Math.max(fee, plan.trip.errand_min);

        var gp = splitGp(plan.gp, base), trip = splitTrip(plan, fee), errand = splitTrip(plan, shop ? 0 : order.fee);
        var pv = order.kind === 'online' && plan.pv.enabled ? Math.min(num(order.pv), maxPv(plan.shop, order.price)) : 0;
        var referral = teamPv(plan.pv, plan.pv.levels.map(function () { return 1; }), pv, 1).total;

        var pick = function (s, rider) { return { rider: rider, team: s.team, referral: 0, zone: s.zone, lead: s.lead, system: s.system, pool: 0 }; };
        var sources = {
            gp: pick(gp, 0),
            trip: pick(trip, trip.rider),
            errand: pick(errand, errand.rider),
            pv: { rider: 0, team: 0, referral: referral, zone: 0, lead: 0, system: 0, pool: round2(Math.max(0, pv - referral)) }
        };
        var to = {}, from = {};
        Object.keys(sources).forEach(function (key) {
            from[key] = 0;
            Object.keys(sources[key]).forEach(function (who) {
                to[who] = round2((to[who] || 0) + sources[key][who]);
                from[key] = round2(from[key] + sources[key][who]);
            });
        });
        return {
            gpRate: gpRate, gross: gross, base: base, fee: fee, online: shop ? price.online : num(order.price), pv: pv,
            shopGets: round2(Math.max(0, num(order.price) - pv)),
            sources: sources, from: from, to: to,
            levels: gp.levels.map(function (row, i) {
                return { level: row.level, share: row.share, gp: row.amount, trip: round2(trip.levels[i].amount + errand.levels[i].amount) };
            })
        };
    }

    /** ส่วนแบ่งทีมต่อเดือนจากออเดอร์แบบเดียวกัน: คนในชั้น × ออเดอร์ต่อคน × ส่วนของชั้นต่อออเดอร์ */
    function teamMonth(flow, counts, orders) {
        var times = Math.round(num(orders));
        var rows = flow.levels.map(function (row, i) {
            var people = Math.round(num(counts[i]));
            var gp = round2(row.gp * times * people), trip = round2(row.trip * times * people);
            return { level: row.level, share: row.share, people: people, each: round2((row.gp + row.trip) * times), gp: gp, trip: trip, total: round2(gp + trip) };
        });
        return { rows: rows, total: round2(rows.reduce(function (a, r) { return a + r.total; }, 0)) };
    }

    /**
     * เส้นทางเงินสำหรับแผนภาพ: ทุกแถวสูงเท่ากัน (ป้ายไม่ชนกัน) ความหนาของเส้นตามจำนวนบาท
     *
     * @returns {{height, paths, bars}} paths['gp>team'] = d ของ <path> · bars = แท่งหัวท้าย {y, h}
     */
    function flowPaths(flow, sourceKeys, targetKeys, slot) {
        var height = slot * Math.max(targetKeys.length, sourceKeys.length, 1);
        var sSlot = height / Math.max(1, sourceKeys.length), tSlot = height / Math.max(1, targetKeys.length);
        var maxS = Math.max.apply(null, sourceKeys.map(function (k) { return flow.from[k]; }).concat(0));
        var maxT = Math.max.apply(null, targetKeys.map(function (k) { return flow.to[k]; }).concat(0));
        var scale = Math.min(maxS > 0 ? sSlot * .8 / maxS : 0, maxT > 0 ? tSlot * .8 / maxT : 0) || 0;
        var thick = function (v) { return v > 0 ? Math.max(1.5, v * scale) : 0; };
        var sum = function (list) { return list.reduce(function (a, v) { return a + v; }, 0); };
        var paths = {}, bars = {}, sy = {}, ty = {};
        sourceKeys.forEach(function (s, i) {
            var h = sum(targetKeys.map(function (t) { return thick(flow.sources[s][t]); }));
            sy[s] = sSlot * (i + .5) - h / 2;
            bars['from-' + s] = { y: sy[s], h: h };
        });
        targetKeys.forEach(function (t, i) {
            var h = sum(sourceKeys.map(function (s) { return thick(flow.sources[s][t]); }));
            ty[t] = tSlot * (i + .5) - h / 2;
            bars['to-' + t] = { y: ty[t], h: h };
        });
        sourceKeys.forEach(function (s) {
            targetKeys.forEach(function (t) {
                var h = thick(flow.sources[s][t]);
                if (!h) return;
                var a = sy[s], b = ty[t];
                sy[s] += h;
                ty[t] += h;
                var f = function (n) { return Math.round(n / height * 1e4) / 100; }; // แกน y เป็น % ของความสูง คู่กับ viewBox 0 0 100 100
                paths[s + '>' + t] = 'M0 ' + f(a) + 'C50 ' + f(a) + ' 50 ' + f(b) + ' 100 ' + f(b) + 'L100 ' + f(b + h) + 'C50 ' + f(b + h) + ' 50 ' + f(a + h) + ' 0 ' + f(a + h) + 'Z';
            });
        });
        return { height: height, paths: paths, bars: bars };
    }

    /** ปันผลสายงานต่อเดือนแบบย่อ (หน้าจำลองรายได้): ยอดซื้อต่อคน + งานส่งที่คนนั้นสั่ง */
    function teamDividend(plan, counts, spend, gpRate, trips, fee) {
        var gp = splitGp(plan.gp, round2(num(spend) * num(gpRate) / 100));
        var trip = splitTrip(plan, fee), times = Math.round(num(trips));
        var rows = gp.levels.map(function (row, i) {
            var people = Math.round(num(counts[i]));
            var each = round2(row.amount + trip.levels[i].amount * times);
            return { level: row.level, share: row.share, people: people, each: each, total: round2(each * people) };
        });
        return { rows: rows, total: round2(rows.reduce(function (a, r) { return a + r.total; }, 0)) };
    }

    /** ค่าแนะนำจากยอดซื้อในทีม 5 ชั้น: PV × % ของชั้น × ตัวคูณยศ */
    function teamPv(rates, counts, pv, multiplier) {
        var rows = rates.levels.map(function (row, i) {
            var people = Math.round(num(counts[i]));
            var each = num(pv) * row.percentage / 100 * rates.per_pv * (multiplier || 1);
            if (rates.max_per_level && each > rates.max_per_level) each = rates.max_per_level;
            each = rates.enabled ? floor2(each) : 0;
            return { level: row.level, percentage: row.percentage, people: people, each: each, total: round2(each * people) };
        });
        return { rows: rows, total: round2(rows.reduce(function (a, r) { return a + r.total; }, 0)) };
    }

    var PERSONAL_ROUNDS = 2;
    /**
     * ถอนเงินทั้งก้อน แบ่งเป็น n ครั้งเท่ากัน — ภาษีคิดตามที่มาของเงิน
     * ค่าธรรมเนียมคิดเฉพาะกระเป๋าส่วนตัว (ที่มา general) จากยอดรวมของแต่ละรอบ · กระเป๋าส่วนตัวมีเดือนละ 2 รอบ
     */
    function withdraw(rates, bySource, times) {
        var total = 0, tax = 0;
        Object.keys(bySource).forEach(function (source) {
            total += bySource[source];
            tax += bySource[source] * (rates.tax[source] || 0) / 100;
        });
        total = round2(total);
        var n = Math.max(1, Math.round(num(times)));
        var each = total / n;
        var fee = 0;
        var rounds = Math.min(n, PERSONAL_ROUNDS);
        var perRound = round2((bySource.general || 0) / rounds);
        if (perRound > 0 && perRound >= (rates.fee_free_below || 0)) {
            fee = rates.fee_type === 'percentage' ? perRound * rates.fee / 100 : rates.fee;
            fee = round2(Math.max(rates.fee_min, Math.min(rates.fee_max, fee))) * rounds;
        }
        tax = round2(tax);
        return {
            total: total, general: round2(bySource.general || 0), times: n, each: round2(each), fee: round2(fee), tax: tax,
            net: Math.max(0, round2(total - fee - tax)),
            belowMin: total > 0 && round2(each) < rates.min,
            aboveMax: round2(each) > rates.max
        };
    }

    /** 1234.5 → "1,234.50" · เลขเต็มไม่มีทศนิยม */
    function baht(value, digits) {
        var n = round2(Number(value) || 0);
        var d = digits === undefined ? (Number.isInteger(n) ? 0 : 2) : digits;
        return n.toLocaleString('th-TH', { minimumFractionDigits: d, maximumFractionDigits: d });
    }
    /** ตัวเลขย่อสำหรับแกนกราฟ */
    function short(value) {
        var n = Number(value) || 0;
        if (n >= 1e6) return baht(n / 1e6, n % 1e6 ? 1 : 0) + ' ล้าน';
        if (n >= 1e4) return baht(n / 1e3, 0) + 'K';
        return baht(n);
    }
    /** ขอบบนของแกนที่เป็นเลขกลม */
    function niceMax(value) {
        if (!(value > 0)) return 1;
        var pow = Math.pow(10, Math.floor(Math.log10(value)));
        var step = [1, 2, 2.5, 5, 10].find(function (s) { return value <= s * pow; });
        return step * pow;
    }

    var plan = {
        MAX_TEAM: MAX_TEAM, num: num, round2: round2, floor2: floor2, riderJob: riderJob, shopPrice: shopPrice, teamSizes: teamSizes,
        maxPv: maxPv, splitGp: splitGp, splitTrip: splitTrip, orderFlow: orderFlow, flowPaths: flowPaths, teamMonth: teamMonth, teamDividend: teamDividend, teamPv: teamPv, withdraw: withdraw, baht: baht, short: short, niceMax: niceMax
    };
    root.NvmPlan = plan;
    if (typeof document === 'undefined') return;

    // ═══════════════════════════════════════════════════════════════
    // Alpine
    // ═══════════════════════════════════════════════════════════════

    /** จำค่าที่กรอกไว้ในเครื่อง (เปิดหน้าใหม่ค่าเดิมยังอยู่) — เบราว์เซอร์ที่ปิด storage ใช้งานได้ตามปกติ */
    function load(key) { try { return JSON.parse(localStorage.getItem(key)) || null; } catch (e) { return null; } }
    function save(key, value) { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* ไม่เป็นไร */ } }
    function clone(value) { return JSON.parse(JSON.stringify(value)); }
    /** รับเฉพาะคีย์ที่รู้จักและชนิดตรงกัน (กันค่าจากรุ่นเก่าทำหน้าพัง) */
    function merge(base, saved) {
        Object.keys(base).forEach(function (key) {
            if (!saved || saved[key] === undefined || saved[key] === null) return;
            if (base[key] && typeof base[key] === 'object' && !Array.isArray(base[key])) merge(base[key], saved[key]);
            else if (typeof base[key] === typeof saved[key]) base[key] = saved[key];
        });
        return base;
    }

    document.addEventListener('alpine:init', function () {
        var rates = root.NVM_PLAN;
        if (!rates) return;
        var Alpine = root.Alpine;

        // ── แถบเลื่อน + ช่องพิมพ์ ────────────────────────────────
        // ค่าผูกกับตัวแม่ผ่าน x-modelable · พิมพ์เกินขอบจะถูกดึงกลับเมื่อออกจากช่อง
        Alpine.data('nvmPlanSlider', function (min, max) {
            return {
                value: 0,
                min: min,
                max: max,
                get fill() { return Math.min(100, Math.max(0, (num(this.value) - this.min) / (this.max - this.min) * 100)) + '%'; },
                clamp() { this.value = Math.min(this.max, Math.max(this.min, num(this.value))); }
            };
        });

        // ═══ หน้าจำลองรายได้ ═══
        var INCOME_KEY = 'nvm-plan-income-v1';
        var TRIP_FEE = riderJob(rates.rider, 3).fee;
        var DEFAULTS = {
            on: { shop: false, rider: false, friends: true, fortune: false, team: false, zone: false, live: false },
            shop: { kind: 'fresh', pkg: rates.shop.packages[0].slug, vat: false, firstMonth: false, price: 120, orders: 150, cost: 60, pv: 0, bonus: 0 },
            rider: { jobs: 8, days: 20, km: 3, tip: 0, fuel: 80 },
            friends: { direct: 5, spread: 2, depth: 2, pv: 200, rank: 0 },
            fortune: { direct: 10, second: 10 },
            team: { direct: 3, spread: 2, depth: 3, spend: 1000, gpRate: rates.shop.fresh_rate, trips: 4, fee: TRIP_FEE },
            zone: { shops: 10, orders: 100, price: 120, gpRate: rates.shop.fresh_rate, trips: 50, fee: TRIP_FEE },
            live: { gift: 1000, tip: 200, service: 0 },
            times: 1,
            goal: 10000
        };
        var PRESETS = {
            market: { on: { shop: true, friends: false }, shop: { kind: 'fresh', price: 80, orders: 300, cost: 45, firstMonth: false } },
            online: { on: { shop: true, friends: false }, shop: { kind: 'online', price: 350, orders: 80, cost: 210, firstMonth: false } },
            rider: { on: { rider: true, friends: false }, rider: { jobs: 6, days: 22, km: 3, tip: 0, fuel: 60 } },
            friend: { on: { friends: true, fortune: true }, friends: { direct: 5, spread: 2, depth: 2, pv: 200 }, fortune: { direct: 10, second: 10 } },
            builder: { on: { friends: true, team: true, fortune: true }, team: { direct: 5, spread: 2, depth: 4, spend: 1000 } }
        };

        Alpine.data('nvmPlanIncome', function (roles, preset) {
            // ⚠️ ตัวที่มี getter ต้องเป็น "ปลายทาง" ของ Object.assign เสมอ (ถ้าเป็นต้นทาง getter จะถูกคำนวณครั้งเดียวแล้วกลายเป็นค่าตายตัว)
            return Object.assign({
                rates: rates,
                roles: roles,

                init() {
                    if (preset && roles[preset]) {
                        // ลิงก์จากห้องเรียน/น้อง Eve ระบุบทบาทมา → เปิดบทบาทนั้นอย่างเดียว
                        Object.keys(this.on).forEach(function (key) { this.on[key] = key === preset; }, this);
                    }
                    this.$watch('snapshot', function (value) { save(INCOME_KEY, JSON.parse(value)); });
                },
                get snapshot() {
                    var out = {};
                    Object.keys(DEFAULTS).forEach(function (key) { out[key] = this[key]; }, this);
                    return JSON.stringify(out);
                },
                baht: baht,
                // บทบาทที่ไม่อยู่ในหน้านี้ไม่ถูกนับ แม้เครื่องนี้เคยบันทึกว่าเปิดไว้
                get activeKeys() { return Object.keys(this.on).filter(function (key) { return this.on[key] && roles[key]; }, this); },

                usePreset(name) {
                    var base = clone(DEFAULTS);
                    Object.keys(base.on).forEach(function (key) { base.on[key] = false; });
                    merge(base, PRESETS[name]);
                    Object.keys(base).forEach(function (key) { this[key] = base[key]; }, this);
                },
                reset() { Object.assign(this, clone(DEFAULTS)); },

                // ── แต่ละบทบาท: in = เงินเข้ากระเป๋าต่อเดือน · cost = ต้นทุนนอกระบบ · source = ที่มาของเงิน (ใช้คิดภาษี) ──
                get gpRate() {
                    if (this.shop.firstMonth) return 0;
                    if (this.shop.kind === 'fresh') return rates.shop.fresh_rate;
                    var pkg = this.pkg;
                    return pkg ? pkg.rate : 0;
                },
                get pkg() {
                    var slug = this.shop.pkg;
                    return rates.shop.packages.find(function (p) { return p.slug === slug; }) || rates.shop.packages[0];
                },
                get vatShop() { return this.shop.kind === 'online' && !!this.shop.vat; },
                get price() { return shopPrice(rates.shop, this.shop.price, this.gpRate, this.vatShop); },
                get shopNet() { return Math.max(0, round2(num(this.shop.price) - num(this.shop.pv) - (this.shop.kind === 'fresh' ? num(this.shop.bonus) : 0))); },
                get job() { return riderJob(rates.rider, this.rider.km); },
                get friendTeam() { return teamSizes(this.friends.direct, this.friends.spread, this.friends.depth, rates.pv.levels.length); },
                get rank() { return rates.pv.ranks[this.friends.rank] || { name: '', multiplier: 1 }; },
                get friendPv() { return teamPv(rates.pv, this.friendTeam.levels, this.friends.pv, this.rank.multiplier); },
                get bizTeam() { return teamSizes(this.team.direct, this.team.spread, this.team.depth, rates.gp.levels.length); },
                get bizDividend() { return teamDividend(rates, this.bizTeam.levels, this.team.spend, this.team.gpRate, this.team.trips, this.team.fee); },
                get zoneGp() { return round2(round2(num(this.zone.price) * num(this.zone.gpRate) / 100) * Math.round(num(this.zone.shops)) * Math.round(num(this.zone.orders))); },

                get zoneTrips() { return Math.round(num(this.zone.shops)) * Math.round(num(this.zone.trips)); },
                get zoneTripIncome() { return round2(splitTrip(rates, this.zone.fee).zone * this.zoneTrips); },

                get result() {
                    var s = this.shop, r = this.rider, f = this.fortune, l = this.live;
                    var orders = Math.round(num(s.orders)), jobs = Math.round(num(r.jobs)) * Math.round(num(r.days));
                    var pkgFee = s.kind === 'online' && this.pkg ? this.pkg.price : 0;
                    return {
                        shop: { in: round2(this.shopNet * orders), cost: round2(num(s.cost) * orders + pkgFee), source: s.kind === 'fresh' ? 'fresh' : (this.vatShop ? 'shop' : 'shop_no_vat') },
                        rider: { in: round2((this.job.rider + num(r.tip)) * jobs), cost: round2(num(r.fuel) * Math.round(num(r.days))), source: 'rider' },
                        friends: { in: this.friendPv.total, cost: 0, source: 'general' },
                        fortune: { in: round2(Math.round(num(f.direct)) * rates.fortune.level1 + Math.round(num(f.second)) * rates.fortune.level2), cost: 0, source: 'general' },
                        team: { in: this.bizDividend.total, cost: 0, source: 'general' },
                        zone: { in: round2(floor2(this.zoneGp * num(rates.gp.zone) / 100) + this.zoneTripIncome), cost: 0, source: 'general' },
                        live: { in: round2(num(l.gift) * rates.gifts.gift / 100 + num(l.tip) * rates.gifts.tip / 100), cost: 0, source: 'general' }
                    };
                },
                get rows() {
                    var result = this.result, total = 0;
                    var rows = this.activeKeys.map(function (key) { total += result[key].in; return { key: key, name: roles[key], amount: result[key].in }; });
                    return rows.sort(function (a, b) { return b.amount - a.amount; })
                        .map(function (row) { row.pct = total > 0 ? row.amount / total * 100 : 0; return row; });
                },
                // ค่างานช่าง (คิดแบบลูกค้าจ่ายผู้ให้บริการเอง): ไม่ผ่านกระเป๋า จึงไม่มีค่าธรรมเนียมและภาษีตอนถอน
                get direct() { return this.activeKeys.indexOf('live') > -1 ? round2(Math.max(0, num(this.live.service))) : 0; },
                get total() { return round2(this.rows.reduce(function (a, r) { return a + r.amount; }, 0)); },
                get cost() { var result = this.result; return round2(this.activeKeys.reduce(function (a, key) { return a + result[key].cost; }, 0)); },
                get out() {
                    var result = this.result, by = {};
                    this.activeKeys.forEach(function (key) { by[result[key].source] = (by[result[key].source] || 0) + result[key].in; });
                    return withdraw(rates.withdraw, by, this.times);
                },
                get left() { return round2(this.out.net + this.direct - this.cost); },

                // ── ตั้งเป้า: ถ้าทำบทบาทเดียวต้องทำเท่าไร (คิดจากค่าที่ตั้งไว้ในการ์ด) ──
                get goals() {
                    var goal = num(this.goal), self = this;
                    var perOrder = round2(this.shopNet - num(this.shop.cost));
                    var riderDay = round2((this.job.rider + num(this.rider.tip)));
                    var days = Math.max(1, Math.round(num(this.rider.days)));
                    var fuel = num(this.rider.fuel) * days;
                    var pkgFee = this.shop.kind === 'online' && this.pkg ? this.pkg.price : 0;
                    var list = {
                        shop: perOrder > 0
                            ? { big: baht(Math.ceil((goal + pkgFee) / perOrder)) + ' ออเดอร์', note: 'กำไรออเดอร์ละ ' + baht(perOrder) + ' บาท หรือวันละ ' + baht(Math.ceil((goal + pkgFee) / perOrder / 30)) + ' ออเดอร์' }
                            : { big: 'ยังไม่มีกำไร', note: 'ต้นทุนสูงกว่าเงินที่ร้านได้ต่อออเดอร์ ลองปรับราคาหรือต้นทุน' },
                        rider: riderDay > 0
                            ? { big: 'วันละ ' + baht(Math.ceil((goal + fuel) / riderDay / days)) + ' งาน', note: 'วิ่ง ' + days + ' วัน งานละ ' + baht(riderDay) + ' บาท รวมค่าน้ำมันแล้ว' }
                            : null,
                        friends: this.friendTeam.total > 0 && this.friendPv.total > 0
                            ? { big: baht(Math.ceil(goal / this.friendPv.total * this.friendTeam.total)) + ' คนที่ซื้อทุกเดือน', note: 'รูปทีมแบบเดิม ซื้อคนละ ' + baht(this.friends.pv) + ' PV' }
                            : null,
                        fortune: rates.fortune.level1 > 0
                            ? { big: baht(Math.ceil(goal / rates.fortune.level1)) + ' บิล', note: 'จากเพื่อนที่คุณแนะนำตรง บิลละ ' + baht(rates.fortune.level1) + ' บาท' }
                            : null,
                        team: this.bizTeam.total > 0 && this.bizDividend.total > 0
                            ? { big: baht(Math.ceil(goal / this.bizDividend.total * this.bizTeam.total)) + ' คนที่ซื้อทุกเดือน', note: 'รูปทีมแบบเดิม ซื้อคนละ ' + baht(this.team.spend) + ' บาท' }
                            : null,
                        zone: this.result.zone.in > 0
                            ? { big: baht(Math.ceil(goal / this.result.zone.in * Math.round(num(this.zone.shops)))) + ' ร้านในเขต', note: 'ร้านละ ' + baht(this.zone.orders) + ' ออเดอร์ และ ' + baht(this.zone.trips) + ' เที่ยวส่งต่อเดือน' }
                            : null,
                        live: { big: 'ของขวัญ ' + baht(Math.ceil(goal / (rates.gifts.gift / 100))) + ' บาท', note: 'คุณได้ ' + baht(rates.gifts.gift) + '% ของมูลค่าของขวัญ' }
                    };
                    return this.activeKeys.filter(function (key) { return list[key]; }).map(function (key) { return Object.assign({ key: key, name: self.roles[key] }, list[key]); });
                },

                // ── ข้อสังเกตจากตัวเลขที่ผู้ใช้กรอก ──
                get tips() {
                    var tips = [], w = this.out, wr = rates.withdraw;
                    if (this.on.shop) {
                        if (this.shopNet > 0 && num(this.shop.cost) >= this.shopNet) tips.push({ tone: 'warn', text: 'ต้นทุนต่อออเดอร์สูงกว่าเงินที่ร้านได้ ขายเพิ่มจะขาดทุนเพิ่ม ลองปรับราคาหรือลดต้นทุนก่อน' });
                        if (this.shop.kind === 'online' && !this.shop.firstMonth && rates.shop.packages.length > 1) {
                            var now = this.pkg, price = num(this.shop.price);
                            var better = rates.shop.packages.filter(function (p) { return p.price > 0 && p.rate < now.rate; })[0];
                            if (better) tips.push({ tone: 'info', text: 'แพ็กเกจ ' + better.name + ' ทำให้ลูกค้าเห็นราคาถูกลงออเดอร์ละ ' + baht(shopPrice(rates.shop, price, now.rate, this.vatShop).online - shopPrice(rates.shop, price, better.rate, this.vatShop).online) + ' บาท ร้านได้เท่าเดิม ค่าแพ็กเกจเดือนละ ' + baht(better.price) + ' บาท' });
                        }
                        if (this.shop.firstMonth) tips.push({ tone: 'info', text: 'เดือนแรกลูกค้าเห็นราคาเท่าราคาร้าน ใช้ช่วงนี้เก็บรีวิวและลูกค้าประจำให้มากที่สุด' });
                    }
                    if (this.on.rider && num(this.rider.km) > rates.rider.free_km) {
                        var nearer = riderJob(rates.rider, rates.rider.free_km);
                        tips.push({ tone: 'info', text: 'งานระยะ ' + baht(this.rider.km) + ' กม. ได้ ' + baht(this.job.rider) + ' บาท งานใกล้ ' + baht(rates.rider.free_km) + ' กม. ได้ ' + baht(nearer.rider) + ' บาท รับงานใกล้หลายงานติดกันช่วยประหยัดน้ำมัน' });
                    }
                    if (this.on.friends && rates.pv.own_pv > 0) tips.push({ tone: 'warn', text: 'ค่าแนะนำซื้อของจะจ่ายเมื่อเดือนนั้นคุณมียอดของตัวเอง ' + baht(rates.pv.own_pv) + ' PV หรือมีบิลดูดวงที่จ่ายแล้ว 1 บิล' });
                    if (this.on.team && !this.on.friends) tips.push({ tone: 'info', text: 'คนกลุ่มเดียวกันที่ซื้อสินค้ามี PV ให้ค่าแนะนำ 5 ชั้นอีกก้อน ลองเปิดบทบาท ' + this.roles.friends });
                    if (wr.fee_free_below > 0 && w.fee > 0 && w.times === 1 && num(this.out.general) / 2 < wr.fee_free_below) {
                        tips.push({ tone: 'info', text: 'แบ่งถอนเดือนละ 2 รอบให้แต่ละรอบไม่ถึง ' + baht(wr.fee_free_below) + ' บาท จะไม่เสียค่าธรรมเนียม' });
                    }
                    if (w.belowMin) tips.push({ tone: 'warn', text: 'ถอนได้ขั้นต่ำครั้งละ ' + baht(wr.min) + ' บาท เก็บยอดให้ถึงก่อนแล้วค่อยถอน' });
                    if (w.aboveMax) tips.push({ tone: 'warn', text: 'ถอนได้ไม่เกินครั้งละ ' + baht(wr.max) + ' บาท เพิ่มจำนวนครั้งที่ถอนในเดือนนั้น' });
                    if (this.activeKeys.length === 1) tips.push({ tone: 'info', text: 'หนึ่งบัญชีทำได้หลายบทบาท ลองเปิดบทบาทที่สองดูว่าช่วยได้แค่ไหน' });
                    return tips;
                }
            }, merge(clone(DEFAULTS), load(INCOME_KEY)));
        });

        // ═══ หน้าจำลองปันผล ═══
        // ออเดอร์ตัวอย่างใบเดียวด้านบนเป็นฐานของทุกตัวเลขในหน้า: ทั้งเดือน = ส่วนแบ่งต่อออเดอร์ × จำนวนออเดอร์
        var DIVIDEND_KEY = 'nvm-plan-dividend-v2';
        var DIVIDEND = {
            order: { kind: 'online', pkg: rates.shop.packages[0].slug, firstMonth: false, price: 300, promo: 0, pv: 30, rider: true, km: 3, fee: 30 },
            direct: 3, spread: 2, depth: 5, orders: 4, rank: 0,
            on: { rider: false, fortune: false, zone: false, lead: false },
            jobs: 8, days: 20, fortuneDirect: 10, fortuneSecond: 10, zoneOrders: 1000, companyOrders: 10000
        };

        Alpine.data('nvmPlanDividend', function (teamUrl, sourceNames, targetNames) {
            return Object.assign({
                rates: rates,
                counts: [],
                manual: false,
                table: false,
                hover: null,
                focus: '',
                busy: false,
                message: '',

                init() {
                    this.follow();
                    this.$watch('shape', this.follow.bind(this));
                    this.$watch('snapshot', function (value) { this.dropFocus(); save(DIVIDEND_KEY, JSON.parse(value)); }.bind(this));
                },
                get shape() { return [this.direct, this.spread, this.depth].join('|'); },
                /** ขยับแถบเลื่อนรูปทีม = กลับไปใช้จำนวนคนตามแถบ */
                follow() { this.manual = false; this.message = ''; this.counts = teamSizes(this.direct, this.spread, this.depth, rates.gp.levels.length).levels; },
                get snapshot() {
                    var out = {};
                    Object.keys(DIVIDEND).forEach(function (key) { out[key] = this[key]; }, this);
                    return JSON.stringify(out);
                },
                baht: baht,
                short: short,

                // ── หนึ่งออเดอร์ ──
                get flow() { return orderFlow(rates, this.order); },
                get sourceKeys() { var flow = this.flow; return Object.keys(sourceNames).filter(function (key) { return flow.from[key] > 0; }); },
                get targetKeys() { var flow = this.flow; return Object.keys(targetNames).filter(function (key) { return flow.to[key] > 0; }); },
                get chart() { return flowPaths(this.flow, this.sourceKeys, this.targetKeys, 62); },
                /** ตำแหน่งแท่งหัวท้ายของเส้นเงิน เป็น % ของความสูงแผนภาพ */
                bar(key) { var b = this.chart.bars[key]; return b ? { '--y': b.y + 'px', '--h': b.h + 'px' } : { '--h': '0px' }; },
                dim(source, target) { return this.focus !== '' && this.focus !== target && this.focus !== source; },
                toggleFocus(key) { this.focus = this.focus === key ? '' : key; },
                /** ก้อนที่เลือกดูหายไปจากออเดอร์นี้ = กลับไปแสดงทุกเส้น */
                dropFocus() { if (this.sourceKeys.concat(this.targetKeys).indexOf(this.focus) < 0) this.focus = ''; },
                /** ตั้ง PV เกินเพดานของราคานี้อยู่ */
                get pvMax() { return maxPv(rates.shop, this.order.price); },
                get pvOver() { return num(this.order.pv) > this.pvMax; },
                get splitTotal() { var from = this.flow.from; return round2(Object.keys(from).reduce(function (a, key) { return a + from[key]; }, 0)); },
                /** "GP 15.00 · ค่าส่ง 1.70" — ก้อนที่ผู้รับคนนี้ได้ */
                madeOf(target) {
                    var flow = this.flow;
                    return this.sourceKeys.filter(function (s) { return flow.sources[s][target] > 0; })
                        .map(function (s) { return sourceNames[s] + ' ' + baht(flow.sources[s][target]); }).join(' · ');
                },

                // ── ทั้งเดือน ──
                get people() { return this.counts.reduce(function (a, n) { return a + Math.round(num(n)); }, 0); },
                get capped() { return !this.manual && teamSizes(this.direct, this.spread, this.depth, rates.gp.levels.length).capped; },
                get dividend() { return teamMonth(this.flow, this.counts, this.orders); },
                get rankRow() { return rates.pv.ranks[this.rank] || { name: '', multiplier: 1 }; },
                get referral() {
                    var times = Math.round(num(this.orders));
                    var one = teamPv(rates.pv, this.counts, this.flow.pv, this.rankRow.multiplier);
                    var rows = one.rows.map(function (r) { return Object.assign({}, r, { each: round2(r.each * times), total: round2(r.total * times) }); });
                    return { rows: rows, total: round2(one.total * times) };
                },
                get tripPay() { return riderJob(rates.rider, this.order.km); },
                get riderIncome() { return round2(this.tripPay.rider * Math.round(num(this.jobs)) * Math.round(num(this.days))); },
                get fortuneIncome() { return round2(Math.round(num(this.fortuneDirect)) * rates.fortune.level1 + Math.round(num(this.fortuneSecond)) * rates.fortune.level2); },
                /** ส่วนของผู้รับหนึ่งกลุ่มจากออเดอร์แบบนี้ n ใบ */
                monthly(target, orders) { return round2((this.flow.to[target] || 0) * Math.round(num(orders))); },
                get mine() {
                    var self = this, list = [
                        { key: 'team', amount: this.dividend.total },
                        { key: 'referral', amount: this.referral.total },
                        { key: 'rider', amount: this.on.rider ? this.riderIncome : 0 },
                        { key: 'fortune', amount: this.on.fortune ? this.fortuneIncome : 0 }
                    ];
                    // ไม่มีคีย์ในอัตรา = ไม่นับ แม้เครื่องนี้เคยบันทึกว่าเปิดไว้
                    if (rates.gp.zone !== undefined) list.push({ key: 'zone', amount: this.on.zone ? self.monthly('zone', this.zoneOrders) : 0 });
                    if (rates.gp.lead !== undefined) list.push({ key: 'lead', amount: this.on.lead ? self.monthly('lead', this.companyOrders) : 0 });
                    return list;
                },
                get total() { return round2(this.mine.reduce(function (a, row) { return a + row.amount; }, 0)); },
                part(key) {
                    var row = this.mine.find(function (r) { return r.key === key; });
                    return row ? row.amount : 0;
                },
                width(key) { return { '--w': (this.total > 0 ? this.part(key) / this.total * 100 : 0) + '%' }; },
                get out() { var rider = this.part('rider'); return withdraw(rates.withdraw, { general: round2(this.total - rider), rider: rider }, 1); },
                get axisMax() { return niceMax(Math.max.apply(null, this.dividend.rows.map(function (r) { return r.total; }))); },
                get active() { return this.hover === null ? this.best : this.dividend.rows[this.hover]; },
                get best() { return this.dividend.rows.reduce(function (a, r) { return !a || r.total > a.total ? r : a; }, null); },
                setCount(index, value) {
                    this.manual = true;
                    this.counts = this.counts.map(function (n, i) { return i === index ? Math.min(MAX_TEAM, Math.round(num(value))) : n; });
                },

                async useMyTeam() {
                    if (this.busy) return;
                    this.busy = true;
                    this.message = '';
                    try {
                        var response = await fetch(teamUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        var data = await response.json().catch(function () { return {}; });
                        if (!response.ok || !data.success) throw new Error(data.message || '');
                        var source = data.is_business ? data.business : data.consumer;
                        var total = source.reduce(function (a, n) { return a + n; }, 0);
                        if (!total) {
                            this.message = 'ทีมของคุณยังไม่มีคน ใช้ตัวเลขตัวอย่างไปก่อนได้';
                            return;
                        }
                        this.counts = rates.gp.levels.map(function (row, i) { return source[i] || 0; });
                        this.manual = true;
                        this.message = data.is_business
                            ? 'ใส่จำนวนนักธุรกิจในทีมจริงของคุณแล้ว ' + baht(total) + ' คน'
                            : 'ใส่จำนวนคนในผังผู้บริโภคของคุณแล้ว ' + baht(total) + ' คน ต้องอัปเกรดเป็นนักธุรกิจก่อนจึงจะได้ส่วนแบ่ง 20 ชั้น';
                    } catch (error) {
                        this.message = error.message && /[฀-๿]/.test(error.message) ? error.message : 'ดึงข้อมูลทีมไม่สำเร็จ กรุณาลองใหม่อีกครั้ง';
                    } finally {
                        this.busy = false;
                    }
                }
            }, merge(clone(DIVIDEND), load(DIVIDEND_KEY)));
        });
    });
})(typeof window !== 'undefined' ? window : globalThis);
