<?php

/**
 * Menu Configuration - V3 Menu System
 *
 * ╔══════════════════════════════════════════════════════════════════════════════╗
 * ║  🎯 SINGLE SOURCE OF TRUTH สำหรับเมนูทั้งหมดในระบบ                             ║
 * ║                                                                                ║
 * ║  ‼️  ถ้าจะเพิ่ม/แก้/ย้าย/ลบเมนู Admin/Seller/User → แก้ที่ไฟล์นี้เท่านั้น        ║
 * ║                                                                                ║
 * ║  ❌ ห้ามแก้ resources/views/components/arrow-x/sidebar-v3.blade.php            ║
 * ║     (Hardcoded menu ในนั้นเป็น dead code — ไม่ render)                          ║
 * ║                                                                                ║
 * ║  Flow:  config/menus.php → MenuService::getMenuForRole() → sidebar-v3 @foreach║
 * ║                                                                                ║
 * ║  หลัง edit ไฟล์นี้แล้ว:                                                         ║
 * ║    1. composer dump-autoload   (ไม่จำเป็น — config ไม่ต้อง autoload)            ║
 * ║    2. php artisan config:clear  (สำคัญ! Laravel cache config)                  ║
 * ║    3. php artisan view:clear    (ถ้า sidebar component ไม่ refresh)            ║
 * ╚══════════════════════════════════════════════════════════════════════════════╝
 *
 * ✅ Config-based approach (ไม่ใช้ database)
 * ✅ Theme-agnostic (รองรับทุก theme)
 * ✅ Feature-ready (รองรับ Feature Providers)
 * ✅ Permission-aware (กรองตาม permissions)
 *
 * @version 3.0.0
 *
 * @since 2025-11-15
 */

return [

    /*
    |--------------------------------------------------------------------------
    | Admin Menu Items
    |--------------------------------------------------------------------------
    |
    | เมนูสำหรับ Admin Dashboard
    | แสดงเมื่อ user มี role = 'admin'
    |
    */

    'admin' => [
        // 📘 (2026-11-11) เจ้าของสั่ง: แยกเมนูไว้บนสุด ระบายสีฟ้า FB — โพสต์ส่วนตัวที่ระบบเตรียมไว้วันละ 4 โพสต์
        [
            'id' => 'personal-posts',
            'label' => 'โพสต์เฟซบุ๊กส่วนตัว',
            'icon' => 'fab fa-facebook',
            'route' => 'admin.personal-posts.index',
            'order' => -1,
            'permissions' => [],
            'accent' => '#1877F2',
        ],

        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => 'fas fa-gauge-high',
            'route' => 'admin.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        [
            'id' => 'users',
            'label' => 'ผู้ใช้งาน',
            'icon' => 'fas fa-users',
            'route' => null,
            'order' => 1,
            'permissions' => [],
            'submenu' => [
                ['label' => 'รายชื่อผู้ใช้', 'route' => 'admin.users.index', 'icon' => 'fas fa-list'],
                ['label' => 'บทบาท (Roles)', 'route' => 'admin.roles.index', 'icon' => 'fas fa-user-shield'],
                // 🏪 (2026-09-25) SELLER-07: คิวอนุมัติคำขอเปิดร้านจากสมาชิกทั่วไป
            ],
        ],

        [
            'id' => 'kyc',
            'label' => 'ยืนยันตัวตน KYC',
            'icon' => 'fas fa-id-card',
            'route' => 'admin.kyc.index',
            'order' => 2,
            'permissions' => [],
        ],

        [
            'id' => 'tickets',
            'label' => 'Ticket Support',
            'icon' => 'fas fa-ticket',
            'route' => 'admin.tickets.index',
            'order' => 3,
            'permissions' => [],
        ],

        // =============================================
        // 🔑 (2026-11-04) Account AI Pools — key ของทุกผู้ให้บริการ AI รวมไว้ที่เดียว
        // เดิมหน้า ai-api-keys ไม่มีในเมนู ต้องกดลิงก์จากหน้าตั้งค่าดูดวงเข้าไป — เจ้าของขอให้ยกออกมาเป็นเมนูด้านนอก
        // =============================================
        [
            'id' => 'ai-account-pools',
            'label' => 'Account AI Pools',
            'icon' => 'fas fa-key',
            'route' => null,
            'order' => 49.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คีย์ AI ทั้งหมด (Pool)', 'route' => 'admin.ai-api-keys.index', 'icon' => 'fas fa-key', 'description' => 'เพิ่ม/ปิด/ทดสอบ key ของ Gemini, OpenAI, Claude, Groq ฯลฯ — ระบบหมุนใช้อัตโนมัติ'],
                ['label' => 'การใช้งาน & ค่าใช้จ่าย', 'route' => 'admin.ai-api-keys.usage-dashboard', 'icon' => 'fas fa-chart-line', 'description' => 'กราฟการใช้ token และค่าใช้จ่ายของแต่ละ key'],
                ['label' => 'Log การเรียก AI', 'route' => 'admin.ai-api-keys.logs', 'icon' => 'fas fa-clock-rotate-left', 'description' => 'ประวัติการเรียกแต่ละครั้ง สำเร็จ/ล้มเหลว'],
                ['label' => 'ElevenLabs (เสียงตัวละคร)', 'route' => 'admin.fortune.character-voices.index', 'icon' => 'fas fa-microphone', 'description' => 'key ElevenLabs + เลือกโมเดลเสียง (v4 / v4 Turbo / v3)'],
            ],
        ],

        [
            'id' => 'ai-bots',
            'label' => 'AI Bots & ผู้ช่วย',
            'icon' => 'fas fa-robot',
            'route' => null,
            'order' => 50,
            'permissions' => [],
            'submenu' => [
                ['label' => 'จัดการ AI Bots', 'route' => 'admin.ai-bots.index', 'icon' => 'fas fa-robot'],
                ['label' => 'AI Providers', 'route' => 'admin.ai-providers.index', 'icon' => 'fas fa-plug'],
                ['label' => 'AI Monitoring', 'route' => 'admin.ai-monitoring.index', 'icon' => 'fas fa-heartbeat'],
                ['label' => 'ผู้ให้บริการสร้างภาพ (AI Gen)', 'route' => 'admin.ai-gen.providers.index', 'icon' => 'fas fa-palette', 'description' => 'ใช้กับระบบโพสต์ดวงอัตโนมัติ'],
                ['label' => 'ตั้งค่า AI Gen', 'route' => 'admin.ai-gen.settings', 'icon' => 'fas fa-gear'],
                // Knowledge Bases - ต้องระบุ botId จึงไม่สามารถลิงก์ตรงได้ (removed)
            ],
        ],

        // ระบบบอทแชท - ย้ายไปที่เมนู user แล้ว (ไม่ใช่ admin route)

        [
            'id' => 'hotels',
            'label' => 'จัดการโรงแรม',
            'icon' => 'fas fa-hotel',
            'route' => null,
            'order' => 15,
            'permissions' => [],
            'submenu' => [
                ['label' => 'โรงแรมทั้งหมด', 'route' => 'admin.hotels.index', 'icon' => 'fas fa-building'],
                ['label' => 'การจองทั้งหมด', 'route' => 'admin.hotels.bookings.index', 'icon' => 'fas fa-calendar-check'],
                ['label' => 'สถิติการจอง', 'route' => 'admin.hotels.bookings.analytics', 'icon' => 'fas fa-chart-bar'],
                ['label' => 'จัดการรีวิว', 'route' => 'admin.hotels.reviews.index', 'icon' => 'fas fa-star'],
                ['label' => 'เจ้าของโรงแรม', 'route' => 'admin.hotel-owners.index', 'icon' => 'fas fa-user-tie'],
                ['label' => 'สิ่งอำนวยความสะดวก', 'route' => 'admin.hotels.facilities.index', 'icon' => 'fas fa-concierge-bell'],
                ['label' => 'โปรโมชั่นพิเศษ', 'route' => 'admin.hotels.special-offers.index', 'icon' => 'fas fa-gift'],
            ],
        ],

        [
            'id' => 'service-booking',
            'label' => 'จองบริการ (Service)',
            'icon' => 'fas fa-screwdriver-wrench',
            'route' => null,
            'order' => 16,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-purple-500 to-pink-500',
            'submenu' => [
                ['label' => 'Dashboard', 'route' => 'admin.service-bookings.index', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'หมวดหมู่บริการ', 'route' => 'admin.service-categories.index', 'icon' => 'fas fa-folder'],
                ['label' => 'จัดการบริการ', 'route' => 'admin.services.index', 'icon' => 'fas fa-screwdriver-wrench'],
                ['label' => 'ผู้ให้บริการ', 'route' => 'admin.service-providers.index', 'icon' => 'fas fa-user-gear', 'description' => 'จัดการผู้ให้บริการ'],
                ['label' => 'รายงานและสถิติ', 'route' => 'admin.service-bookings.analytics', 'icon' => 'fas fa-chart-line'],
                ['label' => 'ติดตาม GPS', 'route' => 'admin.gps-monitoring.index', 'icon' => 'fas fa-location-dot', 'description' => 'ตำแหน่งผู้ให้บริการระหว่างงาน'],
            ],
        ],

        [
            'id' => 'fresh-market',
            'label' => 'ตลาดสดไทยพร๊อม',
            'icon' => 'fas fa-store',
            'route' => null,
            'order' => 10,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-green-500 to-emerald-500',
            'submenu' => [
                ['label' => 'แดชบอร์ด', 'route' => 'admin.fresh-market.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'ตั้งค่าระบบ', 'route' => 'admin.fresh-market.settings', 'icon' => 'fas fa-gear'],
                ['label' => 'หมวดหมู่สินค้า', 'route' => 'admin.fresh-market.categories', 'icon' => 'fas fa-folder'],
                ['label' => 'ผู้ขาย', 'route' => 'admin.fresh-market.sellers', 'icon' => 'fas fa-store'],
                ['label' => 'รายการสินค้า', 'route' => 'admin.fresh-market.listings', 'icon' => 'fas fa-carrot'],
                ['label' => 'ออเดอร์', 'route' => 'admin.fresh-market.orders', 'icon' => 'fas fa-box'],
                ['label' => 'ค่าธรรมเนียม & GP', 'route' => 'admin.fresh-market.commissions', 'icon' => 'fas fa-percent'],
                ['label' => 'ทดสอบ LINE Bot', 'route' => 'admin.fresh-market.test-line', 'icon' => 'fas fa-robot'],
            ],
        ],

        // 🛵 (2026-09-25) ระบบไรเดอร์ — audit RIDER-24 / GAP-12: เดิมเข้าคิวอนุมัติได้ทางเดียวคือพิมพ์ URL เอง
        [
            'id' => 'riders',
            'label' => 'ไรเดอร์',
            'icon' => 'fas fa-motorcycle',
            'route' => null,
            'order' => 11,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-amber-500 to-orange-500',
            'submenu' => [
                ['label' => 'รออนุมัติ', 'route' => 'admin.riders.pending', 'icon' => 'fas fa-clock', 'description' => 'ใบสมัครไรเดอร์ที่รอตรวจเอกสาร'],
                ['label' => 'ไรเดอร์ทั้งหมด', 'route' => 'admin.riders.index', 'icon' => 'fas fa-motorcycle'],
                ['label' => 'งานไรเดอร์', 'route' => 'admin.rider-jobs.index', 'icon' => 'fas fa-box'],
                ['label' => 'มอนิเตอร์สด', 'route' => 'admin.riders.monitor', 'icon' => 'fas fa-tower-broadcast', 'description' => 'งานรอไรเดอร์ + ไรเดอร์ออนไลน์บนแผนที่ รีเฟรชทุก 15 วินาที'],
                ['label' => 'แผนที่ไรเดอร์', 'route' => 'admin.riders.map', 'icon' => 'fas fa-map-location-dot'],
                ['label' => 'สถิติงาน', 'route' => 'admin.rider-jobs.statistics', 'icon' => 'fas fa-chart-line'],
                ['label' => 'ตั้งค่าค่าส่ง', 'route' => 'admin.riders.settings', 'icon' => 'fas fa-gear', 'description' => 'ค่าส่ง ส่วนแบ่งไรเดอร์ การกระจายงาน COD GPS'],
                ['label' => 'รายงาน & แบน (ผู้ซื้อ/ร้าน/ไรเดอร์)', 'route' => 'admin.moderation.reports.index', 'icon' => 'fas fa-flag', 'description' => 'รายงานข้ามฝ่าย ตัดสิน ปลดคะแนน แบน และดูการบล็อกทั้งหมด'],
                ['label' => 'แชท & โทรระหว่างออเดอร์', 'route' => 'admin.order-chat.settings', 'icon' => 'fas fa-comments', 'description' => 'เปิด/ปิดแชท-โทรในระบบ วันเก็บรูป/เสียง เวลาโทรสูงสุด'],
            ],
        ],

        // 🎓 (2026-10-13) ห้องเรียน — อบรมผู้ขาย/ไรเดอร์/ผู้ซื้อ (วิดีโอ YouTube + แบบทดสอบ) → ป้าย "ผ่านการอบรม"
        // (2026-12-20) + หลักสูตรทั่วไป · หมวด · ตราสัญลักษณ์ · ใบประกาศ
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียน',
            'icon' => 'fas fa-graduation-cap',
            'route' => null,
            'order' => 5.85,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-blue-700 to-amber-500',
            'submenu' => [
                ['label' => 'คอร์สทั้งหมด', 'route' => 'admin.classroom.index', 'icon' => 'fas fa-book-open', 'description' => 'อบรมตามบทบาท + หลักสูตรทั่วไป'],
                ['label' => 'สร้างหลักสูตรใหม่', 'route' => 'admin.classroom.courses.create', 'icon' => 'fas fa-plus'],
                ['label' => 'หมวดหลักสูตร', 'route' => 'admin.classroom.categories.index', 'icon' => 'fas fa-folder'],
                ['label' => 'ตราสัญลักษณ์', 'route' => 'admin.classroom.badges.index', 'icon' => 'fas fa-medal'],
                ['label' => 'ใบประกาศ', 'route' => 'admin.classroom.certificates.index', 'icon' => 'fas fa-certificate'],
            ],
        ],

        [
            'id' => 'ecommerce',
            'label' => 'อีคอมเมิร์ซ',
            'icon' => 'fas fa-cart-shopping',
            'route' => null,
            'order' => 12,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แดชบอร์ด', 'route' => 'admin.ecommerce.dashboard', 'icon' => 'fas fa-tachometer-alt'],
                ['label' => 'สินค้าทั้งหมด', 'route' => 'admin.ecommerce.products.index', 'icon' => 'fas fa-box'],
                ['label' => 'นำเข้าจาก Lazada', 'route' => 'admin.ecommerce.lazada-import.form', 'icon' => 'fas fa-cloud-download-alt', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-blue-500 to-cyan-500'],
                ['label' => 'สินค้าที่ถูกบล็อก', 'route' => 'admin.ecommerce.products.blocked', 'icon' => 'fas fa-ban', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-red-500 to-orange-500'],
                ['label' => 'คำสั่งซื้อ', 'route' => 'admin.ecommerce.orders.index', 'icon' => 'fas fa-shopping-cart'],
                ['label' => 'รายงานยอดขาย', 'route' => 'admin.ecommerce.reports', 'icon' => 'fas fa-chart-column'],
                // 🎥 (2026-12-16) ไลฟ์สดขายของ — สวิตช์เปิด/ปิด, Cloudflare Stream, ค่าบริการส่งต่อ, สั่งจบไลฟ์
                ['label' => 'ไลฟ์สดขายของ', 'route' => 'admin.live.index', 'icon' => 'fas fa-video', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-red-500 to-orange-500', 'description' => 'เปิด/ปิดระบบ · Cloudflare Stream · ค่าบริการส่งต่อ · ไลฟ์ที่กำลังออกอากาศ'],
                // 🎁 (2026-12-19) ทิปไรเดอร์/ร้าน + ของขวัญไลฟ์สด — ค่าธรรมเนียม เพดาน แคตตาล็อกสติ๊กเกอร์ สมุดบัญชี
                ['label' => 'ทิป & สติ๊กเกอร์ของขวัญ', 'route' => 'admin.gifts.index', 'icon' => 'fas fa-gift', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-pink-500 to-amber-500', 'description' => 'ค่าธรรมเนียม · เพดานต่อครั้ง/ต่อวัน · แคตตาล็อกสติ๊กเกอร์ · ประวัติการส่ง'],
                // 🏅 (2026-12-20) ของแต่งเกียรติยศ — สีชื่อ/ป้าย/กรอบรูป ที่ซื้อมอบให้คนอื่น · ใครมีอะไร · เพิกถอน
                ['label' => 'ของแต่งเกียรติยศ', 'route' => 'admin.gifts.cosmetics.index', 'icon' => 'fas fa-crown', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-pink-500', 'description' => 'สีชื่อ · ป้ายข้างชื่อ · กรอบรูป · ราคา/วันใช้งาน · เพิกถอน'],
                ['label' => 'หมวดหมู่', 'route' => 'admin.ecommerce.categories.index', 'icon' => 'fas fa-tags'],
                ['label' => 'รีวิวสินค้า', 'route' => 'admin.ecommerce.reviews.index', 'icon' => 'fas fa-star'],
                // 🏪 (2026-09-25) GAP-12: ร้านค้า vendor / คำขอเปิดร้าน / ร้านแนะนำ / ตั้งค่าหน้าร้าน (เดิมเข้าได้แค่พิมพ์ URL)
                ['label' => 'ร้านค้าทั้งหมด', 'route' => 'admin.storefront.vendor-stores.index', 'icon' => 'fas fa-store'],
                ['label' => 'คำขอเปิดร้าน', 'route' => 'admin.seller-applications.index', 'icon' => 'fas fa-inbox'],
                ['label' => 'ร้านแนะนำหน้าแรก', 'route' => 'admin.featured-stores.index', 'icon' => 'fas fa-award'],
                ['label' => 'ตั้งค่าหน้าร้าน', 'route' => 'admin.storefront.index', 'icon' => 'fas fa-sliders'],
                ['label' => 'Official Shop', 'route' => 'admin.official-shop.dashboard', 'icon' => 'fas fa-crown', 'badge' => 'Premium', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-yellow-500'],
            ],
        ],

        [
            'id' => 'lazada-hub',
            'label' => 'Lazada Hub',
            'icon' => 'fas fa-bag-shopping',
            'route' => null,
            'order' => 13,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แดชบอร์ด', 'route' => 'admin.lazada-hub.dashboard', 'icon' => 'fas fa-gauge-high', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-orange-500 to-amber-500'],
                ['label' => 'การเชื่อมต่อ API', 'route' => 'admin.lazada-hub.connections.index', 'icon' => 'fas fa-plug'],
                ['label' => 'แคตตาล็อก', 'route' => 'admin.lazada-hub.catalog.index', 'icon' => 'fas fa-layer-group'],
                ['label' => 'นำเข้าสินค้า', 'route' => 'admin.lazada-hub.catalog.import', 'icon' => 'fas fa-cloud-download-alt'],
                ['label' => 'นำเข้าอัตโนมัติ', 'route' => 'admin.lazada-hub.auto-import.index', 'icon' => 'fas fa-robot', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-violet-500 to-purple-500'],
                ['label' => 'Flash Deals หน้าแรก', 'route' => 'admin.lazada-hub.flash-deals.index', 'icon' => 'fas fa-bolt', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-red-500 to-orange-500'],
                ['label' => 'แม่หมอเสนอสินค้า', 'route' => 'admin.lazada-hub.mu-offer.index', 'icon' => 'fas fa-basket-shopping', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-pink-500 to-rose-500'],
                ['label' => 'อนาไลติก', 'route' => 'admin.lazada-hub.analytics.index', 'icon' => 'fas fa-chart-line'],
                ['label' => 'บันทึกการคลิก', 'route' => 'admin.lazada-hub.analytics.clicks', 'icon' => 'fas fa-hand-pointer'],
                ['label' => 'ของที่ลูกค้าอยากได้', 'route' => 'admin.lazada-hub.wishes.index', 'icon' => 'fas fa-lightbulb', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-emerald-500 to-teal-500'],
            ],
        ],

        [
            'id' => 'eve-assistant',
            'label' => 'น้อง Eve ผู้ช่วย AI',
            'icon' => 'fas fa-comment-dots',
            'route' => null,
            'order' => 14,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ตั้งค่าน้อง Eve', 'route' => 'admin.eve.settings.index', 'icon' => 'fas fa-sliders', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-purple-500 to-pink-500'],
            ],
        ],

        [
            'id' => 'nfc-system',
            'label' => 'บัตร NFC',
            'icon' => 'fas fa-credit-card',
            'route' => null,
            'order' => 24,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-blue-500 to-purple-500',
            'submenu' => [
                ['label' => 'Dashboard', 'route' => 'admin.nfc.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'จัดการบัตร', 'route' => 'admin.nfc-cards.index', 'icon' => 'fas fa-id-card'],
                ['label' => 'ออกบัตรใหม่', 'route' => 'admin.nfc-cards.create', 'icon' => 'fas fa-plus'],
                ['label' => 'NFC Writer', 'route' => 'admin.nfc-cards.writer', 'icon' => 'fas fa-pen', 'badge' => 'NEW', 'badge_color' => 'bg-green-500'],
                ['label' => 'ธุรกรรมทั้งหมด', 'route' => 'admin.nfc.transactions', 'icon' => 'fas fa-right-left'],
                ['label' => 'ส่งออกข้อมูล', 'route' => 'admin.nfc-cards.export', 'icon' => 'fas fa-file-export'],
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'เครื่องอ่าน NFC', 'route' => 'admin.nfc-readers.index', 'icon' => 'fas fa-tower-broadcast'],
            ],
        ],

        // =============================================
        // 📱 SMS Payment Checker - ระบบตรวจสอบ SMS ชำระเงินอัตโนมัติ
        // =============================================
        [
            'id' => 'sms-payment',
            'label' => 'SMS Payment',
            'icon' => 'fas fa-comment-sms',
            'route' => null,
            'order' => 21,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-green-500 to-emerald-500',
            'submenu' => [
                ['label' => 'Dashboard', 'route' => 'admin.smschecker.index', 'icon' => 'fas fa-gauge-high', 'description' => 'ภาพรวมระบบ SMS Payment'],
                ['label' => 'ตั้งค่าการเชื่อมต่อ', 'route' => 'admin.smschecker.settings', 'icon' => 'fas fa-gear', 'description' => 'การตั้งค่าและคู่มือเชื่อมต่อ'],
                ['label' => 'อุปกรณ์', 'route' => 'admin.smschecker.devices', 'icon' => 'fas fa-mobile-screen', 'description' => 'จัดการอุปกรณ์ Android'],
                ['label' => 'SMS Notifications', 'route' => 'admin.smschecker.notifications', 'icon' => 'fas fa-comment-sms', 'description' => 'ประวัติ SMS ที่ได้รับ'],
                ['label' => 'รอตรวจสอบ', 'route' => 'admin.smschecker.pending-orders', 'icon' => 'fas fa-clock', 'description' => 'คำสั่งซื้อรอยืนยันการชำระเงิน'],
            ],
        ],

        [
            'id' => 'wallet-thb',
            'label' => 'กระเป๋าเงิน THB',
            'icon' => 'fas fa-wallet',
            'route' => null,
            'order' => 20,
            'permissions' => [],
            'submenu' => [
                // (2026-11-04) เดิมป้าย "กระเป๋าเงินทั้งหมด" ชี้ไปกระเป๋าของแอดมินเอง — แก้ป้ายให้ตรง + เพิ่มทางเข้าหน้าจัดการกระเป๋าผู้ใช้
                ['label' => 'จัดการกระเป๋าผู้ใช้', 'route' => 'admin.wallet.all', 'icon' => 'fas fa-users-cog', 'description' => 'ค้นหากระเป๋า · เติม/หัก/คืนเงิน/ย้อนรายการ/โอนโดยแอดมิน'],
                ['label' => 'ประวัติปรับยอดโดยแอดมิน', 'route' => 'admin.wallet.adjustments', 'icon' => 'fas fa-clipboard-list', 'description' => 'ใครทำ · เมื่อไร · ยอดก่อน/หลัง · เหตุผล'],
                ['label' => 'กระเป๋าของฉัน (แอดมิน)', 'route' => 'admin.wallet.index', 'icon' => 'fas fa-wallet'],
                ['label' => 'ประวัติธุรกรรม', 'route' => 'admin.wallet.transactions', 'icon' => 'fas fa-history'],
                ['label' => 'คำขอถอนเงิน', 'route' => 'admin.withdrawals.pending', 'icon' => 'fas fa-clock'],
                ['label' => 'ประวัติการถอน', 'route' => 'admin.withdrawals.index', 'icon' => 'fas fa-money-bill-wave'],
                ['label' => 'สลิปเติมเงินรอตรวจ', 'route' => 'admin.wallet-topup-slips.index', 'icon' => 'fas fa-receipt', 'description' => 'โอนธนาคาร + แนบสลิป ที่ SlipOK ตรวจเองไม่ได้ · อนุมัติ/ปฏิเสธ/ตรวจซ้ำ · ยอดโอนเกิน'],
                ['label' => 'ยืนยันบัญชีรับเงิน', 'route' => 'admin.payout-accounts.index', 'icon' => 'fas fa-user-check', 'description' => 'ตรวจรูปหน้าสมุดบัญชีก่อนให้ถอนเงิน · เทียบชื่อกับ KYC'],
                ['label' => 'โอนเงินถอนผ่าน SCB', 'route' => 'admin.bank-payout.index', 'icon' => 'fas fa-university', 'description' => 'กรอก API SCB · โอนอัตโนมัติหลังอนุมัติ · ดูผลการโอนล่าสุด'],
                ['label' => 'ตั้งค่า Payment Gateway', 'route' => 'admin.payment-gateways.index', 'icon' => 'fas fa-credit-card'],
                ['label' => 'รับชำระด้วยเหรียญ TPIX', 'route' => 'admin.tpix-pay.index', 'icon' => 'fas fa-coins', 'description' => 'กระเป๋ารับเงิน · ราคาจริงจาก TPIX DEX · รายการชำระบนเชน 4289'],
                ['label' => 'รายงาน TPIX', 'route' => 'admin.tpix-pay.reports', 'icon' => 'fas fa-chart-line', 'description' => 'ยอดรับรายวัน · ราคา/สภาพคล่องพูล · ผู้จ่ายสูงสุด · ส่งออก CSV'],
                ['label' => 'บัญชีธนาคาร', 'route' => 'admin.payment-bank-accounts.index', 'icon' => 'fas fa-university', 'description' => 'จัดการบัญชีธนาคารรับชำระเงิน + PromptPay + SMS Checker'],
                ['label' => 'ตั้งค่ากระเป๋าเงิน', 'route' => 'admin.wallet-settings.index', 'icon' => 'fas fa-cog'],
                ['label' => 'ตั้งค่า Cashback', 'route' => 'admin.cashback.index', 'icon' => 'fas fa-percentage'],
            ],
        ],

        [
            'id' => 'wallet-crypto',
            'label' => 'กระเป๋าคริปโต',
            'icon' => 'fab fa-bitcoin',
            'route' => null,
            'order' => 23,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แดชบอร์ด', 'route' => 'admin.crypto.dashboard', 'icon' => 'fas fa-tachometer-alt'],
                ['label' => 'จัดการ Wallets', 'route' => 'admin.crypto.wallets', 'icon' => 'fas fa-wallet'],
                ['label' => 'ธุรกรรม', 'route' => 'admin.crypto.transactions', 'icon' => 'fas fa-exchange-alt'],
                ['label' => 'คำขอถอน', 'route' => 'admin.crypto.withdrawals', 'icon' => 'fas fa-arrow-circle-up'],
                ['label' => 'คิวถอน TPIX', 'route' => 'admin.tpix.withdrawals.index', 'icon' => 'fas fa-coins', 'description' => 'บันทึก tx hash หลังโอนเหรียญ · ปฏิเสธพร้อมคืนยอด'],
                ['label' => 'จัดการเหรียญ/สกุลเงิน', 'route' => 'admin.crypto.currencies', 'icon' => 'fas fa-coins'],
                ['label' => 'ตั้งค่าคริปโต', 'route' => 'admin.crypto.settings', 'icon' => 'fas fa-sliders-h'],
            ],
        ],

        // =============================================
        // 💼 Platform Finance - กระเป๋าเงินพิเศษของแพลตฟอร์ม
        // =============================================
        [
            'id' => 'platform-finance',
            'label' => 'การเงินแพลตฟอร์ม',
            'icon' => 'fas fa-briefcase',
            'route' => null,
            'order' => 22,
            'permissions' => [],
            'badge' => 'ADMIN',
            'badge_color' => 'bg-gradient-to-r from-emerald-500 to-teal-500',
            'submenu' => [
                ['label' => 'ส่วนแบ่งรายได้ & GP', 'route' => 'admin.pricing.settings', 'icon' => 'fas fa-percent', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-yellow-500', 'description' => 'โปรฯ GP ฟรี · GP ร้านค้า/ตลาดสด · ส่วนแบ่งไรเดอร์ · VAT · ตัวจำลองการแบ่งเงิน'],
                ['label' => 'คำขอใบกำกับภาษี', 'route' => 'admin.tax-invoices.index', 'icon' => 'fas fa-file-invoice', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-yellow-500', 'description' => 'ร้านที่จด VAT ขอเอกสาร VAT ที่แพลตฟอร์มชำระแทนแล้ว · ตรวจ/ออกเลขที่เอกสาร'],
                ['label' => 'แบ่ง GP ผู้บริหาร', 'route' => 'admin.pricing.gp-split', 'icon' => 'fas fa-sitemap', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-yellow-500', 'description' => 'ตั้งสัดส่วน GP ของแพลตฟอร์ม · CEO · คีย์แมน · ผังผู้บริหาร · ประวัติส่วนแบ่ง · กระเป๋ากลาง'],
                ['label' => 'รายได้แพลตฟอร์ม', 'route' => 'admin.platform-revenue.index', 'icon' => 'fas fa-chart-line', 'description' => 'ดูรายได้ Platform Fee, VAT, กองทุนสายงาน'],
                ['label' => 'กระเป๋าเงินแพลตฟอร์ม', 'route' => 'admin.platform-revenue.wallets.index', 'icon' => 'fas fa-wallet', 'description' => 'ดูยอดเงินใน Platform Wallets'],
                ['label' => 'ธุรกรรมแพลตฟอร์ม', 'route' => 'admin.platform-revenue.transactions', 'icon' => 'fas fa-right-left', 'description' => 'ประวัติการเงินเข้า-ออก'],
                ['label' => 'รายงานการเงิน', 'route' => 'admin.platform-revenue.reports', 'icon' => 'fas fa-file-lines', 'description' => 'รายงานรายได้รายวัน/เดือน'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าพักเงินผู้ขาย', 'route' => 'admin.platform-revenue.payouts.settings', 'icon' => 'fas fa-gear', 'description' => 'ระยะพักเงิน (holding days) ก่อนรายได้ผู้ขายเข้ากระเป๋า · คำขอถอนเงินอยู่ที่เมนูประวัติการถอน'],
                ['label' => 'จัดการหนี้สิน', 'route' => 'admin.platform-revenue.debts.index', 'icon' => 'fas fa-file-invoice-dollar', 'description' => 'ติดตามหนี้ที่ต้องเรียกคืน'],
                ['label' => 'HD Wallets', 'route' => 'admin.crypto.hd-wallets.index', 'icon' => 'fas fa-key', 'description' => 'Hierarchical Deterministic'],
            ],
        ],

        [
            'id' => 'email',
            'label' => 'จัดการอีเมล',
            'icon' => 'fas fa-envelope',
            'route' => 'admin.email.index',
            'order' => 52,
            'permissions' => [],
            'submenu' => [
                ['label' => 'Dashboard', 'route' => 'admin.email.index', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'เทมเพลต', 'route' => 'admin.email.templates.index', 'icon' => 'fas fa-file-lines'],
                ['label' => 'ผู้ให้บริการ', 'route' => 'admin.email.providers', 'icon' => 'fas fa-server'],
                ['label' => 'ประวัติการส่ง', 'route' => 'admin.email.logs', 'icon' => 'fas fa-clock-rotate-left'],
            ],
        ],

        [
            'id' => 'line-oa',
            'label' => 'LINE OA & AI',
            'icon' => 'fab fa-line',
            'route' => null,
            'order' => 51,
            'permissions' => [],
            'badge' => 'PRO',
            'badge_color' => 'bg-gradient-to-r from-green-500 to-emerald-500',
            'submenu' => [
                // ═══════════════════════════════════════
                // 🎯 Dashboard & Settings
                // ═══════════════════════════════════════
                ['label' => 'ตั้งค่า LINE OA', 'route' => 'admin.line-oa.index', 'icon' => 'fas fa-gear', 'description' => 'Access Token, Webhook, Config'],
                ['label' => '---', 'route' => null], // Divider

                // ═══════════════════════════════════════
                // 💬 AI Chat Bot
                // ═══════════════════════════════════════
                ['label' => 'AI Chat Bot', 'route' => 'admin.line-bot.ai.index', 'icon' => 'fas fa-robot', 'description' => 'AI Settings & Conversations'],
                ['label' => 'Rich Menus', 'route' => 'admin.line-bot.rich-menu.index', 'icon' => 'fas fa-table-cells-large', 'description' => 'จัดการเมนูด่วน LINE'],                ['label' => '---', 'route' => null], // Divider

                // ═══════════════════════════════════════
                // 🤖 Keywords & Automation
                // ═══════════════════════════════════════
                ['label' => 'Hybrid Bot Keywords', 'route' => 'admin.line-bot.keywords.index', 'icon' => 'fas fa-tags', 'description' => 'คีย์เวิร์ดอัตโนมัติ'],
                ['label' => '› Activity Logs', 'route' => 'admin.line-bot.keywords.activity.index', 'icon' => 'fas fa-clock-rotate-left'],                ['label' => '---', 'route' => null], // Divider

                // ═══════════════════════════════════════
                // 📢 Broadcast
                // ═══════════════════════════════════════
                ['label' => 'Broadcast', 'route' => 'admin.line-bot.broadcast.index', 'icon' => 'fas fa-bullhorn', 'description' => 'ส่งข้อความแบบรอบ'],
            ],
        ],

        [
            'id' => 'mlm',
            'label' => 'ระบบสายงาน',
            'icon' => 'fas fa-sitemap',
            'route' => null,
            'order' => 30,
            'permissions' => [],
            'submenu' => [
                ['label' => 'Dashboard', 'route' => 'admin.mlm.reports.dashboard', 'icon' => 'fas fa-chart-pie', 'description' => 'ระดับสมาชิก · ผังผู้บริโภค (PV) · ผังผู้บริหาร (GP)'],
                // CEO / คีย์แมน = ตำแหน่งที่แอดมินแต่งตั้ง (ตั้งในหน้าแบ่งค่า GP) — ให้หาเจอจากกลุ่ม MLM ด้วย
                // หนังสือแต่งตั้ง + ใบประกาศผู้จัดการเขต — เฉพาะซูเปอร์แอดมิน (และไอดี CEO) · หน้าอยู่ในพื้นที่สมาชิก
                ['label' => 'แต่งตั้งผู้จัดการเขต', 'route' => 'user.zone-appointments.index', 'icon' => 'fas fa-certificate', 'description' => 'ออกหนังสือแต่งตั้ง · ใบประกาศ · ลิงก์ตรวจสอบออนไลน์', 'condition' => 'canIssueZoneAppointments', 'strict_condition' => true],
                ['label' => 'CEO · คีย์แมน · แบ่ง GP', 'route' => 'admin.pricing.gp-split', 'icon' => 'fas fa-user-tie', 'description' => 'ตั้ง CEO · คีย์แมน · รากกลางผังผู้บริหาร · % ต่อชั้น'],
                ['label' => 'สมาชิก · ตั้งระดับสมาชิก', 'route' => 'admin.mlm.members.index', 'icon' => 'fas fa-users-cog', 'description' => 'ผู้บริโภค / นักธุรกิจ · เลื่อนระดับ · ย้ายแม่ในผังผู้บริหาร'],
                // สองผังแยกกัน (บอสสั่ง 2026-12-17) — ใบไม้ = ผังผู้บริโภค PV · มงกุฎ = ผังผู้บริหาร GP
                ['label' => 'ผังผู้บริโภค (PV)', 'route' => 'admin.mlm.genealogy.index', 'icon' => 'fas fa-leaf', 'description' => 'คอมจากคะแนน PV 5 ชั้น · ผังหลัก · ผังงาน · สายเลือด'],
                ['label' => 'ผังผู้บริหาร', 'route' => 'admin.mlm.genealogy.management', 'icon' => 'fas fa-crown', 'description' => 'นักธุรกิจ · ค่าบริหารสายงานจาก GP 20 ชั้น'],
                ['label' => 'คอมมิชชั่น PV', 'route' => 'admin.mlm.commissions.index', 'icon' => 'fas fa-money-bill-wave'],
                ['label' => 'Product PV', 'route' => 'admin.mlm.product-pv.index', 'icon' => 'fas fa-tags'],
                // ชื่อเดิม "ระดับสมาชิก" ชนกับระดับใหม่ (ผู้บริโภค/นักธุรกิจ/คีย์แมน/CEO) → เรียกว่า "ยศ"
                ['label' => 'ยศสมาชิก (Ranks)', 'route' => 'admin.ranks.index', 'icon' => 'fas fa-medal'],
                ['label' => 'ผู้มุ่งหวัง (Prospects)', 'route' => 'admin.mlm-prospects.index', 'icon' => 'fas fa-user-plus'],
                ['label' => 'เครื่องคิดเลขคอม PV', 'route' => 'admin.mlm.calculator', 'icon' => 'fas fa-calculator'],
                // (2026-12-18) เอาออก: แผน MLM (ใช้แผนเดียว → หน้าตั้งค่า) · รายงาน (ตัวเลขปลอม → แดชบอร์ด) · ตัวอย่าง Placement (Binary ล้วน)
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'โอนย้ายทีม', 'route' => 'admin.team-transfer.index', 'icon' => 'fas fa-exchange-alt', 'description' => 'ย้ายสายงาน'],
                ['label' => '↔️ ย้ายทีมโดยตรง', 'route' => 'admin.team-transfer.direct', 'icon' => 'fas fa-random', 'description' => 'ย้ายทีมแบบตรง'],
                ['label' => 'แม่แบบรับสมัคร', 'route' => 'admin.recruit-templates.index', 'icon' => 'fas fa-file-alt', 'description' => 'Templates สำหรับรับสมาชิก'],
                ['label' => 'ตั้งค่าสายงาน', 'route' => 'admin.mlm.settings.index', 'icon' => 'fas fa-cogs'],
                ['label' => 'การเลื่อนยศ', 'route' => 'admin.ranks.promotions.index', 'icon' => 'fas fa-arrow-up', 'description' => 'คำขอเลื่อนยศ (ไม่ใช่ระดับผู้บริโภค/นักธุรกิจ)'],
            ],
        ],

        [
            'id' => 'notifications',
            'label' => 'การแจ้งเตือน',
            'icon' => 'fas fa-bell',
            'route' => null,
            'order' => 53,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ส่งการแจ้งเตือน', 'route' => 'admin.notifications.create', 'icon' => 'fas fa-paper-plane'],
                ['label' => 'ประวัติ', 'route' => 'admin.notifications.index', 'icon' => 'fas fa-history'],
                ['label' => 'เทมเพลต', 'route' => 'admin.notification-templates.index', 'icon' => 'fas fa-file-alt'],
                ['label' => 'สถิติ', 'route' => 'admin.notifications.statistics', 'icon' => 'fas fa-chart-pie'],
            ],
        ],

        [
            'id' => 'security',
            'label' => 'ความปลอดภัย',
            'icon' => 'fas fa-shield-halved',
            'route' => null,
            'order' => 61,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.security.index', 'icon' => 'fas fa-shield-alt'],
                ['label' => 'Threat Intelligence', 'route' => 'admin.security.threat-intelligence', 'icon' => 'fas fa-bug'],
                ['label' => 'Analytics', 'route' => 'admin.security.analytics', 'icon' => 'fas fa-chart-line'],
                ['label' => 'ตั้งค่า OTP', 'route' => 'admin.otp.settings', 'icon' => 'fas fa-mobile-alt'],
                ['label' => 'ตั้งค่า 2FA', 'route' => 'admin.two-factor.settings', 'icon' => 'fas fa-key'],
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'ป้องกันการละเมิด', 'route' => 'admin.anti-abuse.dashboard', 'icon' => 'fas fa-user-shield', 'description' => 'Anti-Abuse System'],
                ['label' => 'รายงาน & แบน ข้ามฝ่าย', 'route' => 'admin.moderation.reports.index', 'icon' => 'fas fa-flag', 'description' => 'ผู้ซื้อ · ร้าน · ไรเดอร์ รายงาน/บล็อก/แบนกัน'],
            ],
        ],

        [
            'id' => 'analytics',
            'label' => 'Analytics & SEO',
            'icon' => 'fas fa-chart-column',
            'route' => null,
            'order' => 60,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-blue-500 to-cyan-500',
            'submenu' => [
                ['label' => 'ภาพรวมระบบ', 'route' => 'admin.analytics.index', 'icon' => 'fas fa-gauge-high', 'description' => 'System Analytics'],
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'สถิติการเข้าชม', 'route' => 'admin.analytics.page-views.index', 'icon' => 'fas fa-eye', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-green-500 to-emerald-500', 'description' => 'Page Views Analytics'],
                ['label' => '› Real-time', 'route' => 'admin.analytics.page-views.realtime', 'icon' => 'fas fa-bolt', 'description' => 'ดูการเข้าชมแบบเรียลไทม์'],
                ['label' => '› หน้าทั้งหมด', 'route' => 'admin.analytics.page-views.pages', 'icon' => 'fas fa-file-lines', 'description' => 'รายละเอียดแต่ละหน้า'],
                ['label' => '› Traffic Sources', 'route' => 'admin.analytics.page-views.sources', 'icon' => 'fas fa-link', 'description' => 'แหล่งที่มาของผู้เยี่ยมชม'],
                ['label' => '› อุปกรณ์', 'route' => 'admin.analytics.page-views.devices', 'icon' => 'fas fa-mobile-screen', 'description' => 'สถิติตามอุปกรณ์/Browser'],
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'SEO Settings', 'route' => 'admin.seo.index', 'icon' => 'fas fa-magnifying-glass', 'description' => 'ตั้งค่า Meta Tags และ SEO'],
            ],
        ],

        // =============================================
        // 🔮 ระบบดูดวง Multi-Channel - Fortune Telling
        // =============================================
        [
            'id' => 'fortune-telling',
            'label' => 'ระบบดูดวง',
            'icon' => 'fas fa-wand-magic-sparkles',
            'route' => null,
            'order' => 40,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-purple-500 to-indigo-600',
            'submenu' => [
                // ═══ งานประจำวัน — สิ่งที่แอดมินเปิดทุกวัน ═══
                ['label' => 'ศูนย์รวมบิลดูดวง', 'route' => 'admin.fortune.bills.index', 'icon' => 'fas fa-receipt', 'description' => 'บิลทุกแพคเกจ ทุกช่องทาง ที่เดียว — Deep 39 / Celtic 99 / ฟรี · กรอง Facebook-LINE · ยืนยัน/ยกเลิก/อนุมัติ/คืนเงิน ครบในหน้าเดียว'],
                ['label' => 'Dashboard', 'route' => 'admin.fortune.dashboard', 'icon' => 'fas fa-gauge-high', 'description' => 'สถิติภาพรวม กราฟ รายได้'],
                ['label' => 'ยอดเข้าห้องแม่หมอ (FB → เว็บ)', 'route' => 'admin.fortune.web-funnel.index', 'icon' => 'fas fa-filter', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-indigo-500 to-purple-600', 'description' => 'ลูกค้าจากแชทเพจ ได้กล่องลิงก์ → แตะเข้าเว็บ → คุยกับแม่หมอ → ซื้อคำทำนาย นับทีละขั้น รายวัน แยกสาขา'],
                ['label' => 'เทคโอเวอร์ (แม่หมอคุยเอง)', 'route' => 'admin.fortune.takeover.index', 'icon' => 'fas fa-headset', 'description' => 'หยุด AI ให้แม่หมอ/แอดมินคุยเอง — LINE + Facebook'],
                ['label' => 'คำถามรอตอบ', 'route' => 'admin.fortune.saved-questions.index', 'icon' => 'fas fa-circle-question', 'description' => 'คำถามที่ AI ตอบไม่ได้ รอแอดมินตอบกลับ'],
                ['label' => 'ผู้ใช้ดูดวง', 'route' => 'admin.fortune.users.index', 'icon' => 'fas fa-users', 'description' => 'จัดการผู้ใช้ที่เคยดูดวง ส่งข้อความ เพิ่มเครดิต'],
                ['label' => 'บุคลิกลูกค้า (RPG)', 'route' => 'admin.fortune.personas.index', 'icon' => 'fas fa-masks-theater', 'description' => 'ระบบจดจำบุคลิกลูกค้า — RPG card, radar chart, level, rarity tier'],
                ['label' => 'ระบบคุก (แบน user)', 'route' => 'admin.fortune.bans.index', 'icon' => 'fas fa-ban', 'description' => 'แบน user ไม่ให้บอทคุยด้วย (สแปม/ก่อกวน) — แอดมินยังคุยผ่าน Inbox ได้'],
                ['label' => 'คอมเมนต์แปะลิงก์ (บล็อกอัตโนมัติ)', 'route' => 'admin.fortune.comment-link-blocks.index', 'icon' => 'fas fa-link-slash', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-red-500 to-orange-500', 'description' => 'บอทเจอลิงก์ในคอมเมนต์ → บล็อกคนโพสต์ทันที + รวมลิงก์ตำแหน่งคอมเมนต์ให้แอดมินกดไปลบเอง · ปลดบล็อกได้ถ้าพลาด'],
                ['label' => 'ประวัติตรวจสลิป (SlipOK)', 'route' => 'admin.fortune.slip-logs.index', 'icon' => 'fas fa-clock-rotate-left', 'description' => 'ประวัติการตรวจสลิปทุกครั้ง — ส่งไปเช็คจริงไหม / สลิปซ้ำไหม / บิลไหน + กรอง'],
                ['label' => 'Emergency Recover (Celtic)', 'route' => 'admin.fortune.celtic-cross.emergency-recover', 'icon' => 'fas fa-triangle-exclamation', 'description' => 'กู้บิล Celtic ด่วน — ใส่เลขบิลแล้วระบบ re-push prompt ทันที'],
                ['label' => 'Debug Tools', 'route' => 'admin.fortune.debug-tools.index', 'icon' => 'fas fa-bug', 'description' => 'Tail laravel.log + ทดสอบ AI sync + สลับแพ็กเกจบิล 39/99'],
                ['label' => '---', 'route' => null],
                // ═══ เงิน & สายงาน ═══
                ['label' => 'ภาพรวมคอมมิชชั่น', 'route' => 'admin.fortune.commissions.index', 'icon' => 'fas fa-chart-line', 'description' => 'สถิติคอมมิชชั่นดูดวง L1/L2'],
                ['label' => 'จัดการคอมมิชชั่น', 'route' => 'admin.fortune.commissions.manage', 'icon' => 'fas fa-coins', 'description' => 'อนุมัติ ปฏิเสธ จ่ายเงิน ปรับจำนวน'],
                ['label' => 'ผังสายงานดูดวง', 'route' => 'admin.fortune.referral-tree.index', 'icon' => 'fas fa-sitemap', 'description' => 'ดูโครงสร้างสายงาน L1/L2'],
                ['label' => 'เครดิตฟรีรายคน', 'route' => 'admin.fortune.credits.index', 'icon' => 'fas fa-gift', 'description' => 'เพิ่ม/รีเซ็ตเครดิตดูฟรีเป็นรายคน'],
                ['label' => '---', 'route' => null],
                // ═══ คอนเทนต์ & การตลาดอัตโนมัติ ═══
                ['label' => 'การตลาดอัตโนมัติ', 'route' => 'admin.fortune.marketing.index', 'icon' => 'fas fa-bullhorn', 'description' => 'AI สร้างข้อความ + ตั้งเวลาส่งอัตโนมัติ'],
                ['label' => 'ดวงรายวันอัตโนมัติ', 'route' => 'admin.fortune.horoscope.index', 'icon' => 'fas fa-sun', 'description' => 'AI สร้างดวง 7 วันเกิด + โพส FB/LINE อัตโนมัติ'],
                ['label' => 'คอนเทนต์สายมูอัตโนมัติ', 'route' => 'admin.fortune.mystic.index', 'icon' => 'fas fa-moon', 'description' => 'โพส FB อัตโนมัติ — สายมู/แก้เคล็ด/ปัญหาชีวิต/สิ่งลี้ลับ'],
                ['label' => 'แคมเปญคอนเทนต์อัตโนมัติ', 'route' => 'admin.fortune.content-campaigns.index', 'icon' => 'fas fa-calendar-days', 'description' => 'โพส FB หลายแคมเปญอิสระ คนละเวลา คนละเรื่อง'],
                ['label' => 'แบนเนอร์ DM', 'route' => 'admin.fortune.banners.index', 'icon' => 'fas fa-image', 'description' => 'อัพโหลด/จัดการแบนเนอร์ที่ส่งให้ลูกค้าใน DM (reaction/comment/welcome)'],
                ['label' => 'ข้อความชวนดูดวง (สุ่ม)', 'route' => 'admin.fortune.invite-messages.index', 'icon' => 'fas fa-envelope-open-text', 'description' => 'คลังข้อความเชิญชวนแบบเนียน — ส่งแทนรูปเมื่อลูกค้าได้รูปในสัปดาห์นี้แล้ว'],
                ['label' => 'Payment Banner (QR+ธนาคาร)', 'route' => 'admin.fortune.payment-banner.index', 'icon' => 'fas fa-qrcode', 'description' => 'ฝัง Dynamic QR ใน banner ธนาคาร — anti-FB-detection + SMS checker จับคู่ได้'],
                ['label' => '---', 'route' => null],
                // ═══ ⚙️ ตั้งค่า — ตั้งครั้งเดียวแล้วแทบไม่แตะ (แยกออกจากงานประจำวันชัดเจน) ═══
                ['label' => 'ตั้งค่าระบบดูดวง', 'route' => 'admin.fortune.settings.index', 'icon' => 'fas fa-gear', 'description' => 'ตั้งค่า Facebook, AI, ระบบ Freemium'],
                ['label' => 'ตั้งค่า Celtic Cross (99฿)', 'route' => 'admin.fortune.celtic-cross.index', 'icon' => 'fas fa-clover', 'description' => 'toggle, ราคา, prompt, กติกา/รหัสเสียง — รายการบิลย้ายไปศูนย์รวมบิลแล้ว'],
                ['label' => 'สาขา / เพจแม่หมอ', 'route' => 'admin.fortune.pages.index', 'icon' => 'fas fa-store', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-orange-500', 'description' => 'เพิ่มเพจแม่หมอหลายเพจแบบระบบสาขา — แต่ละเพจมี token/แบรนด์/ราคาของตัวเอง และบิลจะรู้ว่ามาจากเพจไหน'],
                // 🔁 (2026-11-07) รีโพสจากเพจหลักลงเพจสาขาอัตโนมัติ — ตารางเหลื่อมเวลา
                ['label' => 'รีโพสลงเพจสาขา', 'route' => 'admin.fortune.reposts.index', 'icon' => 'fas fa-retweet', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-orange-500', 'description' => 'เอาโพสของเพจหลักไปลงเพจสาขาอัตโนมัติ เวลาเหลื่อมกัน (เช่น +30 นาที) ไม่ซ้ำกับเพจหลักในวันเดียวกัน — เปิด/ปิดรายสาขา'],
                // 🔎 (2026-09-19) เจ้าของหาหน้าตั้งค่า Telegram ไม่เจอ — หน้ามีมาตั้งแต่ v4.0.486
                //    แต่ป้าย/คำอธิบายยังเขียนแค่ FB+LINE ⇒ กวาดสายตาหาเท่าไหร่ก็ไม่เจอ
                //    บทเรียน: เพิ่มช่องทางใหม่ในหน้าเดิม ต้องแก้ป้ายเมนูด้วย ไม่งั้นของที่ทำเสร็จแล้วเหมือนไม่มี
                ['label' => 'ช่องทางรับข้อความ (FB / LINE / Telegram)', 'route' => 'admin.fortune.channels.index', 'icon' => 'fas fa-inbox', 'description' => 'Facebook Messenger, LINE Official Account, Telegram — ใส่ Bot Token, ตั้ง Webhook, ทดสอบส่ง'],
                ['label' => 'หมวดหมู่การทำนาย', 'route' => 'admin.fortune.categories.index', 'icon' => 'fas fa-folder', 'description' => 'ความรัก, การเงิน, สุขภาพ'],
                ['label' => 'กติกาก่อนจองคิว', 'route' => 'admin.fortune.consent.index', 'icon' => 'fas fa-file-signature', 'description' => 'แก้ข้อความกติกา + คลังรูปเตือน เด้งให้ลูกค้ายืนยันก่อนออก QR ค่าครู'],
                ['label' => 'เทมเพลตตอบกลับ', 'route' => 'admin.fortune.response-templates.index', 'icon' => 'fas fa-reply', 'description' => 'จัดการเทมเพลตคำตอบ รูปภาพ QR Code'],
                ['label' => 'คลังความรู้แม่หมอ (RAG)', 'route' => 'admin.fortune.knowledge.index', 'icon' => 'fas fa-book', 'description' => 'ตำราสุขภาพ/ฮวงจุ้ย/เจ้าที่/องค์เทพ/ไสยศาสตร์ ที่ AI ดึงไปทำนายตามไพ่'],
                ['label' => 'RAG Admin Q&A', 'route' => 'admin.fortune.admin-qa.index', 'icon' => 'fas fa-comments', 'description' => 'จับคู่ Q&A จาก FB Page Inbox → AI เลียนสไตล์แอดมินตอบ chat ลูกค้า'],
                ['label' => 'โหราศาสตร์', 'route' => 'admin.fortune.astrology.index', 'icon' => 'fas fa-star', 'description' => 'ตารางเจ้าชนะ ดาวเคราะห์ ทดสอบ Birth Chart'],
                ['label' => 'ระบบไพ่ทาโรต์', 'route' => 'admin.tarot.index', 'icon' => 'fas fa-layer-group', 'description' => 'จัดการไพ่และความหมาย'],
                ['label' => 'จัดการเสียง (Voice)', 'route' => 'admin.fortune.voice.index', 'icon' => 'fas fa-volume-high', 'description' => 'ตั้งค่าโมเดล/เสียง · คลังเสียงระบบ · เสียงทำนาย · ตรวจระบบ'],
                ['label' => 'เสียงพากย์ตัวละคร', 'route' => 'admin.fortune.character-voices.index', 'icon' => 'fas fa-microphone', 'description' => 'แม่หมอจันทรา / น้องบุษบา — ElevenLabs V3 ผ่าน X-DREAMER · ฟังเสียงตัวอย่างแล้วเลือก'],
                ['label' => 'SlipOK Account Pool', 'route' => 'admin.fortune.slipok-accounts.index', 'icon' => 'fas fa-building-columns', 'description' => 'หลายบัญชี SlipOK หมุนเวียนกัน quota ฟรีตัน — failover + balance'],
                ['label' => 'Rich Menu Editor', 'route' => 'admin.fortune.rich-menu.editor', 'icon' => 'fas fa-pen', 'description' => 'แก้ไขปุ่ม สี ข้อความ Rich Menu + อัปโหลดภาพเอง'],
                ['label' => 'Rich Menu Deploy', 'route' => 'admin.fortune.rich-menu.index', 'icon' => 'fas fa-cloud-arrow-up', 'description' => 'Deploy Rich Menu ไป LINE'],
                ['label' => '---', 'route' => null],
                // ═══ ดูดวงสาธารณะ (หน้าเว็บ) ═══
                ['label' => 'ตั้งค่าดูดวงสาธารณะ', 'route' => 'admin.fortune.horoscope-public.settings', 'icon' => 'fas fa-gear', 'description' => 'เปิด/ปิด จำกัดฟรี SEO'],
                ['label' => 'ดวงรายวัน (วันเกิด)', 'route' => 'admin.fortune.horoscope-public.daily.index', 'icon' => 'fas fa-calendar-day', 'description' => 'ตรวจดวง 7+1 วันเกิด + สั่งสร้างซ้ำ'],
                ['label' => 'พจนานุกรมฝัน', 'route' => 'admin.fortune.horoscope-public.dream.index', 'icon' => 'fas fa-bed', 'description' => 'สัญลักษณ์ฝัน หมวดหมู่ ผลทำนาย'],
                ['label' => 'สถิติดูดวงสาธารณะ', 'route' => 'admin.fortune.horoscope-public.analytics', 'icon' => 'fas fa-chart-line', 'description' => 'กราฟ สถิติ Top ฝัน/เลขศาสตร์'],
            ],
        ],

        [
            'id' => 'settings',
            'label' => 'ตั้งค่าระบบ',
            'icon' => 'fas fa-gear',
            'route' => null,
            'order' => 70,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ตั้งค่าทั่วไป', 'route' => 'admin.settings.index', 'icon' => 'fas fa-cog'],
                // 🔑 เข้าสู่ระบบด้วยบัญชีภายนอก (ใช้ทั้งเว็บและแอป) — LINE ตั้งที่ LINE OA & AI → ตั้งค่า LINE OA
                ['label' => 'เข้าสู่ระบบด้วย Facebook', 'route' => 'admin.auth.facebook-oauth.index', 'icon' => 'fab fa-facebook', 'description' => 'App ID / App Secret ของ Facebook Login'],
                ['label' => 'เข้าสู่ระบบด้วย Google', 'route' => 'admin.auth.google-oauth.index', 'icon' => 'fab fa-google', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-blue-500 to-cyan-500', 'description' => 'Client ID / Client secret จาก Google Cloud'],
                // =====================================================
                // 📱 Mobile App Management (3 อย่างเท่านั้น)
                // แอพเป็น Standalone - Admin ควบคุมได้เฉพาะ:
                // 1. Push Notifications
                // 2. Banner โฆษณา
                // 3. Device Analytics
                // =====================================================
                ['label' => 'Mobile App', 'route' => 'admin.mobile-app.index', 'icon' => 'fas fa-mobile-alt', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-blue-500 to-cyan-500', 'description' => 'จัดการแอพมือถือ'],
                // 🔗 แอปไทยพร้อม แอดมิน — สแกน QR จับคู่ + ดู/ถอดเครื่องที่จับคู่แล้วของทุกแอดมิน
                ['label' => 'จับคู่แอปแอดมิน', 'route' => 'admin.mobile-pair.index', 'icon' => 'fas fa-qrcode', 'description' => 'สแกน QR เข้าแอปไทยพร้อม แอดมิน · ดู/ถอดเครื่องที่จับคู่แล้ว'],
                ['label' => 'Push Notifications', 'route' => 'admin.mobile-app.push.index', 'icon' => 'fas fa-bell', 'description' => 'ส่งข้อความถึงผู้ใช้'],
                ['label' => 'แบนเนอร์แคมเปญแอป', 'route' => 'admin.app-banners.index', 'icon' => 'fas fa-ad', 'badge' => 'NEW', 'badge_color' => 'bg-gradient-to-r from-amber-500 to-yellow-500', 'description' => 'แบนเนอร์หน้าแรก/ตลาดสด/ไรเดอร์/ร้านค้าในแอป พร้อมพรีวิว'],
                ['label' => 'Device Analytics', 'route' => 'admin.mobile-app.analytics.index', 'icon' => 'fas fa-chart-bar', 'description' => 'สถิติเครื่องที่ลงทะเบียน'],
                ['label' => 'ตั้งค่า OCR', 'route' => 'admin.settings.ocr', 'icon' => 'fas fa-file-image'],
                ['label' => '---', 'route' => null], // Divider
                ['label' => 'ไอคอน', 'route' => 'admin.icons.index', 'icon' => 'fas fa-icons', 'description' => 'จัดการไอคอนระบบ'],
                ['label' => 'เครื่องมือลอย', 'route' => 'admin.floating-tools.index', 'icon' => 'fas fa-toolbox', 'description' => 'Floating Widgets'],
                ['label' => 'Cloudflare', 'route' => 'admin.cloudflare.index', 'icon' => 'fas fa-cloud', 'description' => 'จัดการ CDN'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Seller Menu Items
    |--------------------------------------------------------------------------
    |
    | เมนูสำหรับ Seller Dashboard
    | แสดงเมื่อ user มี role = 'seller'
    |
    */

    'seller' => [
        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => '📊',
            'route' => 'seller.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        // ✅ (2026-09-25 · SELLER-10 / GAP-07) เปิดเมนู "การตลาด" กลับ — สร้าง view V4 ของ
        //    seller/marketing/*, seller/coupons/*, seller/store-rating/*, seller/achievements/* ครบแล้ว
        //    (route เดิม 'seller.marketing' ไม่มีจริง → ใช้ชื่อ route ที่ถูกต้องทุกตัว)
        [
            'id' => 'marketing',
            'label' => 'การตลาด',
            'icon' => '📢',
            'route' => null,
            'order' => 0.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมการตลาด', 'route' => 'seller.marketing.index'],
                ['label' => 'คูปองร้าน', 'route' => 'seller.coupons.index'],
                ['label' => 'โปรโมทสินค้าใหม่', 'route' => 'seller.marketing.select-product'],
                ['label' => 'คะแนนและรีวิวร้าน', 'route' => 'seller.store-rating.index'],
                ['label' => 'รางวัลร้าน / Premium', 'route' => 'seller.achievements.index'],
            ],
        ],

        // 🎥 (2026-12-16) ไลฟ์สดขายของ — เว็บใช้เตรียมไลฟ์/ดูผล · เริ่มออกอากาศจากแอป
        [
            'id' => 'live',
            'label' => 'ไลฟ์สด',
            'icon' => '🎥',
            'route' => null,
            'order' => 0.6,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ไลฟ์ของร้าน', 'route' => 'seller.live.index'],
                ['label' => 'สร้างไลฟ์', 'route' => 'seller.live.create'],
                ['label' => 'ส่งต่อไป Facebook / YouTube / TikTok', 'route' => 'seller.live.restream'],
            ],
        ],

        [
            'id' => 'notifications',
            'label' => 'การแจ้งเตือน',
            'icon' => '🔔',
            'route' => 'seller.notifications.index',
            'order' => 0.7,
            'permissions' => [],
        ],

        [
            'id' => 'products',
            'label' => 'สินค้า',
            'icon' => '📦',
            'route' => null,
            'order' => 1,
            'permissions' => [],
            'submenu' => [
                ['label' => 'รายการสินค้า', 'route' => 'seller.products.index'],
                ['label' => 'เพิ่มสินค้า', 'route' => 'seller.products.create'],
                // 💡 (2026-09-25 · SELLER-11) หน้าวางแผนราคา 3 กลยุทธ์ (PricingEngine + StrategyAdvisor)
                ['label' => '💡 วางแผนราคา & กลยุทธ์', 'route' => 'seller.pricing.planner', 'description' => 'ตั้งราคาให้มีกำไร พร้อมคำแนะนำ'],
                ['label' => '🧾 ขอใบกำกับภาษี', 'route' => 'seller.tax-invoices.index', 'description' => 'ร้านที่จด VAT ขอเอกสาร VAT ที่แพลตฟอร์มชำระแทนแล้ว (กันเคลมซ้ำ)'],
                ['label' => 'แพ็คเกจ/สมาชิก', 'route' => 'seller.packages'],
            ],
        ],

        [
            'id' => 'pos',
            'label' => 'ระบบ POS',
            'icon' => '🏪',
            'route' => null,
            'order' => 2,
            'permissions' => [],
            'submenu' => [
                // (2026-09-25 · SELLER-17) หน้า POS ทั้งหมดย้ายเป็น V4 แล้ว — เพิ่มภาพรวม/เครื่อง POS/รายงาน
                ['label' => 'ภาพรวม POS', 'route' => 'seller.pos.index'],
                ['label' => 'ขายสินค้า', 'route' => 'seller.pos.terminal'],
                ['label' => 'รายการขาย', 'route' => 'seller.pos.transactions'],
                ['label' => 'รายงาน POS', 'route' => 'seller.pos.analytics'],
                ['label' => 'อุปกรณ์ POS', 'route' => 'seller.pos.devices'],
                ['label' => 'เครื่อง POS (API Key)', 'route' => 'seller.pos.terminals'],
                ['label' => 'เซสชันการขาย', 'route' => 'seller.pos.sessions'],
                ['label' => 'หมวดหมู่', 'route' => 'seller.pos.categories'],
                ['label' => 'โฆษณา', 'route' => 'seller.pos.advertisements'],
                ['label' => 'ฉลาก Barcode', 'route' => 'seller.pos.labels.index'],
                ['label' => 'ตั้งค่า POS', 'route' => 'seller.pos.settings'],
            ],
        ],

        [
            'id' => 'sales',
            'label' => 'ยอดขาย',
            'icon' => '🛒',
            'route' => null,
            'order' => 3,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คำสั่งซื้อ', 'route' => 'seller.orders.index'],
                ['label' => 'รายงานยอดขาย', 'route' => 'seller.reports.sales'],
            ],
        ],

        [
            'id' => 'shipping',
            'label' => 'จัดการการจัดส่ง',
            'icon' => '📦',
            'route' => null,
            'order' => 3.5,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-cyan-500 to-blue-500',
            'submenu' => [
                ['label' => '📋 รอจัดส่ง', 'route' => 'seller.orders.pending-shipping', 'description' => 'คำสั่งซื้อที่รอกรอกเลขพัสดุ'],
                ['label' => '🚚 จัดส่งแล้ว', 'route' => 'seller.orders.shipped', 'description' => 'คำสั่งซื้อที่จัดส่งแล้ว'],
                ['label' => '✅ สำเร็จ', 'route' => 'seller.orders.delivered', 'description' => 'คำสั่งซื้อที่ส่งถึงแล้ว'],
                // 🛵 (2026-12-19) ไรเดอร์คนโปรด + ไรเดอร์ที่แบน (เลือกไรเดอร์ได้ตอนกดเรียก)
                ['label' => '🛵 ไรเดอร์ของร้าน', 'route' => 'seller.riders.index', 'description' => 'ไรเดอร์คนโปรดและไรเดอร์ที่แบน'],
            ],
        ],

        [
            'id' => 'customer-chat',
            'label' => 'แชทกับลูกค้า',
            'icon' => '💬',
            'route' => null,
            'order' => 3.6,
            'permissions' => [],
            'badge' => 'NEW',
            'badge_color' => 'bg-gradient-to-r from-green-500 to-emerald-500',
            'submenu' => [
                ['label' => '📩 ข้อความทั้งหมด', 'route' => 'seller.messages.index', 'description' => 'ดูข้อความทั้งหมด'],
                ['label' => '🔔 ยังไม่อ่าน', 'route' => 'seller.messages.unread', 'description' => 'ข้อความที่ยังไม่ได้อ่าน', 'badge' => 'count', 'badge_color' => 'bg-red-500'],
            ],
        ],

        [
            'id' => 'wallet',
            'label' => 'กระเป๋าเงิน',
            'icon' => '💰',
            'route' => null,
            'order' => 4,
            'permissions' => [],
            'submenu' => [
                ['label' => 'กระเป๋าของฉัน', 'route' => 'seller.wallet.index'],
                ['label' => 'ถอนเงิน', 'route' => 'seller.wallet.withdraw'],
            ],
        ],

        [
            'id' => 'direct-payment',
            'label' => 'รับชำระเงินตรง',
            'icon' => '🏦',
            'route' => null,
            'order' => 4.5,
            'permissions' => [],
            'badge' => 'Enterprise',
            'badge_color' => 'bg-gradient-to-r from-yellow-500 to-amber-500',
            'submenu' => [
                ['label' => '📊 ภาพรวม', 'route' => 'seller.sms-gateway.index', 'description' => 'แดชบอร์ดระบบรับชำระเงินตรง'],
                ['label' => '📱 อุปกรณ์', 'route' => 'seller.sms-gateway.devices', 'description' => 'จัดการอุปกรณ์ SMS Checker'],
                ['label' => '🏦 บัญชีธนาคาร', 'route' => 'seller.sms-gateway.bank-accounts', 'description' => 'จัดการบัญชีรับชำระเงิน'],
            ],
        ],

        [
            'id' => 'commissions',
            // (2026-09-25 · SELLER-23) เดิม "คอมมิชชั่น" เป็นหน้าว่าง → ตอนนี้แสดงรายได้จริงจาก EarningsLedger
            'label' => 'รายได้จากการขาย / ค่าแนะนำ',
            'icon' => '💵',
            'route' => 'seller.commissions',
            'order' => 5,
            'permissions' => [],
        ],

        [
            'id' => 'analytics',
            'label' => 'วิเคราะห์',
            'icon' => '📈',
            'route' => null,
            'order' => 6,
            'permissions' => [],
            'submenu' => [
                ['label' => '📊 ภาพรวม', 'route' => 'seller.analytics.index'],
                ['label' => '🤖 AI วิเคราะห์ร้าน', 'route' => 'seller.analytics.ai-insights'],
                ['label' => '👥 กลุ่มลูกค้า', 'route' => 'seller.analytics.segmentation'],
                ['label' => '🔁 ลูกค้ากลับมาซื้อซ้ำ', 'route' => 'seller.analytics.cohort'],
                ['label' => '🏆 อันดับสินค้า', 'route' => 'seller.analytics.products'],
                // 🔒 (2026-09-25) SELLER-24: เอา System Monitoring ออก — ข้อมูลเซิร์ฟเวอร์ทั้งระบบ ให้เฉพาะแอดมิน
                ['label' => '📤 ดาวน์โหลด CSV', 'route' => 'seller.analytics.export'],
                ['label' => '⚙️ ตั้งค่าการวิเคราะห์', 'route' => 'seller.analytics.settings'],
            ],
        ],

        [
            'id' => 'settings',
            'label' => 'ตั้งค่าร้าน',
            'icon' => '⚙️',
            'route' => null,
            'order' => 7,
            'permissions' => [],
            // (2026-09-25 · GAP-13) เพิ่มหน้าตั้งค่าร้าน/ปรับแต่งหน้าร้าน/พนักงาน ที่มี view แล้วแต่ไม่มีทางเข้าจากเมนู
            'submenu' => [
                ['label' => '⚙️ ภาพรวมการตั้งค่า', 'route' => 'seller.settings'],
                ['label' => '🏪 ข้อมูลร้าน ภาษี & ไรเดอร์', 'route' => 'seller.store.settings', 'description' => 'ชื่อร้าน ที่อยู่ VAT และจุดรับของไรเดอร์'],
                ['label' => '🎨 ปรับแต่งหน้าร้าน', 'route' => 'seller.store.layout.index'],
                ['label' => '👥 พนักงาน', 'route' => 'seller.staff.index'],
            ],
        ],

        [
            'id' => 'profile',
            'label' => 'โปรไฟล์',
            'icon' => '👤',
            'route' => 'seller.profile',
            'order' => 8,
            'permissions' => [],
        ],

        [
            'id' => 'chatbot',
            'label' => 'ระบบบอทแชท',
            'icon' => '💬',
            'route' => null,
            'order' => 8.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'บอทของฉัน', 'route' => 'chatbot.index'],
                ['label' => 'สร้างบอทใหม่', 'route' => 'chatbot.create'],
                ['label' => 'ตลาดบอท', 'route' => 'chatbot.marketplace.index'],
                // 🚫 (2026-09-25 · SELLER-25) เอา "บอทที่เช่า" / "รายได้ของฉัน" ออก — path ชนกับ /{id} (404)
                //    และ view chatbot.marketplace.my-rentals / my-earnings ยังไม่มี (ถึงแก้ลำดับ route ก็ 500)
            ],
        ],

        // 👥 (2026-09-25) ระบบพนักงานร้าน (ฟรี) — หน้า V4 พร้อมแล้ว เดิมไม่มีทางเข้าจากเมนู
        [
            'id' => 'staff',
            'label' => 'พนักงาน',
            'icon' => '👥',
            'route' => null,
            'order' => 6.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'รายชื่อพนักงาน', 'route' => 'seller.staff.index'],
                ['label' => 'เพิ่มพนักงาน', 'route' => 'seller.staff.create'],
                ['label' => 'แผนก', 'route' => 'seller.staff.departments'],
                ['label' => 'ตำแหน่ง', 'route' => 'seller.staff.positions'],
                ['label' => 'กะการทำงาน', 'route' => 'seller.staff.shifts'],
            ],
        ],

        // 📘 (2026-09-25) คู่มือผู้ขาย (V4) — เดิมไม่มีทางเข้าจากเมนู
        [
            'id' => 'user-guide',
            'label' => 'คู่มือผู้ขาย',
            'icon' => '📘',
            'route' => 'seller.user-guide.index',
            'order' => 9,
            'permissions' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Menu Items
    |--------------------------------------------------------------------------
    |
    | เมนูสำหรับ User Dashboard
    | แสดงเมื่อ user มี role = 'user' หรือ role อื่นๆ
    |
    */

    'user' => [
        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => '📊',
            'route' => 'user.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        [
            'id' => 'profile',
            'label' => 'โปรไฟล์',
            'icon' => '👤',
            'route' => 'user.profile',
            'order' => 1,
            'permissions' => [],
        ],

        [
            'id' => 'kyc',
            'label' => 'ยืนยันตัวตน KYC',
            'icon' => '🪪',
            'route' => 'user.kyc.index',
            'order' => 2,
            'permissions' => [],
            'hide_if_kyc_verified' => true, // ซ่อนเมนูเมื่อ KYC approved แล้ว
        ],

        [
            'id' => 'commissions',
            'label' => 'คอมมิชชั่น',
            'icon' => '💰',
            'route' => 'user.commissions',
            'order' => 3,
            'permissions' => [],
        ],

        [
            'id' => 'notifications',
            'label' => 'การแจ้งเตือน',
            'icon' => '🔔',
            'route' => 'user.notifications.index',
            'order' => 3.5,
            'permissions' => [],
        ],

        // 🏅 (2026-12-20) ตู้ของแต่งเกียรติยศ — สีชื่อ/ป้าย/กรอบรูปที่คนอื่นมอบให้ เลือกสวมเอง
        [
            'id' => 'gift-wardrobe',
            'label' => 'ตู้ของขวัญ / ของแต่ง',
            'icon' => '🏅',
            'route' => 'gifts.wardrobe',
            'order' => 3.6,
            'permissions' => [],
        ],

        [
            'id' => 'tickets',
            'label' => 'Ticket Support',
            'icon' => '🎫',
            'route' => 'user.tickets.index',
            'order' => 6,
            'permissions' => [],
        ],

        [
            'id' => 'wallet-thb',
            'label' => 'กระเป๋าเงิน THB',
            'icon' => '💳',
            'route' => null,
            'order' => 7,
            'permissions' => [],
            'submenu' => [
                ['label' => 'กระเป๋าของฉัน', 'route' => 'user.wallet.index'],
                ['label' => 'เติมเงิน', 'route' => 'user.wallet.deposit'],
                ['label' => 'ถอนเงิน', 'route' => 'user.wallet.withdraw'],
                ['label' => 'โอนเงิน', 'route' => 'user.wallet.transfer'],
                ['label' => 'ประวัติธุรกรรม', 'route' => 'user.wallet.transactions'],
                ['label' => '⚠️ หนี้ค้างชำระ', 'route' => 'user.wallet.debts'],
            ],
        ],

        [
            'id' => 'team',
            'label' => 'ทีมงาน',
            'icon' => '👥',
            'route' => 'user.prospects.index',
            'order' => 11,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ผู้มุ่งหวัง', 'route' => 'user.prospects.index', 'icon' => '🎯'],
                ['label' => 'ทีมของฉัน', 'route' => 'user.mlm.team', 'icon' => '👥', 'description' => 'การต่อสายงานทั้งสองผัง'],
                // สองผังแยกกันชัดเจน (บอสสั่ง 2026-12-17) — สีเขียว = ผังผู้บริโภค PV · มงกุฎ = ผังผู้บริหาร GP
                ['label' => '🛍️ ผังผู้บริโภค (PV)', 'route' => 'user.mlm.genealogy', 'description' => 'คอมจากคะแนน PV 5 ชั้น'],
                ['label' => '👑 ผังผู้บริหาร', 'route' => 'user.mlm.management', 'description' => 'ค่าบริหารสายงานจาก GP 20 ชั้น'],
                ['label' => 'ลีดเดอร์บอร์ด', 'route' => 'user.ranks.leaderboard', 'icon' => '🏆'],
                ['label' => '---', 'route' => null],
                ['label' => '📝 รับสมัครสมาชิก', 'route' => 'user.marketing.recruit.index', 'description' => 'ชวนเพื่อนสมัคร'],
                ['label' => '🔄 โอนย้ายทีม', 'route' => 'user.team-transfer.index', 'description' => 'จัดการสายงาน'],
            ],
        ],

        // 🗺️ ผู้จัดการเขต (2026-12-17) — แผนที่ประเทศไทยระดับภาค/จังหวัด/อำเภอ จองพื้นที่ดูแล ปักหมุดออฟฟิศ แชทหากัน
        [
            'id' => 'zone-managers',
            'label' => 'ผู้จัดการเขต',
            'icon' => '🗺️',
            'route' => 'user.zone-map.index',
            'order' => 12,
            'permissions' => [],
        ],

        // 📜 แต่งตั้งผู้จัดการเขต (2026-12-18) — เห็นเฉพาะไอดี CEO และซูเปอร์แอดมิน (strict: แอดมินทั่วไปไม่เห็น)
        [
            'id' => 'zone-appointments',
            'label' => 'แต่งตั้งผู้จัดการเขต',
            'icon' => '📜',
            'route' => 'user.zone-appointments.index',
            'order' => 12,
            'permissions' => [],
            'condition' => 'canIssueZoneAppointments',
            'strict_condition' => true,
        ],

        [
            'id' => 'marketing-tools',
            'label' => 'เครื่องมือการตลาด',
            'icon' => '🎯',
            'route' => null,
            'order' => 13,
            'permissions' => [],
            'submenu' => [
                ['label' => '📊 แดชบอร์ดการตลาด', 'route' => 'user.marketing.recruit.index', 'description' => 'ภาพรวมการตลาด'],
                ['label' => 'สร้าง QR Code & Barcode', 'route' => 'qr-barcode.index'],
                ['label' => 'จำลองรายได้', 'route' => 'user.mlm.income-simulator'],
                ['label' => 'จำลองเงินปันผล', 'route' => 'user.mlm.dividend-simulator'],
            ],
        ],

        [
            'id' => 'fortune-referral',
            'label' => 'ดูดวง - ปันผล',
            'icon' => '🔮',
            'route' => null,
            'order' => 12.5,
            'permissions' => [],
            // 🔮 (2026-07-16) ระบบปันผลดูดวงย้ายไปอยู่เว็บแม่หมอจันทรา (จันทรา.online)
            //    ทั้งหมดแล้ว — ของที่นี่ไม่มี ให้ลิงก์วิ่งไปหน้า MLM ของจันทรา (external)
            //    ⭐ auto-login: ผ่าน SSO /auth/thaiprompt/redirect?to=<path> — user ที่นั่น
            //    ใช้บัญชี Thaiprompt (OAuth) และตอนนี้ล็อกอิน Thaiprompt อยู่แล้ว →
            //    juntraweb เด้ง OAuth → auto-approve → callback redirect()->intended(to)
            //    ไปหน้า /mlm ที่ถูกต้องเลย (juntraweb redirect() อ่าน ?to= เป็น url.intended)
            //    juntraweb: /mlm (แดชบอร์ด+ผัง) · /mlm/commissions · /mlm/users
            'submenu' => [
                ['label' => '💰 คอมมิชชั่นดูดวง', 'url' => 'https://xn--82c4af5bzdj.online/auth/thaiprompt/redirect?to=/mlm/commissions', 'external' => true, 'icon' => '💰', 'description' => 'รายได้จากการแนะนำดูดวง (เว็บจันทรา)'],
                ['label' => '🔮 แดชบอร์ด/ผังสายงานดูดวง', 'url' => 'https://xn--82c4af5bzdj.online/auth/thaiprompt/redirect?to=/mlm', 'external' => true, 'icon' => '🔮', 'description' => 'ภาพรวม+โครงสร้างสายงานดูดวง (เว็บจันทรา)'],
                ['label' => '👥 ทีมดูดวงของฉัน', 'url' => 'https://xn--82c4af5bzdj.online/auth/thaiprompt/redirect?to=/mlm/users', 'external' => true, 'icon' => '👥', 'description' => 'สมาชิกในสายงานดูดวง (เว็บจันทรา)'],
            ],
        ],

        [
            'id' => 'security',
            'label' => 'ความปลอดภัย',
            'icon' => '🔐',
            'route' => null,
            'order' => 13.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ตั้งค่า 2FA', 'route' => 'user.two-factor.setup'],
                ['label' => 'การตั้งค่าอีเมล', 'route' => 'user.email.preferences'],
                // 🗑️ (2026-09-25) PLAY-05: ลบบัญชี (หน้าเดียวกับที่ใช้ใน Play Console)
                ['label' => 'ลบบัญชี', 'route' => 'account.delete'],
            ],
        ],

        // 🛒 (2026-09-26) ช้อป/ตลาดสด/ไรเดอร์ อยู่กลุ่มเดียวกันถัดจากกระเป๋าเงิน (audit RIDER-07 / GAP-01: เดิมไม่มีทางเข้าเลย)
        [
            'id' => 'my-orders',
            'label' => 'คำสั่งซื้อของฉัน',
            'icon' => '🧾',
            'route' => null,
            'order' => 7.2,
            'permissions' => [],
            'submenu' => [
                ['label' => '🛍️ ออเดอร์ร้านค้า', 'route' => 'orders.index', 'description' => 'สินค้าที่สั่งจากร้านค้าออนไลน์'],
                ['label' => '🥬 ออเดอร์ตลาดสด', 'route' => 'taladsod.orders', 'description' => 'ของสดและอาหารจากตลาดสดไทยพร้อม'],
            ],
        ],

        [
            'id' => 'shipping-addresses',
            'label' => 'ที่อยู่จัดส่ง',
            'icon' => '📍',
            'route' => 'shipping-addresses.index',
            'order' => 7.3,
            'permissions' => [],
        ],

        [
            'id' => 'taladsod',
            'label' => 'ตลาดสดไทยพร้อม',
            'icon' => '🥬',
            'route' => 'taladsod.home',
            'order' => 7.4,
            'permissions' => [],
        ],

        // 🛒 (2026-09-26) ร้านตลาดสด/รถเข็นของฉัน — ยังไม่มีร้านจะถูกพาไปหน้าสมัครเปิดร้านเอง
        [
            'id' => 'taladsod-shop',
            'label' => 'ร้านตลาดสดของฉัน',
            'icon' => '🛒',
            'route' => 'taladsod.seller.dashboard',
            'order' => 7.45,
            'permissions' => [],
        ],

        // 🏍️ หน้าเว็บไรเดอร์ /user/rider — ยังไม่สมัครจะถูกพาไปหน้าสมัคร / รอตรวจไปหน้าสถานะเอง
        [
            'id' => 'rider',
            'label' => 'ไรเดอร์',
            'icon' => '🏍️',
            'route' => 'user.rider.dashboard',
            'order' => 7.5,
            'permissions' => [],
        ],

        // 🚩 (2026-12-19) รายชื่อที่บล็อก + รายงานที่ส่ง/ที่โดน (ผู้ซื้อ · ร้าน · ไรเดอร์)
        [
            'id' => 'moderation',
            'label' => 'บล็อก & รายงาน',
            'icon' => '🚩',
            'route' => 'user.moderation.index',
            'order' => 7.55,
            'permissions' => [],
        ],

        // 💛 (2026-12-20) ไรเดอร์คนโปรด — ล็อกให้ส่งออเดอร์ตอนชำระเงินได้เมื่อเขาว่าง
        [
            'id' => 'favorite-riders',
            'label' => 'ไรเดอร์คนโปรด',
            'icon' => '💛',
            'route' => 'user.favorite-riders.index',
            'order' => 7.56,
            'permissions' => [],
        ],

        // 🏪 (2026-09-25) SELLER-07: สมาชิกทั่วไปสมัครเปิดร้านเองได้ (เดิมไม่มีทางเข้า /seller/* เลย)
        [
            'id' => 'seller-apply',
            'label' => 'สมัครเปิดร้าน',
            'icon' => '🏪',
            'route' => 'user.seller-apply.index',
            'order' => 7.6,
            'permissions' => [],
        ],

        // 🎓 (2026-10-13) ห้องเรียน — อบรมผู้ขาย/ไรเดอร์/ผู้ซื้อ (ไม่บังคับ) ผ่านแล้วได้ป้าย "ผ่านการอบรม"
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียน',
            'icon' => '🎓',
            'route' => 'user.classroom.index',
            'order' => 7.65,
            'permissions' => [],
        ],

        [
            'id' => 'wealth-guide',
            'label' => 'หนังสือเส้นทางเศรษฐี',
            'icon' => '📖',
            'route' => null,
            'order' => 15,
            'permissions' => [],
            'badge' => 'HOT',
            'badge_color' => 'bg-gradient-to-r from-yellow-500 to-orange-500',
            'submenu' => [
                ['label' => '📚 เส้นทางเศรษฐี (คู่มือเริ่มต้น)', 'route' => 'user.wealth-guide', 'description' => 'เรียนรู้พื้นฐานสู่ความสำเร็จ'],
                ['label' => '💎 เส้นทางเศรษฐี PRO', 'route' => 'user.wealth-guide-pro', 'description' => 'เทคนิคขั้นสูงสำหรับมืออาชีพ', 'badge' => 'PRO', 'badge_color' => 'bg-gradient-to-r from-purple-500 to-pink-500'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Provider Menu Items
    |--------------------------------------------------------------------------
    |
    | เมนูสำหรับ Provider Dashboard (ผู้ให้บริการ)
    | แสดงเมื่อ user มี role = 'provider' หรือเป็นผู้ให้บริการ
    |
    */

    'provider' => [
        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => '📊',
            'route' => 'provider.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        [
            'id' => 'bookings',
            'label' => 'รายการจอง',
            'icon' => '📅',
            'route' => null,
            'order' => 1,
            'permissions' => [],
            'submenu' => [
                ['label' => '📋 งานทั้งหมด', 'route' => 'provider.bookings.index', 'description' => 'รายการงานทั้งหมด'],
                ['label' => '⏳ งานรอรับ', 'route' => 'provider.bookings.pending', 'description' => 'งานที่รอการตอบรับ'],
            ],
        ],

        [
            'id' => 'profile',
            'label' => 'โปรไฟล์',
            'icon' => '👤',
            'route' => null,
            'order' => 2,
            'permissions' => [],
            'submenu' => [
                ['label' => '✏️ แก้ไขโปรไฟล์', 'route' => 'provider.profile.edit', 'description' => 'อัพเดทข้อมูล'],
                ['label' => '🏦 ข้อมูลธนาคาร', 'route' => 'provider.bank-info.update', 'description' => 'บัญชีรับเงิน'],
            ],
        ],

        [
            'id' => 'register',
            'label' => 'สมัครเป็นผู้ให้บริการ',
            'icon' => '📝',
            'route' => 'provider.register',
            'order' => 3,
            'permissions' => [],
        ],
    ],

];
