{{--
  น้อง Eve — โหมดสอนการใช้งาน (สปอตไลต์ทีละขั้น)
  ฝังบทสอนของหน้านี้ + สารบัญเรื่องที่เกี่ยวข้อง แล้วโหลดตัวขับ public/eve/eve-tour.js
  (ไม่ใช้ public/js เพราะโฟลเดอร์นั้นถูก .gitignore)
  บทสอนมาจาก resources/eve-tours/*.json (ชุดเดียวกับแอป) — ไม่เรียก AI
  ใส่ไว้ในวิดเจ็ต Eve แล้ว ไม่ต้องใส่ซ้ำที่หน้าไหนอีก
--}}
@php
    request()->attributes->set('eve.on', true);   // บอก x-eve.page-widget ว่าหน้านี้มีน้อง Eve แล้ว ไม่ต้องใส่ซ้ำ
    $eveTourData = ['page' => null, 'topics' => [], 'index' => []];
    try {
        $eveTourCatalog = app(\App\Services\Eve\EveTourCatalog::class);
        $eveTourRoute = \Illuminate\Support\Facades\Route::currentRouteName();
        $eveTourData['page'] = $eveTourRoute;
        $eveTourData['topics'] = $eveTourCatalog->forRoute($eveTourRoute);
        // เริ่มสอนเองเมื่อเปิดหน้า (เช่นหน้าสมัครจากลิงก์แนะนำ) — ตัวขับไม่เริ่มซ้ำถ้าผู้ใช้เคยกดยกเลิกในรอบนี้
        $eveTourFromReferral = request()->filled('ref') || request()->filled('referral_code')
            || \App\Support\PendingReferral::get() !== null;
        foreach ($eveTourData['topics'] as $eveTourTopic) {
            $eveTourAuto = $eveTourTopic['autostart'] ?? null;
            if ($eveTourAuto === 'always' || ($eveTourAuto === 'referral' && $eveTourFromReferral)) {
                $eveTourData['autostart'] = $eveTourTopic['id'];
                break;
            }
        }
        // สารบัญเรื่องที่สอนได้ในหน้าอื่น — เฉพาะเรื่องที่คนนี้เกี่ยวข้อง (ลูกค้าไม่ต้องเห็นเมนูหลังร้าน)
        //   shop = ผู้ขาย/แอดมินเท่านั้น · กลุ่มของสมาชิก/ไรเดอร์ = คนที่ล็อกอิน · signup/order/market/site = ทุกคน
        $eveTourTier = \App\Services\Eve\EveActor::fromRequest(request())->tier;
        $eveTourGroups = ['signup', 'order', 'market', 'site'];
        if ($eveTourTier !== \App\Services\Eve\EveActor::TIER_GUEST) {
            array_push($eveTourGroups, 'member', 'wallet', 'service', 'learn', 'network', 'marketing', 'crypto', 'market-shop', 'rider');
        }
        if (in_array($eveTourTier, [\App\Services\Eve\EveActor::TIER_SELLER, \App\Services\Eve\EveActor::TIER_ADMIN], true)) {
            $eveTourGroups[] = 'shop';
        }
        foreach ($eveTourCatalog->forPlatform('web') as $eveTourItem) {
            $eveTourHere = in_array($eveTourRoute, $eveTourItem['pages'], true);
            // วิดเจ็ตโชว์เรื่องของหน้าอื่นเฉพาะตอนที่หน้านี้ไม่มีบทสอนเอง → หน้าที่มีบทสอนไม่ต้องแบกสารบัญทั้งระบบ
            if (! $eveTourHere && ($eveTourData['topics'] !== [] || ! in_array($eveTourItem['group'], $eveTourGroups, true))) {
                continue;
            }
            // ลิงก์ไปเริ่มสอนที่หน้าแรกของเรื่องนั้น (เฉพาะหน้าที่ไม่ต้องใส่พารามิเตอร์ เช่น /cart)
            $eveTourUrl = null;
            foreach ($eveTourItem['pages'] as $eveTourPage) {
                try {
                    if (\Illuminate\Support\Facades\Route::has($eveTourPage)) {
                        $eveTourUrl = route($eveTourPage, ['eve_tour' => $eveTourItem['id']]);
                        break;
                    }
                } catch (\Throwable $e) {
                    // route ที่ต้องมีพารามิเตอร์ (เช่น /orders/{id}) ไปเองไม่ได้ — ข้าม
                }
            }
            if (! $eveTourHere && $eveTourUrl === null) {
                continue;   // ไปเริ่มเองไม่ได้ (หน้าต้องมีพารามิเตอร์) — ไม่ต้องส่งมาให้หนักหน้า
            }
            $eveTourData['index'][] = [
                'id' => $eveTourItem['id'],
                'group' => $eveTourItem['group'],
                'group_label' => $eveTourItem['group_label'],
                'title' => $eveTourItem['title'],
                'url' => $eveTourUrl,
                'here' => $eveTourHere,
            ];
        }
        // 🎒 เข้าห้องเรียนครั้งแรก — มาก่อนการสอนเองแบบอื่น และไม่อยู่ในรายการให้เลือกสอนซ้ำ
        $eveTourFirst = app(\App\Services\Classroom\ClassroomFirstVisit::class)->tour(auth()->user(), $eveTourRoute);
        if ($eveTourFirst !== null) {
            $eveTourData['first'] = $eveTourFirst;
            $eveTourData['autostart'] = $eveTourFirst['id'];
        }
    } catch (\Throwable $e) {
        // บทสอนเสีย ห้ามทำให้หน้าเว็บพัง — แค่ไม่มีบทสอน
    }
@endphp
@once
<style>
.evt-root{position:fixed;inset:0;z-index:100000;pointer-events:none;font-family:inherit}
.evt-pane{position:fixed;background:rgba(10,8,24,.72);pointer-events:auto;backdrop-filter:blur(1.5px);-webkit-backdrop-filter:blur(1.5px);transition:all .22s ease}
.evt-ring{position:fixed;border-radius:12px;pointer-events:none;box-shadow:0 0 0 2px #fff,0 0 0 5px rgba(155,123,255,.95),0 0 26px 6px rgba(155,123,255,.55);transition:all .22s ease}
.evt-ring.evt-blink{animation:evt-blink 1.15s ease-in-out infinite}
@keyframes evt-blink{0%,100%{box-shadow:0 0 0 2px #fff,0 0 0 5px rgba(255,196,0,.95),0 0 30px 8px rgba(255,196,0,.6)}50%{box-shadow:0 0 0 2px rgba(255,255,255,.35),0 0 0 3px rgba(255,196,0,.25),0 0 6px 1px rgba(255,196,0,.15)}}
.evt-ring.evt-flash{animation:evt-flash .5s ease-in-out 2}
@keyframes evt-flash{50%{box-shadow:0 0 0 3px #fff,0 0 0 9px rgba(255,90,90,.9),0 0 34px 10px rgba(255,90,90,.6)}}
html.evt-locked .evt-cancel,html.evt-locked .evt-exit{display:none}
html.evt-locked .tp-pwa,html.evt-locked .nvm-tabbar{visibility:hidden!important}
.evt-arrow{position:fixed;width:58px;height:58px;pointer-events:none;color:#ffc400;filter:drop-shadow(0 4px 10px rgba(0,0,0,.55));transform:rotate(var(--r,0deg))}
.evt-arrow svg{display:block;width:100%;height:100%;fill:currentColor;stroke:#fff;stroke-width:1.4;stroke-linejoin:round;animation:evt-arrow .85s ease-in-out infinite}
@keyframes evt-arrow{0%,100%{transform:translateX(9px)}50%{transform:translateX(-5px)}}
.evt-shield{position:fixed;pointer-events:auto;cursor:not-allowed;background:transparent}
.evt-card{position:fixed;width:380px;max-width:calc(100vw - 20px);max-height:calc(100vh - 20px);overflow:auto;pointer-events:auto;background:#fffdf9;color:#2f2450;border-radius:18px;box-shadow:0 22px 60px rgba(20,10,60,.45);border:1px solid #ece2fb;padding:14px 14px 12px;transition:left .22s ease,top .22s ease}
.evt-card.evt-in{animation:evt-in .28s ease}
@keyframes evt-in{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}
.evt-card.evt-shake{animation:evt-shake .42s ease}
@keyframes evt-shake{20%{transform:translateX(-7px)}40%{transform:translateX(7px)}60%{transform:translateX(-4px)}80%{transform:translateX(4px)}}
.evt-hd{display:flex;align-items:center;gap:10px}
.evt-ava{width:46px;height:46px;flex:0 0 46px;border-radius:50%;background:linear-gradient(135deg,#efe7ff,#e2d6fb);overflow:hidden;display:flex;align-items:center;justify-content:center}
.evt-hdt{flex:1;min-width:0}
.evt-sound{border:1px solid #e2d7f7;background:#fff;color:#6d4dff;font-size:11px;font-weight:700;border-radius:999px;padding:4px 9px;cursor:pointer;font-family:inherit;white-space:nowrap}
.evt-sound[aria-pressed="false"]{color:#8a80a8}
.evt-tour{font-size:12px;font-weight:700;color:#7a5cff;line-height:1.2}
.evt-count{font-size:11px;color:#8a80a8}
.evt-bar{height:4px;border-radius:4px;background:#ece5fa;margin:10px 0 9px;overflow:hidden}
.evt-bar i{display:block;height:100%;background:linear-gradient(90deg,#7a5cff,#c9a7ff);border-radius:4px;transition:width .3s ease}
.evt-title{font-weight:800;font-size:15.5px;line-height:1.35;margin-bottom:4px}
.evt-body{font-size:13.5px;line-height:1.6;color:#4a3f6b;white-space:pre-line}
.evt-hint{display:none;margin-top:9px;font-size:12.5px;font-weight:600;color:#8a4b00;background:#fff4dc;border:1px solid #ffd98a;border-radius:10px;padding:7px 10px}
.evt-ft{display:flex;align-items:center;gap:6px;margin-top:12px}
.evt-sp{flex:1}
.evt-ft button{border:0;border-radius:10px;padding:8px 13px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit}
.evt-cancel{background:transparent;color:#8a80a8;padding-left:2px!important}
.evt-cancel:hover{color:#d13b3b}
.evt-prev{background:#f1ecff;color:#5b4a8c}
.evt-next{background:linear-gradient(135deg,#7a5cff,#9b7bff);color:#fff;box-shadow:0 6px 16px rgba(122,92,255,.35)}
.evt-next.evt-ghost{background:#f1ecff;color:#5b4a8c;box-shadow:none;font-weight:600}
.evt-next:disabled{opacity:.45;cursor:not-allowed;box-shadow:none}
.evt-exit{position:fixed;top:12px;right:12px;z-index:100001;border:1px solid rgba(255,255,255,.55);background:rgba(20,14,48,.82);color:#fff;font-size:13px;font-weight:700;border-radius:999px;padding:8px 14px;cursor:pointer;font-family:inherit;box-shadow:0 6px 18px rgba(0,0,0,.35)}
.evt-exit:hover{background:#d13b3b;border-color:#d13b3b}
html.eve-touring .eve-w{display:none!important}
@media (max-width:639px){.evt-card{border-radius:16px;padding:12px}.evt-title{font-size:15px}.evt-exit{top:8px;right:8px}}
@media (prefers-reduced-motion:reduce){.evt-arrow svg,.evt-ring.evt-blink,.evt-ring.evt-flash,.evt-card.evt-in,.evt-card.evt-shake{animation:none}.evt-pane,.evt-ring,.evt-card{transition:none}}
</style>
<template id="eve-tour-ava"><x-eve.avatar :size="46" crop /></template>
<script>window.__EVE_TOURS__ = {{ Js::from($eveTourData) }};</script>
<script src="{{ asset('eve/eve-tour.js') }}?v={{ @filemtime(public_path('eve/eve-tour.js')) ?: 1 }}" defer></script>
@endonce
