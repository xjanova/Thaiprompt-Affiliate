<?php

/*
 * 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20) — สำหรับแอป
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum
 * เส้นทางจริงอยู่ใน routes/order_chat_endpoints.php (ใช้ร่วมกับหน้าเว็บ)
 */

use Illuminate\Support\Facades\Route;

Route::prefix('order-chat')->name('api.v1.order-chat.')->group(function () {
    require __DIR__.'/../order_chat_endpoints.php';
});
