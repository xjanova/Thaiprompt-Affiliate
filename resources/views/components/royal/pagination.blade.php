{{-- ตัวแบ่งหน้าแนว C — ใช้: {{ $items->links('components.royal.pagination') }} --}}
@if ($paginator->hasPages())
<nav class="flex flex-wrap items-center justify-between gap-3" role="navigation" aria-label="แบ่งหน้า">
    <p class="tr-hint" style="margin:0;">
        @if(method_exists($paginator, 'total'))
            แสดง {{ number_format($paginator->firstItem() ?? 0) }}–{{ number_format($paginator->lastItem() ?? 0) }} จาก {{ number_format($paginator->total()) }} รายการ
        @else
            หน้า {{ number_format($paginator->currentPage()) }}
        @endif
    </p>
    <div class="flex flex-wrap items-center gap-1.5">
        @if ($paginator->onFirstPage())
            <span class="tr-btn tr-btn-sm" aria-disabled="true"><i class="fas fa-chevron-left" aria-hidden="true"></i> ก่อนหน้า</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="tr-btn tr-btn-sm"><i class="fas fa-chevron-left" aria-hidden="true"></i> ก่อนหน้า</a>
        @endif
        @foreach ($elements ?? [] as $element)
            @if (is_string($element))
                <span class="px-1 hidden sm:inline">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="tr-btn tr-btn-sm tr-btn-primary" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="tr-btn tr-btn-sm hidden sm:inline-flex" aria-label="ไปหน้า {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="tr-btn tr-btn-sm">ถัดไป <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
        @else
            <span class="tr-btn tr-btn-sm" aria-disabled="true">ถัดไป <i class="fas fa-chevron-right" aria-hidden="true"></i></span>
        @endif
    </div>
</nav>
@endif
