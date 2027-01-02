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

        // ───────────────────────────── งานประจำวัน — คิวที่รอแอดมินทำ (counter = ตัวเลขงานค้าง ดู AdminWorkQueueService) ─────────────────────────────

        // 🎥 ห้องประชุมออนไลน์ (2026-12-30)
        [
            'id' => 'meeting-calendar',
            'section' => 'daily',
            'label' => 'ปฏิทินห้องประชุม',
            'icon' => 'fas fa-calendar-days',
            'route' => 'meeting.calendar',
            'order' => 98,
            'permissions' => [],
        ],
        [
            'id' => 'meeting-rooms',
            'section' => 'daily',
            'label' => 'ห้องประชุม',
            'icon' => 'fas fa-video',
            'route' => 'meeting.index',
            'order' => 99,
            'permissions' => [],
            'condition' => 'canHostMeetings',
            'strict_condition' => true,
        ],

        [
            'id' => 'withdrawals-pending',
            'section' => 'daily',
            'label' => 'คำขอถอนเงิน',
            'route' => 'admin.withdrawals.pending',
            'icon' => 'fas fa-money-bill-transfer',
            'order' => 100,
            'permissions' => [],
            'counter' => 'withdrawals',
        ],

        [
            'id' => 'topup-slips',
            'section' => 'daily',
            'label' => 'ตรวจสลิปเติมเงิน',
            'route' => 'admin.wallet-topup-slips.index',
            'icon' => 'fas fa-receipt',
            'description' => 'โอนธนาคาร + แนบสลิป ที่ SlipOK ตรวจเองไม่ได้ · อนุมัติ/ปฏิเสธ/ตรวจซ้ำ · ยอดโอนเกิน',
            'order' => 101,
            'permissions' => [],
            'counter' => 'topup_slips',
        ],

        [
            'id' => 'payout-accounts',
            'section' => 'daily',
            'label' => 'ตรวจบัญชีรับเงิน',
            'route' => 'admin.payout-accounts.index',
            'icon' => 'fas fa-building-columns',
            'description' => 'ตรวจรูปหน้าสมุดบัญชีก่อนให้ถอนเงิน · เทียบชื่อกับ KYC',
            'order' => 102,
            'permissions' => [],
            'counter' => 'payout_accounts',
        ],

        [
            'id' => 'store-vat-requests',
            'section' => 'daily',
            'label' => 'ตรวจคำขอ VAT ร้าน',
            'route' => 'admin.store-vat-requests.index',
            'icon' => 'fas fa-file-invoice',
            'description' => 'เทียบเลขผู้เสียภาษีและ ภ.พ.20 กับทะเบียนกรมสรรพากร ก่อนเปิด VAT ให้ร้าน',
            'order' => 102,
            'permissions' => [],
            'counter' => 'store_vat_requests',
        ],

        [
            'id' => 'kyc',
            'section' => 'daily',
            'label' => 'ตรวจ KYC',
            'route' => 'admin.kyc.index',
            'icon' => 'fas fa-id-card',
            'order' => 103,
            'permissions' => [],
            'counter' => 'kyc',
        ],

        [
            'id' => 'tickets',
            'section' => 'daily',
            'label' => 'Ticket แจ้งปัญหา',
            'route' => 'admin.tickets.index',
            'icon' => 'fas fa-headset',
            'order' => 104,
            'permissions' => [],
            'counter' => 'tickets',
        ],

        [
            'id' => 'moderation',
            'section' => 'daily',
            'label' => 'รายงานและแบน',
            'route' => 'admin.moderation.reports.index', 'covers' => ['admin.moderation.'],
            'icon' => 'fas fa-flag',
            'description' => 'รายงานข้ามฝ่าย ตัดสิน ปลดคะแนน แบน และดูการบล็อกทั้งหมด',
            'order' => 105,
            'permissions' => [],
        ],

        [
            'id' => 'shop-order-cases',
            'section' => 'daily',
            'label' => 'ร้านปฏิเสธออเดอร์',
            'route' => 'admin.shop-order-cases.index',
            'icon' => 'fas fa-store-slash',
            'description' => 'ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว · ตรวจเหตุผล ตักเตือน ลดดาวร้าน',
            'order' => 106,
            'permissions' => [],
            'counter' => 'shop_order_cases',
        ],

        [
            'id' => 'owner-payouts',
            'section' => 'daily',
            'label' => 'ถอนรายได้บอท',
            'route' => 'admin.owner-payouts.index',
            'icon' => 'fas fa-robot',
            'description' => 'คำขอถอนรายได้ของเจ้าของบอทให้เช่า · บันทึกว่าโอนแล้ว หรือยกเลิกพร้อมเหตุผล',
            'order' => 107,
            'permissions' => ['approve_withdrawals'],
            'counter' => 'owner_payouts',
        ],

        // ───────────────────────────── การเงิน ─────────────────────────────

        [
            'id' => 'wallet-thb',
            'section' => 'finance',
            'label' => 'กระเป๋าเงินบาท',
            'icon' => 'fas fa-wallet',
            'route' => null,
            'order' => 200,
            'permissions' => [],
            'submenu' => [
                ['label' => 'กระเป๋าสมาชิกทั้งหมด', 'route' => 'admin.wallet.all', 'covers' => ['admin.wallet.member', 'admin.wallet.show'], 'icon' => 'fas fa-users-cog', 'description' => 'รวมทุกกระเป๋าต่อสมาชิก · เรียงตามยอด/เคลื่อนไหว · เติม/หัก/คืนเงิน/ย้อนรายการ/โอนโดยแอดมิน'],
                ['label' => 'ธุรกรรมทั้งหมด', 'route' => 'admin.wallet.all-transactions', 'icon' => 'fas fa-history', 'description' => 'ธุรกรรมกระเป๋าเงินของสมาชิกทุกคน · กรองและส่งออก CSV'],
                ['label' => 'ประวัติปรับยอดโดยแอดมิน', 'route' => 'admin.wallet.adjustments', 'icon' => 'fas fa-clipboard-list', 'description' => 'ใครทำ · เมื่อไร · ยอดก่อน/หลัง · เหตุผล'],
                ['label' => 'บันทึกความปลอดภัยกระเป๋า', 'route' => 'admin.wallet.all-logs', 'icon' => 'fas fa-shield-halved', 'description' => 'ล็อก/ปลดล็อก · PIN ผิด · รีเซ็ต PIN'],
                ['label' => 'ประวัติการถอน', 'route' => 'admin.withdrawals.index', 'icon' => 'fas fa-clock-rotate-left'],
                ['label' => 'กระเป๋าของฉัน (แอดมิน)', 'route' => 'admin.wallet.index', 'icon' => 'fas fa-wallet'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่ากระเป๋าเงิน', 'route' => 'admin.wallet-settings.index', 'icon' => 'fas fa-cog'],
                ['label' => 'ตั้งค่า Cashback', 'route' => 'admin.cashback.index', 'icon' => 'fas fa-hand-holding-dollar'],
            ],
        ],

        // ช่องทางรับ-จ่ายเงิน: บัญชีบริษัท, โอนถอนผ่าน SCB, เกตเวย์, เหรียญ TPIX
        [
            'id' => 'bank-channels',
            'section' => 'finance',
            'label' => 'ธนาคารและช่องทางชำระ',
            'icon' => 'fas fa-building-columns',
            'route' => null,
            'order' => 201,
            'permissions' => [],
            'submenu' => [
                ['label' => 'บัญชีธนาคารบริษัท', 'route' => 'admin.payment-bank-accounts.index', 'icon' => 'fas fa-building-columns', 'description' => 'จัดการบัญชีธนาคารรับชำระเงิน + PromptPay + SMS Checker'],
                ['label' => 'โอนเงินถอนด้วยไฟล์ SCB', 'route' => 'admin.withdrawal-batches.index', 'covers' => ['admin.withdrawal-batches.show'], 'icon' => 'fas fa-file-excel', 'description' => 'สร้างไฟล์โอนจากคำขอที่อนุมัติแล้ว · อัปโหลดเข้า SCB Business Anywhere · บันทึกผลโอน'],
                ['label' => 'โอนเงินถอนผ่าน SCB', 'route' => 'admin.bank-payout.index', 'icon' => 'fas fa-university', 'description' => 'กรอก API SCB · โอนอัตโนมัติหลังอนุมัติ · ดูผลการโอนล่าสุด'],
                ['label' => 'ตั้งค่า Payment Gateway', 'route' => 'admin.payment-gateways.index', 'icon' => 'fas fa-credit-card'],
                ['label' => 'รับชำระด้วยเหรียญ TPIX', 'route' => 'admin.tpix-pay.index', 'icon' => 'fas fa-coins', 'description' => 'กระเป๋ารับเงิน · ราคาจริงจาก TPIX DEX · รายการชำระบนเชน 4289'],
                ['label' => 'รายงานรับชำระ TPIX', 'route' => 'admin.tpix-pay.reports', 'icon' => 'fas fa-chart-line', 'description' => 'ยอดรับรายวัน · ราคา/สภาพคล่องพูล · ผู้จ่ายสูงสุด · ส่งออก CSV'],
            ],
        ],

        // 📱 ตรวจสอบ SMS ชำระเงินอัตโนมัติ
        [
            'id' => 'sms-payment',
            'section' => 'finance',
            'label' => 'ตรวจเงินเข้าจาก SMS',
            'icon' => 'fas fa-comment-sms',
            'route' => null,
            'order' => 202,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.smschecker.index', 'icon' => 'fas fa-gauge-high', 'description' => 'ภาพรวมระบบ SMS Payment'],
                ['label' => 'รายการรอตรวจสอบ', 'route' => 'admin.smschecker.pending-orders', 'icon' => 'fas fa-clock', 'description' => 'คำสั่งซื้อรอยืนยันการชำระเงิน'],
                ['label' => 'ข้อความ SMS ที่ได้รับ', 'route' => 'admin.smschecker.notifications', 'icon' => 'fas fa-comment-sms', 'description' => 'ประวัติ SMS ที่ได้รับ'],
                ['label' => 'อุปกรณ์', 'route' => 'admin.smschecker.devices', 'icon' => 'fas fa-mobile-screen', 'description' => 'จัดการอุปกรณ์ Android'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าการเชื่อมต่อ', 'route' => 'admin.smschecker.settings', 'icon' => 'fas fa-gear', 'description' => 'การตั้งค่าและคู่มือเชื่อมต่อ'],
            ],
        ],

        // 💼 เงินของแพลตฟอร์ม + เงินที่ต้องจ่ายผู้ขาย
        [
            'id' => 'platform-finance',
            'section' => 'finance',
            'label' => 'รายได้แพลตฟอร์ม',
            'icon' => 'fas fa-chart-line',
            'route' => null,
            'order' => 203,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมรายได้', 'route' => 'admin.platform-revenue.index', 'icon' => 'fas fa-chart-line', 'description' => 'ดูรายได้ Platform Fee, VAT, กองทุนสายงาน'],
                ['label' => 'ธุรกรรมแพลตฟอร์ม', 'route' => 'admin.platform-revenue.transactions', 'icon' => 'fas fa-right-left', 'description' => 'ประวัติการเงินเข้า-ออก'],
                ['label' => 'กระเป๋าแพลตฟอร์ม', 'route' => 'admin.platform-revenue.wallets.index', 'icon' => 'fas fa-wallet', 'description' => 'ดูยอดเงินใน Platform Wallets'],
                ['label' => 'รายได้ผู้ขายรอจ่าย', 'route' => 'admin.platform-revenue.earnings.index', 'icon' => 'fas fa-hand-holding-dollar'],
                ['label' => 'จัดการหนี้สิน', 'route' => 'admin.platform-revenue.debts.index', 'icon' => 'fas fa-file-invoice-dollar', 'description' => 'ติดตามหนี้ที่ต้องเรียกคืน'],
                ['label' => 'รายงานการเงิน', 'route' => 'admin.platform-revenue.reports', 'icon' => 'fas fa-file-lines', 'description' => 'รายงานรายได้รายวัน/เดือน'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าพักเงินผู้ขาย', 'route' => 'admin.platform-revenue.payouts.settings', 'icon' => 'fas fa-gear', 'description' => 'ระยะพักเงิน (holding days) ก่อนรายได้ผู้ขายเข้ากระเป๋า · คำขอถอนเงินอยู่ที่เมนูประวัติการถอน'],
            ],
        ],

        [
            'id' => 'gp-tax',
            'section' => 'finance',
            'label' => 'ส่วนแบ่ง GP และภาษี',
            'icon' => 'fas fa-percent',
            'route' => null,
            'order' => 204,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ส่วนแบ่งรายได้ & GP', 'route' => 'admin.pricing.settings', 'icon' => 'fas fa-percent', 'description' => 'กติกาค่า GP ร้านค้า/ตลาดไทยพร้อม · แคมเปญฟรีค่า GP · ส่วนแบ่งไรเดอร์ · VAT · ตัวจำลองการแบ่งเงิน'],
                ['label' => 'แบ่ง GP · CEO · คีย์แมน', 'route' => 'admin.pricing.gp-split', 'icon' => 'fas fa-sitemap', 'description' => 'ตั้งสัดส่วนแบ่ง GP ค่าเที่ยว และค่าหิ้วของแพลตฟอร์ม · CEO · คีย์แมน · ผังผู้บริหาร · ประวัติส่วนแบ่ง · กระเป๋ากลาง'],
                ['label' => 'ประวัติแบ่ง GP', 'route' => 'admin.pricing.gp-split.payouts', 'icon' => 'fas fa-list-check'],
                ['label' => 'คำขอใบกำกับภาษี', 'route' => 'admin.tax-invoices.index', 'icon' => 'fas fa-file-invoice', 'description' => 'ร้านที่จด VAT ขอเอกสาร VAT ที่แพลตฟอร์มชำระแทนแล้ว · ตรวจ/ออกเลขที่เอกสาร'],
                ['label' => 'หนังสือรับรอง 50 ทวิ', 'route' => 'admin.withholding-certificates.index', 'icon' => 'fas fa-file-signature', 'description' => 'ภาษีหัก ณ ที่จ่ายตอนถอนเงิน · ข้อมูลบริษัท · ไฟล์ ภ.ง.ด.3 / ภ.ง.ด.53'],
            ],
        ],

        [
            'id' => 'wallet-crypto',
            'section' => 'finance',
            'label' => 'กระเป๋าคริปโต',
            'icon' => 'fab fa-bitcoin',
            'route' => null,
            'order' => 205,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.crypto.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'กระเป๋าสมาชิก', 'route' => 'admin.crypto.wallets', 'icon' => 'fas fa-wallet'],
                ['label' => 'ธุรกรรม', 'route' => 'admin.crypto.transactions', 'icon' => 'fas fa-exchange-alt'],
                ['label' => 'คำขอถอนคริปโต', 'route' => 'admin.crypto.withdrawals', 'icon' => 'fas fa-circle-arrow-up'],
                ['label' => 'คิวถอน TPIX', 'route' => 'admin.tpix.withdrawals.index', 'icon' => 'fas fa-hourglass-half', 'description' => 'บันทึก tx hash หลังโอนเหรียญ · ปฏิเสธพร้อมคืนยอด'],
                ['label' => 'จัดการเหรียญ/สกุลเงิน', 'route' => 'admin.crypto.currencies', 'icon' => 'fas fa-coins'],
                ['label' => 'HD Wallets', 'route' => 'admin.crypto.hd-wallets.index', 'icon' => 'fas fa-key', 'description' => 'Hierarchical Deterministic'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าคริปโต', 'route' => 'admin.crypto.settings', 'icon' => 'fas fa-sliders-h'],
            ],
        ],

        [
            'id' => 'tpix',
            'section' => 'finance',
            'label' => 'เหรียญ TPIX และโทเคน',
            'icon' => 'fas fa-coins',
            'route' => null,
            'order' => 206,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม TPIX', 'route' => 'admin.tpix.dashboard', 'covers' => ['admin.tpix.network-status'], 'icon' => 'fas fa-gauge-high'],
                ['label' => 'กระเป๋า TPIX', 'route' => 'admin.tpix.wallets', 'icon' => 'fas fa-wallet'],
                ['label' => 'ธุรกรรม TPIX', 'route' => 'admin.tpix.transactions', 'icon' => 'fas fa-right-left'],
                ['label' => 'รายการโทเคน', 'route' => 'admin.tokens.index', 'icon' => 'fas fa-layer-group'],
                ['label' => '---', 'route' => null],
                ['label' => 'ติดตั้งสัญญาบนเชน', 'route' => 'admin.tpix.deployment.index', 'icon' => 'fas fa-cubes'],
                ['label' => 'ตั้งค่า TPIX', 'route' => 'admin.tpix.settings', 'icon' => 'fas fa-gear'],
            ],
        ],

        [
            'id' => 'nfc-system',
            'section' => 'finance',
            'label' => 'บัตร NFC',
            'icon' => 'fas fa-credit-card',
            'route' => null,
            'order' => 207,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.nfc.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'บัตรทั้งหมด', 'route' => 'admin.nfc-cards.index', 'icon' => 'fas fa-id-card'],
                ['label' => 'ออกบัตรใหม่', 'route' => 'admin.nfc-cards.create', 'icon' => 'fas fa-plus'],
                ['label' => 'เขียนบัตร (NFC Writer)', 'route' => 'admin.nfc-cards.writer', 'icon' => 'fas fa-pen'],
                ['label' => 'ธุรกรรมทั้งหมด', 'route' => 'admin.nfc-transactions.index', 'icon' => 'fas fa-right-left'],
                ['label' => 'เครื่องอ่าน NFC', 'route' => 'admin.nfc-readers.index', 'icon' => 'fas fa-tower-broadcast'],
                ['label' => 'ส่งออกข้อมูล', 'route' => 'admin.nfc-cards.export', 'icon' => 'fas fa-file-export'],
            ],
        ],

        // ───────────────────────────── สมาชิกและเครือข่าย ─────────────────────────────

        [
            'id' => 'users',
            'section' => 'members',
            'label' => 'ผู้ใช้และสิทธิ์',
            'icon' => 'fas fa-users',
            'route' => null,
            'order' => 300,
            'permissions' => [],
            'submenu' => [
                ['label' => 'รายชื่อผู้ใช้', 'route' => 'admin.users.index', 'icon' => 'fas fa-list', 'description' => 'ทุกบัญชี · กรองตามประเภทสมาชิก ร้าน ไรเดอร์ และบทบาท'],
                ['label' => 'ทีมงานหลังบ้าน', 'route' => 'admin.users.staff', 'icon' => 'fas fa-user-tie', 'description' => 'แอดมินและ Super Admin · สิทธิ์รายคน'],
                ['label' => 'บัญชีที่ต้องตรวจ', 'route' => 'admin.users.review', 'icon' => 'fas fa-triangle-exclamation', 'description' => 'บทบาทไม่ตรงกับร้านหรือสิทธิ์จริง พร้อมวิธีแก้'],
                ['label' => 'บทบาทและสิทธิ์', 'route' => 'admin.roles.index', 'icon' => 'fas fa-user-shield', 'description' => 'บทบาทไหนเข้าใช้งานส่วนใดได้'],
                ['label' => 'แบบบัตรสมาชิกและไรเดอร์', 'route' => 'admin.id-card.index', 'icon' => 'fas fa-address-card'],
            ],
        ],

        // สองผังแยกกัน (บอสสั่ง 2026-12-17) — ใบไม้ = ผังผู้บริโภค PV · มงกุฎ = ผังผู้บริหาร GP · แต่งตั้งผู้จัดการเขตเห็นเฉพาะซูเปอร์แอดมินและ CEO
        [
            'id' => 'mlm',
            'section' => 'members',
            'label' => 'สายงาน',
            'icon' => 'fas fa-sitemap',
            'route' => null,
            'order' => 301,
            'permissions' => [],
            'submenu' => [
                ['label' => 'สมาชิกและระดับ', 'route' => 'admin.mlm.members.index', 'icon' => 'fas fa-users-cog', 'description' => 'ผู้บริโภค / นักธุรกิจ · เลื่อนระดับ · ย้ายแม่ในผังผู้บริหาร'],
                ['label' => 'ผังผู้บริโภค (PV)', 'route' => 'admin.mlm.genealogy.index', 'icon' => 'fas fa-leaf', 'description' => 'คอมจากคะแนน PV 5 ชั้น · ผังหลัก · ผังงาน · สายเลือด'],
                ['label' => 'ผังผู้บริหาร', 'route' => 'admin.mlm.genealogy.management', 'covers' => ['admin.mlm.reports.management'], 'icon' => 'fas fa-crown', 'description' => 'นักธุรกิจ · ค่าบริหารสายงานจาก GP ค่าเที่ยว และค่าหิ้ว 20 ชั้น'],
                ['label' => 'ผู้มุ่งหวัง', 'route' => 'admin.mlm-prospects.index', 'icon' => 'fas fa-user-plus'],
                ['label' => 'คำขอโอนย้ายทีม', 'route' => 'admin.team-transfer.index', 'icon' => 'fas fa-exchange-alt', 'description' => 'ย้ายสายงาน'],
                ['label' => 'ย้ายทีมโดยตรง', 'route' => 'admin.team-transfer.direct', 'icon' => 'fas fa-random', 'description' => 'ย้ายทีมแบบตรง'],
                ['label' => 'แม่แบบรับสมัคร', 'route' => 'admin.recruit-templates.index', 'icon' => 'fas fa-file-alt', 'description' => 'Templates สำหรับรับสมาชิก'],
                ['label' => 'คลังสื่อการตลาด', 'route' => 'admin.marketing-library.index', 'icon' => 'fas fa-folder-open', 'description' => 'เอกสารให้สมาชิกโหลดตามสิทธิ์ · คลิปช่องไทยพร้อม'],
                ['label' => 'รับสมัครผ่าน LINE', 'route' => 'admin.line-recruitment.index', 'icon' => 'fab fa-line'],
                ['label' => 'แผง CEO', 'route' => 'user.ceo.dashboard', 'icon' => 'fas fa-chess-king', 'description' => 'ภาพรวม · ทีมผู้จัดการเขต · มอบหมายงาน · ประกาศ', 'condition' => 'ceoPanel', 'strict_condition' => true],
                ['label' => 'แผงผู้จัดการเขต', 'route' => 'user.zone-office.dashboard', 'icon' => 'fas fa-building-user', 'description' => 'เขต ร้าน งาน และประกาศ · ผู้ดูแลระบบสูงสุดเลือกดูได้ทุกคน', 'condition' => 'zonePanel', 'strict_condition' => true],
                ['label' => 'แต่งตั้งผู้จัดการเขต', 'route' => 'user.zone-appointments.index', 'icon' => 'fas fa-certificate', 'description' => 'ออกหนังสือแต่งตั้ง · ใบประกาศ · ลิงก์ตรวจสอบออนไลน์', 'condition' => 'canIssueZoneAppointments', 'strict_condition' => true],
                ['label' => 'รายงานเขต', 'route' => 'user.zone-map.report.index', 'icon' => 'fas fa-table-list', 'description' => 'เขตที่จองแล้ว · เขตว่าง · พิมพ์รายจังหวัด', 'condition' => 'canIssueZoneAppointments', 'strict_condition' => true],
            ],
        ],

        // ชื่อเดิม "ระดับสมาชิก" ชนกับระดับใหม่ (ผู้บริโภค/นักธุรกิจ/คีย์แมน/CEO) → เรียกว่า "ยศ"
        [
            'id' => 'mlm-commission',
            'section' => 'members',
            'label' => 'คอมมิชชันและยศ',
            'icon' => 'fas fa-hand-holding-dollar',
            'route' => null,
            'order' => 302,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมสายงาน', 'route' => 'admin.mlm.reports.dashboard', 'icon' => 'fas fa-chart-pie', 'description' => 'ระดับสมาชิก · ผังผู้บริโภค (PV) · ผังผู้บริหาร (GP)'],
                ['label' => 'คอมมิชชัน PV', 'route' => 'admin.mlm.commissions.index', 'icon' => 'fas fa-money-bill-wave'],
                ['label' => 'PV ของสินค้า', 'route' => 'admin.mlm.product-pv.index', 'icon' => 'fas fa-tags'],
                ['label' => 'เครื่องคิดเลขคอม PV', 'route' => 'admin.mlm.calculator', 'icon' => 'fas fa-calculator'],
                ['label' => 'ยศสมาชิก', 'route' => 'admin.ranks.index', 'icon' => 'fas fa-medal'],
                ['label' => 'การเลื่อนยศ', 'route' => 'admin.ranks.promotions.index', 'icon' => 'fas fa-arrow-up', 'description' => 'คำขอเลื่อนยศ (ไม่ใช่ระดับผู้บริโภค/นักธุรกิจ)'],
                ['label' => 'โบนัสยศรออนุมัติ', 'route' => 'admin.ranks.bonus-payouts.index', 'icon' => 'fas fa-gift', 'description' => 'อนุมัติโบนัสยศ · เติมกองโบนัสยศ'],
                ['label' => '---', 'route' => null],
                ['label' => 'แผนสายงาน', 'route' => 'admin.mlm.plans.index', 'icon' => 'fas fa-diagram-project'],
                ['label' => 'ตั้งค่าสายงาน', 'route' => 'admin.mlm.settings.index', 'icon' => 'fas fa-cogs'],
            ],
        ],

        // 🎓 (2026-10-13) ห้องเรียน — อบรมผู้ขาย/ไรเดอร์/ผู้ซื้อ + หลักสูตรทั่วไป · ตราสัญลักษณ์ · ใบประกาศ
        [
            'id' => 'classroom',
            'section' => 'members',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => 'fas fa-graduation-cap',
            'route' => null,
            'order' => 303,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คอร์สทั้งหมด', 'route' => 'admin.classroom.index', 'icon' => 'fas fa-book-open', 'description' => 'อบรมตามบทบาท + หลักสูตรทั่วไป'],
                ['label' => 'สร้างหลักสูตรใหม่', 'route' => 'admin.classroom.courses.create', 'icon' => 'fas fa-plus'],
                ['label' => 'หมวดหลักสูตร', 'route' => 'admin.classroom.categories.index', 'icon' => 'fas fa-folder'],
                ['label' => 'ตราสัญลักษณ์', 'route' => 'admin.classroom.badges.index', 'icon' => 'fas fa-medal'],
                ['label' => 'ใบประกาศ', 'route' => 'admin.classroom.certificates.index', 'icon' => 'fas fa-certificate'],
            ],
        ],

        // ───────────────────────────── ร้านค้าและสินค้า ─────────────────────────────

        [
            'id' => 'ecommerce',
            'section' => 'shops',
            'label' => 'สินค้าและคำสั่งซื้อ',
            'icon' => 'fas fa-cart-shopping',
            'route' => null,
            'order' => 400,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.ecommerce.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'คำสั่งซื้อ', 'route' => 'admin.ecommerce.orders.index', 'icon' => 'fas fa-shopping-cart'],
                ['label' => 'สินค้าทั้งหมด', 'route' => 'admin.ecommerce.products.index', 'icon' => 'fas fa-box'],
                ['label' => 'อนุมัติรูปสินค้า', 'route' => 'admin.ecommerce.photo-reviews.index', 'icon' => 'fas fa-image'],
                ['label' => 'หมวดหมู่สินค้า', 'route' => 'admin.ecommerce.categories.index', 'icon' => 'fas fa-tags'],
                ['label' => 'รีวิวสินค้า', 'route' => 'admin.ecommerce.reviews.index', 'icon' => 'fas fa-star'],
                ['label' => 'สินค้าที่ถูกบล็อก', 'route' => 'admin.ecommerce.products.blocked', 'icon' => 'fas fa-ban'],
                ['label' => 'รายงานยอดขาย', 'route' => 'admin.ecommerce.reports', 'icon' => 'fas fa-chart-column'],
            ],
        ],

        // 🏪 ร้านค้า vendor / คำขอเปิดร้าน / ร้านแนะนำ / หน้าร้าน
        [
            'id' => 'stores',
            'section' => 'shops',
            'label' => 'ร้านค้าและหน้าร้าน',
            'icon' => 'fas fa-store',
            'route' => null,
            'order' => 401,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คำขอเปิดร้าน e-commerce', 'route' => 'admin.seller-applications.index', 'icon' => 'fas fa-inbox'],
                ['label' => 'ร้านค้าทั้งหมด', 'route' => 'admin.storefront.vendor-stores.index', 'icon' => 'fas fa-store'],
                ['label' => 'ร้านแนะนำหน้าแรก', 'route' => 'admin.featured-stores.index', 'icon' => 'fas fa-award'],
                ['label' => 'สินค้าแนะนำหน้าแรก', 'route' => 'admin.storefront.home-rank.index', 'icon' => 'fas fa-ranking-star'],
                ['label' => 'Official Shop', 'route' => 'admin.official-shop.dashboard', 'icon' => 'fas fa-crown'],
                ['label' => 'แบนเนอร์หน้าร้าน', 'route' => 'admin.storefront.banners.index', 'icon' => 'fas fa-image'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าหน้าร้าน', 'route' => 'admin.storefront.index', 'icon' => 'fas fa-sliders'],
            ],
        ],

        [
            'id' => 'lazada-hub',
            'section' => 'shops',
            'label' => 'Lazada Hub',
            'icon' => 'fas fa-bag-shopping',
            'route' => null,
            'order' => 402,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.lazada-hub.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'หาสินค้าเข้าร้านทางการ', 'route' => 'admin.lazada-hub.sourcing.index', 'icon' => 'fas fa-magnifying-glass'],
                ['label' => 'คำค้นและแคมเปญ', 'route' => 'admin.lazada-hub.sourcing.keywords', 'icon' => 'fas fa-tags'],
                ['label' => 'รอสั่งซื้อที่ Lazada', 'route' => 'admin.lazada-hub.sourcing.purchases', 'icon' => 'fas fa-cart-shopping'],
                ['label' => 'แคตตาล็อก', 'route' => 'admin.lazada-hub.catalog.index', 'icon' => 'fas fa-layer-group'],
                ['label' => 'เช็กสต็อกสินค้าลิงก์', 'route' => 'admin.lazada-hub.link-stock.index', 'icon' => 'fas fa-boxes-stacked'],
                ['label' => 'นำเข้าสินค้าเข้าแคตตาล็อก', 'route' => 'admin.lazada-hub.catalog.import', 'icon' => 'fas fa-cloud-download-alt'],
                ['label' => 'นำเข้าอัตโนมัติ', 'route' => 'admin.lazada-hub.auto-import.index', 'icon' => 'fas fa-robot'],
                ['label' => 'นำเข้าเป็นสินค้าขายเอง', 'route' => 'admin.ecommerce.lazada-import.form', 'icon' => 'fas fa-cloud-download-alt'],
                ['label' => 'Flash Deals หน้าแรก', 'route' => 'admin.lazada-hub.flash-deals.index', 'icon' => 'fas fa-bolt'],
                ['label' => 'แม่หมอเสนอสินค้า', 'route' => 'admin.lazada-hub.mu-offer.index', 'icon' => 'fas fa-basket-shopping'],
                ['label' => 'ของที่ลูกค้าอยากได้', 'route' => 'admin.lazada-hub.wishes.index', 'icon' => 'fas fa-lightbulb'],
                // หน้าข้อมูลจาก API ร้าน (ก่อนหน้านี้ไม่มีเมนู เข้าได้จากหน้าสถิติเท่านั้น)
                ['label' => 'ออเดอร์จากมาร์เก็ตเพลส', 'route' => 'admin.marketplace.orders.index', 'icon' => 'fas fa-receipt'],
                ['label' => 'คอมมิชชันจากออเดอร์', 'route' => 'admin.marketplace.commissions.index', 'icon' => 'fas fa-hand-holding-dollar'],
                ['label' => 'สินค้าที่ซิงค์มา', 'route' => 'admin.marketplace.products.index', 'icon' => 'fas fa-boxes-stacked'],
                ['label' => 'บัญชีร้านมาร์เก็ตเพลส', 'route' => 'admin.marketplace.accounts.index', 'icon' => 'fas fa-store'],
                ['label' => 'สถิติ', 'route' => 'admin.lazada-hub.analytics.index', 'icon' => 'fas fa-chart-line'],
                ['label' => 'บันทึกการคลิก', 'route' => 'admin.lazada-hub.analytics.clicks', 'icon' => 'fas fa-hand-pointer'],
                ['label' => '---', 'route' => null],
                ['label' => 'การเชื่อมต่อ API', 'route' => 'admin.lazada-hub.connections.index', 'icon' => 'fas fa-plug'],
            ],
        ],

        [
            'id' => 'fresh-market',
            'section' => 'shops',
            'label' => 'ตลาดไทยพร้อม',
            'icon' => 'fas fa-carrot',
            'route' => null,
            'order' => 403,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.fresh-market.dashboard', 'icon' => 'fas fa-gauge-high'],
                ['label' => 'ออเดอร์', 'route' => 'admin.fresh-market.orders', 'icon' => 'fas fa-box'],
                ['label' => 'รายการสินค้า', 'route' => 'admin.fresh-market.listings', 'icon' => 'fas fa-carrot'],
                ['label' => 'หมวดหมู่สินค้า', 'route' => 'admin.fresh-market.categories', 'icon' => 'fas fa-folder'],
                ['label' => 'ผู้ขาย', 'route' => 'admin.fresh-market.sellers', 'icon' => 'fas fa-store'],
                ['label' => 'ค่าธรรมเนียม & GP', 'route' => 'admin.fresh-market.commissions', 'icon' => 'fas fa-percent'],
                ['label' => 'ทดสอบบอท LINE', 'route' => 'admin.fresh-market.test-line', 'icon' => 'fas fa-robot'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าตลาดไทยพร้อม', 'route' => 'admin.fresh-market.settings', 'icon' => 'fas fa-gear'],
            ],
        ],

        // 🎥 ไลฟ์สดขายของ · 🎁 ทิปและของขวัญ · 🏅 ของแต่งเกียรติยศ · วิดีโอรางวัล
        [
            'id' => 'live-gifts',
            'section' => 'shops',
            'label' => 'ไลฟ์ ของขวัญ วิดีโอ',
            'icon' => 'fas fa-video',
            'route' => null,
            'order' => 404,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ไลฟ์สดขายของ', 'route' => 'admin.live.index', 'icon' => 'fas fa-video', 'description' => 'เปิด/ปิดระบบ · Cloudflare Stream · ค่าบริการส่งต่อ · ไลฟ์ที่กำลังออกอากาศ'],
                ['label' => 'ทิป & สติ๊กเกอร์ของขวัญ', 'route' => 'admin.gifts.index', 'icon' => 'fas fa-gift', 'description' => 'ค่าธรรมเนียม · เพดานต่อครั้ง/ต่อวัน · แคตตาล็อกสติ๊กเกอร์ · ประวัติการส่ง'],
                ['label' => 'ของแต่งเกียรติยศ', 'route' => 'admin.gifts.cosmetics.index', 'icon' => 'fas fa-crown', 'description' => 'สีชื่อ · ป้ายข้างชื่อ · กรอบรูป · ราคา/วันใช้งาน · เพิกถอน'],
                ['label' => 'วิดีโอรางวัล', 'route' => 'admin.video-rewards.dashboard', 'covers' => ['admin.video-rewards.'], 'icon' => 'fas fa-circle-play'],
            ],
        ],

        // ───────────────────────────── ไรเดอร์และบริการ ─────────────────────────────

        // 🛵 (2026-09-25) ระบบไรเดอร์
        [
            'id' => 'riders',
            'section' => 'services',
            'label' => 'ไรเดอร์',
            'icon' => 'fas fa-motorcycle',
            'route' => null,
            'order' => 500,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ใบสมัครรออนุมัติ', 'route' => 'admin.riders.pending', 'icon' => 'fas fa-clock', 'description' => 'ใบสมัครไรเดอร์ที่รอตรวจเอกสาร'],
                ['label' => 'ไรเดอร์ทั้งหมด', 'route' => 'admin.riders.index', 'icon' => 'fas fa-motorcycle'],
                ['label' => 'งานส่งของ', 'route' => 'admin.rider-jobs.index', 'icon' => 'fas fa-box'],
                ['label' => 'ฝากซื้อร้านแบรนด์', 'route' => 'admin.brand-errands.index', 'icon' => 'fas fa-bag-shopping', 'description' => 'รายการฝากซื้อ และตัดสินงานที่ส่งไม่สำเร็จ'],
                ['label' => 'ติดตามงานสด', 'route' => 'admin.riders.monitor', 'icon' => 'fas fa-tower-broadcast', 'description' => 'งานรอไรเดอร์ + ไรเดอร์ออนไลน์บนแผนที่ รีเฟรชทุก 15 วินาที'],
                ['label' => 'แผนที่ไรเดอร์', 'route' => 'admin.riders.map', 'icon' => 'fas fa-map-location-dot'],
                ['label' => 'สถิติงาน', 'route' => 'admin.rider-jobs.statistics', 'icon' => 'fas fa-chart-line'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าค่าส่ง', 'route' => 'admin.riders.settings', 'icon' => 'fas fa-gear', 'description' => 'ค่าส่ง ส่วนแบ่งไรเดอร์ การกระจายงาน COD GPS'],
            ],
        ],

        // 📞 (2027-01-01) โทรและแชทในระบบ — ลูกค้า ร้าน ไรเดอร์ ช่าง
        [
            'id' => 'calls',
            'section' => 'services',
            'label' => 'โทรและแชทในระบบ',
            'icon' => 'fas fa-phone-volume',
            'route' => null,
            'order' => 500.5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'สถิติและสายสด', 'route' => 'admin.calls.index', 'icon' => 'fas fa-chart-line', 'description' => 'สายที่กำลังโทรอยู่ อัตรารับสาย ช่วงเวลาที่โทรมาก'],
                ['label' => 'ประวัติการโทร', 'route' => 'admin.calls.history', 'icon' => 'fas fa-clock-rotate-left', 'description' => 'ค้นหาสายย้อนหลัง ใครโทรหาใคร คุยนานเท่าไร'],
                ['label' => 'เสียงสายที่บันทึก', 'route' => 'admin.order-chat.recordings', 'icon' => 'fas fa-headphones', 'description' => 'เปิดฟังเสียงสายเมื่อมีข้อพิพาท เก็บไม่เกิน 7 วัน'],
                ['label' => 'ตั้งค่าแชทและโทร', 'route' => 'admin.order-chat.settings', 'covers' => ['admin.order-chat.'], 'icon' => 'fas fa-gear', 'description' => 'เปิด/ปิดแชท-โทรในระบบ วันเก็บรูป/เสียง เวลาโทรสูงสุด'],
            ],
        ],

        [
            'id' => 'service-booking',
            'section' => 'services',
            'label' => 'จองบริการ',
            'icon' => 'fas fa-screwdriver-wrench',
            'route' => null,
            'order' => 501,
            'permissions' => [],
            'submenu' => [
                ['label' => 'การจองทั้งหมด', 'route' => 'admin.service-bookings.index', 'icon' => 'fas fa-calendar-check'],
                ['label' => 'บริการทั้งหมด', 'route' => 'admin.services.index', 'icon' => 'fas fa-screwdriver-wrench'],
                ['label' => 'หมวดหมู่บริการ', 'route' => 'admin.service-categories.index', 'icon' => 'fas fa-folder'],
                ['label' => 'ผู้ให้บริการ', 'route' => 'admin.service-providers.index', 'icon' => 'fas fa-user-gear', 'description' => 'จัดการผู้ให้บริการ'],
                ['label' => 'ติดตาม GPS', 'route' => 'admin.gps-monitoring.index', 'icon' => 'fas fa-location-dot', 'description' => 'ตำแหน่งผู้ให้บริการระหว่างงาน'],
                ['label' => 'รายงานและสถิติ', 'route' => 'admin.service-bookings.analytics', 'icon' => 'fas fa-chart-line'],
            ],
        ],

        [
            'id' => 'hotels',
            'section' => 'services',
            'label' => 'โรงแรม',
            'icon' => 'fas fa-hotel',
            'route' => null,
            'order' => 502,
            'permissions' => [],
            'submenu' => [
                ['label' => 'การจองทั้งหมด', 'route' => 'admin.hotels.bookings.index', 'icon' => 'fas fa-calendar-check'],
                ['label' => 'โรงแรมทั้งหมด', 'route' => 'admin.hotels.index', 'icon' => 'fas fa-building'],
                ['label' => 'เจ้าของโรงแรม', 'route' => 'admin.hotel-owners.index', 'icon' => 'fas fa-user-tie'],
                ['label' => 'สิ่งอำนวยความสะดวก', 'route' => 'admin.hotels.facilities.index', 'icon' => 'fas fa-concierge-bell'],
                ['label' => 'โปรโมชั่นพิเศษ', 'route' => 'admin.hotels.special-offers.index', 'icon' => 'fas fa-gift'],
                ['label' => 'รีวิวโรงแรม', 'route' => 'admin.hotels.reviews.index', 'icon' => 'fas fa-star'],
                ['label' => 'สถิติการจอง', 'route' => 'admin.hotels.bookings.analytics', 'icon' => 'fas fa-chart-bar'],
            ],
        ],

        // ───────────────────────────── ดูดวง (แม่หมอจันทรา) ─────────────────────────────

        // 🔮 สิ่งที่แอดมินเปิดทุกวัน
        [
            'id' => 'fortune-telling',
            'section' => 'fortune',
            'label' => 'งานดูดวงประจำวัน',
            'icon' => 'fas fa-wand-magic-sparkles',
            'route' => null,
            'order' => 600,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.fortune.dashboard', 'icon' => 'fas fa-gauge-high', 'description' => 'สถิติภาพรวม กราฟ รายได้'],
                ['label' => 'ศูนย์รวมบิล', 'route' => 'admin.fortune.bills.index', 'covers' => ['admin.fortune.billing.', 'admin.fortune.readings.'], 'icon' => 'fas fa-receipt', 'description' => 'บิลทุกแพคเกจ ทุกช่องทาง ที่เดียว — Deep 39 / Celtic 99 / ฟรี · กรอง Facebook-LINE · ยืนยัน/ยกเลิก/อนุมัติ/คืนเงิน ครบในหน้าเดียว'],
                ['label' => 'แม่หมอคุยเอง (เทคโอเวอร์)', 'route' => 'admin.fortune.takeover.index', 'icon' => 'fas fa-headset', 'description' => 'หยุด AI ให้แม่หมอ/แอดมินคุยเอง — LINE + Facebook'],
                ['label' => 'คำถามรอตอบ', 'route' => 'admin.fortune.saved-questions.index', 'icon' => 'fas fa-circle-question', 'description' => 'คำถามที่ AI ตอบไม่ได้ รอแอดมินตอบกลับ'],
                ['label' => 'กู้คำทำนาย Celtic', 'route' => 'admin.fortune.celtic-cross.emergency-recover', 'icon' => 'fas fa-triangle-exclamation', 'description' => 'กู้บิล Celtic ด่วน — ใส่เลขบิลแล้วระบบ re-push prompt ทันที'],
                ['label' => 'ประวัติตรวจสลิป', 'route' => 'admin.fortune.slip-logs.index', 'icon' => 'fas fa-clock-rotate-left', 'description' => 'ประวัติการตรวจสลิปทุกครั้ง — ส่งไปเช็คจริงไหม / สลิปซ้ำไหม / บิลไหน + กรอง'],
                ['label' => 'ยอดเข้าห้องจากเฟซบุ๊ก', 'route' => 'admin.fortune.web-funnel.index', 'icon' => 'fas fa-filter', 'description' => 'ลูกค้าจากแชทเพจ ได้กล่องลิงก์ → แตะเข้าเว็บ → คุยกับแม่หมอ → ซื้อคำทำนาย นับทีละขั้น รายวัน แยกสาขา'],
                ['label' => 'เครื่องมือตรวจปัญหา', 'route' => 'admin.fortune.debug-tools.index', 'icon' => 'fas fa-bug', 'description' => 'Tail laravel.log + ทดสอบ AI sync + สลับแพ็กเกจบิล 39/99'],
            ],
        ],

        [
            'id' => 'fortune-customers',
            'section' => 'fortune',
            'label' => 'ลูกค้าและคอมมิชชันดูดวง',
            'icon' => 'fas fa-user-group',
            'route' => null,
            'order' => 601,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ผู้ใช้ดูดวง', 'route' => 'admin.fortune.users.index', 'icon' => 'fas fa-users', 'description' => 'จัดการผู้ใช้ที่เคยดูดวง ส่งข้อความ เพิ่มเครดิต'],
                ['label' => 'บุคลิกลูกค้า', 'route' => 'admin.fortune.personas.index', 'icon' => 'fas fa-masks-theater', 'description' => 'ระบบจดจำบุคลิกลูกค้า — RPG card, radar chart, level, rarity tier'],
                ['label' => 'เครดิตฟรีรายคน', 'route' => 'admin.fortune.credits.index', 'icon' => 'fas fa-gift', 'description' => 'เพิ่ม/รีเซ็ตเครดิตดูฟรีเป็นรายคน'],
                ['label' => 'ลูกค้าที่ถูกระงับ', 'route' => 'admin.fortune.bans.index', 'icon' => 'fas fa-ban', 'description' => 'แบน user ไม่ให้บอทคุยด้วย (สแปม/ก่อกวน) — แอดมินยังคุยผ่าน Inbox ได้'],
                ['label' => 'บล็อกคอมเมนต์แปะลิงก์', 'route' => 'admin.fortune.comment-link-blocks.index', 'icon' => 'fas fa-link-slash', 'description' => 'บอทเจอลิงก์ในคอมเมนต์ → บล็อกคนโพสต์ทันที + รวมลิงก์ตำแหน่งคอมเมนต์ให้แอดมินกดไปลบเอง · ปลดบล็อกได้ถ้าพลาด'],
                ['label' => '---', 'route' => null],
                ['label' => 'ภาพรวมคอมมิชชัน', 'route' => 'admin.fortune.commissions.index', 'icon' => 'fas fa-chart-line', 'description' => 'สถิติคอมมิชชั่นดูดวง L1/L2'],
                ['label' => 'จัดการคอมมิชชัน', 'route' => 'admin.fortune.commissions.manage', 'icon' => 'fas fa-coins', 'description' => 'อนุมัติ ปฏิเสธ จ่ายเงิน ปรับจำนวน'],
                ['label' => 'ผังสายงานดูดวง', 'route' => 'admin.fortune.referral-tree.index', 'icon' => 'fas fa-sitemap', 'description' => 'ดูโครงสร้างสายงาน L1/L2'],
            ],
        ],

        [
            'id' => 'fortune-content',
            'section' => 'fortune',
            'label' => 'คอนเทนต์และการตลาด',
            'icon' => 'fas fa-bullhorn',
            'route' => null,
            'order' => 602,
            'permissions' => [],
            'submenu' => [
                ['label' => 'การตลาดอัตโนมัติ', 'route' => 'admin.fortune.marketing.index', 'icon' => 'fas fa-bullhorn', 'description' => 'AI สร้างข้อความ + ตั้งเวลาส่งอัตโนมัติ'],
                ['label' => 'ดวงรายวันอัตโนมัติ', 'route' => 'admin.fortune.horoscope.index', 'icon' => 'fas fa-sun', 'description' => 'AI สร้างดวง 7 วันเกิด + โพส FB/LINE อัตโนมัติ'],
                ['label' => 'คอนเทนต์สายมูอัตโนมัติ', 'route' => 'admin.fortune.mystic.index', 'icon' => 'fas fa-moon', 'description' => 'โพส FB อัตโนมัติ — สายมู/แก้เคล็ด/ปัญหาชีวิต/สิ่งลี้ลับ'],
                ['label' => 'แคมเปญคอนเทนต์', 'route' => 'admin.fortune.content-campaigns.index', 'icon' => 'fas fa-calendar-days', 'description' => 'โพส FB หลายแคมเปญอิสระ คนละเวลา คนละเรื่อง'],
                ['label' => 'รีโพสลงเพจสาขา', 'route' => 'admin.fortune.reposts.index', 'icon' => 'fas fa-retweet', 'description' => 'เอาโพสของเพจหลักไปลงเพจสาขาอัตโนมัติ เวลาเหลื่อมกัน (เช่น +30 นาที) ไม่ซ้ำกับเพจหลักในวันเดียวกัน — เปิด/ปิดรายสาขา'],
                ['label' => 'แบนเนอร์ DM', 'route' => 'admin.fortune.banners.index', 'icon' => 'fas fa-image', 'description' => 'อัพโหลด/จัดการแบนเนอร์ที่ส่งให้ลูกค้าใน DM (reaction/comment/welcome)'],
                ['label' => 'แบนเนอร์ชำระเงิน (QR)', 'route' => 'admin.fortune.payment-banner.index', 'icon' => 'fas fa-qrcode', 'description' => 'ฝัง Dynamic QR ใน banner ธนาคาร — anti-FB-detection + SMS checker จับคู่ได้'],
                ['label' => 'ข้อความชวนดูดวง', 'route' => 'admin.fortune.invite-messages.index', 'icon' => 'fas fa-envelope-open-text', 'description' => 'คลังข้อความเชิญชวนแบบเนียน — ส่งแทนรูปเมื่อลูกค้าได้รูปในสัปดาห์นี้แล้ว'],
            ],
        ],

        [
            'id' => 'fortune-knowledge',
            'section' => 'fortune',
            'label' => 'คำทำนายและความรู้',
            'icon' => 'fas fa-book-open',
            'route' => null,
            'order' => 603,
            'permissions' => [],
            'submenu' => [
                ['label' => 'หมวดหมู่คำทำนาย', 'route' => 'admin.fortune.categories.index', 'icon' => 'fas fa-folder', 'description' => 'ความรัก, การเงิน, สุขภาพ'],
                ['label' => 'Celtic Cross', 'route' => 'admin.fortune.celtic-cross.index', 'icon' => 'fas fa-clover', 'description' => 'toggle, ราคา, prompt, กติกา/รหัสเสียง — รายการบิลย้ายไปศูนย์รวมบิลแล้ว'],
                ['label' => 'ไพ่ทาโรต์', 'route' => 'admin.tarot.index', 'icon' => 'fas fa-layer-group', 'description' => 'จัดการไพ่และความหมาย'],
                ['label' => 'โหราศาสตร์', 'route' => 'admin.fortune.astrology.index', 'icon' => 'fas fa-star', 'description' => 'ตารางเจ้าชนะ ดาวเคราะห์ ทดสอบ Birth Chart'],
                ['label' => 'คลังความรู้แม่หมอ', 'route' => 'admin.fortune.knowledge.index', 'icon' => 'fas fa-book', 'description' => 'ตำราสุขภาพ/ฮวงจุ้ย/เจ้าที่/องค์เทพ/ไสยศาสตร์ ที่ AI ดึงไปทำนายตามไพ่'],
                ['label' => 'ถามตอบสอน AI', 'route' => 'admin.fortune.admin-qa.index', 'icon' => 'fas fa-comments', 'description' => 'จับคู่ Q&A จาก FB Page Inbox → AI เลียนสไตล์แอดมินตอบ chat ลูกค้า'],
                ['label' => 'เทมเพลตตอบกลับ', 'route' => 'admin.fortune.response-templates.index', 'icon' => 'fas fa-reply', 'description' => 'จัดการเทมเพลตคำตอบ รูปภาพ QR Code'],
                ['label' => 'กติกาก่อนจองคิว', 'route' => 'admin.fortune.consent.index', 'icon' => 'fas fa-file-signature', 'description' => 'แก้ข้อความกติกา + คลังรูปเตือน เด้งให้ลูกค้ายืนยันก่อนออก QR ค่าครู'],
            ],
        ],

        // 🔎 ช่องทาง FB / LINE / Telegram ตั้งในกลุ่มนี้ — เพิ่มช่องทางใหม่ต้องแก้ป้ายเมนูด้วย
        [
            'id' => 'fortune-channels',
            'section' => 'fortune',
            'label' => 'ช่องทาง เสียง และตั้งค่า',
            'icon' => 'fas fa-sliders',
            'route' => null,
            'order' => 604,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ช่องทาง FB / LINE / Telegram', 'route' => 'admin.fortune.channels.index', 'icon' => 'fas fa-inbox', 'description' => 'Facebook Messenger, LINE Official Account, Telegram — ใส่ Bot Token, ตั้ง Webhook, ทดสอบส่ง'],
                ['label' => 'สาขา / เพจแม่หมอ', 'route' => 'admin.fortune.pages.index', 'icon' => 'fas fa-store', 'description' => 'เพิ่มเพจแม่หมอหลายเพจแบบระบบสาขา — แต่ละเพจมี token/แบรนด์/ราคาของตัวเอง และบิลจะรู้ว่ามาจากเพจไหน'],
                ['label' => 'ออกแบบ Rich Menu', 'route' => 'admin.fortune.rich-menu.editor', 'icon' => 'fas fa-pen', 'description' => 'แก้ไขปุ่ม สี ข้อความ Rich Menu + อัปโหลดภาพเอง'],
                ['label' => 'ติดตั้ง Rich Menu', 'route' => 'admin.fortune.rich-menu.index', 'icon' => 'fas fa-cloud-arrow-up', 'description' => 'Deploy Rich Menu ไป LINE'],
                ['label' => 'ระบบเสียง', 'route' => 'admin.fortune.voice.index', 'icon' => 'fas fa-volume-high', 'description' => 'ตั้งค่าโมเดล/เสียง · คลังเสียงระบบ · เสียงทำนาย · ตรวจระบบ'],
                ['label' => 'ElevenLabs (เสียงตัวละคร)', 'route' => 'admin.fortune.character-voices.index', 'icon' => 'fas fa-microphone', 'description' => 'หมุนหลายบัญชี ElevenLabs + เครดิตคงเหลือ + เลือกโมเดลและเสียง'],
                ['label' => 'บัญชีตรวจสลิป SlipOK', 'route' => 'admin.fortune.slipok-accounts.index', 'icon' => 'fas fa-building-columns', 'description' => 'หลายบัญชี SlipOK หมุนเวียนกัน quota ฟรีตัน — failover + balance'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าระบบดูดวง', 'route' => 'admin.fortune.settings.index', 'covers' => ['admin.fortune.playground'], 'icon' => 'fas fa-gear', 'description' => 'ตั้งค่า Facebook, AI, ระบบ Freemium'],
            ],
        ],

        [
            'id' => 'fortune-public',
            'section' => 'fortune',
            'label' => 'ดูดวงหน้าเว็บ',
            'icon' => 'fas fa-globe',
            'route' => null,
            'order' => 605,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ดวงรายวันตามวันเกิด', 'route' => 'admin.fortune.horoscope-public.daily.index', 'icon' => 'fas fa-calendar-day', 'description' => 'ตรวจดวง 7+1 วันเกิด + สั่งสร้างซ้ำ'],
                ['label' => 'พจนานุกรมฝัน', 'route' => 'admin.fortune.horoscope-public.dream.index', 'icon' => 'fas fa-bed', 'description' => 'สัญลักษณ์ฝัน หมวดหมู่ ผลทำนาย'],
                ['label' => 'สถิติผู้เข้าดูดวง', 'route' => 'admin.fortune.horoscope-public.analytics', 'icon' => 'fas fa-chart-line', 'description' => 'กราฟ สถิติ Top ฝัน/เลขศาสตร์'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าดูดวงหน้าเว็บ', 'route' => 'admin.fortune.horoscope-public.settings', 'icon' => 'fas fa-gear', 'description' => 'เปิด/ปิด จำกัดฟรี SEO'],
            ],
        ],

        // ───────────────────────────── สื่อสารและ AI ─────────────────────────────

        // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — รังยังไม่เปิดสาธารณะ = เห็นเฉพาะซูเปอร์แอดมิน (App\Support\HiveLink)
        [
            'id' => 'hive',
            'section' => 'comms',
            'label' => 'รังไทยพร้อม',
            'icon' => 'fas fa-people-group',
            'route' => 'hive.enter',
            'order' => 700,
            'permissions' => [],
            'condition' => 'hiveVisible',
            'strict_condition' => true,
        ],

        [
            'id' => 'line-oa',
            'section' => 'comms',
            'label' => 'LINE OA',
            'icon' => 'fab fa-line',
            'route' => null,
            'order' => 700,
            'permissions' => [],
            'submenu' => [
                ['label' => 'บอทตอบแชท AI', 'route' => 'admin.line-bot.ai.index', 'icon' => 'fas fa-robot', 'description' => 'AI Settings & Conversations'],
                ['label' => 'คีย์เวิร์ดตอบอัตโนมัติ', 'route' => 'admin.line-bot.keywords.index', 'icon' => 'fas fa-tags', 'description' => 'คีย์เวิร์ดอัตโนมัติ'],
                ['label' => 'ประวัติคีย์เวิร์ด', 'route' => 'admin.line-bot.keywords.activity.index', 'icon' => 'fas fa-clock-rotate-left'],
                ['label' => 'Rich Menu', 'route' => 'admin.line-bot.rich-menu.index', 'icon' => 'fas fa-table-cells-large', 'description' => 'จัดการเมนูด่วน LINE'],
                ['label' => 'ส่งข้อความถึงทุกคน', 'route' => 'admin.line-bot.broadcast.index', 'icon' => 'fas fa-bullhorn', 'description' => 'ส่งข้อความแบบรอบ'],
                ['label' => 'บัญชีที่เชื่อม LINE', 'route' => 'admin.line-connections.index', 'icon' => 'fas fa-link'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่า LINE OA', 'route' => 'admin.line-oa.index', 'icon' => 'fas fa-gear', 'description' => 'Access Token, Webhook, Config'],
            ],
        ],

        [
            'id' => 'notifications',
            'section' => 'comms',
            'label' => 'การแจ้งเตือน',
            'icon' => 'fas fa-bell',
            'route' => null,
            'order' => 701,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ส่งการแจ้งเตือน', 'route' => 'admin.notifications.create', 'icon' => 'fas fa-paper-plane'],
                ['label' => 'ประวัติการแจ้งเตือน', 'route' => 'admin.notifications.index', 'icon' => 'fas fa-history'],
                ['label' => 'เทมเพลตแจ้งเตือน', 'route' => 'admin.notification-templates.index', 'icon' => 'fas fa-file-alt'],
                ['label' => 'สถิติการแจ้งเตือน', 'route' => 'admin.notifications.statistics', 'icon' => 'fas fa-chart-pie'],
            ],
        ],

        [
            'id' => 'email',
            'section' => 'comms',
            'label' => 'อีเมล',
            'icon' => 'fas fa-envelope',
            'route' => null,
            'order' => 702,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวม', 'route' => 'admin.email.index', 'icon' => 'fas fa-envelope'],
                ['label' => 'เทมเพลตอีเมล', 'route' => 'admin.email.templates.index', 'icon' => 'fas fa-file-lines'],
                ['label' => 'ประวัติการส่ง', 'route' => 'admin.email.logs', 'icon' => 'fas fa-clock-rotate-left'],
                ['label' => '---', 'route' => null],
                ['label' => 'ผู้ให้บริการอีเมล', 'route' => 'admin.email.providers', 'icon' => 'fas fa-server'],
            ],
        ],

        [
            'id' => 'ai-bots',
            'section' => 'comms',
            'label' => 'บอทและผู้ช่วย AI',
            'icon' => 'fas fa-robot',
            'route' => null,
            'order' => 703,
            'permissions' => [],
            'submenu' => [
                ['label' => 'บอท AI ทั้งหมด', 'route' => 'admin.ai-bots.index', 'icon' => 'fas fa-robot'],
                ['label' => 'น้อง Eve ผู้ช่วย', 'route' => 'admin.eve.settings.index', 'icon' => 'fas fa-comment-dots'],
                ['label' => 'ติดตามการทำงาน AI', 'route' => 'admin.ai-monitoring.index', 'icon' => 'fas fa-heartbeat'],
                ['label' => 'ผู้ให้บริการ AI', 'route' => 'admin.ai-providers.index', 'icon' => 'fas fa-plug'],
                ['label' => 'ผู้ให้บริการสร้างภาพ', 'route' => 'admin.ai-gen.providers.index', 'icon' => 'fas fa-palette', 'description' => 'ใช้กับระบบโพสต์ดวงอัตโนมัติ'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่าสร้างภาพ', 'route' => 'admin.ai-gen.settings', 'icon' => 'fas fa-gear'],
            ],
        ],

        // 🔑 (2026-11-04) key ของทุกผู้ให้บริการ AI รวมไว้ที่เดียว — เจ้าของขอให้เป็นเมนูด้านนอก
        [
            'id' => 'ai-account-pools',
            'section' => 'comms',
            'label' => 'คีย์ AI (Account Pools)',
            'icon' => 'fas fa-key',
            'route' => null,
            'order' => 704,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คีย์ AI ทั้งหมด', 'route' => 'admin.ai-api-keys.index', 'icon' => 'fas fa-key', 'description' => 'เพิ่ม/ปิด/ทดสอบ key ของ Gemini, OpenAI, Claude, Groq, ElevenLabs ฯลฯ — ระบบหมุนใช้อัตโนมัติ + ดูเครดิตคงเหลือ'],
                ['label' => 'การใช้งานและค่าใช้จ่าย', 'route' => 'admin.ai-api-keys.usage-dashboard', 'icon' => 'fas fa-chart-line', 'description' => 'กราฟการใช้ token และค่าใช้จ่ายของแต่ละ key'],
                ['label' => 'ประวัติการเรียก AI', 'route' => 'admin.ai-api-keys.logs', 'icon' => 'fas fa-clock-rotate-left', 'description' => 'ประวัติการเรียกแต่ละครั้ง สำเร็จ/ล้มเหลว'],
                ['label' => 'ElevenLabs (เสียงตัวละคร)', 'route' => 'admin.fortune.character-voices.index', 'icon' => 'fas fa-microphone', 'description' => 'หมุนหลายบัญชี ElevenLabs + เครดิตคงเหลือ + เลือกโมเดลและเสียง'],
            ],
        ],

        // ───────────────────────────── ระบบ ─────────────────────────────

        [
            'id' => 'analytics',
            'section' => 'system',
            'label' => 'สถิติและรายงาน',
            'icon' => 'fas fa-chart-column',
            'route' => null,
            'order' => 800,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมระบบ', 'route' => 'admin.analytics.index', 'icon' => 'fas fa-gauge-high', 'description' => 'System Analytics'],
                ['label' => 'รายงานรวมทุกฝ่าย', 'route' => 'admin.unified-reports.index', 'icon' => 'fas fa-file-lines'],
                ['label' => 'สถิติการเข้าชม', 'route' => 'admin.analytics.page-views.index', 'icon' => 'fas fa-eye', 'description' => 'Page Views Analytics'],
                ['label' => 'ผู้เข้าชมตอนนี้', 'route' => 'admin.analytics.page-views.realtime', 'icon' => 'fas fa-bolt', 'description' => 'ดูการเข้าชมแบบเรียลไทม์'],
                ['label' => 'หน้าที่ถูกเปิด', 'route' => 'admin.analytics.page-views.pages', 'icon' => 'fas fa-file-lines', 'description' => 'รายละเอียดแต่ละหน้า'],
                ['label' => 'ที่มาของผู้เข้าชม', 'route' => 'admin.analytics.page-views.sources', 'icon' => 'fas fa-link', 'description' => 'แหล่งที่มาของผู้เยี่ยมชม'],
                ['label' => 'อุปกรณ์ผู้เข้าชม', 'route' => 'admin.analytics.page-views.devices', 'icon' => 'fas fa-mobile-screen', 'description' => 'สถิติตามอุปกรณ์/Browser'],
                ['label' => '---', 'route' => null],
                ['label' => 'ตั้งค่า SEO', 'route' => 'admin.seo.index', 'icon' => 'fas fa-magnifying-glass', 'description' => 'ตั้งค่า Meta Tags และ SEO'],
            ],
        ],

        // 📱 แอปเป็น standalone — แอดมินคุมได้เฉพาะ push, แบนเนอร์, สถิติเครื่อง + 🔗 จับคู่แอปแอดมิน
        [
            'id' => 'mobile-app',
            'section' => 'system',
            'label' => 'แอปมือถือ',
            'icon' => 'fas fa-mobile-screen',
            'route' => null,
            'order' => 801,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมแอป', 'route' => 'admin.mobile-app.index', 'icon' => 'fas fa-mobile-alt', 'description' => 'จัดการแอพมือถือ'],
                ['label' => 'ส่ง Push', 'route' => 'admin.mobile-app.push.index', 'icon' => 'fas fa-bell', 'description' => 'ส่งข้อความถึงผู้ใช้'],
                ['label' => 'แบนเนอร์แคมเปญแอป', 'route' => 'admin.app-banners.index', 'icon' => 'fas fa-ad', 'description' => 'แบนเนอร์หน้าแรก/ตลาดไทยพร้อม/ไรเดอร์/ร้านค้าในแอป พร้อมพรีวิว'],
                ['label' => 'จับคู่แอปแอดมิน', 'route' => 'admin.mobile-pair.index', 'icon' => 'fas fa-qrcode', 'description' => 'สแกน QR เข้าแอปไทยพร้อม แอดมิน · ดู/ถอดเครื่องที่จับคู่แล้ว'],
                ['label' => 'สถิติเครื่องที่ใช้แอป', 'route' => 'admin.mobile-app.analytics.index', 'icon' => 'fas fa-chart-bar', 'description' => 'สถิติเครื่องที่ลงทะเบียน'],
            ],
        ],

        // 🔑 เข้าสู่ระบบด้วยบัญชีภายนอก (ใช้ทั้งเว็บและแอป) — LINE ตั้งที่ LINE OA → ตั้งค่า LINE OA
        [
            'id' => 'login-auth',
            'section' => 'system',
            'label' => 'การเข้าสู่ระบบ',
            'icon' => 'fas fa-right-to-bracket',
            'route' => null,
            'order' => 802,
            'permissions' => [],
            'submenu' => [
                ['label' => 'เข้าสู่ระบบด้วย Facebook', 'route' => 'admin.auth.facebook-oauth.index', 'icon' => 'fab fa-facebook', 'description' => 'App ID / App Secret ของ Facebook Login'],
                ['label' => 'เข้าสู่ระบบด้วย Google', 'route' => 'admin.auth.google-oauth.index', 'icon' => 'fab fa-google', 'description' => 'Client ID / Client secret จาก Google Cloud'],
                ['label' => 'ตั้งค่า OTP', 'route' => 'admin.otp.settings', 'icon' => 'fas fa-mobile-alt'],
                ['label' => 'ตั้งค่า 2FA', 'route' => 'admin.two-factor.settings', 'icon' => 'fas fa-key'],
            ],
        ],

        [
            'id' => 'security',
            'section' => 'system',
            'label' => 'ความปลอดภัย',
            'icon' => 'fas fa-shield-halved',
            'route' => null,
            'order' => 803,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ภาพรวมความปลอดภัย', 'route' => 'admin.security.index', 'icon' => 'fas fa-shield-alt'],
                ['label' => 'ภัยคุกคามและ IP เสี่ยง', 'route' => 'admin.security.threat-intelligence', 'icon' => 'fas fa-bug'],
                ['label' => 'สถิติความปลอดภัย', 'route' => 'admin.security.analytics', 'icon' => 'fas fa-chart-line'],
                ['label' => 'ป้องกันการละเมิด', 'route' => 'admin.anti-abuse.dashboard', 'icon' => 'fas fa-user-shield', 'description' => 'Anti-Abuse System'],
                ['label' => 'Cloudflare', 'route' => 'admin.cloudflare.index', 'icon' => 'fas fa-cloud', 'description' => 'จัดการ CDN'],
            ],
        ],

        [
            'id' => 'settings',
            'section' => 'system',
            'label' => 'ตั้งค่าระบบ',
            'icon' => 'fas fa-gear',
            'route' => null,
            'order' => 804,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ตั้งค่าทั่วไป', 'route' => 'admin.settings.index', 'icon' => 'fas fa-cog'],
                ['label' => 'ข้อมูลเว็บไซต์', 'route' => 'admin.site-settings.index', 'icon' => 'fas fa-globe'],
                ['label' => 'แถบหัวเว็บ', 'route' => 'admin.header-settings.index', 'icon' => 'fas fa-window-maximize'],
                ['label' => 'Google Maps', 'route' => 'admin.settings.google-maps', 'icon' => 'fas fa-map-location-dot'],
                ['label' => 'ตั้งค่าอ่านเอกสาร (OCR)', 'route' => 'admin.settings.ocr', 'icon' => 'fas fa-file-image'],
                ['label' => 'สโลแกน', 'route' => 'admin.slogans.index', 'icon' => 'fas fa-quote-left'],
                ['label' => 'คลังไอคอน', 'route' => 'admin.icons.index', 'icon' => 'fas fa-icons', 'description' => 'จัดการไอคอนระบบ'],
                ['label' => 'เครื่องมือลอย', 'route' => 'admin.floating-tools.index', 'icon' => 'fas fa-toolbox', 'description' => 'Floating Widgets'],
                ['label' => 'แคช', 'route' => 'admin.cache.index', 'icon' => 'fas fa-database'],
                ['label' => 'คู่มือผู้ดูแลระบบ', 'route' => 'admin.user-guide.index', 'icon' => 'fas fa-book-open'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | หมวดของเมนูแอดมิน (หัวข้อใหญ่ใน sidebar) — เรียงตามลำดับที่แสดง
    |--------------------------------------------------------------------------
    |
    | กติกาจัดหมวด (2026-12-22 เจ้าของสั่ง "จัดหมวดหมู่ใหม่ให้ดี ไม่มั่ว"):
    |   1. ทุกกลุ่มใน 'admin' ต้องมี 'section' ตรงกับคีย์ด้านล่าง (ยกเว้นลิงก์บนสุด 2 อัน)
    |   2. หน้าหนึ่งอยู่ในเมนูที่เดียว — ห้ามใส่ซ้ำสองกลุ่ม (ยกเว้นเสียงตัวละครที่อยู่ในคีย์ AI ด้วย)
    |   3. ในกลุ่ม: ภาพรวม → งานที่ใช้บ่อย → รายงาน → เส้นคั่น → ตั้งค่า
    |   4. กลุ่มละไม่เกิน ~11 รายการ ป้ายภาษาไทย ไม่มีอีโมจิ ใช้ไอคอน Font Awesome
    |   ตรวจโดย tests/Feature/Admin/AdminMenuStructureTest.php
    |
    */

    'sections' => [
        'admin' => [
            'daily' => ['label' => 'งานประจำวัน', 'icon' => 'fas fa-inbox'],
            'finance' => ['label' => 'การเงิน', 'icon' => 'fas fa-coins'],
            'members' => ['label' => 'สมาชิกและเครือข่าย', 'icon' => 'fas fa-users'],
            'shops' => ['label' => 'ร้านค้าและสินค้า', 'icon' => 'fas fa-store'],
            'services' => ['label' => 'ไรเดอร์และบริการ', 'icon' => 'fas fa-motorcycle'],
            'fortune' => ['label' => 'ดูดวง', 'icon' => 'fas fa-moon'],
            'comms' => ['label' => 'สื่อสารและ AI', 'icon' => 'fas fa-comments'],
            'system' => ['label' => 'ระบบ', 'icon' => 'fas fa-gear'],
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
        // 🎓 (2026-12-28) ห้องเรียนเศรษฐี — อยู่บนสุดเสมอ เหนือเมนูปักหมุด (featured = วาดด้วย x-classroom.menu-link)
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],

        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => '📊',
            'route' => 'seller.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — รังยังไม่เปิดสาธารณะ = เห็นเฉพาะซูเปอร์แอดมิน (App\Support\HiveLink)
        [
            'id' => 'hive',
            'label' => 'รังไทยพร้อม',
            'icon' => '🐝',
            'route' => 'hive.enter',
            'order' => 0,
            'permissions' => [],
            'condition' => 'hiveVisible',
            'strict_condition' => true,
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
                ['label' => 'QR และป้ายสินค้า', 'route' => 'qr-barcode.index', 'description' => 'ทำ QR ป้ายราคา และป้ายตั้งโต๊ะจากสินค้าในร้าน'],
                ['label' => 'ป้ายไวนิลหน้าร้าน', 'route' => 'qr-barcode.vinyl', 'description' => 'ดาวน์โหลดป้าย 1-3 เมตร มีชื่อร้านและ QR พร้อมส่งร้านพิมพ์'],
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
                // 'เครื่อง POS (API Key)' ซ่อนไว้ 2026-12-23: โปรแกรม POS บนคอมพิวเตอร์ยังเปิดใช้ไม่ได้ (หน้าเดิมยังเข้าได้เพื่อบล็อก/ลบ Key เก่า)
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
                ['label' => 'ออเดอร์ที่ต้องชี้แจง', 'route' => 'seller.order-cases.index', 'description' => 'ออเดอร์ที่จ่ายแล้วแต่ร้านปฏิเสธหรือไม่กดรับ'],
                ['label' => 'สายจากลูกค้า', 'route' => 'seller.calls.index', 'description' => 'ลูกค้าที่โทรสอบถามร้าน และสายที่ไม่ได้รับ'],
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
                ['label' => '🛵 ไรเดอร์ของร้าน', 'route' => 'seller.riders.index', 'description' => 'ไรเดอร์คนโปรดและที่แบน ใช้กับบิลจากเครื่อง POS'],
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
                ['label' => 'หนังสือรับรอง 50 ทวิ', 'route' => 'user.wallet.tax-certificates.index'],
            ],
        ],

        [
            'id' => 'direct-payment',
            'label' => 'รับชำระเงินตรง',
            'icon' => '🏦',
            'route' => null,
            'order' => 4.5,
            'permissions' => [],
            // ซ่อนไว้จนกว่าจะมีแพ็กเกจร้านที่เปิดสิทธิ์รับชำระเงินตรง (App\Support\DirectPayment)
            'condition' => 'directPaymentOffered',
            'strict_condition' => true,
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
                ['label' => '💡 คำแนะนำร้าน', 'route' => 'seller.analytics.ai-insights'],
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
                ['label' => '🏪 ข้อมูลร้าน ภาษี & การส่ง', 'route' => 'seller.store.settings', 'description' => 'ชื่อร้าน ที่อยู่ VAT วิธีส่ง และจุดรับของ'],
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
            // 🤖 (2026-12-25) เจ้าของสั่ง: เห็นเฉพาะร้านที่ซื้อแพ็กเกจที่มีแชทบอท AI (VendorStore::hasBotPackage)
            'condition' => 'hasBotPackage',
            'submenu' => [
                ['label' => 'บอทของฉัน', 'route' => 'chatbot.index'],
                ['label' => 'สร้างบอทใหม่', 'route' => 'chatbot.create'],
                ['label' => 'ตลาดบอท', 'route' => 'chatbot.marketplace.index'],
                // 🚫 (2026-09-25 · SELLER-25) ไม่มีเมนู "บอทที่เช่า" / "รายได้ของฉัน"
                //    (2026-12-25) สอง route นี้เปิดได้แล้ว พาไปหน้า my-rentals และ owner-dashboard/earnings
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
        // 🎓 (2026-12-28) ห้องเรียนเศรษฐี — อยู่บนสุดเสมอ เหนือเมนูปักหมุด (featured = วาดด้วย x-classroom.menu-link)
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],

        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => '📊',
            'route' => 'user.dashboard',
            'order' => 0,
            'permissions' => [],
        ],

        // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — รังยังไม่เปิดสาธารณะ = เห็นเฉพาะซูเปอร์แอดมิน (App\Support\HiveLink)
        [
            'id' => 'hive',
            'label' => 'รังไทยพร้อม',
            'icon' => '🐝',
            'route' => 'hive.enter',
            'order' => 0,
            'permissions' => [],
            'condition' => 'hiveVisible',
            'strict_condition' => true,
        ],

        // 👑 (2027-01-01) ทางเข้าแผงบริหาร — เห็นเฉพาะคนที่มีสิทธิ์
        [
            'id' => 'ceo-panel',
            'label' => 'แผง CEO',
            'icon' => '👑',
            'route' => 'user.ceo.dashboard',
            'order' => 0.1,
            'permissions' => [],
            'condition' => 'ceoPanel',
            'strict_condition' => true,
        ],
        [
            'id' => 'zone-panel',
            'label' => 'แผงผู้จัดการเขต',
            'icon' => '🏢',
            'route' => 'user.zone-office.dashboard',
            'order' => 0.2,
            'permissions' => [],
            'condition' => 'zonePanel',
            'strict_condition' => true,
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

        // 🏆 (2026-12-27) ทำเนียบคนเก่ง — 50 อันดับแรก 9 ด้าน นับจากรายการจริง ไม่แสดง CEO/superadmin
        [
            'id' => 'hall-of-fame',
            'label' => 'ทำเนียบคนเก่ง',
            'icon' => '🏆',
            'route' => 'user.hall-of-fame.index',
            'order' => 3.5,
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
                ['label' => 'หนังสือรับรอง 50 ทวิ', 'route' => 'user.wallet.tax-certificates.index'],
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
                ['label' => '👑 ผังผู้บริหาร', 'route' => 'user.mlm.management', 'description' => 'ค่าบริหารสายงานจาก GP ค่าเที่ยว และค่าหิ้ว 20 ชั้น'],
                ['label' => 'ลีดเดอร์บอร์ด', 'route' => 'user.ranks.leaderboard', 'icon' => '🏆'],
                ['label' => '💼 บัตรแนะนำตัว', 'route' => 'user.business-card.index', 'description' => 'นามบัตรพร้อม QR ชวนต่อสายงาน'],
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

        // 🎥 ห้องประชุม (2026-12-30) — เปิดห้องได้เฉพาะผู้ดูแลระบบสูงสุด CEO และผู้จัดการเขตที่อนุมัติแล้ว คนอื่นเข้าด้วยลิงก์เชิญ
        [
            'id' => 'meeting-calendar',
            'label' => 'ปฏิทินห้องประชุม',
            'icon' => '📅',
            'route' => 'meeting.calendar',
            'order' => 12,
            'permissions' => [],
        ],
        [
            'id' => 'meeting-rooms',
            'label' => 'ห้องประชุม',
            'icon' => '🎥',
            'route' => 'meeting.index',
            'order' => 12,
            'permissions' => [],
            'condition' => 'canHostMeetings',
            'strict_condition' => true,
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

        // 📋 รายงานเขต (2026-12-25) — ตารางการจองทุกอำเภอ พิมพ์ได้ เห็นเฉพาะไอดี CEO และซูเปอร์แอดมิน
        [
            'id' => 'zone-report',
            'label' => 'รายงานเขต',
            'icon' => '📋',
            'route' => 'user.zone-map.report.index',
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
                ['label' => '📁 คลังเอกสารและคลิป', 'route' => 'user.marketing.library.index', 'description' => 'โหลดแผ่นพับ รูป สไลด์ และคลิปช่องไทยพร้อม'],
                ['label' => 'สตูดิโอ QR และบาร์โค้ด', 'route' => 'qr-barcode.index', 'description' => 'QR จากสินค้าในร้าน ป้ายตั้งโต๊ะ และป้ายราคา'],
                ['label' => 'คลัง QR ของฉัน', 'route' => 'qr-barcode.library', 'description' => 'ดูยอดสแกนและเปลี่ยนปลายทาง'],
                ['label' => 'ป้ายไวนิลหน้าร้าน', 'route' => 'qr-barcode.vinyl', 'description' => 'ป้ายติดหน้าร้าน มีชื่อร้านและ QR ของร้านคุณ'],
                ['label' => 'จำลองรายได้', 'route' => 'user.mlm.income-simulator', 'description' => 'ลองทุกบทบาทด้วยอัตราจริงของระบบ'],
                ['label' => 'จำลองปันผล', 'route' => 'user.mlm.dividend-simulator', 'description' => 'หนึ่งออเดอร์แบ่ง GP ค่าส่ง ค่าหิ้ว และ PV ให้ใครเท่าไร'],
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

        // 🛒 (2026-09-26) ช้อป/ตลาดไทยพร้อม/ไรเดอร์ อยู่กลุ่มเดียวกันถัดจากกระเป๋าเงิน (audit RIDER-07 / GAP-01: เดิมไม่มีทางเข้าเลย)
        [
            'id' => 'my-orders',
            'label' => 'คำสั่งซื้อของฉัน',
            'icon' => '🧾',
            'route' => null,
            'order' => 7.2,
            'permissions' => [],
            'submenu' => [
                ['label' => '🛍️ ออเดอร์ร้าน e-commerce', 'route' => 'orders.index', 'description' => 'สินค้าที่สั่งจากร้าน e-commerce'],
                ['label' => '🥬 ออเดอร์ตลาดไทยพร้อม', 'route' => 'taladsod.orders', 'description' => 'ของสดและอาหารจากตลาดไทยพร้อม'],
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
            'label' => 'ตลาดไทยพร้อม',
            'icon' => '🥬',
            'route' => 'taladsod.home',
            'order' => 7.4,
            'permissions' => [],
        ],

        // 🛒 (2026-09-26) ร้านตลาดไทยพร้อม/รถเข็นของฉัน — ยังไม่มีร้านจะถูกพาไปหน้าสมัครเปิดร้านเอง
        [
            'id' => 'taladsod-shop',
            'label' => 'จัดการร้านตลาดไทยพร้อม',
            'icon' => '🛒',
            'route' => 'taladsod.seller.dashboard',
            'order' => 7.45,
            'permissions' => [],
        ],

        // 🏍️ ทางเข้าแผงไรเดอร์ /rider (เมนูของแผงอยู่ที่กลุ่ม 'rider' ด้านล่าง) — ยังไม่สมัครจะถูกพาไปหน้าสมัคร / รอตรวจไปหน้าสถานะเอง
        [
            'id' => 'rider',
            'label' => 'ไรเดอร์',
            'icon' => '🏍️',
            'route' => 'user.rider.dashboard',
            'order' => 7.5,
            'permissions' => [],
        ],

        // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — รังยังไม่เปิดสาธารณะ = เห็นเฉพาะซูเปอร์แอดมิน (App\Support\HiveLink)
        [
            'id' => 'hive',
            'label' => 'รังไทยพร้อม',
            'icon' => 'fas fa-people-group',
            'route' => 'hive.enter',
            'order' => 1,
            'permissions' => [],
            'condition' => 'hiveVisible',
            'strict_condition' => true,
        ],

        // 🧰 ทางเข้าแผงผู้รับงานช่างและบริการ /provider (เมนูของแผงอยู่ที่กลุ่ม 'provider' ด้านล่าง) — ยังไม่สมัครไปหน้าสมัคร / รอตรวจไปหน้าสถานะเอง
        [
            'id' => 'provider',
            'label' => 'รับงานช่างและบริการ',
            'icon' => '🧰',
            'route' => 'provider.dashboard',
            'order' => 7.52,
            'permissions' => [],
        ],

        // 🐝 (2027-01-02) ชุมชนรังไทยพร้อม — รังยังไม่เปิดสาธารณะ = เห็นเฉพาะซูเปอร์แอดมิน (App\Support\HiveLink)
        [
            'id' => 'hive',
            'label' => 'รังไทยพร้อม',
            'icon' => 'fas fa-people-group',
            'route' => 'hive.enter',
            'order' => 1,
            'permissions' => [],
            'condition' => 'hiveVisible',
            'strict_condition' => true,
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
            'label' => 'เปิดร้าน e-commerce',
            'icon' => '🏪',
            'route' => 'user.seller-apply.index',
            'order' => 7.6,
            'permissions' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | แผงไรเดอร์ (/rider) — แยกจากเมนูสมาชิก
    |--------------------------------------------------------------------------
    | เมนูเปลี่ยนตามขั้นของการเป็นไรเดอร์ (condition rider* ใน MenuService) · strict_condition = แอดมินก็เห็นตามขั้นจริงของตัวเอง
    | แถบล่างมือถือของแผงนี้อยู่ที่ App\Support\RiderPanel::tabs()
    */
    'rider' => [
        // 🎓 (2026-12-28) ห้องเรียนเศรษฐี — อยู่บนสุดเสมอ เหนือเมนูปักหมุด (featured = วาดด้วย x-classroom.menu-link)
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],

        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => 'fas fa-gauge-high',
            'route' => 'user.rider.dashboard',
            'order' => 1,
            'permissions' => [],
            'condition' => 'riderWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'jobs',
            'label' => 'งานของฉัน',
            'icon' => 'fas fa-motorcycle',
            'route' => 'user.rider.jobs',
            'order' => 2,
            'permissions' => [],
            'condition' => 'riderWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'earnings',
            'label' => 'รายได้และถอนเงิน',
            'icon' => 'fas fa-sack-dollar',
            'route' => 'user.rider.earnings',
            'order' => 3,
            'permissions' => [],
            'condition' => 'riderWorking',
            'strict_condition' => true,
        ],
        // 🧮 เปิดได้ทุกขั้น — คนที่กำลังจะสมัครก็ลองดูรายได้ก่อนได้
        [
            'id' => 'fee-simulator',
            'label' => 'ลองคิดค่าส่ง',
            'icon' => 'fas fa-calculator',
            'route' => 'user.rider.fee-simulator',
            'order' => 3.5,
            'permissions' => [],
        ],
        [
            'id' => 'status',
            'label' => 'สถานะใบสมัคร',
            'icon' => 'fas fa-hourglass-half',
            'route' => 'user.rider.status',
            'order' => 1,
            'permissions' => [],
            'condition' => 'riderApplying',
            'strict_condition' => true,
        ],
        [
            'id' => 'apply',
            'label' => 'สมัครเป็นไรเดอร์',
            'icon' => 'fas fa-user-plus',
            'route' => 'user.rider.register',
            'order' => 2,
            'permissions' => [],
            'condition' => 'riderNone',
            'strict_condition' => true,
        ],
        [
            'id' => 'application',
            'label' => 'แก้ไขใบสมัคร',
            'icon' => 'fas fa-file-pen',
            'route' => 'user.rider.register',
            'order' => 2,
            'permissions' => [],
            'condition' => 'riderApplying',
            'strict_condition' => true,
        ],
        [
            'id' => 'card',
            'label' => 'บัตรไรเดอร์',
            'icon' => 'fas fa-id-badge',
            'route' => 'user.rider.card',
            'order' => 4,
            'permissions' => [],
            'condition' => 'riderApproved',
            'strict_condition' => true,
        ],
        [
            'id' => 'documents',
            'label' => 'เอกสาร',
            'icon' => 'fas fa-folder-open',
            'route' => 'user.rider.documents',
            'order' => 5,
            'permissions' => [],
            'condition' => 'riderAny',
            'strict_condition' => true,
        ],
        [
            'id' => 'settings',
            'label' => 'ตั้งค่า',
            'icon' => 'fas fa-sliders',
            'route' => 'user.rider.settings',
            'order' => 6,
            'permissions' => [],
            'condition' => 'riderWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'help',
            'label' => 'ช่วยเหลือ',
            'icon' => 'fas fa-life-ring',
            'route' => null,
            'order' => 9,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แจ้งปัญหาถึงทีมงาน', 'route' => 'user.tickets.create'],
                ['label' => 'บล็อกและรายงาน', 'route' => 'user.moderation.index'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | แผง CEO (/user/ceo) และแผงผู้จัดการเขต (/user/zone-office) — 2027-01-01
    |--------------------------------------------------------------------------
    | สิทธิ์และแถบล่างมือถืออยู่ที่ App\Support\LeadershipPanel
    */
    'ceo' => [
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],
        [
            'id' => 'dashboard',
            'label' => 'ภาพรวมแพลตฟอร์ม',
            'icon' => 'fas fa-gauge-high',
            'route' => 'user.ceo.dashboard',
            'order' => 1,
            'permissions' => [],
        ],
        [
            'id' => 'team',
            'label' => 'ทีมผู้จัดการเขต',
            'icon' => 'fas fa-people-group',
            'route' => 'user.ceo.team',
            'order' => 2,
            'permissions' => [],
        ],
        [
            'id' => 'tasks',
            'label' => 'มอบหมายงาน',
            'icon' => 'fas fa-list-check',
            'route' => 'user.ceo.tasks',
            'order' => 3,
            'permissions' => [],
        ],
        [
            'id' => 'announcements',
            'label' => 'ประกาศถึงทีม',
            'icon' => 'fas fa-bullhorn',
            'route' => 'user.ceo.announcements',
            'order' => 4,
            'permissions' => [],
        ],
        [
            'id' => 'meetings',
            'label' => 'ประชุม',
            'icon' => 'fas fa-video',
            'route' => null,
            'order' => 5,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ห้องประชุมของฉัน', 'route' => 'meeting.index', 'description' => 'สร้างห้อง เข้าห้อง ส่งลิงก์เชิญ', 'condition' => 'canHostMeetings', 'strict_condition' => true],
                ['label' => 'ปฏิทินห้องประชุม', 'route' => 'meeting.calendar', 'description' => 'วันว่างและโควตาห้อง'],
            ],
        ],
        [
            'id' => 'charts',
            'label' => 'ผัง',
            'icon' => 'fas fa-sitemap',
            'route' => null,
            'order' => 6,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ผังองค์กร', 'route' => 'user.ceo.org', 'description' => 'ภาค ผู้จัดการเขต และผังผู้บริหารทั้งระบบ'],
                ['label' => 'ผังผู้บริหารของฉัน', 'route' => 'user.mlm.management', 'description' => 'สายงานของฉัน 20 ชั้น'],
                ['label' => 'ผังผู้บริโภคของฉัน', 'route' => 'user.mlm.genealogy', 'description' => 'สายงาน PV ของฉัน'],
            ],
        ],
        [
            'id' => 'zones',
            'label' => 'เขตทั่วประเทศ',
            'icon' => 'fas fa-map-location-dot',
            'route' => null,
            'order' => 7,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แผนที่เขต', 'route' => 'user.zone-map.index', 'description' => 'แผนที่ทั้งประเทศและแชทกับผู้จัดการเขต'],
                ['label' => 'รายงานเขต', 'route' => 'user.zone-map.report.index', 'description' => 'ทุกอำเภอ พิมพ์ได้ โหลด CSV ได้'],
                ['label' => 'แต่งตั้งผู้จัดการเขต', 'route' => 'user.zone-appointments.index', 'description' => 'หนังสือแต่งตั้งและใบประกาศ'],
            ],
        ],
        [
            'id' => 'tools',
            'label' => 'เครื่องมือ',
            'icon' => 'fas fa-toolbox',
            'route' => null,
            'order' => 8,
            'permissions' => [],
            'submenu' => [
                ['label' => 'จำลองปันผล', 'route' => 'user.mlm.dividend-simulator', 'description' => 'หนึ่งออเดอร์แบ่งให้ใครเท่าไร'],
                ['label' => 'คลังเอกสารและคลิป', 'route' => 'user.marketing.library.index', 'description' => 'เอกสารนำเสนอและสื่อการตลาด'],
            ],
        ],
        [
            'id' => 'back',
            'label' => 'กลับหน้าสมาชิก',
            'icon' => 'fas fa-arrow-left',
            'route' => 'user.dashboard',
            'order' => 99,
            'permissions' => [],
        ],
    ],

    'zone' => [
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],
        [
            'id' => 'dashboard',
            'label' => 'ภาพรวมเขตของฉัน',
            'icon' => 'fas fa-gauge-high',
            'route' => 'user.zone-office.dashboard',
            'order' => 1,
            'permissions' => [],
        ],
        [
            'id' => 'zones',
            'label' => 'ผังเขตของฉัน',
            'icon' => 'fas fa-sitemap',
            'route' => 'user.zone-office.zones',
            'order' => 2,
            'permissions' => [],
        ],
        [
            'id' => 'shops',
            'label' => 'ร้านในเขต',
            'icon' => 'fas fa-store',
            'route' => 'user.zone-office.shops',
            'order' => 3,
            'permissions' => [],
        ],
        [
            'id' => 'tasks',
            'label' => 'งานที่ได้รับ',
            'icon' => 'fas fa-list-check',
            'route' => 'user.zone-office.tasks',
            'order' => 4,
            'permissions' => [],
        ],
        [
            'id' => 'announcements',
            'label' => 'ประกาศจาก CEO',
            'icon' => 'fas fa-bullhorn',
            'route' => 'user.zone-office.announcements',
            'order' => 5,
            'permissions' => [],
        ],
        [
            'id' => 'meetings',
            'label' => 'ประชุม',
            'icon' => 'fas fa-video',
            'route' => null,
            'order' => 6,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ห้องประชุมของฉัน', 'route' => 'meeting.index', 'description' => 'สร้างห้อง เข้าห้อง ส่งลิงก์เชิญ', 'condition' => 'canHostMeetings', 'strict_condition' => true],
                ['label' => 'ปฏิทินห้องประชุม', 'route' => 'meeting.calendar', 'description' => 'วันว่างและโควตาห้อง'],
            ],
        ],
        [
            'id' => 'charts',
            'label' => 'ทีมและผัง',
            'icon' => 'fas fa-people-group',
            'route' => null,
            'order' => 7,
            'permissions' => [],
            'submenu' => [
                ['label' => 'ทีมของฉัน', 'route' => 'user.mlm.team', 'description' => 'ค้นหาคนในทีม'],
                ['label' => 'ผังผู้บริหาร', 'route' => 'user.mlm.management', 'description' => 'สายงานนักธุรกิจ 20 ชั้น'],
                ['label' => 'ผังผู้บริโภค (PV)', 'route' => 'user.mlm.genealogy', 'description' => 'สายงาน PV'],
            ],
        ],
        [
            'id' => 'map',
            'label' => 'แผนที่ แชท และรายได้เขต',
            'icon' => 'fas fa-map-location-dot',
            'route' => 'user.zone-map.index',
            'order' => 8,
            'permissions' => [],
        ],
        [
            'id' => 'qualification',
            'label' => 'คุณสมบัติผู้จัดการเขต',
            'icon' => 'fas fa-award',
            'route' => 'user.zone-map.qualification',
            'order' => 9,
            'permissions' => [],
            'condition' => 'zoneWaiting',
            'strict_condition' => true,
        ],
        [
            'id' => 'tools',
            'label' => 'เครื่องมือ',
            'icon' => 'fas fa-toolbox',
            'route' => null,
            'order' => 10,
            'permissions' => [],
            'submenu' => [
                ['label' => 'คลังเอกสารและคลิป', 'route' => 'user.marketing.library.index', 'description' => 'เอกสารนำเสนอและสื่อการตลาด'],
                ['label' => 'จำลองปันผล', 'route' => 'user.mlm.dividend-simulator', 'description' => 'หนึ่งออเดอร์แบ่งให้ใครเท่าไร'],
            ],
        ],
        [
            'id' => 'back',
            'label' => 'กลับหน้าสมาชิก',
            'icon' => 'fas fa-arrow-left',
            'route' => 'user.dashboard',
            'order' => 99,
            'permissions' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | แผงผู้รับงานช่างและบริการ (/provider) — แยกจากเมนูสมาชิก
    |--------------------------------------------------------------------------
    | เมนูเปลี่ยนตามขั้นของใบสมัคร (condition provider* ใน MenuService) · strict_condition = แอดมินก็เห็นตามขั้นจริงของตัวเอง
    | แถบล่างมือถือของแผงนี้อยู่ที่ App\Support\ProviderPanel::tabs()
    */
    'provider' => [
        // 🎓 (2026-12-28) ห้องเรียนเศรษฐี — อยู่บนสุดเสมอ เหนือเมนูปักหมุด (featured = วาดด้วย x-classroom.menu-link)
        [
            'id' => 'classroom',
            'label' => 'ห้องเรียนเศรษฐี',
            'icon' => '🎓',
            'image' => 'images/classroom/icons/millionaire.webp',
            'featured' => true,
            'route' => 'user.classroom.index',
            'order' => -100,
            'permissions' => [],
        ],

        [
            'id' => 'dashboard',
            'label' => 'แดชบอร์ด',
            'icon' => 'fas fa-gauge-high',
            'route' => 'provider.dashboard',
            'order' => 1,
            'permissions' => [],
            'condition' => 'providerWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'new-jobs',
            'label' => 'งานใหม่',
            'icon' => 'fas fa-bell-concierge',
            'route' => 'provider.bookings.pending',
            'order' => 2,
            'permissions' => [],
            'condition' => 'providerWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'jobs',
            'label' => 'งานของฉัน',
            'icon' => 'fas fa-screwdriver-wrench',
            'route' => 'provider.bookings.index',
            'order' => 3,
            'permissions' => [],
            'condition' => 'providerWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'earnings',
            'label' => 'รายได้',
            'icon' => 'fas fa-sack-dollar',
            'route' => 'provider.earnings.index',
            'order' => 4,
            'permissions' => [],
            'condition' => 'providerWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'reviews',
            'label' => 'คะแนนและรีวิว',
            'icon' => 'fas fa-star',
            'route' => 'provider.stats.index',
            'order' => 5,
            'permissions' => [],
            'condition' => 'providerWorking',
            'strict_condition' => true,
        ],
        [
            'id' => 'status',
            'label' => 'สถานะใบสมัคร',
            'icon' => 'fas fa-hourglass-half',
            'route' => 'provider.register.status',
            'order' => 1,
            'permissions' => [],
            'condition' => 'providerApplying',
            'strict_condition' => true,
        ],
        [
            'id' => 'apply',
            'label' => 'สมัครรับงานช่างและบริการ',
            'icon' => 'fas fa-user-plus',
            'route' => 'provider.register',
            'order' => 2,
            'permissions' => [],
            'condition' => 'providerNone',
            'strict_condition' => true,
        ],
        [
            'id' => 'profile',
            'label' => 'โปรไฟล์และบัญชีรับเงิน',
            'icon' => 'fas fa-id-badge',
            'route' => 'provider.profile.edit',
            'order' => 6,
            'permissions' => [],
            'condition' => 'providerAny',
            'strict_condition' => true,
        ],
        [
            'id' => 'settings',
            'label' => 'ตั้งค่ารับงาน',
            'icon' => 'fas fa-sliders',
            'route' => 'provider.settings.index',
            'order' => 7,
            'permissions' => [],
            'condition' => 'providerAny',
            'strict_condition' => true,
        ],
        [
            'id' => 'help',
            'label' => 'ช่วยเหลือ',
            'icon' => 'fas fa-life-ring',
            'route' => null,
            'order' => 9,
            'permissions' => [],
            'submenu' => [
                ['label' => 'แจ้งปัญหาถึงทีมงาน', 'route' => 'user.tickets.create'],
                ['label' => 'บล็อกและรายงาน', 'route' => 'user.moderation.index'],
            ],
        ],
    ],

];
