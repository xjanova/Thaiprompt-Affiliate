/**
 * เครื่องคำนวณแผนรายได้ — ใช้ร่วมกันระหว่างหน้าจำลองรายได้และหน้าจำลองปันผล
 *
 * ทุกอัตรามาจาก window.NVM_PLAN (App\Services\IncomePlanRates อ่านจากค่าตั้งจริง) ห้ามพิมพ์อัตราไว้ในไฟล์นี้
 * สูตรต้องตรงกับตัวที่จ่ายเงินจริง:
 *   ค่าส่ง        = DeliveryFeeCalculator::quoteForDistance + split
 *   ค่าแนะนำ 5 ชั้น = MlmCommissionService::levelAmountFor (ปัดลงเป็นสตางค์)
 *   ส่วนแบ่ง GP     = GpSplitService::planForBuyer (ปัดลงเป็นสตางค์ต่อชั้น)
 *   ถอนเงิน       = WalletSetting::calculateWithdrawalFee + WithdrawalTaxService (ภาษีตามที่มาของเงิน)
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

    /** GP ก้อนหนึ่งแบ่งเป็นสามส่วน + ส่วนของแต่ละชั้นในก้อนสายงาน */
    function splitGp(rates, gp) {
        var zone = floor2(gp * rates.zone / 100);
        var team = floor2(gp * rates.team / 100);
        return {
            gp: gp,
            zone: zone,
            team: team,
            system: round2(gp - zone - team),
            levels: rates.levels.map(function (row) { return { level: row.level, share: row.share, amount: floor2(team * row.share / 100) }; })
        };
    }

    /** ปันผลสายงานต่อเดือน: คนในชั้น × ยอดซื้อต่อคน */
    function teamDividend(rates, counts, spend, gpRate) {
        var each = splitGp(rates, round2(num(spend) * num(gpRate) / 100));
        var rows = each.levels.map(function (row, i) {
            var people = Math.round(num(counts[i]));
            return { level: row.level, share: row.share, people: people, each: row.amount, total: round2(row.amount * people) };
        });
        return { rows: rows, perPersonGp: each.gp, total: round2(rows.reduce(function (a, r) { return a + r.total; }, 0)) };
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
        splitGp: splitGp, teamDividend: teamDividend, teamPv: teamPv, withdraw: withdraw, baht: baht, short: short, niceMax: niceMax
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
        var DEFAULTS = {
            on: { shop: false, rider: false, friends: true, fortune: false, team: false, zone: false, live: false },
            shop: { kind: 'fresh', pkg: rates.shop.packages[0].slug, vat: false, firstMonth: false, price: 120, orders: 150, cost: 60, pv: 0, bonus: 0 },
            rider: { jobs: 8, days: 20, km: 3, tip: 0, fuel: 80 },
            friends: { direct: 5, spread: 2, depth: 2, pv: 200, rank: 0 },
            fortune: { direct: 10, second: 10 },
            team: { direct: 3, spread: 2, depth: 3, spend: 1000, gpRate: rates.shop.fresh_rate },
            zone: { shops: 10, orders: 100, price: 120, gpRate: rates.shop.fresh_rate },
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
                get activeKeys() { return Object.keys(this.on).filter(function (key) { return this.on[key]; }, this); },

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
                get shopNet() { return Math.max(0, round2(num(this.shop.price) - num(this.shop.pv) - num(this.shop.bonus))); },
                get job() { return riderJob(rates.rider, this.rider.km); },
                get friendTeam() { return teamSizes(this.friends.direct, this.friends.spread, this.friends.depth, rates.pv.levels.length); },
                get rank() { return rates.pv.ranks[this.friends.rank] || { name: '', multiplier: 1 }; },
                get friendPv() { return teamPv(rates.pv, this.friendTeam.levels, this.friends.pv, this.rank.multiplier); },
                get bizTeam() { return teamSizes(this.team.direct, this.team.spread, this.team.depth, rates.gp.levels.length); },
                get bizDividend() { return teamDividend(rates.gp, this.bizTeam.levels, this.team.spend, this.team.gpRate); },
                get zoneGp() { return round2(round2(num(this.zone.price) * num(this.zone.gpRate) / 100) * Math.round(num(this.zone.shops)) * Math.round(num(this.zone.orders))); },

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
                        zone: { in: floor2(this.zoneGp * rates.gp.zone / 100), cost: 0, source: 'general' },
                        live: { in: round2(num(l.gift) * rates.gifts.gift / 100 + num(l.tip) * rates.gifts.tip / 100 + num(l.service) * rates.service.percent / 100), cost: 0, source: 'general' }
                    };
                },
                get rows() {
                    var result = this.result, total = 0;
                    var rows = this.activeKeys.map(function (key) { total += result[key].in; return { key: key, name: roles[key], amount: result[key].in }; });
                    return rows.sort(function (a, b) { return b.amount - a.amount; })
                        .map(function (row) { row.pct = total > 0 ? row.amount / total * 100 : 0; return row; });
                },
                get total() { return round2(this.rows.reduce(function (a, r) { return a + r.amount; }, 0)); },
                get cost() { var result = this.result; return round2(this.activeKeys.reduce(function (a, key) { return a + result[key].cost; }, 0)); },
                get out() {
                    var result = this.result, by = {};
                    this.activeKeys.forEach(function (key) { by[result[key].source] = (by[result[key].source] || 0) + result[key].in; });
                    return withdraw(rates.withdraw, by, this.times);
                },
                get left() { return round2(this.out.net - this.cost); },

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
                            ? { big: baht(Math.ceil(goal / this.result.zone.in * Math.round(num(this.zone.shops)))) + ' ร้านในเขต', note: 'ร้านละ ' + baht(this.zone.orders) + ' ออเดอร์ต่อเดือน' }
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
        var DIVIDEND_KEY = 'nvm-plan-dividend-v1';
        var DIVIDEND = {
            bill: 200, gpRate: rates.shop.fresh_rate,
            direct: 3, spread: 2, depth: 5, spend: 1000, pv: 100, rank: 0, zoneOn: false, zoneGp: 5000, manual: false
        };

        Alpine.data('nvmPlanDividend', function (teamUrl) {
            return Object.assign({
                rates: rates,
                counts: [],
                table: false,
                hover: null,
                busy: false,
                message: '',

                init() {
                    this.follow();
                    this.$watch('shape', this.follow.bind(this));
                    this.$watch('snapshot', function (value) { save(DIVIDEND_KEY, JSON.parse(value)); });
                },
                get shape() { return [this.direct, this.spread, this.depth].join('|'); },
                /** ขยับแถบเลื่อนรูปทีม = กลับไปใช้จำนวนคนตามแถบ */
                follow() { this.manual = false; this.message = ''; this.counts = teamSizes(this.direct, this.spread, this.depth, rates.gp.levels.length).levels; },
                get snapshot() {
                    var out = {};
                    Object.keys(DIVIDEND).forEach(function (key) { out[key] = key === 'manual' ? false : this[key]; }, this);
                    return JSON.stringify(out);
                },
                baht: baht,
                short: short,

                // ── บิลเดียว ──
                get one() { return splitGp(rates.gp, round2(num(this.bill) * num(this.gpRate) / 100)); },
                get parts() {
                    var one = this.one;
                    return [
                        { key: 'team', name: 'สายงานนักธุรกิจ', pct: rates.gp.team, amount: one.team },
                        { key: 'zone', name: 'ผู้จัดการเขตของร้าน', pct: rates.gp.zone, amount: one.zone },
                        { key: 'system', name: 'ค่าบริหารระบบ', pct: rates.gp.system, amount: one.system }
                    ];
                },

                // ── ทั้งทีม ──
                get people() { return this.counts.reduce(function (a, n) { return a + Math.round(num(n)); }, 0); },
                get capped() { return !this.manual && teamSizes(this.direct, this.spread, this.depth, rates.gp.levels.length).capped; },
                get dividend() { return teamDividend(rates.gp, this.counts, this.spend, this.gpRate); },
                get rankRow() { return rates.pv.ranks[this.rank] || { name: '', multiplier: 1 }; },
                get referral() { return teamPv(rates.pv, this.counts, this.pv, this.rankRow.multiplier); },
                get zoneIncome() { return this.zoneOn ? floor2(num(this.zoneGp) * rates.gp.zone / 100) : 0; },
                get total() { return round2(this.dividend.total + this.referral.total + this.zoneIncome); },
                get out() { return withdraw(rates.withdraw, { general: this.total }, 1); },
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
