<?php

/*
|--------------------------------------------------------------------------
| ศูนย์ปฏิบัติการสด (Live Ops) — จอแผนที่ไรเดอร์/ร้าน/งานส่งของของ Warroom + แอปแอดมิน
|--------------------------------------------------------------------------
|
| ใช้โดย App\Services\AdminApp\LiveOps\LiveOpsSnapshot และ LiveOpsDetail
| (GET /api/admin/live-ops/*) — ค่าทั้งหมดอ่านผ่าน config() เท่านั้น (ห้าม env() นอกไฟล์ config)
| สัญญา JSON: docs/ADMIN_APP_API.md หัวข้อ 11
|
*/

return [

    // อายุ cache ภาพรวม (วินาที) — ใช้ร่วมกันทุกแอดมิน จอหลายเครื่อง poll พร้อมกันก็คำนวณรอบเดียว
    'snapshot_ttl_seconds' => (int) env('LIVE_OPS_SNAPSHOT_TTL', 4),

    // ── เกณฑ์แจ้งเตือนต่องาน (jobs[].alerts) ──

    // งานรอไรเดอร์รับนานเกินกี่นาที → pending_over_sla
    'pending_sla_minutes' => (int) env('LIVE_OPS_PENDING_SLA_MINUTES', 5),

    // ไรเดอร์รับงานแล้วแต่ยังไม่ได้รับของนานเกินกี่นาที → pickup_too_long
    'pickup_too_long_minutes' => (int) env('LIVE_OPS_PICKUP_TOO_LONG_MINUTES', 30),

    // รับของแล้วแต่ยังไม่ถึงมือผู้ซื้อนานเกินกี่นาที → delivery_too_long
    'delivery_too_long_minutes' => (int) env('LIVE_OPS_DELIVERY_TOO_LONG_MINUTES', 45),

    // วางของแล้วรอปลดเงินนานเกินกี่ชั่วโมง → awaiting_release_long
    'awaiting_release_long_hours' => (int) env('LIVE_OPS_AWAITING_RELEASE_LONG_HOURS', 24),

    // ── หน้าต่างเวลา ──

    // งานที่จบไปไม่เกินกี่นาทียังโชว์บนแผนที่ (ติดธง recent)
    'recent_window_minutes' => 30,

    // ไรเดอร์ที่ส่งตำแหน่งมาภายในกี่ชั่วโมงถึงโชว์บนแผนที่
    'rider_window_hours' => 24,

    // เส้นทางย้อนหลังของหน้ารายละเอียดไรเดอร์ (นาที)
    'rider_trail_minutes' => 30,

    // เพดานจำนวนแถวต่อหมวด (กันภาพรวมบวมจน poll ทุก 3 วินาทีไม่ไหว)
    'caps' => [
        'riders' => 3000,
        'stores' => 5000,
        'jobs' => 1000,
        'recent_jobs' => 300,
        'demand_points' => 3000,
    ],

    // จุดเส้นทางสูงสุดที่ส่งให้จอ (เส้นทางจริงของไรเดอร์ถูกย่อให้เหลือไม่เกินนี้)
    'trail_max_points' => 500,

    // ความเร็วเฉลี่ยในเมือง (กม./ชม.) ใช้ประมาณเวลาถึงเมื่อไม่รู้ความเร็วจริง/ไรเดอร์จอดนิ่ง
    'avg_speed_kmh' => [
        'motorcycle' => 25,
        'bicycle' => 12,
        'car' => 22,
        'walk' => 5,
    ],

    // ความเร็ว GPS ต่ำกว่านี้ (กม./ชม.) ถือว่าจอด/ติดไฟแดง → ใช้ความเร็วเฉลี่ยแทน
    'min_moving_speed_kmh' => 8,
];
