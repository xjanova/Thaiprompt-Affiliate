{{--
    🏅 ชุด CSS + ตัวช่วย JS ของ "ของแต่งเกียรติยศ" (สีชื่อ / ป้ายข้างชื่อ / กรอบรูป) — ใส่ครั้งเดียวต่อหน้า (@once)

    ถูกเรียกเองจาก <x-gifts.decorated-name>, <x-gifts.avatar-frame>, <x-gifts.alpine-name>, <x-gifts.alpine-frame>
    แอนิเมชันเป็น CSS ล้วน (ไม่มีรูป/ไฟล์หนัก) · ผู้ใช้ที่ตั้ง "ลดการเคลื่อนไหว" จะเห็นแบบนิ่ง

    ⚠️ คลาส tp-cos-* เป็น CSS เฉพาะของส่วนนี้ (keyframes/background-clip ทำด้วย utility ของ build เดิมไม่ได้)
    สีทั้งหมดผ่าน CosmeticStyles::sanitize (#RRGGBB) ก่อนถึงหน้าเว็บ — ตัวช่วย JS กรองซ้ำอีกชั้น
--}}
@once
<style>
    @keyframes tp-cos-slide { from { background-position: 0% 50%; } to { background-position: 200% 50%; } }
    @keyframes tp-cos-sweep { 0% { transform: translateX(-130%); } 55%, 100% { transform: translateX(130%); } }
    @keyframes tp-cos-pulse { 0%, 100% { transform: scale(1); opacity: 1; } 50% { transform: scale(1.06); opacity: .88; } }
    @keyframes tp-cos-bounce { 0%, 100% { transform: translateY(0); } 40% { transform: translateY(-3px); } 60% { transform: translateY(0); } }
    @keyframes tp-cos-spin { to { transform: rotate(360deg); } }

    .tp-cos-name { background-size: 200% auto; -webkit-background-clip: text; background-clip: text; -webkit-text-fill-color: transparent; color: transparent; }
    .tp-cos-name.tp-cos-fx-shimmer { animation: tp-cos-slide 3.2s linear infinite; }
    .tp-cos-name.tp-cos-fx-glow { filter: drop-shadow(0 0 4px var(--tp-cos-c1, #f5c542)); }
    .tp-cos-name.tp-cos-fx-pulse { display: inline-block; animation: tp-cos-pulse 1.8s ease-in-out infinite; }

    .tp-cos-badge { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 1.4em; height: 1.4em; border-radius: 9999px; font-size: .78em; line-height: 1; overflow: hidden; vertical-align: middle; flex: none; box-shadow: inset 0 0 0 1px rgba(255,255,255,.55), 0 1px 3px rgba(0,0,0,.18); }
    .tp-cos-badge.tp-cos-fx-shimmer::after { content: ''; position: absolute; inset: 0; background: linear-gradient(110deg, transparent 30%, rgba(255,255,255,.8) 50%, transparent 70%); animation: tp-cos-sweep 2.6s ease-in-out infinite; }
    .tp-cos-badge.tp-cos-fx-glow { box-shadow: inset 0 0 0 1px rgba(255,255,255,.55), 0 0 8px var(--tp-cos-c1, #f5c542); }
    .tp-cos-badge.tp-cos-fx-pulse { animation: tp-cos-pulse 1.6s ease-in-out infinite; }
    .tp-cos-badge.tp-cos-fx-bounce { animation: tp-cos-bounce 1.5s ease-in-out infinite; }

    .tp-cos-frame { position: relative; display: inline-flex; flex: none; border-radius: 9999px; padding: 3px; isolation: isolate; }
    .tp-cos-frame-ring { position: absolute; inset: 0; border-radius: 9999px; z-index: -1; }
    .tp-cos-frame-ring.tp-cos-fx-spin { animation: tp-cos-spin 4s linear infinite; }
    .tp-cos-frame-ring.tp-cos-fx-pulse { animation: tp-cos-pulse 1.8s ease-in-out infinite; }
    .tp-cos-frame-ring.tp-cos-fx-glow { box-shadow: 0 0 12px 2px var(--tp-cos-c1, #f5c542); }
    .tp-cos-frame > .tp-cos-frame-inner { border-radius: 9999px; overflow: hidden; display: inline-flex; }

    @media (prefers-reduced-motion: reduce) {
        .tp-cos-name, .tp-cos-badge, .tp-cos-badge::after, .tp-cos-frame-ring { animation: none !important; }
    }
</style>
<script>
    /**
     * ตัวช่วยแสดงของแต่งในเทมเพลต Alpine (ข้อมูลรูปแบบ cosmetics: {name_color, badges[], frame})
     */
    window.tpCosmetic = window.tpCosmetic || (function () {
        const clean = (colors) => (Array.isArray(colors) ? colors : []).filter((c) => /^#[0-9A-Fa-f]{6}$/.test(String(c))).slice(0, 6);
        const grad = (colors, dir) => {
            const c = clean(colors);
            if (!c.length) return '';
            const list = c.length === 1 ? [c[0], c[0], c[0]] : [...c, c[0]];
            return 'linear-gradient(' + (dir || '90deg') + ', ' + list.join(', ') + ')';
        };
        const ring = (colors) => {
            const c = clean(colors);
            if (!c.length) return '';
            return 'conic-gradient(from 0deg, ' + [...c, c[0]].join(', ') + ')';
        };
        const fx = (v) => (/^[a-z]{2,10}$/.test(String(v || '')) ? String(v) : 'none');
        return {
            nameClass(cos) { const n = cos && cos.name_color; return n ? 'tp-cos-name tp-cos-fx-' + fx(n.effect) : ''; },
            nameStyle(cos) { const n = cos && cos.name_color; return n ? { backgroundImage: grad(n.colors), '--tp-cos-c1': clean(n.colors)[0] || '#f5c542' } : {}; },
            badges(cos) { return (cos && Array.isArray(cos.badges)) ? cos.badges : []; },
            badgeClass(b) { return 'tp-cos-badge tp-cos-fx-' + fx(b && b.effect); },
            badgeStyle(b) { return { backgroundImage: grad(b && b.colors, '135deg'), '--tp-cos-c1': clean(b && b.colors)[0] || '#f5c542' }; },
            badgeTitle(b) { return (b && b.name_th ? b.name_th : 'ป้ายเกียรติยศ') + (b && b.given_by ? ' · ได้รับจาก ' + b.given_by : ''); },
            frame(cos) { return (cos && cos.frame) || null; },
            ringClass(f) { return 'tp-cos-frame-ring tp-cos-fx-' + fx(f && f.effect); },
            ringStyle(f) { return { backgroundImage: ring(f && f.colors), '--tp-cos-c1': clean(f && f.colors)[0] || '#f5c542' }; },
        };
    })();
</script>
@endonce
