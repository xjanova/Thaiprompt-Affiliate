<?php

/*
|--------------------------------------------------------------------------
| สตูดิโอ QR (/qr-barcode)
|--------------------------------------------------------------------------
| ค่าที่เบราว์เซอร์ใช้วาดและเซิร์ฟเวอร์ใช้ตรวจต้องเป็นชุดเดียวกัน จึงเก็บไว้ที่นี่ที่เดียว
*/
return [
    // จำนวน QR ที่เก็บในคลังได้ต่อคน
    'max_saved' => 500,

    // ขนาดโลโก้ที่ฝังในคลัง (ตัวอักษรของ data URL — ย่อรูปในเบราว์เซอร์ก่อนส่งแล้ว)
    'max_logo_chars' => 120000,

    // เว็บที่ลิงก์สั้นพาไปได้ทันที นอกจากโดเมนของระบบเอง — เว็บอื่นทั้งหมดต้องผ่านหน้าบอกปลายทางก่อน
    // ห้ามใส่เว็บที่มีหน้าส่งต่อไปเว็บอื่นได้ (เช่น google.com/url) เพราะจะกลายเป็นทางลัดของลิงก์หลอก
    'trusted_hosts' => [
        'line.me', 'lin.ee', 'page.line.me', 'liff.line.me',
        'www.facebook.com', 'facebook.com', 'm.facebook.com', 'm.me',
        'www.instagram.com', 'instagram.com', 'www.tiktok.com', 'tiktok.com',
        'youtu.be', 'maps.app.goo.gl',
    ],

    // รูปร่างของจุด กรอบมุม และแก่นมุม
    'bodies' => ['square', 'soft', 'dots', 'liquid', 'bars', 'lines', 'leaf', 'diamond'],
    'frames' => ['square', 'rounded', 'circle', 'leaf', 'thai'],
    'balls' => ['square', 'rounded', 'circle', 'leaf', 'diamond'],
    'fills' => ['solid', 'linear', 'radial'],
    'logos' => ['none', 'brand', 'source', 'upload', 'shop', 'food', 'heart', 'star', 'phone', 'line', 'wifi', 'pin'],
    'plates' => ['circle', 'rounded', 'none'],

    // รูปแบบไฟล์ที่ได้: QR เปล่า / มีกรอบคำชวน / ป้ายตั้งโต๊ะ / ป้ายราคา
    'layouts' => ['qr', 'frame', 'poster', 'tag'],
    'cta_frames' => ['pill', 'bubble', 'ticket', 'ribbon', 'phone'],

    // พื้นหลังป้าย (ภาพวาดเก็บที่ public/images/qr/posters/{id}.webp)
    'posters' => [
        'royal' => ['name' => 'ทองไทย', 'ink' => '#fff4d6', 'accent' => '#f0c96a', 'qr' => '#0d1b3d', 'dark' => true],
        'market' => ['name' => 'ตลาดไทยพร้อม', 'ink' => '#2c3a1c', 'accent' => '#3f7d2b', 'qr' => '#22401a', 'dark' => false],
        'food' => ['name' => 'ร้านอาหาร', 'ink' => '#fff3df', 'accent' => '#ffd27a', 'qr' => '#5a1408', 'dark' => true],
        'cafe' => ['name' => 'คาเฟ่', 'ink' => '#4a2f1d', 'accent' => '#9a6236', 'qr' => '#3d2415', 'dark' => false],
        'beauty' => ['name' => 'บิวตี้', 'ink' => '#6b2440', 'accent' => '#c04d78', 'qr' => '#6b2440', 'dark' => false],
        'festive' => ['name' => 'โปรโมชัน', 'ink' => '#fff6dc', 'accent' => '#ffd76a', 'qr' => '#7d0d14', 'dark' => true],
        'modern' => ['name' => 'โมเดิร์น', 'ink' => '#17315c', 'accent' => '#2f6fd6', 'qr' => '#17315c', 'dark' => false],
        'lucky' => ['name' => 'สายมู', 'ink' => '#f6ecff', 'accent' => '#f0c96a', 'qr' => '#2b1454', 'dark' => true],
    ],
];
