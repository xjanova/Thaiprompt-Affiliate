<?php

/*
 * 🎁 ทิป / สติ๊กเกอร์ของขวัญ (2026-12-19)
 *
 * ถูก require จาก routes/api.php ภายในกลุ่ม prefix v1 + auth:sanctum
 * เงินเข้า-ออกทั้งหมดอยู่ใน GiftService (idempotent ด้วย idempotency_key) · throttle ทุกเส้นมี prefix ของตัวเอง
 * ความถี่ส่งจริงคุมใน GiftService ตามค่าที่แอดมินตั้ง — throttle ตรงนี้เป็นเพดานกันยิงรัว
 */

use App\Http\Controllers\Api\V1\GiftApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('gifts')->name('api.v1.gifts.')->controller(GiftApiController::class)->group(function () {
    Route::get('/catalog', 'catalog')->middleware('throttle:60,1,api-gifts-read')->name('catalog');
    Route::get('/targets', 'targets')->middleware('throttle:60,1,api-gifts-read')->name('targets');
    Route::post('/send', 'send')->middleware('throttle:30,1,api-gifts-send')->name('send');
    Route::get('/received', 'received')->middleware('throttle:60,1,api-gifts-read')->name('received');
    Route::get('/sent', 'sent')->middleware('throttle:60,1,api-gifts-read')->name('sent');
    // 🏅 ตู้ของแต่งเกียรติยศ (2026-12-20) — ตั้ง PIN ในแอปใช้ POST /wallet/pin เดิม
    Route::get('/cosmetics', 'cosmetics')->middleware('throttle:60,1,api-gifts-read')->name('cosmetics');
    Route::post('/cosmetics/{cosmetic}/equip', 'equip')->whereNumber('cosmetic')->middleware('throttle:30,1,api-gifts-equip')->name('cosmetics.equip');
    Route::post('/cosmetics/{cosmetic}/unequip', 'unequip')->whereNumber('cosmetic')->middleware('throttle:30,1,api-gifts-equip')->name('cosmetics.unequip');
});
