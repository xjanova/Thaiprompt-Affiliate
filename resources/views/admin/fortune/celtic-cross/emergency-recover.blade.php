{{--
 | กู้บิล Celtic Cross ที่ลูกค้าจ่ายแล้วแต่บอทเงียบ — หน้าเครื่องมือ (ฟอร์ม 2 โหมด)
 | field เดิม: mode/bills/minutes/notify_message
 --}}
@extends('layouts.admin-royal')

@section('title', 'กู้คำทำนาย Celtic')

@section('content')
<x-royal.page-header title="กู้คำทำนาย Celtic" icon="fa-triangle-exclamation" sub="กู้บิล Celtic Cross ที่ลูกค้าจ่ายแล้วแต่บอทเงียบ — ใส่เลขบิลแล้ว re-push ทันที" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'reading ค้าง', 'value' => number_format($stuckCount), 'unit' => 'รายการ', 'icon' => 'fa-hourglass-half', 'tone' => $stuckCount > 0 ? 'warning' : 'success', 'note' => 'จ่ายแล้ว ยังไม่ใช้สิทธิ์ ค้าง 5 นาทีขึ้นไป'],
        ['label' => 'ตัวสแกนอัตโนมัติ', 'value' => 'ทุก 5 นาที', 'icon' => 'fa-rotate', 'note' => 'เร่งด่วนใช้โหมด B'],
    ]" />

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5">
        <x-royal.card title="โหมด A — กู้ตามเลขบิล" icon="fa-list-check">
            <form method="POST" action="{{ route('admin.fortune.celtic-cross.emergency-recover.action') }}" class="space-y-4"
                  data-once data-confirm="ยืนยันกู้บิลตามรายการ? ลูกค้าจะได้รับ message ใหม่ทันที">
                @csrf
                <input type="hidden" name="mode" value="bills">
                <div>
                    <label class="tr-label" for="f-bills">เลขบิลหรือ reading ID <span class="req">*</span></label>
                    <textarea id="f-bills" name="bills" rows="4" required class="tr-textarea" placeholder="FTU-260505-J1439&#10;FTU-260505-K2345&#10;หรือ reading ID เช่น 12345"></textarea>
                    <p class="tr-help">แยกบรรทัด / จุลภาค / เว้นวรรค ก็ได้</p>
                </div>
                <div>
                    <label class="tr-label" for="f-msg-a">ข้อความหัวเรื่อง (ไม่บังคับ)</label>
                    <input id="f-msg-a" type="text" name="notify_message" class="tr-input" placeholder="เช่น: ขอบคุณที่อดทนรอนะคะ ระบบกลับมาแล้ว">
                    <p class="tr-help">เว้นว่าง = ใช้ข้อความ default "ขออภัยที่ทำให้รอนะคะ..."</p>
                </div>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-kit-medical" aria-hidden="true"></i> กู้บิลตามรายการ</button>
            </form>
        </x-royal.card>

        <x-royal.card title="โหมด B — กู้ทั้งหมด (auto-scan)" icon="fa-rotate">
            <form method="POST" action="{{ route('admin.fortune.celtic-cross.emergency-recover.action') }}" class="space-y-4"
                  data-once data-confirm="ยืนยันสแกน + กู้ทั้งหมด? ลูกค้าทุกคนที่ค้างจะได้รับ message ใหม่">
                @csrf
                <input type="hidden" name="mode" value="auto">
                <div>
                    <label class="tr-label" for="f-min">เกณฑ์เวลาที่ค้าง (นาที)</label>
                    <input id="f-min" type="number" name="minutes" value="5" min="1" max="1440" class="tr-input">
                    <p class="tr-help">สแกนบิลที่จ่ายแล้ว ยังไม่ได้ถาม และค้างนานเกินเกณฑ์ แล้วกู้ทั้งหมด</p>
                </div>
                <div>
                    <label class="tr-label" for="f-msg-b">ข้อความหัวเรื่อง (ไม่บังคับ)</label>
                    <input id="f-msg-b" type="text" name="notify_message" class="tr-input">
                </div>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-rotate" aria-hidden="true"></i> สแกน + กู้ทั้งหมด</button>
            </form>
        </x-royal.card>
    </div>

    @if(! empty($results))
        <section class="tr-card">
            <div class="tr-card-h pb-3">
                <i class="fas fa-chart-column" aria-hidden="true"></i>
                <h2>ผลการกู้</h2>
                <div class="tr-card-act">
                    <x-royal.status tone="success" icon="fa-circle-check" :label="'สำเร็จ '.($okCount ?? 0)" />
                    @if(($failCount ?? 0) > 0)<x-royal.status value="failed" :label="'ล้มเหลว '.$failCount" />@endif
                </div>
            </div>
            @if(! empty($notFound))
                <div class="tr-alert is-warning mx-4 mb-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>บิลที่ไม่พบ: <span class="tr-code">{{ implode(', ', $notFound) }}</span></div></div>
            @endif
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>บิล</th><th>ลูกค้า</th><th>Platform</th><th>สถานะ (ก่อน → หลัง)</th><th class="num">เปิดไปแล้ว</th><th>ผล</th></tr></thead>
                    <tbody>
                        @foreach($results as $row)
                            <tr>
                                <td data-label="ID"><a class="tr-link" href="{{ route('admin.fortune.celtic-cross.show', $row['id']) }}">#{{ $row['id'] }}</a></td>
                                <td data-label="บิล">{{ $row['bill'] }}</td>
                                <td data-label="ลูกค้า">{{ $row['user'] }}</td>
                                <td data-label="Platform">{{ $row['platform'] }}</td>
                                <td data-label="สถานะ"><span class="tr-code">{{ $row['status_before'] }}@if(! empty($row['status_after']) && $row['status_after'] !== $row['status_before']) → {{ $row['status_after'] }}@endif</span></td>
                                <td data-label="เปิดไปแล้ว" class="num">{{ $row['picked'] }}/10</td>
                                <td data-label="ผล">{{ $row['msg'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if(! empty($summary))<p class="tr-hint p-4">{{ $summary }}</p>@endif
        </section>
    @endif

    <x-royal.card title="การกู้ทำอะไร" icon="fa-circle-info">
        <ul class="list-disc pl-5 space-y-1">
            <li><span class="tr-code">celtic_pending_payment</span> + paid → ย้ายไป CELTIC_PICKING + ส่ง prompt ใบ 1</li>
            <li><span class="tr-code">new</span> + paid (slip transition fail) → บังคับย้ายไป CELTIC_PICKING + ส่ง prompt ใบ 1</li>
            <li><span class="tr-code">celtic_picking</span> ค้างกลางทาง → ส่ง prompt ใบที่กำลังจะเปิดซ้ำ (ไม่ reset ไพ่ที่เปิดแล้ว)</li>
            <li><span class="tr-code">celtic_awaiting_question</span> → ส่ง prompt "ถามคำถามได้เลย" ซ้ำ</li>
        </ul>
        <hr class="tr-divider">
        <p class="tr-label"><i class="fas fa-terminal text-tr-gold-ink" aria-hidden="true"></i> CLI fallback</p>
        <p class="tr-code">php artisan fortune:celtic-recover FTU-260505-J1439<br>php artisan fortune:celtic-recover --auto</p>
    </x-royal.card>
</div>
@endsection
