{{--
 | 💛 การ์ด "ลูกค้าล็อกไรเดอร์คนโปรด" ในหน้าออเดอร์ของแอดมิน (2026-12-20) — ร้านค้า + ตลาดไทยพร้อม
 | ใช้: @include('admin.partials.customer-rider-lock', ['order' => $order])
 | แสดง: ไรเดอร์ที่ลูกค้าเลือก · ใครล็อก · ล็อกเมื่อไร · สถานะล่าสุด (ส่งงานให้แล้ว / รับงาน / ปฏิเสธ / หมดเวลา / ออฟไลน์ / ไม่ว่าง)
 | ไม่ได้ล็อก = ไม่แสดง
 --}}
@php
    $crlLock = app(\App\Services\Rider\CustomerRiderLockService::class)->presentFor($order, 'admin');
    $crlTime = fn ($iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d/m/Y H:i:s') : '-';
@endphp

@if($crlLock)
    <div class="tr-card rounded-xl border-l-4 border-tr-warning p-4" style="{{ $crlStyle ?? '' }}">
        <div class="text-base font-semibold mb-2.5"><i class="fas fa-heart text-tr-gold-ink" aria-hidden="true"></i> ลูกค้าล็อกไรเดอร์คนโปรด</div>
        <div class="grid grid-cols-[minmax(110px,auto)_1fr] text-sm gap-x-3 gap-y-1.5">
            <span class="text-tr-muted">ไรเดอร์</span>
            <span>
                @if(\Illuminate\Support\Facades\Route::has('admin.riders.show'))
                    <a href="{{ route('admin.riders.show', $crlLock['rider']['rider_id']) }}" class="w1-link">{{ $crlLock['rider']['display_name'] }}</a>
                @else
                    {{ $crlLock['rider']['display_name'] }}
                @endif
                <span class="text-tr-muted">(#{{ $crlLock['rider']['rider_id'] }})</span>
            </span>
            <span class="text-tr-muted">ล็อกโดย</span>
            <span>ลูกค้า{{ $crlLock['locked_by'] ? ' · '.($crlLock['locked_by']['name'] ?? '-').' (#'.$crlLock['locked_by']['id'].')' : '' }}</span>
            <span class="text-tr-muted">ล็อกเมื่อ</span><span class="tr-num">{{ $crlTime($crlLock['locked_at']) }}</span>
            <span class="text-tr-muted">สถานะ</span>
            <span>
                <b>{{ $crlLock['status_label'] }}</b>
                @if($crlLock['status_at'])<span class="tr-num text-tr-muted"> · {{ $crlTime($crlLock['status_at']) }}</span>@endif
            </span>
            <span class="text-tr-muted">เวลาให้รับก่อน</span><span class="tr-num">{{ $crlLock['lock_seconds'] }} วินาที</span>
        </div>
    </div>
@endif
