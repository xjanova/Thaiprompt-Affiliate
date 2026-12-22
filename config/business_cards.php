<?php

/**
 * แบบบัตรแนะนำตัว (นามบัตรอิเล็กทรอนิกส์) ของสมาชิก — 10 แบบ
 *
 * แนวออกแบบและพื้นหลังทำใน ChatGPT (เจ้าของสั่ง 2026-12-22) ส่วนตัวหนังสือ โลโก้ รูป และ QR วางด้วยโค้ด
 * ใน public/theme-nova/member/business-card.js — ไฟล์นี้คือค่าการจัดวางที่ตัววาดอ่าน แก้ที่นี่ที่เดียว
 *
 * หน่วยเป็นมิลลิเมตร จุด (0,0) = มุมบนซ้ายของขอบตัด · บัตร 90×54 มม. เผื่อตัดตก 3 มม. รอบด้าน
 *   photo    shape: circle | rsquare | arch | hex | diamond | panel | chamfer
 *   text     กล่องชื่อ + ตำแหน่ง (และข้อมูลติดต่อ ถ้าไม่ได้แยกกล่อง contacts) ย่อตัวอักษรให้พอดีกล่องเอง
 *   noPhoto  ค่าที่ใช้แทนเมื่อปิดรูปหรือไม่มีรูป
 *   scrims   เงาไล่สีรองตัวหนังสือบนพื้นที่มีลาย [x, y, w, h, สี rgba เริ่ม, สี rgba จบ, ทิศ h|v]
 */

return [

    'trim' => ['w' => 90, 'h' => 54],
    'bleed' => 3,
    'default' => 'emerald',

    'designs' => [

        'emerald' => [
            'name' => 'มรกตผู้นำ',
            'name_en' => 'Emerald Authority',
            'mood' => 'หินอ่อนเขียวมรกต สายแร่ทอง หรูแบบผู้บริหาร',
            'tone' => 'dark',
            'fonts' => ['head' => 'Kanit', 'headWeight' => 500, 'body' => 'Sarabun'],
            'colors' => ['name' => '#FFFFFF', 'sub' => '#DCE5DF', 'accent' => '#E2C16F', 'base' => '#04271E'],
            'logo' => ['x' => 6, 'y' => 5.5, 'w' => 27],
            'photo' => ['shape' => 'circle', 'x' => 6, 'y' => 17.5, 'w' => 25, 'h' => 25, 'border' => 0.7],
            'text' => ['x' => 36, 'y' => 15, 'w' => 48, 'h' => 14.5, 'valign' => 'middle', 'size' => 5.4],
            'contacts' => ['x' => 36, 'y' => 31, 'w' => 28, 'h' => 17.5, 'cols' => 1],
            'qr' => ['x' => 67, 'y' => 30.5, 's' => 17],
            'noPhoto' => [
                'scrims' => [[-3, -3, 84, 60, 'rgba(2,28,21,.78)', 'rgba(2,28,21,0)', 'h']],
                'text' => ['x' => 7, 'y' => 16, 'w' => 56, 'h' => 16, 'valign' => 'middle', 'size' => 6.2],
                'contacts' => ['x' => 7, 'y' => 33, 'w' => 54, 'h' => 15.5, 'cols' => 2],
            ],
        ],

        'white' => [
            'name' => 'ขาวอาเตอลิเยร์',
            'name_en' => 'White Atelier',
            'mood' => 'กระดาษขาวปั๊มนูน เส้นทองบาง เรียบที่สุดในชุด',
            'tone' => 'light',
            'fonts' => ['head' => 'IBM Plex Sans Thai', 'headWeight' => 500, 'body' => 'IBM Plex Sans Thai'],
            'colors' => ['name' => '#14203A', 'sub' => '#4B5566', 'accent' => '#9A7430', 'base' => '#FBFBFA'],
            'logo' => ['x' => 12, 'y' => 11, 'w' => 23],
            'photo' => ['shape' => 'rsquare', 'x' => 62.5, 'y' => 10.5, 'w' => 14.5, 'h' => 14.5, 'border' => 0],
            'text' => ['x' => 12, 'y' => 20, 'w' => 47, 'h' => 12, 'valign' => 'bottom', 'size' => 4.8],
            'contacts' => ['x' => 12, 'y' => 33.5, 'w' => 47, 'h' => 11, 'cols' => 2],
            'qr' => ['x' => 62, 'y' => 27, 's' => 15.5, 'caption' => false],
            'noPhoto' => [
                'qr' => ['x' => 60, 'y' => 18.5, 's' => 17, 'caption' => true],
            ],
        ],

        'burgundy' => [
            'name' => 'แดงไวน์เพรสทีจ',
            'name_en' => 'Burgundy Prestige',
            'mood' => 'กำมะหยี่แดงไวน์ ลายพัดอาร์ตเดโค คลาสสิก',
            'tone' => 'dark',
            'fonts' => ['head' => 'Mitr', 'headWeight' => 500, 'body' => 'Sarabun'],
            'colors' => ['name' => '#FFF8EF', 'sub' => '#F0DAD4', 'accent' => '#E8C27A', 'base' => '#33050F'],
            'logo' => ['x' => 58, 'y' => 5.5, 'w' => 27],
            'photo' => ['shape' => 'arch', 'x' => 7, 'y' => 7, 'w' => 24, 'h' => 36, 'border' => 0.7],
            'text' => ['x' => 36, 'y' => 14.5, 'w' => 49, 'h' => 14.5, 'valign' => 'middle', 'size' => 5.2],
            'contacts' => ['x' => 36, 'y' => 31, 'w' => 29, 'h' => 17.5, 'cols' => 1],
            'qr' => ['x' => 68, 'y' => 30.5, 's' => 17],
            'noPhoto' => [
                'text' => ['x' => 32, 'y' => 14.5, 'w' => 53, 'h' => 14.5, 'valign' => 'middle', 'size' => 5.6],
                'contacts' => ['x' => 32, 'y' => 31, 'w' => 33, 'h' => 17.5, 'cols' => 1],
            ],
        ],

        'titanium' => [
            'name' => 'ไทเทเนียมเอดจ์',
            'name_en' => 'Titanium Edge',
            'mood' => 'โลหะขัดเงา มุมตัดคม ดูเป็นสายเทค',
            'tone' => 'light',
            'fonts' => ['head' => 'Anuphan', 'headWeight' => 600, 'body' => 'Anuphan'],
            'colors' => ['name' => '#0F1B2B', 'sub' => '#2C3947', 'accent' => '#7A5A1E', 'base' => '#CDD2D8'],
            'logo' => ['x' => 6, 'y' => 5, 'w' => 26],
            'photo' => ['shape' => 'hex', 'x' => 5.5, 'y' => 14.5, 'w' => 23, 'h' => 25, 'border' => 0.7],
            'text' => ['x' => 32, 'y' => 15, 'w' => 35, 'h' => 23.5, 'valign' => 'middle', 'size' => 5],
            'contacts' => ['x' => 6, 'y' => 40.5, 'w' => 56, 'h' => 9, 'cols' => 2],
            'qr' => ['x' => 68, 'y' => 29.5, 's' => 17, 'caption' => false],
            'noPhoto' => [
                'text' => ['x' => 6, 'y' => 15, 'w' => 57, 'h' => 20, 'valign' => 'middle', 'size' => 6],
                'contacts' => ['x' => 6, 'y' => 37, 'w' => 56, 'h' => 12, 'cols' => 2],
            ],
        ],

        'ocean' => [
            'name' => 'มหาสมุทรแห่งโอกาส',
            'name_en' => 'Ocean Sovereign',
            'mood' => 'ผ้าไหมน้ำเงินเขียว คลื่นพลิ้ว รูปเต็มความสูงบัตร',
            'tone' => 'dark',
            'fonts' => ['head' => 'Prompt', 'headWeight' => 500, 'body' => 'Sarabun'],
            'colors' => ['name' => '#FFFFFF', 'sub' => '#DDEBEC', 'accent' => '#F0D08C', 'base' => '#022E39'],
            'logo' => ['x' => 57, 'y' => 5.5, 'w' => 28],
            'photo' => ['shape' => 'panel', 'x' => -3, 'y' => -3, 'w' => 32, 'h' => 60, 'border' => 0.6],
            'scrims' => [[29, -3, 52, 60, 'rgba(1,34,43,.66)', 'rgba(1,34,43,0)', 'h']],
            'text' => ['x' => 34, 'y' => 14, 'w' => 51, 'h' => 15, 'valign' => 'middle', 'size' => 5.4],
            'contacts' => ['x' => 34, 'y' => 30.5, 'w' => 31, 'h' => 18, 'cols' => 1],
            'qr' => ['x' => 68, 'y' => 30.5, 's' => 17],
            'noPhoto' => [
                'logo' => ['x' => 7, 'y' => 6, 'w' => 28],
                'scrims' => [[-3, -3, 84, 60, 'rgba(1,34,43,.74)', 'rgba(1,34,43,0)', 'h']],
                'text' => ['x' => 7, 'y' => 16, 'w' => 58, 'h' => 16, 'valign' => 'middle', 'size' => 6.2],
                'contacts' => ['x' => 7, 'y' => 34, 'w' => 57, 'h' => 14.5, 'cols' => 2],
            ],
        ],

        'champagne' => [
            'name' => 'หินแชมเปญ',
            'name_en' => 'Champagne Stone',
            'mood' => 'หินทราเวอร์ทีนอบอุ่น เส้นทองตั้ง สุขุมน่าเชื่อถือ',
            'tone' => 'light',
            'fonts' => ['head' => 'Bai Jamjuree', 'headWeight' => 600, 'body' => 'Bai Jamjuree'],
            'colors' => ['name' => '#2B2119', 'sub' => '#4F4235', 'accent' => '#7F5618', 'base' => '#EAD9BE'],
            'logo' => ['x' => 31, 'y' => 7, 'w' => 28],
            'photo' => ['shape' => 'rsquare', 'x' => 6.5, 'y' => 6.5, 'w' => 20, 'h' => 20, 'border' => 0.5],
            'text' => ['x' => 6.5, 'y' => 28, 'w' => 57, 'h' => 11, 'valign' => 'middle', 'size' => 5],
            'contacts' => ['x' => 6.5, 'y' => 40, 'w' => 57, 'h' => 9.5, 'cols' => 2],
            'qr' => ['x' => 66, 'y' => 18, 's' => 17],
            'noPhoto' => [
                'logo' => ['x' => 6.5, 'y' => 7, 'w' => 30],
                'text' => ['x' => 6.5, 'y' => 18, 'w' => 56, 'h' => 17, 'valign' => 'middle', 'size' => 6],
                'contacts' => ['x' => 6.5, 'y' => 37, 'w' => 57, 'h' => 12, 'cols' => 2],
            ],
        ],

        'siam' => [
            'name' => 'สยามมรดกทอง',
            'name_en' => 'Siam Heritage',
            'mood' => 'ลายกนกทองบนผ้าไหมงาช้าง เอกลักษณ์ไทย',
            'tone' => 'light',
            'fonts' => ['head' => 'Trirong', 'headWeight' => 600, 'body' => 'IBM Plex Sans Thai'],
            'colors' => ['name' => '#2C2116', 'sub' => '#54452F', 'accent' => '#876016', 'base' => '#F9EFDD'],
            'logo' => ['x' => 61, 'y' => 12, 'w' => 23],
            'photo' => ['shape' => 'circle', 'x' => 28, 'y' => 5, 'w' => 19, 'h' => 19, 'border' => 0.7],
            'text' => ['x' => 16, 'y' => 24.5, 'w' => 43, 'h' => 12, 'valign' => 'middle', 'align' => 'center', 'size' => 4.8],
            'contacts' => ['x' => 17, 'y' => 37, 'w' => 42, 'h' => 9.5, 'cols' => 2, 'align' => 'center'],
            'qr' => ['x' => 64, 'y' => 24, 's' => 17],
            'noPhoto' => [
                'text' => ['x' => 16, 'y' => 10, 'w' => 43, 'h' => 18, 'valign' => 'middle', 'align' => 'center', 'size' => 5.4],
                'contacts' => ['x' => 17, 'y' => 30, 'w' => 42, 'h' => 14, 'cols' => 1, 'align' => 'center'],
            ],
        ],

        'cobalt' => [
            'name' => 'โคบอลต์โมเมนตัม',
            'name_en' => 'Cobalt Momentum',
            'mood' => 'กระจกน้ำเงินสด พลังงานพุ่งไปข้างหน้า',
            'tone' => 'dark',
            'fonts' => ['head' => 'Kanit', 'headWeight' => 600, 'body' => 'Anuphan'],
            'colors' => ['name' => '#FFFFFF', 'sub' => '#E3EBFF', 'accent' => '#FFD684', 'base' => '#041B7E'],
            'logo' => ['x' => 58, 'y' => 5.5, 'w' => 27],
            'photo' => ['shape' => 'diamond', 'x' => 4, 'y' => 10, 'w' => 33, 'h' => 33, 'border' => 0.8],
            'text' => ['x' => 39, 'y' => 15, 'w' => 46, 'h' => 14, 'valign' => 'middle', 'align' => 'right', 'size' => 5.4],
            'contacts' => ['x' => 57, 'y' => 30.5, 'w' => 28, 'h' => 18, 'cols' => 1, 'align' => 'right'],
            'qr' => ['x' => 38, 'y' => 30.5, 's' => 17],
            'noPhoto' => [
                'text' => ['x' => 30, 'y' => 15, 'w' => 55, 'h' => 14, 'valign' => 'middle', 'align' => 'right', 'size' => 5.8],
            ],
        ],

        'carbon' => [
            'name' => 'คาร์บอนอีลิท',
            'name_en' => 'Carbon Elite',
            'mood' => 'คาร์บอนไฟเบอร์ดำด้าน ขอบทอง เท่แบบซูเปอร์คาร์',
            'tone' => 'dark',
            'fonts' => ['head' => 'Chakra Petch', 'headWeight' => 600, 'body' => 'Chakra Petch'],
            'colors' => ['name' => '#FFFFFF', 'sub' => '#CDD2D9', 'accent' => '#E4BF6C', 'base' => '#0C0D0F'],
            'logo' => ['x' => 6, 'y' => 6.5, 'w' => 28],
            'photo' => ['shape' => 'chamfer', 'x' => 59, 'y' => 5.5, 'w' => 21, 'h' => 23, 'border' => 0.6],
            'text' => ['x' => 6, 'y' => 16, 'w' => 49, 'h' => 16, 'valign' => 'middle', 'size' => 5.4],
            'contacts' => ['x' => 6, 'y' => 34, 'w' => 49, 'h' => 14, 'cols' => 2],
            'qr' => ['x' => 61, 'y' => 31, 's' => 17, 'caption' => false],
            'noPhoto' => [
                'qr' => ['x' => 61, 'y' => 17.5, 's' => 18, 'caption' => true],
            ],
        ],

        'sage' => [
            'name' => 'เซจคอลเลกทีฟ',
            'name_en' => 'Sage Collective',
            'mood' => 'กระดาษเขียวเซจ เงาใบไม้ อบอุ่นเป็นกันเอง',
            'tone' => 'light',
            'fonts' => ['head' => 'Pridi', 'headWeight' => 500, 'body' => 'Sarabun'],
            'colors' => ['name' => '#1D3126', 'sub' => '#384C40', 'accent' => '#6B5116', 'base' => '#D3DECB'],
            'logo' => ['x' => 31, 'y' => 7, 'w' => 27],
            'photo' => ['shape' => 'arch', 'x' => 7, 'y' => 7, 'w' => 20, 'h' => 25, 'border' => 0.6],
            'text' => ['x' => 31, 'y' => 17, 'w' => 34, 'h' => 16, 'valign' => 'middle', 'size' => 4.7],
            'contacts' => ['x' => 7, 'y' => 35.5, 'w' => 56, 'h' => 13, 'cols' => 2],
            'qr' => ['x' => 68, 'y' => 17, 's' => 17],
            'noPhoto' => [
                'logo' => ['x' => 7, 'y' => 7, 'w' => 28],
                'text' => ['x' => 7, 'y' => 17, 'w' => 55, 'h' => 16, 'valign' => 'middle', 'size' => 5.8],
            ],
        ],
    ],
];
