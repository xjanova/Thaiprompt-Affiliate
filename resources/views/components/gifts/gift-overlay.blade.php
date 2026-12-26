{{--
    🎉 แอนิเมชันฉลองของขวัญแบบเต็มจอ (ไม่บังการกด — pointer-events-none)

    ใช้: <x-gifts.gift-overlay />  (ใส่กี่ครั้งก็แสดงจริงครั้งเดียวต่อหน้า — @once)
    เล่นเมื่อมีอีเวนต์ window "gift-celebrate" detail = {animation, tier, emoji, name_th, quantity, sender_name}
      - gift-sheet ยิงหลังส่งสำเร็จ · หน้าไลฟ์ยิงเมื่อ polling เจอบรรทัดของขวัญใหม่ (คนดูทุกคนเห็น)
    แอนิเมชัน: whale ว่ายผ่าน · sports_car วิ่งผ่าน · rocket พุ่งขึ้น · flower/bouquet กลีบโปรย · heart ลอยขึ้น · coffee ไอกรุ่น · อื่นๆ = พลุตามระดับ
    prefers-reduced-motion = แสดงแถบข้อความสั้นๆ อย่างเดียว · เข้าคิวทีละรายการ (คิวสูงสุด 20)
    ใช้ CSS + อีโมจิล้วน ไม่มีไลบรารีเพิ่ม
--}}
@once
<style>
    @keyframes gift-swim { 0% { transform: translate(-30vw, 10vh) scaleX(-1); } 50% { transform: translate(40vw, -4vh) scaleX(-1); } 100% { transform: translate(120vw, 6vh) scaleX(-1); } }
    @keyframes gift-zoom { 0% { transform: translateX(120vw) skewX(-8deg); } 35% { transform: translateX(45vw) skewX(-8deg); } 55% { transform: translateX(40vw) skewX(0); } 100% { transform: translateX(-40vw) skewX(-12deg); } }
    @keyframes gift-launch { 0% { transform: translateY(20vh) rotate(-45deg); opacity: 1; } 20% { transform: translateY(0) rotate(-45deg); } 100% { transform: translateY(-120vh) rotate(-45deg); opacity: 1; } }
    @keyframes gift-fall { 0% { transform: translateY(-15vh) rotate(0); opacity: 0; } 10% { opacity: 1; } 100% { transform: translateY(110vh) rotate(540deg); opacity: .9; } }
    @keyframes gift-rise { 0% { transform: translateY(0) scale(.6); opacity: 0; } 15% { opacity: 1; } 100% { transform: translateY(-100vh) scale(1.2); opacity: 0; } }
    @keyframes gift-pop { 0% { transform: scale(0); opacity: 0; } 25% { transform: scale(1.25); opacity: 1; } 45% { transform: scale(1); } 85% { opacity: 1; } 100% { transform: scale(1.1); opacity: 0; } }
    @keyframes gift-burst { 0% { transform: translate(0, 0) scale(.4); opacity: 1; } 100% { transform: translate(var(--gx), var(--gy)) scale(1); opacity: 0; } }
    @keyframes gift-banner { 0% { transform: translateY(-20px); opacity: 0; } 12% { transform: translateY(0); opacity: 1; } 85% { opacity: 1; } 100% { opacity: 0; } }
</style>

<script>
    /**
     * ตัวเล่นแอนิเมชันของขวัญ (Alpine) — รับอีเวนต์ gift-celebrate แล้วเล่นทีละรายการ
     */
    window.giftOverlay = window.giftOverlay || function () {
        const TIER_COUNT = { small: 10, medium: 18, large: 26, legendary: 36 };
        const rand = (a, b) => a + Math.random() * (b - a);

        return {
            queue: [],
            current: null,
            uid: 0,
            reduced: window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches,

            enqueue(detail) {
                if (!detail || this.queue.length >= 20) return;
                this.queue.push(detail);
                if (!this.current) this.next();
            },

            next() {
                const d = this.queue.shift();
                if (!d) { this.current = null; return; }
                this.current = this.build(d);
                setTimeout(() => { this.current = null; this.$nextTick(() => this.next()); }, this.current.duration + 150);
            },

            build(d) {
                const tier = ['small', 'medium', 'large', 'legendary'].includes(d.tier) ? d.tier : 'small';
                const anim = String(d.animation || 'burst');
                const emoji = String(d.emoji || '🎁');
                const qty = Math.max(1, parseInt(d.quantity || 1, 10));
                const duration = this.reduced ? 1600 : ({ small: 2200, medium: 2600, large: 3200, legendary: 3800 })[tier];
                const count = Math.min(48, (TIER_COUNT[tier] || 10) + Math.min(qty, 10) * 2);
                const item = {
                    uid: ++this.uid,
                    duration,
                    emoji,
                    title: (d.sender_name ? d.sender_name + ' ส่ง' : 'ส่ง') + (d.name_th || 'ของขวัญ') + (qty > 1 ? ' x' + qty : ''),
                    subtitle: d.subtitle || ({ small: '💛 ขอบคุณนะ!', medium: '✨ น่ารักมาก!', large: '🔥 สุดยอด!', legendary: '👑 ระดับตำนาน!' })[tier],
                    hero: false, heroEmoji: emoji, heroBox: '', heroStyle: '', heroSize: 'text-8xl',
                    particles: [],
                };
                const ms = duration;
                const particle = (i, e, style) => ({ id: item.uid + '-' + i, emoji: e, style });

                if (anim === 'whale') {
                    Object.assign(item, { hero: true, heroEmoji: '🐋', heroBox: 'left-0 top-1/3', heroSize: 'text-[9rem] sm:text-[12rem]',
                        heroStyle: `animation: gift-swim ${ms}ms ease-in-out forwards` });
                    item.particles = Array.from({ length: count }, (_, i) => particle(i, ['🫧', '💧', '✨'][i % 3],
                        `left:${rand(5, 95)}%; bottom:-5%; font-size:${rand(14, 30)}px; animation: gift-rise ${rand(ms * .6, ms)}ms ease-out ${rand(0, ms * .4)}ms forwards; opacity:0`));
                } else if (anim === 'sports_car') {
                    Object.assign(item, { hero: true, heroEmoji: '🏎️', heroBox: 'left-0 top-1/2', heroSize: 'text-[7rem] sm:text-[10rem]',
                        heroStyle: `animation: gift-zoom ${ms}ms cubic-bezier(.2,.8,.2,1) forwards` });
                    item.particles = Array.from({ length: count }, (_, i) => particle(i, ['💨', '✨', '⭐'][i % 3],
                        `left:${rand(0, 100)}%; top:${rand(40, 70)}%; font-size:${rand(16, 34)}px; --gx:${rand(-40, -10)}vw; --gy:${rand(-5, 5)}vh; animation: gift-burst ${rand(ms * .4, ms * .8)}ms ease-out ${rand(0, ms * .5)}ms forwards; opacity:0`));
                } else if (anim === 'rocket') {
                    Object.assign(item, { hero: true, heroEmoji: '🚀', heroBox: 'left-1/2 -translate-x-1/2 bottom-0', heroSize: 'text-[8rem] sm:text-[11rem]',
                        heroStyle: `animation: gift-launch ${ms}ms cubic-bezier(.5,0,.2,1) forwards` });
                    item.particles = Array.from({ length: count }, (_, i) => particle(i, ['🔥', '✨', '🌟', '💥'][i % 4],
                        `left:${rand(35, 65)}%; bottom:${rand(-5, 20)}%; font-size:${rand(16, 36)}px; animation: gift-rise ${rand(ms * .5, ms)}ms ease-out ${rand(0, ms * .5)}ms forwards; opacity:0`));
                } else if (anim === 'flower' || anim === 'bouquet') {
                    const petals = anim === 'bouquet' ? ['💐', '🌸', '🌷', '🌹', '🌼'] : ['🌸', '🌹', '🌺'];
                    if (anim === 'bouquet') {
                        Object.assign(item, { hero: true, heroEmoji: '💐', heroBox: 'left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2', heroSize: 'text-[8rem]',
                            heroStyle: `animation: gift-pop ${ms}ms ease-out forwards` });
                    }
                    item.particles = Array.from({ length: count }, (_, i) => particle(i, petals[i % petals.length],
                        `left:${rand(0, 100)}%; top:-10%; font-size:${rand(18, 38)}px; animation: gift-fall ${rand(ms * .7, ms * 1.1)}ms linear ${rand(0, ms * .4)}ms forwards; opacity:0`));
                } else if (anim === 'heart') {
                    item.particles = Array.from({ length: count }, (_, i) => particle(i, ['❤️', '💖', '💕', '💗'][i % 4],
                        `left:${rand(5, 95)}%; bottom:-6%; font-size:${rand(20, 44)}px; animation: gift-rise ${rand(ms * .7, ms)}ms ease-out ${rand(0, ms * .35)}ms forwards; opacity:0`));
                } else if (anim === 'coffee') {
                    Object.assign(item, { hero: true, heroEmoji: '☕', heroBox: 'left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2', heroSize: 'text-[8rem]',
                        heroStyle: `animation: gift-pop ${ms}ms ease-out forwards` });
                    item.particles = Array.from({ length: Math.min(count, 14) }, (_, i) => particle(i, ['♨️', '☁️', '🤎'][i % 3],
                        `left:${rand(40, 60)}%; top:${rand(38, 48)}%; font-size:${rand(18, 32)}px; animation: gift-rise ${rand(ms * .6, ms)}ms ease-out ${rand(0, ms * .4)}ms forwards; opacity:0`));
                } else {
                    // พลุตามระดับ (tip / burst / คีย์ที่ไม่รู้จัก)
                    Object.assign(item, { hero: true, heroEmoji: emoji, heroBox: 'left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2',
                        heroSize: tier === 'legendary' ? 'text-[10rem]' : 'text-8xl', heroStyle: `animation: gift-pop ${ms}ms ease-out forwards` });
                    item.particles = Array.from({ length: count }, (_, i) => {
                        const a = (Math.PI * 2 * i) / count;
                        const r = rand(25, 45);
                        return particle(i, [emoji, '✨', '🎉', '⭐'][i % 4],
                            `left:50%; top:50%; font-size:${rand(16, 34)}px; --gx:${Math.cos(a) * r}vw; --gy:${Math.sin(a) * r}vh; animation: gift-burst ${rand(ms * .5, ms * .9)}ms ease-out ${rand(0, 200)}ms forwards`);
                    });
                }

                return item;
            },
        };
    };
</script>

<div x-data="giftOverlay()" x-on:gift-celebrate.window="enqueue($event.detail)"
     class="fixed inset-0 z-[95] pointer-events-none overflow-hidden" aria-live="polite" aria-atomic="true">
    <template x-if="current">
        <div class="absolute inset-0" :key="current.uid">
            {{-- แถบข้อความ --}}
            <div class="absolute top-16 left-1/2 -translate-x-1/2 w-[92%] max-w-md">
                <div class="mx-auto flex items-center gap-3 rounded-2xl px-4 py-3 shadow-2xl backdrop-blur-xl bg-white/85 dark:bg-gray-900/85 border border-amber-300/60 dark:border-amber-500/40"
                     :style="`animation: gift-banner ${current.duration}ms ease-out forwards`">
                    <span class="text-3xl leading-none" x-text="current.emoji"></span>
                    <div class="min-w-0">
                        <div class="text-sm font-bold text-gray-900 dark:text-white truncate" x-text="current.title"></div>
                        <div class="text-xs text-amber-700 dark:text-amber-300" x-text="current.subtitle"></div>
                    </div>
                </div>
            </div>

            {{-- ตัวหลัก (ปลาวาฬ / รถ / จรวด / ถ้วยกาแฟ / พลุตรงกลาง) --}}
            <template x-if="!reduced && current.hero">
                <div class="absolute select-none" :class="current.heroBox" :style="current.heroStyle">
                    <span class="block leading-none drop-shadow-2xl" :class="current.heroSize" x-text="current.heroEmoji"></span>
                </div>
            </template>

            {{-- อนุภาค (กลีบดอก หัวใจ ฟอง ประกาย) --}}
            <template x-if="!reduced">
                <div class="absolute inset-0">
                    <template x-for="p in current.particles" :key="p.id">
                        <span class="absolute select-none leading-none" :style="p.style" x-text="p.emoji"></span>
                    </template>
                </div>
            </template>
        </div>
    </template>
</div>

@endonce
