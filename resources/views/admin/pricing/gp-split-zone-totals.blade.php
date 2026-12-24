{{--
    หน้าแอดมิน "กองคีย์แมนรายอำเภอ" (ธีม V4) — admin.pricing.gp-split.zone-totals

    ตัวแปรจาก Admin\GpSplitSettingsController::zoneTotals():
      $report   KeymanZoneReport::forMonth() {rows, orders, gp, pool, paid, central}
      $month    'YYYY-MM' · $months [YYYY-MM => ชื่อเดือนไทย]
      $percent  % กองคีย์แมนที่ตั้งอยู่ตอนนี้
      $people   User (รวมที่ถูกลบ) keyBy id
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="กองคีย์แมนรายอำเภอ" icon="fa-map-location-dot" :back="route('admin.pricing.gp-split')"
        :sub="'ออเดอร์ของร้านในอำเภอไหน ผู้ดูแลอำเภอนั้นได้ '.rtrim(rtrim(number_format($percent, 2), '0'), '.').'% ของ GP ทั้งก้อน ออเดอร์ในเขตมากได้มาก ไม่หารจำนวนคน'">
        <a href="{{ route('admin.pricing.gp-split.payouts', ['role' => 'keyman']) }}" class="tr-btn"><i class="fas fa-list" aria-hidden="true"></i> ประวัติจ่ายคีย์แมน</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'กองคีย์แมนทั้งหมด', 'value' => '฿'.number_format($report['pool'], 2), 'icon' => 'fa-sack-dollar', 'note' => number_format($report['orders']).' ออเดอร์ · GP ฿'.number_format($report['gp'], 2)],
        ['label' => 'ผู้ดูแลเขตได้', 'value' => '฿'.number_format($report['paid'], 2), 'icon' => 'fa-user-check', 'tone' => 'success'],
        ['label' => 'เข้ากระเป๋ากลาง', 'value' => '฿'.number_format($report['central'], 2), 'icon' => 'fa-inbox', 'tone' => 'warning', 'note' => 'เขตที่ไม่มีผู้ดูแลที่อนุมัติ'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.pricing.gp-split.zone-totals')">
            <select name="month" class="tr-select" aria-label="เดือน">
                @foreach($months as $value => $label)
                    <option value="{{ $value }}" @selected($month === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        @if($report['rows'] === [])
            <x-royal.empty title="เดือนนี้ยังไม่มีออเดอร์ที่แบ่ง GP" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>อำเภอของร้าน</th><th>ผู้ได้เงิน</th><th class="num">ออเดอร์</th><th class="num">GP</th><th class="num">ส่วนคีย์แมน</th></tr>
                    </thead>
                    <tbody>
                        @foreach($report['rows'] as $row)
                            @php($person = $row['user_id'] !== null ? $people->get($row['user_id']) : null)
                            <tr>
                                <td data-label="อำเภอของร้าน">{{ $row['label'] }}</td>
                                <td data-label="ผู้ได้เงิน">
                                    @if($row['user_id'] !== null)
                                        #{{ $row['user_id'] }} {{ $person?->name }} @if($person?->trashed())<span class="text-tr-danger">(ถูกลบ)</span>@endif
                                    @else
                                        <span class="tr-hint">กระเป๋ากลาง</span>
                                    @endif
                                </td>
                                <td data-label="ออเดอร์" class="num">{{ number_format($row['orders']) }}</td>
                                <td data-label="GP" class="num">฿{{ number_format($row['gp'], 2) }}</td>
                                <td data-label="ส่วนคีย์แมน" class="num"><b>฿{{ number_format($row['amount'], 2) }}</b></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="font-bold">
                            <td data-label="" colspan="2">รวม</td>
                            <td data-label="ออเดอร์" class="num">{{ number_format($report['orders']) }}</td>
                            <td data-label="GP" class="num">฿{{ number_format($report['gp'], 2) }}</td>
                            <td data-label="ส่วนคีย์แมน" class="num">฿{{ number_format($report['pool'], 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
        <p class="tr-hint m-0 px-4 py-3">นับตามวันที่แบ่งเงิน (หลังพ้นระยะคืนสินค้า) · ไม่นับออเดอร์ที่คืนเงินแล้ว และร้านที่ GP 0% เพราะไม่มีส่วนแบ่ง</p>
    </section>
</div>
@endsection
