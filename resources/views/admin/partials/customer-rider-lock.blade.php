{{--
 | 💛 การ์ด "ลูกค้าล็อกไรเดอร์คนโปรด" ในหน้าออเดอร์ของแอดมิน (2026-12-20) — ร้านค้า + ตลาดสด
 | ใช้: @include('admin.partials.customer-rider-lock', ['order' => $order])
 | แสดง: ไรเดอร์ที่ลูกค้าเลือก · ใครล็อก · ล็อกเมื่อไร · สถานะล่าสุด (ส่งงานให้แล้ว / รับงาน / ปฏิเสธ / หมดเวลา / ออฟไลน์ / ไม่ว่าง)
 | ไม่ได้ล็อก = ไม่แสดง
 --}}
@php
    $crlLock = app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($order, 'admin');
    $crlTime = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '-';
@endphp

@if($crlLock)
    <div class="tp-card rounded-2xl border-l-4 border-amber-400 dark:border-amber-500" style="padding:16px; {{ $crlStyle ?? '' }}">
        <div class="tp-section-h" style="margin-bottom:10px;">💛 ลูกค้าล็อกไรเดอร์คนโปรด</div>
        <div style="display:grid; grid-template-columns:minmax(110px,auto) 1fr; gap:6px 12px; font-size:13px;">
            <span style="color:var(--ink2);">ไรเดอร์</span>
            <span>
                @if(\Illuminate\Support\Facades\Route::has('admin.riders.show'))
                    <a href="{{ route('admin.riders.show', $crlLock['rider']['rider_id']) }}" class="w1-link">{{ $crlLock['rider']['display_name'] }}</a>
                @else
                    {{ $crlLock['rider']['display_name'] }}
                @endif
                <span style="color:var(--ink2);">(#{{ $crlLock['rider']['rider_id'] }})</span>
            </span>
            <span style="color:var(--ink2);">ล็อกโดย</span>
            <span>ลูกค้า{{ $crlLock['locked_by'] ? ' · '.($crlLock['locked_by']['name'] ?? '-').' (#'.$crlLock['locked_by']['id'].')' : '' }}</span>
            <span style="color:var(--ink2);">ล็อกเมื่อ</span><span class="tp-num">{{ $crlTime($crlLock['locked_at']) }}</span>
            <span style="color:var(--ink2);">สถานะ</span>
            <span>
                <b>{{ $crlLock['status_label'] }}</b>
                @if($crlLock['status_at'])<span class="tp-num" style="color:var(--ink2);"> · {{ $crlTime($crlLock['status_at']) }}</span>@endif
            </span>
            <span style="color:var(--ink2);">เวลาให้รับก่อน</span><span class="tp-num">{{ $crlLock['lock_seconds'] }} วินาที</span>
        </div>
    </div>
@endif
