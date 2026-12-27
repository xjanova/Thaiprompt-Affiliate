{{-- 🛡️ แผงตัดสินค่าวิ่งครึ่งหนึ่งของงานส่งไม่สำเร็จ (2026-12-27) — ตัวแปร: $job, $failureReview (RiderJobController::failureReviewPanel) --}}
@php
    $fr = $failureReview;
    $half = '฿'.number_format($fr['amount'], 2);
    $decide = fn (string $decision, string $title, string $message, string $confirm, string $tone, string $icon) => [
        'url' => route('admin.rider-jobs.failure-decision', [$job, $decision]), 'title' => $title, 'message' => $message,
        'reason' => 'required', 'reasonLabel' => $decision === 'reject' ? 'เหตุผลที่ไม่อนุมัติ (ไรเดอร์เห็นข้อความนี้)' : 'เหตุผลที่อนุมัติ',
        'confirm' => $confirm, 'tone' => $tone, 'icon' => $icon,
    ];
    $chargeAction = $decide('charge', 'อนุมัติ · หักจากเงินคืนลูกค้า', "ไรเดอร์ได้ {$half}\nระบบหักส่วนนี้จากลูกค้าตอนยกเลิกและคืนเงินออเดอร์ ถ้าส่งใหม่สำเร็จ แพลตฟอร์มเป็นผู้ออก", 'อนุมัติ', 'gold', 'fa-check');
    $platformAction = $decide('platform', 'อนุมัติ · แพลตฟอร์มจ่าย', "ไรเดอร์ได้ {$half} จากเงินของแพลตฟอร์ม ลูกค้าไม่ถูกหัก", 'อนุมัติ', 'gold', 'fa-building');
    $rejectAction = $decide('reject', 'ไม่อนุมัติค่าวิ่ง', 'ไรเดอร์ไม่ได้ค่าวิ่งงานนี้ ลูกค้าไม่ถูกหัก และนับเป็นงานที่ส่งไม่สำเร็จในกราฟของไรเดอร์', 'ไม่อนุมัติ', 'bad', 'fa-xmark');
@endphp
<div class="tr-card p-4 space-y-3" data-failure-review>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="text-base font-semibold"><i class="fas fa-scale-balanced"></i> ค่าวิ่งครึ่งหนึ่ง {{ $half }}</div>
        @include('admin.riders.partials.pill', ['pillTone' => $fr['tone'], 'pillText' => $fr['status_text'], 'pillIcon' => 'fa-gavel'])
    </div>

    @if ($fr['evidence'] !== [])
        <ul class="m-0 list-none space-y-1.5 p-0 text-sm">
            @foreach ($fr['evidence'] as $item)
                <li><i class="fas {{ $item['ok'] === true ? 'fa-circle-check text-tr-success' : ($item['ok'] === false ? 'fa-circle-xmark text-tr-danger' : 'fa-circle-question text-tr-muted') }}"></i> {{ $item['text'] }}</li>
            @endforeach
        </ul>
    @else
        <p class="m-0 text-sm text-tr-muted">งานนี้ปิดก่อนมีระบบตรวจหลักฐาน กรุณาดูรูปและเส้นทางประกอบ</p>
    @endif

    <div class="text-sm"><i class="fas fa-box"></i> {{ $fr['return_text'] }}{{ $job->failure_return_note ? ' — '.$job->failure_return_note : '' }}</div>
    <div class="text-sm"><i class="fas fa-user-clock"></i> ไรเดอร์คนนี้ใน 90 วัน: ส่งสำเร็จ <b class="tr-num">{{ $fr['history']['completed'] }}</b> · แจ้งไม่สำเร็จ <b class="tr-num">{{ $fr['history']['failed'] }}</b> · ไม่อนุมัติ <b class="tr-num">{{ $fr['history']['rejected'] }}</b></div>
    <div class="text-sm"><i class="fas fa-coins"></i> {{ $fr['payer_text'] }}</div>

    @if ($job->failure_review_note)
        <div class="text-sm text-tr-muted">{{ $fr['reviewer'] ? 'แอดมิน '.$fr['reviewer'].': ' : '' }}{{ $job->failure_review_note }}</div>
    @endif

    @if ($fr['can_decide'])
        <div class="flex flex-wrap gap-2">
            @if ($fr['can_charge'])
                <button type="button" class="tr-btn tr-btn-primary" @click="$dispatch('w1-action', @js($chargeAction))"><i class="fas fa-check"></i> อนุมัติ · หักจากลูกค้า</button>
            @endif
            <button type="button" class="tr-btn" @click="$dispatch('w1-action', @js($platformAction))"><i class="fas fa-building"></i> อนุมัติ · แพลตฟอร์มจ่าย</button>
            <button type="button" class="tr-btn text-tr-danger" @click="$dispatch('w1-action', @js($rejectAction))"><i class="fas fa-xmark"></i> ไม่อนุมัติ</button>
        </div>
    @endif
</div>
