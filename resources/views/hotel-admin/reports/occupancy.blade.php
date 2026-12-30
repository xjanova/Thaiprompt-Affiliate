@extends('layouts.hotel-admin')

@section('title', 'อัตราเข้าพัก')
@section('page-title', 'อัตราเข้าพัก')

@php($first = \Carbon\CarbonImmutable::parse(array_key_first($ahead['days'])))

@section('content')
<div class="hotel-page an-page">
    @if($now['rooms'] === 0)
        <section class="an-card"><div class="an-empty"><i class="fas fa-bed" aria-hidden="true"></i><strong>ยังไม่มีห้องที่เปิดขาย</strong><p>เพิ่มแบบห้องและจำนวนห้องก่อน จึงจะคิดอัตราเข้าพักได้</p><a class="an-btn" href="{{ route('hotel-admin.rooms.create') }}">เพิ่มแบบห้อง</a></div></section>
    @else
    <section class="an-card" aria-labelledby="an-ahead">
        <div class="an-card-h"><h2 id="an-ahead">4 สัปดาห์ข้างหน้า</h2><p>จำนวนห้องที่จองแล้วจากทั้งหมด {{ number_format($ahead['rooms']) }} ห้อง ช่องยิ่งเข้มยิ่งเต็ม</p></div>
        <div class="an-card-b">
            <div class="an-heat" style="grid-template-columns: repeat(7, minmax(0, 1fr));">
                @foreach(['จ.', 'อ.', 'พ.', 'พฤ.', 'ศ.', 'ส.', 'อา.'] as $day)<span>{{ $day }}</span>@endforeach
                @for($i = 1; $i < $first->dayOfWeekIso; $i++)<span></span>@endfor
                @foreach($ahead['days'] as $date => $sold)
                    @php($at = \Carbon\CarbonImmutable::parse($date)->locale('th'))
                    <div class="an-night">
                        <small>{{ $at->isoFormat($loop->first || $at->day === 1 ? 'D MMM' : 'D') }}</small>
                        <x-analytics.heat :share="$sold / $ahead['rooms'] * 100" :title="$at->isoFormat('dddd D MMMM').' จองแล้ว '.$sold.' จาก '.$ahead['rooms'].' ห้อง'">{{ $sold }}</x-analytics.heat>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <x-analytics.period :period="$period" />

    <div class="an-kpis is-three">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    <div class="an-two">
        <section class="an-card" aria-labelledby="an-types">
            <div class="an-card-h"><h2 id="an-types">แบบห้องไหนทำเงิน</h2><p>เรียงจากแบบที่ได้เงินมากสุดในช่วงที่เลือก</p></div>
            <table class="an-table is-cards is-tri">
                <thead><tr><th>แบบห้อง</th><th class="num">อัตราเข้าพัก</th><th class="num">เฉลี่ยต่อคืน</th><th class="num">โรงแรมได้</th></tr></thead>
                <tbody>
                    @foreach($types as $type)
                        <tr>
                            <td>{{ $type->name }}<small>{{ number_format($type->rooms) }} ห้อง</small></td>
                            <td data-label="อัตราเข้าพัก" class="num">{{ number_format($type->rate, 1) }}%</td>
                            <td data-label="เฉลี่ยต่อคืน" class="num">{{ $type->sold > 0 ? '฿'.number_format($type->average) : 'ยังไม่ได้ขาย' }}</td>
                            <td data-label="โรงแรมได้" class="num">฿{{ number_format($type->value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
        <section class="an-card" aria-labelledby="an-demand">
            <div class="an-card-h"><h2 id="an-demand">ลูกค้าจองแบบไหน</h2><p>การจองที่เข้ามาในช่วงที่เลือก</p></div>
            <div class="an-sum" style="border-top:0"><span>จองเข้ามา</span><b>{{ number_format($demand['all']) }}</b></div>
            <div class="an-sum"><span>ยกเลิก</span><b>{{ number_format($demand['cancelled']) }}@if($demand['cancel_rate'] !== null) ({{ number_format($demand['cancel_rate'], 1) }}%)@endif</b></div>
            <div class="an-sum"><span>จองล่วงหน้าเฉลี่ย</span><b>{{ $demand['lead_days'] === null ? '-' : number_format($demand['lead_days'], 1).' วัน' }}</b></div>
        </section>
    </div>
    @endif
</div>
@endsection
