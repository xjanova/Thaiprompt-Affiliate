{{-- รายละเอียดและสถิติสแกนของ QR หนึ่งอัน (เฉพาะเจ้าของ) --}}
@extends('layouts.user-nova')

@section('title', 'สถิติ QR')

@php
    $qsDevices = ['mobile' => 'มือถือ', 'tablet' => 'แท็บเล็ต', 'desktop' => 'คอมพิวเตอร์'];
    $qsDay = fn (string $d) => \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat('j M');
    $qsMax = $stats ? max(1, ...array_values($stats['days'])) : 1;
    $qsSum = $stats ? array_sum($stats['days']) : 0;
    $qsPeak = $stats && $qsSum > 0 ? array_search(max($stats['hours']), $stats['hours'], true) : null;
@endphp

@section('content')
@include('frontend.qr-barcode.partials.base')
<script type="application/json" id="qr-library-config">{!! json_encode($studio + ['row' => $row, 'library' => route('qr-barcode.library')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>

<div class="qs" x-data="qrDetail">
    <a class="qs-back" href="{{ route('qr-barcode.library') }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>คลัง QR</a>
    <header class="qs-head"><div><h1>{{ $row['title'] }}</h1><p>สร้างเมื่อ {{ $row['created'] }}</p></div></header>

    <div class="qs-show">
        <div class="qs-show__col">
            <section class="nvm-card qs-code" data-tour="marketing.qr-detail.file" :class="row.is_dynamic && ! row.is_active && 'is-closed'">
                <div class="qs-code__pic"><canvas x-ref="pic" width="400" height="400" role="img" aria-label="ภาพ {{ $row['title'] }}"></canvas><span class="qs-code__off" x-show="row.is_dynamic && ! row.is_active" x-cloak>ปิดลิงก์อยู่</span></div>
                <div class="qs-acts">
                    <button type="button" class="nvm-btn nvm-btn--gold qs-main" :disabled="!! busy" @click="download()"><svg class="nvm-ico"><use href="#nvm-i-load"/></svg><span x-text="busy === 'download' ? 'กำลังทำไฟล์' : 'ดาวน์โหลดรูป PNG'">ดาวน์โหลดรูป PNG</span></button>
                    <a class="nvm-btn nvm-btn--line" href="{{ route('qr-barcode.index', ['edit' => $row['id']]) }}"><svg class="nvm-ico"><use href="#nvm-i-gear"/></svg>แก้แบบหรือพิมพ์</a>
                </div>
            </section>
            <button type="button" class="nvm-link" @click="asking = true">ลบ QR นี้</button>
        </div>

        <div class="qs-show__col">
            @if($stats)
                <section class="nvm-card qs-box" data-tour="marketing.qr-detail.scans">
                    <h2>ยอดสแกน</h2>
                    <div class="qs-nums">
                        <div><b class="nvm-num">{{ number_format($stats['total']) }}</b><span>ทั้งหมด</span></div>
                        <div><b class="nvm-num">{{ number_format($stats['today']) }}</b><span>วันนี้</span></div>
                        <div><b class="nvm-num">{{ number_format($stats['week']) }}</b><span>7 วันล่าสุด</span></div>
                        <div><b class="nvm-num">{{ number_format($stats['visitors']) }}</b><span>เครื่องไม่ซ้ำใน 30 วัน</span></div>
                    </div>
                    @if($qsSum > 0)
                        <ol class="qs-chart" aria-label="ยอดสแกนรายวัน 30 วันล่าสุด">
                            @foreach($stats['days'] as $day => $n)
                                <li><i style="--v: {{ round($n / $qsMax * 100, 1) }}%"></i><span>{{ $qsDay($day) }} · {{ number_format($n) }} ครั้ง</span></li>
                            @endforeach
                        </ol>
                        <p class="qs-chart__x"><span>{{ $qsDay(array_key_first($stats['days'])) }}</span><span>สูงสุดวันละ {{ number_format($qsMax) }} ครั้ง</span><span>วันนี้</span></p>
                        <details class="qs-table"><summary>ดูเป็นตาราง</summary><table><thead><tr><th>วันที่</th><th>สแกน</th></tr></thead><tbody>
                            @foreach(array_reverse(array_filter($stats['days']), true) as $day => $n)<tr><td>{{ $qsDay($day) }}</td><td class="nvm-num">{{ number_format($n) }}</td></tr>@endforeach
                        </tbody></table></details>
                    @else
                        <div class="nvm-empty"><img src="{{ asset('images/qr/icons/phone.webp') }}" alt=""><b>{{ $stats['total'] > 0 ? 'ไม่มีคนสแกนใน 30 วันนี้' : 'ยังไม่มีคนสแกน' }}</b>วางป้ายตรงจุดที่ลูกค้ารอ เช่น เคาน์เตอร์จ่ายเงิน จะเห็นผลเร็วที่สุด</div>
                    @endif
                </section>

                @if($qsSum > 0)
                    <section class="nvm-card qs-box">
                        <h2>สแกนจากเครื่องแบบไหน</h2>
                        <p>{{ $qsPeak !== null ? sprintf('ช่วงที่สแกนมากที่สุด %02d:00 ถึง %02d:00 น.', $qsPeak, ($qsPeak + 1) % 24) : '' }}{{ $lastScan ? ' · ล่าสุด '.$lastScan : '' }}</p>
                        <div class="qs-meters">
                            @foreach($stats['devices'] as $device => $n)
                                <div><span>{{ $qsDevices[$device] ?? 'อื่นๆ' }}</span><i style="--v: {{ round($n / $qsSum * 100, 1) }}%"></i><b class="nvm-num">{{ number_format($n) }}</b></div>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="nvm-card qs-box" data-tour="marketing.qr-detail.target">
                    <h2>ลิงก์และปลายทาง</h2>
                    <p>เปลี่ยนปลายทางได้ทุกเมื่อ ป้ายที่พิมพ์ไปแล้วใช้ต่อได้</p>
                    <p class="qs-short"><svg class="nvm-ico"><use href="#nvm-i-qr"/></svg><span>{{ preg_replace('#^https?://#', '', $row['encoded']) }}</span><button type="button" class="nvm-link" @click="copy(row.encoded)">คัดลอก</button></p>
                    @if($row['source_type'])
                        <p class="qs-dest">พาไปที่ <b>{{ $picked['label'] ?? $row['title'] }}</b>@if($picked && ! $picked['live']) <span class="is-warn">{{ $picked['hint'] }}</span>@endif</p>
                        @unless($picked)<p class="nvm-note is-bad"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ไม่พบสินค้านี้ในร้านแล้ว คนที่สแกนจะเห็นหน้าแจ้งว่าปิดขาย กดแก้แบบเพื่อเลือกสินค้าใหม่</p>@endunless
                    @else
                        <p class="qs-dest">พาไปที่ <b>{{ $row['content'] }}</b></p>
                        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-show="! edit" @click="edit = true">เปลี่ยนปลายทาง</button>
                        <form class="qs-inline" x-show="edit" x-cloak @submit.prevent="move()"><input class="nvm-input" type="url" inputmode="url" maxlength="2000" aria-label="ปลายทางใหม่" x-model="target"><button class="nvm-btn nvm-btn--gold" :disabled="!! busy || ! target.trim()"><span x-text="busy === 'move' ? 'กำลังบันทึก' : 'บันทึก'"></span></button><button type="button" class="nvm-btn nvm-btn--line" @click="edit = false">ยกเลิก</button></form>
                    @endif
                    @if($row['with_referral'])<p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-users"/></svg>คนที่สแกนแล้วสมัครใหม่จะอยู่ในสายงานของคุณ</p>@endif
                    <label class="qs-switch qs-self"><input type="checkbox" :checked="row.is_active" :disabled="!! busy" @change="toggle()"><i aria-hidden="true"></i><span><b x-text="row.is_active ? 'ลิงก์เปิดอยู่' : 'ลิงก์ปิดอยู่'"></b><small>ปิดชั่วคราวได้ คนที่สแกนจะเห็นหน้าแจ้งว่าลิงก์ปิดอยู่</small></span></label>
                </section>
            @else
                <section class="nvm-card qs-box">
                    <h2>ข้อมูลใน{{ $row['type'] === 'barcode' ? 'บาร์โค้ด' : ' QR' }}</h2>
                    @if($row['format'] === 'wifi')
                        <p class="qs-dest">ชื่อ WiFi <b>{{ data_get($row, 'settings.fields.ssid', '') }}</b></p>
                    @else
                        <pre class="qs-result">{{ $row['encoded'] }}</pre>
                        <div class="qs-row"><button type="button" class="nvm-btn nvm-btn--line" @click="copy(row.encoded)"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอก</button></div>
                    @endif
                    @if($row['type'] === 'qrcode')<p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>QR แบบนี้ฝังข้อมูลไว้ในตัว จึงไม่มียอดสแกน ถ้าอยากนับ ให้สร้างเป็นลิงก์ติดตาม</p>@endif
                </section>
            @endif
        </div>
    </div>

    <div class="nvm-modal" :class="asking && 'is-open'" x-show="asking" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="qs-del-h" @click.self="asking = false" @keydown.escape.window="asking = false">
        <div class="nvm-card nvm-modal__box">
            <h2 id="qs-del-h">ลบ QR นี้</h2>
            <p>{{ $row['is_dynamic'] ? 'ป้ายที่พิมพ์ไปแล้วจะสแกนไม่ได้อีก และยอดสแกนจะหายไปด้วย กู้คืนไม่ได้' : 'ลบออกจากคลังเท่านั้น ป้ายที่พิมพ์ไปแล้วยังสแกนได้ตามเดิม' }}</p>
            <div class="nvm-filter__btns"><button type="button" class="nvm-btn nvm-btn--line" @click="asking = false">เก็บไว้</button><button type="button" class="nvm-btn nvm-btn--bad" :disabled="!! busy" @click="remove()"><span x-text="busy === 'remove' ? 'กำลังลบ' : 'ลบ'"></span></button></div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    @foreach(['vendor/qr-libs.js', 'member/qr-art.js', 'member/qr-library.js'] as $qsFile)
        <script src="{{ asset('theme-nova/'.$qsFile) }}?v={{ filemtime(public_path('theme-nova/'.$qsFile)) }}"></script>
    @endforeach
@endpush
