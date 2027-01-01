<?php

/**
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (ผู้ซื้อ · ร้าน · ไรเดอร์) — 2026-12-20
 *
 * เจ้าของ: "เพิ่มแชทและโทรผ่านระบบเราระหว่างออเดอร์ ติดต่อกันง่าย ไรเดอร์ไม่ต้องเสียค่าโทรเอง"
 *
 * ค่าที่แอดมินปรับได้ (เปิด/ปิดแชท เปิด/ปิดโทร วันเก็บไฟล์ นาทีโทรสูงสุด ชั่วโมงก่อนปิดห้อง) อยู่ในตาราง settings
 * คีย์ order_chat.* — อ่านผ่าน App\Services\OrderChat\OrderChatSettings เท่านั้น ค่าในไฟล์นี้เป็นค่าเริ่มต้น
 *
 * ⚠️ แก้ .env บน prod แล้วต้อง `php artisan config:cache` ทุกครั้ง (ห้ามเรียก env() นอกโฟลเดอร์ config/)
 */
return [

    // ===== ค่าเริ่มต้นของสวิตช์แอดมิน (settings: order_chat.*) =====
    'defaults' => [
        'enabled' => true,
        'calls_enabled' => true,
        // ลูกค้าโทรสอบถามร้านได้ตอนร้านเปิด โดยยังไม่มีออเดอร์ (เจ้าของ 2026-12-30)
        'shop_calls_enabled' => true,
        // ลบรูป/ข้อความเสียงอัตโนมัติหลังกี่วัน (ตัวข้อความยังอยู่ให้แอดมินดูข้อพิพาท)
        'media_retention_days' => 30,
        // โทรได้นานสุดกี่นาทีต่อสาย (ครบแล้วตัดสาย)
        'max_call_minutes' => 15,
        // ออเดอร์ส่งถึง/ยกเลิกแล้วกี่ชั่วโมง ห้องแชทเป็นอ่านอย่างเดียว
        'read_only_after_hours' => 6,
        // บันทึกเสียงสายไว้เป็นหลักฐานกันโกง — ทำงานเมื่อตั้ง R2 ครบเท่านั้น (ไม่ครบ = ไม่อัดและไม่ขึ้นป้าย)
        'call_recording_enabled' => true,
        // เก็บเสียงสายกี่วันแล้วลบทิ้ง (เจ้าของ 2027-01-01: ไม่เกิน 7 วัน — เพดานบังคับใน OrderChatSettings)
        'call_recording_days' => 7,
    ],

    // ===== realtime (ตอนนี้ใช้ short polling — Reverb ยังไม่ได้รันบน prod) =====
    'poll' => [
        // หน้าแชทเปิดอยู่ ดึงข้อความใหม่ทุกกี่มิลลิวินาที
        'chat_ms' => 3000,
        // ระหว่างโทร/เรียกสาย ดึงสถานะสายทุกกี่มิลลิวินาที
        'call_ms' => 1500,
        // ถือว่ายังเปิดหน้าแชทอยู่นานเท่านี้หลังดึงครั้งล่าสุด (ไม่ต้อง push) — วินาที
        'viewing_seconds' => 12,
    ],

    // ===== กันยิงรัว =====
    'limits' => [
        'messages_per_minute' => 20,
        'media_per_10_minutes' => 12,
        'calls_per_10_minutes' => 6,
        // สายสอบถามร้าน (กันโทรก่อกวน): ลูกค้าคนเดิมโทรร้านเดิมใน 10 นาที / โทรทุกร้านรวมกันใน 1 ชั่วโมง
        'shop_calls_per_10_minutes' => 3,
        'shop_calls_per_hour' => 10,
        // แจ้งเตือนข้อความใหม่ถึงผู้รับคนเดียวกันในห้องเดียวกันไม่เกิน 1 ครั้งต่อกี่วินาที
        'notify_throttle_seconds' => 45,
        'max_text_length' => 1000,
        'max_image_kb' => 8192,
        'max_voice_kb' => 3072,
        'max_voice_seconds' => 60,
    ],

    // ===== การโทร =====
    'calls' => [
        // เรียกสายแล้วไม่รับภายในกี่วินาที = สายที่ไม่ได้รับ
        'ring_seconds' => 45,
        // ระหว่างคุย ฝั่งใดหายไป (ไม่ดึงสถานะ) เกินกี่วินาที = วางสายให้
        'heartbeat_timeout_seconds' => 30,
        'stun_urls' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'ORDER_CALL_STUN_URLS',
            'stun:stun.cloudflare.com:3478,stun:stun.l.google.com:19302'
        ))))),
        // รีเลย์ของเราเอง (coturn) — ทางหลัก เสนอให้เบราว์เซอร์ก่อน Cloudflare เสมอ (ตั้งไม่ครบ = ข้าม)
        // ติดตั้งและเปิดใช้: docs/order-call-relay-setup.md
        'own_turn' => [
            // คั่นด้วยจุลภาค เช่น turn:relay.example.com:3478?transport=udp,turn:relay.example.com:3478?transport=tcp
            'urls' => array_values(array_filter(array_map('trim', explode(',', (string) env('ORDER_CALL_TURN_URLS', ''))))),
            // ความลับร่วมกับ static-auth-secret ของ coturn (ไม่เคยออกไปถึงเครื่องผู้ใช้)
            'secret' => env('ORDER_CALL_TURN_SECRET'),
        ],
        // Cloudflare Realtime TURN — ทางสำรองเมื่อรีเลย์ของเราหยุด (ไม่ตั้ง = ไม่มีทางสำรอง)
        'cloudflare_turn' => [
            'key_id' => env('CLOUDFLARE_TURN_KEY_ID'),
            'api_token' => env('CLOUDFLARE_TURN_KEY_API_TOKEN'),
            'endpoint' => env('CLOUDFLARE_TURN_ENDPOINT', 'https://rtc.live.cloudflare.com/v1/turn/keys/{key_id}/credentials/generate-ice-servers'),
        ],
    ],

    // ===== สายสอบถามร้าน (ลูกค้าโทรถามตอนร้านเปิด ยังไม่ต้องมีออเดอร์) =====
    'shop_calls' => [
        // แอปรุ่นแรกที่รับสายสอบถามได้ — รุ่นเก่ากว่านี้เด้งแจ้งเตือนแต่เปิดจอรับสายไม่ได้ จึงไม่นับว่ารับสายได้
        'min_app_version' => env('SHOP_CALL_MIN_APP_VERSION', '3.412.0'),
        // เครื่องที่ไม่เปิดแอปนานกว่านี้ (วัน) ไม่นับว่ารับสายได้
        'app_active_days' => 14,
        // หน้าเว็บร้านที่เปิดอยู่ถามสายเข้าทุกกี่มิลลิวินาที
        'listen_ms' => 8000,
        // หน้าเว็บร้านเงียบเกินกี่วินาที = ถือว่าปิดหน้าไปแล้ว (ต้องนานกว่า listen_ms หลายเท่า)
        'web_seconds' => 40,
    ],

    // ===== ที่เก็บรูป/ข้อความเสียง (ไฟล์ส่วนตัว เปิดผ่านลิงก์ลงชื่ออายุสั้นเท่านั้น) =====
    'media' => [
        // auto = มี R2 ครบใช้ R2 ไม่งั้นใช้ดิสก์ในเครื่อง (storage/app/order-chat — ไม่อยู่ใต้ public)
        'driver' => env('ORDER_CHAT_MEDIA_DRIVER', 'auto'),
        'prefix' => 'order-chat',
        // ลิงก์ดูรูป/ฟังเสียงมีอายุกี่นาที
        'url_ttl_minutes' => 60,
        // ไม่ตั้งกุญแจ ORDER_CHAT_R2_* = ใช้กุญแจ R2 ชุดเดียวกับเสียงดูดวง (FORTUNE_VOICE_R2_*)
        // ⚠️ bucket ต้องตั้งเองเสมอ (ORDER_CHAT_R2_BUCKET) และต้องเป็น bucket ส่วนตัว — ไม่ยืม bucket เสียงดูดวง
        //    เพราะ bucket นั้นเปิดสาธารณะ (FORTUNE_VOICE_R2_PUBLIC_URL) รูป/เสียงในแชทห้ามเปิดดูได้โดยไม่มีลิงก์ลงชื่อ
        //    ไม่ตั้ง bucket = เก็บในเครื่อง (storage/app/order-chat)
        'r2' => [
            'account_id' => env('ORDER_CHAT_R2_ACCOUNT_ID', env('FORTUNE_VOICE_R2_ACCOUNT_ID')),
            'access_key_id' => env('ORDER_CHAT_R2_ACCESS_KEY_ID', env('FORTUNE_VOICE_R2_ACCESS_KEY_ID')),
            'secret_access_key' => env('ORDER_CHAT_R2_SECRET_ACCESS_KEY', env('FORTUNE_VOICE_R2_SECRET_ACCESS_KEY')),
            'bucket' => env('ORDER_CHAT_R2_BUCKET'),
        ],
    ],

];
