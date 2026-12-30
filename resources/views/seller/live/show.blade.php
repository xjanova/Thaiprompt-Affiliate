{{--
 | หลังร้าน: จัดการไลฟ์ 1 รายการ (ธีม V4)
 | ตัวแปรจาก Seller\LiveController@show:
 |   $live (LiveSession), $products (LivePresenter::products), $report (LivePresenter::report),
 |   $outputs (LivePresenter::output[]), $candidates (สินค้าของร้านที่ยังไม่อยู่ในไลฟ์),
 |   $rawPrices [product_id => ราคาไลฟ์ที่ร้านตั้ง] (ไม่ขึ้นกับว่าโควตาหมดหรือยัง),
 |   $comments (50 ล่าสุด), $bans (ผู้ถูกระงับคอมเมนต์ของร้าน), $maxProducts
 |
 | ⚠️ หน้านี้ไม่แสดงคีย์ส่งภาพ และไม่มีปุ่มเริ่มไลฟ์ — เริ่มออกอากาศจากแอปเท่านั้น
 --}}
@extends('layouts.seller-v4')

@section('title', $live->title)

@php
    $statusPills = [
        'live' => ['bad', '🔴 กำลังไลฟ์'],
        'scheduled' => ['info', 'ตั้งเวลาไว้'],
        'ended' => ['muted', 'จบแล้ว'],
        'cancelled' => ['muted', 'ยกเลิก'],
    ];
    [$tone, $statusLabel] = $statusPills[$live->status] ?? ['muted', $live->status];
    $finished = $live->isFinished();
    $outputStatus = ['pending' => 'กำลังเริ่ม', 'active' => 'กำลังส่งต่อ', 'stopped' => 'หยุดแล้ว', 'failed' => 'ไม่สำเร็จ'];
    $bannedIds = $bans->pluck('user_id')->map(fn ($id) => (int) $id)->all();
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-kit.header :title="$live->title" icon="🎥" crumb="ร้านค้า · ไลฟ์สด"
                         :subtitle="$live->isLive() ? 'กำลังออกอากาศ — ควบคุมไลฟ์จากแอปได้เต็มรูปแบบ หน้านี้ใช้ดูแลสินค้าและคอมเมนต์' : null">
        <x-seller-kit.pill :tone="$tone">{{ $statusLabel }}</x-seller-kit.pill>
        <a href="{{ route('live.show', $live->id) }}" target="_blank" rel="noopener" class="tp-btn tp-btn-sm" data-tour="shop.live-show.public">👁️ ดูหน้าลูกค้า</a>
        <a href="{{ route('seller.live.index') }}" class="tp-btn tp-btn-sm">← ไลฟ์ทั้งหมด</a>
        @if(! $finished)
            <form method="POST" action="{{ route('seller.live.end', $live->id) }}"
                  onsubmit="return confirm(@js($live->isLive() ? 'จบไลฟ์นี้เลยใช่ไหม? คนดูจะหลุดทันที และราคาไลฟ์จะสิ้นสุด' : 'ยกเลิกไลฟ์นี้ใช่ไหม? ยกเลิกแล้วเปิดกลับไม่ได้'));">
                @csrf
                <button type="submit" class="tp-btn tp-btn-sm" style="color:var(--tp-bad, #d9534f);" data-tour="shop.live-show.end">
                    {{ $live->isLive() ? '⏹ จบไลฟ์' : '✖ ยกเลิกไลฟ์' }}
                </button>
            </form>
        @endif
    </x-seller-kit.header>

    <x-seller-kit.errors />

    @if($live->isScheduled())
        <div class="tp-card" role="status" data-tour="shop.live-show.howto" style="padding:14px 18px; border-left:4px solid var(--accent1); font-size:13px; line-height:1.7;">
            <strong>พร้อมแล้วเริ่มไลฟ์จากแอป</strong> — เปิดแอป Thaiprompt › ร้าน e-commerce ของฉัน › ไลฟ์สด แล้วเลือกไลฟ์นี้เพื่อเริ่มออกอากาศ
        </div>
    @endif

    {{-- รายงาน --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:14px;" data-tour="shop.live-show.report">
        <x-seller-kit.stat label="ยอดขายจากไลฟ์" :value="'฿'.number_format((float) $report['sales_amount'], 2)" icon="💰" tone="gold"
                           :hint="$report['waiting_orders_count'] > 0 ? 'รอชำระอีก ฿'.number_format((float) $report['waiting_sales_amount'], 2) : 'เฉพาะที่ชำระแล้ว'" />
        <x-seller-kit.stat label="ออเดอร์" :value="number_format((int) $report['orders_count'])" icon="🧾" tone="ok"
                           :hint="number_format((int) $report['units_sold']).' ชิ้น · '.number_format((int) $report['buyers_count']).' ผู้ซื้อ'" />
        <x-seller-kit.stat label="คนดูทั้งหมด" :value="number_format((int) $report['total_viewers'])" icon="👁️" tone="info"
                           :hint="'สูงสุดพร้อมกัน '.number_format((int) $report['peak_viewers'])" />
        <x-seller-kit.stat label="คนดูที่ซื้อ" :value="number_format((float) $report['conversion_rate'], 1).'%'" icon="🎯" tone="violet"
                           hint="ผู้ซื้อ ÷ คนดูทั้งหมด" />
        <x-seller-kit.stat label="ถูกใจ / คอมเมนต์" :value="number_format((int) $report['likes_count']).' / '.number_format((int) $report['comments_count'])" icon="❤️" tone="bad" />
        <x-seller-kit.stat label="ระยะเวลา" :value="number_format((int) $report['duration_minutes']).' นาที'" icon="⏱️" tone="muted"
                           :hint="(float) $report['restream_fee'] > 0 ? 'ค่าส่งต่อ ฿'.number_format((float) $report['restream_fee'], 2) : null" />
    </div>

    {{-- สินค้าในไลฟ์ --}}
    <div class="tp-card" style="display:flex; flex-direction:column; gap:14px;" data-tour="shop.live-show.products">
        <div style="display:flex; justify-content:space-between; align-items:baseline; gap:10px; flex-wrap:wrap;">
            <div style="font-size:15px; font-weight:800;">🛍️ สินค้าในไลฟ์ <span class="tp-num" style="color:var(--ink2); font-weight:600;">({{ count($products) }}/{{ $maxProducts }})</span></div>
            <div style="font-size:11.5px; color:var(--ink2);">ราคาไลฟ์ใช้ได้เฉพาะตอนกำลังไลฟ์ และต้องถูกกว่าราคาปกติ</div>
        </div>

        @forelse($products as $item)
            <div class="tp-inset-sm" style="border-radius:14px; padding:12px; display:flex; flex-direction:column; gap:10px;">
                <div style="display:flex; gap:12px; align-items:center;">
                    @if($item['image'])
                        <img src="{{ $item['image'] }}" alt="" loading="lazy" style="width:52px; height:52px; border-radius:12px; object-fit:cover; flex:none;">
                    @endif
                    <div style="min-width:0; flex:1;">
                        <div style="font-weight:700; font-size:13.5px; overflow-wrap:anywhere;">
                            @if($item['is_pinned'])<span title="ปักหมุดอยู่">📌</span> @endif{{ $item['name'] }}
                        </div>
                        <div style="font-size:12px; color:var(--ink2); margin-top:2px;">
                            ราคาปกติ <span class="tp-num">฿{{ number_format((float) $item['price'], 2) }}</span>
                            · ขายในราคาไลฟ์แล้ว <span class="tp-num">{{ number_format((int) $item['sold_qty']) }}</span>
                            @if($item['quota'])/ <span class="tp-num">{{ number_format((int) $item['quota']) }}</span>@endif
                            @if($item['stock'] !== null) · สต๊อก <span class="tp-num">{{ number_format((int) $item['stock']) }}</span>@endif
                            @unless($item['is_buyable']) · <span style="color:var(--tp-bad, #d9534f); font-weight:700;">ขายไม่ได้ตอนนี้</span>@endunless
                        </div>
                    </div>
                </div>

                @if(! $finished)
                    <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;" @if($loop->first) data-tour="shop.live-show.item" @endif>
                        <form method="POST" action="{{ route('seller.live.products.save', $live->id) }}" style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; flex:1 1 320px;">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ (int) $item['id'] }}">
                            <label style="font-size:11.5px; font-weight:700; flex:1 1 110px;">ราคาไลฟ์ (฿)
                                <input type="number" name="live_price" step="0.01" min="0.01" class="tp-input tp-num" style="margin-top:4px;"
                                       value="{{ $rawPrices[$item['id']] ?? '' }}" placeholder="ราคาปกติ">
                            </label>
                            <label style="font-size:11.5px; font-weight:700; flex:1 1 90px;">จำนวนราคาไลฟ์
                                <input type="number" name="quota" min="1" step="1" class="tp-input tp-num" style="margin-top:4px;"
                                       value="{{ $item['quota'] ?? '' }}" placeholder="ไม่จำกัด">
                            </label>
                            <label style="font-size:11.5px; font-weight:700; flex:1 1 90px;">จำกัดต่อคน
                                <input type="number" name="per_buyer_limit" min="1" max="999" step="1" class="tp-input tp-num" style="margin-top:4px;"
                                       value="{{ $item['per_buyer_limit'] ?? '' }}" placeholder="ไม่จำกัด">
                            </label>
                            <button type="submit" class="tp-btn tp-btn-sm">บันทึก</button>
                        </form>

                        <form method="POST" action="{{ route('seller.live.pin', $live->id) }}">
                            @csrf
                            @unless($item['is_pinned'])
                                <input type="hidden" name="product_id" value="{{ (int) $item['id'] }}">
                            @endunless
                            <button type="submit" class="tp-btn tp-btn-sm">{{ $item['is_pinned'] ? 'เลิกปัก' : '📌 ปักหมุด' }}</button>
                        </form>

                        <form method="POST" action="{{ route('seller.live.products.destroy', [$live->id, $item['id']]) }}"
                              onsubmit="return confirm(@js('นำ "'.$item['name'].'" ออกจากไลฟ์ใช่ไหม?'));">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tp-btn tp-btn-sm" style="color:var(--tp-bad, #d9534f);">นำออก</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <x-seller-kit.empty icon="🛍️" title="ยังไม่มีสินค้าในไลฟ์" text="เพิ่มสินค้าที่จะขายในไลฟ์นี้ ลูกค้ากดใส่ตะกร้าได้จากหน้าไลฟ์โดยไม่ต้องออกจากห้อง" />
        @endforelse

        @if(! $finished)
            @if($candidates->isNotEmpty() && count($products) < $maxProducts)
                <form method="POST" action="{{ route('seller.live.products.save', $live->id) }}" data-tour="shop.live-show.add"
                      style="display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; border-top:1px dashed var(--sd, rgba(0,0,0,.12)); padding-top:14px;">
                    @csrf
                    <label style="font-size:11.5px; font-weight:700; flex:2 1 220px;">เพิ่มสินค้า
                        <select name="product_id" required class="tp-input" style="margin-top:4px;">
                            <option value="">— เลือกสินค้าของร้าน —</option>
                            @foreach($candidates as $candidate)
                                <option value="{{ (int) $candidate->id }}" @selected((int) old('product_id') === (int) $candidate->id)>
                                    {{ \Illuminate\Support\Str::limit($candidate->name, 60) }} (฿{{ number_format((float) $candidate->price, 2) }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label style="font-size:11.5px; font-weight:700; flex:1 1 110px;">ราคาไลฟ์ (฿)
                        <input type="number" name="live_price" step="0.01" min="0.01" class="tp-input tp-num" style="margin-top:4px;" placeholder="ราคาปกติ">
                    </label>
                    <label style="font-size:11.5px; font-weight:700; flex:1 1 90px;">จำนวนราคาไลฟ์
                        <input type="number" name="quota" min="1" step="1" class="tp-input tp-num" style="margin-top:4px;" placeholder="ไม่จำกัด">
                    </label>
                    <label style="font-size:11.5px; font-weight:700; flex:1 1 90px;">จำกัดต่อคน
                        <input type="number" name="per_buyer_limit" min="1" max="999" step="1" class="tp-input tp-num" style="margin-top:4px;" placeholder="ไม่จำกัด">
                    </label>
                    <button type="submit" class="tp-btn tp-btn-primary">＋ เพิ่ม</button>
                </form>
            @elseif(count($products) >= $maxProducts)
                <div style="font-size:12px; color:var(--ink2);">ใส่สินค้าครบ {{ $maxProducts }} รายการแล้ว</div>
            @elseif(count($products) === 0)
                <div style="font-size:12px; color:var(--ink2);">ร้านยังไม่มีสินค้าที่เปิดขาย — <a href="{{ route('seller.products.create') }}" style="color:var(--deep1); font-weight:700;">เพิ่มสินค้า</a></div>
            @endif
        @endif
    </div>

    {{-- การส่งต่อของไลฟ์นี้ --}}
    @if(count($outputs) > 0)
        <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;">
            <div style="font-size:15px; font-weight:800;">📡 การส่งต่อไปแพลตฟอร์มอื่น</div>
            @foreach($outputs as $output)
                <div class="tp-inset-sm" style="border-radius:12px; padding:10px 12px; display:flex; flex-wrap:wrap; justify-content:space-between; gap:8px; font-size:12.5px;">
                    <span style="font-weight:700;">{{ $output['label'] }}</span>
                    <span style="color:var(--ink2);">
                        {{ $outputStatus[$output['status']] ?? $output['status'] }}
                        @if($output['billed_minutes'] > 0) · คิดเงิน <span class="tp-num">{{ number_format($output['billed_minutes']) }}</span> นาที = <span class="tp-num">฿{{ number_format($output['fee_amount'], 2) }}</span>@endif
                        @if($output['error']) · <span style="color:var(--tp-bad, #d9534f);">{{ $output['error'] }}</span>@endif
                    </span>
                </div>
            @endforeach
        </div>
    @endif

    {{-- รายละเอียด --}}
    @if(! $finished)
        <div data-tour="shop.live-show.details">
            <div style="font-size:15px; font-weight:800; margin-bottom:10px;">📝 รายละเอียดไลฟ์</div>
            @include('seller.live.partials.form', [
                'live' => $live,
                'action' => route('seller.live.update', $live->id),
                'method' => 'PUT',
                'submitLabel' => 'บันทึกรายละเอียด',
            ])
        </div>
    @endif

    {{-- คอมเมนต์ --}}
    <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;" data-tour="shop.live-show.comments">
        <div style="font-size:15px; font-weight:800;">💬 คอมเมนต์ล่าสุด</div>
        @forelse($comments as $comment)
            <div class="tp-inset-sm" style="border-radius:12px; padding:10px 12px; display:flex; flex-wrap:wrap; gap:8px; align-items:center; {{ $comment->is_hidden ? 'opacity:.55;' : '' }}">
                <div style="min-width:0; flex:1 1 220px; font-size:13px;">
                    <span style="font-weight:700;">{{ $comment->user?->name ?? 'ผู้ใช้' }}</span>
                    @if($comment->is_seller)<x-seller-kit.pill tone="gold">ร้าน</x-seller-kit.pill>@endif
                    @if($comment->is_hidden)<x-seller-kit.pill tone="muted">ซ่อนแล้ว</x-seller-kit.pill>@endif
                    <span style="color:var(--ink2); font-size:11.5px;" class="tp-num">· {{ $comment->created_at?->format('H:i') }}</span>
                    <div style="overflow-wrap:anywhere; margin-top:2px;">{{ $comment->body }}</div>
                </div>
                @if(! $comment->is_hidden)
                    <form method="POST" action="{{ route('seller.live.comments.hide', [$live->id, $comment->id]) }}">
                        @csrf
                        <button type="submit" class="tp-btn tp-btn-sm">ซ่อน</button>
                    </form>
                @endif
                @if(! $comment->is_seller && ! in_array((int) $comment->user_id, $bannedIds, true))
                    <form method="POST" action="{{ route('seller.live.bans.store', $live->id) }}"
                          onsubmit="return confirm('ระงับผู้ใช้นี้ไม่ให้คอมเมนต์ในไลฟ์ของร้านใช่ไหม?');">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ (int) $comment->user_id }}">
                        <button type="submit" class="tp-btn tp-btn-sm" style="color:var(--tp-bad, #d9534f);">ระงับผู้ใช้</button>
                    </form>
                @endif
            </div>
        @empty
            <div style="font-size:12.5px; color:var(--ink2);">ยังไม่มีคอมเมนต์</div>
        @endforelse
    </div>

    @if($bans->isNotEmpty())
        <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;">
            <div style="font-size:15px; font-weight:800;">🚫 ผู้ใช้ที่ถูกระงับคอมเมนต์ (ทุกไลฟ์ของร้าน)</div>
            @foreach($bans as $ban)
                <div class="tp-inset-sm" style="border-radius:12px; padding:8px 12px; display:flex; justify-content:space-between; align-items:center; gap:8px; font-size:13px;">
                    <span style="overflow-wrap:anywhere;">{{ $ban->user?->name ?? 'ผู้ใช้ #'.$ban->user_id }}</span>
                    <form method="POST" action="{{ route('seller.live.bans.destroy', $ban->user_id) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="tp-btn tp-btn-sm">ยกเลิกระงับ</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
