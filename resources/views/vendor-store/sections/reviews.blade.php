{{--
 | รีวิวร้าน (V5) — สรุปคะแนน + รีวิวล่าสุดที่อนุมัติแล้ว (ชื่อลูกค้าแสดงแบบย่อ)
 | ตัวแปร: $reviews ['stats' => StoreRating::getStoreStats, 'items' => array จาก reviewCard], $isPreview
 --}}
@php
    $vrStats = $reviews['stats'] ?? ['average' => 0, 'total' => 0, 'distribution_percent' => []];
    $vrItems = $reviews['items'] ?? [];
    $vrTotal = (int) ($vrStats['total'] ?? 0);
@endphp

@if($vrTotal > 0)
    <section class="sf-wrap sf-section">
        <div class="sf-section-h">
            <h2 class="sf-title"><img class="sf5-sec-ic" src="{{ \App\Support\Shop\CategoryIcons::section('reviews', $template['key'] ?? null) }}" alt="" width="34" height="34" loading="lazy" decoding="async"> รีวิวร้าน</h2>
        </div>
        <div class="sf5-rev" data-tour="order.store.reviews">
            <div class="sf5-rev-sum">
                <div class="sf5-rev-avg">{{ number_format((float) ($vrStats['average'] ?? 0), 1) }}</div>
                <div style="margin:6px 0 4px; color:var(--sf-star, #e6b347); letter-spacing:2px;" aria-hidden="true">
                    @for($s = 1; $s <= 5; $s++){{ $s <= round((float) ($vrStats['average'] ?? 0)) ? '★' : '☆' }}@endfor
                </div>
                <div style="font-size:12.5px; color:var(--ink2); margin-bottom:14px;">จาก {{ number_format($vrTotal) }} รีวิว</div>
                <div style="display:flex; flex-direction:column; gap:6px;">
                    @for($s = 5; $s >= 1; $s--)
                        @php $pct = (float) ($vrStats['distribution_percent'][$s] ?? 0); @endphp
                        <div class="sf5-rev-bar"><span>{{ $s }}★</span><b><i style="width:{{ max(0, min(100, $pct)) }}%;"></i></b><span>{{ (int) round($pct) }}%</span></div>
                    @endfor
                </div>
            </div>
            @if($vrItems !== [])
                <div class="sf5-rev-list">
                    @foreach($vrItems as $review)
                        <article class="sf5-rev-card">
                            <div style="display:flex; align-items:center; gap:10px;">
                                <span style="width:36px; height:36px; flex:none; border-radius:50%; display:grid; place-items:center; font-weight:800; color:var(--on-accent, #fff); background:var(--store-a);">{{ mb_substr($review['name'], 0, 1) }}</span>
                                <div style="min-width:0;">
                                    <div style="font-weight:700; font-size:13.5px; color:var(--ink);">{{ $review['name'] }}</div>
                                    <div style="font-size:12px; color:var(--sf-star, #e6b347);">
                                        @for($s = 1; $s <= 5; $s++){{ $s <= $review['rating'] ? '★' : '☆' }}@endfor
                                        @if($review['verified'])<span style="color:var(--sf-ok, #23996a); margin-left:6px;"><i class="fas fa-circle-check"></i> ซื้อจริง</span>@endif
                                    </div>
                                </div>
                            </div>
                            <p>{{ \Illuminate\Support\Str::limit($review['comment'], 280) }}</p>
                            @if($review['seller_response'])
                                <div class="sf5-rev-reply"><b>ร้านตอบกลับ:</b> {{ \Illuminate\Support\Str::limit($review['seller_response'], 200) }}</div>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@elseif($isPreview ?? false)
    <section class="sf-wrap sf-section"><div class="sf-empty-hint"><i class="fas fa-comment-dots"></i> ยังไม่มีรีวิวร้าน — ส่วนนี้จะแสดงเมื่อลูกค้าให้คะแนนร้านแล้ว</div></section>
@endif
