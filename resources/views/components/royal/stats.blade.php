{{--
 | แถบตัวเลขสรุปแถวเดียว (ใช้แทนการ์ด KPI ใบใหญ่ในหน้ารายการ/หน้าคิว — ให้ตารางได้พื้นที่เต็มที่)
 |
 | <x-royal.stats :items="[
 |     ['label' => 'ผู้ใช้', 'value' => number_format($n), 'icon' => 'fa-users', 'href' => route('...'), 'note' => 'เพิ่มขึ้น 3%', 'tone' => 'danger'],
 | ]" />
 | tone: success | warning | danger | info (ไม่ใส่ = ทอง) · href, note, unit ไม่บังคับ
 --}}
@props(['items' => []])
<div {{ $attributes->merge(['class' => 'tr-card tr-stats']) }}>
    @foreach($items as $s)
        @php($trTag = empty($s['href']) ? 'div' : 'a')
        <{{ $trTag }} @if(! empty($s['href'])) href="{{ $s['href'] }}" @endif class="tr-stat{{ empty($s['tone']) ? '' : ' is-'.$s['tone'] }}">
            <i class="fas {{ $s['icon'] ?? 'fa-chart-simple' }}" aria-hidden="true"></i>
            <span class="tr-stat-t">
                <span class="tr-stat-l">{{ $s['label'] }}</span>
                <span class="tr-stat-v"><b>{{ $s['value'] }}@if(! empty($s['unit'])) <small>{{ $s['unit'] }}</small>@endif</b>@if(! empty($s['note']))<span class="tr-hint">{{ $s['note'] }}</span>@endif</span>
            </span>
        </{{ $trTag }}>
    @endforeach
</div>
