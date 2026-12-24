<?php

/*
 | แบบบัตรสมาชิกและบัตรไรเดอร์ (เจ้าของอนุมัติแบบ 2026-12-24)
 |
 | หน่วยเป็นมิลลิเมตร จุด (0,0) = มุมบนซ้ายของขอบตัด · ขนาดมาตรฐาน CR80 เท่าบัตรเครดิต
 | ค่าในไฟล์นี้คือค่าเริ่มต้น แอดมินปรับทับได้ที่ /admin/id-card (เก็บใน id_card_settings.design)
 |
 | elements: x,y = ตำแหน่ง · size = ขนาดตัวอักษร · w,h = กรอบ · align center = x คือกึ่งกลางข้อความ
 | ภาพพื้นหลังอยู่ที่ public/images/id-cards/{ประเภท}-{รหัส}.webp รวมส่วนเผื่อตัดด้านละ 3 มม. แล้ว
 */

return [
    'member' => [
        'label' => 'บัตรสมาชิก',
        'size' => ['w' => 85.6, 'h' => 54],
        // ระดับ => แบบเริ่มต้น (0 = สมาชิกที่ยังไม่มีระดับ · ระดับที่สูงกว่านี้ใช้แบบสุดท้าย)
        'defaults' => [0 => 'navy', 1 => 'bronze', 2 => 'silver', 3 => 'gold', 4 => 'platinum', 5 => 'diamond', 6 => 'crown', 7 => 'royal', 8 => 'legend'],
        'elements' => [
            'logo' => ['name' => 'โลโก้', 'x' => 6, 'y' => 5, 'w' => 27],
            'photo' => ['name' => 'รูปสมาชิก', 'x' => 6, 'y' => 18, 'w' => 20.5, 'h' => 25.6, 'radius' => 1.8, 'border' => 0.5],
            'label' => ['name' => 'ประเภทบัตร', 'x' => 30.5, 'y' => 17.2, 'size' => 2.35, 'w' => 49],
            'name' => ['name' => 'ชื่อสมาชิก', 'x' => 30.5, 'y' => 20.6, 'size' => 4.8, 'w' => 49],
            'code' => ['name' => 'รหัสสมาชิก', 'x' => 30.5, 'y' => 28, 'size' => 4, 'w' => 49],
            'rank' => ['name' => 'ระดับ', 'x' => 30.5, 'y' => 35, 'size' => 3.5, 'w' => 34],
            'stars' => ['name' => 'ดาว', 'x' => 30.5, 'y' => 40.6, 'size' => 2.5, 'w' => 34],
            'since' => ['name' => 'วันที่เป็นสมาชิก', 'x' => 30.5, 'y' => 46.9, 'size' => 1.95, 'w' => 34],
            'site' => ['name' => 'เว็บไซต์', 'x' => 6, 'y' => 46.9, 'size' => 1.95, 'w' => 23],
            'qr' => ['name' => 'QR ตรวจสอบบัตร', 'x' => 66.8, 'y' => 35.6, 'w' => 13, 'h' => 13],
        ],
        'texts' => [
            'label' => 'บัตรสมาชิก · MEMBER CARD',
            'site' => 'thaiprompt.online',
            'rules_title' => 'เงื่อนไขการใช้บัตร',
            'rules' => ['ใช้ได้เฉพาะเจ้าของชื่อบนบัตร โอนให้ผู้อื่นไม่ได้', 'ใช้แทนบัตรประชาชนหรือเอกสารราชการไม่ได้', 'สแกน QR เพื่อตรวจสอบสถานะล่าสุดของสมาชิก'],
        ],
        'arts' => [
            'navy' => ['name' => 'รอยัลเนวี่', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#050B1C', 'accent' => '#F0CB7E', 'name' => '#FFFFFF', 'sub' => '#C9D4E6']],
            'bronze' => ['name' => 'สำริด', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#1C100A', 'accent' => '#EDB184', 'name' => '#FFFFFF', 'sub' => '#E3D2C6']],
            'silver' => ['name' => 'เงิน', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#17191D', 'accent' => '#E3E8EE', 'name' => '#FFFFFF', 'sub' => '#CDD2D8']],
            'gold' => ['name' => 'ทอง', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#121006', 'accent' => '#FFD96B', 'name' => '#FFFFFF', 'sub' => '#DDD5BE']],
            'platinum' => ['name' => 'แพลตินัม', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#0D1A26', 'accent' => '#DCEBF7', 'name' => '#FFFFFF', 'sub' => '#CBD8E3']],
            'diamond' => ['name' => 'เพชร', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#04202A', 'accent' => '#A9F0FF', 'name' => '#FFFFFF', 'sub' => '#C3DEE4']],
            'crown' => ['name' => 'มงกุฎ', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#2A060B', 'accent' => '#FFD27A', 'name' => '#FFFFFF', 'sub' => '#EBCFCB']],
            'royal' => ['name' => 'รอยัล', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#170A2E', 'accent' => '#D9BCFF', 'name' => '#FFFFFF', 'sub' => '#DCD0F0']],
            'legend' => ['name' => 'ตำนาน', 'tone' => 'dark', 'veil' => 60, 'colors' => ['base' => '#0C0512', 'accent' => '#FFA9DC', 'name' => '#FFFFFF', 'sub' => '#E6CFE0']],
            'emerald' => ['name' => 'ประจำยามมรกต', 'tone' => 'dark', 'veil' => 40, 'colors' => ['base' => '#06251A', 'accent' => '#EBCB85', 'name' => '#FFFFFF', 'sub' => '#CFE0D6']],
            'obsidian' => ['name' => 'ออบซิเดียนแบล็ก', 'tone' => 'dark', 'veil' => 40, 'colors' => ['base' => '#0C0C0D', 'accent' => '#EBC678', 'name' => '#FFFFFF', 'sub' => '#CFCFCF']],
            'banknote' => ['name' => 'ลายเส้นธนบัตร', 'tone' => 'light', 'veil' => 95, 'colors' => ['base' => '#FBF7F0', 'accent' => '#8A5A12', 'name' => '#14203A', 'sub' => '#47526A']],
        ],
    ],

    'rider' => [
        'label' => 'บัตรไรเดอร์',
        'size' => ['w' => 54, 'h' => 85.6],
        'defaults' => [0 => 'wing'],
        'elements' => [
            'logo' => ['name' => 'โลโก้', 'x' => 14.5, 'y' => 6.4, 'w' => 25],
            'photo' => ['name' => 'รูปไรเดอร์', 'x' => 14.5, 'y' => 20.5, 'w' => 25, 'h' => 30, 'radius' => 2.2, 'border' => 0.8],
            'label' => ['name' => 'ประเภทบัตร', 'x' => 27, 'y' => 48.2, 'size' => 3.3, 'w' => 44, 'align' => 'center', 'pill' => true],
            'name' => ['name' => 'ชื่อไรเดอร์', 'x' => 27, 'y' => 54.6, 'size' => 4.9, 'w' => 48, 'align' => 'center'],
            'code' => ['name' => 'รหัสไรเดอร์', 'x' => 27, 'y' => 61.4, 'size' => 3.3, 'w' => 48, 'align' => 'center', 'tint' => 'accent'],
            'vehicle' => ['name' => 'พาหนะ', 'x' => 5, 'y' => 68, 'size' => 2.7, 'w' => 28, 'caption' => 'พาหนะ'],
            'plate' => ['name' => 'ทะเบียนรถ', 'x' => 5, 'y' => 74.6, 'size' => 2.7, 'w' => 28, 'caption' => 'ทะเบียน'],
            'qr' => ['name' => 'QR ตรวจสอบบัตร', 'x' => 35.4, 'y' => 68.2, 'w' => 13.6, 'h' => 13.6],
        ],
        'texts' => [
            'label' => 'ไรเดอร์ · RIDER',
            'rules_title' => 'เงื่อนไขการใช้บัตร',
            'rules' => ['แสดงบัตรทุกครั้งที่รับและส่งสินค้า', 'ใช้ได้เฉพาะเจ้าของบัตร ห้ามให้ผู้อื่นใช้แทน', 'บัตรหมดสิทธิ์ทันทีเมื่อบัญชีถูกระงับ', 'พบบัตรหาย แจ้งได้ที่ main.thaiprompt.online'],
        ],
        'arts' => [
            'wing' => ['name' => 'ปีกทองความเร็ว', 'tone' => 'dark', 'veil' => 0, 'colors' => ['base' => '#03122B', 'accent' => '#F3BE5B', 'name' => '#FFFFFF', 'sub' => '#C6D3E6']],
            'orange' => ['name' => 'ส้มสปอร์ต', 'tone' => 'light', 'veil' => 0, 'colors' => ['base' => '#F6F6F8', 'accent' => '#C9480C', 'name' => '#0E1B33', 'sub' => '#4A566E']],
            'road' => ['name' => 'ไฟถนนกลางคืน', 'tone' => 'dark', 'veil' => 0, 'colors' => ['base' => '#04171C', 'accent' => '#FFA24D', 'name' => '#FFFFFF', 'sub' => '#C5D6D6']],
            'carbon' => ['name' => 'คาร์บอนสะท้อนแสง', 'tone' => 'dark', 'veil' => 0, 'colors' => ['base' => '#141517', 'accent' => '#D9F03C', 'name' => '#FFFFFF', 'sub' => '#D0D3D6']],
        ],
    ],
];
