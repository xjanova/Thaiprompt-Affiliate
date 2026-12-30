<?php

/**
 * 🧰 สมุดอาชีพของระบบ "เรียกบริการ" — แหล่งเดียวที่เว็บ แอป และหน้าผู้ให้บริการใช้ร่วมกัน
 *
 * อ่านผ่าน App\Services\ServiceTrades\TradeCatalog เท่านั้น (เติมค่าเริ่มต้น + แปลงรูปแบบให้)
 *
 * แต่ละอาชีพ (คีย์ = slug ของ service_categories) บอกว่า
 *   provider  คำเรียกผู้ให้บริการ (หมอนวด / ครู / ช่างแอร์ ฯลฯ) ใช้แทนคำว่า "ผู้ให้บริการ" ทุกหน้า
 *   call      ข้อความปุ่มเรียก
 *   place     onsite   = ไปหาลูกค้าตามที่อยู่ (ต้องมีพิกัด)
 *             roadside = จุดที่รถอยู่ (ต้องมีพิกัด + จุดสังเกต ไม่ต้องมีบ้านเลขที่)
 *             route    = มีต้นทาง + ปลายทาง (ต้องมีพิกัดต้นทาง + บอกปลายทาง)
 *             flexible = ที่บ้านลูกค้าหรือออนไลน์ก็ได้ (เลือกออนไลน์ = ไม่ต้องมีพิกัด)
 *   now       true = เลือก "เร็วที่สุด" ได้ · false = นัดล่วงหน้าอย่างเดียว
 *   topic     คำถามข้อแรก (เรื่องหลักที่ต้องการ) · multi = เลือกได้หลายข้อ
 *             ตัวเลือก: คีย์ => ชื่อ หรือ [ชื่อ, 'urgent' => true, 'hint' => 'คำแนะนำระหว่างรอ']
 *   questions คำถามเพิ่ม · type: choice | multi | number | text
 *             for = ถามเฉพาะเมื่อเลือกเรื่องเหล่านี้ · required = ต้องตอบ
 *             private = ผู้ให้บริการเห็นหลังรับงานแล้วเท่านั้น (เช่น ข้อควรระวังด้านสุขภาพ ทะเบียนรถ)
 *             match = ใช้จับคู่คน: คำถามเดียวกันที่ถามผู้รับงาน (เลือกไว้ = ได้เฉพาะงานที่ตรง) · 'gender' = ลูกค้าขอเพศของผู้ให้บริการ (ดู ProviderSkills)
 *   photo     คำชวนแนบรูป (ไม่ใส่ = อาชีพนี้ไม่ต้องใช้รูป)
 *   ready     สิ่งที่ลูกค้าควรเตรียมก่อนอีกฝ่ายมาถึง
 *   check     สิ่งที่ผู้ให้บริการควรถาม/เตรียมก่อนออกเดินทาง
 *   safety    คำเตือนความปลอดภัย (แสดงก่อนกดเรียก)
 *   steps     คำบนปุ่มของผู้ให้บริการ [ออกเดินทาง, เริ่มงาน, จบงาน]
 *   category  ข้อมูลหมวดที่ migration สร้างให้ (เฉพาะอาชีพที่ยังไม่มีหมวดในระบบ)
 *
 * เพิ่มอาชีพใหม่: เพิ่มหมวดใน service_categories แล้วเติมก้อนใน resources/service-trades (ไม่ต้องแก้หน้าเว็บ/แอป)
 * หมวดที่แอดมินสร้างเองและไม่มีในสมุดนี้ → ใช้ชุด 'default'
 */
$dir = dirname(__DIR__).'/resources/service-trades';

return [
    /** ค่าธรรมเนียมเรียกบริการต่อบิล (บาท) — ค่างานจริงสองฝ่ายตกลงกันเอง แล้วเลือกจ่ายกันเองหรือจ่ายผ่านแพลตฟอร์ม (JobPayments) */
    'fee' => (float) env('SERVICE_CALL_FEE', 30),

    /** เวลาที่ผู้ให้บริการมีให้กดรับ ก่อนส่งงานต่อให้คนถัดไป (นาที) */
    'response_minutes' => ['now' => 3, 'schedule' => 15],

    /** รูปที่แนบตอนเรียกได้สูงสุด */
    'max_photos' => 4,

    /** ชุดคำถามของหมวดที่ไม่มีในสมุด */
    'default' => 'others',

    /**
     * หมวดที่ slug ไม่ตรงกับสมุด (แอดมินสร้างเอง / ข้อมูลรุ่นเก่า) → เดาอาชีพจากชื่อหมวด ตรวจตามลำดับ
     * คำที่เจาะจงกว่าต้องมาก่อน เช่น "ซ่อมเครื่องใช้ไฟฟ้า" ก่อน "ไฟฟ้า" · "ล้างรถ" ก่อน "ซ่อมรถ"
     */
    'name_rules' => [
        '/รถยก|รถสไลด์|รถลาก|tow/iu' => 'tow-truck',
        '/รถเสีย|ช่วยเหลือฉุกเฉิน|ปะยาง|roadside/iu' => 'roadside-assist',
        '/ล้างรถ|คาร์แคร์|car\s*wash/iu' => 'car-wash',
        '/ซ่อมมอเตอร์ไซ|ช่างมอเตอร์ไซ|motorcycle/iu' => 'motorcycle-mechanic',
        '/ซ่อมรถ|ช่างยนต์|ช่างรถ|mechanic/iu' => 'car-mechanic',
        '/ตรวจบ้าน|ตรวจรับบ้าน|ตรวจคอนโด|home\s*inspect/iu' => 'home-inspection',
        '/ส่งแก๊ส|ถังแก๊ส|ส่งน้ำดื่ม|น้ำถัง/iu' => 'gas-water',
        '/ของเก่า|ซาเล้ง|scrap/iu' => 'scrap-buyer',
        '/ทำบัญชี|นักบัญชี|บัญชีและภาษี|ยื่นภาษี|accounting/iu' => 'accounting-tax',
        '/กุญแจ|locksmith/iu' => 'locksmith',
        '/แอร์|air\s*con/iu' => 'air-conditioner',
        '/เครื่องใช้ไฟฟ้า|appliance/iu' => 'appliance-repair',
        '/คอมพิวเตอร์|ซ่อมคอม|มือถือ|ไอที|computer/iu' => 'computer-it',
        '/กล้องวงจร|cctv|ไวไฟ|อินเทอร์เน็ต/iu' => 'cctv-internet',
        '/ไฟฟ้า|ช่างไฟ|electric/iu' => 'electrician',
        '/ส้วม|ลอกท่อ|septic/iu' => 'septic-tank',
        '/ประปา|plumb/iu' => 'plumber',
        '/ปลวก|กำจัดแมลง|pest/iu' => 'pest-control',
        '/ทาสี|ต่อเติม|รับเหมา|กระเบื้อง|หลังคา|renovat/iu' => 'renovation',
        '/กระจก|อลูมิเนียม|เชื่อม|เหล็กดัด|weld/iu' => 'welding-glass',
        '/แต่งหน้า|makeup|make-up/iu' => 'makeup-artist',
        '/นวด|สปา|massage|spa/iu' => 'massage-spa',
        '/ตัดผม|ทำผม|ช่างผม|เสริมสวยผม|hair|barber/iu' => 'hair-salon',
        '/เสริมสวย|ความงาม|เล็บ|beauty|nail/iu' => 'beauty',
        '/ซัก|รีดผ้า|laundry|iron/iu' => 'laundry',
        '/ตัดเย็บ|เย็บผ้า|ซ่อมเสื้อผ้า|tailor/iu' => 'tailor',
        '/ทำความสะอาด|แม่บ้าน|clean|maid|housekeep/iu' => 'house-cleaning',
        '/พี่เลี้ยง|เลี้ยงเด็ก|babysit|nanny/iu' => 'babysitter',
        '/สัตว์|pet/iu' => 'pet-services',
        '/พยาบาล|ผู้ป่วย|ผู้สูงอายุ|ดูแลคน|nurs|caregiver/iu' => 'nursing-care',
        '/ฟิตเนส|ออกกำลัง|เทรนเนอร์|โยคะ|fitness|gym|yoga/iu' => 'fitness-training',
        '/ล่าม|แปลเอกสาร|แปลภาษา|translat|interpret/iu' => 'translator',
        '/สอน|ติว|ครู|tutor|lesson/iu' => 'tutoring',
        '/ช่างภาพ|ถ่ายภาพ|ถ่ายรูป|photo/iu' => 'photography',
        '/พิธีกร|ดนตรี|เครื่องเสียง|หมอลำ|อีเวนต์|event/iu' => 'event-staff',
        '/ส่งอาหาร|ฝากซื้อ|food\s*delivery/iu' => 'food-delivery',
        '/ครัว|จัดเลี้ยง|โต๊ะจีน|เชฟ|chef|catering/iu' => 'chef-catering',
        '/พัสดุ|ส่งของ|parcel|courier/iu' => 'parcel-delivery',
        '/ขนย้าย|ย้ายบ้าน|รถรับจ้าง|moving/iu' => 'moving',
        '/คนขับ|ขับรถแทน|driver/iu' => 'driver',
        '/เรียกรถ|แท็กซี่|รถรับส่ง|taxi|ride/iu' => 'ride-hailing',
        '/ไร่|ไถนา|ทำนา|เกษตร|farm/iu' => 'farm-work',
        '/สวน|ต้นไม้|garden/iu' => 'gardening',
        '/กราฟิก|ออกแบบ|ตัดต่อ|graphic|design/iu' => 'design-media',
        '/ช่าง|ซ่อม|handyman|repair/iu' => 'handyman',
    ],

    /** กลุ่มบนหน้าเลือกบริการ (อาชีพที่ไม่อยู่ในกลุ่มใด = กลุ่มสุดท้าย) */
    'groups' => [
        'รถและการเดินทาง' => ['roadside-assist', 'tow-truck', 'car-mechanic', 'motorcycle-mechanic', 'car-wash', 'driver', 'ride-hailing'],
        'บ้านและงานช่าง' => ['air-conditioner', 'electrician', 'plumber', 'appliance-repair', 'locksmith', 'handyman', 'computer-it', 'cctv-internet', 'renovation', 'welding-glass', 'pest-control', 'septic-tank', 'home-inspection'],
        'งานบ้าน สวน และไร่นา' => ['house-cleaning', 'laundry', 'gardening', 'farm-work', 'tailor', 'gas-water', 'scrap-buyer'],
        'สุขภาพและความงาม' => ['massage-spa', 'hair-salon', 'beauty', 'makeup-artist', 'fitness-training'],
        'ดูแลคนและสัตว์เลี้ยง' => ['nursing-care', 'babysitter', 'pet-services'],
        'สอน งานอีเวนต์ และงานเฉพาะทาง' => ['tutoring', 'translator', 'photography', 'event-staff', 'chef-catering', 'design-media', 'accounting-tax'],
        'ขนส่งและอื่น ๆ' => ['moving', 'parcel-delivery', 'food-delivery', 'others'],
    ],

    'trades' => array_merge(
        require $dir.'/vehicle.php',
        require $dir.'/home.php',
        require $dir.'/beauty.php',
        require $dir.'/care.php',
        require $dir.'/skills.php',
        require $dir.'/transport.php',
    ),
];
