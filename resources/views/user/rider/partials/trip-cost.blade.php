{{-- ต้นทุนเที่ยววิ่งจาก GPS (ตัวแปร: $trip จาก RiderTripCost::toPayload) — ตัวเลขทดลอง ยังไม่จ่ายจริง --}}
<section class="nvm-card nvm-box" aria-labelledby="nvm-rd-trip-h" data-tour="rider.job.trip-cost">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Trip by GPS</small><h2 id="nvm-rd-trip-h">ระยะวิ่งจริงและต้นทุนเที่ยว</h2></div>
        <span class="nvm-chip nvm-chip--warn">{{ $trip['notice'] }}</span>
    </div>
    <div class="nvm-minis">
        <div class="nvm-mini"><small>วิ่งจริง (GPS)</small><b class="nvm-num">{{ number_format($trip['gps_km'], 2) }} กม.</b></div>
        <div class="nvm-mini"><small>ระยะที่คำนวณไว้</small><b class="nvm-num">{{ number_format($trip['planned_km'], 2) }} กม.</b></div>
        <div class="nvm-mini"><small>รถติด</small><b class="nvm-num">{{ number_format($trip['traffic_minutes'], 0) }} นาที</b></div>
        <div class="nvm-mini"><small>ค่าเชื้อเพลิงโดยประมาณ</small><b class="nvm-num">฿{{ number_format($trip['fuel_cost'], 2) }}</b></div>
    </div>
    <dl class="nvm-kv nvm-gap-t">
        <dt>ค่าวิ่งที่แจ้งไว้</dt><dd class="nvm-num">฿{{ number_format($trip['quoted_earnings'], 2) }}</dd>
        @if($trip['extra_total'] > 0)
            @if($trip['distance_extra'] > 0)<dt>ระยะที่วิ่งเพิ่ม</dt><dd class="nvm-num">+฿{{ number_format($trip['distance_extra'], 2) }}</dd>@endif
            @if($trip['fuel_extra'] > 0)<dt>เชื้อเพลิงตามขนาดเครื่อง</dt><dd class="nvm-num">+฿{{ number_format($trip['fuel_extra'], 2) }}</dd>@endif
            @if($trip['traffic_extra'] > 0)<dt>เวลารถติด</dt><dd class="nvm-num">+฿{{ number_format($trip['traffic_extra'], 2) }}</dd>@endif
        @endif
        <dt>ค่าวิ่งตามต้นทุนจริง</dt><dd class="nvm-num"><b>฿{{ number_format($trip['suggested_earnings'], 2) }}</b></dd>
        @if($trip['vehicle_text'])<dt>รถที่ใช้คำนวณ</dt><dd>{{ $trip['vehicle_text'] }}</dd>@endif
    </dl>
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>{{ $trip['verdict_text'] }}</p>
</section>
