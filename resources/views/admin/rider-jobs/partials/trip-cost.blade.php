{{-- ต้นทุนเที่ยววิ่งจาก GPS ของงานนี้ (ตัวแปร: $tripCost RiderTripCost) — แสดงผลอย่างเดียว --}}
<div class="tr-card p-4">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
        <div class="text-base font-semibold"><i class="fas fa-gas-pump text-tr-gold-ink"></i> ต้นทุนเที่ยวจาก GPS</div>
        <span class="text-xs text-tr-muted">ตัวเลขทดลอง ยังไม่จ่ายจริง</span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-sm">
        <div><div class="text-xs text-tr-muted">วิ่งจริง / คำนวณไว้</div><b class="tr-num">{{ number_format($tripCost->gps_km, 2) }} / {{ number_format($tripCost->planned_km, 2) }} กม.</b></div>
        <div><div class="text-xs text-tr-muted">ไปรับของ</div><b class="tr-num">{{ number_format($tripCost->approach_km, 2) }} กม.</b></div>
        <div><div class="text-xs text-tr-muted">รถติด / ทั้งเที่ยว</div><b class="tr-num">{{ number_format($tripCost->traffic_minutes, 1) }} / {{ number_format($tripCost->duration_minutes, 1) }} นาที</b></div>
        <div><div class="text-xs text-tr-muted">นอกเส้นทาง</div><b class="tr-num">{{ number_format($tripCost->off_route_m) }} ม.</b></div>
        <div><div class="text-xs text-tr-muted">ค่าวิ่งที่แจ้งไว้</div><b class="tr-num">฿{{ number_format($tripCost->quoted_earnings, 2) }}</b></div>
        <div><div class="text-xs text-tr-muted">ส่วนเพิ่ม (ระยะ / เชื้อเพลิง / รถติด)</div><b class="tr-num">฿{{ number_format($tripCost->distance_extra, 2) }} / {{ number_format($tripCost->fuel_extra, 2) }} / {{ number_format($tripCost->traffic_extra, 2) }}</b></div>
        <div><div class="text-xs text-tr-muted">ตามต้นทุนจริง</div><b class="tr-num">฿{{ number_format($tripCost->suggested_earnings, 2) }}</b></div>
        <div><div class="text-xs text-tr-muted">เชื้อเพลิงโดยประมาณ</div><b class="tr-num">฿{{ number_format($tripCost->fuel_cost, 2) }}</b></div>
    </div>
    <div class="text-xs text-tr-muted mt-2.5">{{ $tripCost->verdictText() }}@if (! empty($tripCost->vehicle['text'])) · {{ $tripCost->vehicle['text'] }}@endif · จุด GPS {{ number_format($tripCost->points_count) }} จุด</div>
</div>
