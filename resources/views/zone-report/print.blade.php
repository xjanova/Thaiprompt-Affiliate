{{--
 | ใบพิมพ์รายงานเขต A4 แนวตั้ง (เจ้าของสั่ง 2026-12-25: สวย แยกจังหวัดชัด ไม่เปลืองกระดาษ) — เฉพาะ CEO และซูเปอร์แอดมิน
 | แบ่งหน้ามาจากเซิร์ฟเวอร์ (ZoneReportPaper): หนึ่ง .zr-sheet = หนึ่งหน้า A4 พอดี ห้ามใส่เนื้อหาที่ความสูงไม่แน่นอนเพิ่ม
 | เป็น CSS ล้วนเพราะต้องคุมหน่วย mm / @page · ไม่มีพื้นสี ใช้เส้นบางกับเครื่องหมาย ●◐○ จึงประหยัดหมึกและอ่านออกแม้พิมพ์ขาวดำ
 --}}
@php
    use App\Services\ZoneMapService;
    use App\Services\ZoneReportPaper;
    use App\Services\ZoneReportService as Report;

    $onlyFree = $filters['status'] === Report::FREE;
    $link = fn (string $key) => route('user.zone-map.report.print', $query + ['layout' => $key]);
    $total = count($pages);
    $title = 'รายงานเขต '.(count($provinces) === 1 ? $provinces[0]['name'] : ($about ?: 'ทั่วประเทศ'));
@endphp
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; background: #1c2333; color: #111827; font-family: 'Sarabun', 'TH Sarabun New', Tahoma, sans-serif; }

        .zr-bar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 8px; padding: 10px 14px; background: #0b1b3f; color: #f3e6bf; font-size: 14px; box-shadow: 0 2px 12px rgba(0, 0, 0, .35); }
        .zr-bar a, .zr-bar button { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border: 1px solid rgba(230, 198, 110, .55); border-radius: 999px; background: transparent; color: inherit; font: inherit; text-decoration: none; cursor: pointer; }
        .zr-bar a[aria-current] { background: rgba(243, 230, 191, .18); border-color: #f2d98a; font-weight: 700; }
        .zr-bar button { background: #e9c766; color: #0b1b3f; font-weight: 700; }
        .zr-bar p { flex-basis: 100%; margin: 0; text-align: center; font-size: 13px; opacity: .85; }

        .zr-sheet { width: 210mm; height: 297mm; margin: 20px auto; padding: 9mm 10mm 6mm; display: flex; flex-direction: column; overflow: hidden; background: #fff; box-shadow: 0 8px 30px rgba(0, 0, 0, .45); }
        .zr-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 6mm; height: 13mm; padding-bottom: 1.6mm; border-bottom: .5mm solid #0b1b3f; }
        .zr-head h1 { margin: 0; font-size: 15pt; line-height: 1.15; color: #0b1b3f; white-space: nowrap; }
        .zr-head p { margin: 0; font-size: 8.5pt; line-height: 1.35; text-align: right; overflow: hidden; max-height: 8.6mm; }
        .zr-body { flex: 1; min-height: 0; padding-top: 2mm; }
        .zr-foot { display: flex; justify-content: space-between; height: 4.6mm; font-size: 7.5pt; line-height: 4.6mm; color: #4b5563; }

        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 0 .8mm; text-align: left; font-weight: 400; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .r { text-align: right; font-variant-numeric: tabular-nums; }
        .m { padding: 0; text-align: center; font-family: 'Segoe UI Symbol', 'Noto Sans Symbols 2', 'Arial Unicode MS', sans-serif; }

        /* หลายจังหวัดต่อแผ่น: ทุกบรรทัดสูง 4.4 มม. เท่ากัน (ZoneReportPaper::LINES บรรทัดต่อคอลัมน์) */
        .zr-cols { display: grid; gap: 5mm; }
        .zr-cols tr { height: 4.4mm; }
        .zr-cols td { height: 4.4mm; border-bottom: .1mm solid #d1d5db; font-size: 8.5pt; line-height: 4.2mm; }
        .zr-cols .m { font-size: 7pt; }
        .zr-cols td b { font-weight: 600; }
        .zr-cols th { height: 4.4mm; border-bottom: .35mm solid #0b1b3f; font-size: 9.5pt; line-height: 4.2mm; font-weight: 700; color: #0b1b3f; }
        .zr-cols th small { float: right; font-size: 7.5pt; font-weight: 400; color: #374151; }
        .zr-cols table + table { margin-top: 4.4mm; }

        /* จังหวัดละแผ่น */
        .zr-full th { border-bottom: .35mm solid #0b1b3f; font-size: 8.5pt; font-weight: 700; color: #0b1b3f; }
        .zr-full td { border-bottom: .1mm solid #cbd5e1; font-size: 9.5pt; line-height: 1.2; }
        .zr-full td b { font-weight: 600; }

        /* สรุปทุกจังหวัด */
        .zr-sum { display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; align-items: start; }
        .zr-sum tr { height: 5.7mm; }
        .zr-sum th { border-bottom: .35mm solid #0b1b3f; font-size: 8pt; font-weight: 700; color: #0b1b3f; }
        .zr-sum td { border-bottom: .1mm solid #d1d5db; font-size: 9pt; line-height: 1.2; }
        .zr-sum .g td { border-bottom-color: #0b1b3f; font-weight: 700; color: #8a6414; }
        .zr-sum .t td { border-top: .35mm solid #0b1b3f; font-weight: 700; }

        .zr-empty { margin: 60px auto; max-width: 460px; color: #f3e6bf; text-align: center; font-size: 16px; }

        @media screen and (max-width: 820px) { .zr-sheet { zoom: .45; } }
        @media print {
            html, body { background: #fff; }
            .zr-bar { display: none; }
            .zr-sheet { margin: 0; box-shadow: none; break-after: page; break-inside: avoid; }
            .zr-sheet:last-child { break-after: auto; }
        }
    </style>
</head>
<body>
    <nav class="zr-bar" aria-label="แบบการพิมพ์">
        <a href="{{ route('user.zone-map.report.index', $query) }}">กลับไปตาราง</a>
        @foreach (ZoneReportPaper::LAYOUTS as $key => [$name])
            <a href="{{ $link($key) }}" @if ($layout === $key) aria-current="page" @endif>{{ $name }} ({{ number_format($sheets[$key]) }} หน้า)</a>
        @endforeach
        @if ($total)<button type="button" onclick="window.print()">พิมพ์ / บันทึก PDF</button>@endif
        <p>กระดาษ A4 แนวตั้ง มาตราส่วน 100%@if ($total > 1) · เลือกพิมพ์สองหน้าจะใช้กระดาษเพียง {{ number_format((int) ceil($total / 2)) }} แผ่น@endif</p>
    </nav>

    @if (! $total)
        <p class="zr-empty">ไม่มีเขตที่ตรงกับตัวกรองนี้ กลับไปที่ตารางแล้วเลือกใหม่</p>
    @endif

    @foreach ($pages as $page)
        <section class="zr-sheet">
            <header class="zr-head">
                @if ($layout === 'province')
                    @php $sum = $page['province']['totals']; @endphp
                    <h1>{{ $page['province']['name'] }}@if ($page['parts'] > 1) <small>({{ $page['part'] }}/{{ $page['parts'] }})</small>@endif</h1>
                    <p>{{ ZoneMapService::REGIONS[$page['province']['region']] ?? '' }}@if ($about) · {{ $about }}@endif<br>
                @else
                    @php $sum = $totals; @endphp
                    <h1>{{ $layout === 'summary' ? 'สรุปเขตรายจังหวัด' : ($onlyFree ? 'เขตที่ยังว่าง' : 'รายงานเขตผู้จัดการเขต') }}</h1>
                    <p>{{ $about ?: 'ทุกเขตทั่วประเทศ' }}<br>
                @endif
                    <b>{{ number_format($sum['total']) }} เขต</b>@unless ($onlyFree) · มีผู้ดูแล {{ number_format($sum['booked']) }} · รออนุมัติ {{ number_format($sum['pending']) }} · ว่าง {{ number_format($sum['free']) }}@endunless</p>
            </header>

            <div class="zr-body">
                @if ($layout === 'save')
                    <div class="zr-cols" style="grid-template-columns: repeat({{ $columns }}, minmax(0, 1fr))">
                        @foreach ($page as $column)
                            <div>
                                @foreach ($column as $group)
                                    @php $t = $group['province']['totals']; @endphp
                                    <table>
                                        <colgroup>
                                            @if ($onlyFree)<col style="width: 4mm"><col>@else<col style="width: 4mm"><col style="width: 29mm"><col><col style="width: 4mm"><col style="width: 20mm"><col style="width: 22mm">@endif
                                        </colgroup>
                                        <tr><th colspan="{{ $onlyFree ? 2 : 6 }}"><small>{{ $onlyFree ? $t['free'].' เขต' : 'จอง '.($t['booked'] + $t['pending']).' · ว่าง '.$t['free'] }}</small>{{ $group['province']['name'] }}@if ($group['continued']) (ต่อ)@endif</th></tr>
                                        @foreach ($group['lines'] as $line)
                                            <tr>
                                                @if ($line[0]['manager'])
                                                    <td class="m">{{ Report::MARKS[$line[0]['status']] }}</td><td><b>{{ $line[0]['name'] }}</b></td><td colspan="3">{{ $line[0]['manager']['name'] }}</td><td class="r">{{ $line[0]['manager']['phone'] }}</td>
                                                @else
                                                    @foreach ($line as $r)<td class="m">{{ Report::MARKS[$r['status']] }}</td><td @unless ($onlyFree) colspan="2" @endunless>{{ $r['name'] }}</td>@endforeach
                                                    @if (! $onlyFree && count($line) === 1)<td colspan="3"></td>@endif
                                                @endif
                                            </tr>
                                        @endforeach
                                    </table>
                                @endforeach
                            </div>
                        @endforeach
                    </div>

                @elseif ($layout === 'province')
                    <table class="zr-full">
                        <colgroup>
                            @if ($onlyFree)
                                <col style="width: 8mm"><col style="width: 50mm"><col style="width: 20mm"><col>
                            @else
                                <col style="width: 8mm"><col style="width: 36mm"><col style="width: 21mm"><col><col style="width: 25mm"><col style="width: 24mm"><col style="width: 19mm"><col style="width: 11mm">
                            @endif
                        </colgroup>
                        <tr style="height: {{ $page['row_mm'] }}mm">
                            @if ($onlyFree)
                                <th class="r">ที่</th><th>อำเภอ</th><th class="r">ร้านในระบบ</th><th>ผู้สนใจ / บันทึก</th>
                            @else
                                <th class="r">ที่</th><th>อำเภอ</th><th>สถานะ</th><th>ผู้จัดการเขต</th><th>รหัสสมาชิก</th><th>โทร</th><th>จองเมื่อ</th><th class="r">ร้าน</th>
                            @endif
                        </tr>
                        @foreach ($page['rows'] as $r)
                            <tr style="height: {{ $page['row_mm'] }}mm">
                                <td class="r">{{ $page['start'] + $loop->index }}</td>
                                <td><b>{{ $r['name'] }}</b></td>
                                @if ($onlyFree)
                                    <td class="r">{{ $r['shops'] ?: '' }}</td><td></td>
                                @else
                                    <td><span class="m">{{ Report::MARKS[$r['status']] }}</span> {{ Report::STATUSES[$r['status']] }}</td>
                                    <td>{{ $r['manager']['name'] ?? '' }}</td>
                                    <td>{{ $r['manager']['code'] ?? '' }}</td>
                                    <td>{{ $r['manager']['phone'] ?? '' }}</td>
                                    <td>{{ $r['manager'] ? Report::thaiDate($r['since']) : '' }}</td>
                                    <td class="r">{{ $r['shops'] ?: '' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </table>

                @else
                    {{-- 77 จังหวัด + หัวภาค แบ่งครึ่งซ้ายขวา จบในหน้าเดียว --}}
                    @php
                        $lines = [];
                        foreach ($page as $i => $p) {
                            if ($i === 0 || $page[$i - 1]['region'] !== $p['region']) {
                                $lines[] = ZoneMapService::REGIONS[$p['region']] ?? $p['region'];
                            }
                            $lines[] = $p;
                        }
                        $halves = array_chunk($lines, max(1, (int) ceil(count($lines) / 2)));
                    @endphp
                    <div class="zr-sum">
                        @foreach ($halves as $half)
                            <table>
                                <colgroup><col><col style="width: 11mm"><col style="width: 13mm"><col style="width: 13mm"><col style="width: 9mm"><col style="width: 12mm"></colgroup>
                                <tr><th>จังหวัด</th><th class="r">เขต</th><th class="r">มีผู้ดูแล</th><th class="r">รออนุมัติ</th><th class="r">ว่าง</th><th class="r">จองแล้ว</th></tr>
                                @foreach ($half as $p)
                                    @if (is_string($p))
                                        <tr class="g"><td colspan="6">{{ $p }}</td></tr>
                                    @else
                                        <tr><td>{{ $p['name'] }}</td><td class="r">{{ $p['totals']['total'] }}</td><td class="r">{{ $p['totals']['booked'] ?: '–' }}</td><td class="r">{{ $p['totals']['pending'] ?: '–' }}</td><td class="r">{{ $p['totals']['free'] ?: '–' }}</td><td class="r">{{ round($p['totals']['percent']) }}%</td></tr>
                                    @endif
                                @endforeach
                                @if ($loop->last)
                                    <tr class="t"><td>รวม</td><td class="r">{{ number_format($totals['total']) }}</td><td class="r">{{ number_format($totals['booked']) }}</td><td class="r">{{ number_format($totals['pending']) }}</td><td class="r">{{ number_format($totals['free']) }}</td><td class="r">{{ round($totals['percent']) }}%</td></tr>
                                @endif
                            </table>
                        @endforeach
                    </div>
                @endif
            </div>

            <footer class="zr-foot">
                <span>ข้อมูล ณ {{ $printedAt }}@unless ($onlyFree) · เอกสารภายใน@endunless</span>
                @if ($layout === 'save' && ! $onlyFree)<span>@foreach (Report::STATUSES as $key => $name)<span class="m">{{ Report::MARKS[$key] }}</span> {{ $name }}&ensp;@endforeach</span>@endif
                <span>หน้า {{ $loop->iteration }}/{{ $total }}</span>
            </footer>
        </section>
    @endforeach
</body>
</html>
