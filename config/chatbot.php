<?php

/**
 * 🤖 บอทแชทของสมาชิก (บอทที่ร้านสร้างเองแล้วต่อกับ LINE OA ของร้าน)
 *
 * ค่า AI ของบอทเหล่านี้จ่ายจากคีย์กลางของเว็บ จึงต้องมีเพดานเสมอ ห้ามตั้งเป็นไม่จำกัด
 *
 * ⚠️ แก้ .env บน prod แล้วต้อง `php artisan config:cache` ทุกครั้ง (ห้ามเรียก env() นอกโฟลเดอร์ config/)
 */
return [

    'line' => [
        // ลูกค้าหนึ่งคนส่งให้บอทตอบได้กี่ข้อความต่อนาที
        'per_customer_per_minute' => (int) env('CHATBOT_LINE_PER_CUSTOMER_PER_MINUTE', 6),

        // บอทหนึ่งตัวเรียก AI ได้กี่ครั้งต่อนาที รวมลูกค้าทุกคน
        'per_bot_per_minute' => (int) env('CHATBOT_LINE_PER_BOT_PER_MINUTE', 20),

        // สมาชิกหนึ่งคนใช้ AI ได้กี่คำตอบต่อวัน รวมบอททุกตัวของเขา และรวมการทดสอบบอท
        'per_owner_per_day' => (int) env('CHATBOT_LINE_PER_OWNER_PER_DAY', 300),

        // ความยาวคำตอบสูงสุด (tokens) แม้เจ้าของบอทจะตั้งไว้มากกว่านี้
        'max_reply_tokens' => (int) env('CHATBOT_LINE_MAX_REPLY_TOKENS', 1500),
    ],

];
