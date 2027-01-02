<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Cloudflare Turnstile, Google APIs, etc.
    |
    */

    'cloudflare' => [
        // Turnstile (CAPTCHA)
        'turnstile' => [
            'site_key' => env('CLOUDFLARE_TURNSTILE_SITE_KEY', ''),
            'secret_key' => env('CLOUDFLARE_TURNSTILE_SECRET_KEY', ''),
            'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
        ],
        // Cloudflare API (Cache Purge, DNS, Security, etc.)
        // ⚠️ ห้ามใส่ค่า default เป็นคีย์จริง — repo นี้เป็น public (2026-09-23 เคยมี Global API Key
        //    ฝังไว้ตรงนี้ตั้งแต่ 2025-12-01 ต้องหมุนคีย์ทิ้ง) · ใส่ใน .env หรือหน้า Admin → Cloudflare CDN
        //    ว่าง = ยังไม่ได้ตั้งค่า ทุกจุดที่ใช้เช็ค empty() แล้วข้ามเอง
        //    token ต้องเป็น API Token (ส่งแบบ Bearer) — Global API Key ใช้กับโค้ดนี้ไม่ได้
        'zone_id' => env('CLOUDFLARE_ZONE_ID', ''),
        'api_token' => env('CLOUDFLARE_API_TOKEN', ''),

        // Cloudflare Account ID (สำหรับ Workers AI - เจนภาพ FLUX)
        // หาได้จาก dash.cloudflare.com → sidebar ขวา → Account ID
        // หรือดูใน URL: dash.cloudflare.com/<account_id>/...
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID', ''),
    ],

    'google' => [
        'api_key' => env('GOOGLE_API_KEY', ''),
        // คีย์เฉพาะ Cloud Text-to-Speech (ว่าง = ใช้คีย์ Translate/ทั่วไปแทน ดู GoogleCloudTtsProvider)
        'tts_api_key' => env('GOOGLE_TTS_API_KEY', ''),
        'cloud_project_id' => env('GOOGLE_CLOUD_PROJECT_ID', ''),
        'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS', storage_path('app/google-credentials.json')),
        'translate' => [
            'enabled' => env('GOOGLE_TRANSLATE_ENABLED', false),
            'api_key' => env('GOOGLE_TRANSLATE_API_KEY', ''),
            'project_id' => env('GOOGLE_TRANSLATE_PROJECT_ID', ''),
            'credentials' => env('GOOGLE_TRANSLATE_CREDENTIALS', storage_path('app/google-credentials.json')),
        ],
    ],

    'google_maps' => [
        'api_key' => env('GOOGLE_MAPS_API_KEY', ''),
        // 🛵 ไรเดอร์รอบ 2: Google Routes API (สำรองของ Valhalla) — เวลารอสูงสุดต่อคำขอ (วินาที)
        'routes_timeout' => (float) env('GOOGLE_ROUTES_TIMEOUT', 2.5),
    ],

    /*
    |--------------------------------------------------------------------------
    | 🛵 Valhalla — หาระยะทางตามถนนจริงของงานไรเดอร์ (ไรเดอร์รอบ 2, 2026-10-04)
    |--------------------------------------------------------------------------
    |
    | ติดตั้งแบบ self-hosted บน prod ที่ 127.0.0.1:8002 (ไม่มีค่าใช้จ่ายต่อคำขอ)
    | ใช้โดย App\Services\Routing\RouteService: Valhalla → Google Routes → เส้นตรง × rider.road_factor
    | timeout สั้นเพราะอยู่บนเครื่องเดียวกัน — ล่มเมื่อไหร่ระบบตัดวงจร 3 นาที หน้าชำระเงินไม่ต้องรอ
    |
    */

    'valhalla' => [
        'url' => env('VALHALLA_URL', 'http://127.0.0.1:8002'),
        'timeout' => (float) env('VALHALLA_TIMEOUT', 2.5),
        'enabled' => (bool) env('VALHALLA_ENABLED', true),
        'costing' => env('VALHALLA_COSTING', 'motor_scooter'),
    ],

    /*
    | 🛵 ผู้ช่วยตั้งค่าตอบแทนไรเดอร์ของร้าน — AI แค่ "เรียบเรียงคำแนะนำภาษาไทย" (ตัวเลขมาจากสูตรเสมอ)
    | ใช้ AI pool + ผู้ให้บริการเดียวกับตลาดไทยพร้อม (FreshMarketSetting ai_provider/ai_model)
    */
    'rider_pay_ai' => [
        'enabled' => (bool) env('RIDER_PAY_AI_ENABLED', true),
        'timeout' => (float) env('RIDER_PAY_AI_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | LINE Configuration
    |--------------------------------------------------------------------------
    */

    'line' => [
        'channel_id' => env('LINE_CHANNEL_ID'),
        'channel_secret' => env('LINE_CHANNEL_SECRET'),
        'channel_access_token' => env('LINE_CHANNEL_ACCESS_TOKEN'),
        'fresh_market_add_friend_url' => env('LINE_FRESH_MARKET_ADD_FRIEND_URL'),
        'thaiprompt_add_friend_url' => env('LINE_THAIPROMPT_ADD_FRIEND_URL'),
        // ให้หน้ายินยอม LINE Login ชวนเพิ่มเพื่อน OA (bot_prompt) หรือไม่
        // LINE จะชวน OA ที่ "ผูกกับ Login channel" ใน LINE Developers ไม่ใช่ OA ของ Messaging token
        // prod (2026-12-17): Login channel อยู่ provider จันทรา → ชวนเพิ่ม OA จันทรา จึงปิดไว้ก่อน
        // เปิด (true) ได้เมื่อผูก Login channel กับ OA Thaiprompt แล้วเท่านั้น
        'login_bot_prompt' => (bool) env('LINE_LOGIN_BOT_PROMPT', false),
        // บอท AI (ai_bot_profiles.id) ที่ตอบแชทใน LINE OA หลัก — ว่าง = ใช้บอทของแอดมินตัวแรกที่เปิดอยู่
        'main_ai_bot_id' => env('LINE_MAIN_AI_BOT_ID'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Facebook OAuth (Laravel Socialite)
    |--------------------------------------------------------------------------
    |
    | สำหรับ "Login with Facebook" — ลูกค้าที่จ่ายดูดวงผ่าน Messenger
    | สามารถ login เข้าเว็บเพื่อดู wallet/รายได้/ถอนเงิน
    |
    | App setup: https://developers.facebook.com/apps/
    | Required scopes: email, public_profile
    | Callback URL: https://main.thaiprompt.online/auth/facebook/callback
    */

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', '/auth/facebook/callback'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateway Configurations
    |--------------------------------------------------------------------------
    */

    'stripe' => [
        'api_key' => env('STRIPE_API_KEY'),
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'mode' => env('PAYPAL_MODE', 'sandbox'), // sandbox or live
    ],

    'omise' => [
        'public_key' => env('OMISE_PUBLIC_KEY'),
        'secret_key' => env('OMISE_SECRET_KEY'),
    ],

    'promptpay' => [
        'merchant_id' => env('PROMPTPAY_MERCHANT_ID'),
        'webhook_secret' => env('PROMPTPAY_WEBHOOK_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase Cloud Messaging (FCM) - สำหรับ SMS Checker Push Notifications
    |--------------------------------------------------------------------------
    */

    'firebase' => [
        'server_key' => env('FCM_SERVER_KEY'),
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials' => env('FIREBASE_CREDENTIALS_PATH', storage_path('app/firebase-credentials.json')),
    ],

    'paysolutions' => [
        'merchant_id' => env('PAYSOLUTIONS_MERCHANT_ID'),
        'api_key' => env('PAYSOLUTIONS_API_KEY'),
        'secret_key' => env('PAYSOLUTIONS_SECRET_KEY'),
        'webhook_secret' => env('PAYSOLUTIONS_WEBHOOK_SECRET'),
        'api_url' => env('PAYSOLUTIONS_API_URL', 'https://api.paysolutions.asia'),
        'sandbox_url' => env('PAYSOLUTIONS_SANDBOX_URL', 'https://sandbox-api.paysolutions.asia'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracking / Shipping Provider API Keys
    |--------------------------------------------------------------------------
    |
    | API keys สำหรับเชื่อมต่อระบบติดตามพัสดุกับขนส่งชั้นนำของไทย
    | ตั้งค่าใน .env เมื่อต้องการเปิดใช้งาน realtime tracking
    |
    */

    /*
    |--------------------------------------------------------------------------
    | YouTube API
    |--------------------------------------------------------------------------
    */

    'youtube' => [
        'api_key' => env('YOUTUBE_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Service API Keys
    |--------------------------------------------------------------------------
    */

    'deepseek' => [
        'api_key' => env('DEEPSEEK_API_KEY', ''),
        'api_endpoint' => env('DEEPSEEK_API_ENDPOINT', 'https://api.deepseek.com/v1'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY', ''),
        'model' => env('AI_MODEL_CLAUDE', 'claude-haiku-5-5'),
    ],

    'openai' => [
        'api_key' => env('OPENAI_API_KEY', ''),
        'model' => env('AI_MODEL_OPENAI', 'gpt-6-luna'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Web search (เครื่องมือค้นเว็บของ AI)
    |--------------------------------------------------------------------------
    |
    | ค่าใน FortuneTellingSetting (หลังบ้าน) มาก่อนเสมอ ค่าตรงนี้เป็นแค่ fallback
    |
    */

    'tavily' => [
        'api_key' => env('TAVILY_API_KEY', ''),
    ],

    'brave_search' => [
        'api_key' => env('BRAVE_SEARCH_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | GitHub
    |--------------------------------------------------------------------------
    |
    | webhook_secret: ตรวจลายเซ็น webhook — ว่าง = ปฏิเสธ webhook ทั้งหมด
    |
    */

    'github' => [
        'webhook_secret' => env('GITHUB_WEBHOOK_SECRET', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Security / Threat Intelligence API Keys
    |--------------------------------------------------------------------------
    */

    'proxycheck' => [
        'api_key' => env('PROXYCHECK_API_KEY', ''),
    ],

    'abuseipdb' => [
        'api_key' => env('ABUSEIPDB_API_KEY', ''),
    ],

    'ipqualityscore' => [
        'api_key' => env('IPQUALITYSCORE_API_KEY', ''),
    ],

    'google_cloud' => [
        'translate_api_key' => env('GOOGLE_CLOUD_TRANSLATE_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | ที่เก็บไฟล์เสียงคำทำนาย (FortuneVoiceStorageService)
    |--------------------------------------------------------------------------
    |
    | เป็นค่าตั้งต้นเท่านั้น — ค่าที่แอดมินบันทึกในหลังบ้าน (DB) ทับค่าตรงนี้เสมอ
    |
    */

    'fortune_voice_storage' => [
        'r2' => [
            'account_id' => env('FORTUNE_VOICE_R2_ACCOUNT_ID'),
            'access_key_id' => env('FORTUNE_VOICE_R2_ACCESS_KEY_ID'),
            'secret_access_key' => env('FORTUNE_VOICE_R2_SECRET_ACCESS_KEY'),
            'bucket' => env('FORTUNE_VOICE_R2_BUCKET'),
            'public_url' => env('FORTUNE_VOICE_R2_PUBLIC_URL'),
        ],
        's3' => [
            'access_key_id' => env('FORTUNE_VOICE_S3_ACCESS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
            'secret_access_key' => env('FORTUNE_VOICE_S3_SECRET_ACCESS_KEY', env('AWS_SECRET_ACCESS_KEY')),
            'region' => env('FORTUNE_VOICE_S3_REGION', env('AWS_DEFAULT_REGION', 'ap-southeast-1')),
            'bucket' => env('FORTUNE_VOICE_S3_BUCKET', env('AWS_BUCKET')),
            'endpoint' => env('FORTUNE_VOICE_S3_ENDPOINT', env('AWS_ENDPOINT')),
            'public_url' => env('FORTUNE_VOICE_S3_PUBLIC_URL', env('AWS_URL')),
        ],
        'gcs' => [
            'credentials_path' => env('FORTUNE_VOICE_GCS_CREDENTIALS', env('GOOGLE_APPLICATION_CREDENTIALS', storage_path('app/firebase-credentials.json'))),
            'bucket' => env('FORTUNE_VOICE_GCS_BUCKET'),
            'public_url' => env('FORTUNE_VOICE_GCS_PUBLIC_URL'),
        ],
        'firebase' => [
            'credentials_path' => env('FORTUNE_VOICE_FIREBASE_CREDENTIALS', env('GOOGLE_APPLICATION_CREDENTIALS', storage_path('app/firebase-credentials.json'))),
            'bucket' => env('FORTUNE_VOICE_FIREBASE_BUCKET'),
            'public_url' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tracking / Shipping Provider API Keys
    |--------------------------------------------------------------------------
    |
    | API keys สำหรับเชื่อมต่อระบบติดตามพัสดุกับขนส่งชั้นนำของไทย
    | ตั้งค่าใน .env เมื่อต้องการเปิดใช้งาน realtime tracking
    |
    */

    'tracking' => [
        'thaipost_token' => env('TRACKING_THAIPOST_TOKEN', ''),
        'kerry_api_key' => env('TRACKING_KERRY_API_KEY', ''),
        'flash_api_key' => env('TRACKING_FLASH_API_KEY', ''),
        'jt_api_key' => env('TRACKING_JT_API_KEY', ''),
        'ninjavan_key' => env('TRACKING_NINJAVAN_KEY', ''),
        'scg_api_key' => env('TRACKING_SCG_API_KEY', ''),
        'best_api_key' => env('TRACKING_BEST_API_KEY', ''),
        'dhl_key' => env('TRACKING_DHL_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Juntra (จันทรา.online) server-to-server API
    |--------------------------------------------------------------------------
    |
    | server_client_ids: Passport client ids allowed to call /api/v1/juntra/server/*
    | with a client_credentials token (comma-separated env). Empty = accept only a
    | client whose redirect URI points at จันทรา.online (the SSO client).
    |
    */

    /*
    | TPIX TRADE — แจ้งทันทีเมื่อผล KYC ของสมาชิกที่เคยอนุญาตให้ TPIX อ่านผล (OAuth scope kyc) เปลี่ยน
    | ส่งแค่ sub (users.id) — TPIX ถามผลจริงกลับมาที่ /api/oauth/kyc ด้วย token ของสมาชิกคนนั้นเอง
    | secret ต้องตรงกับ THAIPROMPT_WEBHOOK_SECRET ฝั่ง TPIX · ว่าง = ปิด (TPIX ยังถามเองทุก 10 นาทีเหมือนเดิม)
    */
    'tpix_kyc_webhook' => [
        'url' => env('TPIX_KYC_WEBHOOK_URL', 'https://tpix.online/api/v1/kyc/thaiprompt/webhook'),
        'secret' => env('TPIX_KYC_WEBHOOK_SECRET'),
        // Passport client id ของ TPIX TRADE (prod = 3) — แจ้งเฉพาะสมาชิกที่มี token ของ client นี้
        'client_id' => env('TPIX_OAUTH_CLIENT_ID', '3'),
    ],

    /*
    |--------------------------------------------------------------------------
    | 🐝 ชุมชนรังไทยพร้อม — แจ้งให้ลบข้อมูลเมื่อสมาชิกลบบัญชี
    |--------------------------------------------------------------------------
    |
    | secret ต้องตรงกับ TP_WEBHOOK_SECRET ฝั่งรังไทยพร้อม (อย่างน้อย 32 ตัวอักษร) · ว่าง = ปิด
    |
    */

    'hive' => [
        'url' => env('HIVE_URL', 'https://tphive.thaiprompt.online'),
        'webhook_secret' => env('HIVE_WEBHOOK_SECRET'),
    ],

    'juntra' => [
        // เว็บแม่หมอจันทรา (โดเมนไทย จันทรา.online ในรูป punycode) — ปุ่ม/เมนู "ดูดวง" ทุกหน้าสาธารณะพาไปที่นี่
        'url' => rtrim((string) env('JUNTRA_URL', 'https://xn--82c4af5bzdj.online'), '/'),
        // ส่วนดูดวง/ไพ่ทาโรต์บนเว็บนี้ (/tarot/*, /horoscope/*) เด้งไปเว็บจันทราทั้งหมด — false = หน้าเดิมกลับมาทำงาน
        'redirect_fortune' => (bool) env('JUNTRA_REDIRECT_FORTUNE', true),
        // 🌳 (2026-12-21) ลิงก์ดูผังจากแชทชี้ทางลัด จันทรา.online/go/mlm (ตรวจว่าทางลัดขึ้นแล้วก่อนใช้) — false = ลิงก์ gateway เดิม
        'direct_network_links' => (bool) env('JUNTRA_DIRECT_NETWORK_LINKS', true),
        // 🧾 (2026-11-10) สลิปที่ส่งในแชทเพจ (โหมด web-only ไม่มีบิลค้าง) → ตรวจ SlipOK แล้วส่งต่อให้เว็บจันทราเติมกระเป๋า
        //    false = กลับไปแบบเดิม: เก็บรูปเป็นหลักฐาน + แจ้งแอดมิน (ไม่ยิง SlipOK)
        'chat_slip_relay' => (bool) env('JUNTRA_CHAT_SLIP_RELAY', true),
        // 🧾 (2026-11-24) ตรวจสลิปแล้ว "เก็บสิทธิ์" ให้ลูกค้าเลือกใช้ที่ไลน์หรือเว็บ (ใช้ได้ที่เดียว)
        //    false = เติมกระเป๋าเว็บอัตโนมัติแบบเดิม (สลิปที่เก็บสิทธิ์ไว้แล้วยังกดเลือกได้ตามปกติ)
        'chat_slip_choice' => (bool) env('JUNTRA_CHAT_SLIP_CHOICE', true),
        // token กดกริ่งเฉพาะทาง ต้องตรงกับ THAIPROMPT_CHAT_SLIP_PING_TOKEN ฝั่ง juntraweb (อย่างน้อย 32 ตัว)
        'chat_slip_ping_token' => env('JUNTRA_CHAT_SLIP_PING_TOKEN'),
        // 🧭 (2026-11-14) โหมดง่าย — หน้าวิซาร์ดทีละขั้นพร้อมเสียงบนเว็บจันทรา (path ล้วน เช่น /easy)
        //    ว่าง = ไม่แสดงปุ่ม "ให้แม่หมอพาทำ" ในแชท FB · เปิดหลังเว็บจันทรา deploy หน้า /easy แล้วเท่านั้น
        'easy_mode_path' => (string) env('JUNTRA_EASY_MODE_PATH', ''),
        'server_client_ids' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('JUNTRA_SERVER_CLIENT_IDS', ''))
        ), fn ($id) => $id !== '')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Telegram — แจ้งเตือนแอดมิน (ไม่ใช่บอทคุยลูกค้า)
    |--------------------------------------------------------------------------
    |
    | ใช้โดย App\Services\TelegramAlertService สำหรับเตือนเรื่องระบบ เช่น
    | รูปดวงรายวันสร้างไม่ได้ / เครดิต provider หมด
    |
    | token: ว่างไว้ได้ → ตกไปใช้ token ของบอทแม่หมอใน DB ให้อัตโนมัติ
    | chat_id: **จำเป็นเสมอ** — บอท Telegram ส่งหาคนที่ไม่เคยทักมันไม่ได้
    |          หา chat id: ทักบอท 1 ครั้ง แล้วเปิด
    |          https://api.telegram.org/bot<TOKEN>/getUpdates
    |
    */

    'telegram_alert' => [
        'token' => env('TELEGRAM_ALERT_BOT_TOKEN', ''),
        'chat_id' => env('TELEGRAM_ALERT_CHAT_ID', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | แอปไทยพร้อม แอดมิน — ใครส่งไฟล์รุ่นใหม่ขึ้นเว็บได้
    |--------------------------------------------------------------------------
    |
    | ตรวจด้วยใบรับรอง OIDC ของ GitHub Actions (App\Services\AdminApp\Release\GithubActionsIdentity)
    | ไม่มีรหัสลับ จึงไม่ต้องตั้ง .env · ย้าย repo ต้องแก้ทั้งชื่อและ repository_id
    |
    */

    'admin_app_release' => [
        'repository' => 'xjanova/thaipromptadminapp',
        'repository_id' => '1226199914',
        'audience' => 'thaiprompt-admin-app-release',
        'workflows' => ['release.yml', 'publish-website.yml'],
        'file_host' => 'release-assets.githubusercontent.com', // ที่ GitHub เก็บไฟล์ของ Release
    ],

];
