{{--
    🎁 ปุ่ม + แผ่นล่าง (bottom sheet) ส่งสติ๊กเกอร์ของขวัญ / ทิป

    ใช้:
      <x-gifts.gift-sheet recipient-role="rider" context-type="fresh_market_order" :context-id="$order->id"
                          :recipient-user-id="$riderUserId" recipient-name="สมชาย" label="ทิปไรเดอร์" />

    props:
      recipientRole    rider|store|host
      contextType      rider_job|order|fresh_market_order|live_session
      contextId        id ของบริบท
      recipientUserId  (ไม่บังคับ) เซิร์ฟเวอร์หาผู้รับเองจากบริบท ค่านี้ใช้ตรวจว่าตรงกันเท่านั้น
      recipientName    ชื่อที่แสดงในแผ่น
      label            ข้อความบนปุ่ม (ค่าเริ่มต้น "ส่งของขวัญ")
      compact          true = ปุ่มกลมเล็ก (ใช้ในหน้าไลฟ์)

    ราคาคิดที่เซิร์ฟเวอร์จากแคตตาล็อกเสมอ · กดยืนยันซ้ำ/เน็ตหลุดแล้วลองใหม่ใช้ idempotency_key เดิม = ไม่ตัดเงินซ้ำ
    🏅 แท็บ "ของแต่ง" (2026-12-20): สีชื่อ/ป้าย/กรอบรูป มอบให้ผู้รับ (ซื้อให้ตัวเองไม่ได้ — เซิร์ฟเวอร์ตรวจ)
    🔐 PIN (2026-12-20): ยอดเกินค่าที่แอดมินตั้ง → ขั้นยืนยันต้องใส่ PIN 6 หลัก · ยังไม่มี PIN → ตั้งได้ในแผ่นนี้ (POST gifts.pin)
    ส่งสำเร็จ → ยิง window "gift-celebrate" (แอนิเมชัน) และ "gift-sent"
--}}
@props([
    'recipientRole',
    'contextType',
    'contextId',
    'recipientUserId' => null,
    'recipientName' => null,
    'label' => null,
    'compact' => false,
])

@auth
@once
<script>
    /**
     * ตัวควบคุมแผ่นส่งของขวัญ (Alpine)
     */
    window.giftSheet = window.giftSheet || function (cfg) {
        const ROLE_LABELS = { rider: 'ไรเดอร์', store: 'ร้านค้า', host: 'ผู้ไลฟ์' };
        const newKey = () => {
            const bytes = new Uint8Array(12);
            (window.crypto || window.msCrypto).getRandomValues(bytes);
            return 'g' + Date.now().toString(36) + Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
        };

        return {
            cfg,
            open: false,
            loading: false,
            loadError: '',
            catalog: null,
            step: 'pick',
            tab: 'sticker',
            selected: null,
            selectedCosmetic: null,
            pin: '',
            newPin: '',
            newPin2: '',
            pinSaving: false,
            pinNote: '',
            qty: 1,
            tipAmount: '',
            message: '',
            sending: false,
            error: '',
            needTopup: false,
            key: null,

            roleLabel() { return ROLE_LABELS[this.cfg.recipientRole] || 'ผู้รับ'; },
            money(n) { return Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 }); },

            openSheet() {
                this.open = true;
                this.step = 'pick';
                this.error = '';
                this.needTopup = false;
                this.load(false);
            },
            close() { this.open = false; },

            async load(force) {
                if (this.catalog && !force) return;
                this.loading = true;
                this.loadError = '';
                try {
                    const res = await fetch(this.cfg.catalogUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok || !body.success) throw new Error(body.message || 'โหลดสติ๊กเกอร์ไม่สำเร็จ');
                    this.catalog = body.data;
                    this.catalog.cosmetics = this.catalog.cosmetics || [];
                    this.catalog.pin = this.catalog.pin || { required: false, min_amount: 0, has_pin: true, wait_note: null, wallet_locked: false };
                    if (!this.selected && this.catalog.items.length) this.selected = this.catalog.items[0].code;
                    if (!this.selectedCosmetic && this.catalog.cosmetics.length) this.selectedCosmetic = this.catalog.cosmetics[0].code;
                    if (!this.catalog.items.length) this.tab = this.catalog.cosmetics.length ? 'cosmetic' : 'tip';
                } catch (e) {
                    this.loadError = e.message || 'โหลดสติ๊กเกอร์ไม่สำเร็จ';
                } finally {
                    this.loading = false;
                }
            },

            item() { return (this.catalog?.items || []).find(i => i.code === this.selected) || null; },
            cosmetic() { return (this.catalog?.cosmetics || []).find(i => i.code === this.selectedCosmetic) || null; },
            cosmeticsOf(kind) { return (this.catalog?.cosmetics || []).filter(i => i.kind === kind); },
            durationText(c) { return c && c.duration_days ? 'ใช้ได้ ' + c.duration_days + ' วัน' : 'ถาวร'; },
            // ต้องใส่ PIN ไหม (ตัดสินที่เซิร์ฟเวอร์อีกชั้น)
            pinNeeded() { const p = this.catalog?.pin; return !!(p && p.required && this.total() > Number(p.min_amount || 0)); },
            clampQty() {
                const max = this.catalog?.limits?.max_quantity || 99;
                this.qty = Math.min(max, Math.max(1, parseInt(this.qty, 10) || 1));
            },
            total() {
                if (!this.catalog) return 0;
                if (this.tab === 'sticker') {
                    const item = this.item();
                    return item ? Math.round(item.price_thb * 100) * Math.max(1, parseInt(this.qty, 10) || 1) / 100 : 0;
                }
                if (this.tab === 'cosmetic') {
                    const c = this.cosmetic();
                    return c ? Math.round(c.price_thb * 100) / 100 : 0;
                }
                const amount = Math.round(parseFloat(this.tipAmount) * 100) / 100;
                return Number.isFinite(amount) && amount > 0 ? amount : 0;
            },
            feePercent() {
                if (!this.catalog) return 0;
                if (this.tab === 'cosmetic') return Math.max(0, 100 - (Number(this.catalog.fee.cosmetic_recipient_percent) || 0));
                const sticker = this.tab === 'sticker' || this.cfg.contextType === 'live_session';
                return Number(sticker ? this.catalog.fee.sticker_percent : this.catalog.fee.tip_percent) || 0;
            },
            summaryEmoji() {
                if (this.tab === 'cosmetic') return this.cosmetic()?.emoji || '🏅';
                return this.tab === 'sticker' ? (this.item()?.emoji || '🎁') : '💸';
            },
            summaryText() {
                if (this.tab === 'cosmetic') {
                    const c = this.cosmetic();
                    return c ? c.name_th + ' (' + this.durationText(c) + ')' : '';
                }
                if (this.tab === 'sticker') {
                    const item = this.item();
                    return item ? item.name_th + (this.qty > 1 ? ' x' + this.qty : '') : '';
                }
                return 'ทิป';
            },
            // เปลี่ยนสิ่งที่จะส่ง = คำขอใหม่ → ทิ้งคีย์เดิม
            resetKey() { this.key = null; this.error = ''; this.needTopup = false; this.pin = ''; },

            // ตั้ง PIN ครั้งแรก (บัญชีที่ยังไม่มี PIN) — ใช้ยืนยันทุกครั้งที่ส่ง
            async savePin() {
                if (this.pinSaving) return;
                this.pinNote = '';
                if (!/^\d{6}$/.test(this.newPin)) { this.pinNote = 'PIN ต้องเป็นตัวเลข 6 หลัก'; return; }
                if (this.newPin !== this.newPin2) { this.pinNote = 'PIN ยืนยันไม่ตรงกัน'; return; }
                this.pinSaving = true;
                try {
                    const res = await fetch(this.cfg.pinUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify({ pin: this.newPin, pin_confirmation: this.newPin2 }),
                    });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok || !body.success) {
                        if (body.code === 'PIN_ALREADY_SET') this.catalog.pin.has_pin = true;
                        this.pinNote = body.message || 'ตั้ง PIN ไม่สำเร็จ';
                        return;
                    }
                    this.catalog.pin.has_pin = true;
                    this.catalog.pin.wait_note = body.data?.wait_note || null;
                    this.newPin = ''; this.newPin2 = '';
                    this.pinNote = this.catalog.pin.wait_note ? 'ตั้ง PIN แล้ว' : 'ตั้ง PIN แล้ว ใส่ PIN เพื่อยืนยันการส่งได้เลย';
                } catch (e) {
                    this.pinNote = 'เชื่อมต่อไม่สำเร็จ ลองใหม่อีกครั้ง';
                } finally {
                    this.pinSaving = false;
                }
            },

            toConfirm() {
                this.error = '';
                this.clampQty();
                if (this.tab === 'tip' && this.total() < this.catalog.tip.min) {
                    this.error = 'ทิปขั้นต่ำ ฿' + this.money(this.catalog.tip.min);
                    return;
                }
                if (this.total() > this.catalog.tip.max_per_send) {
                    this.error = 'ยอดต่อครั้งต้องไม่เกิน ฿' + this.money(this.catalog.tip.max_per_send);
                    return;
                }
                if (this.catalog.wallet_balance !== null && this.total() > this.catalog.wallet_balance) {
                    this.needTopup = true;
                }
                this.pin = '';
                this.pinNote = '';
                this.step = 'confirm';
            },

            async submit() {
                if (this.sending) return;
                if (this.pinNeeded()) {
                    if (!this.catalog.pin.has_pin) { this.error = 'กรุณาตั้ง PIN กระเป๋าเงินก่อน'; return; }
                    if (this.catalog.pin.wait_note) { this.error = 'PIN ยังใช้ไม่ได้ กรุณายืนยันตัวก่อน'; return; }
                    if (!/^\d{6}$/.test(this.pin)) { this.error = 'กรุณาใส่ PIN 6 หลักเพื่อยืนยัน'; return; }
                }
                this.sending = true;
                this.error = '';
                this.needTopup = false;
                // คีย์เดิมถ้าเป็นการลองซ้ำของคำขอเดิม (กดซ้ำ/เน็ตหลุด) — ไม่ตัดเงินซ้ำ
                this.key = this.key || newKey();

                const payload = {
                    recipient_role: this.cfg.recipientRole,
                    recipient_user_id: this.cfg.recipientUserId,
                    context_type: this.cfg.contextType,
                    context_id: this.cfg.contextId,
                    message: this.message.trim() || null,
                    idempotency_key: this.key,
                };
                if (this.pinNeeded()) payload.pin = this.pin;
                if (this.tab === 'sticker') {
                    payload.gift_code = this.selected;
                    payload.quantity = Math.max(1, parseInt(this.qty, 10) || 1);
                } else if (this.tab === 'cosmetic') {
                    payload.gift_code = this.selectedCosmetic;
                    payload.quantity = 1;
                } else {
                    payload.tip_amount = this.total();
                }

                try {
                    const res = await fetch(this.cfg.sendUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: JSON.stringify(payload),
                    });
                    const body = await res.json().catch(() => ({}));
                    // PIN ใช้ครั้งเดียวต่อการกด — ไม่ค้างในหน้า
                    this.pin = '';
                    if (!res.ok || !body.success) {
                        if (body.code === 'INSUFFICIENT_BALANCE') this.needTopup = true;
                        if (body.code === 'PIN_NOT_SET') this.catalog.pin.has_pin = false;
                        if (body.code === 'PIN_WAITING') this.catalog.pin.wait_note = body.message;
                        if (body.code === 'INVALID_PIN' && body.data && body.data.attempts_remaining !== undefined) {
                            body.message = (body.message || 'PIN ไม่ถูกต้อง') + ' (เหลืออีก ' + body.data.attempts_remaining + ' ครั้งก่อนกระเป๋าถูกล็อก)';
                        }
                        // ข้อผิดพลาดที่แน่ชัด (ไม่ใช่เน็ต/เซิร์ฟเวอร์ล่ม) = คำขอนี้จบแล้ว แก้แล้วส่งใหม่ได้ด้วยคีย์ใหม่
                        if (res.status < 500) this.key = null;
                        this.error = body.message || 'ส่งไม่สำเร็จ กรุณาลองใหม่';
                        return;
                    }

                    const gift = body.data.gift;
                    this.catalog.wallet_balance = body.data.wallet_balance;
                    this.key = null;
                    this.open = false;
                    this.message = '';
                    window.dispatchEvent(new CustomEvent('gift-celebrate', { detail: {
                        animation: gift.gift ? gift.gift.animation : 'tip',
                        tier: gift.gift ? gift.gift.tier : (gift.amount_total >= 300 ? 'large' : gift.amount_total >= 50 ? 'medium' : 'small'),
                        emoji: gift.gift ? gift.gift.emoji : '💸',
                        name_th: gift.gift ? gift.gift.name_th : 'ทิป ฿' + this.money(gift.amount_total),
                        quantity: gift.quantity,
                        sender_name: 'คุณ',
                        subtitle: 'ส่งให้ ' + (gift.recipient_name || this.roleLabel()) + ' แล้ว',
                        // หน้าไลฟ์: บรรทัดของขวัญนี้เป็นของเราเอง ไม่ต้องเล่นซ้ำตอน polling
                        gift_send_id: gift.id,
                    } }));
                    window.dispatchEvent(new CustomEvent('gift-sent', { detail: gift }));
                } catch (e) {
                    // เน็ตหลุด: เก็บคีย์ไว้ กดยืนยันอีกครั้งจะได้ผลเดิม ไม่ตัดเงินซ้ำ
                    this.error = 'เชื่อมต่อไม่สำเร็จ กดยืนยันอีกครั้งได้ (ระบบไม่ตัดเงินซ้ำ)';
                } finally {
                    this.sending = false;
                }
            },
        };
    };
</script>
@endonce

<x-gifts.cosmetic-assets />
<div x-data="giftSheet(@js([
        'catalogUrl' => route('gifts.catalog'),
        'sendUrl' => route('gifts.send'),
        'pinUrl' => route('gifts.pin'),
        'confirmUrl' => route('account.confirm', 'wallet-pin'),
        'topupUrl' => \Illuminate\Support\Facades\Route::has('user.wallet.topup') ? route('user.wallet.topup') : url('/user/wallet/topup'),
        'csrf' => csrf_token(),
        'recipientRole' => (string) $recipientRole,
        'recipientUserId' => $recipientUserId ? (int) $recipientUserId : null,
        'recipientName' => (string) ($recipientName ?? ''),
        'contextType' => (string) $contextType,
        'contextId' => (int) $contextId,
    ]))" {{ $attributes->merge(['class' => 'inline-block']) }}>

    @if($compact)
        <button type="button" @click="openSheet()"
                class="w-12 h-12 rounded-full flex items-center justify-center text-2xl bg-gradient-to-br from-pink-500 to-amber-400 text-white shadow-lg shadow-pink-500/30 active:scale-95 transition"
                aria-label="{{ $label ?? 'ส่งของขวัญ' }}">🎁</button>
    @else
        <button type="button" @click="openSheet()"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] px-5 py-2.5 rounded-xl font-semibold text-white bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 shadow-lg shadow-rose-500/25 hover:shadow-rose-500/40 active:scale-[.98] transition">
            <span class="text-lg leading-none">🎁</span>
            <span>{{ $label ?? 'ส่งของขวัญ' }}</span>
        </button>
    @endif

    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[90] flex items-end sm:items-center justify-center" role="dialog" aria-modal="true"
             @keydown.escape.window="if (open && !sending) close()">
            <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" x-show="open" x-transition.opacity @click="if (!sending) close()"></div>

            <div x-show="open"
                 x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-full sm:translate-y-4 sm:opacity-0" x-transition:enter-end="translate-y-0 sm:opacity-100"
                 x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full sm:opacity-0"
                 class="relative w-full sm:max-w-lg max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl border border-white/40 dark:border-gray-700 shadow-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">

                <div class="mx-auto mb-3 h-1.5 w-12 rounded-full bg-gray-300 dark:bg-gray-600 sm:hidden"></div>

                <div class="flex items-start justify-between gap-3 mb-4">
                    <div class="min-w-0">
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">🎁 ส่งของขวัญ</h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400 truncate">
                            ให้ <span class="font-semibold text-gray-800 dark:text-gray-200" x-text="cfg.recipientName || roleLabel()"></span>
                        </p>
                    </div>
                    <button type="button" @click="close()" :disabled="sending"
                            class="w-11 h-11 flex items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:opacity-40" aria-label="ปิด">✕</button>
                </div>

                {{-- กำลังโหลด / ผิดพลาดตอนโหลด --}}
                <template x-if="loading">
                    <div class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">กำลังโหลดสติ๊กเกอร์...</div>
                </template>
                <template x-if="!loading && loadError">
                    <div class="py-8 text-center">
                        <p class="text-sm text-red-600 dark:text-red-400 mb-3" x-text="loadError"></p>
                        <button type="button" @click="load(true)" class="min-h-[44px] px-5 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-100">ลองใหม่</button>
                    </div>
                </template>

                <template x-if="!loading && !loadError && catalog && !catalog.enabled">
                    <div class="py-8 text-center text-sm text-gray-500 dark:text-gray-400">ระบบส่งของขวัญปิดอยู่ชั่วคราว</div>
                </template>

                {{-- ขั้นเลือก --}}
                <div x-show="!loading && !loadError && catalog && catalog.enabled && step === 'pick'">
                    <div class="grid gap-1 p-1 mb-4 rounded-xl bg-gray-100 dark:bg-gray-800" :class="catalog.cosmetics.length ? 'grid-cols-3' : 'grid-cols-2'">
                        <button type="button" @click="tab = 'sticker'; resetKey()" class="min-h-[40px] rounded-lg text-sm font-semibold transition"
                                :class="tab === 'sticker' ? 'bg-white dark:bg-gray-700 text-rose-600 dark:text-rose-300 shadow' : 'text-gray-500 dark:text-gray-400'">✨ สติ๊กเกอร์</button>
                        <button type="button" x-show="catalog.cosmetics.length" @click="tab = 'cosmetic'; resetKey()" class="min-h-[40px] rounded-lg text-sm font-semibold transition"
                                :class="tab === 'cosmetic' ? 'bg-white dark:bg-gray-700 text-rose-600 dark:text-rose-300 shadow' : 'text-gray-500 dark:text-gray-400'">🏅 ของแต่ง</button>
                        <button type="button" @click="tab = 'tip'; resetKey()" class="min-h-[40px] rounded-lg text-sm font-semibold transition"
                                :class="tab === 'tip' ? 'bg-white dark:bg-gray-700 text-rose-600 dark:text-rose-300 shadow' : 'text-gray-500 dark:text-gray-400'">💸 ทิปเงิน</button>
                    </div>

                    <div x-show="tab === 'sticker'">
                        <div class="grid grid-cols-4 gap-2">
                            <template x-for="item in catalog.items" :key="item.code">
                                <button type="button" @click="selected = item.code; resetKey()"
                                        class="flex flex-col items-center justify-center gap-1 rounded-2xl p-2 min-h-[88px] border transition active:scale-95"
                                        :class="selected === item.code
                                            ? 'border-rose-400 bg-rose-50 dark:bg-rose-500/10 ring-2 ring-rose-400/50'
                                            : 'border-gray-200 dark:border-gray-700 hover:border-rose-300 dark:hover:border-rose-500/50'">
                                    <span class="text-3xl leading-none" x-text="item.emoji"></span>
                                    <span class="text-[11px] text-gray-700 dark:text-gray-300 truncate w-full text-center" x-text="item.name_th"></span>
                                    <span class="text-[11px] font-bold text-amber-600 dark:text-amber-400" x-text="'฿' + money(item.price_thb)"></span>
                                </button>
                            </template>
                        </div>

                        <div class="flex items-center justify-between mt-4">
                            <span class="text-sm text-gray-600 dark:text-gray-300">จำนวน</span>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="qty = Math.max(1, qty - 1); resetKey()" class="w-11 h-11 rounded-xl bg-gray-100 dark:bg-gray-800 text-lg text-gray-800 dark:text-gray-100" aria-label="ลดจำนวน">−</button>
                                <input type="number" inputmode="numeric" min="1" :max="catalog.limits.max_quantity" x-model.number="qty" @change="clampQty(); resetKey()"
                                       class="w-16 h-11 text-center rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white" aria-label="จำนวน">
                                <button type="button" @click="qty = Math.min(catalog.limits.max_quantity, qty + 1); resetKey()" class="w-11 h-11 rounded-xl bg-gray-100 dark:bg-gray-800 text-lg text-gray-800 dark:text-gray-100" aria-label="เพิ่มจำนวน">+</button>
                            </div>
                        </div>
                    </div>

                    {{-- 🏅 ของแต่งเกียรติยศ: สีชื่อ / ป้าย / กรอบรูป --}}
                    <div x-show="tab === 'cosmetic'">
                        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">มอบเป็นเกียรติให้ <span class="font-semibold" x-text="cfg.recipientName || roleLabel()"></span> — แสดงข้างชื่อ/รูปของเขาพร้อม "ได้รับจากคุณ" · ซื้อให้ตัวเองไม่ได้</p>
                        <template x-for="group in [['name_color', '🎨 สีชื่อ'], ['badge', '✨ ป้ายข้างชื่อ'], ['frame', '⭕ กรอบรูป']]" :key="group[0]">
                            <div x-show="cosmeticsOf(group[0]).length" class="mb-3">
                                <div class="mb-1.5 text-xs font-bold text-gray-600 dark:text-gray-300" x-text="group[1]"></div>
                                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    <template x-for="c in cosmeticsOf(group[0])" :key="c.code">
                                        <button type="button" @click="selectedCosmetic = c.code; resetKey()"
                                                class="flex min-h-[92px] flex-col items-center justify-center gap-1 rounded-2xl border p-2 transition active:scale-95"
                                                :class="selectedCosmetic === c.code
                                                    ? 'border-amber-400 bg-amber-50 dark:bg-amber-500/10 ring-2 ring-amber-400/50'
                                                    : 'border-gray-200 dark:border-gray-700 hover:border-amber-300 dark:hover:border-amber-500/50'">
                                            {{-- ตัวอย่างหน้าตา --}}
                                            <template x-if="c.kind === 'name_color'">
                                                <span class="max-w-full truncate text-sm font-extrabold" :class="tpCosmetic.nameClass({ name_color: c })" :style="tpCosmetic.nameStyle({ name_color: c })" x-text="cfg.recipientName || 'ชื่อผู้รับ'"></span>
                                            </template>
                                            <template x-if="c.kind === 'badge'">
                                                <span class="text-xl" :class="tpCosmetic.badgeClass(c)" :style="tpCosmetic.badgeStyle(c)" x-text="c.emoji"></span>
                                            </template>
                                            <template x-if="c.kind === 'frame'">
                                                <span class="tp-cos-frame">
                                                    <span :class="tpCosmetic.ringClass(c)" :style="tpCosmetic.ringStyle(c)" aria-hidden="true"></span>
                                                    <span class="tp-cos-frame-inner h-9 w-9 items-center justify-center bg-white text-lg dark:bg-gray-800">🙂</span>
                                                </span>
                                            </template>
                                            <span class="w-full truncate text-center text-[11px] text-gray-700 dark:text-gray-300" x-text="c.name_th"></span>
                                            <span class="text-[11px] font-bold text-amber-600 dark:text-amber-400" x-text="'฿' + money(c.price_thb) + ' · ' + durationText(c)"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="tab === 'tip'">
                        <div class="grid grid-cols-4 gap-2 mb-3">
                            <template x-for="preset in [20, 50, 100, 200]" :key="preset">
                                <button type="button" @click="tipAmount = Math.max(preset, catalog.tip.min); resetKey()"
                                        class="min-h-[44px] rounded-xl border text-sm font-semibold transition"
                                        :class="Number(tipAmount) === preset ? 'border-rose-400 bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-300' : 'border-gray-200 dark:border-gray-700 text-gray-700 dark:text-gray-300'"
                                        x-text="'฿' + preset"></button>
                            </template>
                        </div>
                        <label class="block text-sm text-gray-600 dark:text-gray-300 mb-1">หรือระบุจำนวน (ขั้นต่ำ ฿<span x-text="money(catalog.tip.min)"></span>)</label>
                        <input type="number" inputmode="decimal" step="1" :min="catalog.tip.min" x-model="tipAmount" @input="resetKey()"
                               class="w-full h-12 px-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white text-lg" placeholder="0">
                    </div>

                    <label class="block mt-4 text-sm text-gray-600 dark:text-gray-300 mb-1">ข้อความถึงผู้รับ (ไม่บังคับ)</label>
                    <input type="text" x-model="message" :maxlength="catalog.limits.max_message_length" @input="resetKey()"
                           class="w-full h-11 px-4 rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 text-gray-900 dark:text-white" placeholder="ขอบคุณที่ส่งไวมาก!">

                    <div class="flex items-center justify-between mt-4 text-sm">
                        <span class="text-gray-500 dark:text-gray-400">ยอดในกระเป๋า</span>
                        <span class="font-semibold text-gray-900 dark:text-white" x-text="catalog.wallet_balance === null ? '—' : '฿' + money(catalog.wallet_balance)"></span>
                    </div>

                    <p x-show="error" x-text="error" class="mt-3 text-sm text-red-600 dark:text-red-400" role="alert"></p>

                    <button type="button" @click="toConfirm()" :disabled="total() <= 0"
                            class="mt-4 w-full min-h-[48px] rounded-2xl font-bold text-white bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 shadow-lg shadow-rose-500/25 disabled:opacity-40 disabled:shadow-none transition">
                        ถัดไป · รวม ฿<span x-text="money(total())"></span>
                    </button>
                </div>

                {{-- ขั้นยืนยัน --}}
                <div x-show="!loading && catalog && catalog.enabled && step === 'confirm'" x-cloak>
                    <div class="rounded-2xl bg-gradient-to-br from-rose-50 to-amber-50 dark:from-rose-500/10 dark:to-amber-500/10 border border-rose-200/60 dark:border-rose-500/20 p-5 text-center">
                        <div class="text-6xl leading-none mb-2" x-text="summaryEmoji()"></div>
                        <div class="font-bold text-gray-900 dark:text-white" x-text="summaryText()"></div>
                        <div class="text-sm text-gray-500 dark:text-gray-400 mt-1">ให้ <span x-text="cfg.recipientName || roleLabel()"></span></div>
                        <div class="text-3xl font-extrabold text-rose-600 dark:text-rose-300 mt-3">฿<span x-text="money(total())"></span></div>
                        <div class="text-xs text-amber-700 dark:text-amber-300 mt-1" x-show="tab === 'cosmetic' && feePercent() >= 100">ของแต่งเป็นเกียรติ ผู้รับได้ของ ไม่ได้รับเป็นเงิน</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400 mt-1" x-show="feePercent() > 0 && !(tab === 'cosmetic' && feePercent() >= 100)">
                            ผู้รับได้ประมาณ ฿<span x-text="money(total() - Math.round(total() * feePercent()) / 100)"></span> (ค่าธรรมเนียมระบบ <span x-text="feePercent()"></span>%)
                        </div>
                        <div class="text-xs text-emerald-600 dark:text-emerald-400 mt-1" x-show="feePercent() === 0">ผู้รับได้เต็มจำนวน</div>
                        <div class="text-sm italic text-gray-600 dark:text-gray-300 mt-2 break-words" x-show="message.trim()" x-text="'“' + message.trim() + '”'"></div>
                    </div>

 {{-- 🔐 PIN กระเป๋าเงิน --}}
                    <div x-show="pinNeeded()" class="mt-4 rounded-2xl border border-gray-200 p-4 dark:border-gray-700">
                        {{-- PIN แรกที่ตั้งบนเว็บยังใช้ไม่ได้ช่วงแรก --}}
                        <template x-if="catalog.pin.has_pin && catalog.pin.wait_note">
                            <div>
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100">🔐 PIN ยังใช้ส่งของขวัญไม่ได้</p>
                                <p class="mt-1 text-xs text-gray-600 dark:text-gray-300" x-text="catalog.pin.wait_note"></p>
                                <a :href="cfg.confirmUrl + '?back=' + encodeURIComponent(location.pathname + location.search)"
                                   class="mt-2 inline-flex min-h-[44px] w-full items-center justify-center rounded-xl bg-gray-900 text-sm font-bold text-white dark:bg-white dark:text-gray-900">ยืนยันตัวเพื่อใช้ทันที</a>
                            </div>
                        </template>
                        <template x-if="catalog.pin.has_pin && !catalog.pin.wait_note">
                            <div>
                                <label for="gift-pin" class="mb-1 block text-sm font-semibold text-gray-700 dark:text-gray-200">🔐 ใส่ PIN กระเป๋าเงิน (6 หลัก) เพื่อยืนยัน</label>
                                <input id="gift-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="6" x-model="pin" @keydown.enter.prevent="submit()"
                                       class="h-12 w-full rounded-xl border border-gray-200 bg-white px-4 text-center text-xl tracking-[0.5em] text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white" placeholder="••••••">
                                <p class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">กรอกผิด 5 ครั้ง กระเป๋าเงินจะถูกล็อก 30 นาที</p>
                            </div>
                        </template>
                        <template x-if="!catalog.pin.has_pin">
                            <div>
                                <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-gray-100">🔐 ตั้ง PIN กระเป๋าเงินก่อน (ใช้ยืนยันทุกครั้งที่ส่ง กันกดพลาด)</p>
                                <div class="grid grid-cols-2 gap-2">
                                    <input type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" x-model="newPin" aria-label="PIN ใหม่ 6 หลัก"
                                           class="h-11 rounded-xl border border-gray-200 bg-white px-3 text-center tracking-[0.3em] text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white" placeholder="PIN ใหม่">
                                    <input type="password" inputmode="numeric" autocomplete="new-password" maxlength="6" x-model="newPin2" aria-label="ยืนยัน PIN"
                                           class="h-11 rounded-xl border border-gray-200 bg-white px-3 text-center tracking-[0.3em] text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-white" placeholder="ยืนยัน PIN">
                                </div>
                                <button type="button" @click="savePin()" :disabled="pinSaving"
                                        class="mt-2 min-h-[44px] w-full rounded-xl bg-gray-900 text-sm font-bold text-white disabled:opacity-50 dark:bg-white dark:text-gray-900">
                                    <span x-text="pinSaving ? 'กำลังบันทึก...' : 'ตั้ง PIN'"></span>
                                </button>
                            </div>
                        </template>
                        <p x-show="pinNote" x-text="pinNote" class="mt-2 text-xs text-gray-600 dark:text-gray-300" role="status"></p>
                    </div>

                    <p x-show="error" x-text="error" class="mt-3 text-sm text-red-600 dark:text-red-400" role="alert"></p>
                    <a x-show="needTopup" :href="cfg.topupUrl" class="mt-2 inline-flex items-center min-h-[44px] text-sm font-semibold text-rose-600 dark:text-rose-300 underline">เติมเงินเข้ากระเป๋า →</a>

                    <div class="grid grid-cols-2 gap-3 mt-4">
                        <button type="button" @click="step = 'pick'; error = ''" :disabled="sending"
                                class="min-h-[48px] rounded-2xl font-semibold bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-100 disabled:opacity-40">ย้อนกลับ</button>
                        <button type="button" @click="submit()" :disabled="sending"
                                class="min-h-[48px] rounded-2xl font-bold text-white bg-gradient-to-r from-pink-500 via-rose-500 to-amber-500 disabled:opacity-60">
                            <span x-show="!sending">ยืนยันส่ง</span>
                            <span x-show="sending">กำลังส่ง...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>



<x-gifts.gift-overlay />
@endauth
