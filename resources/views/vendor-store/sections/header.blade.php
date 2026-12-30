{{--
 | ส่วนหัวร้าน V5 — หน้าตาตามเทมเพลต (Royal Night ปกเต็ม+แผงกระจก · Fresh Cream การ์ดขาวลอย · Gallery Minimal ตัวอักษรใหญ่)
 | ใช้ร่วม: หน้าร้านจริง + หน้าตัวอย่างของผู้ขาย (ผ่าน vendor-store.partials.storefront)
 | ตัวแปร: $store, $layoutSettings, $stats, $isFollowing, $contact, $template, $isPreview
 |
 | ปุ่ม "ติดตาม" เรียก POST user.interactions.stores.follow (ต้องล็อกอิน — ผู้เยี่ยมชมถูกพาไปหน้าเข้าสู่ระบบ)
 --}}
@php
    $vhPreview = (bool) ($isPreview ?? false);
    $vhCover = \App\Support\Shop\StoreTheme::image($layoutSettings->header_image)
        ?: \App\Services\Shop\ShopPresenter::imageUrl($store->store_banner ?? null);
    $vhLogo = \App\Services\Shop\ShopPresenter::imageUrl($store->store_logo ?? null);
    $vhHeight = max(200, min(480, (int) ($layoutSettings->header_height ?? 300)));
    $vhSocialMap = ['facebook' => 'fa-facebook', 'line' => 'fa-line', 'instagram' => 'fa-instagram', 'tiktok' => 'fa-tiktok', 'youtube' => 'fa-youtube'];
    $vhSocial = [];
    if ($layoutSettings->show_social_links && is_array($layoutSettings->social_links)) {
        foreach ($vhSocialMap as $net => $icon) {
            $raw = trim((string) ($layoutSettings->social_links[$net] ?? ''));
            if ($raw === '') {
                continue;
            }
            $link = $net === 'line' && ! preg_match('#^https?://#i', $raw)
                ? 'https://line.me/R/ti/p/'.rawurlencode(ltrim($raw, '@'))
                : \App\Support\Shop\StoreTheme::url($raw);
            if ($link) {
                $vhSocial[$net] = ['href' => $link, 'icon' => $icon];
            }
        }
    }
    $vhExpress = $store instanceof \App\Models\VendorStore && app(\App\Services\Shop\ExpressDeliveryService::class)->offeredBy($store);
    $vhFollowers = (int) ($stats['followers'] ?? 0);
    $vhFollowUrl = (! $vhPreview && $store instanceof \App\Models\VendorStore && \Illuminate\Support\Facades\Route::has('user.interactions.stores.follow'))
        ? route('user.interactions.stores.follow', $store)
        : null;
    $vhLoginUrl = \Illuminate\Support\Facades\Route::has('login') ? route('login', ['redirect' => request()->fullUrl()]) : '#';
    // เจ้าของร้านดูหน้าร้านตัวเอง = ไม่มีปุ่มติดตาม (พรีวิวใน Store Builder ยังแสดงให้เห็นหน้าตาที่ลูกค้าเห็น)
    $vhOwnStore = ! $vhPreview && $store instanceof \App\Models\VendorStore && auth()->check() && (int) auth()->id() === (int) $store->user_id;
@endphp

<section class="sf-wrap" style="padding-top:20px;">
    <div class="sf5-head" style="--sf5-head-h: {{ $vhHeight }}px;" data-tour="order.store.header">
        @if($vhCover)
            <img class="sf5-cover" src="{{ $vhCover }}" alt="" aria-hidden="true" onerror="this.remove()">
        @endif
        {{-- ลายตกแต่งของเทมเพลต (มุมกรอบ + แถบขอบ) — CSS เลือกภาพ/ซ่อนตามเทมเพลต --}}
        <i class="sf5-orn sf5-orn-tl" aria-hidden="true"></i>
        <i class="sf5-orn sf5-orn-tr" aria-hidden="true"></i>
        <i class="sf5-orn sf5-orn-band" aria-hidden="true"></i>

        <div class="sf5-head-body"
             x-data="{ following: @js((bool) ($isFollowing ?? false)), count: {{ $vhFollowers }}, busy: false,
                       async toggle() {
                           @if($vhPreview)
                               return;
                           @elseif(! auth()->check() || ! $vhFollowUrl)
                               window.location.href = @js($vhLoginUrl); return;
                           @else
                               if (this.busy) return; this.busy = true;
                               try {
                                   const r = await fetch(@js($vhFollowUrl), { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' } });
                                   const d = await r.json().catch(() => ({}));
                                   if (r.ok && d.success) { this.following = !!d.following; this.count = Number(d.count ?? this.count); window.tpShop?.notify?.(d.message || 'บันทึกแล้ว'); }
                                   else { window.tpShop?.notify?.(d.message || 'ติดตามร้านไม่สำเร็จ ลองใหม่อีกครั้ง', 'error'); }
                               } catch (e) { window.tpShop?.notify?.('เชื่อมต่อไม่สำเร็จ ลองใหม่อีกครั้ง', 'error'); }
                               finally { this.busy = false; }
                           @endif
                       } }">
            @if($layoutSettings->show_store_logo)
                <span class="sf5-logo">
                    @if($vhLogo)
                        <img src="{{ $vhLogo }}" alt="{{ $store->store_name }}" onerror="this.replaceWith(document.createTextNode('🏪'))">
                    @else
                        🏪
                    @endif
                </span>
            @endif

            <div style="flex:1; min-width:min(100%, 240px);">
                <div style="display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
                    @if($layoutSettings->show_store_name)
                        {{-- 🏅 สีชื่อ + ป้ายเกียรติยศของเจ้าของร้าน (ไม่มี = ชื่อเดิม) --}}
                        <h1 class="sf5-name"><x-gifts.decorated-name :name="$store->store_name" :user-id="$store->user_id" /></h1>
                    @endif
                    @if($store->is_verified ?? false)
                        <span class="sf5-verified"><img class="sf5-badge-ic" src="{{ \App\Support\Shop\CategoryIcons::section('verified', $template['key'] ?? null) }}" alt="" width="22" height="22" loading="lazy" decoding="async"> ร้านค้ายืนยันแล้ว</span>
                    @endif
                </div>
                @if($layoutSettings->show_store_description && ($store->store_description ?? null))
                    <p class="sf5-desc" style="margin:8px 0 0; font-size:clamp(13.5px, 1.6vw, 15.5px); line-height:1.6; max-width:680px;">{{ \Illuminate\Support\Str::limit($store->store_description, 160) }}</p>
                @endif
                @if($layoutSettings->show_store_stats)
                    <div class="sf5-meta" style="margin-top:12px;">
                        @if(($stats['rating_count'] ?? 0) > 0)
                            <span><i class="fas fa-star" style="color:var(--sf-star, #e6b347);"></i> <b>{{ number_format((float) ($stats['rating'] ?? 0), 1) }}</b> ({{ number_format((int) $stats['rating_count']) }} รีวิว)</span>
                        @endif
                        <span><i class="fas fa-user-group"></i> <b x-text="count.toLocaleString('th-TH')">{{ number_format($vhFollowers) }}</b> ผู้ติดตาม</span>
                        <span><i class="fas fa-box"></i> {{ number_format((int) ($stats['total_products'] ?? 0)) }} สินค้า</span>
                        @if((int) ($stats['total_sales'] ?? 0) > 0)
                            <span><i class="fas fa-bag-shopping"></i> ขายแล้ว {{ number_format((int) $stats['total_sales']) }}</span>
                        @endif
                        @if($vhExpress)
                            <span><img class="sf5-badge-ic" src="{{ \App\Support\Shop\CategoryIcons::section('shipping', $template['key'] ?? null) }}" alt="" width="22" height="22" loading="lazy" decoding="async"> ส่งของด่วน</span>
                        @endif
                    </div>
                @endif
            </div>

            <div class="sf5-actions" data-tour="order.store.actions">
                @unless($vhOwnStore)
                <button type="button" class="sf5-btn" :class="following ? 'sf5-btn-line' : 'sf5-btn-solid'" @click="toggle()" :disabled="busy">
                    <i class="fas" :class="following ? 'fa-check' : 'fa-plus'"></i>
                    <span x-text="following ? 'ติดตามแล้ว' : 'ติดตาม'">ติดตาม</span>
                </button>
                @endunless
                {{-- 📞 โทรสอบถามผ่านระบบ (ไม่ใช้เบอร์โทร) — หน้าตัวอย่างของผู้ขายไม่ต้องมี --}}
                @if(! $vhPreview && $store instanceof \App\Models\VendorStore)
                    <x-shop.call-button :shop="$store" btn="sf5-btn sf5-btn-line" />
                @endif
                @if($contact ?? null)
                    <a class="sf5-btn sf5-btn-line" href="{{ $vhPreview ? '#' : $contact['href'] }}" @if(! $vhPreview && str_starts_with($contact['href'], 'http')) target="_blank" rel="noopener nofollow" @endif>
                        <i class="{{ $contact['icon'] }}"></i> {{ $contact['label'] }}
                    </a>
                @endif
                @foreach($vhSocial as $net => $s)
                    @continue($net === 'line' && ($contact['icon'] ?? '') === 'fab fa-line')
                    <a class="sf5-btn sf5-btn-line" style="width:44px; padding:0;" href="{{ $vhPreview ? '#' : $s['href'] }}" @if(! $vhPreview) target="_blank" rel="noopener nofollow" @endif aria-label="{{ $net }}">
                        <i class="fab {{ $s['icon'] }}"></i>
                    </a>
                @endforeach
            </div>
        </div>
    </div>
</section>
