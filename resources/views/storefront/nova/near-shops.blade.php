{{--
 | การ์ดร้านที่เปิดอยู่ใกล้คุณ (แถวบนของ "ใกล้บ้านคุณ" หน้าแรก) — เรนเดอร์จาก FreshMarket\NearMeController@feed
 | $shops = FreshMarketShopPresenceService::nearbyShops() · โฆษณาต้องมีป้ายเสมอ (คีย์ recommend)
 --}}
@foreach($shops as $shop)
    @php
        $nsClose = $shop['presence']['closes_at'] ?? null;
        $nsRecommend = $shop['recommend'] ?? null;
        $nsImage = $shop['shop_image'] ?: ($shop['top_items'][0]['image_url'] ?? null);
    @endphp
    <a href="{{ $shop['url'] ?: route('taladsod.seller', $shop['id']) }}" class="hm-nshop">
        <span class="hm-nshop__img" aria-hidden="true">
            @if($nsImage)
                <img src="{{ $nsImage }}" alt="" width="84" height="84" loading="lazy" decoding="async">
            @else
                {{ \App\Support\TaladsodWebUi::initial($shop['shop_name'] ?? '') }}
            @endif
        </span>
        <span class="hm-nshop__txt">
            @if($nsRecommend)
                <span class="hm-nshop__why{{ $nsRecommend['type'] === 'ad' ? ' is-ad' : '' }}">{{ $nsRecommend['label'] }}</span>
            @endif
            <b>{{ $shop['shop_name'] ?: 'ร้านตลาดไทยพร้อม' }}</b>
            <span class="hm-nshop__meta"><i class="fas fa-location-dot" aria-hidden="true"></i> ห่าง {{ \App\Support\TaladsodWebUi::distance($shop['distance_km']) }}</span>
            <span class="hm-nshop__meta">
                <span class="hm-nshop__open">เปิดอยู่</span>
                @if($nsClose) ถึง {{ \App\Support\TaladsodWebUi::time($nsClose) }} น.@endif
                @if($shop['rating_count'] > 0) <i class="fas fa-star" aria-hidden="true"></i> {{ number_format($shop['rating_average'], 1) }} ({{ number_format($shop['rating_count']) }})@endif
            </span>
        </span>
    </a>
@endforeach
