{{-- สิ่งที่ควรรู้และทำต่อ · items = [['tone','icon','title','why','action','href']] แสดงก่อน 4 ข้อ ที่เหลือกดดูต่อ --}}
@props(['items' => [], 'show' => 4])
@if($items === [])
    <x-royal.empty title="ยังไม่มีอะไรต้องรีบทำ" text="เมื่อมีออเดอร์ค้าง ยอดเปลี่ยนชัดเจน หรือมีโอกาสที่น่าทำ จะขึ้นที่นี่พร้อมเหตุผล" icon="fa-circle-check" />
@else
    <div x-data="{ all: false }">
        <ul class="an-tips">
            @foreach($items as $anI => $anTip)
                <li class="an-tip is-{{ $anTip['tone'] }}" @if($anI >= $show) x-show="all" x-cloak @endif>
                    <span class="an-tip-i" aria-hidden="true"><i class="fas {{ $anTip['icon'] }}"></i></span>
                    <div><strong>{{ $anTip['title'] }}</strong><p>{{ $anTip['why'] }}</p></div>
                    <a href="{{ $anTip['href'] }}">{{ $anTip['action'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                </li>
            @endforeach
        </ul>
        @if(count($items) > $show)
            <button type="button" class="an-more" x-show="!all" @click="all = true">ดูอีก {{ count($items) - $show }} ข้อ</button>
        @endif
    </div>
@endif
