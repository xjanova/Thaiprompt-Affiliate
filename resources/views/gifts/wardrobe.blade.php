{{--
 | 🏅 ตู้ของขวัญ / ของแต่ง (เว็บ) — เลือกสีชื่อ 1 สี · ป้ายข้างชื่อได้ตามที่แอดมินตั้ง (เริ่มต้น 2) · กรอบรูป 1 อัน
 |
 | ข้อมูลจาก GiftController@wardrobePage:
 |   $inventory  CosmeticService::inventory() → {items[], equipped, limits{max_badges}}
 |   $user       ผู้ใช้ที่ล็อกอิน
 |
 | ของทุกชิ้นได้จากคนอื่นมอบให้ (ซื้อให้ตัวเองไม่ได้) · หมดอายุ/ถูกเพิกถอน = สวมไม่ได้ แสดงจางไว้ดูประวัติ
 | สวม/ถอด → POST gifts.cosmetics.equip / unequip (JSON) แล้ววาดใหม่จากข้อมูลที่เซิร์ฟเวอร์ตอบกลับ
 --}}
@extends('layouts.frontend-v4')

@section('title', 'ตู้ของขวัญ / ของแต่ง')

@section('content')
<x-theme-v4.shop-kit />
<x-gifts.cosmetic-assets />
<x-theme-v4.public-header active="shop" :search="false" />

<main class="mx-auto w-full max-w-4xl px-4 py-6"
      x-data="giftWardrobe(@js([
          'inventory' => $inventory,
          'name' => (string) $user->name,
          'equipUrl' => route('gifts.cosmetics.equip', ['cosmetic' => '__ID__']),
          'unequipUrl' => route('gifts.cosmetics.unequip', ['cosmetic' => '__ID__']),
          'csrf' => csrf_token(),
      ]))">

    <div class="rounded-[22px] bg-gradient-to-br from-amber-50 to-rose-50 p-5 shadow-[var(--card-shadow-sm)] dark:from-amber-500/10 dark:to-rose-500/10">
        <h1 class="text-xl font-extrabold text-gray-900 dark:text-white">🏅 ตู้ของขวัญ / ของแต่ง</h1>
        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">ของแต่งเกียรติยศที่คนอื่นมอบให้คุณ — เลือกสวมได้ สีชื่อ 1 สี · ป้ายข้างชื่อ <span x-text="limits.max_badges"></span> อัน · กรอบรูป 1 อัน</p>

        {{-- ตัวอย่างหน้าตาที่คนอื่นเห็น --}}
        <div data-tour="member.wardrobe.preview" class="mt-4 flex items-center gap-3 rounded-2xl bg-white/80 p-3 dark:bg-gray-900/60">
            <x-gifts.alpine-frame cosmetics="equipped">
                <span class="grid h-12 w-12 place-items-center rounded-full bg-gray-100 text-2xl dark:bg-gray-800">🙂</span>
            </x-gifts.alpine-frame>
            <div class="min-w-0">
                <div class="text-xs text-gray-500 dark:text-gray-400">คนอื่นจะเห็นคุณแบบนี้</div>
                <div class="text-base text-gray-900 dark:text-white"><x-gifts.alpine-name name="name" cosmetics="equipped" class="font-extrabold" /></div>
            </div>
        </div>
    </div>

    <p x-show="error" x-text="error" class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-500/10 dark:text-red-300" role="alert"></p>

    <div data-tour="member.wardrobe.empty" x-show="items.length === 0" class="mt-6 rounded-[22px] bg-[var(--surf)] p-8 text-center text-sm text-[var(--ink2)] shadow-[var(--card-shadow-sm)]">
        ยังไม่มีของแต่ง — เมื่อมีคนมอบสีชื่อ ป้าย หรือกรอบรูปให้คุณ จะมาอยู่ที่นี่
    </div>

    <template x-for="group in groups" :key="group.kind">
        <section x-show="itemsOf(group.kind).length" class="mt-6">
            <h2 class="mb-2 text-base font-extrabold text-gray-900 dark:text-white" x-text="group.label"></h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <template x-for="c in itemsOf(group.kind)" :key="c.id">
                    <article data-tour="member.wardrobe.item" class="flex items-center gap-3 rounded-[18px] bg-[var(--surf)] p-3 shadow-[var(--card-shadow-sm)]"
                             :class="[c.equipped ? 'ring-2 ring-amber-400' : '', c.usable ? '' : 'opacity-55']">
                        <div class="grid h-14 w-14 flex-none place-items-center">
                            <template x-if="c.kind === 'name_color'">
                                <span class="text-2xl font-black" :class="tpCosmetic.nameClass({ name_color: c })" :style="tpCosmetic.nameStyle({ name_color: c })">Aa</span>
                            </template>
                            <template x-if="c.kind === 'badge'">
                                <span class="text-2xl" :class="tpCosmetic.badgeClass(c)" :style="tpCosmetic.badgeStyle(c)" x-text="c.emoji"></span>
                            </template>
                            <template x-if="c.kind === 'frame'">
                                <span class="tp-cos-frame">
                                    <span :class="tpCosmetic.ringClass(c)" :style="tpCosmetic.ringStyle(c)" aria-hidden="true"></span>
                                    <span class="tp-cos-frame-inner h-10 w-10 items-center justify-center bg-white text-xl dark:bg-gray-800" x-text="c.emoji"></span>
                                </span>
                            </template>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-bold text-gray-900 dark:text-white" x-text="c.name_th"></div>
                            <div class="truncate text-xs text-gray-600 dark:text-gray-300" x-text="'ได้รับจาก ' + c.given_by"></div>
                            <div class="text-[11px]" :class="c.usable ? 'text-gray-500 dark:text-gray-400' : 'text-red-600 dark:text-red-400'" x-text="statusText(c)"></div>
                        </div>
                        <button data-tour="member.wardrobe.toggle" type="button" x-show="c.usable || c.equipped" @click="toggle(c)" :disabled="busy === c.id"
                                class="min-h-[44px] flex-none rounded-xl px-4 text-sm font-bold transition active:scale-95 disabled:opacity-50"
                                :class="c.equipped ? 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-100' : 'bg-gradient-to-r from-amber-500 to-rose-500 text-white'"
                                x-text="busy === c.id ? '...' : (c.equipped ? 'ถอด' : 'สวม')"></button>
                    </article>
                </template>
            </div>
        </section>
    </template>
</main>

<script>
    /**
     * ตู้ของแต่ง (Alpine) — สถานะทั้งหมดมาจากเซิร์ฟเวอร์ทุกครั้งหลังกด (ไม่เดาเอง)
     */
    function giftWardrobe(cfg) {
        return {
            items: cfg.inventory.items || [],
            equipped: cfg.inventory.equipped || null,
            limits: cfg.inventory.limits || { max_badges: 2 },
            name: cfg.name,
            busy: null,
            error: '',
            groups: [
                { kind: 'name_color', label: '🎨 สีชื่อ' },
                { kind: 'badge', label: '✨ ป้ายข้างชื่อ' },
                { kind: 'frame', label: '⭕ กรอบรูป' },
            ],
            itemsOf(kind) { return this.items.filter((c) => c.kind === kind); },
            statusText(c) {
                if (c.revoked) return 'ถูกเพิกถอนแล้ว';
                if (c.expired) return 'หมดอายุแล้ว';
                if (c.permanent) return 'ถาวร' + (c.equipped ? ' · สวมอยู่' : '');
                const d = new Date(c.expires_at);
                return 'ใช้ได้ถึง ' + d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' }) + (c.equipped ? ' · สวมอยู่' : '');
            },
            async toggle(c) {
                if (this.busy) return;
                this.busy = c.id;
                this.error = '';
                const url = (c.equipped ? cfg.unequipUrl : cfg.equipUrl).replace('__ID__', encodeURIComponent(c.id));
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok || !body.success) {
                        this.error = body.message || 'ทำรายการไม่สำเร็จ กรุณาลองใหม่';
                        return;
                    }
                    this.items = body.data.items || [];
                    this.equipped = body.data.equipped || null;
                    this.limits = body.data.limits || this.limits;
                } catch (e) {
                    this.error = 'เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่';
                } finally {
                    this.busy = null;
                }
            },
        };
    }
</script>
@endsection
