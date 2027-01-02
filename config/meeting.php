<?php

/**
 * ห้องประชุมไทยพร้อม — ภาพ เสียง แชร์หน้าจอ และสไลด์ ผ่านรีเลย์ LiveKit ของเราเอง (2026-12-30)
 *
 * ⚠️ แก้ .env บน prod แล้วต้อง `php artisan config:cache` ทุกครั้ง (ห้ามเรียก env() นอกโฟลเดอร์ config/)
 */
return [

    'livekit' => [
        // ที่อยู่ที่เบราว์เซอร์ต่อเข้า เช่น wss://rtc.example.com:8443
        'url' => env('LIVEKIT_URL'),
        // ที่อยู่ที่เซิร์ฟเวอร์เราใช้สั่งห้อง (ว่าง = แปลงจาก url)
        'api_url' => env('LIVEKIT_API_URL'),
        'key' => env('LIVEKIT_API_KEY'),
        'secret' => env('LIVEKIT_API_SECRET'),
    ],

    // บัตรเข้าห้องอายุกี่นาที (ต่อเข้าห้องแล้วรีเลย์ต่ออายุให้เอง)
    'token_minutes' => 120,

    // คนต่อห้องสูงสุด
    'max_participants' => (int) env('MEETING_MAX_PARTICIPANTS', 100),

    // สไลด์ PDF ขนาดสูงสุด (KB)
    'slides_max_kb' => 40960,

    // ช่อง YouTube ที่เลือกคลิปมาฉายในห้องได้ (ช่องไทยพร้อมอ่านรหัสจาก config/marketing_library.php)
    'clip_channels' => [
        'thaiprompt' => ['label' => 'ไทยพร้อม', 'id' => null],
        'metalx' => ['label' => 'Metal-X', 'id' => 'UCEfNuxMsSvg8OTUzo53yIYg'],
    ],
];
