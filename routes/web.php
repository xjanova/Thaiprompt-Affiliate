<?php

use App\Http\Controllers\Auth\LineLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SetupController;
use App\Http\Controllers\Frontend\HomeController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TPIXWhitepaperController;
use App\Http\Middleware\CheckRole;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// ⚠️ ROOT ROUTE - ต้องอยู่ก่อน routes อื่นทั้งหมด
// FIX: MethodNotAllowedHttpException - The GET method is not supported for route /
// ใช้ Route::match() เพื่อรองรับทั้ง GET และ HEAD methods อย่างชัดเจน
Route::match(['GET', 'HEAD'], '/', [HomeController::class, 'index'])->name('home');

// PWA Offline Fallback Page
Route::get('/offline', function () {
    return view('offline');
})->name('offline');

// PWA Manifest — แอปสมาชิก + แอปหลังบ้าน (รายละเอียดใน PwaManifestController)
// ⚠️ ห้ามใส่ middleware auth: เบราว์เซอร์ดึง manifest แบบไม่ส่งคุกกี้
Route::get('/manifest.json', [\App\Http\Controllers\PwaManifestController::class, 'member'])->name('manifest.json');
Route::get('/manifest-admin.json', [\App\Http\Controllers\PwaManifestController::class, 'admin'])->name('manifest.admin');

// Prompt to Web Routes
// ⚠️ Public Tool: Prompt-to-web generator ต้องถูก index โดย search engines
Route::prefix('prompt-to-web')->name('prompt-to-web.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\PromptToWebController::class, 'index'])->name('index');
    Route::post('/generate', [\App\Http\Controllers\PromptToWebController::class, 'generate'])->name('generate');
    Route::post('/{id}/improve', [\App\Http\Controllers\PromptToWebController::class, 'improve'])->name('improve');
    Route::match(['GET', 'HEAD'], '/preview/{slug}', [\App\Http\Controllers\PromptToWebController::class, 'preview'])->name('preview');
    Route::match(['GET', 'HEAD'], '/show/{slug}', [\App\Http\Controllers\PromptToWebController::class, 'show'])->name('show');
    Route::match(['GET', 'HEAD'], '/list', [\App\Http\Controllers\PromptToWebController::class, 'list'])->name('list');
    Route::delete('/{id}', [\App\Http\Controllers\PromptToWebController::class, 'delete'])->name('delete');
});

// Sitemap
// ⚠️ SEO Critical: Search engines ใช้ HEAD request ตรวจสอบ sitemap
Route::match(['GET', 'HEAD'], '/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

// robots.txt (dynamic) — ต้องลบไฟล์ public/robots.txt ออกแล้ว route นี้ถึงจะทำงาน
// (web server เสิร์ฟไฟล์ static ก่อน routing ตาม .htaccess REQUEST_FILENAME !-f)
Route::match(['GET', 'HEAD'], '/robots.txt', [SitemapController::class, 'robots'])->name('robots');

// 📜 ใบประกาศแต่งตั้งผู้จัดการเขตแบบออนไลน์ (2026-12-18) — สาธารณะ ตรวจสอบได้ด้วยรหัสสุ่มในลิงก์/QR
Route::prefix('certificates/zone-manager')->name('zone-certificate.')->middleware('throttle:60,1')->group(function () {
    Route::get('/{code}', [\App\Http\Controllers\ZoneCertificateController::class, 'show'])->name('show');
    Route::get('/{code}/print/{type}', [\App\Http\Controllers\ZoneCertificateController::class, 'print'])
        ->whereIn('type', ['letter', 'certificate'])->name('print');
});

// 💼 บัตรแนะนำตัวของสมาชิกแบบลิงก์สาธารณะ — รหัสสุ่มในลิงก์ ปิดลิงก์แล้วเป็น 404 ทันที
Route::prefix('business-card/{token}')->name('business-card.')->middleware('throttle:120,1')
    ->where(['token' => '[a-z0-9]{20}'])->group(function () {
        Route::get('/', [\App\Http\Controllers\BusinessCardShareController::class, 'show'])->name('show');
        Route::get('/photo', [\App\Http\Controllers\BusinessCardShareController::class, 'photo'])->name('photo');
        Route::get('/preview', [\App\Http\Controllers\BusinessCardShareController::class, 'preview'])->name('preview');
    });

// 🪪 ตรวจสอบบัตรสมาชิก/บัตรไรเดอร์จาก QR — สาธารณะ รหัสสุ่ม แสดงเฉพาะสิ่งที่พิมพ์อยู่บนบัตรและสถานะล่าสุด
Route::prefix('id/{token}')->name('id-card.verify')->middleware('throttle:60,1')->where(['token' => '[a-z0-9]{16}'])
    ->controller(\App\Http\Controllers\IdCardVerifyController::class)->group(function () {
        Route::get('/', 'show');
        Route::get('/photo', 'photo')->name('.photo');
    });

// Language Switching
Route::get('/lang/{locale}', [LanguageController::class, 'switch'])->name('lang.switch');

// Translation API Routes (with rate limiting: 60 requests per minute)
Route::prefix('api/translate')->name('api.translate.')->middleware('throttle:60,1')->group(function () {
    Route::post('/', [\App\Http\Controllers\TranslationController::class, 'translate'])->name('text');
    Route::post('/batch', [\App\Http\Controllers\TranslationController::class, 'translateBatch'])->name('batch');
    Route::get('/languages', [\App\Http\Controllers\TranslationController::class, 'languages'])->name('languages');
    Route::post('/detect', [\App\Http\Controllers\TranslationController::class, 'detect'])->name('detect');
    Route::get('/status', [\App\Http\Controllers\TranslationController::class, 'status'])->name('status');
});

// 🗑️ (2026-10-13) ลบหน้า certificate.verify / certificate.share ของ Academy เดิมแล้ว

// Setup Routes
// ⚠️ Setup: ระบบติดตั้งครั้งแรก - สร้าง Super Admin (Step-by-Step Wizard)
Route::prefix('setup')->name('setup.')->group(function () {
    Route::get('/', [SetupController::class, 'index'])->name('index');
    Route::post('/', [SetupController::class, 'store'])->name('store');

    // API endpoints สำหรับ wizard
    Route::post('/test-database', [SetupController::class, 'testDatabase'])->name('test-database');
    Route::post('/save-database', [SetupController::class, 'saveDatabase'])->name('save-database');
    Route::post('/run-migrations', [SetupController::class, 'runMigrations'])->name('run-migrations');
    Route::post('/run-seeders', [SetupController::class, 'runSeeders'])->name('run-seeders');
});

// Authentication Routes
// ⚠️ Authentication: หน้า login/register ต้องรองรับ HEAD method
// 🌐 external.browser: เปิดจาก LINE → เด้งไปเบราว์เซอร์หลักของเครื่องก่อน (คุกกี้ LINE แยกจาก Chrome/Safari)
Route::middleware(['external.browser', 'guest'])->group(function () {
    Route::match(['GET', 'HEAD'], '/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware(['turnstile:login', 'throttle.login']);

    Route::match(['GET', 'HEAD'], '/register', [RegisterController::class, 'showRegistrationForm'])->name('register');
    Route::post('/register', [RegisterController::class, 'register'])->middleware('turnstile:register');

    // 🔑 ลืมรหัสผ่าน (ข้อ 13 เจ้าของตัดสิน 2026-12-19) — ส่งลิงก์ทางอีเมล แล้วตั้งรหัสผ่านใหม่
    Route::match(['GET', 'HEAD'], '/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
    Route::post('/forgot-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'sendResetLinkEmail'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::match(['GET', 'HEAD'], '/reset-password/{token}', [\App\Http\Controllers\Auth\PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [\App\Http\Controllers\Auth\PasswordResetController::class, 'reset'])
        ->middleware('throttle:10,1')->name('password.update');

    // LINE Login Routes (redirect ต้องอยู่ใน guest — สำหรับผู้ใช้ที่ยังไม่ได้ login)
    Route::match(['GET', 'HEAD'], '/auth/line', [LineLoginController::class, 'redirect'])->name('line.login');
    Route::match(['GET', 'HEAD'], '/auth/line/register-guide', function () {
        return view('auth.line-register-guide');
    })->name('line.register.guide');

    // Facebook OAuth Login (Socialite)
    Route::match(['GET', 'HEAD'], '/auth/facebook', [\App\Http\Controllers\Auth\FacebookLoginController::class, 'redirect'])->name('facebook.login');

    // Google OAuth Login (Socialite) — ค่า Client ID/Secret จาก DB (/admin/auth/google-oauth) ยังไม่ตั้งค่า = ปุ่มซ่อน
    Route::match(['GET', 'HEAD'], '/auth/google', [\App\Http\Controllers\Auth\GoogleLoginController::class, 'redirect'])->name('google.login');
});

// ✅ Facebook callback ต้องอยู่นอก guest middleware
// เพราะ FB redirect กลับมาเฉพาะ guest flow (ไม่มี link mode)
Route::match(['GET', 'HEAD'], '/auth/facebook/callback', [\App\Http\Controllers\Auth\FacebookLoginController::class, 'callback'])->name('facebook.callback');

// ✅ Google callback อยู่นอก guest middleware เหมือน Facebook (URI นี้ต้องลงทะเบียนใน Google Cloud ตรงตัวอักษร)
Route::match(['GET', 'HEAD'], '/auth/google/callback', [\App\Http\Controllers\Auth\GoogleLoginController::class, 'callback'])->name('google.callback');

// ✅ LINE callback ต้องอยู่นอก guest middleware
// เพราะทั้ง guest (login) และ authenticated users (link LINE) ต้องเข้าถึงได้
// ถ้าอยู่ใน guest → authenticated users ที่ทำ LINE link จะถูก redirect ไป /home แทน
Route::match(['GET', 'HEAD'], '/auth/line/callback', [LineLoginController::class, 'callback'])->name('line.callback');

// LINE Login Mobile App Callback (public - รับ callback จาก LINE OAuth แล้ว redirect ไป app deep link)
Route::match(['GET', 'HEAD'], '/auth/line/mobile-callback', [LineLoginController::class, 'mobileCallback'])
    ->name('line.mobile.callback');

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Public Recruit Page Routes
// ⚠️ Affiliate Critical: Recruit links สำคัญสำหรับระบบ MLM/Affiliate
Route::prefix('recruit')->name('recruit.')->group(function () {
    Route::match(['GET', 'HEAD'], '/{member_code}', [\App\Http\Controllers\RecruitController::class, 'show'])->name('show');
    Route::post('/track-behavior', [\App\Http\Controllers\RecruitController::class, 'trackBehavior'])->name('track-behavior');
});

// LINE Account Linking (for authenticated users)
Route::middleware('auth')->group(function () {
    Route::get('/auth/line/link', [LineLoginController::class, 'link'])->name('line.link');
    Route::get('/auth/line/link/callback', [LineLoginController::class, 'linkCallback'])->name('line.link.callback');
    Route::post('/auth/line/unlink', [LineLoginController::class, 'unlink'])->name('line.unlink');
});

// 🔒 (2026-12-23) ยืนยันตัวเจ้าของบัญชี ก่อนใช้ PIN ที่เพิ่งตั้งบนเว็บ หรือเปลี่ยน LINE ที่ใช้เข้าสู่ระบบ
Route::middleware('auth')
    ->prefix('account/confirm/{purpose}')
    ->whereIn('purpose', \App\Services\Security\OwnerConfirmationService::PURPOSES)
    ->controller(\App\Http\Controllers\OwnerConfirmationController::class)
    ->group(function () {
        Route::get('/', 'show')->name('account.confirm');
        Route::post('/', 'confirm')->middleware('throttle:10,1,web-owner-confirm')->name('account.confirm.submit');
        Route::post('/code', 'sendCode')->middleware('throttle:5,10,web-owner-confirm-code')->name('account.confirm.code');
        Route::post('/line', 'line')->middleware('throttle:10,1,web-owner-confirm-line')->name('account.confirm.line');
    });

// Mobile App Web-Based Login (PKCE Authentication)
// สำหรับ mobile app login ผ่านเว็บอย่างปลอดภัย
Route::prefix('mobile-login')->name('mobile-login.')->group(function () {
    // แสดงหน้า login (public)
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\MobileLoginController::class, 'show'])->name('show');

    // ดำเนินการ login
    // 🔒 แก้ 2026-12-18: เดิมไม่มี throttle เลย = ทางเลี่ยง brute force ของ POST /login
    //    throttle.login (ล็อก IP/อีเมลหลังผิดหลายครั้ง ตาม config/ratelimit.php) + ไม่เกิน 6 ครั้ง/นาที/IP
    Route::post('/login', [\App\Http\Controllers\MobileLoginController::class, 'login'])
        ->middleware(['throttle.login', 'throttle:6,1,web-mobile-login'])
        ->name('login');

    // อนุมัติให้แอพเข้าถึง (ต้อง auth แล้ว)
    // 🩹 (2026-05-08) action: authorize → authorizeApp (PHP signature clash with Controller::authorize)
    //   URL คงเดิม /authorize เพื่อ backward-compat กับ mobile app ที่ deploy แล้ว
    Route::post('/authorize', [\App\Http\Controllers\MobileLoginController::class, 'authorizeApp'])
        ->middleware('auth')
        ->name('authorize');

    // ปฏิเสธการ authorize
    Route::post('/deny', [\App\Http\Controllers\MobileLoginController::class, 'deny'])->name('deny');

    // "ใช้บัญชีอื่น" — ออกจากระบบเว็บในเบราว์เซอร์นี้แล้วกลับหน้าเข้าสู่ระบบของแอป (POST + CSRF)
    Route::post('/switch-account', [\App\Http\Controllers\MobileLoginController::class, 'switchAccount'])->name('switch-account');
});

// Mobile Web Session (เปิดหน้าเว็บจากแอพพร้อม authentication)
// ใช้สำหรับ: Wallet topup, Payment pages, Settings, หน้าร้าน/เครือข่ายบนเว็บ
// 🔐 (2026-09-25) PLAY-16/SHOP-15: เดิมเป็น closure ที่ GET ครั้งเดียว = ล็อกอิน + redirect ไปไหนก็ได้
//    (open redirect + login CSRF) → ย้ายไป MobileWebSessionController:
//    GET แสดงหน้ายืนยัน (ไม่เผา token) · POST (มี CSRF) ใช้ token ครั้งเดียวแล้วล็อกอิน
//    ปลายทางผ่าน App\Support\WebSessionRedirect เท่านั้น
Route::get('/mobile-web-session', [\App\Http\Controllers\Auth\MobileWebSessionController::class, 'show'])
    ->middleware('throttle:30,1,web-mobile-session-show')
    ->name('mobile-web-session');
Route::post('/mobile-web-session', [\App\Http\Controllers\Auth\MobileWebSessionController::class, 'consume'])
    ->middleware('throttle:10,1,web-mobile-session-consume')
    ->name('mobile-web-session.consume');

// Language Switcher (Public - no auth required)
Route::prefix('language')->name('language.')->group(function () {
    Route::get('/switch/{lang}', [\App\Http\Controllers\LanguageSwitcherController::class, 'switch'])->name('switch');
    Route::get('/current', [\App\Http\Controllers\LanguageSwitcherController::class, 'current'])->name('current');
});

// LINE Registration - บังคับเพิ่มเพื่อน LINE OA ก่อนสมัคร
// ✅ ระบบใหม่: polling session + auto-redirect หลังสมัครเสร็จ
Route::prefix('line/registration')->name('line.registration.')->group(function () {
    // หน้าสมัครสมาชิก - แสดง QR Code และ polling status
    // 🔒 guest (2026-12-18 เจ้าของสั่ง): เครื่องที่ล็อกอินอยู่แล้วกดลิงก์ชวน → ไปแดชบอร์ด ไม่โผล่หน้าสมัครจนกว่าจะออกจากระบบ
    Route::get('/', [\App\Http\Controllers\LineRegistrationController::class, 'showRegister'])->middleware(['external.browser', 'guest'])->name('register');

    // API: เช็คสถานะ session (สำหรับ polling)
    Route::get('/status/{token}', [\App\Http\Controllers\LineRegistrationController::class, 'checkStatus'])->name('status');

    // API: บันทึกการคลิกปุ่มเพิ่มเพื่อน
    Route::post('/click/{token}', [\App\Http\Controllers\LineRegistrationController::class, 'recordAddFriendClick'])->name('click');

    // หน้า complete - auto-login และ redirect ไปอัพเดทข้อมูล
    Route::get('/complete/{token}', [\App\Http\Controllers\LineRegistrationController::class, 'completeRegistration'])->name('complete');

    // API: ยกเลิก session
    Route::post('/cancel/{token}', [\App\Http\Controllers\LineRegistrationController::class, 'cancelSession'])->name('cancel');
});

// OTP Routes
// 🔒 แก้ 2026-12-18: เดิมเปิดสาธารณะไม่มี throttle เลย → ยิงส่ง SMS / ไล่เดารหัสได้ไม่จำกัด
//    จำกัดต่อ IP (send กับ resend คือการส่งเหมือนกัน ใช้ตัวนับเดียวกัน) — ตัวนับต่อเบอร์อยู่ใน OtpVerification
Route::prefix('otp')->name('otp.')->group(function () {
    Route::post('/send', [OtpController::class, 'send'])->middleware('throttle:5,1,web-otp-send')->name('send');
    Route::post('/verify', [OtpController::class, 'verify'])->middleware('throttle:10,1,web-otp-verify')->name('verify');
    Route::post('/resend', [OtpController::class, 'resend'])->middleware('throttle:5,1,web-otp-send')->name('resend');
    Route::get('/status', [OtpController::class, 'status'])->middleware('throttle:30,1,web-otp-status')->name('status');
});

// Frontend Routes
// NOTE: Root route '/' ถูกย้ายไปไว้ต้นไฟล์แล้ว (line 26)

// Original Home Page
// ⚠️ SEO Critical: Landing pages ต้องรองรับ HEAD method
Route::match(['GET', 'HEAD'], '/home', [HomeController::class, 'index'])->name('home.original');
Route::match(['GET', 'HEAD'], '/about', [HomeController::class, 'about'])->name('about');
Route::match(['GET', 'HEAD'], '/about-us', [HomeController::class, 'aboutProfessional'])->name('about.professional');
Route::match(['GET', 'HEAD'], '/contact', [HomeController::class, 'contact'])->name('contact');

// เอกสารวิธีการสมัครสมาชิก (สำหรับผู้ใช้ทั่วไป)
Route::match(['GET', 'HEAD'], '/how-to-register', function () {
    return view('frontend.pages.how-to-register');
})->name('documents.how-to-register');

// หน้าเก่า 3 Doors และ Presentation ถูกลบออกแล้ว (เปลี่ยนไปใช้หน้าแรกใหม่)
// @deprecated 2025-12-03

// Wiki Routes (New modular system)
// ⚠️ SEO High: Wiki pages มี content value สูง
// 📕 (2026-12-26) เจ้าของสั่งปิดคู่มือไว้ก่อน ใช้ห้องเรียนแทน — เปิดคืนด้วย USER_MANUAL_ENABLED=true
Route::prefix('wiki')->name('wiki.')->middleware(\App\Http\Middleware\EnsureUserManualOpen::class)->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\WikiController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/content/{category}/{section?}', [\App\Http\Controllers\Frontend\WikiController::class, 'getContent'])->name('content');
    Route::match(['GET', 'HEAD'], '/search', [\App\Http\Controllers\Frontend\WikiController::class, 'search'])->name('search');
});

// Legacy wiki route (redirect to new system)
Route::get('/platform-wiki', function () {
    return redirect()->route('wiki.index');
})->name('platform.wiki');

// 🌸 น้อง Eve — ผู้ช่วย AI หน้าเว็บ (ฝั่งลูกค้า) — public + throttle กัน spam
Route::post('/eve/chat', [\App\Http\Controllers\EveAssistantController::class, 'chat'])
    ->middleware('throttle:30,1')->name('eve.chat');

// 🖼️ ส่งรูปให้น้อง Eve ดู · 🎙️ ถอดเสียงไมค์ (ใช้เมื่อเบราว์เซอร์ถอดเองไม่ได้) — นับ throttle แยกจากการพิมพ์คุย
Route::post('/eve/photo', [\App\Http\Controllers\EveAssistantController::class, 'photo'])
    ->middleware('throttle:8,1,eve-photo')->name('eve.photo');
// 🔎 ผลการหาต่อที่ร้านพันธมิตรของ Eve (วิดเจ็ตถามซ้ำทุก 3 วินาทีระหว่างรอ)
Route::get('/eve/sourcing/{id}', [\App\Http\Controllers\EveAssistantController::class, 'sourcing'])->whereUuid('id')
    ->middleware('throttle:60,1,eve-sourcing')->name('eve.sourcing');
Route::post('/eve/voice', [\App\Http\Controllers\EveAssistantController::class, 'voice'])
    ->middleware('throttle:15,1,eve-voice')->name('eve.voice');

// 🔊 เสียงพูดน้อง Eve — พร็อกซี Google Translate TTS (ฟรี) ผ่านเซิร์ฟเวอร์เรา
//    ยิงจากเบราว์เซอร์ตรงๆ ไม่ได้: <audio> ไม่รองรับ referrerpolicy → Google เห็น Referer เว็บเรา แล้วตอบ 404
//    throttle สูงกว่า chat เพราะ 1 คำตอบถูกแบ่งเป็นหลายท่อน (ท่อนละ 1 คำขอ) และส่วนใหญ่เป็นแคชฮิต
Route::get('/eve/tts', [\App\Http\Controllers\EveAssistantController::class, 'tts'])
    ->middleware('throttle:120,1,eve-tts')->name('eve.tts'); // นับแยก: ท่อนเสียงของคำตอบต้องไม่กินโควต้าการพิมพ์คุย

// 🧠 ความจำบทสนทนาของน้อง Eve — เฉพาะสมาชิกที่ล็อกอิน (เก็บ 7 วัน)
//    ผู้ที่ไม่ได้ล็อกอินไม่มีความจำฝั่งเซิร์ฟเวอร์เลย จึงไม่ต้องมี endpoint ให้
//    ⚠️ /eve/chat ต้องเป็น public ต่อไป (guest ยังคุยกับ Eve ได้เหมือนเดิม) — ห้ามย้ายเข้ากลุ่มนี้
Route::middleware('auth')->group(function () {
    Route::get('/eve/memory', [\App\Http\Controllers\EveAssistantController::class, 'memory'])
        ->middleware('throttle:30,1')->name('eve.memory');

    // ปุ่ม "ล้างความจำ" — ทางลบข้อมูลด้วยตัวเองตาม PDPA สำหรับสมาชิกที่ใช้แต่เว็บ
    Route::delete('/eve/memory', [\App\Http\Controllers\EveAssistantController::class, 'forgetMemory'])
        ->middleware('throttle:10,1')->name('eve.memory.forget');

    // 📸 น้อง Eve ลงสินค้าจากรูปถ่าย — หักเงินเฉพาะ /confirm (ปุ่ม OK ของร้าน) เท่านั้น
    //    ⚠️ throttle ต้องมีชื่อแยก (ตัวที่ 3) — ไม่ใส่ = นับรวมกันทั้งบัญชี แล้วการถามสถานะระหว่างทำรูปจะกินโควต้าของปุ่ม OK
    Route::prefix('eve/product')->name('eve.product.')->controller(\App\Http\Controllers\EveProductController::class)->group(function () {
        Route::get('/', 'show')->middleware('throttle:90,1,eve-product-show')->name('show');
        Route::post('/start', 'start')->middleware('throttle:20,1,eve-product-start')->name('start');
        Route::post('/photo', 'photo')->middleware('throttle:15,1,eve-product-upload')->name('photo.store');
        Route::patch('/', 'update')->middleware('throttle:60,1,eve-product-update')->name('update');
        Route::post('/confirm', 'confirm')->middleware('throttle:10,1,eve-product-confirm')->name('confirm');
        Route::post('/cancel', 'cancel')->middleware('throttle:20,1,eve-product-cancel')->name('cancel');
        Route::post('/main-photo', 'mainPhoto')->middleware('throttle:20,1,eve-product-main')->name('main-photo');
        Route::get('/{draft}/photo/{kind}', 'viewPhoto')->whereUuid('draft')->whereIn('kind', ['original', 'studio'])->middleware('throttle:120,1,eve-product-photo')->name('photo');
    });
});

// หน้าเนื้อหา hardcode ใน Blade (ยกเลิกระบบจัดการเพจ) — ลิงก์ /page/* เดิมยังอยู่ในเว็บอื่นและผลค้นหา จึงต้อง redirect ถาวร
Route::match(['GET', 'HEAD'], '/faq', [HomeController::class, 'faq'])->name('faq');
Route::permanentRedirect('/page/about-us', '/about');
Route::permanentRedirect('/page/contact', '/contact');
Route::permanentRedirect('/page/faq', '/faq');
Route::permanentRedirect('/page/privacy-policy', '/privacy-policy');
Route::permanentRedirect('/page/terms-of-service', '/terms-of-service');

// รายละเอียดบอทในตลาด และการเช่า
Route::prefix('marketplace')->name('marketplace.')->group(function () {
    // ⚠️ GET /marketplace ถูกแทนด้วย redirect ไป storefront (กลุ่ม marketplace.v3 ด้านล่าง)
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\MarketplaceController::class, 'index'])->name('index');

    // 🤖 (2026-12-25) เจ้าของสั่ง: ตลาดบอทเห็นและเช่าได้เฉพาะคนที่มีแพ็กเกจที่รวมบอท
    Route::middleware(['auth', 'bot.package'])->group(function () {
        Route::match(['GET', 'HEAD'], '/{id}', [\App\Http\Controllers\MarketplaceController::class, 'show'])->whereNumber('id')->name('show');
        Route::match(['GET', 'HEAD'], '/bots/{id}', [\App\Http\Controllers\Chatbot\MarketplaceWebController::class, 'show'])->whereNumber('id')->name('bots.show');
        Route::post('/{id}/rent', [\App\Http\Controllers\MarketplaceController::class, 'rent'])->whereNumber('id')->name('rent');
        Route::get('/rent-success/{rentalId}', [\App\Http\Controllers\MarketplaceController::class, 'rentSuccess'])->name('rent-success');
    });
});

// My Rentals Routes (Authenticated users)
Route::middleware('auth')->prefix('my-rentals')->name('my-rentals.')->group(function () {
    Route::get('/', [\App\Http\Controllers\RentalManagementController::class, 'index'])->name('index');
    Route::get('/{id}', [\App\Http\Controllers\RentalManagementController::class, 'show'])->name('show');
    Route::post('/{id}/cancel', [\App\Http\Controllers\RentalManagementController::class, 'cancel'])->name('cancel');
    Route::post('/{id}/toggle-auto-renew', [\App\Http\Controllers\RentalManagementController::class, 'toggleAutoRenew'])->name('toggle-auto-renew');
    Route::get('/transactions/all', [\App\Http\Controllers\RentalManagementController::class, 'transactions'])->name('transactions');
});

// Owner Dashboard Routes (Bot owners)
Route::middleware('auth')->prefix('owner-dashboard')->name('owner-dashboard.')->group(function () {
    Route::get('/', [\App\Http\Controllers\OwnerDashboardController::class, 'index'])->name('index');
    Route::get('/earnings', [\App\Http\Controllers\OwnerDashboardController::class, 'earnings'])->name('earnings');
    Route::get('/rentals', [\App\Http\Controllers\OwnerDashboardController::class, 'rentals'])->name('rentals');
    Route::get('/payouts', [\App\Http\Controllers\OwnerDashboardController::class, 'payouts'])->name('payouts');
    Route::post('/request-payout', [\App\Http\Controllers\OwnerDashboardController::class, 'requestPayout'])->name('request-payout');
});

// ========================================
// E-COMMERCE ROUTES (Shop System)
// ========================================

// NEW: Storefront Routes (AliExpress-style Premium Storefront)
// ⚠️ E-commerce Critical: หน้าร้านหลักแบบ AliExpress ต้องถูก index
Route::prefix('storefront')->name('storefront.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\StorefrontController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/stores', [\App\Http\Controllers\StorefrontController::class, 'stores'])->name('stores');
    Route::match(['GET', 'HEAD'], '/search', [\App\Http\Controllers\StorefrontController::class, 'quickSearch'])->name('search');
    Route::match(['GET', 'HEAD'], '/products', [\App\Http\Controllers\StorefrontController::class, 'loadMoreProducts'])->name('products');
    // แถวสินค้าแนะนำหน้าแรก: จัดใหม่ตามตำแหน่ง + นับเห็น/กด
    Route::get('/picks', [\App\Http\Controllers\HomePicksController::class, 'index'])->middleware('throttle:30,1,home-picks')->name('picks');
    Route::post('/picks/seen', [\App\Http\Controllers\HomePicksController::class, 'seen'])->middleware('throttle:60,1,home-picks-seen')->name('picks.seen');
});

// ดาวน์โหลดแอป Thai Prompt APP (APK) จากเซิร์ฟเวอร์เราเอง → ส่งต่อไปไฟล์นิ่งใน storage (ดู AppDownloadService)
// อัปไฟล์ใหม่ด้วย: php artisan app:publish-apk <ไฟล์.apk> --app-version=x.y.z --version-code=n
Route::get('/app/download', [\App\Http\Controllers\AppDownloadController::class, 'android'])
    ->middleware('throttle:30,1')
    ->name('app.download');

// คลิปแนะนำแอป (น้องพร้อม) แบบเต็มจอ — แอปเปิดใน WebView ตอนล็อกอินครั้งแรก (ค่าคลิปอยู่ใน settings.intro_video_*)
Route::view('/app/intro', 'app.intro-player')->name('app.intro');

// 🐝 (2027-01-02) ปุ่ม/เมนูเข้าชุมชนรังไทยพร้อม — ล็อกอินด้วยบัญชีไทยพร้อมให้เอง
Route::get('/hive', fn () => redirect()->away(\App\Support\HiveLink::enterUrl(auth()->user())))->name('hive.enter');

// ตัวกลางนับคลิกลิงก์ affiliate → ส่งต่อไป Lazada (302)
// ⚠️ นี่คือหลักฐานชิ้นเดียวที่บอกได้ว่า "ลูกค้าคนไหนของเราเป็นคนพาไปซื้อ"
//    เพราะ Lazada ไม่ยอมรับ subId ในลิงก์ (ทดสอบแล้ว — ได้ token เดียวกันหมด)
// throttle กันยิงถล่มปั่นยอดคลิก
Route::get('/go/{shortCode}', [\App\Http\Controllers\AffiliateRedirectController::class, 'go'])
    ->name('affiliate.go')
    ->middleware('throttle:120,1');

// หน้าร้าน affiliate เฉพาะแพลตฟอร์ม (Lazada / AliExpress)
// ใช้ StorefrontController::showStore + view storefront.store (การ์ด affiliate + แบรนด์ร้าน/สีของร้าน)
Route::match(['GET', 'HEAD'], '/lazada', fn (\App\Http\Controllers\StorefrontController $c) => $c->showStore(\App\Models\VendorStore::LAZADA_STORE_SLUG))->name('mall.lazada');
Route::match(['GET', 'HEAD'], '/aliexpress', fn (\App\Http\Controllers\StorefrontController $c) => $c->showStore(\App\Models\VendorStore::ALIEXPRESS_STORE_SLUG))->name('mall.aliexpress');

// Store Pages (Individual Vendor Store Pages)
// ⚠️ E-commerce Critical: หน้าร้านค้าแต่ละร้าน ต้องถูก index
Route::prefix('store')->name('store.')->group(function () {
    Route::match(['GET', 'HEAD'], '/{slug}', [\App\Http\Controllers\VendorStoreController::class, 'show'])->name('show');
    Route::match(['GET', 'HEAD'], '/{storeSlug}/product/{productSlug}', [\App\Http\Controllers\VendorStoreController::class, 'showProduct'])->name('product');
});

// Shop Routes (Legacy - Redirect to Storefront)
// ⚠️ Redirects: เปลี่ยนมาใช้ Storefront ใหม่แทน
Route::prefix('shop')->name('shop.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', function () {
        return redirect()->route('storefront.index');
    })->name('index');
    Route::match(['GET', 'HEAD'], '/category/{slug}', function ($slug) {
        return redirect()->route('storefront.index', ['category' => $slug]);
    })->name('category');
    Route::match(['GET', 'HEAD'], '/search', function (\Illuminate\Http\Request $request) {
        return redirect()->route('storefront.index', ['q' => $request->q]);
    })->name('search');
    Route::match(['GET', 'HEAD'], '/{slug}', [\App\Http\Controllers\ShopController::class, 'show'])->name('show');
});

// Vendor Store Routes (Legacy - Redirect to Storefront)
// ⚠️ Redirects: เปลี่ยนมาใช้ Storefront ใหม่แทน
Route::prefix('stores')->name('vendor.stores.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', function () {
        return redirect()->route('storefront.index');
    })->name('index');
    Route::match(['GET', 'HEAD'], '/{slug}', function ($slug) {
        return redirect()->route('store.show', $slug);
    })->name('show');
});

// Official Shop Routes (Ultra Premium Design V3)
// ⚠️ E-commerce Critical: ร้านของระบบ พรีเมี่ยมหรูหรา
Route::prefix('official-shop')->name('official-shop.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\OfficialShopController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/featured', [\App\Http\Controllers\OfficialShopController::class, 'featured'])->name('featured');
    Route::match(['GET', 'HEAD'], '/category/{slug}', [\App\Http\Controllers\OfficialShopController::class, 'category'])->name('category');
    Route::match(['GET', 'HEAD'], '/search', [\App\Http\Controllers\OfficialShopController::class, 'quickSearch'])->name('search');

    // Coin Purchase Routes (ต้อง login)
    Route::middleware('auth')->group(function () {
        Route::post('/{slug}/purchase-with-coin', [\App\Http\Controllers\OfficialShopController::class, 'purchaseWithCoin'])->name('purchase-with-coin');
        Route::match(['GET', 'HEAD'], '/order/{orderNumber}/success', [\App\Http\Controllers\OfficialShopController::class, 'purchaseSuccess'])->name('purchase-success');
    });

    // Product Detail (ต้องอยู่หลัง routes อื่น)
    Route::match(['GET', 'HEAD'], '/{slug}', [\App\Http\Controllers\OfficialShopController::class, 'show'])->name('show');
});

// Admin Store Routes (Legacy - Redirect to Storefront)
// ⚠️ Redirects: เปลี่ยนมาใช้ Storefront ใหม่แทน
Route::prefix('admin-store')->name('admin-store.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', function () {
        return redirect()->route('storefront.index', ['filter' => 'official']);
    })->name('index');
    Route::match(['GET', 'HEAD'], '/{slug}', function ($slug) {
        return redirect()->route('shop.show', $slug);
    })->name('show');
});

// =====================================================
// 🔴 ไลฟ์สดขายของ (2026-12-17) — เว็บ "ดูและสั่งซื้อ" เท่านั้น (เริ่มไลฟ์จากแอป: routes/api_v1/live.php)
//    หน้าดูถามสถานะทุก 3 วินาที → throttle ของ state เผื่อ 60 ครั้ง/นาทีต่อคน
// =====================================================
Route::prefix('live')->name('live.')->controller(\App\Http\Controllers\LiveController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{session}', 'show')->whereNumber('session')->name('show');
    Route::get('/{session}/state', 'state')->whereNumber('session')->middleware('throttle:60,1,web-live-state')->name('state');
    Route::post('/{session}/like', 'like')->whereNumber('session')->middleware('throttle:60,1,web-live-like')->name('like');
    // หน้าส่งภาพใน WebView ของแอป — ลิงก์มีลายเซ็น หมดอายุเอง
    Route::get('/broadcast/{session}', 'broadcast')->whereNumber('session')->middleware(['signed', 'throttle:20,1,web-live-broadcast'])->name('broadcast');
    Route::get('/broadcast/{session}/ping', 'broadcastPing')->whereNumber('session')->middleware(['signed', 'throttle:10,1,web-live-broadcast-ping'])->name('broadcast.ping');

    Route::middleware('auth')->group(function () {
        Route::post('/{session}/comments', 'comment')->whereNumber('session')->middleware('throttle:40,1,web-live-comment')->name('comments.store');
        Route::post('/stores/{store}/notify', 'notify')->whereNumber('store')->middleware('throttle:20,1,web-live-notify')->name('notify');
    });
});

// =====================================================
// 🎁 ทิป / สติ๊กเกอร์ของขวัญ (2026-12-19) — JSON สำหรับ <x-gifts.gift-sheet> (session + CSRF)
//    กติกาเงินอยู่ที่ GiftService ที่เดียว (ใช้ร่วมกับ /api/v1/gifts)
// =====================================================
Route::middleware('auth')->prefix('gifts')->name('gifts.')->controller(\App\Http\Controllers\GiftController::class)->group(function () {
    Route::get('/catalog', 'catalog')->middleware('throttle:60,1,web-gifts-read')->name('catalog');
    Route::get('/targets', 'targets')->middleware('throttle:60,1,web-gifts-read')->name('targets');
    Route::post('/send', 'send')->middleware('throttle:30,1,web-gifts-send')->name('send');
    Route::get('/received', 'received')->middleware('throttle:60,1,web-gifts-read')->name('received');
    Route::get('/sent', 'sent')->middleware('throttle:60,1,web-gifts-read')->name('sent');
    // 🏅 ตู้ของแต่งเกียรติยศ + 🔐 ตั้ง PIN ครั้งแรก (2026-12-20)
    Route::get('/wardrobe', 'wardrobePage')->name('wardrobe');
    Route::get('/cosmetics', 'cosmetics')->middleware('throttle:60,1,web-gifts-read')->name('cosmetics');
    Route::post('/cosmetics/{cosmetic}/equip', 'equip')->whereNumber('cosmetic')->middleware('throttle:30,1,web-gifts-equip')->name('cosmetics.equip');
    Route::post('/cosmetics/{cosmetic}/unequip', 'unequip')->whereNumber('cosmetic')->middleware('throttle:30,1,web-gifts-equip')->name('cosmetics.unequip');
    Route::post('/pin', 'setPin')->middleware('throttle:5,1,web-gifts-pin')->name('pin');
});

// Cart Routes (Authenticated)
Route::middleware('auth')->prefix('cart')->name('cart.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CartController::class, 'index'])->name('index');
    Route::post('/add', [\App\Http\Controllers\CartController::class, 'add'])->name('add');
    Route::put('/{id}', [\App\Http\Controllers\CartController::class, 'update'])->name('update');
    Route::delete('/{id}', [\App\Http\Controllers\CartController::class, 'remove'])->name('remove');
    Route::delete('/', [\App\Http\Controllers\CartController::class, 'clear'])->name('clear');
    Route::get('/count', [\App\Http\Controllers\CartController::class, 'count'])->name('count');
    Route::get('/mini', [\App\Http\Controllers\CartController::class, 'mini'])->name('mini');
});

// Checkout Routes (Authenticated)
Route::middleware('auth')->prefix('checkout')->name('checkout.')->group(function () {
    Route::get('/', [\App\Http\Controllers\CheckoutController::class, 'index'])->name('index');
    Route::post('/process', [\App\Http\Controllers\CheckoutController::class, 'process'])->middleware('turnstile:checkout')->name('process');
    // 🛵 (2026-09-26) คิดยอดใหม่ตามที่อยู่/วิธีส่ง/คูปอง + ปักหมุดที่อยู่ (JSON สำหรับหน้า checkout V4)
    Route::get('/quote', [\App\Http\Controllers\CheckoutController::class, 'quote'])->middleware('throttle:60,1')->name('quote');
    Route::post('/address-location', [\App\Http\Controllers\CheckoutController::class, 'saveAddressLocation'])->middleware('throttle:20,1')->name('address-location');
    Route::get('/payment/{orderId}', [\App\Http\Controllers\CheckoutController::class, 'payment'])->name('payment');
    Route::post('/payment/{orderId}/process', [\App\Http\Controllers\CheckoutController::class, 'processPayment'])->name('payment.process');
    Route::get('/processing/{orderId}', [\App\Http\Controllers\CheckoutController::class, 'paymentProcessing'])->name('processing');
    Route::get('/success/{orderId}', [\App\Http\Controllers\CheckoutController::class, 'success'])->name('success');
    // 🧾 (2026-12-29) โอนแล้วระบบยังไม่เห็นเงิน → แนบสลิปกับออเดอร์ (ตรวจผ่าน = เข้ากระเป๋าแล้วตัดจ่ายออเดอร์ให้)
    Route::get('/slip/{orderId}', [\App\Http\Controllers\CheckoutController::class, 'slip'])->name('slip');
    Route::post('/slip/{orderId}', [\App\Http\Controllers\CheckoutController::class, 'attachSlip'])->middleware('throttle:10,1,order-slip')->name('slip.store');
    // 💳 Stripe (บัตรเครดิต/เดบิต) — กลับมาจากหน้าจ่ายของ Stripe
    Route::get('/stripe/{orderId}/return', [\App\Http\Controllers\CheckoutController::class, 'stripeReturn'])->name('stripe.return');
    Route::get('/stripe/{orderId}/cancel', [\App\Http\Controllers\CheckoutController::class, 'stripeCancel'])->name('stripe.cancel');
});

// ⛔ (2026-11-03) ถอด POST /payment/callback/{transactionId} ออกแล้ว
//   route นี้ส่ง $request->all() ของผู้ใช้เข้า provider->verify() ตรงๆ ไม่เช็คเจ้าของ/ลายเซ็น
//   ผู้ซื้อที่ login อยู่ส่ง {status:success, approved_by:x} → บิลโอน/COD กลายเป็น "จ่ายแล้ว" โดยไม่มีเงินเข้า
//   gateway จริงยิงเข้า /api/webhook/* (มี webhook.verify ตรวจลายเซ็น) · สลิปโอนอนุมัติผ่านปุ่ม admin เท่านั้น
//   ห้ามเพิ่มกลับ — ดู tests/Feature/Security/PaymentCallbackSelfApproveTest.php

// Shipping Addresses Routes (Authenticated)
Route::middleware('auth')->prefix('shipping-addresses')->name('shipping-addresses.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ShippingAddressController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\ShippingAddressController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\ShippingAddressController::class, 'store'])->name('store');
    Route::get('/{id}/edit', [\App\Http\Controllers\ShippingAddressController::class, 'edit'])->name('edit');
    Route::put('/{id}', [\App\Http\Controllers\ShippingAddressController::class, 'update'])->name('update');
    Route::delete('/{id}', [\App\Http\Controllers\ShippingAddressController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/set-default', [\App\Http\Controllers\ShippingAddressController::class, 'setDefault'])->name('set-default');
});

// Orders Routes (Customer orders - Authenticated)
Route::middleware('auth')->prefix('orders')->name('orders.')->group(function () {
    Route::get('/', [\App\Http\Controllers\OrderController::class, 'index'])->name('index');
    Route::get('/{id}', [\App\Http\Controllers\OrderController::class, 'show'])->name('show');
    Route::post('/{id}/cancel', [\App\Http\Controllers\OrderController::class, 'cancel'])->name('cancel');
    Route::post('/{id}/retry-payment', [\App\Http\Controllers\OrderController::class, 'retryPayment'])->name('retry-payment');
    Route::post('/{id}/confirm-received', [\App\Http\Controllers\OrderController::class, 'confirmReceived'])->name('confirm-received');
    // 📦 ส่งของด่วน: ผู้ซื้อเรียกคนส่งของ (ล็อกค่าเรียกจากกระเป๋า)
    Route::post('/{id}/courier', [\App\Http\Controllers\OrderController::class, 'callCourier'])->whereNumber('id')->middleware('throttle:10,1,order-courier')->name('courier');

    // Reviews
    Route::get('/{orderId}/items/{itemId}/review', [\App\Http\Controllers\OrderController::class, 'showReviewForm'])->name('review.form');
    Route::post('/{orderId}/items/{itemId}/review', [\App\Http\Controllers\OrderController::class, 'submitReview'])->middleware('turnstile:review')->name('review.submit');

    // Tracking (AJAX)
    Route::get('/{id}/tracking/realtime', [\App\Http\Controllers\OrderController::class, 'trackingRealtime'])->name('tracking.realtime');
});

// ========================================
// 🪙 ชำระด้วยเหรียญ TPIX (เชน 4289) — หน้าจ่ายเปิดด้วยรหัสอ้างอิง (ลิงก์ใบแจ้งหนี้) ไม่ต้องล็อกอิน
//    (แอปเปิดหน้านี้ในเบราว์เซอร์ได้ทันที · หน้าไม่มีข้อมูลส่วนตัว · ส่งเลขธุรกรรมได้แค่ "จ่าย" ใบนี้)
// ========================================
Route::prefix('tpix-pay')->name('tpix-pay.')->group(function () {
    Route::middleware('auth')->group(function () {
        Route::get('/topup', [\App\Http\Controllers\TpixPayController::class, 'topupForm'])->name('topup');
        Route::post('/topup', [\App\Http\Controllers\TpixPayController::class, 'topupStore'])->middleware('throttle:10,1,tpix-topup')->name('topup.store');
        Route::post('/order/{id}', [\App\Http\Controllers\TpixPayController::class, 'startForOrder'])->whereNumber('id')->middleware('throttle:10,1,tpix-order')->name('order');
    });
    Route::get('/{reference}', [\App\Http\Controllers\TpixPayController::class, 'show'])->middleware('throttle:60,1,tpix-show')->name('show');
    Route::get('/{reference}/status', [\App\Http\Controllers\TpixPayController::class, 'status'])->middleware('throttle:40,1,tpix-status')->name('status');
    Route::post('/{reference}/submit', [\App\Http\Controllers\TpixPayController::class, 'submit'])->middleware('throttle:12,1,tpix-submit')->name('submit');
    Route::get('/{reference}/qr.svg', [\App\Http\Controllers\TpixPayController::class, 'qr'])->middleware('throttle:30,1,tpix-qr')->name('qr');
});

// ========================================
// HOTEL BOOKING ROUTES
// ========================================

// Public Hotel Browsing Routes
// ⚠️ E-commerce Critical: Hotel booking system ต้องถูก index โดย search engines
Route::prefix('hotels')->name('hotels.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\HotelController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/featured', [\App\Http\Controllers\HotelController::class, 'featured'])->name('featured');
    Route::match(['GET', 'HEAD'], '/city/{city}', [\App\Http\Controllers\HotelController::class, 'byCity'])->name('by-city');
    Route::match(['GET', 'HEAD'], '/search', [\App\Http\Controllers\HotelController::class, 'search'])->name('search');
    Route::match(['GET', 'HEAD'], '/autocomplete', [\App\Http\Controllers\HotelController::class, 'autocomplete'])->name('autocomplete');
    Route::post('/check-availability', [\App\Http\Controllers\HotelController::class, 'checkAvailability'])->name('check-availability');

    // Province & Region Routes (GPS Location Search)
    Route::match(['GET', 'HEAD'], '/province/{provinceId}', [\App\Http\Controllers\HotelController::class, 'byProvince'])->name('by-province');
    Route::match(['GET', 'HEAD'], '/region/{region}', [\App\Http\Controllers\HotelController::class, 'byRegion'])->name('by-region');
    Route::post('/nearby', [\App\Http\Controllers\HotelController::class, 'nearby'])->name('nearby');
    Route::get('/provinces', [\App\Http\Controllers\HotelController::class, 'getProvinces'])->name('provinces');

    Route::match(['GET', 'HEAD'], '/{slug}', [\App\Http\Controllers\HotelController::class, 'show'])->name('show');

    // Hotel Reviews (Public viewing)
    Route::match(['GET', 'HEAD'], '/{slug}/reviews', [\App\Http\Controllers\HotelReviewController::class, 'index'])->name('reviews.index');
});

// Hotel Booking Routes (Authenticated)
Route::middleware('auth')->prefix('hotels')->name('hotels.')->group(function () {
    // Booking Management
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [\App\Http\Controllers\HotelBookingController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\HotelBookingController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\HotelBookingController::class, 'store'])->name('store');
        Route::get('/{bookingNumber}', [\App\Http\Controllers\HotelBookingController::class, 'show'])->name('show');
        Route::get('/{bookingNumber}/edit', [\App\Http\Controllers\HotelBookingController::class, 'edit'])->name('edit');
        Route::put('/{bookingNumber}', [\App\Http\Controllers\HotelBookingController::class, 'update'])->name('update');
        Route::post('/{bookingNumber}/cancel', [\App\Http\Controllers\HotelBookingController::class, 'cancel'])->name('cancel');
        Route::get('/{bookingNumber}/payment', [\App\Http\Controllers\HotelBookingController::class, 'payment'])->name('payment');
        Route::post('/{bookingNumber}/payment', [\App\Http\Controllers\HotelBookingController::class, 'processPayment'])->name('process-payment');
        Route::post('/calculate-price', [\App\Http\Controllers\HotelBookingController::class, 'calculatePrice'])->name('calculate-price');
    });

    // Review Management
    Route::prefix('reviews')->name('reviews.')->group(function () {
        Route::get('/booking/{bookingNumber}', [\App\Http\Controllers\HotelReviewController::class, 'create'])->name('create');
        Route::post('/booking/{bookingNumber}', [\App\Http\Controllers\HotelReviewController::class, 'store'])->name('store');
        Route::get('/{id}', [\App\Http\Controllers\HotelReviewController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [\App\Http\Controllers\HotelReviewController::class, 'edit'])->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\HotelReviewController::class, 'update'])->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\HotelReviewController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/helpful', [\App\Http\Controllers\HotelReviewController::class, 'markHelpful'])->name('helpful');
        Route::post('/{id}/not-helpful', [\App\Http\Controllers\HotelReviewController::class, 'markNotHelpful'])->name('not-helpful');
    });
});

// User Routes (Protected by auth middleware and role check)
// 🚨 (2026-07-27) เดิมหุ้มด้วย 'role:user' เฉยๆ → affiliate/provider/manager (55 บัญชีบน prod)
//    โดนบล็อก แล้ว CheckRole เด้งกลับไป route('user.home') ซึ่งอยู่ใน group นี้เอง
//    = โดนบล็อกซ้ำ วนลูปไม่รู้จบ (ERR_TOO_MANY_REDIRECTS) ตั้งแต่ล็อกอินเสร็จ
//    ตอนนี้อ่าน role ที่เข้าได้จาก CheckRole::MEMBER_ROLES (แหล่งความจริงเดียว)
//    → เพิ่ม role ใหม่ให้แก้ที่ constant ตัวนั้นที่เดียว ห้าม hardcode ซ้ำตรงนี้
Route::middleware(['auth', 'role:'.implode(',', CheckRole::MEMBER_ROLES)])->prefix('user')->name('user.')->group(function () {
    require __DIR__.'/user.php';
});

// แผงไรเดอร์ (/rider) — พื้นที่ของไรเดอร์ แยกจากหน้าสมาชิก
Route::middleware(['auth', 'role:'.implode(',', CheckRole::MEMBER_ROLES)])->prefix('rider')->name('user.rider.')->group(function () {
    require __DIR__.'/rider.php';
});

// Admin Routes (Protected by auth middleware and role check)
Route::middleware(['auth', 'role:admin,super_admin', 'admin.counts'])->prefix('admin')->name('admin.')->group(function () {
    require __DIR__.'/admin.php';
});

// Seller Routes (Protected by auth middleware and role check)
Route::middleware(['auth', 'role:seller,super_admin'])->prefix('seller')->name('seller.')->group(function () {
    require __DIR__.'/seller.php';
});

// 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20) — ผู้ซื้อ · ร้าน · ไรเดอร์ + หน้าแอดมิน
require __DIR__.'/order_chat_web.php';

// ห้องประชุมไทยพร้อม (2026-12-30)
require __DIR__.'/meeting.php';

// รูปที่ลูกค้าแนบตอนเรียกบริการ (ลิงก์ลงชื่อ อายุสั้น — แอปเปิดได้โดยไม่มี session)
Route::get('/service-calls/{booking}/photo/{index}', \App\Http\Controllers\ServiceCallPhotoController::class)
    ->whereNumber(['booking', 'index'])
    ->middleware(['signed', 'throttle:120,1,service-call-photo'])
    ->name('service-calls.photo');

// POS Public Routes (ไม่ต้อง auth - สำหรับ health check และ MAUI App)
Route::prefix('pos')->name('pos.')->group(function () {
    // Health Check API - สำหรับ MAUI App ตรวจสอบการเชื่อมต่อ
    Route::get('/api/health', [\App\Http\Controllers\Pos\PosApiController::class, 'health'])->name('api.health');
});

// POS Routes (เจ้าของร้าน/แอดมินเท่านั้น — role เดียวกับหลังบ้านร้าน /seller/*)
// 🔒 (2026-09-21) เดิมหุ้มแค่ 'auth' → ลูกค้าทั่วไปที่ล็อกอินเรียก /pos/api/* ได้ทั้งหมด
//   (สร้างบัญชีผู้ใช้ใหม่, ค้น/ดึงรายชื่อ-อีเมล-เบอร์ของผู้ใช้ทั้งระบบ, ส่งรายการขาย/สต็อก)
//   พนักงานขายของร้านไม่ได้ล็อกอินเว็บเอง (PosStaffAssignment ไม่มี user_id — ใช้รหัส+PIN บนเครื่อง)
//   ส่วนแอป POS (MAUI) ใช้ /api/v1/pos-terminal/* ด้วย API key แยกต่างหาก ไม่ผ่านกลุ่มนี้
Route::middleware(['auth', 'role:seller,super_admin'])->prefix('pos')->name('pos.')->group(function () {
    require __DIR__.'/pos.php';
});

// Tarot Reading Routes (Public)
// ⚠️ Public Service: Tarot reading service ต้องถูก index โดย search engines
// 🔮 ส่วนไพ่ทาโรต์บนเว็บนี้ย้ายไปเว็บแม่หมอจันทรา (เจ้าของสั่ง 2026-09-27) — ทุกหน้าในกลุ่มเด้งไปจันทรา
//   ชื่อ route คงไว้ให้ลิงก์เดิมในเมนู/หลังบ้านยังสร้างได้ · ปิดการเด้งด้วย JUNTRA_REDIRECT_FORTUNE=false
Route::prefix('tarot')->name('tarot.')->middleware(\App\Http\Middleware\RedirectFortuneToJuntra::class)->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\TarotReadingController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/category/{slug}', [\App\Http\Controllers\TarotReadingController::class, 'showCategory'])->name('category');
    Route::post('/start', [\App\Http\Controllers\TarotReadingController::class, 'startReading'])->name('start');
    Route::match(['GET', 'HEAD'], '/select-cards/{readingId}', [\App\Http\Controllers\TarotReadingController::class, 'showCardSelection'])->name('select-cards');
    Route::post('/save-selection', [\App\Http\Controllers\TarotReadingController::class, 'saveCardSelection'])->name('save-selection');
    Route::match(['GET', 'HEAD'], '/reading/{id}', [\App\Http\Controllers\TarotReadingController::class, 'showReading'])->name('reading.show');
    Route::match(['GET', 'HEAD'], '/card-backs', [\App\Http\Controllers\TarotReadingController::class, 'getCardBackImages'])->name('card-backs');

    // Cart routes
    Route::prefix('cart')->name('cart.')->group(function () {
        Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\TarotCartController::class, 'index'])->name('index');
        Route::post('/add', [\App\Http\Controllers\TarotCartController::class, 'addToCart'])->name('add');
        Route::delete('/remove/{id}', [\App\Http\Controllers\TarotCartController::class, 'removeItem'])->name('remove');
        Route::post('/clear', [\App\Http\Controllers\TarotCartController::class, 'clearCart'])->name('clear');
        Route::match(['GET', 'HEAD'], '/checkout', [\App\Http\Controllers\TarotCartController::class, 'checkout'])->name('checkout');
        Route::post('/checkout/process', [\App\Http\Controllers\TarotCartController::class, 'processCheckout'])->name('processCheckout');
    });

    // Payment routes
    Route::match(['GET', 'HEAD'], '/payment', [\App\Http\Controllers\TarotReadingController::class, 'payment'])->name('payment');
    Route::post('/payment/process', [\App\Http\Controllers\TarotReadingController::class, 'processPayment'])->name('payment.process');
    Route::match(['GET', 'HEAD'], '/payment/waiting/{transaction}', [\App\Http\Controllers\TarotCartController::class, 'paymentWaiting'])->name('payment.waiting');
    Route::match(['GET', 'HEAD'], '/payment/status/{transaction}', [\App\Http\Controllers\TarotCartController::class, 'paymentStatus'])->name('payment.status');

    // Authenticated routes
    Route::middleware('auth')->group(function () {
        Route::post('/reading/{id}/save', [\App\Http\Controllers\TarotReadingController::class, 'saveReading'])->name('reading.save');
        Route::get('/history', [\App\Http\Controllers\TarotReadingController::class, 'history'])->name('history');
        Route::get('/saved', [\App\Http\Controllers\TarotReadingController::class, 'savedReadings'])->name('saved');
    });
});

// ================================================
// Horoscope Public Routes (ระบบดูดวงออนไลน์สาธารณะ)
// ⚠️ Public Service: ดูดวงฟรี ต้องถูก index โดย search engines (SEO friendly)
// ================================================
// 🔮 ส่วนดูดวงทั้งหมด (หน้าแรก ดวงรายวัน ไพ่ทาโรต์ เลขศาสตร์ ทำนายฝัน) เด้งไปเว็บแม่หมอจันทรา (เจ้าของสั่ง 2026-09-27)
//   ปิดการเด้งด้วย JUNTRA_REDIRECT_FORTUNE=false → หน้าเดิมกลับมาทำงานครบ
Route::prefix('horoscope')->name('horoscope.')->middleware(\App\Http\Middleware\RedirectFortuneToJuntra::class)->group(function () {
    // หน้าแรกดูดวง (แสดงทุกหมวด)
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\HoroscopeHomeController::class, 'index'])->name('home');

    // ดวงรายวัน 7+1 วันเกิด (ถอดเลน 12 ราศี ออก 2026-09-09 — ตารางราศีว่างมาตลอด)
    Route::prefix('daily')->name('daily.')->group(function () {
        Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\HoroscopeDailyController::class, 'index'])->name('index');
        Route::match(['GET', 'HEAD'], '/birth-day/{day}', [\App\Http\Controllers\Frontend\HoroscopeDailyController::class, 'showBirthDay'])->name('birth-day')
            ->where('day', '[0-7]'); // 7 = พุธกลางคืน (ราหู) — วันเกิดที่ 8 ตามตำราไทย
    });

    // ไพ่ทาโรต์ Interactive
    Route::prefix('tarot')->name('tarot.')->group(function () {
        Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\HoroscopeTarotController::class, 'index'])->name('index');
        Route::match(['GET', 'HEAD'], '/quick', [\App\Http\Controllers\Frontend\HoroscopeTarotController::class, 'quickReading'])->name('quick');
        Route::post('/quick-interpret', [\App\Http\Controllers\Frontend\HoroscopeTarotController::class, 'quickInterpret'])->name('quick-interpret');
    });

    // ทำนายชื่อ/เลขศาสตร์
    Route::prefix('numerology')->name('numerology.')->group(function () {
        Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'index'])->name('index');
        Route::post('/analyze-name', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'analyzeName'])->name('analyze-name');
        Route::post('/analyze-phone', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'analyzePhone'])->name('analyze-phone');
        Route::post('/analyze-license', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'analyzeLicensePlate'])->name('analyze-license');
        Route::post('/analyze-idcard', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'analyzeIdCard'])->name('analyze-idcard');
        Route::post('/analyze-birthday', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'analyzeBirthday'])->name('analyze-birthday');
        Route::match(['GET', 'HEAD'], '/result/{id}', [\App\Http\Controllers\Frontend\HoroscopeNumerologyController::class, 'showResult'])->name('result');
    });

    // ทำนายฝัน + เลขเด็ด
    Route::prefix('dream')->name('dream.')->group(function () {
        Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Frontend\HoroscopeDreamController::class, 'index'])->name('index');
        Route::post('/search', [\App\Http\Controllers\Frontend\HoroscopeDreamController::class, 'search'])->name('search');
        Route::post('/interpret', [\App\Http\Controllers\Frontend\HoroscopeDreamController::class, 'interpret'])->name('interpret');
        Route::match(['GET', 'HEAD'], '/category/{slug}', [\App\Http\Controllers\Frontend\HoroscopeDreamController::class, 'showCategory'])->name('category');
        Route::match(['GET', 'HEAD'], '/result/{id}', [\App\Http\Controllers\Frontend\HoroscopeDreamController::class, 'showResult'])->name('result');
    });
});

// สตูดิโอ QR — หน้าสร้างและหน้าสแกนเปิดสาธารณะ (หน้า SEO) ส่วนคลังและสินค้าในร้านต้องล็อกอิน
Route::prefix('qr-barcode')->name('qr-barcode.')->controller(\App\Http\Controllers\QrBarcodeController::class)->group(function () {
    Route::match(['GET', 'HEAD'], '/', 'index')->name('index');
    Route::match(['GET', 'HEAD'], '/scanner', 'scanner')->name('scanner');
    // ลิงก์สั้นแบบเดิม — คงไว้ให้ป้ายที่พิมพ์ไปแล้วใช้ได้
    Route::match(['GET', 'HEAD'], '/r/{shortUrl}', 'redirect')->where('shortUrl', '[A-Za-z0-9]{4,32}')->middleware('throttle:120,1,qr-go')->name('redirect');

    Route::middleware('auth')->group(function () {
        Route::get('/library', 'library')->name('library');
        // ป้ายไวนิลหน้าร้านของฉัน (ชื่อร้าน + QR ไปหน้าร้าน)
        Route::get('/vinyl', 'vinyl')->name('vinyl');
        Route::get('/products', 'products')->middleware('throttle:90,1,qr-products')->name('products');
        Route::get('/show/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/store', 'store')->middleware('throttle:40,1,qr-write')->name('store');
        Route::put('/update/{id}', 'update')->whereNumber('id')->middleware('throttle:60,1,qr-write')->name('update');
        Route::delete('/delete/{id}', 'destroy')->whereNumber('id')->middleware('throttle:60,1,qr-write')->name('destroy');
        Route::post('/favorite/{id}', 'toggleFavorite')->whereNumber('id')->middleware('throttle:60,1,qr-write')->name('favorite');
        Route::post('/batch-generate', 'batchGenerate')->middleware('throttle:12,1,qr-batch')->name('batch-generate');
    });
});

// ลิงก์ติดตามใน QR — สั้นที่สุดเท่าที่ทำได้ ยิ่งสั้น QR ยิ่งโปร่งและสแกนง่าย
Route::match(['GET', 'HEAD'], '/q/{shortUrl}', [\App\Http\Controllers\QrBarcodeController::class, 'redirect'])
    ->where('shortUrl', '[A-Za-z0-9]{4,32}')
    ->middleware('throttle:120,1,qr-go')
    ->name('qr.go');

// QR บนป้ายไวนิลหน้าร้าน e-commerce — ชี้ด้วยเลขร้านซึ่งไม่เปลี่ยน ร้านแก้ชื่อ (ได้ slug ใหม่) ป้ายที่พิมพ์แล้วยังใช้ได้
Route::match(['GET', 'HEAD'], '/s/{store}', [\App\Http\Controllers\QrBarcodeController::class, 'shopSign'])
    ->whereNumber('store')
    ->middleware('throttle:120,1,qr-sign')
    ->name('qr.shop');

// ========================================
// LABEL DESIGNER SYSTEM ROUTES
// ========================================
// 🏷️ ระบบออกแบบฉลาก บาร์โค้ด QR Code สำหรับสติ๊กเกอร์ติดผลิตภัณฑ์
// เครื่องมือฟรีสำหรับร้านค้าทุกร้าน รองรับเครื่องพิมพ์หลากหลาย

Route::prefix('label-designer')->name('label-designer.')->group(function () {
    // Public routes (ไม่ต้อง login)
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\LabelDesignerController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/create', [\App\Http\Controllers\LabelDesignerController::class, 'create'])->name('create');

    // API routes สำหรับดึงข้อมูล (public)
    Route::get('/api/templates', [\App\Http\Controllers\LabelDesignerController::class, 'templates'])->name('api.templates');
    Route::get('/api/paper-sizes', [\App\Http\Controllers\LabelDesignerController::class, 'paperSizes'])->name('api.paper-sizes');
    Route::get('/api/barcode-formats', [\App\Http\Controllers\LabelDesignerController::class, 'barcodeFormats'])->name('api.barcode-formats');
    Route::post('/api/generate-barcode', [\App\Http\Controllers\LabelDesignerController::class, 'generateBarcode'])->name('api.generate-barcode');
    Route::post('/api/generate-qrcode', [\App\Http\Controllers\LabelDesignerController::class, 'generateQrcode'])->name('api.generate-qrcode');

    // Authenticated routes (ต้อง login)
    Route::middleware('auth')->group(function () {
        // CRUD ฉลาก
        Route::post('/store', [\App\Http\Controllers\LabelDesignerController::class, 'store'])->name('store');
        Route::get('/edit/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'edit'])->name('edit');
        Route::put('/update/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'update'])->name('update');
        Route::delete('/delete/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'destroy'])->name('destroy');

        // ฟังก์ชันเพิ่มเติม
        Route::get('/my-labels', [\App\Http\Controllers\LabelDesignerController::class, 'myLabels'])->name('my-labels');
        Route::post('/favorite/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'toggleFavorite'])->name('favorite');
        Route::post('/duplicate/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'duplicate'])->name('duplicate');
        Route::post('/print/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'recordPrint'])->name('print');
        Route::get('/export-pdf/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'exportPdf'])->name('export-pdf');
        Route::post('/create-template/{id}', [\App\Http\Controllers\LabelDesignerController::class, 'createTemplateFromLabel'])->name('create-template');
    });
});

// Legal Pages
// ⚠️ Legal Compliance: Legal pages ต้องเข้าถึงได้ตลอดเวลา
Route::match(['GET', 'HEAD'], '/cookie-policy', function () {
    return view('cookie-policy');
})->name('cookie-policy');

Route::match(['GET', 'HEAD'], '/privacy-policy', function () {
    return view('privacy-policy');
})->name('privacy-policy');

Route::match(['GET', 'HEAD'], '/terms-of-service', function () {
    return view('terms-of-service');
})->name('terms-of-service');

// 📜 ข้อตกลงผู้ขาย (ร้าน e-commerce) — ฉบับเดียวกับบทเรียนในคอร์สอบรมผู้ขาย
Route::match(['GET', 'HEAD'], '/seller-agreement', function () {
    return view('seller-agreement');
})->name('seller-agreement');

// 🔗 รองรับ URL เดิม .html (เคยเป็นไฟล์ static ธีมเก่า — ลบไฟล์แล้ว ให้ route V4 ทำงานแทน)
Route::match(['GET', 'HEAD'], '/terms-of-service.html', function () {
    return view('terms-of-service');
})->name('terms-of-service.html');

Route::match(['GET', 'HEAD'], '/privacy-policy.html', function () {
    return view('privacy-policy');
})->name('privacy-policy.html');

// 🔗 (2026-09-25) PLAY-06: แอปเปิด /privacy และ /terms (thaiprompt/config/appConfig.ts) — เดิม 404
Route::permanentRedirect('/privacy', '/privacy-policy')->name('privacy');
Route::permanentRedirect('/terms', '/terms-of-service')->name('terms');

// 🗑️ (2026-09-25) PLAY-05: ลบบัญชี — หน้าสาธารณะอธิบายวิธีลบ (ใช้เป็น "Delete account URL" ใน Play Console)
//    + ฟอร์มลบสำหรับคนที่ล็อกอินอยู่ (POST ต้อง auth)
Route::match(['GET', 'HEAD'], '/account/delete', [\App\Http\Controllers\AccountDeletionController::class, 'show'])
    ->name('account.delete');
Route::get('/account/delete/login', [\App\Http\Controllers\AccountDeletionController::class, 'login'])
    ->middleware('auth')
    ->name('account.delete.login');
Route::post('/account/delete', [\App\Http\Controllers\AccountDeletionController::class, 'destroy'])
    ->middleware(['auth', 'throttle:5,1,web-account-delete'])
    ->name('account.delete.destroy');
// 🔒 (2026-10-29) รหัสยืนยันการลบบัญชีทางอีเมล (บัญชี LINE/FB/Google ที่ไม่รู้รหัสผ่าน)
Route::post('/account/delete/send-code', [\App\Http\Controllers\AccountDeletionController::class, 'sendCode'])
    ->middleware(['auth', 'throttle:3,10,web-account-delete-code'])
    ->name('account.delete.send-code');

// ✉️ (2026-10-29) ลิงก์ยืนยันอีเมลบัญชี (ส่งหลังเปลี่ยนอีเมล) — signed URL ไม่บังคับล็อกอิน
Route::get('/account/email/verify/{id}/{hash}', [\App\Http\Controllers\AccountEmailVerificationController::class, 'verify'])
    ->whereNumber('id')
    ->middleware('throttle:10,1,account-email-verify-link')
    ->name('account.email.verify');

// การรับประกันซอฟต์แวร์ (รับประกันโดย บริษัท เอ็กซ์แมน เอ็นเตอร์ไพรส์ จำกัด)
Route::match(['GET', 'HEAD'], '/software-warranty', function () {
    return view('software-warranty');
})->name('software-warranty');

// Facebook App Review Demo Page
// หน้าสาธิตสำหรับ Facebook App Review - แสดงการใช้งาน permissions
Route::match(['GET', 'HEAD'], '/facebook-app-review-demo', function () {
    return view('facebook-app-review-demo');
})->name('facebook-app-review-demo');

// ========================================
// CHATBOT RENTAL SYSTEM ROUTES
// ========================================
// 🤖 (2026-12-25) เจ้าของสั่ง: เฉพาะคนที่มีแพ็กเกจที่รวมบอท (bot.package) — คนอื่นถูกพาไปหน้าแพ็กเกจ/สมัครร้าน
// {id} ต้องเป็นตัวเลข ไม่อย่างนั้น /chatbot/{id} จะบัง /chatbot/marketplace จนเปิดไม่ได้ (404)
Route::prefix('chatbot')->name('chatbot.')->middleware(['auth', 'bot.package'])->where(['id' => '[0-9]+'])->group(function () {
    // Bot Management
    Route::get('/', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'store'])->name('store');
    Route::get('/{id}', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'show'])->name('show');
    Route::get('/{id}/edit', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'edit'])->name('edit');
    Route::put('/{id}', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'update'])->name('update');
    Route::delete('/{id}', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'destroy'])->name('destroy');
    Route::get('/{id}/keywords', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'keywords'])->name('keywords');
    Route::get('/{id}/integrations', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'integrations'])->name('integrations');
    Route::get('/{id}/auto-content', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'autoContent'])->name('auto-content');
    Route::get('/{id}/analytics', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'analytics'])->name('analytics');
    Route::get('/{id}/playground', [\App\Http\Controllers\Chatbot\ChatbotController::class, 'playground'])->name('playground');
});

// Chatbot Marketplace — ใช้กติกาแพ็กเกจเดียวกับกลุ่มบน (ไม่ใช่หน้าสาธารณะแล้ว)
Route::prefix('chatbot/marketplace')->name('chatbot.marketplace.')->middleware(['auth', 'bot.package'])->where(['id' => '[0-9]+'])->group(function () {
    Route::match(['GET', 'HEAD'], '/', [\App\Http\Controllers\Chatbot\MarketplaceWebController::class, 'index'])->name('index');
    Route::match(['GET', 'HEAD'], '/{id}', [\App\Http\Controllers\Chatbot\MarketplaceWebController::class, 'show'])->name('show');
    Route::get('/my-rentals', [\App\Http\Controllers\Chatbot\MarketplaceWebController::class, 'myRentals'])->name('my-rentals');
    Route::get('/my-earnings', [\App\Http\Controllers\Chatbot\MarketplaceWebController::class, 'myEarnings'])->name('my-earnings');
});

/*
|--------------------------------------------------------------------------
| TPIX Whitepaper Routes
|--------------------------------------------------------------------------
|
| Routes สำหรับแสดงและ export ไวท์เปเปอร์ของ TPIX
|
*/
// ⚠️ Marketing Critical: TPIX Whitepaper ต้องถูก index โดย search engines
Route::prefix('tpix')->name('tpix.')->group(function () {
    // แสดงหน้าไวท์เปเปอร์
    Route::match(['GET', 'HEAD'], '/whitepaper', [TPIXWhitepaperController::class, 'index'])
        ->name('whitepaper.index');

    // Export PDF
    Route::match(['GET', 'HEAD'], '/whitepaper/pdf', [TPIXWhitepaperController::class, 'exportPdf'])
        ->name('whitepaper.pdf');
});

/*
|--------------------------------------------------------------------------
| Feature Documents Routes (Public)
|--------------------------------------------------------------------------
|
| Routes สำหรับหน้าเอกสารอธิบาย Feature ของระบบ
| ใช้สำหรับแสดงรายละเอียดจากหน้าแรก "ทำไมต้องเลือกร้านค้าชุมชนไทยพร้อม"
|
*/
use App\Http\Controllers\FeatureDocumentController;

// ⚠️ SEO Critical: Feature documents ต้องถูก index โดย search engines
Route::prefix('documents')->name('documents.')->group(function () {
    // All-in-One Platform
    Route::match(['GET', 'HEAD'], '/all-in-one', [FeatureDocumentController::class, 'allInOne'])
        ->name('all-in-one');

    // AI-Powered Automation
    Route::match(['GET', 'HEAD'], '/ai-automation', [FeatureDocumentController::class, 'aiAutomation'])
        ->name('ai-automation');

    // Blockchain & TPIX Token (รวม Whitepaper ทั้งหมด)
    Route::match(['GET', 'HEAD'], '/blockchain-tpix', [FeatureDocumentController::class, 'blockchainTpix'])
        ->name('blockchain-tpix');

    // Multi-Currency Wallet
    Route::match(['GET', 'HEAD'], '/multi-currency-wallet', [FeatureDocumentController::class, 'multiCurrencyWallet'])
        ->name('multi-currency-wallet');

    // MLM & Commission System
    Route::match(['GET', 'HEAD'], '/mlm-commission', [FeatureDocumentController::class, 'mlmCommission'])
        ->name('mlm-commission');

    // Enterprise Security
    Route::match(['GET', 'HEAD'], '/enterprise-security', [FeatureDocumentController::class, 'enterpriseSecurity'])
        ->name('enterprise-security');
});

/*
|--------------------------------------------------------------------------
| NFC Card Verification Routes (Public)
|--------------------------------------------------------------------------
|
| Routes สำหรับตรวจสอบความถูกต้องของบัตร NFC แบบ Public
| ผู้ใช้ทั่วไปสามารถเข้าถึงได้โดยไม่ต้อง login
|
*/
use App\Http\Controllers\NFCVerificationController;

// ⚠️ Security: Public NFC verification - ไม่ต้อง login
Route::prefix('nfc')->name('nfc.')->group(function () {
    // หน้าตรวจสอบบัตร NFC
    Route::match(['GET', 'HEAD'], '/verify/{cardNumber?}', [NFCVerificationController::class, 'show'])
        ->name('verify');

    // API สำหรับตรวจสอบบัตร (Full Verification)
    Route::post('/verify', [NFCVerificationController::class, 'verify'])
        ->name('verify.api');

    // API สำหรับตรวจสอบด่วน (Quick Verification)
    Route::post('/verify/quick', [NFCVerificationController::class, 'quickVerify'])
        ->name('verify.quick');

    // สถิติการตรวจสอบ (สำหรับ Admin หรือ Card Owner)
    Route::middleware('auth')->get('/statistics/{cardNumber}', [NFCVerificationController::class, 'statistics'])
        ->name('statistics');
});

/*
|--------------------------------------------------------------------------
| Unified Marketplace Routes (V3 Design)
|--------------------------------------------------------------------------
|
| Marketplace รวม: AI Chatbots, Trading Bots
| ใช้ V3 Design System (Tailwind + Alpine.js + Glassmorphism)
|
*/

// Unified Marketplace → Redirect ไป Storefront (ลบระบบ marketplace แล้ว ใช้ storefront แทน)
Route::prefix('marketplace')->name('marketplace.v3.')->group(function () {
    Route::match(['GET', 'HEAD'], '/', function () {
        return redirect()->route('storefront.index');
    })->name('index');
    Route::match(['GET', 'HEAD'], '/category/{category}', function ($category) {
        return redirect()->route('storefront.index', ['category' => $category]);
    })->name('category');
    Route::match(['GET', 'HEAD'], '/search', function (\Illuminate\Http\Request $request) {
        return redirect()->route('storefront.index', ['q' => $request->q]);
    })->name('search');
    Route::match(['GET', 'HEAD'], '/{type}/{slug}', function ($type, $slug) {
        return redirect()->route('shop.show', $slug);
    })->name('show')->where('type', 'chatbot|trading');
});

/*
|--------------------------------------------------------------------------
| Facebook Webhook Routes (Fortune Telling)
|--------------------------------------------------------------------------
| Routes สำหรับรับ webhook events จาก Facebook Messenger
| ใช้สำหรับระบบดูดวงผ่าน Facebook
|
| ⚠️ Rate Limiting Strategy:
| ไม่ใช้ FortuneRateLimitMiddleware ที่นี่ เพราะ:
| 1. Facebook ต้องได้รับ HTTP 200 เสมอ (429 จะทำให้ Facebook disable webhook)
| 2. Rate limiting จัดการภายใน controller (checkFreeLimit, checkDeepFreeLimit)
| 3. Webhook signature verification ป้องกัน fake requests แล้ว
| 4. Facebook ควบคุม event volume ที่ส่งมาเอง
|
| FortuneRateLimitMiddleware ใช้สำหรับ public API routes เท่านั้น
*/

use App\Http\Controllers\FacebookDataDeletionController;
use App\Http\Controllers\FacebookWebhookController;
use App\Http\Controllers\LineFortuneWebhookController;

Route::prefix('webhook')->name('webhook.')->group(function () {
    // Facebook Webhook verification (GET) และรับ events (POST)
    Route::match(['GET', 'POST'], '/facebook', [FacebookWebhookController::class, 'webhook'])
        ->name('facebook');

    // Verify webhook (GET only - สำหรับ Facebook verification)
    Route::get('/facebook/verify', [FacebookWebhookController::class, 'verify'])
        ->name('facebook.verify');

    // 🗑️ (2026-07-07) Facebook Data Deletion Callback (PDPA) — รับ signed_request แล้วคิวงานลบ
    //   อยู่ใต้ prefix webhook/* → ยกเว้น CSRF อัตโนมัติ (ดู bootstrap/app.php)
    Route::post('/facebook/data-deletion', [FacebookDataDeletionController::class, 'handle'])
        ->name('facebook.data-deletion');

    // LINE Fortune Webhook (สำหรับระบบดูดวงผ่าน LINE Official Account)
    // ⚡ withoutMiddleware: ลบ middleware ที่ไม่จำเป็นสำหรับ webhook (เร็วขึ้น ~30-50ms)
    //
    // 🩹 (2026-05-08) เพิ่ม VerifyCsrfToken เข้า list — แก้ "Session store not set"
    //   เคสจริง: parent VerifyCsrfToken::handle() เรียก addCookieToResponse()
    //   → access $request->session()->token() แม้ route จะอยู่ใน $except
    //   → เมื่อ StartSession ถูกตัด → session ไม่มี → RuntimeException → 500
    //   ลูกค้า LINE ดูดวงไม่ได้ทั้ง 39/99 เพราะ webhook 500 ทุก request
    Route::post('/line/fortune', [LineFortuneWebhookController::class, 'handle'])
        ->name('line.fortune')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            // 🩹 (2026-05-08 v2) เพิ่ม parent CsrfToken — Laravel 11 auto-register ผ่าน
            //    bootstrap/app.php → validateCsrfTokens() ทำให้ class นี้รันแยกจาก subclass
            //    parent เรียก addCookieToResponse() ผ่าน tap() ทุก request แม้อยู่ใน $except
            //    → access session token → throw RuntimeException → 500
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVendorStoreVisit::class,
            \App\Http\Middleware\TrackRequestMetrics::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);

    // ✈️ (2026-09-13) Telegram Fortune Webhook — ช่องทางที่ 3 ของบอทแม่หมอ
    //   ตัดชุด middleware เดียวกับ LINE (session/cookie/CSRF ทำให้ webhook 500 — ดูเหตุผลข้างบน)
    //   ยืนยันตัวตนด้วย header X-Telegram-Bot-Api-Secret-Token ใน controller (hash_equals)
    //   ⚠️ ไม่ใส่ throttle (กติกาหัวไฟล์นี้) — Telegram ยิงมาจาก IP ไม่กี่ตัว ถ้าโดน 429 ช่วงคนเยอะ
    //      = ข้อความลูกค้าจริงหาย · คนนอกที่ไม่มีค่าลับโดน 403 ทันทีอยู่แล้ว (ไม่แตะ DB)
    Route::post('/telegram/fortune', [\App\Http\Controllers\TelegramFortuneWebhookController::class, 'handle'])
        ->name('telegram.fortune')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVendorStoreVisit::class,
            \App\Http\Middleware\TrackRequestMetrics::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);

    // 💳 (2026-05-09) Stripe Checkout webhook — Fortune chat payment
    //   ⚠️ ห้ามมี middleware ที่อ่าน body / parse JSON ก่อน controller (ทำให้ signature verify fail)
    //   $except ใน VerifyCsrfToken (webhook/* wildcard) ครอบ /webhook/fortune-stripe แล้ว
    Route::post('/fortune-stripe', [\App\Http\Controllers\Webhook\FortuneStripeWebhookController::class, 'handle'])
        ->name('fortune.stripe.webhook')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVendorStoreVisit::class,
            \App\Http\Middleware\TrackRequestMetrics::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);

    // 💳 Stripe Checkout webhook — E-commerce order payment (แยกจากดูดวง ใช้บัญชี Stripe เดียวกัน)
    //   $except ใน VerifyCsrfToken (webhook/* wildcard) ครอบ /webhook/order-stripe แล้ว
    Route::post('/order-stripe', [\App\Http\Controllers\Webhook\OrderStripeWebhookController::class, 'handle'])
        ->name('order.stripe.webhook')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVendorStoreVisit::class,
            \App\Http\Middleware\TrackRequestMetrics::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);

    // LINE Fresh Market Webhook (ตลาดไทยพร้อม - LINE OA แยกจากดูดวง)
    // ⚡ withoutMiddleware: ลบ middleware ที่ไม่จำเป็นสำหรับ webhook
    Route::post('/line/taladsod', [\App\Http\Controllers\FreshMarketWebhookController::class, 'handle'])
        ->name('line.taladsod')
        ->withoutMiddleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\TrackVendorStoreVisit::class,
            \App\Http\Middleware\TrackRequestMetrics::class,
            \App\Http\Middleware\TrackPageView::class,
        ]);
});

// 🌐 (2026-07-24) Web Fortune Gateway — Magic Link "ดูดวงฟรีบนเว็บ" จากบอท FB/LINE
//   ตรวจ token → หา/สร้างบัญชี → login อัตโนมัติ → ส่งต่อ SSO juntraweb (Passport)
//   ทั้งระบบอยู่หลังสวิตช์ enable_web_fortune_button (default OFF) · FB เปิดเพิ่มได้ด้วย facebook_web_only
//   ต้องอยู่ใน web group ปกติ (ใช้ session สำหรับ Auth::login)
// 🔐 (2026-11-03) T13 — GET = หน้า interstitial ไม่มีผลข้างเคียง (crawler/prefetch ไม่กิน token)
//   POST = ใช้ token จริง (single-use + CSRF) · throttle หลักนับต่อ token อยู่ใน controller (wfgo)
//   throttle ต่อ IP ตั้งไว้กว้าง ๆ แค่กัน DoS (ลูกค้ามือถือใช้ CGNAT IP ร่วมกันเยอะ)
Route::get('/web-fortune/go', [\App\Http\Controllers\WebFortuneGatewayController::class, 'go'])
    ->name('web-fortune.go')
    ->middleware('throttle:240,1');
Route::post('/web-fortune/go', [\App\Http\Controllers\WebFortuneGatewayController::class, 'consume'])
    ->name('web-fortune.consume')
    ->middleware('throttle:240,1');
Route::get('/web-fortune/expired', [\App\Http\Controllers\WebFortuneGatewayController::class, 'expired'])
    ->name('web-fortune.expired')
    ->middleware('throttle:240,1');
Route::post('/web-fortune/resend', [\App\Http\Controllers\WebFortuneGatewayController::class, 'resend'])
    ->name('web-fortune.resend')
    ->middleware('throttle:30,1');
Route::get('/web-fortune/sso', [\App\Http\Controllers\WebFortuneGatewayController::class, 'sso'])
    ->name('web-fortune.sso')
    ->middleware('throttle:60,1');

// 🗑️ (2026-07-07) หน้าเช็คสถานะการลบข้อมูล (PDPA) — ลิงก์ที่ตอบกลับ Facebook ชี้มาที่นี่
Route::get('/privacy/data-deletion-status/{code}', [FacebookDataDeletionController::class, 'status'])
    ->name('fortune.data-deletion.status');

/*
|--------------------------------------------------------------------------
| Fortune Referral Routes (ลิงก์เชิญเพื่อนดูดวง)
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\FortuneReferralController;

Route::get('/fortune/invite/{token}', [FortuneReferralController::class, 'landing'])
    ->name('fortune.invite');

// 🎁 (2026-05-04) แคมเปญรับสิทธิ์ดูฟรีรายเดือน — ลิงก์ในโพสต์กลุ่ม Facebook
Route::get('/fortune/monthly-claim', [\App\Http\Controllers\Frontend\FortuneMonthlyClaimController::class, 'show'])
    ->name('fortune.monthly-claim');

// 💳 (2026-05-09) Stripe Checkout success / cancel pages — ลูกค้า redirect กลับมาที่นี่หลังจ่าย
Route::get('/fortune/stripe/success/{reading}', [\App\Http\Controllers\Webhook\FortuneStripeWebhookController::class, 'success'])
    ->name('fortune.stripe.success')
    ->where('reading', '[0-9]+');

Route::get('/fortune/stripe/cancel/{reading}', [\App\Http\Controllers\Webhook\FortuneStripeWebhookController::class, 'cancel'])
    ->name('fortune.stripe.cancel')
    ->where('reading', '[0-9]+');

// 🌟 (2026-05-05) Tracking redirects — บันทึก click + redirect ไป FB page/group
//   ใช้ใน button template ที่ส่งใน Messenger DM (ปุ่ม web_url ไม่ส่ง postback กลับ)
//   🔒 (2026-05-05 review) signed middleware — กัน enumeration spam (มี signature ใน URL)
Route::get('/fortune/track/fb-follow/{psid}', [\App\Http\Controllers\Frontend\FortuneTrackingController::class, 'fbFollow'])
    ->middleware('signed')
    ->name('fortune.track.fb-follow')
    ->where('psid', '[A-Za-z0-9_-]+');

Route::get('/fortune/track/fb-group/{psid}', [\App\Http\Controllers\Frontend\FortuneTrackingController::class, 'fbGroup'])
    ->middleware('signed')
    ->name('fortune.track.fb-group')
    ->where('psid', '[A-Za-z0-9_-]+');

// 📜 (2026-12-20) ตรวจสอบใบประกาศเรียนจบหลักสูตรห้องเรียน — สาธารณะ ไม่ต้องล็อกอิน (ลิงก์/QR บนใบประกาศ)
Route::get('/classroom/verify/{code}', [\App\Http\Controllers\ClassroomCertificateVerifyController::class, 'show'])
    ->where('code', '[A-Za-z0-9-]{4,20}')
    ->middleware('throttle:30,1,classroom-verify')
    ->name('classroom.verify');
