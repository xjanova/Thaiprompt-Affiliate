{{--
 | หน้าดูไลฟ์สด (ธีม V4 · frontend-v4) — ดู + คอมเมนต์ + ใส่ตะกร้า (เว็บเริ่มไลฟ์ไม่ได้)
 | ข้อมูลจาก LiveController@show:
 |   $live    App\Models\LiveSession
 |   $detail  ['session' => card, 'state' => state, 'comments' => [...], 'viewer' => ['is_host', 'notify_live']]
 |
 | ข้อมูลสดมาจากการถามซ้ำ GET /live/{id}/state ทุก 3 วินาที (แท็บถูกซ่อน = 15 วินาที)
 | ถ้าเซิร์ฟเวอร์เปิด Reverb/Pusher (window.Echo) จะถามทันทีเมื่อมีเหตุการณ์ใหม่
 | ข้อความคอมเมนต์และชื่อแสดงด้วย x-text เท่านั้น (ไม่ใช้ x-html) กัน XSS
 --}}
@extends('layouts.frontend-v4')

@section('title', $detail['session']['title'].' · ไลฟ์สด')
@section('meta_description', 'ดูไลฟ์สด '.$detail['session']['title'].' จากร้าน '.($detail['session']['store']['name'] ?? 'ร้านค้า').' บนไทยพร้อม')

@php
    $liveConfig = [
        'id' => (int) $live->id,
        'storeId' => (int) $live->store_id,
        'session' => $detail['session'],
        'state' => $detail['state'],
        'comments' => $detail['comments'],
        'notifyLive' => (bool) $detail['viewer']['notify_live'],
        'isGuest' => ! auth()->check(),
        'urls' => [
            'state' => route('live.state', $live->id),
            'comment' => route('live.comments.store', $live->id),
            'like' => route('live.like', $live->id),
            'notify' => route('live.notify', $live->store_id),
            'login' => route('login'),
            'checkout' => route('checkout.index'),
        ],
    ];
    $liveWhen = $live->scheduled_at?->timezone('Asia/Bangkok');
@endphp

@section('content')
<x-theme-v4.shop-kit />
<x-gifts.cosmetic-assets />{{-- 🏅 สีชื่อ/ป้าย/กรอบเกียรติยศ (ต้องอยู่นอก template ของรายการคอมเมนต์) --}}
<x-theme-v4.public-header active="shop" :search="false" />

<main class="flex-1 pb-12" x-data="liveRoom(@js($liveConfig))" x-cloak>
    <div class="sf-wrap pt-4">
        <nav class="mb-3 text-xs text-[var(--ink2)]" aria-label="เส้นทาง">
            <a href="{{ route('live.index') }}" class="font-semibold text-[var(--deep1)] hover:underline">ไลฟ์สด</a>
            <span aria-hidden="true"> / </span>
            <span>{{ $detail['session']['store']['name'] ?? 'ร้านค้า' }}</span>
        </nav>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
            {{-- ===== คอลัมน์ซ้าย: วิดีโอ + สินค้า ===== --}}
            <div class="flex min-w-0 flex-col gap-4">
                <div data-tour="order.live-room.video" class="overflow-hidden rounded-[22px] bg-black shadow-[var(--card-shadow-sm)]">
                    <div class="relative aspect-video w-full">
                        {{-- เครื่องเล่น Cloudflare Stream --}}
                        <template x-if="playerSrc">
                            <iframe :src="playerSrc" class="absolute inset-0 h-full w-full border-0" title="วิดีโอไลฟ์สด"
                                    allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
                        </template>

                        {{-- ยังไม่มีวิดีโอ: ยังไม่เริ่ม / จบแล้วไม่มีไฟล์อัด --}}
                        <template x-if="!playerSrc">
                            <div class="absolute inset-0 flex flex-col items-center justify-center gap-2 bg-gradient-to-br from-neutral-900 to-neutral-700 p-6 text-center text-white">
                                @if(! empty($detail['session']['cover_image']))
                                    <img src="{{ $detail['session']['cover_image'] }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-30">
                                @endif
                                <div class="relative text-4xl" aria-hidden="true" x-text="status === 'scheduled' ? '⏰' : '🎬'"></div>
                                <div class="relative text-lg font-bold" x-text="statusHeadline"></div>
                                @if($liveWhen)
                                    <div class="relative text-sm text-white/80" x-show="status === 'scheduled'">
                                        เริ่ม {{ $liveWhen->format('d/m/Y') }} เวลา {{ $liveWhen->format('H:i') }} น.
                                    </div>
                                @endif
                            </div>
                        </template>

                        <div class="pointer-events-none absolute left-3 top-3 flex items-center gap-2">
                            <span x-show="status === 'live'" class="inline-flex items-center gap-1.5 rounded-full bg-red-600 px-2.5 py-1 text-xs font-bold text-white shadow">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-white"></span> สด
                            </span>
                            <span x-show="status === 'live'" class="rounded-full bg-black/60 px-2.5 py-1 text-xs font-semibold text-white">
                                <i class="fas fa-eye" aria-hidden="true"></i> <span x-text="formatNumber(viewerCount)"></span>
                            </span>
                            <span x-show="status === 'ended'" class="rounded-full bg-black/65 px-2.5 py-1 text-xs font-semibold text-white">จบแล้ว</span>
                        </div>
                    </div>
                </div>

                {{-- หัวเรื่อง + ร้าน --}}
                <div class="rounded-[22px] bg-[var(--surf)] p-4 shadow-[var(--card-shadow-sm)]">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h1 class="text-lg font-extrabold leading-snug text-[var(--ink)] sm:text-xl">{{ $detail['session']['title'] }}</h1>
                            @if(! empty($detail['session']['store']))
                                <a href="{{ route('store.show', $detail['session']['store']['slug']) }}" class="mt-1.5 inline-flex items-center gap-2 text-sm font-semibold text-[var(--deep1)] hover:underline">
                                    @if(! empty($detail['session']['store']['logo']))
                                        {{-- 🏅 กรอบรูป/สีชื่อ/ป้ายเกียรติยศของผู้ไลฟ์ --}}
                                        <x-gifts.avatar-frame :cosmetics="$detail['host']['cosmetics'] ?? null">
                                            <img src="{{ $detail['session']['store']['logo'] }}" alt="" class="h-6 w-6 rounded-full object-cover">
                                        </x-gifts.avatar-frame>
                                    @endif
                                    <x-gifts.decorated-name :name="$detail['session']['store']['name']" :cosmetics="$detail['host']['cosmetics'] ?? null" />
                                </a>
                            @endif
                        </div>
                        <div data-tour="order.live-room.follow" class="flex items-center gap-2">
                            <button type="button" @click="like()" :disabled="status !== 'live'"
                                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[var(--surf)] px-3.5 text-sm font-bold text-rose-500 shadow-[var(--raise)] transition active:scale-95 disabled:opacity-50"
                                    aria-label="กดหัวใจให้ไลฟ์นี้">
                                <i class="fas fa-heart" aria-hidden="true"></i> <span x-text="formatNumber(likes)"></span>
                            </button>
                            <button type="button" @click="toggleNotify()" :disabled="notifyBusy"
                                    class="inline-flex min-h-[44px] items-center gap-2 rounded-xl px-3.5 text-sm font-bold shadow-[var(--raise)] transition active:scale-95 disabled:opacity-60"
                                    :class="notifyLive ? 'bg-[var(--a1soft)] text-[var(--deep1)]' : 'bg-[var(--surf)] text-[var(--ink)]'">
                                <i class="fas" :class="notifyLive ? 'fa-bell' : 'fa-bell-slash'" aria-hidden="true"></i>
                                <span x-text="notifyLive ? 'แจ้งเตือนไลฟ์อยู่' : 'แจ้งเตือนเมื่อไลฟ์'"></span>
                            </button>
                        </div>
                    </div>
                    @if(! empty($detail['session']['description']))
                        <p class="mt-3 whitespace-pre-line text-sm text-[var(--ink2)]">{{ $detail['session']['description'] }}</p>
                    @endif
                </div>

                {{-- สินค้าในไลฟ์ --}}
                <section aria-label="สินค้าในไลฟ์">
                    <h2 class="mb-2 text-base font-extrabold text-[var(--ink)]">สินค้าในไลฟ์ <span class="text-sm font-semibold text-[var(--ink2)]" x-text="'(' + products.length + ')'"></span></h2>

                    <div x-show="products.length === 0" class="rounded-[22px] bg-[var(--surf)] p-6 text-center text-sm text-[var(--ink2)] shadow-[var(--card-shadow-sm)]">
                        ร้านยังไม่ได้ใส่สินค้าในไลฟ์นี้
                    </div>

                    <div data-tour="order.live-room.products" class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <template x-for="p in sortedProducts" :key="p.id">
                            <article class="flex gap-3 rounded-[22px] bg-[var(--surf)] p-3 shadow-[var(--card-shadow-sm)]"
                                     :class="p.is_pinned ? 'ring-2 ring-[var(--accent1)]' : ''">
                                <a :href="p.url || '#'" class="relative h-24 w-24 shrink-0 overflow-hidden rounded-2xl bg-[var(--sd)]">
                                    <template x-if="p.image"><img :src="p.image" alt="" loading="lazy" class="h-full w-full object-cover"></template>
                                    <span x-show="p.is_pinned" class="absolute left-1 top-1 rounded-full bg-[var(--accent1)] px-1.5 py-0.5 text-[10px] font-bold text-white">📌 ปักหมุด</span>
                                </a>
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <a :href="p.url || '#'" class="line-clamp-2 text-sm font-bold leading-snug text-[var(--ink)] hover:underline" x-text="p.name"></a>

                                    <div class="mt-1 flex flex-wrap items-baseline gap-x-2">
                                        <span class="text-base font-extrabold text-rose-600" x-text="'฿' + formatMoney(p.live_price !== null ? p.live_price : p.price)"></span>
                                        <span x-show="p.live_price !== null" class="text-xs text-[var(--ink2)] line-through" x-text="'฿' + formatMoney(p.price)"></span>
                                        <span x-show="p.live_price !== null" class="rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-600" x-text="'ราคาไลฟ์ -' + p.discount_percent + '%'"></span>
                                        {{-- ไลฟ์ยังไม่เริ่ม: บอกราคาล่วงหน้า (ตอนนี้ตะกร้ายังคิดราคาปกติ) --}}
                                        <span x-show="p.live_price === null && p.upcoming_live_price" class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-700" x-text="'เริ่มไลฟ์แล้วเหลือ ฿' + formatMoney(p.upcoming_live_price)"></span>
                                    </div>

                                    <div class="mt-0.5 text-[11px] text-[var(--ink2)]">
                                        <span x-show="p.live_price !== null && p.quota_remaining !== null" x-text="'ราคาไลฟ์เหลือ ' + p.quota_remaining + ' ชิ้น'"></span>
                                        <span x-show="p.live_price !== null && p.per_buyer_limit" x-text="' · จำกัด ' + p.per_buyer_limit + ' ชิ้น/คน'"></span>
                                        <span x-show="p.stock !== null && p.stock <= 5 && p.stock > 0" class="font-semibold text-amber-600" x-text="' เหลือในสต็อก ' + p.stock + ' ชิ้น'"></span>
                                    </div>

                                    <div class="mt-auto flex gap-2 pt-2">
                                        <button type="button" @click="addToCart(p, $el)" :disabled="!p.is_buyable"
                                                class="inline-flex min-h-[44px] flex-1 items-center justify-center gap-1.5 rounded-xl bg-[var(--surf)] px-2 text-xs font-bold text-[var(--deep1)] shadow-[var(--raise)] transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-50">
                                            <i class="fas fa-cart-plus" aria-hidden="true"></i>
                                            <span x-text="p.is_buyable ? 'ใส่ตะกร้า' : 'สินค้าหมด'"></span>
                                        </button>
                                        <button type="button" @click="buyNow(p, $el)" x-show="p.is_buyable"
                                                class="inline-flex min-h-[44px] flex-1 items-center justify-center rounded-xl bg-gradient-to-br from-[var(--accent1)] to-[var(--accent2)] px-2 text-xs font-bold text-white shadow-[var(--bar-shadow)] transition active:scale-95 disabled:opacity-60">
                                            ซื้อเลย
                                        </button>
                                    </div>
                                </div>
                            </article>
                        </template>
                    </div>
                </section>
            </div>

            {{-- ===== คอลัมน์ขวา: คอมเมนต์ ===== --}}
            <aside class="flex h-[70vh] min-h-[420px] flex-col overflow-hidden rounded-[22px] bg-[var(--surf)] shadow-[var(--card-shadow-sm)] lg:sticky lg:top-4 lg:h-[calc(100vh-7rem)]" aria-label="คอมเมนต์">
                <div class="flex items-center justify-between border-b border-black/5 px-4 py-3">
                    <h2 class="text-sm font-extrabold text-[var(--ink)]">คอมเมนต์</h2>
                    <span x-show="connectionLost" class="text-[11px] font-semibold text-amber-600"><i class="fas fa-wifi" aria-hidden="true"></i> กำลังเชื่อมต่อใหม่…</span>
                </div>

                <div x-ref="feed" @scroll.passive="onFeedScroll()" class="flex-1 space-y-2 overflow-y-auto px-4 py-3" role="log" aria-live="polite">
                    <div x-show="comments.length === 0" class="py-8 text-center text-sm text-[var(--ink2)]">
                        <span x-text="status === 'live' ? 'ยังไม่มีคอมเมนต์ เริ่มคุยกับร้านเป็นคนแรกเลย' : 'ยังไม่มีคอมเมนต์'"></span>
                    </div>
                    <template x-for="c in comments" :key="c.id">
                        <div class="text-sm leading-snug"
                             :class="c.gift ? 'rounded-xl bg-gradient-to-r from-rose-50 to-amber-50 dark:from-rose-500/10 dark:to-amber-500/10 px-2 py-1.5 ring-1 ring-rose-200/60' : ''">
                            {{-- 🏅 สีชื่อ + ป้ายเกียรติยศของคนคอมเมนต์ --}}
                            <span :class="c.is_seller ? 'text-rose-600' : 'text-[var(--deep1)]'"><x-gifts.alpine-name name="c.name" cosmetics="c.cosmetics" class="font-bold" /></span>
                            <span x-show="c.is_seller" class="rounded bg-rose-100 px-1 text-[10px] font-bold text-rose-600">ร้าน</span>
                            {{-- 🎁 บรรทัดของขวัญ (body ถูกสร้างที่เซิร์ฟเวอร์ "🐋 ส่งปลาวาฬ x2 · ข้อความ") --}}
                            <span x-show="c.gift" class="rounded bg-amber-100 px-1 text-[10px] font-bold text-amber-700">ของขวัญ</span>
                            <span class="break-words text-[var(--ink)]" :class="c.gift ? 'font-semibold text-rose-700' : ''" x-text="c.body"></span>
                        </div>
                    </template>
                </div>

                <button type="button" x-show="hasUnseen" @click="scrollToBottom(true)"
                        class="mx-4 mb-2 rounded-full bg-[var(--a1soft)] px-3 py-1.5 text-xs font-bold text-[var(--deep1)]">
                    มีคอมเมนต์ใหม่ ↓
                </button>

                {{-- 🎁 ส่งของขวัญให้ผู้ไลฟ์ (2026-12-19) — เฉพาะผู้ชมที่ล็อกอิน ไม่ใช่เจ้าของไลฟ์ ระหว่างออกอากาศ --}}
                @auth
                    @unless($detail['viewer']['is_host'] ?? false)
                        <div data-tour="order.live-room.gift" x-show="status === 'live'" class="flex items-center justify-between gap-3 border-t border-black/5 px-4 py-2">
                            <span class="text-xs text-[var(--ink2)]">ส่งของขวัญให้ร้าน 🌹 🏎️ 🐋 🚀</span>
                            <x-gifts.gift-sheet recipient-role="host" context-type="live_session" :context-id="$live->id"
                                                :recipient-name="$detail['session']['store']['name'] ?? null" :compact="true" label="ส่งของขวัญให้ผู้ไลฟ์" />
                        </div>
                    @endunless
                @endauth

                <form data-tour="order.live-room.comment" @submit.prevent="sendComment()" class="border-t border-black/5 p-3">
                    <div x-show="commentError" x-text="commentError" class="mb-2 rounded-lg bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-600" role="alert"></div>

                    <template x-if="canComment">
                        <div class="flex gap-2">
                            <label class="sr-only" for="live-comment-input">พิมพ์คอมเมนต์</label>
                            <input id="live-comment-input" type="text" x-model="body" maxlength="300" autocomplete="off" :disabled="sending"
                                   placeholder="พิมพ์คอมเมนต์…"
                                   class="min-h-[44px] min-w-0 flex-1 rounded-xl border-0 bg-[var(--bg)] px-3 text-sm text-[var(--ink)] shadow-[var(--inset-sm)] placeholder:text-[var(--ink2)] focus:outline-none focus:ring-2 focus:ring-[var(--accent1)]">
                            <button type="submit" :disabled="sending || body.trim() === ''"
                                    class="inline-flex min-h-[44px] min-w-[44px] items-center justify-center rounded-xl bg-gradient-to-br from-[var(--accent1)] to-[var(--accent2)] px-4 text-sm font-bold text-white shadow-[var(--bar-shadow)] transition active:scale-95 disabled:opacity-50"
                                    aria-label="ส่งคอมเมนต์">
                                <i class="fas fa-paper-plane" aria-hidden="true"></i>
                            </button>
                        </div>
                    </template>

                    <template x-if="!canComment">
                        <div class="text-center text-xs text-[var(--ink2)]">
                            <template x-if="isGuest && status === 'live' && commentsEnabled">
                                <a :href="urls.login" class="inline-flex min-h-[44px] items-center font-bold text-[var(--deep1)] hover:underline">เข้าสู่ระบบเพื่อคอมเมนต์</a>
                            </template>
                            <span x-show="!(isGuest && status === 'live' && commentsEnabled)" x-text="commentClosedText"></span>
                        </div>
                    </template>
                </form>
            </aside>
        </div>
    </div>
</main>

{{-- 🎉 แอนิเมชันของขวัญสำหรับคนดูทุกคน (รวมคนที่ยังไม่ล็อกอิน) — แสดงจริงครั้งเดียวต่อหน้า --}}
<x-gifts.gift-overlay />
@endsection

@push('scripts')
<script>
    /**
     * ห้องดูไลฟ์ — สถานะทั้งหมดอยู่ในคอมโพเนนต์นี้ ถามเซิร์ฟเวอร์ซ้ำเป็นระยะ
     */
    function liveRoom(config) {
        return {
            urls: config.urls,
            isGuest: config.isGuest,
            status: config.state.status,
            viewerCount: config.state.viewer_count,
            likes: config.state.likes_count,
            commentsEnabled: config.state.comments_enabled,
            products: config.state.products || [],
            playback: config.state.playback || {},
            comments: config.comments || [],
            notifyLive: config.notifyLive,
            notifyBusy: false,
            body: '',
            sending: false,
            commentError: '',
            connectionLost: false,
            hasUnseen: false,
            pendingLikes: 0,
            likeTimer: null,
            pollTimer: null,
            polling: false,
            failures: 0,
            stopped: false,
            atBottom: true,
            playedGifts: new Set(),

            init() {
                // 🎁 ของขวัญที่เราส่งเอง: แผ่นส่งเล่นแอนิเมชันไปแล้ว → จำไว้ไม่เล่นซ้ำตอน polling แล้วถามทันที
                this._onGiftSent = (e) => { if (e.detail && e.detail.id) { this.playedGifts.add(e.detail.id); } this.poll(); };
                window.addEventListener('gift-sent', this._onGiftSent);

                this.$nextTick(() => this.scrollToBottom(true));
                this.schedulePoll(3000);

                // แท็บกลับมาแสดง → ถามทันที (ระหว่างซ่อนถามห่างขึ้นเพื่อประหยัดเครื่องและเซิร์ฟเวอร์)
                this._onVisible = () => { if (!document.hidden) { this.poll(); } };
                document.addEventListener('visibilitychange', this._onVisible);
                window.addEventListener('pagehide', () => this.destroy());

                // มี Reverb/Pusher → ใช้เป็นตัวเร่ง (ไม่มีก็ยังทำงานด้วยการถามซ้ำ)
                try {
                    if (window.Echo) {
                        window.Echo.channel('live.' + config.id).listen('.live.event', () => this.poll());
                    }
                } catch (e) { /* ไม่มี realtime ก็ไม่เป็นไร */ }
            },

            destroy() {
                this.stopped = true;
                clearTimeout(this.pollTimer);
                clearTimeout(this.likeTimer);
                document.removeEventListener('visibilitychange', this._onVisible);
                window.removeEventListener('gift-sent', this._onGiftSent);
                try { if (window.Echo) { window.Echo.leave('live.' + config.id); } } catch (e) { /* ข้าม */ }
            },

            get playerSrc() {
                if (!this.playback || !this.playback.player_url) { return null; }
                // ไลฟ์สด: เล่นอัตโนมัติแบบปิดเสียง (เบราว์เซอร์ไม่ให้เล่นมีเสียงเอง) · ย้อนหลัง: รอผู้ใช้กดเล่น
                return this.playback.player_url + (this.status === 'live' ? '?autoplay=true&muted=true' : '');
            },

            get statusHeadline() {
                if (this.status === 'scheduled') { return 'ไลฟ์ยังไม่เริ่ม'; }
                if (this.status === 'live') { return 'กำลังเตรียมสัญญาณภาพ…'; }
                return 'ไลฟ์นี้จบแล้ว';
            },

            get canComment() {
                return !this.isGuest && this.status === 'live' && this.commentsEnabled;
            },

            get commentClosedText() {
                if (this.status === 'scheduled') { return 'คอมเมนต์ได้เมื่อไลฟ์เริ่ม'; }
                if (this.status !== 'live') { return 'ไลฟ์จบแล้ว ปิดคอมเมนต์'; }
                return 'ร้านปิดคอมเมนต์ของไลฟ์นี้';
            },

            get sortedProducts() {
                // สินค้าที่ปักหมุดขึ้นก่อน ที่เหลือคงลำดับที่ร้านจัด
                return this.products.slice().sort((a, b) => (b.is_pinned ? 1 : 0) - (a.is_pinned ? 1 : 0));
            },

            get lastCommentId() {
                return this.comments.length ? this.comments[this.comments.length - 1].id : 0;
            },

            schedulePoll(ms) {
                if (this.stopped) { return; }
                clearTimeout(this.pollTimer);
                this.pollTimer = setTimeout(() => this.poll(), ms);
            },

            nextDelay() {
                if (this.status === 'ended') { return 60000; }
                if (document.hidden) { return 15000; }
                // ถามไม่สำเร็จติดกัน → ถอยห่างขึ้น (สูงสุด 30 วินาที) ไม่ยิงซ้ำรัวตอนเซิร์ฟเวอร์มีปัญหา
                return Math.min(30000, 3000 * Math.pow(2, Math.min(this.failures, 4)));
            },

            async poll() {
                if (this.polling || this.stopped) { return; }
                this.polling = true;

                const controller = new AbortController();
                const timeout = setTimeout(() => controller.abort(), 10000);

                try {
                    const res = await fetch(this.urls.state + '?after=' + this.lastCommentId, {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: controller.signal,
                        cache: 'no-store'
                    });

                    if (res.status === 404) {
                        // ไลฟ์ถูกยกเลิก/ปิดระบบ → หยุดถาม แสดงเป็นจบแล้ว
                        this.status = 'ended';
                        this.playback = {};
                        this.stopped = true;
                        return;
                    }
                    if (!res.ok) { throw new Error('status ' + res.status); }

                    const json = await res.json();
                    this.applyState(json.data.state);
                    this.appendComments(json.data.comments || []);
                    this.failures = 0;
                    this.connectionLost = false;
                } catch (e) {
                    this.failures++;
                    this.connectionLost = this.failures >= 2;
                } finally {
                    clearTimeout(timeout);
                    this.polling = false;
                    this.schedulePoll(this.nextDelay());
                }
            },

            applyState(state) {
                if (!state) { return; }
                this.status = state.status;
                this.viewerCount = state.viewer_count;
                // ยอดหัวใจที่กดไว้แต่ยังไม่ส่ง ต้องไม่ถูกยอดจากเซิร์ฟเวอร์ทับจนตัวเลขกระตุกลง
                this.likes = Math.max(state.likes_count + this.pendingLikes, this.likes);
                this.commentsEnabled = state.comments_enabled;
                this.products = state.products || [];
                // เปลี่ยน src ของ iframe เฉพาะเมื่อที่อยู่เปลี่ยนจริง ไม่งั้นวิดีโอโหลดใหม่ทุกรอบ
                const next = state.playback || {};
                if ((next.player_url || null) !== (this.playback.player_url || null)) {
                    this.playback = next;
                }
            },

            appendComments(list) {
                if (!list.length) { return; }
                const known = new Set(this.comments.map((c) => c.id));
                const fresh = list.filter((c) => !known.has(c.id));
                if (!fresh.length) { return; }

                // 🎁 บรรทัดของขวัญใหม่ → เล่นแอนิเมชันให้คนดูทุกคน (ข้ามของที่เราเพิ่งส่งเอง และบรรทัดเก่าเกิน 15 วิ)
                fresh.forEach((c) => this.celebrateGift(c));

                const merged = this.comments.concat(fresh).sort((a, b) => a.id - b.id);
                // เก็บแค่ 200 รายการล่าสุด กันหน้าหน่วงเมื่อไลฟ์ยาว
                this.comments = merged.slice(-200);

                if (this.atBottom) {
                    this.$nextTick(() => this.scrollToBottom(false));
                } else {
                    this.hasUnseen = true;
                }
            },

            celebrateGift(c) {
                if (!c || !c.gift) { return; }
                const sendId = c.gift.send_id || null;
                if (sendId && this.playedGifts.has(sendId)) { return; }
                if (sendId) { this.playedGifts.add(sendId); }
                const at = c.created_at ? Date.parse(c.created_at) : Date.now();
                if (Number.isFinite(at) && Date.now() - at > 15000) { return; }
                window.dispatchEvent(new CustomEvent('gift-celebrate', { detail: {
                    animation: c.gift.animation, tier: c.gift.tier, emoji: c.gift.emoji, name_th: c.gift.name_th,
                    quantity: c.gift.quantity, sender_name: c.name,
                } }));
            },

            onFeedScroll() {
                const el = this.$refs.feed;
                this.atBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 40;
                if (this.atBottom) { this.hasUnseen = false; }
            },

            scrollToBottom(force) {
                const el = this.$refs.feed;
                if (!el) { return; }
                el.scrollTop = el.scrollHeight;
                this.atBottom = true;
                if (force) { this.hasUnseen = false; }
            },

            csrf() {
                const m = document.querySelector('meta[name="csrf-token"]');
                return m ? m.content : '';
            },

            async post(url, payload) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrf(),
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify(payload || {})
                });
                let data = null;
                try { data = await res.json(); } catch (e) { data = null; }
                return { res: res, data: data };
            },

            async sendComment() {
                const text = this.body.trim();
                if (this.sending || text === '' || !this.canComment) { return; }
                this.sending = true;
                this.commentError = '';

                try {
                    const { res, data } = await this.post(this.urls.comment, { body: text });

                    if (res.status === 401) { window.location.href = this.urls.login; return; }
                    if (res.status === 419) { this.commentError = 'หน้านี้เปิดค้างไว้นานเกินไป กรุณาโหลดหน้าใหม่'; return; }
                    if (!res.ok || !data || data.success === false) {
                        this.commentError = (data && data.message) || 'ส่งคอมเมนต์ไม่สำเร็จ กรุณาลองใหม่';
                        return;
                    }

                    this.body = '';
                    this.atBottom = true;
                    this.appendComments([data.data]);
                } catch (e) {
                    this.commentError = 'เชื่อมต่อไม่สำเร็จ กรุณาตรวจสอบอินเทอร์เน็ตแล้วลองใหม่';
                } finally {
                    this.sending = false;
                }
            },

            like() {
                if (this.status !== 'live') { return; }
                this.likes++;
                this.pendingLikes = Math.min(20, this.pendingLikes + 1);
                // รวมการกดรัวๆ เป็นคำขอเดียวทุก 1 วินาที
                if (this.likeTimer) { return; }
                this.likeTimer = setTimeout(async () => {
                    const count = this.pendingLikes;
                    this.pendingLikes = 0;
                    this.likeTimer = null;
                    try { await this.post(this.urls.like, { count: count }); } catch (e) { /* หัวใจหายได้ ไม่ต้องแจ้งผู้ใช้ */ }
                }, 1000);
            },

            async toggleNotify() {
                if (this.isGuest) { window.location.href = this.urls.login; return; }
                if (this.notifyBusy) { return; }
                this.notifyBusy = true;
                const want = !this.notifyLive;

                try {
                    const { res, data } = await this.post(this.urls.notify, { enabled: want });
                    if (res.status === 401) { window.location.href = this.urls.login; return; }
                    if (res.ok && data && data.success) {
                        this.notifyLive = !!data.data.notify_live;
                        this.toast(data.message, 'success');
                    } else {
                        this.toast((data && data.message) || 'ตั้งค่าแจ้งเตือนไม่สำเร็จ กรุณาลองใหม่', 'error');
                    }
                } catch (e) {
                    this.toast('เชื่อมต่อไม่สำเร็จ กรุณาลองใหม่', 'error');
                } finally {
                    this.notifyBusy = false;
                }
            },

            addToCart(product, button) {
                if (!product.is_buyable || !window.tpShop) { return; }
                window.tpShop.addToCart(product.id, 1, { button: button });
            },

            buyNow(product, button) {
                if (!product.is_buyable || !window.tpShop) { return; }
                window.tpShop.addToCart(product.id, 1, { button: button, redirect: this.urls.checkout });
            },

            toast(message, type) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { message: message, type: type || 'info' } }));
            },

            formatMoney(value) {
                return Number(value || 0).toLocaleString('th-TH', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
            },

            formatNumber(value) {
                return Number(value || 0).toLocaleString('th-TH');
            }
        };
    }
</script>
@endpush
