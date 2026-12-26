<?php

/*
|--------------------------------------------------------------------------
| ด่าน AI ตรวจสินค้าก่อนบันทึก (รูปตรงกับสินค้า / สินค้าผิดกฎหมาย)
|--------------------------------------------------------------------------
| ปิด/เปิดฉุกเฉินได้โดยไม่ต้อง deploy ผ่านตาราง settings (มีผลเหนือค่าในไฟล์นี้):
|   product_ai_check.enabled   (boolean)
|   product_ai_check.fail_open (boolean) true = AI ล่มแล้วยอมให้บันทึก
*/

return [
    'enabled' => (bool) env('PRODUCT_AI_CHECK_ENABLED', true),

    // AI ไม่ตอบ: false = ไม่ให้บันทึก (ปลอดภัยกว่า) · true = ปล่อยผ่านพร้อม log
    'fail_open' => (bool) env('PRODUCT_AI_CHECK_FAIL_OPEN', false),

    'model' => env('PRODUCT_AI_CHECK_MODEL', 'gpt-6-luna'),
    'timeout' => (int) env('PRODUCT_AI_CHECK_TIMEOUT', 20),

    // จำนวนครั้งที่ตรวจได้ต่อผู้ขายต่อชั่วโมง (กันยิงเผาโควต้า AI)
    'max_per_hour' => (int) env('PRODUCT_AI_CHECK_MAX_PER_HOUR', 120),
];
