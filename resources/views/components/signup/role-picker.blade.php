{{--
 | 🧭 ตัวเลือกก่อนสมัคร 2 ขั้น (2026-12-20) — ใช้ในหน้าลิงก์เชิญ (line.registration.register) และหน้า /register
 |
 | ขั้น 1  อยากใช้ Thaiprompt ทำอะไร: ผู้ใช้ทั่วไป | ร้านค้า | ไรเดอร์ (signup_intent → SignupIntent)
 | ขั้น 2  แบบสมาชิก: ผู้บริโภค | นักธุรกิจ (member_type → MlmMember::TYPES)
 |
 | ใช้แบบห่อ: ของใน slot (ฟอร์ม/ปุ่ม LINE/Google) อ่านค่าได้จาก Alpine scope เดียวกัน
 |   role, memberType          — ค่าที่เลือกอยู่ (ฟอร์มใส่เป็น hidden input)
 |   withChoice(url)           — แนบ member_type + redirect ไปขั้นต่อไป (ร้านค้า/ไรเดอร์) ให้ลิงก์ LINE/Google
 |
 | public/build ถูก commit ไว้ คลาส Tailwind ใหม่จะไม่ถูก build → สไตล์ของตัวเลือกนี้อยู่ใน <style> ด้านล่าง (คลาส sgp-*)
 | ภาพทำด้วย ChatGPT เก็บที่ public/images/signup/ — ไม่มีไฟล์ = แสดงไอคอนแทน
 --}}
@props([
    'memberType' => 'consumer',
    'intent' => 'user',
])

@php
    $memberType = in_array($memberType, \App\Models\MlmMember::TYPES, true) ? $memberType : \App\Models\MlmMember::TYPE_CONSUMER;
    $intent = \App\Support\SignupIntent::normalize($intent) ?? \App\Support\SignupIntent::USER;

    // รูปของปุ่ม — มีไฟล์จริงเท่านั้นถึงใส่ (กันรูปแตกก่อนอัปโหลดภาพ)
    $art = function (string $name): ?string {
        $rel = 'images/signup/'.$name.'.webp';

        return file_exists(public_path($rel)) ? asset($rel).'?v='.filemtime(public_path($rel)) : null;
    };

    $roles = [
        'user' => [
            'title' => 'ผู้ใช้ทั่วไป',
            'icon' => 'fa-bag-shopping',
            'desc' => 'ซื้อของ สั่งอาหาร ช้อปตลาดไทยพร้อม มีไรเดอร์ส่งถึงบ้าน แนะนำเพื่อนก็มีรายได้',
            'next' => 'สมัครเสร็จ ใช้งานได้ทันที',
            'badge' => 'คนส่วนใหญ่เลือกอันนี้',
            'img' => $art('role-user'),
        ],
        'shop' => [
            'title' => 'ร้านค้า',
            'icon' => 'fa-store',
            'desc' => 'เปิดได้ 2 แบบ: ร้านตลาดไทยพร้อม ขายอาหารและของสดใกล้บ้าน หรือร้าน e-commerce ที่มี POS และไลฟ์สด',
            'next' => 'สมัครเสร็จ กรอกข้อมูลร้าน แล้วรอแอดมินอนุมัติ',
            'badge' => null,
            'img' => $art('role-shop'),
        ],
        'rider' => [
            'title' => 'ไรเดอร์',
            'icon' => 'fa-motorcycle',
            'desc' => 'รับงานส่งของและอาหารในพื้นที่ใกล้คุณ รับงานผ่านแอป Thaiprompt',
            'next' => 'สมัครเสร็จ กรอกใบสมัคร แนบเอกสาร แล้วรอทีมงานตรวจ (อายุ 18 ปีขึ้นไป)',
            'badge' => null,
            'img' => $art('role-rider'),
        ],
    ];

    $plans = [
        'consumer' => [
            'title' => 'ผู้บริโภค',
            'icon' => 'fa-user',
            'desc' => 'ใช้งานทั่วไป สะสม PV จากการซื้อ ชวนเพื่อนแล้วรับคอมจากผังผู้บริโภค',
            'badge' => 'ไม่แน่ใจ เลือกอันนี้',
            'img' => $art('plan-consumer'),
        ],
        'business' => [
            'title' => 'นักธุรกิจ',
            'icon' => 'fa-briefcase',
            'desc' => 'ตั้งใจสร้างทีม ได้ทุกอย่างของผู้บริโภค และต่อเข้าผังผู้บริหาร รับค่าบริหารสายงานจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้ว 20 ชั้น',
            'badge' => null,
            'img' => $art('plan-business'),
        ],
    ];
@endphp

<div class="sgp" x-data="{
        role: @js($intent),
        memberType: @js($memberType),
        paths: @js(\App\Support\SignupIntent::nextStepPaths()),
        roleNames: @js(collect($roles)->map(fn ($r) => $r['title'])),
        roleNext: @js(collect($roles)->map(fn ($r) => $r['next'])),
        planNames: @js(collect($plans)->map(fn ($p) => $p['title'])),
        withChoice(url) {
            const params = new URLSearchParams();
            params.set('member_type', this.memberType);
            if (this.paths[this.role]) { params.set('redirect', this.paths[this.role]); }
            return url + (url.includes('?') ? '&' : '?') + params.toString();
        },
     }">

    {{-- ขั้น 1: อยากใช้ทำอะไร --}}
    <section class="sgp-step" aria-labelledby="sgp-role-title">
        <div class="sgp-head">
            <span class="sgp-num">1</span>
            <div>
                <h2 id="sgp-role-title" class="sgp-h">อยากใช้ Thaiprompt ทำอะไร?</h2>
                <p class="sgp-sub">แตะเลือก 1 อย่าง · ร้านค้าและไรเดอร์ก็ซื้อของได้เหมือนผู้ใช้ทั่วไป</p>
            </div>
        </div>

        <div class="sgp-roles" data-tour="signup.role" role="radiogroup" aria-labelledby="sgp-role-title">
            @foreach($roles as $key => $r)
                <button type="button" role="radio" class="sgp-role sgp-role--{{ $key }}"
                        :class="{ 'is-on': role === '{{ $key }}' }"
                        :aria-checked="(role === '{{ $key }}').toString()"
                        aria-checked="{{ $intent === $key ? 'true' : 'false' }}"
                        @click="role = '{{ $key }}'"
                        data-testid="signup-role-{{ $key }}">
                    <span class="sgp-tick" aria-hidden="true"><i class="fas fa-check"></i></span>
                    <span class="sgp-role-art">
                        @if($r['img'])
                            <img src="{{ $r['img'] }}" alt="" loading="lazy" decoding="async" width="480" height="360">
                        @else
                            <i class="fas {{ $r['icon'] }}" aria-hidden="true"></i>
                        @endif
                    </span>
                    <span class="sgp-role-body">
                        <span class="sgp-role-title">{{ $r['title'] }}</span>
                        @if($r['badge'])<span class="sgp-badge">{{ $r['badge'] }}</span>@endif
                        <span class="sgp-role-desc">{{ $r['desc'] }}</span>
                    </span>
                </button>
            @endforeach
        </div>
    </section>

    {{-- ขั้น 2: แบบสมาชิก --}}
    <section class="sgp-step" aria-labelledby="sgp-plan-title">
        <div class="sgp-head">
            <span class="sgp-num">2</span>
            <div>
                <h2 id="sgp-plan-title" class="sgp-h">เลือกแบบสมาชิก</h2>
                <p class="sgp-sub">เรื่องรายได้จากการชวนเพื่อน · ร้านค้าและไรเดอร์เลือกนักธุรกิจได้ · อัปเกรดทีหลังก็ยังอยู่ใต้คนที่ชวนคุณเหมือนเดิม</p>
            </div>
        </div>

        <div class="sgp-plans" data-tour="signup.plan" role="radiogroup" aria-labelledby="sgp-plan-title">
            @foreach($plans as $key => $p)
                <button type="button" role="radio" class="sgp-plan"
                        :class="{ 'is-on': memberType === '{{ $key }}' }"
                        :aria-checked="(memberType === '{{ $key }}').toString()"
                        aria-checked="{{ $memberType === $key ? 'true' : 'false' }}"
                        @click="memberType = '{{ $key }}'"
                        data-testid="signup-plan-{{ $key }}">
                    <span class="sgp-tick" aria-hidden="true"><i class="fas fa-check"></i></span>
                    <span class="sgp-plan-art">
                        @if($p['img'])
                            <img src="{{ $p['img'] }}" alt="" loading="lazy" decoding="async" width="160" height="160">
                        @else
                            <i class="fas {{ $p['icon'] }}" aria-hidden="true"></i>
                        @endif
                    </span>
                    <span class="sgp-plan-body">
                        <span class="sgp-role-title">{{ $p['title'] }}</span>
                        @if($p['badge'])<span class="sgp-badge">{{ $p['badge'] }}</span>@endif
                        <span class="sgp-role-desc">{{ $p['desc'] }}</span>
                    </span>
                </button>
            @endforeach
        </div>
    </section>

    {{-- สรุปสิ่งที่เลือก + ขั้นต่อไป (อ่านจบรู้เลยว่ากดแล้วเกิดอะไร) --}}
    <div class="sgp-summary" data-tour="signup.summary" aria-live="polite">
        <i class="fas fa-circle-check" aria-hidden="true"></i>
        <p>
            สมัครเป็น <strong x-text="roleNames[role]">{{ $roles[$intent]['title'] }}</strong>
            แบบ <strong x-text="planNames[memberType]">{{ $plans[$memberType]['title'] }}</strong>
            <span class="sgp-summary-next" x-text="roleNext[role]">{{ $roles[$intent]['next'] }}</span>
        </p>
    </div>

    {{ $slot }}
</div>

@once
<style>
    .sgp { --sgp-gold: #f0c96a; --sgp-gold-2: #d4a64a; --sgp-ink: #fbf6ea; --sgp-mute: #b9c2d8; display: block; }
    .sgp-step { margin-bottom: 1.1rem; }
    .sgp-head { display: flex; align-items: flex-start; gap: .7rem; margin-bottom: .7rem; text-align: left; }
    .sgp-num { flex: 0 0 auto; width: 1.9rem; height: 1.9rem; border-radius: 999px; display: grid; place-items: center;
        font-weight: 700; color: #1a1405; background: linear-gradient(180deg, #fbe3a8, var(--sgp-gold-2));
        box-shadow: 0 6px 16px -8px rgba(240, 201, 106, .9); }
    .sgp-h { margin: 0; font-size: 1.08rem; font-weight: 700; color: var(--sgp-ink); line-height: 1.35; }
    .sgp-sub { margin: .15rem 0 0; font-size: .8rem; color: var(--sgp-mute); line-height: 1.45; }

    /* ปุ่มบทบาท: มือถือเป็นแถวนอน (รูปซ้าย ข้อความขวา) · จอ ≥640px เป็น 3 การ์ดตั้ง */
    .sgp-roles { display: grid; grid-template-columns: 1fr; gap: .65rem; }
    .sgp-role, .sgp-plan { position: relative; display: flex; align-items: stretch; gap: .8rem; width: 100%; padding: .6rem;
        text-align: left; cursor: pointer; border-radius: 1.1rem; color: var(--sgp-ink);
        background: rgba(255, 255, 255, .045); border: 1.5px solid rgba(245, 210, 127, .18);
        transition: border-color .2s, background-color .2s, transform .2s, box-shadow .2s; -webkit-tap-highlight-color: transparent; }
    .sgp-role:hover, .sgp-plan:hover { border-color: rgba(245, 210, 127, .45); transform: translateY(-2px); }
    .sgp-role:focus-visible, .sgp-plan:focus-visible { outline: 3px solid rgba(240, 201, 106, .55); outline-offset: 2px; }
    .sgp-role.is-on, .sgp-plan.is-on { border-color: var(--sgp-gold); background: rgba(240, 201, 106, .11);
        box-shadow: 0 0 0 3px rgba(240, 201, 106, .16), 0 16px 34px -18px rgba(240, 201, 106, .75); }
    .sgp-role-art { flex: 0 0 6.4rem; align-self: center; aspect-ratio: 4 / 3; border-radius: .8rem; overflow: hidden; display: grid; place-items: center;
        background: linear-gradient(160deg, #fbf3df, #efe0bd); color: #8a6420; font-size: 1.9rem; }
    .sgp-role-art img, .sgp-plan-art img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .sgp-role-body, .sgp-plan-body { display: flex; flex-direction: column; justify-content: center; gap: .2rem; min-width: 0; padding-right: 1.6rem; }
    .sgp-role-title { font-size: 1.02rem; font-weight: 700; color: var(--sgp-ink); line-height: 1.3; }
    .sgp-role-desc { font-size: .8rem; color: var(--sgp-mute); line-height: 1.5; }
    .sgp-badge { align-self: flex-start; font-size: .68rem; font-weight: 600; padding: .1rem .5rem; border-radius: 999px;
        color: #1a1405; background: linear-gradient(180deg, #fbe3a8, var(--sgp-gold)); }
    .sgp-tick { position: absolute; top: .55rem; right: .55rem; width: 1.45rem; height: 1.45rem; border-radius: 999px; display: grid; place-items: center;
        font-size: .7rem; color: transparent; border: 1.5px solid rgba(245, 210, 127, .35); background: rgba(0, 0, 0, .25); transition: all .2s; z-index: 2; }
    .is-on > .sgp-tick { color: #1a1405; border-color: var(--sgp-gold); background: var(--sgp-gold); }

    @media (min-width: 640px) {
        .sgp-roles { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .sgp-role { flex-direction: column; gap: .55rem; padding: .55rem .55rem .8rem; }
        .sgp-role-art { flex: 0 0 auto; width: 100%; font-size: 2.6rem; }
        .sgp-role-body { padding: 0 .2rem; }
        .sgp-role .sgp-tick { background: rgba(10, 16, 40, .55); }
    }

    /* ปุ่มแบบสมาชิก: รูปเล็กกลมซ้าย */
    .sgp-plans { display: grid; grid-template-columns: 1fr; gap: .65rem; }
    @media (min-width: 640px) { .sgp-plans { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .sgp-plan { align-items: center; }
    .sgp-plan-art { flex: 0 0 4.2rem; width: 4.2rem; height: 4.2rem; border-radius: 999px; overflow: hidden; display: grid; place-items: center;
        background: linear-gradient(160deg, #fbf3df, #efe0bd); color: #8a6420; font-size: 1.5rem; box-shadow: 0 0 0 2px rgba(245, 210, 127, .35); }

    .sgp-summary { display: flex; gap: .6rem; align-items: flex-start; margin: 0 0 1.1rem; padding: .75rem .9rem; border-radius: .9rem;
        text-align: left; background: rgba(240, 201, 106, .08); border: 1px dashed rgba(240, 201, 106, .45); }
    .sgp-summary i { color: var(--sgp-gold); margin-top: .2rem; }
    .sgp-summary p { margin: 0; font-size: .88rem; color: var(--sgp-ink); line-height: 1.55; }
    .sgp-summary strong { color: var(--sgp-gold); }
    .sgp-summary-next { display: block; color: var(--sgp-mute); font-size: .8rem; }

    @media (prefers-reduced-motion: reduce) { .sgp-role, .sgp-plan, .sgp-tick { transition: none; } .sgp-role:hover, .sgp-plan:hover { transform: none; } }
</style>
@endonce
