{{--
 | ป้ายประเภทสมาชิกของคนหนึ่ง (จาก App\Support\MemberDirectory::badges) · กดเพื่อไปหน้าจัดการของประเภทนั้น
 | $items = ป้ายของคนนี้ · ไม่มีเลย = บอกตรง ๆ ว่ายังไม่อยู่ในสายงานและไม่มีร้าน
 --}}
<div class="flex flex-wrap items-center gap-1 justify-end md:justify-start">
    @forelse($items as $b)
        @php($text = $b['label'] . ($b['note'] ? ' · ' . $b['note'] : ''))
        @if($b['url'])
            <a href="{{ $b['url'] }}" title="{{ $b['name'] ? $b['label'] . ': ' . $b['name'] : 'เปิดหน้า' . $b['label'] }}"><x-royal.status :tone="$b['note'] ? 'neutral' : $b['tone']" :icon="$b['icon']" :label="$text" /></a>
        @else
            <x-royal.status :tone="$b['tone']" :icon="$b['icon']" :label="$text" />
        @endif
    @empty
        <span class="tr-hint">ยังไม่อยู่ในสายงาน</span>
    @endforelse
</div>
