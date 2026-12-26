{{--
 | สไตล์เทมเพลตหน้าร้าน V5 — Royal Night / Fresh Cream / Gallery Minimal (แบบที่เจ้าของอนุมัติ: docs/design/store-v5)
 | ใช้คู่กับ vendor-store.partials.storefront (ตัวห่อ .sf-tpl[data-sf-tpl=...])
 |
 | หลักการ: เทมเพลตเปลี่ยน "ตัวแปรธีม V4" (--bg --surf --ink --card-* --accent*) ภายในตัวห่อ
 |   → การ์ดสินค้า ชิป ปุ่ม ช่องกรอก ของชุด V4 เปลี่ยนหน้าตาตามเทมเพลตเองทั้งหมด
 |   ส่วนที่จัดหน้าต่างกัน (หัวร้าน แบนเนอร์ คูปอง หมวดหมู่ สินค้าแนะนำ) ใช้คลาส sf5-* ด้านล่าง
 | หน้าสาธารณะเป็นโหมดสว่างเสมอ (frontend-v4) — Royal Night เป็นพื้นมืดในตัวเทมเพลตเอง
 --}}
@once
@push('styles')
<style>
    /* ───────── ตัวแปรของแต่ละเทมเพลต ───────── */
    .sf-tpl { background:var(--bg); color:var(--ink); --sf5-radius:22px; --sf5-gap:16px; }
    /* ลายตกแต่งของแต่ละเทมเพลต (ภาพจาก ChatGPT: มุมกรอบ ตรา เส้นคั่น แถบขอบ) */
@foreach(['royal_night', 'fresh_cream', 'gallery_minimal'] as $sfOrnSet)
    .sf-tpl[data-sf-tpl="{{ $sfOrnSet }}"] { --sf5-orn-corner:url('{{ asset('images/store-templates/ornaments/'.$sfOrnSet.'/corner.webp') }}'); --sf5-orn-emblem:url('{{ asset('images/store-templates/ornaments/'.$sfOrnSet.'/emblem.webp') }}'); --sf5-orn-divider:url('{{ asset('images/store-templates/ornaments/'.$sfOrnSet.'/divider.webp') }}'); --sf5-orn-border:url('{{ asset('images/store-templates/ornaments/'.$sfOrnSet.'/border.webp') }}'); }
@endforeach
    .sf-tpl[data-sf-tpl="royal_night"] {
        --bg:#0b1020; --surf:#111a30; --sd:#04070f; --sl:#1c2846;
        --ink:#f3ebd8; --ink2:#a9b0c4;
        --accent1:#d4a84b; --accent2:#f3d58a; --deep1:#e9c675; --deep2:#d4a84b;
        --a1soft:rgba(212,168,75,.14); --a2soft:rgba(243,213,138,.12);
        --card-bg:#141f3a; --card-border:1px solid rgba(212,168,75,.22);
        --card-shadow:0 12px 30px rgba(0,0,0,.45); --card-shadow-sm:0 6px 16px rgba(0,0,0,.4);
        --card-shadow-hover:0 16px 38px rgba(0,0,0,.55), 0 0 0 1px rgba(243,213,138,.55), 0 0 22px rgba(212,168,75,.25);
        --raise:0 2px 8px rgba(0,0,0,.4), inset 0 1px 0 rgba(255,255,255,.06);
        --inset:inset 0 2px 8px rgba(0,0,0,.55); --inset-sm:inset 0 1px 4px rgba(0,0,0,.5);
        --on-accent:#1d1405; --sf-star:#f3d58a; --sf-sale:#ff7a6b; --sf-sale2:#e0564f; --sf-ok:#3ddc84; --sf-ok2:#23996a;
        --sf5-line:rgba(212,168,75,.28); --sf5-glass:rgba(11,16,32,.55);
        background:radial-gradient(1200px 520px at 85% -10%, rgba(212,168,75,.12), transparent 60%), var(--bg);
    }
    .sf-tpl[data-sf-tpl="fresh_cream"] {
        --bg:#fbf6ec; --surf:#f4ecdc; --sd:#e2d6c0; --sl:#ffffff;
        --ink:#3d3528; --ink2:#857a66;
        --accent1:#3a9a58; --accent2:#e2a93b; --deep1:#2f7d47; --deep2:#b9812a;
        --a1soft:#e6f3e9; --a2soft:#fbefd3;
        --card-bg:#ffffff; --card-border:1px solid rgba(84,76,64,.07);
        --card-shadow:0 8px 24px rgba(120,96,50,.10); --card-shadow-sm:0 4px 12px rgba(120,96,50,.10);
        --card-shadow-hover:0 14px 32px rgba(120,96,50,.18);
        --raise:0 2px 6px rgba(120,96,50,.14), inset 0 1px 0 rgba(255,255,255,.7);
        --inset:inset 0 2px 6px rgba(120,96,50,.14); --inset-sm:inset 0 1px 3px rgba(120,96,50,.14);
        --on-accent:#ffffff; --sf-sale:#d94c3d; --sf-sale2:#c03a2d;
        --sf5-line:rgba(84,76,64,.10); --sf5-glass:rgba(255,255,255,.92); --sf5-radius:26px;
    }
    .sf-tpl[data-sf-tpl="gallery_minimal"] {
        --bg:#ffffff; --surf:#f6f5f2; --sd:#e6e4df; --sl:#ffffff;
        --ink:#1f2328; --ink2:#6b6f76;
        --accent1:#1f2328; --accent2:#3a3f46; --deep1:#1f2328; --deep2:#a8843a;
        --a1soft:#f2f2ef; --a2soft:#f6efe0;
        --card-bg:#ffffff; --card-border:1px solid transparent; --card-radius:8px;
        --card-shadow:none; --card-shadow-sm:none; --card-shadow-hover:0 12px 28px rgba(0,0,0,.08);
        --raise:0 0 0 1px rgba(31,35,40,.14); --inset:inset 0 0 0 1px rgba(31,35,40,.12); --inset-sm:inset 0 0 0 1px rgba(31,35,40,.10);
        --on-accent:#ffffff; --sf-sale:#c0392b; --sf-sale2:#a93226;
        --sf5-line:rgba(31,35,40,.10); --sf5-glass:#ffffff; --sf5-radius:10px;
    }

    /* พรีวิว: ส่วนที่ผู้ขายกำลังแก้ */
    .sf-sec { position:relative; scroll-margin-top:16px; }
    .sf-tpl.is-preview .sf-sec { cursor:pointer; }
    .sf-tpl.is-preview .sf-sec:hover::after { content:''; position:absolute; inset:4px clamp(8px,2vw,24px); border:1px dashed color-mix(in srgb, var(--accent1) 70%, transparent); border-radius:18px; pointer-events:none; }
    .sf-tpl.is-preview .sf-sec.sf-focus::after { content:attr(data-sf-label); position:absolute; inset:4px clamp(8px,2vw,24px); border:2px solid var(--accent1); border-radius:18px; box-shadow:0 0 0 4px color-mix(in srgb, var(--accent1) 22%, transparent); pointer-events:none;
        font:700 11px/1 var(--tp-font); color:var(--on-accent,#fff); padding:0; display:block; text-align:left; }
    .sf-tpl.is-preview .sf-sec.sf-focus::before { content:attr(data-sf-label); position:absolute; z-index:5; top:-6px; left:clamp(20px,3vw,40px); padding:5px 10px; border-radius:9px; font:700 11.5px/1 var(--tp-font); color:var(--on-accent,#fff); background:var(--accent1); box-shadow:var(--card-shadow-sm); }
    .sf-empty-hint { padding:18px; border-radius:16px; text-align:center; font-size:13px; color:var(--ink2); border:1px dashed var(--sf5-line, rgba(0,0,0,.15)); background:color-mix(in srgb, var(--surf) 60%, transparent); }

    /* ───────── หัวร้าน ───────── */
    .sf5-head { position:relative; overflow:hidden; border-radius:var(--sf5-radius); }
    .sf5-cover { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .sf5-logo { flex:none; overflow:hidden; display:grid; place-items:center; font-size:40px; background:var(--card-bg); }
    .sf5-logo img { width:100%; height:100%; object-fit:cover; }
    .sf5-name { margin:0; font-weight:800; line-height:1.15; letter-spacing:-.4px; overflow-wrap:anywhere; }
    .sf5-verified { display:inline-flex; align-items:center; gap:5px; padding:5px 10px; border-radius:20px; font-size:12px; font-weight:700; color:#fff; background:#23996a; white-space:nowrap; }
    .sf5-meta { display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; font-size:13.5px; }
    .sf5-meta > span { display:inline-flex; align-items:center; gap:6px; }
    .sf5-meta > span + span { padding-left:16px; border-left:1px solid var(--sf5-line); }
    .sf5-actions { display:flex; flex-wrap:wrap; gap:10px; }
    .sf5-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:44px; padding:0 20px; border-radius:999px; font:700 14px/1 var(--tp-font); text-decoration:none; cursor:pointer; border:1.5px solid transparent; transition:transform .12s ease, filter .15s ease, background .15s ease; white-space:nowrap; }
    .sf5-btn:active { transform:translateY(1px); }
    .sf5-btn[disabled] { opacity:.6; cursor:wait; }
    .sf5-btn-solid { color:var(--on-accent,#fff); background:var(--store-a, var(--accent1)); }
    .sf5-btn-solid:hover { filter:brightness(1.06); }
    .sf5-btn-line { color:var(--store-a, var(--accent1)); border-color:currentColor; background:transparent; }

    /* Royal Night: ปกเต็มกว้าง + แผงกระจก + โลโก้วงกลมขอบทอง */
    [data-sf-tpl="royal_night"] .sf5-head { min-height:clamp(220px, 26vw, var(--sf5-head-h, 300px)); display:flex; align-items:flex-end; border:1px solid var(--sf5-line); box-shadow:var(--card-shadow); background:linear-gradient(135deg, #0e1730, #1b2950); }
    [data-sf-tpl="royal_night"] .sf5-head::after { content:''; position:absolute; inset:0; background:linear-gradient(90deg, rgba(8,12,26,.92) 0%, rgba(8,12,26,.55) 55%, rgba(8,12,26,.15) 100%); }
    [data-sf-tpl="royal_night"] .sf5-head-body { position:relative; z-index:1; width:100%; display:flex; flex-wrap:wrap; align-items:center; gap:22px; padding:clamp(18px,3.4vw,34px); }
    [data-sf-tpl="royal_night"] .sf5-logo { width:clamp(86px,11vw,128px); height:clamp(86px,11vw,128px); border-radius:50%; border:3px solid #e9c675; box-shadow:0 0 0 5px rgba(212,168,75,.18), 0 12px 30px rgba(0,0,0,.5); }
    [data-sf-tpl="royal_night"] .sf5-name { font-size:clamp(26px,4.4vw,42px); color:#fff; text-shadow:0 2px 14px rgba(0,0,0,.5); }
    [data-sf-tpl="royal_night"] .sf5-desc { color:#e9dfc6; }
    [data-sf-tpl="royal_night"] .sf5-meta { color:#f3ebd8; }
    [data-sf-tpl="royal_night"] .sf5-btn-solid { color:#1d1405; background:linear-gradient(180deg, #f3d58a, #d4a84b); box-shadow:0 6px 18px rgba(212,168,75,.3); }
    [data-sf-tpl="royal_night"] .sf5-btn-line { color:#f3d58a; border-color:rgba(243,213,138,.7); background:rgba(11,16,32,.35); backdrop-filter:blur(6px); }

    /* Fresh Cream: ปกภาพ + การ์ดขาวลอยทับ */
    [data-sf-tpl="fresh_cream"] .sf5-head { padding-top:clamp(70px, 9vw, 120px); background:linear-gradient(135deg, #cfe6c8, #f3dfae); }
    [data-sf-tpl="fresh_cream"] .sf5-head-body { position:relative; z-index:1; margin:0 clamp(10px,3vw,40px) clamp(10px,2vw,20px); display:flex; flex-wrap:wrap; align-items:center; gap:20px; padding:clamp(16px,2.6vw,26px); border-radius:24px; background:var(--sf5-glass); box-shadow:0 14px 34px rgba(80,60,20,.16); backdrop-filter:blur(8px); }
    [data-sf-tpl="fresh_cream"] .sf5-logo { width:clamp(76px,9vw,108px); height:clamp(76px,9vw,108px); margin-top:clamp(-58px,-5vw,-30px); border-radius:50%; border:4px solid #fff; box-shadow:0 0 0 2px #e2a93b, 0 10px 24px rgba(80,60,20,.2); }
    [data-sf-tpl="fresh_cream"] .sf5-name { font-size:clamp(24px,3.6vw,34px); color:var(--ink); }
    [data-sf-tpl="fresh_cream"] .sf5-desc, [data-sf-tpl="fresh_cream"] .sf5-meta { color:var(--ink2); }

    /* Gallery Minimal: พื้นขาว โลโก้สี่เหลี่ยมมน ชื่อตัวใหญ่ ปุ่มเส้นบาง */
    [data-sf-tpl="gallery_minimal"] .sf5-head { overflow:visible; }
    [data-sf-tpl="gallery_minimal"] .sf5-cover, [data-sf-tpl="gallery_minimal"] .sf5-head::after { display:none; }
    [data-sf-tpl="gallery_minimal"] .sf5-head-body { display:flex; flex-wrap:wrap; align-items:center; gap:clamp(14px,2.4vw,28px); padding:clamp(14px,2vw,22px) 0; }
    [data-sf-tpl="gallery_minimal"] .sf5-logo { width:clamp(72px,8vw,104px); height:clamp(72px,8vw,104px); border-radius:18px; background:#f6efe0; box-shadow:0 8px 22px rgba(0,0,0,.08); }
    [data-sf-tpl="gallery_minimal"] .sf5-name { font-size:clamp(30px,5vw,52px); font-weight:800; letter-spacing:-1px; color:var(--ink); }
    [data-sf-tpl="gallery_minimal"] .sf5-desc, [data-sf-tpl="gallery_minimal"] .sf5-meta { color:var(--ink2); }
    [data-sf-tpl="gallery_minimal"] .sf5-btn { border-radius:999px; font-weight:600; }
    [data-sf-tpl="gallery_minimal"] .sf5-btn-solid { color:#fff; background:var(--ink); }
    [data-sf-tpl="gallery_minimal"] .sf5-btn-line { color:var(--ink); border-color:rgba(31,35,40,.35); }
    [data-sf-tpl="gallery_minimal"] .sf5-verified { background:transparent; color:#23996a; padding:0; }

    /* ───────── แบนเนอร์สไลด์ ───────── */
    .sf5-slider { position:relative; overflow:hidden; border-radius:var(--sf5-radius); aspect-ratio:21/8; min-height:170px; background:var(--surf); box-shadow:var(--card-shadow); }
    .sf5-slide { position:absolute; inset:0; display:block; text-decoration:none; }
    .sf5-slide img { width:100%; height:100%; object-fit:cover; }
    .sf5-slide-text { position:absolute; inset:0; display:flex; flex-direction:column; justify-content:center; padding:clamp(16px,4vw,48px); color:#fff; }
    .sf5-slide-title { font-size:clamp(22px,4.4vw,46px); font-weight:800; line-height:1.15; text-shadow:0 3px 16px rgba(0,0,0,.4); }
    .sf5-slide-sub { margin-top:8px; font-size:clamp(13px,1.8vw,18px); opacity:.95; }
    .sf5-dots { position:absolute; left:0; right:0; bottom:12px; z-index:2; display:flex; justify-content:center; gap:6px; }
    .sf5-dots button { height:9px; border:0; border-radius:9px; cursor:pointer; transition:width .25s ease; }
    .sf5-side { display:none; }
    [data-sf-tpl="royal_night"] .sf5-slider { border:1px solid rgba(243,213,138,.55); box-shadow:0 0 0 4px rgba(212,168,75,.08), 0 0 30px rgba(212,168,75,.18), var(--card-shadow); aspect-ratio:21/7; }
    [data-sf-tpl="royal_night"] .sf5-slide-text { align-items:flex-start; background:linear-gradient(90deg, rgba(8,12,26,.7), transparent 65%); }
    [data-sf-tpl="royal_night"] .sf5-slide-title { color:#f3d58a; }
    [data-sf-tpl="fresh_cream"] .sf5-slide-text { align-items:flex-start; background:linear-gradient(90deg, rgba(40,30,10,.45), transparent 60%); }
    [data-sf-tpl="gallery_minimal"] .sf5-slide-text { justify-content:flex-end; align-items:flex-start; background:linear-gradient(20deg, rgba(0,0,0,.5), transparent 55%); }
    [data-sf-tpl="gallery_minimal"] .sf5-slide-title { font-weight:700; letter-spacing:-.5px; }
    /* Fresh Cream: แบนเนอร์ใหญ่ 1 + เล็ก 2 */
    @media (min-width: 900px) {
        [data-sf-tpl="fresh_cream"] .sf5-banner-grid.has-side { display:grid; grid-template-columns:minmax(0, 2.1fr) minmax(0, 1fr); gap:14px; }
        [data-sf-tpl="fresh_cream"] .sf5-banner-grid.has-side .sf5-slider { aspect-ratio:auto; height:100%; min-height:260px; }
        [data-sf-tpl="fresh_cream"] .sf5-banner-grid.has-side .sf5-side { display:grid; grid-template-rows:1fr 1fr; gap:14px; }
    }
    .sf5-side-tile { position:relative; overflow:hidden; display:block; border-radius:20px; min-height:120px; box-shadow:var(--card-shadow); text-decoration:none; }
    .sf5-side-tile img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .sf5-side-tile span { position:absolute; left:16px; top:14px; right:16px; font-weight:800; font-size:17px; color:#fff; text-shadow:0 2px 10px rgba(0,0,0,.45); }

    /* ───────── คูปองร้าน ───────── */
    .sf5-coupons { display:flex; align-items:stretch; gap:12px; overflow-x:auto; padding:4px 2px 10px; -webkit-overflow-scrolling:touch; }
    .sf5-coupon-lead { flex:none; display:flex; align-items:center; gap:10px; padding:0 8px 0 4px; min-width:170px; }
    .sf5-coupon-lead i { font-size:26px; color:var(--store-a, var(--accent1)); }
    .sf5-coupon-lead-ic { width:52px; height:52px; object-fit:contain; flex:none; }
    .sf5-coupon { position:relative; flex:none; min-width:250px; display:flex; align-items:center; gap:12px; padding:14px 16px; border-radius:16px; }
    .sf5-coupon-ic { width:42px; height:42px; flex:none; display:grid; place-items:center; border-radius:12px; font-size:18px; }
    .sf5-coupon-t { font-size:20px; font-weight:800; line-height:1.1; font-family:var(--tp-font-num); }
    .sf5-coupon-c { font-size:12px; margin-top:3px; opacity:.85; }
    .sf5-coupon-code { font-size:11px; margin-top:4px; font-family:ui-monospace, Menlo, monospace; letter-spacing:.5px; opacity:.8; }
    .sf5-coupon-btn { margin-left:auto; flex:none; min-height:38px; padding:0 14px; border-radius:999px; border:0; cursor:pointer; font:700 12.5px/1 var(--tp-font); }
    [data-sf-tpl="royal_night"] .sf5-coupon-wrap { padding:12px; border-radius:20px; background:rgba(255,255,255,.03); border:1px solid var(--sf5-line); }
    [data-sf-tpl="royal_night"] .sf5-coupon { color:#2a1c05; background:linear-gradient(135deg, #f6dd96, #d9ad52); box-shadow:0 8px 20px rgba(0,0,0,.35);
        -webkit-mask:radial-gradient(circle 9px at 70% 0, transparent 98%, #000) , radial-gradient(circle 9px at 70% 100%, transparent 98%, #000); -webkit-mask-composite:source-in; mask-composite:intersect; }
    [data-sf-tpl="royal_night"] .sf5-coupon-ic { background:rgba(42,28,5,.12); }
    [data-sf-tpl="royal_night"] .sf5-coupon-btn { color:#f3d58a; background:#1d1405; }
    [data-sf-tpl="fresh_cream"] .sf5-coupon { color:var(--ink); background:var(--sf5-c, #fde7e4); box-shadow:var(--card-shadow-sm); }
    [data-sf-tpl="fresh_cream"] .sf5-coupon:nth-of-type(3n+1) { --sf5-c:#fde4e1; --sf5-k:#d94c3d; }
    [data-sf-tpl="fresh_cream"] .sf5-coupon:nth-of-type(3n+2) { --sf5-c:#e3f3e6; --sf5-k:#2f8a4c; }
    [data-sf-tpl="fresh_cream"] .sf5-coupon:nth-of-type(3n) { --sf5-c:#fdf0cf; --sf5-k:#c98a1c; }
    [data-sf-tpl="fresh_cream"] .sf5-coupon-ic { color:#fff; background:var(--sf5-k, #2f8a4c); }
    [data-sf-tpl="fresh_cream"] .sf5-coupon-btn { color:#fff; background:#2f8a4c; }
    [data-sf-tpl="gallery_minimal"] .sf5-coupon { color:var(--ink); background:#fff; border:1.5px dashed rgba(31,35,40,.28); }
    [data-sf-tpl="gallery_minimal"] .sf5-coupon-ic { color:#a8843a; background:#f6efe0; }
    [data-sf-tpl="gallery_minimal"] .sf5-coupon-btn { color:#a8843a; background:transparent; border:1px solid #c9a14a; }

    /* ───────── หมวดหมู่ ───────── */
    .sf5-cats { display:flex; gap:12px; overflow-x:auto; padding:4px 2px 12px; -webkit-overflow-scrolling:touch; }
    .sf5-cat { flex:none; display:flex; flex-direction:column; align-items:center; gap:8px; text-decoration:none; text-align:center; color:var(--ink); font-size:13px; font-weight:700; }
    .sf5-cat-ic { display:grid; place-items:center; font-size:26px; overflow:hidden; }
    .sf5-cat-ic img { width:100%; height:100%; object-fit:contain; transition:transform .25s ease; }
    .sf5-cat:hover .sf5-cat-ic img, .sf5-cat.is-on .sf5-cat-ic img { transform:translateY(-2px) scale(1.06); }
    [data-sf-tpl="royal_night"] .sf5-cat { width:118px; padding:14px 8px; border-radius:16px; background:var(--card-bg); border:1px solid var(--sf5-line); transition:box-shadow .2s ease, transform .2s ease; }
    [data-sf-tpl="royal_night"] .sf5-cat:hover, [data-sf-tpl="royal_night"] .sf5-cat.is-on { border-color:#e9c675; box-shadow:0 0 0 1px #e9c675, 0 0 20px rgba(212,168,75,.3); }
    [data-sf-tpl="royal_night"] .sf5-cat-ic { width:68px; height:68px; padding:6px; border-radius:18px; color:#f3d58a; background:radial-gradient(circle at 50% 40%, rgba(243,213,138,.28), rgba(212,168,75,.04) 70%); overflow:visible; }
    [data-sf-tpl="royal_night"] .sf5-cat-ic img { filter:drop-shadow(0 6px 10px rgba(0,0,0,.45)); }
    [data-sf-tpl="fresh_cream"] .sf5-cat { width:104px; }
    [data-sf-tpl="fresh_cream"] .sf5-cat-ic { width:84px; height:84px; padding:12px; border-radius:50%; color:#2f8a4c; background:radial-gradient(circle at 50% 35%, #fff, #fbf3e2); border:3px solid #fff; box-shadow:0 0 0 2px #e6dcc6, 0 8px 18px rgba(120,96,50,.14); transition:box-shadow .2s ease; }
    [data-sf-tpl="fresh_cream"] .sf5-cat:hover .sf5-cat-ic, [data-sf-tpl="fresh_cream"] .sf5-cat.is-on .sf5-cat-ic { box-shadow:0 0 0 3px #2f8a4c, 0 8px 18px rgba(120,96,50,.18); }
    [data-sf-tpl="gallery_minimal"] .sf5-cats { gap:clamp(18px,3vw,40px); border-bottom:1px solid var(--sf5-line); padding-bottom:0; }
    [data-sf-tpl="gallery_minimal"] .sf5-cat { flex-direction:row; gap:8px; padding:12px 2px; font-weight:500; font-size:14.5px; color:var(--ink2); border-bottom:2px solid transparent; margin-bottom:-1px; }
    [data-sf-tpl="gallery_minimal"] .sf5-cat:hover { color:var(--ink); }
    [data-sf-tpl="gallery_minimal"] .sf5-cat.is-on { color:#a8843a; border-bottom-color:#c9a14a; font-weight:700; }
    [data-sf-tpl="gallery_minimal"] .sf5-cat-ic { width:24px; height:24px; opacity:.85; }
    [data-sf-tpl="gallery_minimal"] .sf5-cat.is-on .sf5-cat-ic { opacity:1; }
    [data-sf-tpl="gallery_minimal"] .sf5-cat:hover .sf5-cat-ic img, [data-sf-tpl="gallery_minimal"] .sf5-cat.is-on .sf5-cat-ic img { transform:none; }

    /* ───────── สินค้าแนะนำ ───────── */
    .sf5-feat { display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap:14px; }
    .sf5-tile { position:relative; display:flex; gap:12px; min-width:0; padding:10px; border-radius:18px; background:var(--card-bg); border:var(--card-border); box-shadow:var(--card-shadow); text-decoration:none; color:var(--ink); transition:transform .2s ease, box-shadow .2s ease; }
    .sf5-tile:hover { transform:translateY(-3px); box-shadow:var(--card-shadow-hover); }
    .sf5-tile-img { position:relative; flex:none; width:42%; max-width:150px; aspect-ratio:1/1; overflow:hidden; border-radius:12px; background:var(--surf); display:grid; place-items:center; font-size:30px; }
    .sf5-tile-img img { width:100%; height:100%; object-fit:cover; transition:transform .5s ease; }
    .sf5-tile:hover .sf5-tile-img img { transform:scale(1.05); }
    .sf5-tile-body { min-width:0; flex:1; display:flex; flex-direction:column; gap:5px; padding:2px 2px 2px 0; }
    .sf5-tile-link { color:inherit; text-decoration:none; }
    .sf5-tile-link::after { content:''; position:absolute; inset:0; border-radius:inherit; }
    .sf5-tile-link:focus-visible { outline:none; }
    .sf5-tile:focus-within { outline:2px solid var(--store-a, var(--accent1)); outline-offset:2px; }
    .sf5-tile-name { font-size:14px; font-weight:700; line-height:1.35; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; overflow-wrap:anywhere; }
    .sf5-price { font-family:var(--tp-font-num); font-size:20px; font-weight:800; color:var(--deep1); }
    .sf5-compare { font-size:12px; color:var(--ink2); text-decoration:line-through; margin-left:6px; font-weight:500; }
    .sf5-sub { font-size:11.5px; color:var(--ink2); display:flex; flex-wrap:wrap; gap:4px 10px; align-items:center; }
    .sf5-sub .sf5-star { color:var(--sf-star, #e6b347); }
    .sf5-off { position:absolute; top:8px; left:8px; z-index:2; padding:4px 7px; border-radius:8px; font-size:11px; font-weight:800; color:#fff; background:var(--sf-sale, #d94c3d); }
    .sf5-cart { position:absolute; z-index:3; right:10px; bottom:10px; width:40px; height:40px; border-radius:12px; border:0; cursor:pointer; display:grid; place-items:center; font-size:15px; transition:transform .12s ease; }
    .sf5-cart:active { transform:scale(.92); }
    [data-sf-tpl="royal_night"] .sf5-cart { color:#1d1405; background:linear-gradient(180deg, #f3d58a, #d4a84b); }
    [data-sf-tpl="fresh_cream"] .sf5-price { color:var(--sf-sale); }
    [data-sf-tpl="fresh_cream"] .sf5-cart { border-radius:50%; color:#fff; background:#2f8a4c; box-shadow:0 6px 14px rgba(47,138,76,.35); font-size:18px; }
    [data-sf-tpl="gallery_minimal"] .sf5-cart { border-radius:50%; color:#fff; background:#c9a14a; opacity:0; transform:translateY(6px); transition:opacity .2s ease, transform .2s ease; }
    [data-sf-tpl="gallery_minimal"] .sf5-tile:hover .sf5-cart, [data-sf-tpl="gallery_minimal"] .sf5-tile:focus-within .sf5-cart { opacity:1; transform:none; }
    @media (hover: none) { [data-sf-tpl="gallery_minimal"] .sf5-cart { opacity:1; transform:none; } }
    /* Gallery: bento — ใบใหญ่ 1 + เล็ก 4 · ไม่มีกรอบ */
    [data-sf-tpl="gallery_minimal"] .sf5-tile { box-shadow:none; border:0; border-bottom:1px solid var(--sf5-line); border-radius:0; padding:12px 0; }
    [data-sf-tpl="gallery_minimal"] .sf5-tile:hover { transform:none; box-shadow:none; }
    [data-sf-tpl="gallery_minimal"] .sf5-tile-img { border-radius:10px; }
    @media (min-width: 900px) {
        [data-sf-tpl="gallery_minimal"] .sf5-feat { grid-template-columns:minmax(0, 1.25fr) minmax(0, 1fr) minmax(0, 1fr); grid-auto-rows:auto; column-gap:28px; }
        [data-sf-tpl="gallery_minimal"] .sf5-feat > .sf5-tile:first-child { grid-row:span 2; flex-direction:row-reverse; align-items:stretch; padding:0; border:0; border-radius:14px; background:var(--surf); overflow:hidden; }
        [data-sf-tpl="gallery_minimal"] .sf5-feat > .sf5-tile:first-child .sf5-tile-img { width:58%; max-width:none; aspect-ratio:auto; border-radius:0; }
        [data-sf-tpl="gallery_minimal"] .sf5-feat > .sf5-tile:first-child .sf5-tile-body { padding:clamp(18px,2.4vw,32px); justify-content:center; }
        [data-sf-tpl="gallery_minimal"] .sf5-feat > .sf5-tile:first-child .sf5-tile-name { font-size:clamp(22px,2.4vw,30px); line-height:1.25; -webkit-line-clamp:3; }
        [data-sf-tpl="gallery_minimal"] .sf5-feat > .sf5-tile:first-child .sf5-price { font-size:26px; }
    }

    /* ───────── หัวข้อของแต่ละส่วน (ไอคอนชุดของเทมเพลต ภาพจาก ChatGPT) ───────── */
    .sf-tpl .sf-title { color:var(--ink); display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
    .sf5-sec-ic { width:38px; height:38px; object-fit:contain; flex:none; }
    .sf5-badge-ic { width:20px; height:20px; object-fit:contain; vertical-align:-5px; }
    [data-sf-tpl="royal_night"] .sf5-sec-ic { filter:drop-shadow(0 4px 8px rgba(0,0,0,.45)); }
    [data-sf-tpl="gallery_minimal"] .sf5-sec-ic { width:30px; height:30px; }
    [data-sf-tpl="royal_night"] .sf-title { color:#fff; }
    [data-sf-tpl="royal_night"] .sf-title > i { color:#e9c675 !important; }
    [data-sf-tpl="gallery_minimal"] .sf-title { font-size:clamp(22px,3.6vw,30px); letter-spacing:-.6px; }
    [data-sf-tpl="gallery_minimal"] .sf-title > i, [data-sf-tpl="gallery_minimal"] .sf-kicker { display:none; }
    [data-sf-tpl="fresh_cream"] .sf-title > i { color:#e2a93b !important; }

    /* ───────── ลายตกแต่ง (มุมหัวร้าน · แถบขอบใต้หัวร้าน · เส้นคั่นใต้หัวข้อ · ตราบนกล่องรีวิว) ───────── */
    .sf5-orn { position:absolute; z-index:2; pointer-events:none; background-repeat:no-repeat; background-size:contain; }
    .sf5-orn-tl, .sf5-orn-tr { top:8px; width:clamp(64px, 11vw, 132px); aspect-ratio:1/1; background-image:var(--sf5-orn-corner); }
    .sf5-orn-tl { left:8px; background-position:left top; }
    .sf5-orn-tr { right:8px; background-position:left top; transform:scaleX(-1); }
    /* แถบลายอยู่กลางขอบบน ระหว่างลายมุมทั้งสอง (ไม่ทับชื่อร้าน/ตัวเลขที่อยู่ล่าง) */
    .sf5-orn-band { left:50%; top:10px; width:min(420px, calc(100% - 2 * clamp(64px, 11vw, 132px) - 24px)); height:clamp(18px, 2.6vw, 32px); transform:translateX(-50%); background-image:var(--sf5-orn-border); background-position:center top; opacity:.9; }
    [data-sf-tpl="fresh_cream"] .sf5-orn-tl, [data-sf-tpl="fresh_cream"] .sf5-orn-tr { width:clamp(70px, 12vw, 150px); }
    [data-sf-tpl="fresh_cream"] .sf5-orn-band { display:none; }
    [data-sf-tpl="gallery_minimal"] .sf5-orn-tl, [data-sf-tpl="gallery_minimal"] .sf5-orn-tr, [data-sf-tpl="gallery_minimal"] .sf5-orn-band { display:none; }
    .sf-tpl .sf-section-h { position:relative; padding-bottom:18px; }
    .sf-tpl .sf-section-h::after { content:''; position:absolute; left:0; bottom:0; width:min(250px, 60%); height:16px; background:var(--sf5-orn-divider) left center / contain no-repeat; pointer-events:none; }
    [data-sf-tpl="gallery_minimal"] .sf-section-h::after { width:min(180px, 45%); height:12px; opacity:.9; }

    @media (max-width: 640px) {
        .sf5-orn-tl, .sf5-orn-tr { top:6px; }
        .sf5-orn-tl { left:6px; } .sf5-orn-tr { right:6px; }
        .sf5-orn-band { display:none; }
    }

    /* ───────── รีวิวร้าน ───────── */
    .sf5-rev { display:grid; grid-template-columns:minmax(0, 260px) minmax(0, 1fr); gap:18px; align-items:start; }
    @media (max-width: 760px) { .sf5-rev { grid-template-columns:minmax(0, 1fr); } }
    .sf5-rev-sum { padding:20px; border-radius:18px; background:var(--card-bg); border:var(--card-border); box-shadow:var(--card-shadow); text-align:center; }
    /* ตราลายของเทมเพลตวางบนพื้นการ์ด (ต้องเขียนหลังกฎ .sf5-rev-sum ที่ใช้ background ย่อ) */
    .sf-tpl .sf5-rev-sum { padding-top:86px; background:var(--sf5-orn-emblem) center 16px / 58px 58px no-repeat, var(--card-bg); }
    .sf5-rev-avg { font-family:var(--tp-font-num); font-size:48px; font-weight:800; line-height:1; color:var(--ink); }
    .sf5-rev-bar { display:grid; grid-template-columns:24px 1fr 34px; gap:8px; align-items:center; font-size:12px; color:var(--ink2); }
    .sf5-rev-bar b { height:7px; border-radius:7px; background:var(--surf); box-shadow:var(--inset-sm); overflow:hidden; }
    .sf5-rev-bar b i { display:block; height:100%; border-radius:7px; background:var(--sf-star, #e6b347); }
    .sf5-rev-list { display:grid; grid-template-columns:repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap:12px; }
    .sf5-rev-card { padding:16px; border-radius:16px; background:var(--card-bg); border:var(--card-border); box-shadow:var(--card-shadow); display:flex; flex-direction:column; gap:8px; }
    .sf5-rev-card p { margin:0; font-size:13.5px; line-height:1.65; color:var(--ink); overflow-wrap:anywhere; }
    .sf5-rev-reply { padding:10px 12px; border-radius:12px; font-size:12.5px; color:var(--ink2); background:color-mix(in srgb, var(--surf) 80%, transparent); }

    /* ───────── สินค้าทั้งหมด / ฟอร์ม บนพื้นมืด ───────── */
    [data-sf-tpl="royal_night"] .tp-input, [data-sf-tpl="royal_night"] select.tp-input { color:var(--ink); background:#0d152b; border:1px solid var(--sf5-line); }
    [data-sf-tpl="royal_night"] .sf-price { color:#f3d58a; }
    [data-sf-tpl="fresh_cream"] .sf-price { color:var(--sf-sale); }
    [data-sf-tpl="gallery_minimal"] .sf-card { border-radius:10px; }
    [data-sf-tpl="gallery_minimal"] .sf-card:hover { transform:none; }
</style>
@endpush
@endonce
