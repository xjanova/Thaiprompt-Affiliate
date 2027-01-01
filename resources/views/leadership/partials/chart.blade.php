{{-- กราฟแท่งรายวัน: $series [{date, bills, amount}] · $field 'amount' (บาท) หรือ 'bills' (บิล) · ชี้หรือแตะแท่งเพื่อดูค่า --}}
@php
    $max = max(1, ...array_map(fn ($d) => (float) $d[$field], $series));
    $fmt = fn ($v) => $field === 'amount' ? '฿'.number_format($v, $v >= 1000 ? 0 : 2) : number_format($v).' บิล';
    $day = fn ($d) => \App\Services\ZoneReportService::thaiDate($d);
    $has = array_sum(array_column($series, 'bills')) > 0;
@endphp
<div class="ld-chart">
    <div class="ld-chart__plot" data-max="{{ $has ? 'สูงสุด '.$fmt($max) : 'ยังไม่มีบิลในช่วงนี้' }}" role="group" aria-label="{{ $label }}">
        @foreach($series as $d)
            <span class="ld-bar {{ $loop->index < count($series) * .3 ? 'is-l' : ($loop->index >= count($series) * .7 ? 'is-r' : '') }}" tabindex="0" aria-label="{{ $day($d['date']) }} {{ $fmt($d[$field]) }}">
                <i style="--h: {{ $d[$field] > 0 ? max(2, round($d[$field] / $max * 84, 1)) : 0 }}%"></i>
                <em>{{ $day($d['date']) }}<br><b>{{ $fmt($d[$field]) }}</b>@if($field === 'amount') · {{ number_format($d['bills']) }} บิล @endif</em>
            </span>
        @endforeach
    </div>
    <div class="ld-chart__x" aria-hidden="true"><span>{{ $day($series[0]['date']) }}</span><span>{{ $day($series[intdiv(count($series), 2)]['date']) }}</span><span>วันนี้</span></div>
    @if($has)
        <details>
            <summary>ดูเป็นตาราง</summary>
            <div tabindex="0"><table>
                <tr><th scope="col">วันที่</th><th scope="col">บิล</th>@if($field === 'amount')<th scope="col">ยอดขาย</th>@endif</tr>
                @foreach(array_reverse($series) as $d)
                    @continue($d['bills'] === 0)
                    <tr><td>{{ $day($d['date']) }}</td><td>{{ number_format($d['bills']) }}</td>@if($field === 'amount')<td>{{ $fmt($d['amount']) }}</td>@endif</tr>
                @endforeach
            </table></div>
        </details>
    @endif
</div>
