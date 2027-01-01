{{--
  น้อง Eve — วิดเจ็ตผู้ช่วย AI หน้าเว็บ (ลอยมุมขวาล่าง)
  - คุยผ่าน AI Pool เดียวกับระบบทำนาย (POST /eve/chat)
  - พูดด้วย Google Translate TTS ฟรี (ไทย เสียงผู้หญิง) เท่านั้น — ใช้ไม่ได้ = เงียบ ห้ามใช้เสียงอื่นแทน
  - หน้าเปลี่ยนอารมณ์ตามสถานะ (thinking ระหว่างคิด / talking ระหว่างพูด / happy)
  สไตล์ self-contained — ใช้ได้ทั้ง storefront (ลูกค้า) และ admin-v4

  mobileOffset = ระยะห่างจากขอบล่างบนจอมือถือ (px)
    หน้าที่มีแถบเมนูล่างแบบ fixed (user-arrow-x / seller) ต้องส่ง 88 ขึ้นไป
    ไม่งั้นปุ่ม Eve (z-index สูงกว่า) จะไปทับแถบเมนูจนกดเมนูไม่ได้

  ปิดปุ่มลอยได้ (เจ้าของสั่ง 2026-12-24: ตัวลอยบังเนื้อหา)
    กด ✕ บนปุ่มลอย = ปุ่มหายไป แล้วน้อง Eve ไปอยู่เป็นไอคอนบนแถบเมนูด้านบน (x-eve.dock) กดเปิดแชทได้ทันที
    หน้าที่ไม่มีแถบบน = เหลือแท็บเล็กชิดขอบจอขวาแทน ผู้ใช้จะหาน้อง Eve เจอเสมอ
    กลับไปลอยเหมือนเดิม = ปุ่ม "ให้ ... ลอยที่มุมจอ" ในแผงแชท
    หลังบ้าน (admin) ไม่มีปุ่มลอย มีไอคอนบนแถบบนถาวรอยู่แล้ว

  surface = พื้นที่ที่วิดเจ็ตถูกฝัง (storefront|user|seller|admin)
    แอดมินเปิด/ปิด Eve รายพื้นที่ได้ที่หน้า "ตั้งค่าน้อง Eve" — ปิด = ไม่ render เลย
--}}
@props(['mobileOffset' => 18, 'surface' => 'storefront'])

@php
    // ⚙️ อ่านตั้งค่าจากหลังบ้าน (แคช 60 วิ — ห้าม query หนักใน view)
    $eveEnabled = \App\Services\Eve\EveConfig::enabledFor($surface);
    $eveName = (string) \App\Services\Eve\EveConfig::get('assistant_name');
    $eveGreeting = trim((string) \App\Services\Eve\EveConfig::get('greeting'));
    $eveFloats = $surface !== 'admin';
    // 📸 ลงสินค้าจากรูปถ่าย — ปุ่มกล้องและการ์ดมีเฉพาะคนที่มีร้าน (โค้ดอยู่ที่ x-eve.product-helper)
    $eveProduct = $eveEnabled && \App\Services\Eve\Product\EveProductAccess::offersTo(auth()->user());
    $eveMediaConfig = [
        'photo' => (bool) \App\Services\Eve\EveConfig::get('photo_chat_enabled'),
        'voice' => (bool) \App\Services\Eve\EveConfig::get('voice_chat_enabled'),
        'voiceUrl' => route('eve.voice'),
        'canList' => (bool) $eveProduct,
        'blocked' => 'ยังไม่ได้อนุญาตให้ใช้ไมค์ค่ะ กดรูปแม่กุญแจหรือไอคอนข้างชื่อเว็บ เลือกอนุญาตไมโครโฟน แล้วกดไมค์อีกครั้ง',
    ];
@endphp

@if ($eveEnabled)
@once
<style>
.eve-w{position:fixed;right:18px;bottom:18px;z-index:99990;font-family:inherit}
/* แถบชวนติดตั้งแอป (x-pwa.install) อยู่มุมเดียวกัน: ตอนแถบโชว์ ปุ่มลอยขยับขึ้นไปอยู่เหนือแถบ */
/* กรอบนอกโปร่งใสต้องไม่รับคลิก ไม่งั้นคลุมปุ่ม "ติดตั้ง" ทั้งที่มองเห็น */
.eve-w{pointer-events:none}.eve-w>*{pointer-events:auto}
.eve-floating{margin-bottom:var(--tp-pwa-lift,0px);transition:margin-bottom .25s}
.eve-pill{display:flex;align-items:center;background:linear-gradient(135deg,#7a5cff,#9b7bff);border-radius:999px;box-shadow:0 10px 28px rgba(90,60,180,.4);transition:transform .15s}
.eve-pill:hover{transform:translateY(-2px)}
.eve-fab{display:flex;align-items:center;gap:8px;cursor:pointer;background:none;color:#fff;border:none;border-radius:999px;padding:6px 6px 6px 6px;font-family:inherit}
/* ปุ่มปิดตัวลอย: อยู่ข้างปุ่มเปิดแชท ไม่ซ้อนกัน พื้นที่กด 44px เต็ม */
.eve-fab-x{flex:0 0 44px;width:44px;height:44px;margin-right:5px;padding:0;display:grid;place-items:center;border:0;border-radius:50%;background:none;color:#fff;cursor:pointer}
.eve-fab-x span{width:28px;height:28px;display:grid;place-items:center;border-radius:50%;background:rgba(255,255,255,.24)}
.eve-fab-x:hover span{background:rgba(255,255,255,.42)}
.eve-fab-x svg{width:14px;height:14px}
:is(.eve-fab,.eve-fab-x,.eve-edge,.eve-dock):focus-visible{outline:3px solid #ffce4d;outline-offset:2px}
@media (max-width:639px){.eve-fab .eve-fab-sub,.eve-fab br{display:none}}
/* ปิดตัวลอยแล้ว (คลาสบน <html> ถูกใส่ก่อน Alpine แสดงวิดเจ็ต จึงไม่กะพริบ) */
html.eve-docked .eve-floating{display:none!important}
html.eve-docked .eve-dock{display:grid!important;place-items:center;padding:0;overflow:hidden}
.eve-refloat{display:none!important}
html.eve-docked .eve-refloat{display:flex!important}
/* แถบหน้าร้านบนมือถือมีปุ่มเพิ่มอีก 1 ปุ่ม: บีบช่องไฟแทนการหดโลโก้ */
@media (max-width:639px){html.eve-docked .nv-nav__right{gap:4px}html.eve-docked .nv-nav__right .nv-btn{padding:0 10px;font-size:13px}html.eve-docked .nv-nav__in{gap:6px}}
/* หน้าที่ไม่มีแถบบน: แท็บเล็กชิดขอบขวา */
.eve-edge{display:none;position:fixed;right:0;top:38%;width:46px;height:52px;padding:0;align-items:center;justify-content:center;border:0;border-radius:26px 0 0 26px;background:linear-gradient(135deg,#7a5cff,#9b7bff);box-shadow:0 6px 18px rgba(90,60,180,.4);cursor:pointer}
html.eve-nobar .eve-edge{display:flex}
.eve-dock-tip{position:fixed;z-index:99991;max-width:min(270px,calc(100vw - 16px));padding:9px 13px;border-radius:12px;background:#2f2450;color:#fff;font-size:13px;line-height:1.5;box-shadow:0 10px 28px rgba(20,10,60,.4);pointer-events:none}
.eve-dock-hi{animation:eve-dock-hi .8s ease-in-out 4}
@keyframes eve-dock-hi{50%{box-shadow:0 0 0 5px rgba(155,123,255,.75)}}
@media (prefers-reduced-motion:reduce){.eve-dock-hi{animation:none}}
@media print{.eve-w,.eve-dock-tip{display:none!important}}
.eve-fab .eve-fab-txt{font-weight:700;font-size:13.5px;white-space:nowrap}
.eve-fab .eve-fab-sub{font-size:10px;opacity:.85;font-weight:400}
.eve-panel{position:absolute;right:0;bottom:0;width:min(392px,calc(100vw - 24px));height:min(560px,calc(100vh - 90px));background:#fffdf9;border-radius:20px;box-shadow:0 24px 60px rgba(40,30,90,.34);display:flex;flex-direction:column;overflow:hidden;border:1px solid #efe6d6}
/* 📱 จอมือถือ: หน้าที่มีแถบเมนูล่างแบบ fixed ต้องยก Eve ขึ้นไม่ให้ทับ (ส่ง mobileOffset มา)
   ต้องหดความสูงแผงลงเท่าที่ยกขึ้นด้วย ไม่งั้นหัวแผงจะทะลุพ้นจอด้านบน */
@media (max-width:1023px){
  .eve-w{bottom:var(--eve-b-mobile,18px)}
  .eve-panel{height:min(560px,calc(100vh - 72px - var(--eve-b-mobile,18px)))}
}
.eve-head{display:flex;align-items:center;gap:10px;padding:10px 12px;background:linear-gradient(135deg,#7a5cff,#9b7bff);color:#fff}
.eve-head .nm{font-weight:800;font-size:15px;line-height:1.1}
.eve-head .st{font-size:11px;opacity:.9}
.eve-ic{margin-left:auto;display:flex;gap:4px}
.eve-ic button{background:rgba(255,255,255,.18);border:0;color:#fff;width:30px;height:30px;border-radius:9px;cursor:pointer;font-size:13px;display:flex;align-items:center;justify-content:center}
.eve-ic button:hover{background:rgba(255,255,255,.32)}
.eve-body{flex:1;display:flex;min-height:0}
.eve-evecol{width:116px;flex:0 0 116px;position:relative;background:linear-gradient(180deg,#f4eeff,#e7defa);display:flex;align-items:flex-end;justify-content:center;border-right:1px solid #efe6d6;overflow:hidden}
.eve-evecol .eve-ava{margin-bottom:-4px}
.eve-body-c{flex:1;min-width:0;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:10px;background:#fffdf9}
.eve-msg{max-width:82%;padding:9px 13px;border-radius:15px;font-size:13.5px;line-height:1.5;word-wrap:break-word;white-space:pre-line;position:relative}
/* หางชี้ทิศ — บอกชัดว่าใครพูด: ลูกค้า=ชี้ขวา / น้อง Eve=ชี้ซ้าย */
.eve-msg.u{align-self:flex-end;background:linear-gradient(135deg,#7a5cff,#9b7bff);color:#fff;border-bottom-right-radius:3px}
.eve-msg.u::after{content:'';position:absolute;bottom:0;right:-6px;width:12px;height:14px;background:#9b7bff;clip-path:polygon(0 0,0 100%,100% 100%)}
.eve-msg.a{align-self:flex-start;background:#f1ecff;color:#3a2b5e;border-bottom-left-radius:3px}
.eve-msg.a::after{content:'';position:absolute;bottom:0;left:-6px;width:12px;height:14px;background:#f1ecff;clip-path:polygon(100% 0,100% 100%,0 100%)}
.eve-typing{align-self:flex-start;color:#9b8fc0;font-size:13px;padding:4px 8px}

/* ── สถานะ "กำลังค้นหาสินค้า" — บอกให้ลูกค้าเห็นชัดว่าระบบกำลังทำอะไรอยู่ ──
   ต่างจาก "กำลังพิมพ์" ตรงที่มีโครงการ์ดสินค้ารออยู่ = สื่อว่าผลลัพธ์จะมาโผล่ตรงนี้ */
.eve-search{align-self:stretch;display:flex;flex-direction:column;gap:8px;padding:10px 11px;border-radius:14px;background:linear-gradient(135deg,#f6f1ff,#efe8ff);border:1px solid #e6dcfa}
.eve-search-hd{display:flex;align-items:center;gap:8px;font-size:12.5px;color:#5b4a8c;font-weight:700}
.eve-search-lens{width:23px;height:23px;flex:0 0 23px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;box-shadow:0 2px 8px rgba(90,60,180,.18);animation:eve-scan 1.7s ease-in-out infinite}
@keyframes eve-scan{0%,100%{transform:translateX(0) rotate(-14deg)}50%{transform:translateX(10px) rotate(14deg)}}
.eve-search-bar{height:3px;border-radius:3px;background:#e2d7f7;overflow:hidden}
.eve-search-bar i{display:block;height:100%;width:36%;border-radius:3px;background:linear-gradient(90deg,#7a5cff,#c9a7ff);animation:eve-sweep 1.3s ease-in-out infinite}
@keyframes eve-sweep{0%{transform:translateX(-110%)}100%{transform:translateX(300%)}}
/* โครงการ์ดสินค้าเปล่า (skeleton) วิบวับระหว่างรอ */
.eve-skel{display:flex;gap:8px;overflow:hidden}
.eve-skel-c{flex:0 0 86px;height:100px;border-radius:10px;background:linear-gradient(100deg,#eae2fa 30%,#fbf8ff 50%,#eae2fa 70%);background-size:220% 100%;animation:eve-shim 1.4s linear infinite}
.eve-skel-c:nth-child(2){animation-delay:.18s}
.eve-skel-c:nth-child(3){animation-delay:.36s}
@keyframes eve-shim{0%{background-position:120% 0}100%{background-position:-120% 0}}
/* ชิปบอก "คำที่ระบบใช้ค้นจริง" — ค้นผิดคำลูกค้าเห็นทันที แก้เองได้ ไม่ต้องเดาว่าระบบพัง */
.eve-qchip{align-self:flex-start;font-size:11px;color:#6d4dff;background:rgba(122,92,255,.09);border:1px solid rgba(122,92,255,.28);border-radius:999px;padding:3px 9px;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
@media (prefers-reduced-motion:reduce){.eve-search-lens,.eve-search-bar i,.eve-skel-c{animation:none}}
.eve-cards{display:flex;gap:8px;overflow-x:auto;padding:2px 1px 6px;max-width:100%;scrollbar-width:thin}
.eve-card{flex:0 0 128px;width:128px;background:#fff;border:1px solid #ece4f7;border-radius:12px;overflow:hidden;text-decoration:none;color:#3a2b5e;box-shadow:0 3px 10px rgba(90,60,180,.08);transition:transform .12s}
.eve-card:hover{transform:translateY(-2px);box-shadow:0 8px 18px rgba(90,60,180,.16)}
.eve-card-img{width:100%;height:92px;background:#f6f2fc;display:flex;align-items:center;justify-content:center;overflow:hidden}
.eve-card-img img{width:100%;height:100%;object-fit:contain}
.eve-card-nm{font-size:11.5px;line-height:1.35;padding:6px 8px 2px;height:46px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical}
.eve-card-pr{font-size:13px;font-weight:800;color:#7a5cff;padding:0 8px 4px}
.eve-card-btn{margin:0 8px 8px;text-align:center;background:linear-gradient(135deg,#7a5cff,#9b7bff);color:#fff;font-size:11px;font-weight:700;padding:5px 0;border-radius:8px}
.eve-foot{display:flex;gap:8px;padding:10px;border-top:1px solid #efe6d6;background:#fff}
.eve-foot input{flex:1;min-width:0;border:1px solid #e3d9f0;border-radius:12px;padding:9px 13px;font-size:13.5px;outline:none;font-family:inherit}
.eve-foot input:focus{border-color:#9b7bff}
.eve-foot button{background:linear-gradient(135deg,#7a5cff,#9b7bff);color:#fff;border:0;border-radius:12px;width:42px;cursor:pointer;font-size:15px}
.eve-foot button:disabled{opacity:.5;cursor:default}
.eve-foot .eve-file{position:absolute;width:1px;height:1px;padding:0;border:0;opacity:0;pointer-events:none}
.eve-foot .eve-tool{flex:0 0 42px;min-height:42px;display:grid;place-items:center;background:#f1ecff;color:#5b3fe0}
.eve-foot .eve-tool svg{width:21px;height:21px}
.eve-foot .eve-tool:focus-visible{outline:3px solid #ffce4d;outline-offset:2px}
.eve-foot .eve-tool.on{background:#c62840;color:#fff;animation:eve-mic 1.3s ease-out infinite}
@keyframes eve-mic{0%{box-shadow:0 0 0 0 rgba(198,40,64,.5)}100%{box-shadow:0 0 0 11px rgba(198,40,64,0)}}
.eve-attach,.eve-mic-bar{display:flex;align-items:center;gap:10px;padding:8px 12px;border-top:1px solid #efe6d6;background:#f6f1ff;color:#3a2b5e;font-size:12.5px;line-height:1.45}
.eve-attach img{width:52px;height:52px;flex:0 0 52px;object-fit:cover;border-radius:10px}
.eve-attach span,.eve-mic-bar span{flex:1;min-width:0}
.eve-attach button,.eve-mic-bar button{border:1px solid #cdbdf5;background:#fff;color:#5b3fe0;border-radius:9px;min-height:36px;padding:4px 11px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}
.eve-attach .eve-attach-sell{display:block;margin-top:5px}
.eve-msg-img{display:block;max-width:min(190px,100%);max-height:190px;border-radius:13px;object-fit:cover}
html.dark .eve-pm .eve-attach,html.dark .eve-pm .eve-mic-bar{background:#221b3a;border-top-color:#3b3161;color:#f1ecff}
html.dark .eve-pm .eve-foot .eve-tool:not(.on){background:#2f2650;color:#d9ceff}
@media (prefers-reduced-motion:reduce){.eve-foot .eve-tool.on{animation:none}}

/* ── อีโมจิลอยตามอารมณ์ (เหนือหัว Eve) — ลอยขึ้น+จางหาย ใช้พื้นที่ว่างคอลัมน์ซ้าย ── */
.eve-floats{position:absolute;left:2px;right:2px;top:4px;bottom:25%;pointer-events:none;z-index:3;overflow:visible}
.eve-float{position:absolute;bottom:0;font-size:21px;line-height:1;will-change:transform,opacity;animation:eve-rise 2.4s ease-out forwards}
/* บัลลูนความคิด (ตอนคิด) — ฟองขาวมีหางจุดเล็ก */
.eve-float.bub{font-size:15px;background:#fff;border:1px solid #e7ddf4;border-radius:13px;padding:2px 9px;box-shadow:0 3px 11px rgba(90,60,180,.2)}
.eve-float.bub::after{content:'';position:absolute;left:-4px;bottom:2px;width:6px;height:6px;background:#fff;border:1px solid #e7ddf4;border-radius:50%}
/* ปิ๊งไอเดีย (หลอดไฟ) — เด้งโต+เรืองแสงทอง */
.eve-float.idea{font-size:26px;filter:drop-shadow(0 0 7px rgba(255,206,77,.9));animation:eve-idea 2.3s ease-out forwards}
@keyframes eve-rise{0%{transform:translateY(8px) scale(.4);opacity:0}18%{opacity:1;transform:translateY(0) scale(1.05)}38%{transform:translateY(-34px) scale(1)}100%{transform:translateY(-140px) scale(.82);opacity:0}}
@keyframes eve-idea{0%{transform:translateY(0) scale(.2);opacity:0}16%{opacity:1;transform:translateY(-4px) scale(1.3)}32%{transform:translateY(-8px) scale(1)}56%{transform:translateY(-13px) scale(1.14)}100%{transform:translateY(-122px) scale(.9);opacity:0}}
@media (prefers-reduced-motion:reduce){.eve-float{animation-duration:.01ms;opacity:0}}

/* ── ปุ่ม "สอนการใช้งานหน้านี้" + เมนูเลือกเรื่องที่จะสอน ── */
.eve-teachbar{display:flex;flex-wrap:wrap;gap:8px;padding:8px 10px;background:#f6f1ff;border-bottom:1px solid #ece2fb}
.eve-teachbar button{flex:1 1 auto;display:flex;align-items:center;justify-content:center;gap:6px;border:1px solid rgba(122,92,255,.35);background:#fff;color:#5b3fe0;font-weight:700;font-size:12.5px;border-radius:10px;padding:7px 10px;cursor:pointer;font-family:inherit}
.eve-teachbar button:hover{background:#7a5cff;color:#fff}
.eve-teachbar svg{width:15px;height:15px;flex:0 0 15px}
.eve-tours{display:flex;flex-direction:column;gap:6px;align-self:stretch}
.eve-tour-btn{display:flex;flex-direction:column;align-items:flex-start;text-align:left;gap:2px;border:1px solid #e2d7f7;background:#fff;border-radius:12px;padding:8px 11px;cursor:pointer;font-family:inherit;color:#3a2b5e;transition:border-color .12s,box-shadow .12s}
.eve-tour-btn:hover{border-color:#9b7bff;box-shadow:0 4px 12px rgba(90,60,180,.14)}
.eve-tour-btn b{font-size:13px}
.eve-tour-btn small{font-size:11.5px;color:#7b6f9c;line-height:1.4}
.eve-tour-grp{font-size:11px;font-weight:800;color:#8a80a8;margin:6px 2px 0;letter-spacing:.2px}
.eve-tour-links{display:flex;flex-wrap:wrap;gap:6px}
.eve-tour-links a{font-size:12px;padding:5px 10px;border-radius:999px;text-decoration:none;border:1px solid rgba(122,92,255,.35);color:#6d4dff;background:rgba(122,92,255,.08)}
.eve-tour-fab{position:absolute;right:0;bottom:calc(100% + 8px);white-space:nowrap;border:1px solid rgba(122,92,255,.4);background:#fff;color:#5b3fe0;font-weight:700;font-size:12px;border-radius:999px;padding:6px 12px;cursor:pointer;box-shadow:0 6px 16px rgba(90,60,180,.22);font-family:inherit}
.eve-tour-fab:hover{background:#7a5cff;color:#fff}

[x-cloak]{display:none!important}
</style>
@endonce

{{-- eve-open: เปิดจากปุ่มภายนอก (แถบบนหลังบ้าน ซึ่งซ่อนปุ่มลอยเพราะทับข้อมูล) --}}
<div class="eve-w" x-data="eveWidget()" @eve-open.window="open || toggle()" x-cloak style="--eve-b-mobile:{{ (int) $mobileOffset }}px">
    @if ($eveFloats)
        {{-- ปุ่มลอย + ปุ่มปิดตัวลอย --}}
        <div class="eve-floating" x-show="!open">
            {{-- ทางลัด: กดสอนการใช้งานหน้านี้ได้เลยโดยไม่ต้องเปิดแชทก่อน --}}
            <button class="eve-tour-fab" x-show="pageTourCount() > 0" @click="openTourMenu(true)" type="button">สอนการใช้งานหน้านี้</button>
            <div class="eve-pill">
                <button class="eve-fab" @click="toggle()" type="button">
                    <x-eve.avatar :size="46" crop />
                    <span style="text-align:left">
                        <span class="eve-fab-txt">{{ $eveName }}</span><br>
                        <span class="eve-fab-sub">หาของ ตอบคำถาม สอนการใช้งาน</span>
                    </span>
                </button>
                <button class="eve-fab-x" onclick="EveDock.set(true)" type="button" title="ปิดปุ่มลอย" aria-label="ปิดปุ่มลอยของ {{ $eveName }}">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg></span>
                </button>
            </div>
        </div>
        {{-- ปิดตัวลอยไว้ และหน้านี้ไม่มีแถบบน --}}
        <button class="eve-edge" x-show="!open" @click="toggle()" type="button" title="{{ $eveName }} ถามวิธีใช้งาน" aria-label="เปิดแชต {{ $eveName }}">
            <x-eve.avatar :size="36" crop />
        </button>
    @endif

    {{-- แผงแชท --}}
    <div class="eve-panel" :class="productCard && 'eve-pm'" x-show="open" x-transition.scale.origin.bottom.right>
        <div class="eve-head">
            <div>
                <div class="nm">{{ $eveName }}</div>
                <div class="st" x-text="busy ? (searching ? 'กำลังค้นหาสินค้า...' : 'กำลังคิด...') : (mic ? 'กำลังฟัง...' : speaking ? 'กำลังพูด...' : 'พร้อมช่วยค่ะ')"></div>
            </div>
            <div class="eve-ic">
                {{-- 🧹 ล้างความจำ — เห็นเฉพาะสมาชิก (ผู้ที่ไม่ได้ล็อกอินไม่มีความจำให้ลบ) --}}
                <button type="button" x-show="isMember" @click="forgetMemory()" title="ล้างความจำของน้อง Eve">🧹</button>
                <button type="button" @click="ttsEnabled=!ttsEnabled; if(!ttsEnabled) stopSpeak()" :title="ttsEnabled ? 'ปิดเสียง' : 'เปิดเสียง'" x-text="ttsEnabled ? '🔊' : '🔇'"></button>
                <button type="button" @click="toggle()" title="ปิด">✕</button>
            </div>
        </div>

        <div class="eve-teachbar">
            <button type="button" @click="openTourMenu()" :disabled="busy">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/></svg>
                สอนการใช้งานหน้านี้
            </button>
            @if ($eveProduct)
                <button type="button" @click="$dispatch('eve-product:start')" :disabled="busy" aria-label="ถ่ายรูปให้ {{ $eveName }} ลงสินค้า">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v9a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    ถ่ายรูปลงสินค้า
                </button>
            @endif
            @if ($eveFloats)
                <button type="button" class="eve-refloat" onclick="EveDock.set(false)">ให้ {{ $eveName }} ลอยที่มุมจอ</button>
            @endif
        </div>

        <div class="eve-body">
            {{-- Eve เต็มตัว คอลัมน์ซ้าย (ไม่ทับข้อความ) + หน้าขยับตามอารมณ์ + อีโมจิลอยเหนือหัว --}}
            <div class="eve-evecol">
                <div class="eve-floats" aria-hidden="true">
                    <template x-for="f in floats" :key="f.id">
                        <div class="eve-float" :class="f.type" :style="`left:${f.x}%`" x-text="f.char"></div>
                    </template>
                </div>
                <x-eve.avatar :size="114" x-bind:class="'eve-'+emotion+' eve-v-'+viseme" />
            </div>
            <div class="eve-body-c" x-ref="list">
            <template x-for="(m,i) in messages" :key="i">
                <div style="display:flex;flex-direction:column;gap:6px;max-width:100%" :style="m.role==='user' ? 'align-items:flex-end' : 'align-items:flex-start'">
                    <template x-if="m.image"><img class="eve-msg-img" :src="m.image" alt="รูปที่ส่ง"></template>
                    <div class="eve-msg" :class="m.role==='user' ? 'u' : 'a'" x-text="m.content"></div>

                    {{-- 🔎 บอกตรงๆ ว่าค้นด้วยคำว่าอะไร เจอกี่ชิ้น — ลูกค้าเห็นแล้วแก้คำค้นเองได้เลย --}}
                    <template x-if="m.search && m.search.query">
                        <div class="eve-qchip"
                             x-text="'ค้นหา: ' + m.search.query
                                     + (m.search.budget ? ' · งบ ฿' + Number(m.search.budget).toLocaleString('th-TH') : '')
                                     + ' · ' + (m.search.count ? 'เจอ ' + m.search.count + ' รายการ' : m.search.sourcing ? 'กำลังหาจากร้านพันธมิตร…' : 'ยังไม่เจอในร้าน')"></div>
                    </template>

                    <template x-if="m.products && m.products.length">
                        <div class="eve-cards">
                            <template x-for="(p,pi) in m.products" :key="pi">
                                <a class="eve-card" :href="p.url" target="_blank" rel="noopener">
                                    <div class="eve-card-img"><img :src="p.image || '/images/no-image.png'" :alt="p.name" loading="lazy" onerror="this.style.opacity=0"></div>
                                    <div class="eve-card-nm" x-text="p.name"></div>
                                    <div class="eve-card-pr" x-text="'฿' + (p.price||0).toLocaleString('th-TH')"></div>
                                    <div class="eve-card-btn">ดูสินค้า</div>
                                </a>
                            </template>
                        </div>
                    </template>

                    {{-- 🎓 เมนูเลือกเรื่องที่จะสอน — บทสอนของหน้านี้ กดแล้วเริ่มสปอตไลต์ทันที --}}
                    <template x-if="m.tours && m.tours.length">
                        <div class="eve-tours">
                            <template x-for="t in m.tours" :key="t.id">
                                <button type="button" class="eve-tour-btn" @click="startTour(t.id)">
                                    <b x-text="t.title"></b>
                                    <small x-show="t.summary" x-text="t.summary"></small>
                                </button>
                            </template>
                        </div>
                    </template>
                    {{-- เรื่องที่สอนได้ที่หน้าอื่น — ลิงก์ไปหน้านั้นแล้วเริ่มสอนอัตโนมัติ (?eve_tour=) --}}
                    <template x-if="m.others && m.others.length">
                        <div class="eve-tours">
                            <template x-for="g in m.others" :key="g.label">
                                <div>
                                    <div class="eve-tour-grp" x-text="g.label"></div>
                                    <div class="eve-tour-links">
                                        <template x-for="t in g.items" :key="t.id">
                                            <a :href="t.url" x-text="t.title"></a>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- 💬 Eve ถามกลับ → กดเลือกแทนการพิมพ์ (กดแล้วส่งเป็นข้อความเต็มที่อ่านเจตนาออกแน่นอน)
                         แสดงเฉพาะข้อความล่าสุด ตัวเลือกของคำถามเก่ากดแล้วจะสับสน --}}
                    <template x-if="m.choices && m.choices.length && i === messages.length - 1">
                        <div class="flex flex-wrap gap-1.5 mt-0.5" role="group" aria-label="ตัวเลือกคำตอบ">
                            <template x-for="(c,ci) in m.choices" :key="ci">
                                <button type="button" @click="choose(c.text)" :disabled="busy"
                                        class="min-h-[36px] px-3 py-1.5 text-xs rounded-full border whitespace-nowrap border-violet-300 bg-violet-50 text-violet-800 hover:bg-purple-100 disabled:opacity-50"
                                        x-text="c.label"></button>
                            </template>
                        </div>
                    </template>

                    {{-- 🧭 ปุ่มลัดพาไปหน้าที่ถูกต้อง — url มาจากเซิร์ฟเวอร์ (resolve จากชื่อ route)
                         ไม่ใช่ลิงก์ที่ AI แต่งเอง จึงไม่มีทางพาไปหน้าที่ไม่มีอยู่จริง --}}
                    <template x-if="m.actions && m.actions.length">
                        <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:2px">
                            <template x-for="(a,ai) in m.actions" :key="ai">
                                {{-- a.say = ปุ่มที่พิมพ์แทนผู้ใช้ (เช่น ให้ Eve อัปเกรดเป็นนักธุรกิจ) ไม่ได้พาออกจากหน้า --}}
                                <a :href="a.say ? '#' : a.url" :role="a.say ? 'button' : null" :aria-disabled="a.say && busy"
                                   @click="if (a.say) { $event.preventDefault(); if (!busy) { input = a.say; send(); } } else if (goZone(a, true)) { $event.preventDefault(); }"
                                   :style="a.say ? { background: '#6d4dff', color: '#fff', fontWeight: 600, opacity: busy ? .55 : 1 } : {}"
                                   style="font-size:12px;padding:5px 10px;border-radius:999px;text-decoration:none;
                                          border:1px solid rgba(122,92,255,.35);color:#6d4dff;background:rgba(122,92,255,.08);
                                          white-space:nowrap"
                                   x-text="a.label"></a>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
            {{-- คุยทั่วไป = "กำลังพิมพ์" · หาของ = แผงค้นหาพร้อมโครงการ์ดสินค้า (รู้ทันทีว่ากำลังค้นให้อยู่) --}}
            <div class="eve-typing" x-show="busy && !searching" role="status" aria-live="polite">{{ $eveName }} กำลังพิมพ์<span x-text="dots"></span></div>
            <div class="eve-search" x-show="busy && searching" role="status" aria-live="polite">
                <div class="eve-search-hd">
                    <span class="eve-search-lens" aria-hidden="true">🔎</span>
                    <span x-text="searchLabel + dots"></span>
                </div>
                <div class="eve-search-bar" aria-hidden="true"><i></i></div>
                <div class="eve-skel" aria-hidden="true">
                    <div class="eve-skel-c"></div><div class="eve-skel-c"></div><div class="eve-skel-c"></div>
                </div>
            </div>
            @if ($eveProduct)
                <x-eve.product-helper />
            @endif
            </div>
        </div>

        {{-- แถบพิมพ์: แนบรูป / ไมค์ / พิมพ์ — ตัวทำงานอยู่ที่ public/eve/eve-media.js --}}
        <div x-data="eveMedia({{ Js::from($eveMediaConfig) }})">
            <div class="eve-attach" x-show="photo" x-cloak>
                <img :src="photo ? photo.url : ''" alt="รูปที่จะส่ง">
                <span>
                    พิมพ์หรือพูดถามเรื่องรูปนี้ หรือกดส่งได้เลย
                    @if ($eveProduct)
                        <button type="button" class="eve-attach-sell" :disabled="busy || !!mic" @click="listPhoto()">ลงขายสินค้านี้</button>
                    @endif
                </span>
                <button type="button" class="eve-attach-x" @click="dropPhoto()" aria-label="เอารูปออก">✕</button>
            </div>
            <div class="eve-mic-bar" x-show="mic || micSay" x-cloak role="status" aria-live="polite">
                <span x-text="mic === 'start' ? 'กำลังเปิดไมค์ กดอนุญาตถ้ามีหน้าต่างถามนะคะ' : mic === 'listen' ? 'กำลังฟังอยู่ค่ะ พูดจบแล้วส่งให้เอง' : mic === 'text' ? 'กำลังแปลงเสียงเป็นข้อความ' : micSay"></span>
                <button type="button" @click="mic ? cancelMic() : (micSay = '')" x-text="mic ? 'ยกเลิก' : 'ปิด'"></button>
            </div>
            <div class="eve-foot">
                @if ($eveMediaConfig['photo'])
                    <input type="file" class="eve-file" accept="image/jpeg,image/png,image/webp" tabindex="-1" aria-hidden="true" @change="attach($event.target.files[0])">
                    <button type="button" class="eve-tool" :disabled="busy || !!mic" @click="pickPhoto()" title="ส่งรูป" aria-label="ส่งรูปให้ {{ $eveName }} ดู">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="m4 17 5-5 4 4 3-3 4 4"/><circle cx="15.5" cy="9" r="1.3"/></svg>
                    </button>
                @endif
                <button type="button" class="eve-tool" x-show="micReady" x-cloak :class="mic === 'listen' && 'on'" :disabled="busy || mic === 'text'" @click="toggleMic()"
                        :aria-pressed="!!mic" title="พูดกับ {{ $eveName }}" aria-label="กดไมค์แล้วพูดกับ {{ $eveName }} กดอีกครั้งเมื่อพูดจบ">
                    <svg x-show="!mic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>
                    <svg x-show="mic" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>
                </button>
                <input type="text" x-model="input" @keydown.enter="$event.isComposing || submit()" @paste="paste($event)" :disabled="busy" :readonly="!!mic" maxlength="500"
                       placeholder="พิมพ์ว่าอยากได้อะไร เช่น หูฟังบลูทูธ งบ 500..."
                       :placeholder="mic ? 'พูดได้เลยค่ะ' : photo ? 'ถามอะไรเรื่องรูปนี้ดีคะ' : productCard === 'open' ? 'บอกข้อมูลสินค้า เช่น ต้นทุน 35 กำไร 20' : 'พิมพ์ว่าอยากได้อะไร เช่น หูฟังบลูทูธ งบ 500...'">
                <button type="button" @click="submit()" :disabled="busy || !!mic || (!input.trim() && !photo)" aria-label="ส่ง">➤</button>
            </div>
        </div>
    </div>
</div>

@if ($eveFloats)
{{-- จำว่าปิดตัวลอยไว้ไหม แล้วสลับปุ่มลอย / ไอคอนบนแถบบน / แท็บชิดขอบ
     ต้องเป็นสคริปต์ในหน้าตรงนี้ (ไม่ใช่ @push) เพื่อให้รู้ผลก่อนวิดเจ็ตถูกแสดง และหลังแถบบนถูกวาดแล้ว --}}
<template id="eve-dock-ava"><x-eve.avatar :size="32" crop /></template>
<script>
window.EveDock = (function () {
    var KEY = 'eve-float-closed', root = document.documentElement, tip = null, tipTimer = null;
    var docked = read();

    // คุกกี้ใช้เฉพาะตอน localStorage เขียนไม่ได้ · ใช้ไม่ได้ทั้งคู่ = จำแค่ในหน้านี้
    function read() {
        try { var c = document.cookie.match(new RegExp('(?:^|; )' + KEY + '=([01])')); if (c) return c[1] === '1'; } catch (e) {}
        try { return localStorage.getItem(KEY) === '1'; } catch (e) { return false; }
    }
    function save(on) {
        var value = on ? '1' : '0', stored = false;
        try { localStorage.setItem(KEY, value); stored = true; } catch (e) {}
        try { document.cookie = KEY + '=' + value + ';path=/;SameSite=Lax;max-age=' + (stored ? 0 : 31536000); } catch (e) {}
    }
    function visible(el) { return el.getClientRects().length > 0; }
    function bar() { return Array.prototype.filter.call(document.querySelectorAll('[data-eve-dock]'), visible)[0] || null; }
    function apply() {
        root.classList.toggle('eve-docked', docked);
        if (docked) {
            var ava = document.getElementById('eve-dock-ava');
            document.querySelectorAll('[data-eve-dock]').forEach(function (b) { if (ava && !b.firstElementChild) b.appendChild(ava.content.cloneNode(true)); });
        }
        root.classList.toggle('eve-nobar', docked && !bar());
    }
    function hideTip() { clearTimeout(tipTimer); if (tip) tip.remove(); tip = null; }
    // บอกให้รู้ว่าน้อง Eve ย้ายไปอยู่ตรงไหน
    function point() {
        var el = bar() || document.querySelector('.eve-edge');
        if (!el || !visible(el)) return;
        el.classList.add('eve-dock-hi');
        el.focus({ preventScroll: true });
        tip = document.createElement('div');
        tip.className = 'eve-dock-tip';
        tip.setAttribute('role', 'status');
        document.body.appendChild(tip);
        tip.textContent = {{ Js::from($eveName.' ย้ายมาอยู่ตรงนี้แล้วค่ะ อยากคุยเมื่อไหร่กดได้เลย') }};
        var r = el.getBoundingClientRect(), w = tip.offsetWidth;
        tip.style.left = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, root.clientWidth - w - 8)) + 'px';
        tip.style.top = (r.bottom + 10) + 'px';
        tipTimer = setTimeout(function () { hideTip(); el.classList.remove('eve-dock-hi'); }, 4500);
    }
    function sync() { docked = read(); hideTip(); apply(); }

    apply();
    window.addEventListener('eve-open', hideTip);
    // ปิดจากแท็บอื่น / กดย้อนกลับมาหน้าที่เปิดค้างไว้ก่อนปิด
    window.addEventListener('storage', function (e) { if (e.key === KEY) sync(); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) sync(); });

    return { set: function (on) { docked = !!on; save(docked); hideTip(); apply(); if (docked) point(); } };
})();
</script>
@endif

{{-- 🎓 โหมดสอนการใช้งานแบบสปอตไลต์ (บทสอนชุดเดียวกับแอป)
     ⚠️ ต้องอยู่ "หลัง" อวาตาร์ตัวแรกของวิดเจ็ตเสมอ: x-eve.avatar ใส่ <style> แบบ @once ไว้ที่ตัวแรกที่ถูก render
     ถ้า x-eve.tour มาก่อน สไตล์อวาตาร์จะไปอยู่ใน <template> (เบราว์เซอร์ไม่ใช้) → ไอคอน Eve ใหญ่ผิดรูป ตาหาย (เจอบน prod 2026-12-20) --}}
<x-eve.tour />

@push('scripts')
<script src="{{ asset('eve/eve-media.js') }}?v={{ @filemtime(public_path('eve/eve-media.js')) ?: 1 }}"></script>
<script>
function eveWidget() {
    // ── บัฟเฟอร์วิเคราะห์เสียงของระบบรูปปาก ──
    // ⚠️ ต้องอยู่นอกอ็อบเจกต์ที่คืนให้ Alpine
    //    ของใน state ถูกห่อด้วย reactive proxy — ถ้าเอา Uint8Array ไปไว้ในนั้นแล้วเขียนทับทุกเฟรม
    //    Alpine จะไล่ตรวจ dependency 60 ครั้ง/วินาที = หน่วงทั้งหน้า
    //    ค่าพวกนี้ไม่ต้อง reactive อยู่แล้ว (ไม่มีอะไรใน DOM ผูกกับมัน)
    let _wave = null, _freq = null, _rmsAvg = 0, _cenAvg = 0;
    // นับเฟรมที่คลื่นเสียงนิ่งติดกัน — ใช้แยก "ช่องว่างระหว่างคำ" ออกจาก "ไม่มีเสียงเลย"
    let _silentFrames = 0;

    return {
        open: false,
        input: '',
        messages: [],
        photo: null,            // รูปที่แนบรอส่ง {blob,url} (แถบพิมพ์: public/eve/eve-media.js)
        mic: '',                // สถานะไมค์ — กำลังฟังอยู่ น้อง Eve ต้องไม่พูดทับ
        productCard: '',        // การ์ดลงสินค้า (x-eve.product-helper): open = ข้อความที่พิมพ์คือข้อมูลสินค้า · done = ลงเสร็จแล้ว
        busy: false,
        searching: false,       // กำลังค้นหาสินค้าอยู่ (โชว์แผงค้นหาแทน "กำลังพิมพ์")
        searchLabel: '',        // ข้อความสถานะที่ไล่เปลี่ยนระหว่างค้น
        _searchTimer: null,
        speaking: false,
        emotion: 'idle',
        HAPPY_MS: 2600,      // เท่ากับ HAPPY_MS ใน EveAvatar.tsx ของแอป
        _happyTimer: null,
        // 👄 รูปปากปัจจุบัน (viseme) — ผูกเป็นคลาส eve-v-<viseme> บนอวาตาร์
        //    rest = แง้มพัก · mbp = ปิด · aa = อ้ากว้าง · ee = กว้างแบน · oo = กลมเล็ก · eh = อ้ากลาง · fv = ฟันแตะริมฝีปาก
        viseme: 'rest',
        ttsEnabled: true,
        dots: '',
        _dotTimer: null,
        _audio: null,
        _ac: null,              // AudioContext (สร้างครั้งเดียว ใช้ซ้ำทุกท่อน)
        _analyser: null,        // AnalyserNode อ่านคลื่นเสียงจริงของ Eve
        _srcMap: null,          // WeakMap<HTMLAudioElement, MediaElementSourceNode> — ต่อซ้ำองค์ประกอบเดิมไม่ได้
        _visTimer: null,        // rAF/interval ที่กำลังขับรูปปากอยู่
        _visHold: 0,            // เวลาที่ยังต้องค้างรูปปากปัจจุบัน (กันสั่นถี่จนดูไม่เป็นคำ)
        _ttsQueue: [],          // ข้อความที่รอพูด (ท่อนละ ≤170 ตัว)
        _preload: null,         // {text, audio} ท่อนถัดไปที่โหลดรออยู่
        _speakSeq: 0,
        // 🔊 พร็อกซีเสียงฝั่งเรา — ห้ามยิง translate.google.com ตรงๆ (Referer เว็บเรา = Google ตอบ 404)
        TTS_ENDPOINT: {{ Js::from(route('eve.tts')) }},
        floats: [],          // อีโมจิที่กำลังลอยอยู่ {id,char,type,x}
        _fid: 0,             // running id กัน key ซ้ำใน x-for
        _ambient: null,      // timer เด้งอีโมจิเบาๆ ตอนว่าง
        csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
        // ชื่อ route ของหน้าปัจจุบัน — ส่งให้ Eve รู้ว่าลูกค้ายืนอยู่หน้าไหน
        // ใช้ Js::from ตามกฎโปรเจกต์ (เลี่ยง @directive ที่มีวงเล็บซ้อน)
        pageRoute: {{ Js::from(Route::currentRouteName()) }},

        // 🧠 สมาชิกที่ล็อกอิน = Eve จำบทสนทนาได้ 7 วัน (เก็บฝั่งเซิร์ฟเวอร์)
        //    ผู้ที่ไม่ได้ล็อกอิน = ไม่มีความจำเลย ทั้งสองค่านี้จึงว่าง
        isMember: {{ Js::from(auth()->check()) }},
        MEMORY_ENDPOINT: {{ Js::from(auth()->check() ? route('eve.memory') : '') }},
        _memoryLoaded: false,

        // ชุดอีโมจิตามอารมณ์ — สุ่มหยิบมาลอย
        EMOJI: {
            happy:    ['😊','✨','💜','🥰','🎀','💖'],
            thinking: ['🤔','💭','❓'],
            talking:  ['💬','🎵','🌸'],
            idle:     ['✨','🌸','💜','🌟'],
            found:    ['🛍️','🎉','✨','👍'],
        },

        // ปล่อยอีโมจิ 1 ตัวให้ลอยขึ้น (type: emoji | bub บัลลูนความคิด | idea หลอดไฟ)
        pop(char, type = 'emoji') {
            if (!char || !this.open) return;                 // ไม่ปล่อยถ้าปิดแผง (กัน fetch ค้าง resolve ทีหลังแล้วอีโมจิค้าง)
            const id = ++this._fid;
            const x = 16 + Math.floor(Math.random() * 44);   // 16–60% เหนือหัว Eve (เผื่อบัลลูนกว้าง ไม่ให้โดนคอลัมน์ตัดขอบ)
            this.floats.push({ id, char, type, x });
            if (this.floats.length > 8) this.floats.splice(0, this.floats.length - 8); // กันค้างเยอะ
            setTimeout(() => { this.floats = this.floats.filter(f => f.id !== id); }, type === 'idea' ? 2300 : 2400);
        },

        // ปล่อยอีโมจิตามหมวดอารมณ์ (thinking = บัลลูนความคิด)
        popMood(mood) {
            const set = this.EMOJI[mood] || this.EMOJI.idle;
            this.pop(set[Math.floor(Math.random() * set.length)], mood === 'thinking' ? 'bub' : 'emoji');
        },

        // เด้งอีโมจิเบาๆ ตอนว่าง (ไม่รบกวนตอนคุย/คิด/พูด/แท็บถูกซ่อน)
        startAmbient() {
            this.stopAmbient();
            this._ambient = setInterval(() => {
                if (!this.open || this.busy || this.speaking || document.hidden) return;
                if (Math.random() < 0.5) this.popMood('idle');
            }, 5200);
        },
        stopAmbient() { clearInterval(this._ambient); this._ambient = null; },

        /**
         * 🧠 ดึงความจำของสมาชิกกลับมาแสดงในกล่องแชท
         *
         * ทำไมต้องแสดง: เซิร์ฟเวอร์ส่งประวัติเก่าเข้า prompt อยู่แล้ว ถ้าหน้าจอว่างเปล่า
         * Eve จะพูดว่า "เรื่องหูฟังที่คุยกันไว้..." ลอยมาบนแผงเปล่า = อ่านเหมือนระบบพัง
         *
         * @returns {Promise<boolean>} true = มีความจำเก่าและเติมลงจอแล้ว
         */
        async restoreMemory() {
            if (!this.isMember || !this.MEMORY_ENDPOINT || this._memoryLoaded) return false;
            this._memoryLoaded = true;
            try {
                const res = await fetch(this.MEMORY_ENDPOINT, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return false;
                const data = await res.json();
                const turns = data?.data?.turns || [];
                if (!turns.length) return false;

                for (const t of turns) {
                    if (!t || !t.content) continue;
                    this.messages.push({ role: t.role === 'assistant' ? 'assistant' : 'user', content: t.role === 'assistant' ? this.noEmoji(t.content) : t.content });
                }

                return true;
            } catch (e) {
                return false;   // ดึงไม่ได้ = เริ่มคุยใหม่ตามปกติ ห้ามทำให้เปิดแชทไม่ได้
            }
        },

        // 🧹 ล้างความจำด้วยตัวเอง (ทางลบข้อมูลตาม PDPA สำหรับสมาชิกที่ใช้แต่เว็บ)
        async forgetMemory() {
            if (!this.isMember || !this.MEMORY_ENDPOINT) return;
            if (!confirm('ล้างความจำของน้อง Eve ทั้งหมดใช่ไหมคะ? บทสนทนาที่ผ่านมาจะถูกลบถาวร')) return;
            try {
                const res = await fetch(this.MEMORY_ENDPOINT, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrf,
                        'Accept': 'application/json',
                    },
                });
                const data = await res.json().catch(() => null);

                // ⚠️ ห้ามล้างจอ/บอกว่าลบสำเร็จ ถ้าเซิร์ฟเวอร์ยังไม่ได้ลบจริง
                //    นี่คือคำยืนยันการลบข้อมูลตาม PDPA — พูดผิดไม่ได้
                //    เคสที่เจอจริง: หน้าเปิดค้างจน session หมด (419), ช่วง deploy ได้ HTML 503
                //    กลับมา (res.json() พัง → data = null) และ DB ล่ม (HTTP 200 + success:false)
                //    ทั้งสามเคส res.ok อย่างเดียวไม่พอ ต้องเช็ค success ด้วย
                if (!res.ok || data?.success !== true) {
                    const msg = res.status === 419
                        ? 'หน้านี้เปิดค้างไว้นานค่ะ รบกวนรีเฟรชหน้าแล้วลองใหม่นะคะ'
                        : (data?.message || 'ลบไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ');
                    this.messages.push({ role: 'assistant', content: msg });
                    this.scroll();
                    return;
                }

                this.stopSpeak();
                this.messages = [];
                this._memoryLoaded = false;
                this.messages.push({ role: 'assistant', content: data?.message || 'ล้างความจำเรียบร้อยแล้วค่ะ' });
                this.emotion = 'happy';
                this.scroll();
            } catch (e) {
                this.messages.push({ role: 'assistant', content: 'ลบไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ' });
            }
        },

        async toggle() {
            this.open = !this.open;
            if (this.open) {
                // สมาชิก: เอาบทสนทนาเก่ากลับขึ้นจอก่อน แล้วค่อยตัดสินใจว่าต้องทักทายไหม
                const restored = this.messages.length === 0 ? await this.restoreMemory() : false;

                // ⚠️ ระหว่างรอ /eve/memory ลูกค้าอาจกดปิดแผงไปแล้ว
                //    ถ้าไม่เช็ค จะไปทักทาย + พูดออกเสียงทั้งที่แผงปิดอยู่ (เสียงลอยมาจากไหนไม่รู้)
                if (!this.open) return;

                if (restored) this.scroll();

                if (this.messages.length === 0) {
                    // ข้อความทักทาย — แอดมินตั้งเองได้ที่หน้า "ตั้งค่าน้อง Eve" (ว่าง = ใช้มาตรฐาน)
                    const greeting = {{ Js::from($eveGreeting !== '' ? $eveGreeting : 'สวัสดีค่ะ '.$eveName.' ยินดีช่วยค่ะ บอกสินค้าที่อยากได้ ถามเรื่องการใช้งาน หรือกด สอนการใช้งานหน้านี้ ให้ Eve พาทำทีละขั้นก็ได้ค่ะ') }};
                    this.messages.push({ role: 'assistant', content: this.noEmoji(greeting) });
                    this.emotion = 'happy';
                    this.speak(this.noEmoji(greeting));
                    this.pop('👋'); setTimeout(() => this.pop('🌸'), 480);
                }
                // ⚠️ กลับมาต่อบทสนทนาเก่า = ห้ามอ่านข้อความเก่าออกเสียงซ้ำ (speak() จึงไม่ถูกเรียก)

                this.startAmbient();          // เริ่มเด้งอีโมจิเบาๆ ตอนเปิดแผง
            } else {
                this.stopSpeak();
                this.stopAmbient();
                this.floats = [];             // เคลียร์อีโมจิค้างเมื่อปิดแผง
            }
        },

        // หน้าหลังตอบเสร็จ — ท่าคิดใช้เฉพาะระหว่างรอคำตอบ ตอบแล้วต้องไม่ค้างตาเหลือบบน
        moodToEmotion(mood) {
            return ({ happy: 'happy', thinking: 'idle', surprise: 'happy', concerned: 'idle', talking: 'idle' })[mood] || 'idle';
        },

        startDots() {
            clearInterval(this._dotTimer);
            let n = 0;
            this._dotTimer = setInterval(() => { n = (n + 1) % 4; this.dots = '.'.repeat(n); }, 400);
        },
        stopDots() { clearInterval(this._dotTimer); this.dots = ''; },

        // ── สถานะ "กำลังค้นหาสินค้า" ─────────────────────────────────────────
        // ข้อความคาดเดาฝั่งไคลเอนต์เพื่อ "โชว์อนิเมชั่นให้ทันที" ระหว่างรอเซิร์ฟเวอร์
        // (ฝั่งเซิร์ฟเวอร์ตัดสินจริงอีกที — ถ้าเดาพลาดก็แค่เห็นแอนิเมชั่นค้นหา ไม่มีผลกับคำตอบ)
        looksLikeProductRequest(text) {
            const t = (text || '').trim();
            if (!t || this.productCard === 'open' || /(ลง|เพิ่ม|ขึ้น|กรอก)\s*(ขาย)?\s*(สินค้า|เมนู)|ลงขาย/.test(t)) return false;
            // ทักทาย/ขอบคุณ/ถามเรื่องระบบ = ไม่ใช่การหาของ (ตรงกับ blocklist ฝั่งเซิร์ฟเวอร์)
            if (/(สวัสดี|หวัดดี|ฮัลโหล|ขอบคุณ|ขอบใจ|บาย|เก่งมาก|น่ารัก|สมัคร|สมาชิก|เข้าสู่ระบบ|รหัสผ่าน|ค่าส่ง|กี่วัน|ติดตามพัสดุ|คือใคร|ชื่ออะไร)/.test(t)) return false;
            // ถามเรื่องบัญชี/สายงาน/เมนู/แจ้งทีมงาน — เซิร์ฟเวอร์ตอบจากข้อมูลจริง ไม่ได้ค้นสินค้า
            if (/(สายงาน|ผัง|ลูกทีม|แม่ทีม|ทีมของ|ทีมงาน|ดาวน์ไลน์|อัปไลน์|รักษายอด|นักธุ|อั[ปพ]เกรด|upgrade|mlm|คอมมิ|ค่าคอม|ค่าแนะนำ|รายได้|kyc|ยืนยันตัว|ถอน|กระเป๋าเงิน|ยอดเงิน|โอนเงิน|เติมเงิน|ไรเดอร์|วิ่งงาน|เปิดร้าน|ออเดอร์|คำสั่งซื้อ|เมนู(?!อาหาร|ข้าว|เด็ด|ร้าน)|หน้าไหน|แชทบอท|บอทแชท|ตลาดบอท|สร้างบอท|ตั้งค่าบอท|ตั๋ว|ทิกเก็ต|ticket|แจ้งปัญหา|แอดมิน|เจ้าหน้าที่|ใช้ไม่ได้|เข้าไม่ได้)/i.test(t)) return false;
            // เรื่องเขตผู้จัดการ — ดูจากแผนที่เขต ไม่ใช่คลังสินค้า
            if (/((จอง|เลือก|ดูแล|แผนที่|ผู้จัดการ|หัวหน้า|หา|ขอ)(เขต|อำเภอ|โซน)|เขต(ที่)?(ว่าง|ของ|อื่น|ไหน|ใกล้)|(ดูแล|จอง).{0,12}เขต|เขต.{0,20}(ว่าง|ดูแล))/.test(t)) return false;
            if (/(หา|อยากได้|อยากซื้อ|อยากดู|ซื้อ|ขาย|สนใจ|ต้องการ|มองหา|ตามหา|แนะนำ|ขอดู|เอา|สั่ง|ยี่ห้อ|รุ่น|ราคา|งบ|บาท)/.test(t)) return true;
            // พิมพ์ชื่อของเปล่าๆ สั้นๆ ("หูฟัง") — ไม่ใช่คำถามเชิงวิธีใช้ = ถือว่ากำลังหาของ
            // (หน้าแผนที่เขตพิมพ์สั้น ๆ มักเป็นชื่ออำเภอ)
            return this.pageRoute !== 'user.zone-map.index' && t.length <= 28 && !/[?？]/.test(t) && !/(ยังไง|อย่างไร|ทำไม|เมื่อไหร่|ที่ไหน)/.test(t);
        },

        startSearchStatus() {
            const L = [
                'กำลังค้นหาสินค้าให้อยู่ค่ะ',
                'ไล่ดูของในร้านทีละชิ้น',
                'กำลังคัดตัวที่น่าจะถูกใจ',
                'เกือบเสร็จแล้วค่ะ รออีกนิดนะคะ',
            ];
            let i = 0;
            this.searchLabel = L[0];
            clearInterval(this._searchTimer);
            this._searchTimer = setInterval(() => {
                if (i < L.length - 1) this.searchLabel = L[++i];   // ค้างที่ข้อความสุดท้าย ไม่วนซ้ำให้ดูปลอม
            }, 1800);
        },
        stopSearchStatus() { clearInterval(this._searchTimer); this._searchTimer = null; this.searching = false; this.searchLabel = ''; },

        // ⚠️ จำกล่องไว้ตั้งแต่ครั้งแรก: กดปุ่มตัวเลือกแล้วปุ่มนั้นหายจากหน้า $refs ที่ผูกกับปุ่มจะว่าง แล้วไม่เลื่อนไปที่คำตอบ
        listEl: null,
        scroll() { if (!this.listEl?.isConnected) this.listEl = this.$refs.list; this.$nextTick(() => { const l = this.listEl; if (l) l.scrollTop = l.scrollHeight; }); },

        // ── 🎓 โหมดสอนการใช้งาน (สปอตไลต์) — บทสอนเขียนไว้ล่วงหน้า ไม่เรียก AI ─────────
        //    ตัวขับอยู่ที่ public/eve/eve-tour.js (window.EveTour) ข้อมูลจาก x-eve.tour
        init() {
            this.$watch('speaking', () => this.syncTourSpeaking());
            // หน้าดีใจ (ตาปิดโค้ง ปากอ้า) เป็นท่าชั่วครู่ — ครบ HAPPY_MS แล้วกลับหน้าปกติเอง ไม่ค้าง
            this.$watch('emotion', (now) => {
                clearTimeout(this._happyTimer);
                if (now === 'happy') this._happyTimer = setTimeout(() => { if (this.emotion === 'happy') this.emotion = 'idle'; }, this.HAPPY_MS);
            });
            // อ่านคำอธิบายแต่ละขั้นออกเสียงด้วย (ถ้าเปิดเสียงไว้) — ใช้พร็อกซี TTS ฟรีตัวเดิม ไม่ใช่ AI
            window.addEventListener('eve-tour:step', (e) => {
                const d = e.detail || {};
                if (d.sound === false) { this.stopSpeak(); return; }
                if (d.title || d.body) this.speak(((d.title || '') + '\n' + (d.body || '')).trim());
            });
            // คำเตือนตอนไม่ทำตาม: ห้ามพูดทับคำอธิบายที่ยังอ่านไม่จบ (เจ้าของสั่ง: เสียงต้องไม่ขาดหาย)
            window.addEventListener('eve-tour:idle', (e) => { if (e.detail && e.detail.message && e.detail.sound !== false && !this.speaking) this.speak(e.detail.message); });
            window.addEventListener('eve-tour:sound', (e) => { if (!(e.detail && e.detail.on)) this.stopSpeak(); });
            window.addEventListener('eve-tour:end', (e) => {
                this.stopSpeak();
                const d = e.detail || {};
                const t = (window.EveTour?.index() || []).find(x => x.id === d.tour);
                this.messages.push({
                    role: 'assistant',
                    content: d.finished
                        ? 'สอนเรื่อง ' + (t ? t.title : 'นี้') + ' ครบแล้วค่ะ ถ้าอยากทบทวนหรือให้สอนเรื่องอื่น กดปุ่ม สอนการใช้งานหน้านี้ ได้ตลอด'
                        : 'ออกจากโหมดสอนแล้วค่ะ อยากให้สอนต่อเมื่อไหร่ กดปุ่ม สอนการใช้งานหน้านี้ ได้เลย',
                });
                this.scroll();
            });
        },

        // เจ้าของสั่ง (2026-12-20): ข้อความของน้อง Eve ห้ามมีอีโมจิ — กันไว้อีกชั้นเผื่อ AI/ค่าที่แอดมินตั้งเผลอใส่มา
        noEmoji(t) {
            return String(t || '')
                .replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{2B00}-\u{2BFF}\u{FE0F}\u{200D}\u{20E3}\u{E0020}-\u{E007F}]/gu, '')
                .replace(/[ \t]{2,}/g, ' ')
                .replace(/ +\n/g, '\n')
                .trim();
        },

        // บอกตัวขับโหมดสอนว่ากำลังพูดอยู่ไหม (ระหว่างพูดจะไม่เตือนทับ)
        syncTourSpeaking() { if (window.EveTour) window.EveTour.speaking = !!this.speaking; },

        pageTourCount() { return (window.__EVE_TOURS__?.topics || []).length; },

        /**
         * น้อง Eve ถามว่า "อยากให้สอนเรื่องไหน" แล้วโชว์รายการให้เลือก
         * - มีบทสอนของหน้านี้ → ปุ่มเริ่มสอนทันที
         * - ไม่มี → บอกตรงๆ ว่าหน้านี้ยังสอนไม่ได้ + ลิงก์ไปเรื่องที่สอนได้ในหน้าอื่น
         */
        async openTourMenu(fromFab = false) {
            if (fromFab && !this.open) await this.toggle();
            const topics = window.__EVE_TOURS__?.topics || [];
            const index = window.__EVE_TOURS__?.index || [];
            const groups = {};
            for (const t of index) {
                if (t.here || !t.url) continue;
                (groups[t.group_label] = groups[t.group_label] || []).push(t);
            }
            const others = Object.keys(groups).map(label => ({ label, items: groups[label] }));
            const content = topics.length
                ? 'อยากให้น้อง Eve สอนเรื่องไหนคะ เลือกได้เลย แล้ว Eve จะพาทำทีละขั้นบนหน้านี้'
                : 'ตอนนี้หน้านี้ น้อง Eve ยังสอนไม่ได้ค่ะ' + (others.length ? ' แต่สอนเรื่องเหล่านี้ได้ กดเรื่องที่ต้องการ Eve จะพาไปหน้านั้นแล้วเริ่มสอนให้' : '');
            this.stopSpeak();
            this.messages.push({ role: 'assistant', content, tours: topics.map(t => ({ id: t.id, title: t.title, summary: t.summary })), others: topics.length ? [] : others });
            this.emotion = 'happy';
            this.scroll();
            this.speak(content);
        },

        startTour(id) {
            if (!window.EveTour) return;
            this.stopSpeak();
            this.open = false;
            this.stopAmbient();
            this.floats = [];
            if (!window.EveTour.start(id)) {
                this.open = true;
                this.messages.push({ role: 'assistant', content: 'ขออภัยค่ะ บทสอนเรื่องนี้เปิดไม่ได้ตอนนี้ ลองรีเฟรชหน้าแล้วกดใหม่อีกครั้งนะคะ' });
                this.scroll();
            }
        },

        // ขอให้สอน "หน้านี้" ("สอนหน่อย" "หน้านี้ใช้ยังไง" "กดตรงไหน") → เปิดเมนูสอนเลย ไม่ต้องยิง AI
        // ⚠️ ต้องเป็นคำขอลอยๆ เท่านั้น: "สอนถอนเงินหน่อย" บอกเรื่องมาแล้ว ให้เซิร์ฟเวอร์ตอบเรื่องถอนเงิน
        //    ไม่งั้นจะได้เมนูสอนของหน้าที่บังเอิญยืนอยู่ ซึ่งเป็นคนละเรื่องกับที่ถาม
        looksLikeTourRequest(text) {
            const t = (text || '').toLowerCase()
                .replace(/(ค่ะ|คะ|ครับ|คับ|จ้า|จ้ะ|นะ|หน่อย|ที|ด้วย|น้องอีฟ|น้อง ?eve|อีฟ|eve|ช่วย|รบกวน|ขอ|อยากให้|[\s!?.,~])/g, '');
            return /^(หน้านี้|ตรงนี้|อันนี้|เว็บ(นี้)?|ระบบ(นี้)?|ต้อง)*(สอน|สอนใช้|สอนใช้งาน|สอนการใช้งาน|สอนวิธีใช้|วิธีใช้|วิธีใช้งาน|ใช้งานยังไง|ใช้งานอย่างไร|ใช้ยังไง|ใช้อย่างไร|ใช้ไม่เป็น|แนะนำการใช้งาน|ทำอะไร|ทำอะไรได้|ทำอะไรได้บ้าง|คืออะไร|กดตรงไหน)(หน้านี้|ตรงนี้|เว็บนี้|ระบบนี้)*$/.test(t);
        },

        // กดตัวเลือกที่ Eve ถามกลับ = พิมพ์ข้อความนั้นส่งเอง
        choose(text) {
            if (this.busy || !text) return;
            this.input = text;
            this.send();
        },

        /**
         * พาแผนที่เขตที่เปิดอยู่บินไปที่เขต/จังหวัด · คืน false = ไม่ได้อยู่หน้าแผนที่ ให้เปิดลิงก์ตามปกติ
         * จอเล็กแชทบังแผนที่ทั้งจอ → กดปุ่มแล้วพับแชทให้เห็นปุ่มจอง
         */
        goZone(a, pressed = false) {
            if (!a.zone && !a.province) return false;
            const detail = { zone: a.zone || '', province: a.province || '', eve: true, handled: false };
            window.dispatchEvent(new CustomEvent('zone-map:go', { detail }));
            if (detail.handled && pressed && window.innerWidth < 1024) this.open = false;
            return detail.handled;
        },

        // หาต่อที่ร้านพันธมิตร: ถามผลทุก 3 วินาที การ์ดขึ้นในข้อความเดิมทันทีที่เจอ ลูกค้าคุยเรื่องอื่นต่อได้ระหว่างรอ
        async waitSourcing(m) {
            const id = m.search.sourcing, until = Date.now() + 100000;
            let state = 'searching';
            while (state === 'searching' && Date.now() < until) {
                await new Promise(r => setTimeout(r, 3000));
                try {
                    const res = await fetch('{{ url('/eve/sourcing') }}/' + encodeURIComponent(id), { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) continue;
                    const d = (await res.json()).data;
                    state = d.state;
                    if (d.products.length > (m.products || []).length) { m.products = d.products; m.search.count = d.products.length; this.scroll(); }
                } catch (e) { /* เน็ตสะดุด ถามใหม่รอบหน้า */ }
            }
            m.search.sourcing = null;
            const found = (m.products || []).length;
            this.messages.push({ role: 'assistant', content: found
                ? 'หามาให้แล้วค่ะ ' + found + ' รายการ เพิ่มเข้าร้านทางการของ Thaiprompt แล้ว กด "ดูสินค้า" เพื่อสั่งซื้อได้เลยค่ะ'
                : 'หาจากร้านพันธมิตรแล้วยังไม่เจอที่เหมาะค่ะ Eve จดไว้ให้ทีมงานแล้ว ลองบอกยี่ห้อหรือรุ่นเพิ่มได้นะคะ' });
            this.pop(found ? '💡' : '🙏', found ? 'idea' : undefined);
            this.scroll();
        },

        async send() {
            const text = this.input.trim(), photo = this.photo;
            if ((!text && !photo) || this.busy || this.mic) return;
            this.input = ''; this.photo = null;
            this.stopSpeak();
            this.messages.push({ role: 'user', content: text || 'ช่วยดูรูปนี้ให้หน่อย', image: photo ? photo.url : null });
            // ส่งรูปไม่ถึง → คืนรูปกับข้อความให้กดส่งใหม่ได้เลย ไม่ต้องเลือกรูปซ้ำ
            const giveBack = () => { if (photo && !this.photo && !this.input) { this.photo = { blob: photo.blob, url: URL.createObjectURL(photo.blob) }; this.input = text; } };

            // 🎓 ขอให้สอนการใช้งาน → เมนูบทสอน (ข้อมูลเขียนไว้แล้ว ไม่เปลือง AI)
            if (!photo && this.looksLikeTourRequest(text) && window.__EVE_TOURS__) {
                this.openTourMenu();
                return;
            }
            this.busy = true; this.emotion = 'thinking'; this.startDots(); this.scroll();

            // ขอหาของ → แผงค้นหา + แว่นขยาย 🔎 / คุยทั่วไป → บัลลูนความคิด 💭
            this.searching = !photo && this.looksLikeProductRequest(text);
            if (this.searching) { this.startSearchStatus(); this.pop('🔎', 'bub'); this.scroll(); }
            else { this.popMood('thinking'); }

            // ⏱️ กันค้างไม่มีที่สิ้นสุด: AI ฝั่งเซิร์ฟเวอร์ใช้เวลาสูงสุด ~30s (15s × 2 provider)
            //    ถ้าเน็ตลูกค้าหลุดกลางทาง fetch จะไม่ reject เอง → บอทค้างที่ "กำลังค้นหา" ตลอดกาล
            const ctrl = new AbortController();
            const abortTimer = setTimeout(() => ctrl.abort(), photo ? 75000 : 40000);

            const history = this.messages.slice(-13, -1).map(m => ({ role: m.role, content: m.content }));
            let form = null;
            if (photo) {
                form = new FormData();
                form.append('photo', photo.blob, 'photo.jpg');
                form.append('message', text);
                form.append('page', this.pageRoute || '');
            }
            try {
                const res = await fetch(photo ? '{{ route('eve.photo') }}' : '{{ route('eve.chat') }}', {
                    method: 'POST',
                    signal: ctrl.signal,
                    headers: {
                        ...(form ? {} : { 'Content-Type': 'application/json' }),   // รูป: ให้เบราว์เซอร์ใส่ boundary เอง
                        'Accept': 'application/json',
                        // อ่าน token ใหม่ทุกครั้ง — หน้าที่เปิดค้างนานแล้ว session ถูก regenerate
                        // จะทำให้ token ที่แคชไว้ตอน init หมดอายุ แล้ว 419 ทุกครั้ง
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || this.csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    // page = ชื่อ route ปัจจุบัน → Eve รู้ว่าลูกค้ายืนอยู่หน้าไหน (เซิร์ฟเวอร์ตรวจ whitelist อีกชั้น)
                    body: form || JSON.stringify({ message: text, history, page: this.pageRoute, product_card: this.productCard === 'open' })
                });

                // ⚠️ ต้องเช็ค res.ok ก่อน — ไม่งั้น 429 จะเอาข้อความ "Too Many Attempts."
                //    มาแสดงเป็นคำพูดของ Eve แล้ว TTS ก็อ่านออกเสียงเป็นภาษาไทยด้วย
                if (!res.ok) {
                    const msg = res.status === 429 ? 'ช่วงนี้มีคนคุยเยอะค่ะ รอสักครู่แล้วลองใหม่นะคะ'
                              : res.status === 419 ? 'เซสชันหมดอายุค่ะ รบกวนรีเฟรชหน้าแล้วคุยต่อนะคะ'
                              : photo && (res.status === 413 || res.status === 422) ? 'รูปนี้ส่งไม่ได้ค่ะ ลองเลือกรูปอื่นที่เป็น JPG หรือ PNG นะคะ'
                              : res.status >= 500  ? 'ระบบขัดข้องชั่วคราวค่ะ ลองใหม่อีกครั้งนะคะ'
                              : 'ตอนนี้น้อง Eve ตอบไม่ได้ค่ะ ลองใหม่อีกครั้งนะคะ';
                    this.messages.push({ role: 'assistant', content: msg });
                    this.emotion = 'idle'; this.pop('🙏'); this.scroll();
                    if (![413, 422].includes(res.status)) giveBack();
                    return;
                }

                const data = await res.json();
                const reply = this.noEmoji(data?.data?.reply || data?.message || '') || 'ขออภัยค่ะ ตอนนี้น้อง Eve ตอบไม่ได้ ลองใหม่อีกครั้งนะคะ';
                const prods = data?.data?.products || [];
                const acts  = data?.data?.actions || [];
                // meta การค้น (คำค้นที่ใช้จริง/งบ/จำนวนที่เจอ) — null เมื่อรอบนี้ไม่ได้ค้น
                const srch  = data?.data?.search || null;
                // tours = บทสอนของหน้านี้ที่เซิร์ฟเวอร์แนบมาเมื่อถามวิธีใช้ (กดแล้วเริ่มสปอตไลต์)
                const tours = data?.data?.tours || [];
                // choices = ตัวเลือกให้กดเมื่อ Eve ต้องถามกลับก่อนว่าหมายถึงเรื่องไหน
                const choices = data?.data?.choices || [];
                this.messages.push({ role: 'assistant', content: reply, products: prods, actions: acts, search: srch, tours, choices });
                if (srch?.sourcing) this.waitSourcing(this.messages[this.messages.length - 1]);
                this.emotion = this.moodToEmotion(data?.data?.mood);
                if (data?.data?.product_draft) window.dispatchEvent(new CustomEvent('eve-product:draft', { detail: data.data.product_draft }));
                // Eve อัปเกรดเป็นนักธุรกิจให้แล้ว → การ์ดอัปเกรดบนแดชบอร์ดหายทันที ไม่ต้องรีเฟรช
                if (data?.data?.upgraded) {
                    window.dispatchEvent(new CustomEvent('member-upgraded'));
                    this.messages.forEach(m => { if (m.actions) m.actions = m.actions.filter(a => !a.say); });
                }
                // Eve เลือกเขตให้แล้ว และหน้าแผนที่เปิดอยู่ → แผนที่บินไปรอเลย
                if (data?.data?.zone) this.goZone({ zone: data.data.zone });
                this.scroll();
                this.speak(reply);
                // เจอสินค้า → ปิ๊งไอเดีย 💡 + ดีใจ / ไม่งั้นเด้งอีโมจิตามอารมณ์ที่ตอบ
                if (prods.length) { this.pop('💡', 'idea'); setTimeout(() => this.popMood('found'), 440); }
                else { this.popMood(({ happy: 'happy', surprise: 'found', talking: 'talking' })[data?.data?.mood] || 'happy'); }
            } catch (e) {
                // หมดเวลา (abort) ต้องบอกให้ชัดว่า "ค้นไม่สำเร็จ" ไม่ใช่ปล่อยให้รอต่อแบบไม่รู้อะไร
                const timedOut = e && e.name === 'AbortError';
                giveBack();
                this.messages.push({
                    role: 'assistant',
                    content: photo ? 'ส่งรูปไม่สำเร็จค่ะ รูปยังอยู่ที่ช่องพิมพ์ ตรวจอินเทอร์เน็ตแล้วกดส่งอีกครั้งนะคะ' : timedOut
                        ? 'ขออภัยค่ะ รอบนี้ค้นนานผิดปกติจนต้องหยุดก่อน รบกวนพิมพ์คำค้นอีกครั้งนะคะ เดี๋ยว Eve ลองใหม่ให้ค่ะ'
                        : 'ขออภัยค่ะ การเชื่อมต่อมีปัญหา ลองใหม่อีกครั้งนะคะ',
                });
                this.emotion = 'idle';
                this.pop('🙏');
            } finally {
                clearTimeout(abortTimer);
                this.busy = false; this.stopDots(); this.stopSearchStatus(); this.scroll();
            }
        },

        // ── Google Translate TTS (ฟรี ไทย) — chunk + คิวเล่นต่อเนื่อง ผ่านพร็อกซีของเรา ──
        //    ⚠️ ห้ามยิง translate.google.com ตรงจากเบราว์เซอร์: Audio() ไม่รองรับ referrerPolicy
        //    เบราว์เซอร์แนบ Referer เว็บเราไปด้วยเสมอ → Google ตอบ 404 → เงียบสนิท (บั๊กเดิม)
        chunkForTts(text) {
            const clean = (text || '').replace(/\[[^\]]*\]/g, '').replace(/[*_#`>]/g, '').trim();
            if (!clean) return [];
            const out = []; let buf = '';
            // แยกประโยคหลังคำลงท้าย (ค่ะ/คะ/ครับ) หรือเครื่องหมาย — ใช้ alternation ไม่ใช่ char-class (กันตัดกลางคำ) + คงเว้นวรรค
            // ⚠️ lookbehind ใช้ไม่ได้บน Safari เก่า (< 16.4) และถ้าเขียนเป็น "regex literal" เบราว์เซอร์จะ
            //    SyntaxError ตั้งแต่ตอน parse สคริปต์ = วิดเจ็ตทั้งตัวตายเงียบ (try/catch ไม่ทัน)
            //    จึงต้องสร้างด้วย new RegExp เพื่อให้ error เกิดตอนรัน แล้วถอยไปใช้ตัวแบ่งธรรมดาแทนได้
            let parts;
            try {
                parts = clean.split(new RegExp('(?<=(?:ค่ะ|คะ|ครับ|[.!?\\n]))'));
            } catch (e) {
                parts = clean.split(/([.!?\n])/).filter(Boolean);
            }
            for (const p of parts) {
                if ((buf + p).length > 170) { if (buf.trim()) out.push(buf.trim()); buf = p; }
                else buf += p;
            }
            if (buf.trim()) out.push(buf.trim());

            // ประโยคยาวที่ไม่มีจุดตัดเลย (เช่น สเปกสินค้ายาวๆ) จะโตเกินเพดานของ endpoint (300 ตัว)
            // แล้วโดนตีกลับ 422 → ต้องหั่นดิบๆ ให้อยู่ในพิสัยก่อนส่ง
            const capped = [];
            for (const c of out.filter(Boolean)) {
                if (c.length <= 170) { capped.push(c); continue; }
                // ตัดที่ช่องว่างใกล้ 170 ที่สุด (ภาษาไทยเว้นวรรคระหว่างวลี) — ตัดดิบกลางคำทำให้เสียงขาดเป็นท่อนๆ
                let rest = c;
                while (rest.length > 170) {
                    let cut = rest.lastIndexOf(' ', 170);
                    if (cut < 60) cut = 170;
                    capped.push(rest.slice(0, cut).trim());
                    rest = rest.slice(cut).trim();
                }
                if (rest) capped.push(rest);
            }
            return capped.filter(c => c.trim());
        },

        speak(text) {
            if (!this.ttsEnabled || this.mic) return;
            this.stopSpeak();
            const chunks = this.chunkForTts(text);
            if (!chunks.length) return;
            const seq = this._speakSeq; // stopSpeak() เพิ่ง ++ ให้แล้ว = เซสชันพูดปัจจุบัน
            this._ttsQueue = chunks.slice();
            this.speaking = true;
            this.emotion = 'talking';
            this._playNext(seq, () => { if (seq !== this._speakSeq) return; this.speaking = false; this.emotion = 'idle'; });   // พูดจบ = กลับหน้าปกติเสมอ
        },

        _ttsUrl(text) { return this.TTS_ENDPOINT + '?q=' + encodeURIComponent(text); },

        // ── 👄 ระบบรูปปาก (viseme) ────────────────────────────────────────────
        //  เป้าหมาย: ปากต้องเปลี่ยน "รูป" หลายแบบตามเสียงที่พูดจริง ไม่ใช่อ้า-หุบซ้ำท่าเดียว
        //  ตัวขับหลัก = Web Audio AnalyserNode อ่านคลื่นเสียงจาก <audio> ของ Eve
        //  ทำได้เพราะ /eve/tts เป็นพร็อกซีฝั่งเราเอง (same-origin) — ถ้ายิง Google ตรงจะโดน CORS ปิดตาย
        //  ตัวสำรอง = สุ่มสลับรูปตามจังหวะ ใช้เมื่อไม่มี Web Audio หรือ AudioContext ยังถูกบล็อก
        VISEMES: ['rest', 'mbp', 'aa', 'ee', 'oo', 'eh', 'fv'],

        // ผู้ใช้ตั้งค่า "ลดการเคลื่อนไหว" ไว้หรือไม่
        _reducedMotion() {
            try { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) { return false; }
        },

        /**
         * ต่อ <audio> เข้ากับ AnalyserNode
         *
         * ⚠️ กับดักใหญ่: พอเรียก createMediaElementSource() แล้ว เสียงของ element นั้น
         *    จะวิ่งผ่านกราฟเท่านั้น ถ้า AudioContext ยังถูกเบราว์เซอร์ระงับ (ยังไม่มี user gesture)
         *    = Eve เงียบสนิททั้งที่ไฟล์เล่นอยู่ จึงต้องต่อ "เฉพาะตอน state === running" เท่านั้น
         *    ถ้าไม่ running ให้ถอยไปใช้ตัวสำรอง — ยอมให้ปากไม่ตรงเป๊ะ ดีกว่าเสียงหาย
         *
         * @returns {boolean} true = ต่อสำเร็จ ใช้ analyser ได้
         */
        _attachAnalyser(a) {
            if (!a) return false;
            try {
                const AC = window.AudioContext || window.webkitAudioContext;
                if (!AC) return false;
                if (!this._ac) { this._ac = new AC(); this._srcMap = new WeakMap(); }
                if (this._ac.state === 'suspended') { try { this._ac.resume(); } catch (e) {} }
                if (this._ac.state !== 'running') return false;   // ยังถูกบล็อกอยู่ — อย่าต่อ เดี๋ยวเสียงหาย

                if (!this._analyser) {
                    this._analyser = this._ac.createAnalyser();
                    this._analyser.fftSize = 1024;
                    this._analyser.smoothingTimeConstant = 0.55;
                    this._analyser.connect(this._ac.destination);
                }
                // 1 element ต่อได้ครั้งเดียวตลอดอายุ — เรียกซ้ำจะโยน InvalidStateError
                let src = this._srcMap.get(a);
                if (!src) { src = this._ac.createMediaElementSource(a); this._srcMap.set(a, src); src.connect(this._analyser); }

                return true;
            } catch (e) {
                return false;   // เบราว์เซอร์ไม่รองรับ / ต่อซ้ำ / ถูกบล็อก → ใช้ตัวสำรอง
            }
        },

        /**
         * เลือกรูปปากจากคลื่นเสียงจริง
         *
         * ใช้ 2 ค่า:
         *   level    = ความดัง (RMS) → ปากอ้ามาก/น้อย
         *   centroid = จุดศูนย์ถ่วงความถี่ → เสียงแหลม (อี/แอ ปากกว้าง) vs ทุ้ม (อู/โอ ปากกลม)
         *
         * ⚠️ ห้ามตั้งเกณฑ์ centroid เป็นค่าคงที่ตายตัว
         *    ค่าที่อ่านได้ขึ้นกับ sample rate ของ AudioContext และ codec ของไฟล์ TTS
         *    (เสียงพูดจริงกระจุกต่ำกว่า 4kHz = centroid ปกติแค่ ~0.03–0.10 ของช่วงทั้งหมด)
         *    ถ้าตั้งเลขตายตัวไว้สูงเกิน ทุกเฟรมจะตกสาขาเดียวกันหมด → ปากเหลือ 2–3 รูป ดูเหมือนไม่ได้แก้อะไร
         *    จึงเทียบกับ "ค่าเฉลี่ยเคลื่อนที่ของตัวเอง" แทน = ปรับตัวเองได้ทุกเครื่อง/ทุกอัตราสุ่ม
         */
        _visemeFromAudio() {
            const an = this._analyser;
            if (!an) return null;

            // จองบัฟเฟอร์ครั้งเดียว — วนอ่านทุกเฟรมขณะพูด ถ้า new ใหม่ทุกรอบจะกวน GC
            if (!_wave || _wave.length !== an.fftSize) {
                _wave = new Uint8Array(an.fftSize);
                _freq = new Uint8Array(an.frequencyBinCount);
            }

            an.getByteTimeDomainData(_wave);
            let sum = 0;
            for (let i = 0; i < _wave.length; i++) { const v = (_wave[i] - 128) / 128; sum += v * v; }
            const rms = Math.sqrt(sum / _wave.length);

            an.getByteFrequencyData(_freq);
            let num = 0, den = 0;
            for (let i = 0; i < _freq.length; i++) { num += i * _freq[i]; den += _freq[i]; }
            const centroid = den > 0 ? (num / den) / _freq.length : 0;

            // ค่าเฉลี่ยเคลื่อนที่ (EMA) ของทั้งความดังและความแหลม — ใช้เป็นเส้นฐานที่ปรับตัวเอง
            if (rms > 0.008) {
                _rmsAvg = _rmsAvg ? (_rmsAvg * 0.94 + rms * 0.06) : rms;
                _cenAvg = _cenAvg ? (_cenAvg * 0.94 + centroid * 0.06) : centroid;
            }
            const rmsAvg = _rmsAvg || 0.05;
            const cenAvg = _cenAvg || 0.08;

            const level = rms / rmsAvg;          // 1.0 = ดังเท่าค่าเฉลี่ยของประโยคนี้
            const bright = centroid > cenAvg * 1.12;
            const dark = centroid < cenAvg * 0.88;

            // ⚠️ เงียบยาว ≠ ช่องว่างระหว่างคำ
            //    ถ้า /eve/tts ล่ม / ลูกค้าปิดเสียงระบบ / ไฟล์เล่นไม่ออก คลื่นจะนิ่งตลอด
            //    ถ้าคืน 'mbp' ไปเรื่อยๆ ปากจะค้างปิดสนิท ดูเหมือนบอทค้าง
            //    ดังนั้นเงียบเกิน ~0.4 วินาที (24 เฟรม) ให้คืน null เพื่อสลับไปใช้ตัวสำรองสุ่มรูปแทน
            if (rms < 0.012) {
                _silentFrames++;

                return _silentFrames > 24 ? null : 'mbp';
            }
            _silentFrames = 0;

            // เงียบสั้นๆ = ช่องว่างระหว่างคำจริง (ทำให้ดูเป็นคำ ไม่ใช่อ้าค้าง)
            if (level < 0.30) return 'mbp';
            if (level < 0.70) return bright ? 'fv' : (dark ? 'oo' : 'rest');
            if (level < 1.15) return bright ? 'ee' : (dark ? 'oo' : 'eh');

            return bright ? 'ee' : (dark ? 'aa' : 'aa');
        },

        // ตัวสำรอง: สุ่มรูปปากแบบถ่วงน้ำหนัก ให้ดูเป็นการพูดโดยไม่ต้องมีเสียงจริง
        _visemeRandom() {
            const pool = ['aa', 'eh', 'ee', 'oo', 'eh', 'aa', 'oo', 'ee', 'mbp', 'fv'];
            let v = pool[Math.floor(Math.random() * pool.length)];
            if (v === this.viseme) v = pool[Math.floor(Math.random() * pool.length)];  // เลี่ยงซ้ำท่าเดิมติดกัน

            return v;
        },

        // เริ่มขับรูปปาก — เรียกตอนเริ่มพูด
        _startVisemes(useAnalyser) {
            this._stopVisemes(true);

            // ลดการเคลื่อนไหว → ค้างรูปแง้มไว้เฉยๆ ไม่สลับ
            if (this._reducedMotion()) { this.viseme = 'eh'; return; }

            const tick = () => {
                if (!this.speaking) { this._stopVisemes(); return; }

                const now = (window.performance && performance.now) ? performance.now() : Date.now();
                if (now >= this._visHold) {
                    const next = (useAnalyser ? this._visemeFromAudio() : null) || this._visemeRandom();
                    if (next !== this.viseme) this.viseme = next;   // แตะ state เฉพาะตอนเปลี่ยนจริง (กัน Alpine re-render ทุกเฟรม)
                    // ค้างรูปละ 70–140ms ≈ อัตราพยางค์คนพูด — ถี่กว่านี้จะเบลอจนดูเป็นการสั่น
                    this._visHold = now + 70 + Math.random() * 70;
                }
                this._visTimer = requestAnimationFrame(tick);
            };

            this._visHold = 0;
            _silentFrames = 0;   // เริ่มท่อนใหม่ = เริ่มนับความเงียบใหม่
            this._visTimer = requestAnimationFrame(tick);
        },

        // หยุดขับรูปปาก (keepShape = true ใช้ตอนรีสตาร์ทกลางคัน ไม่ต้องรีเซ็ตรูป)
        _stopVisemes(keepShape) {
            if (this._visTimer) { try { cancelAnimationFrame(this._visTimer); } catch (e) {} this._visTimer = null; }
            if (!keepShape) this.viseme = 'rest';
        },

        _makeAudio(text) {
            const a = new Audio();
            a.preload = 'auto';
            a.src = this._ttsUrl(text);
            return a;
        },

        _playNext(seq, done) {
            if (seq !== this._speakSeq) return;        // เซสชันเก่า (ถูก stopSpeak ไปแล้ว) — ทิ้ง ไม่ให้ stomp อารมณ์ใหม่
            if (!this._ttsQueue.length) { done && done(); return; }
            const text = this._ttsQueue.shift();

            // ใช้ท่อนที่พรีโหลดไว้ตอนกำลังเล่นท่อนก่อนหน้า — ต่อประโยคได้ไม่มีช่องว่างรอโหลด
            const a = (this._preload && this._preload.text === text) ? this._preload.audio : this._makeAudio(text);
            this._preload = null;
            this._audio = a;

            // 👄 ขับรูปปากตามคลื่นเสียงของท่อนนี้ — ต่อ analyser ไม่ได้ก็ถอยไปสุ่มรูปตามจังหวะ
            this._startVisemes(this._attachAnalyser(a));

            // พรีโหลดท่อนถัดไประหว่างที่ท่อนนี้กำลังเล่น
            if (this._ttsQueue.length) {
                this._preload = { text: this._ttsQueue[0], audio: this._makeAudio(this._ttsQueue[0]) };
            }

            let settled = false;
            const advance = () => { if (settled) return; settled = true; this._playNext(seq, done); };
            // 🔇 เจ้าของสั่ง 2026-12-25: ไม่มีเสียงผู้หญิงจาก /eve/tts = เงียบทั้งคำตอบ
            //    ห้ามถอยไปใช้เสียงในเครื่อง (Web Speech) — เสียงไทยบน Windows คือ Pattara ซึ่งเป็นผู้ชาย
            const silence = () => {
                if (settled) return;
                settled = true;
                if (seq === this._speakSeq) this.stopSpeak();
            };

            a.onended = advance;
            a.onerror = silence;
            a.play().catch(err => {
                // รวมกรณีเบราว์เซอร์บล็อกเสียงอัตโนมัติ (ยังไม่มี user gesture) → หยุดเงียบๆ ไม่ไล่ยิงทั้งคิว
                silence();
            });
        },

        stopSpeak() {
            this._speakSeq++; // invalidate เซสชันพูดเก่า → callback ที่ค้างจะ bail ไม่ stomp อารมณ์
            this._stopVisemes();   // 👄 คืนปากกลับท่าพัก ไม่ให้ค้างรูปอ้ากลางคัน
            this._ttsQueue = [];
            if (this._audio) {
                try { this._audio.onended = null; this._audio.onerror = null; this._audio.pause(); } catch (e) {}
                this._audio = null;
            }
            if (this._preload) {
                try { this._preload.audio.src = ''; } catch (e) {}   // ยกเลิกท่อนที่พรีโหลดค้าง
                this._preload = null;
            }
            this.speaking = false;
            if (this.emotion === 'talking') this.emotion = 'idle';
        }
    };
}
</script>
@endpush
@endif
