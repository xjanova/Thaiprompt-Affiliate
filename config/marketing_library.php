<?php

/**
 * คลังสื่อการตลาด (เมนู "เครื่องมือการตลาด" › "คลังเอกสารและคลิป")
 *
 * - ช่อง YouTube ทางการของไทยพร้อมอยู่ที่นี่ที่เดียว ทุกหน้าที่ลิงก์ไปช่องให้อ่านจากค่านี้
 * - audiences = กลุ่มสิทธิ์ที่แอดมินติ๊กให้แต่ละรายการ · includes = กลุ่มที่เห็นของกลุ่มนั้นด้วย
 * - clips = คลิปชุดแรกที่ใส่ให้ตอน migrate (ตรวจแล้วว่าอยู่ในช่องทุกคลิป 2026-12-23) หลังจากนั้นแอดมินจัดการในหน้าแอดมิน
 *   คลิปที่ยังบอกค่าส่งแบบเดิม หรือวิธีแบ่งส่วนคีย์แมนแบบเดิม ไม่อยู่ในรายการนี้
 *   ⚠️ repo นี้เป็นสาธารณะ ห้ามใส่รหัสคลิปภายใน (unlisted) ที่นี่ ให้เพิ่มจากหน้าแอดมินหรือ marketing:library-import
 */
return [
    'channel' => [
        'id' => 'UCU13YXbYyfzTwZ4z9yA5IOA',
        'title' => 'Thai Prompt',
        'handle' => '@thaiprompt',
        'url' => 'https://www.youtube.com/@thaiprompt',
    ],

    // หนังแนะนำบริษัทที่ฉายในหน้า /about (คลิปสาธารณะในช่องข้างบน)
    'about_film' => [
        'id' => 'EeEGhYxfUGI',
        'seconds' => 289,
        'published_at' => '2026-12-29T15:35:00+07:00',
    ],

    // ที่เก็บไฟล์ (disk local = ไม่เปิดสาธารณะ ต้องผ่าน controller ที่ตรวจสิทธิ์เท่านั้น)
    'directory' => 'marketing-library',

    'max_upload_kb' => 51200,

    'audiences' => [
        'member' => ['label' => 'สมาชิกทุกคน', 'includes' => []],
        'seller' => ['label' => 'ร้านค้า', 'includes' => []],
        'rider' => ['label' => 'ไรเดอร์', 'includes' => []],
        'business' => ['label' => 'นักธุรกิจ', 'includes' => []],
        'keyman' => ['label' => 'คีย์แมนและผู้จัดการเขต', 'includes' => ['business']],
        'executive' => ['label' => 'ผู้บริหาร', 'includes' => ['seller', 'rider', 'business', 'keyman']],
    ],

    // หมวดที่คนทั่วไปห้ามเห็น (เจ้าของสั่ง 2026-12-23: เอกสารภายในและของคีย์แมนยังไม่เปิดให้คนทั่วไป)
    // ล็อกที่ระบบ: ต่อให้ติ๊กกลุ่มอื่นไว้ ก็ยังเห็นได้เฉพาะกลุ่มใน restricted_audiences
    'restricted_categories' => ['keyman', 'internal'],
    'restricted_audiences' => ['keyman', 'executive'],

    // หมวดของไฟล์ (เรียงตามที่แสดง)
    'file_categories' => [
        'leaflet' => 'แผ่นพับ',
        'image' => 'รูปสำหรับโพสต์',
        'plan' => 'แผนรายได้',
        'deck' => 'สไลด์บรรยาย',
        'keyman' => 'เอกสารคีย์แมน',
        'internal' => 'ใช้ภายใน',
    ],

    // หมวดของคลิป (เรียงตามที่แสดง)
    'clip_categories' => [
        'brand' => 'แนะนำไทยพร้อม',
        'buyer' => 'ผู้ซื้อ',
        'shop' => 'ร้านค้า',
        'rider' => 'ไรเดอร์',
        'business' => 'สร้างทีม',
        'app' => 'วิธีติดตั้งแอป',
        'internal' => 'ใช้ภายใน',
    ],

    // [รหัส YouTube, หมวด, เป็นคลิปแนวตั้ง, ความยาววินาที, ชื่อ, กลุ่มสิทธิ์]
    'clips' => [
        ['OxC_1rogvHY', 'brand', false, 160, 'ไทยพร้อม แพลตฟอร์มของคนไทย เพื่อคนไทย', ['member']],
        ['NzQJFZzP4z4', 'brand', true, 132, 'ใช้ไทยพร้อม ได้เงินจากตรงไหน', ['member']],
        ['HJnZffjgVBc', 'brand', false, 210, 'เพลงประจำแบรนด์ ใครค้าขาย (พร้อม!)', ['member']],
        ['-GsrFb2tO1I', 'brand', false, 1231, 'พอดแคสต์: เมื่อคนไทยเริ่มสร้างแพลตฟอร์มของตัวเอง', ['member']],

        ['Wq5hO4o6jEs', 'buyer', true, 58, 'ค่าส่งเริ่มต้น 10 บาท เปิดดูของก่อน ค่อยสแกนรับ', ['member']],
        ['PJmT1gP8ul8', 'buyer', false, 186, 'วิธีสั่งของในแอป ติดตาม และชวนเพื่อน', ['member']],
        ['bPpqAG23TFU', 'buyer', false, 243, 'เงินที่คุณจ่าย ถึงมือใคร', ['member']],
        ['dcH7ipuvmUY', 'buyer', true, 52, 'เห็นค่าส่งก่อนสั่ง', ['member']],
        ['zqdGKOKDz-A', 'buyer', false, 76, 'สั่งของ เงินถึงมือแม่ค้าตัวจริง', ['member']],

        ['SicuyDZXWww', 'shop', true, 53, 'ร้านค้าต้องดู GP 0% ช่วงเปิดตัว', ['member']],
        ['Lqxjv90dRQ4', 'shop', false, 210, 'เปิดร้านจนรับเงิน ครบทุกขั้นตอน', ['member']],
        ['N1jXIKFsR-U', 'shop', true, 97, 'สอนเปิดร้าน ตอน 1: สมัครเปิดร้าน', ['member']],
        ['Df-mnV2KC7M', 'shop', true, 101, 'สอนเปิดร้าน ตอน 2: ลงสินค้า', ['member']],
        ['5lsxPUyWhg0', 'shop', true, 104, 'สอนเปิดร้าน ตอน 3: รับออเดอร์ เรียกไรเดอร์', ['member']],
        ['K2uK1zu28Vs', 'shop', false, 238, 'เปิดร้านฟรี ไม่เก็บ GP ช่วงเปิดตัว', ['member']],
        ['iU53jQkRSIc', 'shop', true, 58, 'ขายได้ร้อย โดนหักสามสิบ? ลองเปิดร้านกับไทยพร้อม', ['member']],
        ['waKI6P3SDB4', 'shop', false, 94, 'ทุกอาชีพมาขายด้วยกันได้', ['member']],

        ['YC3rj4fv9Fs', 'rider', true, 51, 'ไม่ติดโซน ไม่ติดกะ มาเป็นไรเดอร์ไทยพร้อม', ['member']],
        ['DJtmrs60RWo', 'rider', true, 59, 'รู้จักไทยพร้อม ไรเดอร์ ใน 1 นาที', ['member']],
        ['NThWycUIcQA', 'rider', true, 172, 'สอนสมัครไรเดอร์ผ่านเว็บ ทีละขั้น', ['member']],
        ['Fsxfr96oeq4', 'rider', false, 239, 'ไรเดอร์ได้ 80% ของค่าส่ง', ['member']],
        ['eXXCTyESquQ', 'rider', true, 59, 'ไรเดอร์เปิดใจ แพลตฟอร์มคนไทย', ['member']],
        ['ncwu85TrNbM', 'rider', true, 120, 'ขับทั้งวัน เงินเหลือเท่าไร', ['member']],

        ['HTfxLSrG7ao', 'business', false, 240, 'พาร์ทเนอร์ชุมชน สร้างธุรกิจในบ้านเกิด', ['member']],
        ['lY5r-nYVqaE', 'business', true, 126, 'สมัครฟรี แล้วสร้างสายงานยังไง เล่าตามจริง', ['member']],

        ['_udBGho-I3Y', 'app', true, 97, 'ติดตั้งแอปบน Android ทีละขั้น', ['member']],
        ['6aQ3jANu3gg', 'app', true, 61, 'ติดตั้งแอปบน Samsung', ['member']],
        ['sm07etXsuJc', 'app', true, 58, 'ติดตั้งแอปบน OPPO / realme', ['member']],
        ['wLuZ8xFReWk', 'app', true, 57, 'ติดตั้งแอปบน vivo', ['member']],
        ['qLu6b51DJgs', 'app', true, 62, 'ติดตั้งแอปบน Xiaomi / Redmi / POCO', ['member']],
        ['je3_frnWU7U', 'app', true, 58, 'ติดตั้งแอปบน Huawei', ['member']],
    ],
];
