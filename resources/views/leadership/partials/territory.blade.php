{{-- ผังเขต: จังหวัด → อำเภอ · $territory · $showIncome --}}
@forelse($territory as $p)
    @if($loop->first)<ul class="ld-tree">@endif
    <li><details @if($loop->index < 2) open @endif>
        <summary><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg><span class="ld-row__t"><b>{{ $p['name'] }}</b><small>{{ count($p['districts']) }} อำเภอ · {{ number_format($p['shops']) }} ร้าน · {{ number_format($p['bills']) }} บิลเดือนนี้</small></span>@if($showIncome)<b class="nvm-num">฿{{ number_format($p['income'], 2) }}</b>@endif</summary>
        <ul>
            @foreach($p['districts'] as $d)
                <li><{{ empty($shopLinks) ? 'div' : 'a' }} class="ld-row" @if(! empty($shopLinks)) href="{{ route('user.zone-office.shops', ['district' => $d['code']]) }}" @endif>
                    <span class="ld-row__t"><b>{{ $d['name'] }}</b><small>{{ $d['shops'] ? number_format($d['shops']).' ร้าน' : 'ยังไม่มีร้าน' }} · {{ $d['bills'] ? number_format($d['bills']).' บิลเดือนนี้' : 'ยังไม่มีบิลเดือนนี้' }}</small></span>
                    @if($showIncome)<span class="nvm-num">฿{{ number_format($d['income'], 2) }}</span>@endif
                </{{ empty($shopLinks) ? 'div' : 'a' }}></li>
            @endforeach
        </ul>
    </details></li>
    @if($loop->last)</ul>@endif
@empty
    <p class="ld-none">ยังไม่ได้จองเขต</p>
@endforelse
