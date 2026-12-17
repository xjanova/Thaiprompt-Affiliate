{{--
 | การ์ดไลฟ์ 1 ใบ (หน้ารวมไลฟ์)
 | ตัวแปร: $card = ผลจาก LivePresenter::card() · $badge = live | upcoming | replay
 --}}
@php
    $cardBadge = $badge ?? 'live';
    $cardWhen = ! empty($card['scheduled_at']) ? \Illuminate\Support\Carbon::parse($card['scheduled_at'])->timezone('Asia/Bangkok') : null;
@endphp
<a href="{{ $card['url'] }}"
   class="group flex flex-col overflow-hidden rounded-[22px] bg-[var(--surf)] shadow-[var(--card-shadow-sm)] transition hover:-translate-y-0.5 hover:shadow-[var(--card-shadow-hover)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--accent1)]">
    <div class="relative aspect-[4/3] w-full overflow-hidden bg-[var(--sd)]">
        @if(! empty($card['cover_image']))
            <img src="{{ $card['cover_image'] }}" alt="" loading="lazy" class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
        @else
            <div class="flex h-full w-full items-center justify-center text-4xl" aria-hidden="true">🎥</div>
        @endif

        @if($cardBadge === 'live')
            <span class="absolute left-3 top-3 inline-flex items-center gap-1.5 rounded-full bg-red-600 px-2.5 py-1 text-xs font-bold text-white shadow">
                <span class="h-2 w-2 animate-pulse rounded-full bg-white"></span> สด
            </span>
            <span class="absolute right-3 top-3 rounded-full bg-black/60 px-2.5 py-1 text-xs font-semibold text-white">
                <i class="fas fa-eye" aria-hidden="true"></i> {{ number_format($card['viewer_count']) }}
            </span>
        @elseif($cardBadge === 'upcoming')
            <span class="absolute left-3 top-3 rounded-full bg-black/65 px-2.5 py-1 text-xs font-semibold text-white">
                <i class="far fa-clock" aria-hidden="true"></i> {{ $cardWhen ? $cardWhen->format('d/m H:i') : 'เร็วๆ นี้' }}
            </span>
        @else
            <span class="absolute left-3 top-3 rounded-full bg-black/65 px-2.5 py-1 text-xs font-semibold text-white">
                <i class="fas fa-play" aria-hidden="true"></i> ย้อนหลัง
            </span>
        @endif
    </div>

    <div class="flex flex-1 flex-col gap-1.5 p-3.5">
        <div class="line-clamp-2 text-sm font-bold leading-snug text-[var(--ink)]">{{ $card['title'] }}</div>
        @if(! empty($card['store']))
            <div class="mt-auto flex items-center gap-2 text-xs text-[var(--ink2)]">
                @if(! empty($card['store']['logo']))
                    <img src="{{ $card['store']['logo'] }}" alt="" loading="lazy" class="h-5 w-5 rounded-full object-cover">
                @endif
                <span class="truncate">{{ $card['store']['name'] }}</span>
            </div>
        @endif
    </div>
</a>
