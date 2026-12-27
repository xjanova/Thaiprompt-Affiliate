{{--
 | 🏅 ตู้ของขวัญ / ของแต่ง (เว็บ ธีมโนวา) — ตู้เกียรติยศของเจ้าของบัญชี
 |
 | ข้อมูลจาก GiftController@wardrobePage → GiftCabinet::forUser():
 |   $inventory     CosmeticService::inventory() → {items[], equipped, limits{max_badges}}
 |   $collectibles  ของแต่งที่เปิดให้มอบกัน และยังไม่มีในตู้
 |   $ranks         {items: Rank[], level, current}
 |   $trophies      {items: StoreTrophy[], earned: keyBy trophy_id} หรือ null = ไม่มีร้าน
 |   $received      {totals{count,amount}, items[]} ทิป/ของขวัญล่าสุด
 |
 | ของแต่งทุกชิ้นได้จากคนอื่นมอบให้ (ซื้อให้ตัวเองไม่ได้) · หมดอายุ/ถูกเพิกถอน = สวมไม่ได้ พับเก็บไว้ท้ายรายการ
 | สวม/ถอด → POST gifts.cosmetics.equip / unequip (JSON) แล้ววาดใหม่จากข้อมูลที่เซิร์ฟเวอร์ตอบกลับ
 --}}
@extends('layouts.user-nova')

@section('title', 'ตู้ของขวัญ / ของแต่ง')

@push('styles')
    <link rel="stylesheet" href="{{ asset('theme-nova/member/gift-cabinet.css') }}?v={{ filemtime(public_path('theme-nova/member/gift-cabinet.css')) }}">
@endpush

@php
    $trophyEarned = $trophies ? $trophies['items']->filter(fn ($t) => $trophies['earned']->has($t->id))->count() : 0;
    $kindLabels = \App\Models\GiftItem::KIND_LABELS;
@endphp

@section('content')
<x-gifts.cosmetic-assets />

<div class="nvm-stack"
     x-data="giftWardrobe(@js([
         'inventory' => $inventory,
         'name' => (string) $user->name,
         'equipUrl' => route('gifts.cosmetics.equip', ['cosmetic' => '__ID__']),
         'unequipUrl' => route('gifts.cosmetics.unequip', ['cosmetic' => '__ID__']),
         'csrf' => csrf_token(),
     ]))">

{{-- ── หัวหน้า + ตัวอย่างหน้าตาที่คนอื่นเห็น ─────────────── --}}
<section class="nvm-ph" aria-labelledby="gcb-h">
    <div class="nvm-ph__in gcb-hero">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ route('user.dashboard') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>แดชบอร์ด</a>
            <div class="nvm-eyebrow nvm-latin">My cabinet</div>
            <h1 id="gcb-h">ตู้ของขวัญ / ของแต่ง</h1>
            <p class="nvm-ph__lead">รวมของแต่งที่คนอื่นมอบให้ เหรียญระดับ และโทรฟีของคุณไว้ในที่เดียว</p>
            <div class="nvm-pills">
                <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-gift"/></svg>ของแต่ง <span class="nvm-num" x-text="usable.length">{{ collect($inventory['items'])->where('usable', true)->count() }}</span> ชิ้น</span>
                @if($ranks['current'])
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg>ระดับ{{ $ranks['current']->name_th ?: $ranks['current']->name }}</span>
                @endif
                @if($trophies)
                    <span class="nvm-pill nvm-pill--glass"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg>โทรฟีร้าน <span class="nvm-num">{{ $trophyEarned }}/{{ $trophies['items']->count() }}</span></span>
                @endif
            </div>
        </div>

        <div class="gcb-me" data-tour="member.wardrobe.preview">
            <small>คนอื่นจะเห็นคุณแบบนี้</small>
            <x-gifts.alpine-frame cosmetics="equipped" class="gcb-me__frame">
                <span class="gcb-me__av">
                    {{ mb_substr((string) $user->name, 0, 1) }}
                    <img src="{{ $user->profile_picture_url }}" alt="" onerror="this.remove()">
                </span>
            </x-gifts.alpine-frame>
            <div class="gcb-me__name"><x-gifts.alpine-name name="name" cosmetics="equipped" /></div>
            @if($ranks['current'])
                <span class="gcb-me__rank"><x-nova.rank-badge :rank="$ranks['current']" size="sm" />{{ $ranks['current']->name_th ?: $ranks['current']->name }}</span>
            @endif
        </div>
    </div>
</section>

{{-- ── ของแต่งของฉัน ─────────────────────────────────────── --}}
<section class="nvm-card nvm-box" aria-labelledby="gcb-own-h" id="gcb-own">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">My items</small><h2 id="gcb-own-h">ของแต่งของฉัน</h2></div>
    </div>

    {{-- ช่องสวม: กดเพื่อดูเฉพาะชนิดนั้น --}}
    <div class="gcb-slots" role="group" aria-label="เลือกดูตามชนิด">
        <template x-for="group in groups" :key="group.kind">
            <button type="button" class="gcb-slot" :class="{ 'is-on': filter === group.kind, 'is-worn': wornOf(group.kind).length }"
                    :aria-pressed="filter === group.kind" @click="filter = filter === group.kind ? '' : group.kind">
                <span class="gcb-slot__t"><b x-text="group.label"></b><small x-text="slotText(group.kind)"></small></span>
                <span class="nvm-chip nvm-num" x-text="wornOf(group.kind).length + '/' + slotsOf(group.kind)"></span>
            </button>
        </template>
    </div>

    <div class="nvm-empty" data-tour="member.wardrobe.empty" x-show="items.length === 0" @if($inventory['items']) x-cloak @endif>
        <img src="{{ asset('images/nova/deco/gift.webp') }}" alt="" width="96" height="96" loading="lazy">
        <b>ยังไม่มีของแต่งในตู้</b>
        ลูกค้าและผู้ชมมอบให้ไรเดอร์ ร้านค้า หรือผู้ไลฟ์ได้จากหน้าคำสั่งซื้อและห้องไลฟ์ เมื่อได้รับแล้วจะมาอยู่ที่นี่เอง ไม่ต้องกดรับ
    </div>

    <p class="gcb-none" x-show="items.length && filter && !shown.length" x-cloak>ยังไม่มี<span x-text="labelOf(filter)"></span>ที่ใช้ได้ในตู้</p>

    <div class="gcb-grid" x-show="shown.length" x-cloak>
        <template x-for="c in shown" :key="c.id">
            <article class="gcb-item" data-tour="member.wardrobe.item" :class="{ 'is-worn': c.equipped }">
                <span class="gcb-item__on" x-show="c.equipped"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>สวมอยู่</span>
                <div class="gcb-art">
                    <template x-if="c.kind === 'name_color'">
                        <span class="gcb-art__name" :class="tpCosmetic.nameClass({ name_color: c })" :style="tpCosmetic.nameStyle({ name_color: c })" x-text="shortName"></span>
                    </template>
                    <template x-if="c.kind === 'badge'">
                        <span class="gcb-art__badge" :class="tpCosmetic.badgeClass(c)" :style="tpCosmetic.badgeStyle(c)" x-text="c.emoji"></span>
                    </template>
                    <template x-if="c.kind === 'frame'">
                        <span class="tp-cos-frame gcb-art__frame">
                            <span :class="tpCosmetic.ringClass(c)" :style="tpCosmetic.ringStyle(c)" aria-hidden="true"></span>
                            <span class="tp-cos-frame-inner gcb-art__in" x-text="c.emoji"></span>
                        </span>
                    </template>
                </div>
                <b x-text="c.name_th"></b>
                <small>จาก <span x-text="c.given_by"></span></small>
                <span class="nvm-chip" :class="isSoon(c) ? 'nvm-chip--warn' : (c.permanent ? 'nvm-chip--ok' : '')" x-text="timeText(c)"></span>
                <button type="button" class="nvm-btn" data-tour="member.wardrobe.toggle" @click="toggle(c)" :disabled="busy !== null"
                        :class="c.equipped ? 'nvm-btn--line' : 'nvm-btn--gold'" :aria-label="(c.equipped ? 'ถอด ' : 'สวม ') + c.name_th"
                        x-text="busy === c.id ? 'กำลังบันทึก' : (c.equipped ? 'ถอด' : 'สวม')"></button>
            </article>
        </template>
    </div>

    <details class="gcb-old" x-show="past.length" x-cloak>
        <summary>หมดอายุหรือถูกเพิกถอนแล้ว <span class="nvm-num" x-text="past.length"></span> ชิ้น</summary>
        <ul>
            <template x-for="c in past" :key="c.id">
                <li><span aria-hidden="true" x-text="c.emoji"></span><b x-text="c.name_th"></b><small x-text="'จาก ' + c.given_by + ' · ' + timeText(c)"></small></li>
            </template>
        </ul>
    </details>
</section>

{{-- ── ตู้โชว์: เหรียญระดับ + โทรฟีร้าน ──────────────────── --}}
<section class="gcb-case" aria-labelledby="gcb-rank-h" data-tour="member.wardrobe.ranks">
    <div class="gcb-case__h">
        <h2 id="gcb-rank-h">เหรียญระดับสมาชิก</h2>
        <a href="{{ route('user.ranks.dashboard') }}">ดูเงื่อนไขเลื่อนระดับ<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a>
    </div>
    <ul class="gcb-shelf gcb-shelf--rank">
        @foreach($ranks['items'] as $rank)
            @php $state = (int) $rank->level === $ranks['level'] ? 'now' : ((int) $rank->level < $ranks['level'] ? 'done' : 'lock'); @endphp
            <li class="is-{{ $state }}" @if($state === 'now') aria-current="true" @endif>
                <x-nova.rank-badge :rank="$rank" size="lg" />
                <b>{{ $rank->name_th ?: $rank->name }}</b>
                <small>{{ ['now' => 'ระดับของคุณ', 'done' => 'ผ่านแล้ว', 'lock' => 'ยังไม่ถึง'][$state] }}</small>
            </li>
        @endforeach
    </ul>

    @if($trophies && $trophies['items']->isNotEmpty())
        <div class="gcb-case__h">
            <h2>โทรฟีร้านค้า</h2>
            <a href="{{ route('seller.achievements.trophies') }}">ดูโทรฟีทั้งหมดของร้าน<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a>
        </div>
        <ul class="gcb-shelf gcb-shelf--trophy">
            @foreach($trophies['items'] as $trophy)
                @php $got = $trophies['earned']->get($trophy->id); @endphp
                <li class="is-{{ $got ? 'done' : 'lock' }}">
                    @if($trophy->image_src)
                        <img src="{{ $trophy->image_src }}" alt="" width="96" height="96" loading="lazy">
                    @else
                        <span class="gcb-shelf__alt" aria-hidden="true">🏆</span>
                    @endif
                    <b>{{ $trophy->name_th ?: $trophy->name }}</b>
                    <small>{{ $got ? 'ได้รับ '.$got->achieved_at?->format('d/m/Y') : ($trophy->description_th ?: 'ยังไม่ได้รับ') }}</small>
                </li>
            @endforeach
        </ul>
    @endif
</section>

{{-- ── ของแต่งที่ยังไม่มี ─────────────────────────────────── --}}
@if($collectibles)
<section class="nvm-card nvm-box" aria-labelledby="gcb-col-h">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Collection</small><h2 id="gcb-col-h">ของแต่งที่ยังไม่มีในตู้</h2></div>
        <span class="nvm-chip nvm-num">{{ count($collectibles) }} แบบ</span>
    </div>
    <p class="gcb-lead">ของแต่งเป็นของที่คนอื่นมอบให้เท่านั้น ซื้อให้ตัวเองไม่ได้</p>
    @foreach(collect($collectibles)->groupBy('kind') as $kind => $list)
        <h3 class="gcb-kind">{{ $kindLabels[$kind] ?? 'ของแต่ง' }}</h3>
        <ul class="gcb-wish">
            @foreach($list as $c)
                @php
                    $c1 = $c['colors'][0];
                    $bg = \App\Services\Gifts\CosmeticStyles::gradient($c['colors'], $kind === 'badge' ? '135deg' : '90deg');
                @endphp
                <li>
                    <span class="gcb-art gcb-art--sm" aria-hidden="true">
                        @if($kind === 'name_color')
                            <span class="gcb-art__name tp-cos-name" style="background-image: {{ $bg }}; --tp-cos-c1: {{ $c1 }}">ชื่อ</span>
                        @elseif($kind === 'badge')
                            <span class="gcb-art__badge tp-cos-badge" style="background-image: {{ $bg }}">{{ $c['emoji'] }}</span>
                        @else
                            <span class="tp-cos-frame gcb-art__frame"><span class="tp-cos-frame-ring" style="background-image: {{ \App\Services\Gifts\CosmeticStyles::ring($c['colors']) }}"></span><span class="tp-cos-frame-inner gcb-art__in">{{ $c['emoji'] }}</span></span>
                        @endif
                    </span>
                    <span><b>{{ trim(str_replace('(ถาวร)', '', $c['name_th'])) }}</b><small>{{ $c['duration_days'] ? 'ใช้ได้ '.number_format($c['duration_days']).' วัน' : 'ใช้ได้ถาวร' }}</small></span>
                </li>
            @endforeach
        </ul>
    @endforeach
</section>
@endif

{{-- ── ทิปและของขวัญที่ได้รับ ─────────────────────────────── --}}
@if($received['items'])
<section class="nvm-card nvm-box" aria-labelledby="gcb-rec-h">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Received</small><h2 id="gcb-rec-h">ทิปและของขวัญที่ได้รับ</h2></div>
        <span class="nvm-chip nvm-chip--ok nvm-num">฿{{ number_format($received['totals']['amount'], 2) }}</span>
    </div>
    <ul class="gcb-rec">
        @foreach($received['items'] as $g)
            <li>
                <span aria-hidden="true">{{ $g['gift']['emoji'] ?? '💸' }}</span>
                <div>
                    <b>{{ $g['gift']['name_th'] ?? 'ทิป' }}{{ $g['quantity'] > 1 ? ' x'.number_format($g['quantity']) : '' }}</b>
                    <small>จาก {{ $g['sender_name'] }} · {{ \Illuminate\Support\Carbon::parse($g['created_at'])->format('d/m/Y') }}</small>
                    @if($g['message'])<p>{{ $g['message'] }}</p>@endif
                </div>
                @if($g['recipient_amount'] > 0)<b class="nvm-num gcb-rec__amt">+฿{{ number_format($g['recipient_amount'], 2) }}</b>@endif
            </li>
        @endforeach
    </ul>
</section>
@endif

<div class="nvm-toasts" role="status" aria-live="polite">
    <div class="nvm-toast" :class="{ 'gcb-toast--bad': toast && toast.bad }" x-show="toast" x-cloak x-text="toast ? toast.text : ''"></div>
</div>
</div>

<script>
    /**
     * ตู้ของแต่ง (Alpine) — สถานะทั้งหมดมาจากเซิร์ฟเวอร์ทุกครั้งหลังกด (ไม่เดาเอง)
     */
    function giftWardrobe(cfg) {
        const DAY = 86400000;
        return {
            items: cfg.inventory.items || [],
            equipped: cfg.inventory.equipped || null,
            limits: cfg.inventory.limits || { max_badges: 2 },
            name: cfg.name,
            filter: '',
            busy: null,
            toast: null,
            toastTimer: null,
            groups: [
                { kind: 'name_color', label: 'สีชื่อ' },
                { kind: 'badge', label: 'ป้ายข้างชื่อ' },
                { kind: 'frame', label: 'กรอบรูป' },
            ],
            destroy() { clearTimeout(this.toastTimer); },
            get shortName() { return (this.name || 'ชื่อ').split(/\s+/)[0].slice(0, 10); },
            get usable() { return this.items.filter((c) => c.usable); },
            get past() { return this.items.filter((c) => !c.usable); },
            get shown() { return this.usable.filter((c) => !this.filter || c.kind === this.filter); },
            labelOf(kind) { return (this.groups.find((g) => g.kind === kind) || {}).label || ''; },
            wornOf(kind) { return this.usable.filter((c) => c.kind === kind && c.equipped); },
            slotsOf(kind) { return kind === 'badge' ? this.limits.max_badges : 1; },
            slotText(kind) { return this.wornOf(kind).map((c) => c.name_th).join(', ') || 'ยังไม่ได้สวม'; },
            daysLeft(c) { return Math.ceil((new Date(c.expires_at) - Date.now()) / DAY); },
            isSoon(c) { return c.usable && !c.permanent && this.daysLeft(c) <= 3; },
            timeText(c) {
                if (c.revoked) return 'ถูกเพิกถอนแล้ว';
                if (c.expired) return 'หมดอายุแล้ว';
                if (c.permanent) return 'ใช้ได้ถาวร';
                if (this.isSoon(c)) return 'เหลืออีก ' + Math.max(1, this.daysLeft(c)) + ' วัน';
                return 'ถึง ' + new Date(c.expires_at).toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
            },
            say(text, bad = false) {
                clearTimeout(this.toastTimer);
                this.toast = { text, bad };
                this.toastTimer = setTimeout(() => { this.toast = null; }, bad ? 5000 : 2500);
            },
            async toggle(c) {
                if (this.busy !== null) return;
                this.busy = c.id;
                const url = (c.equipped ? cfg.unequipUrl : cfg.equipUrl).replace('__ID__', encodeURIComponent(c.id));
                try {
                    const res = await fetch(url, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const body = await res.json().catch(() => ({}));
                    if (!res.ok || !body.success) {
                        this.say(res.status === 419 ? 'หน้านี้เปิดค้างไว้นาน กรุณารีเฟรชแล้วลองใหม่' : (body.message || 'ทำรายการไม่สำเร็จ กรุณาลองใหม่'), true);
                        return;
                    }
                    this.items = body.data.items || [];
                    this.equipped = body.data.equipped || null;
                    this.limits = body.data.limits || this.limits;
                    this.say((c.equipped ? 'ถอด' : 'สวม') + c.name_th + 'แล้ว');
                } catch (e) {
                    this.say('เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่', true);
                } finally {
                    this.busy = null;
                }
            },
        };
    }
</script>
@endsection
