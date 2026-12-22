@extends('layouts.admin-royal')

@section('title', 'ประวัติตรวจสลิป')

@section('content')
{{-- ประวัติการตรวจสลิป SlipOK — ส่งไปเช็คจริงไหม / สลิปซ้ำไหม / บิลไหน --}}
@php
    // สีป้ายตามผลการตรวจ: ผ่าน / ซ้ำ / reject·error / ไม่ส่งตรวจ / no_bill อื่นๆ
    $decisionTone = function ($decision) {
        return match (true) {
            $decision === 'approve' => ['success', 'fa-circle-check'],
            in_array($decision, ['duplicate', 'no_bill_duplicate']) => ['danger', 'fa-copy'],
            in_array($decision, ['reject_receiver', 'reject_amount', 'stale', 'error', 'no_bill_wrong_receiver']) => ['warning', 'fa-triangle-exclamation'],
            in_array($decision, ['no_qr', 'not_slip', 'no_bill_unverified', 'no_slip_found']) => ['neutral', 'fa-circle-minus'],
            str_starts_with((string) $decision, 'no_bill') => ['info', 'fa-circle-info'],
            default => ['neutral', 'fa-circle'],
        };
    };

    // โควตา SlipOK คงเหลือ: < 50 = ใกล้หมด / < 200 = เตือน / เช็คไม่ได้ = กลาง
    $q = $slipokQuota ?? [];
    $qOk = (bool) ($q['success'] ?? false);
    $qLeft = (int) ($q['quota'] ?? 0);
    $qNote = [];
    if ($qOk) {
        if ($qLeft < 50) { $qNote[] = 'ใกล้หมด'; }
        if (! empty($q['overQuota'])) { $qNote[] = 'เกินโควตา '.number_format((int) $q['overQuota']); }
        if (! empty($q['specialQuota'])) { $qNote[] = 'พิเศษ '.number_format((int) $q['specialQuota']); }
        if (! empty($q['endDate'])) { $qNote[] = 'หมดรอบ '.$q['endDate']; }
        $qNote[] = 'อัปเดตทุก 5 นาที';
    }
@endphp

<x-royal.page-header title="ประวัติตรวจสลิป" icon="fa-receipt" sub="ทุกการตรวจสลิปด้วย SlipOK — ส่งไปเช็คจริงไหม / สลิปซ้ำไหม / บิลไหน">
    <a href="{{ route('admin.fortune.slipok-accounts.index') }}" class="tr-btn"><i class="fas fa-id-card" aria-hidden="true"></i> บัญชี SlipOK</a>
    <a href="{{ route('admin.fortune.settings.index') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า SlipOK</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'โควตา SlipOK คงเหลือ', 'value' => $qOk ? number_format($qLeft) : '—', 'unit' => $qOk ? 'ครั้ง' : null, 'icon' => 'fa-gauge',
         'tone' => ! $qOk ? null : ($qLeft < 50 ? 'danger' : ($qLeft < 200 ? 'warning' : 'success')), 'note' => $qOk ? implode(' · ', $qNote) : 'เช็คไม่ได้'],
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-layer-group'],
        ['label' => 'วันนี้', 'value' => number_format($stats['today']), 'icon' => 'fa-calendar-day'],
        ['label' => 'ส่ง SlipOK จริง', 'value' => number_format($stats['sent_slipok']), 'icon' => 'fa-paper-plane'],
        ['label' => 'สลิปซ้ำ', 'value' => number_format($stats['duplicates']), 'icon' => 'fa-copy', 'tone' => $stats['duplicates'] ? 'danger' : null],
        ['label' => 'ผ่าน (approve)', 'value' => number_format($stats['approved']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @unless($qOk)
        <p class="tr-hint">
            <i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i>
            เช็คโควตาไม่ได้ — {{ $q['message'] ?? 'เชื่อมต่อ SlipOK ไม่สำเร็จ' }} ·
            <a href="{{ route('admin.fortune.settings.index') }}" class="underline text-tr-link">ตั้งค่า SlipOK</a>
        </p>
    @endunless

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.slip-logs.index')" search="search" placeholder="ค้นหา user / transRef / ชื่อ / บิล">
            <select name="decision" class="tr-select" aria-label="ผลการตรวจ">
                <option value="">ผลทั้งหมด</option>
                @foreach ($decisions as $d)
                    <option value="{{ $d }}" @selected($filters['decision'] === $d)>{{ $d }}</option>
                @endforeach
            </select>
            <select name="platform" class="tr-select" aria-label="Platform">
                <option value="">ทุก platform</option>
                <option value="line" @selected($filters['platform'] === 'line')>LINE</option>
                <option value="facebook" @selected($filters['platform'] === 'facebook')>Facebook</option>
                <option value="telegram" @selected($filters['platform'] === 'telegram')>Telegram</option>
            </select>
            <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="tr-input w-auto" aria-label="วันที่เริ่มต้น" title="วันที่เริ่มต้น">
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="tr-input w-auto" aria-label="วันที่สิ้นสุด" title="วันที่สิ้นสุด">
            <label class="flex items-center gap-2 cursor-pointer text-sm">
                <input type="checkbox" name="dup_only" value="1" class="tr-check" @checked($filters['dup_only'])> เฉพาะสลิปซ้ำ
            </label>
            <label class="flex items-center gap-2 cursor-pointer text-sm">
                <input type="checkbox" name="sent_only" value="1" class="tr-check" @checked($filters['sent_only'])> เฉพาะที่ส่ง SlipOK จริง
            </label>
        </x-royal.toolbar>

        @if($logs->isEmpty())
            <x-royal.empty title="ยังไม่มีประวัติการตรวจสลิป" icon="fa-receipt" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>เวลา</th><th>บิล</th><th>ลูกค้า</th><th>ส่ง SlipOK</th><th>ผล</th><th class="num">ยอด</th>
                            <th>transRef</th><th>บัญชีปลายทาง</th><th>ผู้โอน</th><th>รูปสลิปที่ส่งไปตรวจ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td data-label="เวลา" class="whitespace-nowrap">
                                    <div>{{ $log->created_at?->format('d/m/Y') }}<span class="sub">{{ $log->created_at?->format('H:i:s') }} น. {{ $log->context }}</span></div>
                                </td>
                                <td data-label="บิล" class="whitespace-nowrap">
                                    @if ($log->fortune_reading_id)
                                        <div>
                                            <a href="{{ route('admin.fortune.celtic-cross.show', $log->fortune_reading_id) }}" class="font-semibold underline text-tr-link">#{{ $log->fortune_reading_id }}</a>
                                            <span class="sub">{{ $log->reading?->bill_reference }}</span>
                                        </div>
                                    @else
                                        <span class="text-tr-muted">ไม่มีบิล</span>
                                    @endif
                                </td>
                                <td data-label="ลูกค้า">
                                    <div>{{ $log->reading?->facebook_user_name ?? '—' }}<span class="sub uppercase">{{ $log->platform }}</span></div>
                                </td>
                                <td data-label="ส่ง SlipOK">
                                    @if ($log->sent_to_slipok)
                                        <span class="text-tr-success" title="ส่งไป SlipOK API จริง"><i class="fas fa-circle-check" aria-hidden="true"></i> ส่งแล้ว</span>
                                    @else
                                        <span class="text-tr-muted" title="ไม่ได้ส่ง (pre-check ตัด / ไม่มีสลิป)">—</span>
                                    @endif
                                </td>
                                <td data-label="ผล">
                                    <div>
                                        <div class="flex flex-wrap gap-1">
                                            <x-royal.status :tone="$decisionTone($log->decision)[0]" :icon="$decisionTone($log->decision)[1]" :label="(string) $log->decision" />
                                            @if ($log->is_duplicate)<x-royal.status tone="danger" icon="fa-copy" label="ซ้ำ" />@endif
                                        </div>
                                        @if ($log->to_our_account === true)
                                            <span class="sub text-tr-success">เข้าบัญชีร้าน</span>
                                        @elseif ($log->to_our_account === false)
                                            <span class="sub text-tr-warning">บัญชีอื่น</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="ยอด" class="num">{{ $log->amount ? '฿'.number_format((float) $log->amount, 2) : '—' }}</td>
                                <td data-label="transRef" class="font-mono text-xs break-all max-w-[140px]">{{ $log->trans_ref ?? '—' }}</td>
                                <td data-label="บัญชีปลายทาง" class="text-tr-muted">{{ $log->receiver_account ?? '—' }}</td>
                                <td data-label="ผู้โอน" class="text-tr-muted">{{ $log->sender_name ?? '—' }}</td>
                                <td data-label="รูปสลิป">
                                    @if ($log->slip_image_path)
                                        {{-- onerror: ไฟล์ถูกลบแล้ว (เกิน 30 วัน) → แสดงคำว่า "ลบแล้ว" แทนรูปแตก --}}
                                        <a href="{{ route('admin.fortune.slip-logs.image', $log->id) }}" target="_blank" rel="noopener" title="เปิดรูปสลิปที่ส่งไปตรวจ (ดูว่า QR ชัดไหม)">
                                            <img src="{{ route('admin.fortune.slip-logs.image', $log->id) }}" loading="lazy" alt="สลิป"
                                                 onerror="this.onerror=null;var s=document.createElement('span');s.className='tr-hint';s.title='ไฟล์รูปถูกลบแล้ว (เกิน 30 วัน หรือถูก deploy ลบก่อนแพตช์ 2026-06-05)';s.textContent='ลบแล้ว';this.closest('a').replaceWith(s);"
                                                 class="relative inline-block h-12 w-12 rounded-tr border border-tr-border object-cover transition-transform hover:z-10 hover:scale-[2.5]">
                                        </a>
                                    @else
                                        <span class="text-tr-muted" title="ไม่มีรูป (ไม่ได้เก็บ / purge หลัง 30 วัน)">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if(! $logs->isEmpty())
        {{ $logs->links('components.royal.pagination') }}
    @endif
</div>
@endsection
