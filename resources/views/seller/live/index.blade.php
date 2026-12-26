{{--
 | หลังร้าน: รายการไลฟ์สดของร้าน (ธีม V4)
 | ตัวแปรจาก Seller\LiveController@index: $sessions (paginate), $stats, $liveEnabled, $storeAllowed, $maxDuration
 --}}
@extends('layouts.seller-v4')

@section('title', 'ไลฟ์สดขายของ')

@php
    $statusPills = [
        'live' => ['bad', '🔴 กำลังไลฟ์'],
        'scheduled' => ['info', 'ตั้งเวลาไว้'],
        'ended' => ['muted', 'จบแล้ว'],
        'cancelled' => ['muted', 'ยกเลิก'],
    ];
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <x-seller-kit.header title="ไลฟ์สดขายของ" icon="🎥" crumb="ร้านค้า · ไลฟ์สด"
                         subtitle="เตรียมไลฟ์ เลือกสินค้า ตั้งราคาไลฟ์ได้ที่นี่ — กดเริ่มออกอากาศจากแอป Thaiprompt บนมือถือ">
        <a href="{{ route('seller.live.restream') }}" class="tp-btn tp-btn-sm" data-tour="shop.live.restream">📡 ส่งต่อไป Facebook / YouTube / TikTok</a>
        @if($liveEnabled && $storeAllowed)
            <a href="{{ route('seller.live.create') }}" class="tp-btn tp-btn-primary" data-tour="shop.live.create">＋ สร้างไลฟ์</a>
        @endif
    </x-seller-kit.header>

    @if(! $liveEnabled)
        <div data-tour="shop.live.notice" class="tp-card" role="status" style="padding:14px 18px; border-left:4px solid var(--tp-warn, #d9a441); font-size:13px; line-height:1.7;">
            <strong>ระบบไลฟ์สดยังไม่เปิดให้บริการ</strong> — เมื่อเปิดแล้วร้านจะสร้างไลฟ์ได้จากหน้านี้และจากแอป
        </div>
    @elseif(! $storeAllowed)
        <div data-tour="shop.live.notice" class="tp-card" role="status" style="padding:14px 18px; border-left:4px solid var(--tp-warn, #d9a441); font-size:13px; line-height:1.7;">
            <strong>ร้านของคุณยังไม่ได้รับสิทธิ์ไลฟ์สด</strong> — ช่วงนี้เปิดให้เฉพาะร้านที่ได้รับเชิญ กรุณาติดต่อทีมงาน
        </div>
    @endif

    <div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:14px;" data-tour="shop.live.stats">
        <x-seller-kit.stat label="ไลฟ์ทั้งหมด" :value="number_format((int) $stats['total'])" icon="🎥" tone="info" />
        <x-seller-kit.stat label="ตั้งเวลาไว้" :value="number_format((int) $stats['scheduled'])" icon="🗓️" tone="violet" />
        <x-seller-kit.stat label="ไลฟ์จบแล้ว" :value="number_format((int) $stats['ended'])" icon="✅" tone="ok" />
        <x-seller-kit.stat label="ยอดขายจากไลฟ์" :value="'฿'.number_format((float) $stats['sales'], 2)" icon="💰" tone="gold" />
    </div>

    @if($sessions->count() > 0)
        <div style="display:grid; grid-template-columns:repeat(auto-fill,minmax(290px,1fr)); gap:16px;" data-tour="shop.live.list">
            @foreach($sessions as $session)
                @php [$tone, $label] = $statusPills[$session->status] ?? ['muted', $session->status]; @endphp
                <a href="{{ route('seller.live.show', $session->id) }}" class="tp-card tp-card-hover"
                   style="display:flex; flex-direction:column; gap:10px; text-decoration:none; color:inherit;">
                    <div style="display:flex; justify-content:space-between; gap:10px; align-items:flex-start;">
                        <div style="font-weight:800; font-size:14.5px; overflow-wrap:anywhere; min-width:0;">{{ $session->title }}</div>
                        <x-seller-kit.pill :tone="$tone">{{ $label }}</x-seller-kit.pill>
                    </div>
                    <div style="font-size:12.5px; color:var(--ink2); line-height:1.7;">
                        @if($session->isLive())
                            เริ่ม {{ $session->started_at?->format('d/m/Y H:i') }} · คนดูตอนนี้ <span class="tp-num">{{ number_format((int) $session->viewer_count) }}</span>
                        @elseif($session->isScheduled())
                            {{ $session->scheduled_at ? 'นัดไลฟ์ '.$session->scheduled_at->format('d/m/Y H:i') : 'ยังไม่ได้ตั้งเวลา' }}
                        @else
                            {{ ($session->ended_at ?? $session->updated_at)?->format('d/m/Y H:i') }}
                            · คนดูสูงสุด <span class="tp-num">{{ number_format((int) $session->peak_viewers) }}</span>
                        @endif
                    </div>
                    <div style="display:flex; flex-wrap:wrap; gap:6px; font-size:12px; color:var(--ink2);">
                        <span>👁️ <span class="tp-num">{{ number_format((int) $session->total_viewers) }}</span></span>
                        <span>❤️ <span class="tp-num">{{ number_format((int) $session->likes_count) }}</span></span>
                        <span>💬 <span class="tp-num">{{ number_format((int) $session->comments_count) }}</span></span>
                        <span>{{ $session->ingest_mode === 'whip' ? 'กล้องในแอป (หน่วงต่ำ)' : 'RTMPS (อัดเก็บ + ส่งต่อได้)' }}</span>
                    </div>
                </a>
            @endforeach
        </div>

        <div>{{ $sessions->links() }}</div>
    @else
        <div class="tp-card">
            <x-seller-kit.empty icon="🎥" title="ยังไม่มีไลฟ์"
                                text="สร้างไลฟ์แรกของร้าน เลือกสินค้าและตั้งราคาพิเศษเฉพาะช่วงไลฟ์ แล้วกดเริ่มจากแอปบนมือถือ (ไลฟ์ได้ครั้งละไม่เกิน {{ number_format($maxDuration) }} นาที)">
                @if($liveEnabled && $storeAllowed)
                    <a href="{{ route('seller.live.create') }}" class="tp-btn tp-btn-primary" style="margin-top:14px;">＋ สร้างไลฟ์</a>
                @endif
            </x-seller-kit.empty>
        </div>
    @endif
</div>
@endsection
