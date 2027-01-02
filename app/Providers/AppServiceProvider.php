<?php

namespace App\Providers;

use App\Database\GuardedMySqlConnection;
use App\Events\NewTransactionCreated;
use App\Http\Controllers\Auth\SocialAccessTokenController;
use App\Http\Controllers\Auth\SocialOAuthController;
use App\Http\Middleware\BindFreshSocialAuthorization;
use App\Listeners\SendNewTransactionFcmNotification;
use Carbon\Carbon;
use Illuminate\Database\Connection;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // 🔒 (2026-12-22) ชนล็อก (deadlock) กลาง transaction แล้วห้ามเขียนต่อครึ่งๆ กลางๆ — ดู GuardedMySqlConnection
        Connection::resolverFor('mysql', fn ($pdo, $database, $prefix, $config) => new GuardedMySqlConnection($pdo, $database, $prefix, $config));

        // Register WalletService as singleton
        $this->app->singleton(\App\Services\WalletService::class);

        // 🔔 (2026-10-13) FCM client ตัวเดียวต่อ process — เก็บ access token ของ Google ไว้ใช้ซ้ำจนใกล้หมดอายุ
        //    (เดิมสร้างใหม่ทุกข้อความ = แลก token ใหม่ทุก push · ส่งหลายเครื่องในงานเดียวช้าเกินจำเป็น)
        $this->app->singleton(\App\Services\Fcm\FcmHttpV1Client::class);

        // 🪙 (2026-10-13) ชำระด้วย TPIX — ตั้งค่า/ราคาจำในโปรเซสแบบมีอายุ (หน้ารายการสินค้าเรียกหลายสิบครั้ง)
        $this->app->singleton(\App\Services\TpixPay\TpixPaySettings::class);
        $this->app->singleton(\App\Services\TpixPay\TpixPriceService::class);

        // 🌙 (2026-06-07) Bind FortuneTellingSetting → live DB row (getSettings)
        //   ปัญหา: service ที่ constructor เป็น `?FortuneTellingSetting $settings = null`
        //   เมื่อ resolve ผ่าน app(Service::class) โดยไม่ส่ง settings → Laravel container
        //   auto-wire `new FortuneTellingSetting()` (empty model) แทน null → `$settings ?? getSettings()`
        //   ใช้ empty model → อ่านค่าจาก `$attributes` default ไม่ใช่ค่าจริงใน DB
        //   (เคสจริง: admin ตั้ง celtic_cross_max_questions=0 ใน DB แต่ app(CelticCrossService)->getMaxQuestions()=5)
        //   แก้รวมศูนย์: bind ให้ทุก auto-wire ของ FortuneTellingSetting คืน getSettings() (DB จริง)
        //   ปลอดภัย: ไม่มีโค้ดใช้ app(FortuneTellingSetting::class) เพื่อขอ empty model (grep แล้ว 0 จุด)
        //   getSettings() แคช per-request + เคลียร์ที่ Queue::before อยู่แล้ว
        $this->app->bind(
            \App\Models\FortuneTellingSetting::class,
            fn () => \App\Models\FortuneTellingSetting::getSettings()
        );

        // 🔐 (2026-07-26 SECURITY) ปิด route ชุด "จัดการ client เอง" ของ Passport
        //
        //   ปัญหาเดิม (ติดมาตั้งแต่เปิด Passport 2026-07-17):
        //   Passport ลงทะเบียน route ให้ครบชุดโดยอัตโนมัติ 18 เส้น ซึ่งรวม
        //   POST /oauth/clients (middleware แค่ 'web','auth') → **ผู้ใช้ที่ล็อกอิน
        //   main.thaiprompt.online คนไหนก็สร้าง OAuth client ของตัวเองได้**
        //   พร้อม client_id + secret แล้วเอาไปหลอกลูกค้าที่ล็อกอินค้างอยู่
        //   (magic link ใช้ Auth::login remember=true) ให้กดหน้า consent ที่เขียนว่า
        //   "อ่านโปรไฟล์" → ได้ token ของเหยื่อไปยิง GET /api/user
        //   → หลุด id / email / name / line_user_id
        //
        //   ซ้ำร้าย ClientController::store() ของ vendor ตั้ง provider = null และ
        //   TokenGuard เช็คแบบ ($client->provider && ...) → null = falsy = ข้ามการเช็ค
        //   → token ของ client เถื่อนผ่าน guard 'api-oauth' ได้
        //   (ชั้นที่ 2 ปิดไปแล้วที่ ResolveJuntraUser — บังคับ provider='oauth_users'
        //    สำหรับ /api/v1/juntra/* ; ตรงนี้คือปิดที่ต้นทาง)
        //
        //   วิธีแก้: ปิด auto-register ทั้งชุด แล้วประกาศเองเฉพาะเส้นที่ SSO ใช้จริง
        //   ที่ registerPassportRoutes() ใน boot()
        //
        //   ⚠️ ต้องเรียกใน register() เท่านั้น — PassportServiceProvider::boot()
        //      เป็นคนลงทะเบียน route และ package provider boot ก่อน AppServiceProvider
        //      (register() ของทุก provider จบก่อน boot() ตัวแรกเสมอ จึงทัน)
        Passport::ignoreRoutes();

        $this->redactSecretsInEveryLogChannel();
    }

    /**
     * 🔐 (2026-09-27 SECURITY) ติดตัวปิดบัง secret ให้ "ทุก" log channel
     *
     *   เหตุจริงบน prod: ConnectException ของ Guzzle พิมพ์ URL เต็มที่มี access_token (app access token
     *   = app_id|app_secret) แล้ว catch block ส่ง $e->getMessage() ลง laravel.log ตรง ๆ
     *   ดูรายละเอียดที่ App\Support\SafeLog และ App\Logging\RedactSecretsProcessor
     *
     *   โปรเจกต์ไม่มี config/logging.php ของตัวเอง จึงเติม tap ตอนรันแทน — ทำใน register()
     *   เพราะ channel ถูกสร้างครั้งแรกตอน log บรรทัดแรก ต้องติดให้ทันก่อนหน้านั้น
     *   config:cache จะฝัง tap ลงไฟล์ cache ไปด้วย (คำสั่งนั้น boot แอปก่อนเขียน) — ไม่เป็นไร
     *   เพราะ in_array กันใส่ซ้ำ และถ้า cache เก่าไม่มี tap รอบนี้ก็เติมให้ในหน่วยความจำอยู่ดี
     *   ⚠️ Log::channel('<ชื่อที่ไม่มีใน config>') ตกไปใช้ emergency logger ที่ไม่ผ่าน tap — ห้ามใช้ channel ที่ไม่ได้ประกาศ
     */
    protected function redactSecretsInEveryLogChannel(): void
    {
        foreach ((array) config('logging.channels', []) as $channel => $channelConfig) {
            if (! is_array($channelConfig)) {
                continue;
            }

            $taps = (array) ($channelConfig['tap'] ?? []);
            if (! in_array(\App\Logging\RedactSecretsTap::class, $taps, true)) {
                $taps[] = \App\Logging\RedactSecretsTap::class;
                config(["logging.channels.{$channel}.tap" => $taps]);
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 🛑 (2026-11-13) ด่านกันโพสต์ลงเพจ Facebook ที่เจ้าของสั่งหยุด — เช็คทุกคำขอก่อนออกจากเครื่อง
        //    (รวมรอบ retry และ worker ที่ถือค่าเก่า) ดู App\Support\FacebookPagePostingGuard
        \Illuminate\Support\Facades\Http::globalRequestMiddleware(new \App\Support\FacebookPagePostingGuard);

        // 🧹 (2026-12-23) งานคิวก่อนหน้าลืมปิด transaction → ปิดก่อนหยิบงานถัดไป
        //    ปล่อยค้างแล้วเคยชนล็อก = connection ปฏิเสธทุกงานหลังจากนั้นจนกว่า worker จะเริ่มใหม่ (GuardedMySqlConnection)
        Event::listen(\Illuminate\Queue\Events\Looping::class, function () {
            while (DB::transactionLevel() > 0) {
                Log::error('Queue: งานก่อนหน้าเปิด transaction ค้างไว้ — ย้อนทิ้งก่อนทำงานถัดไป');
                DB::rollBack();
            }
        });

        // ✅ ตรวจสอบและสร้าง storage directories ที่จำเป็น
        // แก้ปัญหา session storage error เมื่อ directory ไม่มีอยู่
        $this->ensureStorageDirectoriesExist();

        // 🔐 (2026-07-17) Passport OAuth2 SSO server (สำหรับ juntraweb / จันทรา.online)
        //   - useClientModel: client model ที่ override skipsAuthorization (auto-login)
        //   - hashClientSecrets: เก็บ secret เป็น hash ใน DB (SECURITY_REVIEW) —
        //     plain secret โผล่ครั้งเดียวตอนสร้าง client (ProvisionJuntraOAuthClient)
        //   - tokensCan: บังคับประกาศ scope 'read profile email' ไม่งั้น juntra
        //     ขอ scope เหล่านี้แล้วโดน invalid_scope ที่ /oauth/token
        //   - เป็น runtime config (ไม่ใช่ config file) → ปลอดภัยกับ config:cache
        Passport::useClientModel(\App\Models\Passport\Client::class);
        Passport::hashClientSecrets();
        Passport::tokensCan([
            'read' => 'อ่านข้อมูลพื้นฐาน',
            'profile' => 'เข้าถึงชื่อโปรไฟล์',
            'email' => 'เข้าถึงอีเมล',
            // 🪪 (2026-10-09) TPIX TRADE ใช้ผล KYC ของ Thaiprompt แทนการให้ลูกค้ายืนยันซ้ำ
            //   ส่งแค่ "ผ่าน/ไม่ผ่าน + วันที่" — ไม่มีเลขบัตร ชื่อ วันเกิด หรือรูป (ดู OAuthKycStatusController)
            //   ข้อความนี้คือสิ่งที่ลูกค้าเห็นบนหน้าขออนุญาต — แก้แล้วต้องตรงกับที่ส่งจริงเสมอ
            'kyc' => 'ดูผลการยืนยันตัวตน (ผ่านหรือยัง และวันที่ผ่าน) — ไม่รวมเลขบัตร ชื่อ วันเกิด หรือรูปถ่าย',
            // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — ไม่ส่งชื่อ เบอร์ หรืออีเมล (ดู OAuthHiveController)
            'hive' => 'เข้าใช้รังไทยพร้อม (รหัสบัญชี ยืนยันตัวแล้วหรือยัง และสิทธิ์ทีมงาน) — ไม่รวมชื่อ เบอร์ หรืออีเมล',
        ]);
        Passport::setDefaultScope(['read', 'profile', 'email']);
        Passport::tokensExpireIn(now()->addDays(15));
        Passport::refreshTokensExpireIn(now()->addDays(30));

        // 🔐 คู่กับ Passport::ignoreRoutes() ใน register() — ประกาศเองเฉพาะเส้นที่ใช้
        $this->registerPassportRoutes();

        // 🚦 (2026-11-03 FB web-only) named limiter ของ /api/v1/juntra/server/* (jwsrv/jwchat/jwpay/jwread/jwaff)
        //   แชทนับต่อลูกค้า (user_ref) + เพดานรวม — ตัวเลขอยู่ที่ config/ratelimit.php → juntra_server
        //   ⚠️ route อ้างชื่อเหล่านี้ — ไม่ลงทะเบียน = ThrottleRequests แปลงชื่อเป็นเลข 0 = บล็อกทุกคำขอ
        \App\Support\JuntraServerRateLimits::register();

        // 🚫 (2026-09-26) ห้ามรัน migrate ตอนบูตแอป — เคยมี autoRunPendingMigrations() ตรงนี้
        //   ซึ่งรันในทุกโปรเซส (php-fpm / cron / artisan ของ deploy.sh ก่อน composer + migrate:smart)
        //   ร้านลูกค้าที่ต้องการ migrate อัตโนมัติ → APP_AUTO_MIGRATE=true (App\Console\AutoMigrateSchedule)

        // ⚠️ CRITICAL: Force HTTPS สำหรับ Production
        // แก้ปัญหา redirect loop เมื่อใช้ Cloudflare/Reverse Proxy
        if (config('app.env') === 'production' || config('app.force_https', false)) {
            URL::forceScheme('https');
        }

        // Use Tailwind pagination views
        Paginator::useTailwind();

        // 🔄 (2026-06-06) Queue worker daemon — เคลียร์ static settings cache ก่อนทุก job
        //   FortuneTellingSetting::getSettings() แคชใน static $cachedInstance (ไม่มี TTL)
        //   → worker (long-running) ถือ snapshot ค้างข้าม job ตลอดอายุ process
        //   → ถ้าแอดมินแก้ setting (เปิด/ปิด SlipOK, แบนเนอร์ DM ฯลฯ) job เห็นค่าเก่า → ทำงานผิด
        //   เคสจริง: VerifySlipFallbackJob เห็น SlipOK "ปิด" (stale) → ไม่ตรวจสลิป (บิล FTU-260606-C8706)
        //   แก้รวมศูนย์: clear ก่อนทุก job → job ที่อ่าน settings ได้ค่าสดจาก DB เสมอ
        //   (web request สด per-request อยู่แล้ว ; เป็น no-op สำหรับ job ที่ไม่แตะ settings)
        //   🏬 (2026-08-10) ระบบสาขา — พก "สาขา" ติดไปกับทุก job ที่ dispatch
        //   ปัญหา: webhook รู้ว่าเพจไหน แต่ queue worker เป็นคนละโปรเซส — context หายทันที
        //          job ที่ส่งคำทำนายกลับจะหยิบ token ของสาขาหลักไปส่งให้ลูกค้าสาขาอื่น
        //   แก้รวมศูนย์ที่ payload: ไม่ต้องไปแก้ job ทีละตัว (มี 30+ ตัว ลืมแน่)
        //   🏬 (2026-09-13) + fortune_page_lazy: สาขาที่ FB service "เดา" จากผู้รับคนก่อน (ไม่ใช่เจ้าของงานตั้ง)
        //   ต้องไปเป็น "ของเดา" ใน job ด้วย — ไม่งั้น cron ที่ส่งหาลูกค้าเพจ A แล้ว dispatch งานของลูกค้าเพจ B
        //   จะตรึงเพจ A เป็นของจริงใน job → ส่งหาลูกค้าเพจ B ด้วย token เพจ A → Graph 400 → ของที่จ่ายแล้วหาย
        //   (job เก่าที่ค้างคิวไม่มีคีย์นี้ = ของจริงเหมือนเดิม)
        Queue::createPayloadUsing(function () {
            return [
                'fortune_page_id' => \App\Services\Fortune\FortunePageContext::currentId(),
                'fortune_page_lazy' => \App\Services\Fortune\FortunePageContext::isLazilyBound(),
            ];
        });

        Queue::before(function ($event) {
            \App\Models\FortuneTellingSetting::clearSettingsCache();

            // 🚦 (2026-08-21) ล้าง memo ของด่านกดปุ่มรัว — worker เป็นโปรเซสรันยาว
            //   memo ของงานก่อนหน้าจะค้าง ทำให้งานถัดไปของ "คนละคน" ได้ผลของคนก่อน
            \App\Services\Fortune\NavFloodGuard::flushSeen();

            // 🤫 (2026-10-06) memo ผลเช็คเทคโอเวอร์ "ต่อ job" — เริ่มใหม่ทุก job ห้ามค้างข้าม job ใน worker รันยาว
            \App\Services\Fortune\TakeoverSendGuard::beginMemoScope();

            // 🏬 คืนค่า context ของสาขาจาก payload (null = งานที่ไม่ผูกสาขา)
            try {
                $payload = $event->job->payload();
                $pageId = ($payload['fortune_page_id'] ?? null) ? (int) $payload['fortune_page_id'] : null;

                if (! empty($payload['fortune_page_lazy'])) {
                    // ของเดา → FB service ใน job หาเพจของผู้รับตัวเองใหม่ได้
                    \App\Services\Fortune\FortunePageContext::bindLazilyFromId($pageId);
                } else {
                    \App\Services\Fortune\FortunePageContext::bindFromId($pageId);
                }
            } catch (\Throwable $e) {
                \App\Services\Fortune\FortunePageContext::forget();
            }
        });

        // 🏬 worker เป็นโปรเซสรันยาว — ต้องล้าง context ทุกครั้งที่ job จบ
        //    ไม่งั้น job ถัดไปที่ไม่ผูกสาขาจะสืบทอดสาขาของ job ก่อนหน้าไปใช้
        Queue::after(function () {
            \App\Services\Fortune\FortunePageContext::forget();
            \App\Services\Fortune\TakeoverSendGuard::endMemoScope();
        });

        Queue::failing(function () {
            \App\Services\Fortune\FortunePageContext::forget();
            \App\Services\Fortune\TakeoverSendGuard::endMemoScope();
        });

        // ฟอร์มหลังบ้าน: เว้นว่างช่องที่คอลัมน์บังคับมีค่า = คงค่าเดิม ไม่ใช่หน้า 500
        \App\Support\BlankFields::guardAdminForms();
        \App\Support\AutoSlug::guardAdminForms();

        // เพิ่ม Carbon macro สำหรับแสดงวันที่ภาษาไทย
        Carbon::macro('thaidate', function (string $format = 'j M Y') {
            /** @var Carbon $this */
            $thaiMonths = [
                1 => 'ม.ค.', 2 => 'ก.พ.', 3 => 'มี.ค.', 4 => 'เม.ย.',
                5 => 'พ.ค.', 6 => 'มิ.ย.', 7 => 'ก.ค.', 8 => 'ส.ค.',
                9 => 'ก.ย.', 10 => 'ต.ค.', 11 => 'พ.ย.', 12 => 'ธ.ค.',
            ];

            $thaiMonthsFull = [
                1 => 'มกราคม', 2 => 'กุมภาพันธ์', 3 => 'มีนาคม', 4 => 'เมษายน',
                5 => 'พฤษภาคม', 6 => 'มิถุนายน', 7 => 'กรกฎาคม', 8 => 'สิงหาคม',
                9 => 'กันยายน', 10 => 'ตุลาคม', 11 => 'พฤศจิกายน', 12 => 'ธันวาคม',
            ];

            // แปลงทีละตัวรูปแบบ — ห้ามแทนที่ในข้อความที่จัดรูปแบบแล้ว เพราะเลขปีสองหลักไปทับวันที่/เวลา
            // (ปี 2026: วันที่ 26 เคยแสดงเป็น 69 และ 13:26 เป็น 13:69)
            $month = (int) $this->format('n');
            $thaiYear = (string) ((int) $this->format('Y') + 543);
            $result = '';
            foreach (preg_split('/(\\\\.)|/u', $format, -1, PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE) as $token) {
                $result .= match (true) {
                    $token === 'F' => $thaiMonthsFull[$month],
                    $token === 'M' => $thaiMonths[$month],
                    $token === 'Y' => $thaiYear,
                    $token === 'y' => substr($thaiYear, -2),
                    strlen($token) === 1 || $token[0] === '\\' => $this->format($token),
                    default => $token,
                };
            }

            return $result;
        });

        // Register KYC Verification Observer for Admin Notifications
        \App\Models\KycVerification::observe(\App\Observers\KycVerificationObserver::class);

        // ผล KYC เปลี่ยน → แจ้ง TPIX TRADE ทันที (เฉพาะสมาชิกที่เคยอนุญาตให้ TPIX อ่านผล)
        \App\Models\User::observe(\App\Observers\UserKycStatusObserver::class);

        // KYC ผ่าน → คำขอเปิดร้านที่ค้างอยู่ได้รับอนุมัติทันที
        \App\Models\User::observe(\App\Observers\SellerStoreKycObserver::class);

        // โอนเงินถอนสำเร็จ → ออกหนังสือรับรอง 50 ทวิ
        \App\Models\WithdrawalRequest::observe(\App\Observers\WithholdingCertificateObserver::class);
        \App\Models\OwnerPayout::observe(\App\Observers\WithholdingCertificateObserver::class);

        // Register Ticket Observer for Admin Notifications
        \App\Models\Ticket::observe(\App\Observers\TicketObserver::class);

        // Register TicketReply Observer for User Notifications
        \App\Models\TicketReply::observe(\App\Observers\TicketReplyObserver::class);

        // Register Order Observer for MLM System
        \App\Models\Order::observe(\App\Observers\OrderObserver::class);
        foreach ([\App\Models\Order::class, \App\Models\FreshMarketOrder::class] as $model) {
            $model::created([\App\Services\CheckoutAnalytics::class, 'created']);
        }
        Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class, [\App\Services\CheckoutAnalytics::class, 'handled']);
        Event::listen(\Illuminate\Foundation\Events\Terminating::class, [\App\Services\CheckoutAnalytics::class, 'flush']);

        // ใส่ตะกร้าของที่มาจาก Lazada (เว็บและแอป) → ตรวจราคาต้นทางให้ทันก่อนจ่ายเงิน
        foreach ([\App\Models\ShoppingCart::class, \App\Models\CartItem::class] as $cartModel) {
            $cartModel::created(fn ($row) => \Illuminate\Support\Facades\DB::afterCommit(function () use ($row) {
                // ตรวจไม่ได้ต้องไม่ทำให้ลูกค้าใส่ตะกร้าไม่ได้
                rescue(fn () => app(\App\Services\Sourcing\SourcingPlanner::class)->checkBeforeBuying((int) $row->product_id));
            }));
        }

        // Register Product Observer for Image Cleanup
        \App\Models\Product::observe(\App\Observers\ProductObserver::class);

        // Register MLM Member Observer — สร้าง FortuneReferral อัตโนมัติเมื่อมีสมาชิกใหม่
        \App\Models\MlmMember::observe(\App\Observers\MlmMemberObserver::class);

        // ส่ง FCM push ไปยัง SmsChecker app เมื่อมีบิลใหม่
        // แอพจะโหลดบิลทันทีโดยไม่ต้องรอ periodic sync
        Event::listen(
            NewTransactionCreated::class,
            SendNewTransactionFcmNotification::class
        );

        // 🔗 (2026-12-18) เข้าสู่ระบบ/สมัครสำเร็จ → ลืมรหัสผู้ชวนที่จำไว้ ไม่ให้ค้างไปติดคนถัดไปที่ใช้เครื่องเดียวกัน
        Event::listen(\Illuminate\Auth\Events\Login::class, function () {
            if (request()->hasSession()) {
                \App\Support\PendingReferral::forget();
            }
        });

        // แชร์ตัวแปร $freeFortuneEnabled ให้ทุก view ในระบบดูดวงสาธารณะ
        // ใช้ซ่อน/แสดงคำว่า "ดูดวงฟรี" เมื่อ admin ตั้งโควต้าฟรีเป็น 0 ทั้งหมด
        View::composer('frontend.horoscope.*', function ($view) {
            try {
                $settings = \App\Models\FortuneTellingSetting::first();
                $view->with(
                    'freeFortuneEnabled',
                    $settings ? $settings->isHoroscopePublicFreeEnabled() : true
                );
            } catch (\Exception $e) {
                // ถ้ายังไม่ได้ migrate หรือ DB ไม่พร้อม → ให้แสดงฟรีเป็น default
                $view->with('freeFortuneEnabled', true);
            }
        });
    }

    /**
     * ประกาศ route ของ Passport เองเฉพาะเส้นที่ SSO เว็บจันทราใช้จริง
     *
     * 🔐 (2026-07-26 SECURITY) แทนที่ชุด 18 เส้นที่ Passport ลงทะเบียนให้เอง
     *    (ดูเหตุผลเต็มที่ Passport::ignoreRoutes() ใน register())
     *
     * เก็บไว้ 4 เส้น:
     *   - POST   /oauth/token     juntraweb แลก authorization_code → access token
     *                             (server-to-server ไม่ผ่าน 'web' จึงไม่โดน CSRF —
     *                              เหมือน vendor เป๊ะ ห้ามใส่ 'web' เด็ดขาด)
     *   - GET    /oauth/authorize เริ่ม flow (ต้องมี session ของ Thaiprompt)
     *   - POST   /oauth/authorize ปุ่ม "อนุญาต" บนหน้า consent
     *   - DELETE /oauth/authorize ปุ่ม "ไม่อนุญาต" บนหน้า consent
     *
     * ทำไมยังเก็บ approve/deny ทั้งที่ client ของจันทราตั้ง skip_authorization=true:
     *   view `passport::authorize` ของ vendor ยิงไปที่ route ชื่อ
     *   passport.authorizations.{approve,deny} ตรงๆ — ถ้าไม่ประกาศไว้ แล้ววันหน้า
     *   แอดมิน provision client ที่ไม่ skip consent จะ RouteNotFoundException
     *   (เก็บไว้ไม่เพิ่มความเสี่ยง เพราะจะกดได้ต้องมี client อยู่ก่อน ซึ่งตอนนี้
     *    สร้างเองไม่ได้แล้ว — ต้องผ่าน artisan oauth:provision-juntra-client)
     *
     * ที่ตัดทิ้ง (ไม่มีโค้ดในระบบเรียกใช้ — grep แล้ว 0 จุด):
     *   /oauth/clients*, /oauth/personal-access-tokens*, /oauth/tokens*,
     *   /oauth/scopes, /oauth/token/refresh
     *   (token/refresh เป็นของ SPA cookie auth ที่ต้องมี session บนโดเมนเดียวกัน
     *    — juntra อยู่คนละโดเมน ใช้ grant_type=refresh_token ที่ POST /oauth/token แทน)
     *
     * ⚠️ middleware + ชื่อ route ต้องตรงกับ vendor/laravel/passport/routes/web.php
     *    ห้ามแก้ชื่อ ไม่งั้น SSO ของ จันทรา.online พัง
     */
    protected function registerPassportRoutes(): void
    {
        Route::group([
            'prefix' => config('passport.path', 'oauth'),
            'as' => 'passport.',
        ], function () {
            // เซิร์ฟเวอร์ของเว็บในเครือแลก code แทนลูกค้าทุกคนจาก IP เดียว (จันทรา รังไทยพร้อม TPIX) 60/นาทีจึงไม่พอ
            // เดาไม่ได้อยู่แล้ว: ต้องมีทั้ง client secret และ code ที่ใช้ได้ครั้งเดียว
            Route::post('/token', [SocialAccessTokenController::class, 'issueToken'])
                ->middleware('throttle:600,1')
                ->name('token');

            Route::get('/authorize', [AuthorizationController::class, 'authorize'])
                ->middleware(['web', BindFreshSocialAuthorization::class])
                ->name('authorizations.authorize');

            Route::get('/social/authorize', [SocialOAuthController::class, 'start'])
                ->middleware(['web', 'throttle:30,1'])
                ->name('social.authorize');

            // ลอกนิพจน์นี้จาก vendor ตรงๆ ห้ามย่อ — โปรเจกต์ไม่มี config/passport.php
            // แต่ PassportServiceProvider mergeConfigFrom config ของตัวเองที่ตั้ง
            // 'guard' => 'web' ไว้ → ผลลัพธ์จริงคือ 'auth:web' (ไม่ใช่ 'auth' เฉยๆ)
            $guard = config('passport.guard');

            Route::middleware(['web', $guard ? 'auth:'.$guard : 'auth', BindFreshSocialAuthorization::class])->group(function () {
                Route::post('/authorize', [ApproveAuthorizationController::class, 'approve'])
                    ->name('authorizations.approve');

                Route::delete('/authorize', [DenyAuthorizationController::class, 'deny'])
                    ->name('authorizations.deny');
            });
        });
    }

    /**
     * ตรวจสอบและสร้าง storage directories ที่จำเป็น
     *
     * แก้ปัญหา:
     * - Session storage error เมื่อ storage/framework/sessions ไม่มีอยู่
     * - Cache error เมื่อ storage/framework/cache ไม่มีอยู่
     * - View error เมื่อ storage/framework/views ไม่มีอยู่
     */
    protected function ensureStorageDirectoriesExist(): void
    {
        $directories = [
            storage_path('framework/sessions'),
            storage_path('framework/cache'),
            storage_path('framework/cache/data'),
            storage_path('framework/views'),
            storage_path('logs'),
        ];

        foreach ($directories as $directory) {
            if (! is_dir($directory)) {
                try {
                    mkdir($directory, 0755, true);
                } catch (\Exception $e) {
                    // ไม่สามารถสร้าง directory ได้ (permission denied)
                    // ข้ามไปเพื่อให้ application ยังทำงานต่อไปได้
                    // Error จะถูก handle โดย Laravel session/cache driver
                }
            }
        }
    }
}
