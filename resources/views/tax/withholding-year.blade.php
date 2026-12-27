{{-- ใบสรุปภาษีที่ถูกหักทั้งปี (ใช้ดูประกอบ ไม่ใช่หนังสือรับรอง) — ตัวแปร: $certificates (ใบที่ออกแล้ว), $year (ค.ศ.), $backUrl --}}
@extends('tax.print-layout', ['title' => 'สรุปภาษีหัก ณ ที่จ่าย ปี '.($year + 543)])
@section('sheets')
@foreach($certificates->groupBy('payee_kind') as $group)
<article class="sheet">
    <div class="top"><h1>สรุปภาษีหัก ณ ที่จ่าย ปี {{ $year + 543 }}<small>{{ $group->last()->payee_name }}</small></h1></div>
    <table>
        <thead><tr><th>วันที่จ่าย</th><th>เลขที่หนังสือรับรอง</th><th>ประเภทเงินได้</th><th>จำนวนเงินที่จ่าย</th><th>ภาษีที่หักและนำส่ง</th></tr></thead>
        <tbody>
            @foreach($group as $c)
                <tr>
                    <td class="mid">{{ $c->paid_on->format('d/m/') }}{{ $c->paid_on->year + 543 }}</td>
                    <td class="mid">{{ $c->certificate_number }}</td>
                    <td>{{ collect($c->lines)->pluck('text')->implode(', ') }}</td>
                    <td class="num">{{ number_format((float) $c->income_total, 2) }}</td>
                    <td class="num">{{ number_format((float) $c->tax_total, 2) }}</td>
                </tr>
            @endforeach
            <tr class="total"><td colspan="3">รวม {{ $group->count() }} ใบ</td><td class="num">{{ number_format($group->sum(fn ($c) => (float) $c->income_total), 2) }}</td><td class="num">{{ number_format($group->sum(fn ($c) => (float) $c->tax_total), 2) }}</td></tr>
        </tbody>
    </table>
    <p class="note">ใบนี้ใช้ตรวจยอดรวมเท่านั้น เวลายื่นภาษีให้แนบหนังสือรับรอง 50 ทวิ ของแต่ละรายการ</p>
</article>
@endforeach
@endsection
