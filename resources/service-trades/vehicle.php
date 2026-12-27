<?php

/** 🚗 อาชีพกลุ่มรถเสียและยานพาหนะ (คำอธิบายช่องอยู่ที่ config/service_trades.php) */
$carType = ['sedan' => 'เก๋ง', 'pickup' => 'กระบะ', 'suv' => 'SUV / PPV', 'van' => 'รถตู้', 'ev' => 'รถไฟฟ้า', 'truck' => 'รถบรรทุก', 'motorcycle' => 'มอเตอร์ไซค์'];
$parts = ['provider' => 'ให้ช่างจัดหา', 'customer' => 'มีของแล้ว', 'talk' => 'คุยกันก่อน'];

return [
    'roadside-assist' => [
        'category' => ['name' => 'รถเสียฉุกเฉิน', 'description' => 'สตาร์ตไม่ติด ยางแตก น้ำมันหมด เรียกช่างไปที่จุดรถจอด', 'color' => '#DC2626', 'sort_order' => 1, 'is_featured' => true],
        'provider' => 'ช่างช่วยเหลือฉุกเฉิน', 'call' => 'เรียกช่างมาที่รถ', 'place' => 'roadside', 'now' => true,
        'topic' => ['label' => 'รถเป็นอะไร', 'options' => [
            'battery' => ['สตาร์ตไม่ติด / แบตหมด', 'urgent' => true, 'hint' => 'ปิดไฟหน้า แอร์ และวิทยุไว้ก่อน'],
            'tire' => ['ยางแบน / ยางแตก', 'urgent' => true, 'hint' => 'อย่าขับต่อ จอดบนพื้นราบ ดึงเบรกมือ'],
            'overheat' => ['ความร้อนขึ้น / น้ำรั่ว', 'urgent' => true, 'hint' => 'ดับเครื่อง ห้ามเปิดฝาหม้อน้ำตอนร้อน'],
            'fuel' => ['น้ำมันหมด', 'urgent' => true],
            'ev' => ['รถไฟฟ้าแบตหมด', 'urgent' => true],
            'key' => ['กุญแจอยู่ในรถ / กุญแจหาย', 'urgent' => true],
            'stuck' => ['ติดหล่ม / ตกข้างทาง', 'urgent' => true],
            'accident' => ['เกิดอุบัติเหตุ', 'urgent' => true, 'hint' => 'มีคนเจ็บโทร 1669 ก่อน แล้วค่อยเรียกช่าง'],
            'unknown' => ['ดับเอง ไม่รู้สาเหตุ', 'urgent' => true],
        ]],
        'questions' => [
            ['key' => 'vehicle', 'label' => 'ประเภทรถ', 'type' => 'choice', 'required' => true, 'options' => $carType],
            ['key' => 'model', 'label' => 'ยี่ห้อ รุ่น สี', 'type' => 'text', 'required' => true, 'placeholder' => 'เช่น Vios ปี 2560 สีขาว'],
            ['key' => 'spot', 'label' => 'รถจอดอยู่ตรงไหน', 'type' => 'choice', 'required' => true, 'options' => ['shoulder' => 'ไหล่ทาง', 'lane' => 'บนเลนถนน', 'expressway' => 'ทางด่วน / มอเตอร์เวย์', 'parking' => 'ลานจอด / ปั๊ม', 'home' => 'ที่บ้าน']],
            ['key' => 'spare', 'label' => 'มียางอะไหล่ไหม', 'type' => 'choice', 'required' => true, 'for' => ['tire'], 'options' => ['yes' => 'มี ใช้ได้', 'flat' => 'มี แต่แบน', 'no' => 'ไม่มี', 'unsure' => 'ไม่แน่ใจ']],
            ['key' => 'fuel', 'label' => 'ใช้น้ำมันอะไร', 'type' => 'choice', 'required' => true, 'for' => ['fuel'], 'options' => ['g95' => 'แก๊สโซฮอล์ 95', 'g91' => 'แก๊สโซฮอล์ 91', 'e20' => 'E20 / E85', 'diesel' => 'ดีเซล', 'gas' => 'LPG / NGV']],
            ['key' => 'gear', 'label' => 'เกียร์', 'type' => 'choice', 'options' => ['auto' => 'ออโต้', 'manual' => 'ธรรมดา']],
            ['key' => 'plate', 'label' => 'ทะเบียนรถ', 'type' => 'text', 'private' => true, 'placeholder' => 'เช่น 1กก 1234 อุดรธานี'],
            ['key' => 'people', 'label' => 'มีใครอยู่กับรถบ้าง', 'type' => 'multi', 'private' => true, 'options' => ['alone' => 'อยู่คนเดียว', 'child' => 'มีเด็กเล็ก', 'elder' => 'มีผู้สูงอายุ', 'none' => 'ไม่มีคนอยู่กับรถ']],
        ],
        'photo' => 'ถ่ายรูปรถและจุดที่เสีย ช่างจะได้เตรียมของถูก',
        'ready' => ['เปิดไฟฉุกเฉิน และตั้งป้ายสามเหลี่ยมห่างท้ายรถ', 'ยืนรอนอกแนวรถวิ่ง หลังแนวกั้น', 'เปิดเสียงโทรศัพท์ไว้รับสายช่าง'],
        'check' => ['ถามอาการซ้ำและไฟเตือนที่ขึ้น', 'เตรียมสายพ่วงแบต แม่แรง หรือน้ำมันตามอาการ', 'บอกราคาและเวลาที่จะถึงก่อนออกรถ'],
        'safety' => 'ถ้ามีคนเจ็บ โทร 1669 ก่อน · รถเสียบนทางหลวง โทร 1193 ให้ตำรวจทางหลวงช่วยกันรถได้',
        'steps' => ['กำลังไปหาลูกค้า', 'ถึงรถแล้ว เริ่มช่วยเหลือ', 'ช่วยเหลือเสร็จแล้ว'],
    ],

    'tow-truck' => [
        'category' => ['name' => 'รถยก รถสไลด์', 'description' => 'ยกรถเสีย รถชน หรือย้ายรถไปอู่และต่างจังหวัด', 'color' => '#EA580C', 'sort_order' => 2, 'is_featured' => true],
        'provider' => 'คนขับรถยก', 'call' => 'เรียกรถยก', 'place' => 'route', 'now' => true,
        'topic' => ['label' => 'ต้องการรถยกเพราะอะไร', 'options' => [
            'breakdown' => ['รถเสีย ขับต่อไม่ได้', 'urgent' => true],
            'accident' => ['รถชน', 'urgent' => true, 'hint' => 'ถ่ายรูปที่เกิดเหตุและโทรแจ้งประกันก่อนยกรถ'],
            'stuck' => ['ตกข้างทาง / ติดหล่ม', 'urgent' => true],
            'flood' => ['รถจมน้ำ', 'urgent' => true, 'hint' => 'ห้ามสตาร์ตเครื่อง'],
            'transport' => 'ย้ายรถไปอู่ / ต่างจังหวัด',
        ]],
        'questions' => [
            ['key' => 'vehicle', 'label' => 'ประเภทรถ', 'type' => 'choice', 'required' => true, 'options' => $carType],
            ['key' => 'model', 'label' => 'ยี่ห้อ รุ่น สี', 'type' => 'text', 'required' => true, 'placeholder' => 'เช่น D-Max 4 ประตู สีเทา'],
            ['key' => 'wheels', 'label' => 'ล้อหมุนได้ไหม', 'type' => 'choice', 'required' => true, 'options' => ['yes' => 'หมุนได้ปกติ', 'locked' => 'ล้อล็อก', 'broken' => 'ล้อหัก / ช่วงล่างพัง', 'unsure' => 'ไม่แน่ใจ']],
            ['key' => 'body', 'label' => 'ลักษณะรถ', 'type' => 'multi', 'options' => ['low' => 'รถโหลดเตี้ย', 'awd' => 'ขับเคลื่อน 4 ล้อ', 'loaded' => 'มีของหนักบนรถ', 'nokey' => 'ไม่มีกุญแจ']],
            ['key' => 'passengers', 'label' => 'คนที่จะนั่งไปด้วย', 'type' => 'number', 'min' => 0, 'max' => 6, 'unit' => 'คน'],
            ['key' => 'insurance', 'label' => 'มีประกันช่วยจ่ายไหม', 'type' => 'choice', 'options' => ['no' => 'จ่ายเอง', 'yes' => 'ประกันจ่าย', 'unsure' => 'ไม่แน่ใจ']],
            ['key' => 'plate', 'label' => 'ทะเบียนรถ', 'type' => 'text', 'private' => true],
        ],
        'photo' => 'ถ่ายรูปรถทั้งคันและทางเข้า คนขับจะได้เอารถยกแบบที่ถูก',
        'ready' => ['เก็บของมีค่าออกจากรถ', 'เตรียมกุญแจรถและชื่ออู่ปลายทาง', 'ยืนรอนอกแนวรถวิ่ง'],
        'check' => ['ถามทางเข้าและความสูงของที่จอด', 'ยืนยันราคารวมค่าทางด่วนก่อนออกรถ', 'ถ่ายรูปรอบคันก่อนยกขึ้น'],
        'safety' => 'ถ้ามีคนเจ็บ โทร 1669 ก่อน · บนทางหลวง โทร 1193 ให้ช่วยกันรถได้',
        'steps' => ['กำลังไปรับรถ', 'ยกรถขึ้นแล้ว', 'ส่งรถถึงปลายทางแล้ว'],
    ],

    'car-mechanic' => [
        'category' => ['name' => 'ซ่อมรถยนต์ถึงที่', 'description' => 'ช่างมาตรวจและซ่อมรถที่บ้าน เปลี่ยนถ่ายน้ำมันเครื่อง ตรวจรถก่อนซื้อ', 'color' => '#2563EB', 'sort_order' => 3],
        'provider' => 'ช่างซ่อมรถ', 'call' => 'เรียกช่างซ่อมรถ', 'place' => 'onsite', 'now' => true,
        'topic' => ['label' => 'รถมีอาการอะไร', 'multi' => true, 'options' => [
            'start' => 'สตาร์ตยาก / ไม่ติด', 'engine' => 'เครื่องสั่น / เสียงดัง', 'warning' => 'ไฟเตือนขึ้น',
            'brake' => ['เบรกมีปัญหา', 'urgent' => true, 'hint' => 'อย่าขับจนกว่าช่างจะดู'],
            'ac' => 'แอร์รถไม่เย็น', 'electric' => 'ระบบไฟ / กระจก / ล็อก', 'suspension' => 'ช่วงล่าง / พวงมาลัย',
            'leak' => 'น้ำหรือน้ำมันรั่ว', 'service' => 'ถ่ายน้ำมันเครื่อง / เช็กระยะ', 'inspect' => 'ตรวจรถก่อนซื้อ',
        ]],
        'questions' => [
            ['key' => 'vehicle', 'label' => 'ประเภทรถ', 'type' => 'choice', 'required' => true, 'options' => array_diff_key($carType, ['motorcycle' => 1])],
            ['key' => 'model', 'label' => 'ยี่ห้อ รุ่น ปี', 'type' => 'text', 'required' => true, 'placeholder' => 'เช่น City ปี 2562'],
            ['key' => 'drivable', 'label' => 'ยังขับได้ไหม', 'type' => 'choice', 'required' => true, 'options' => ['yes' => 'ขับได้', 'careful' => 'ขับได้แต่ไม่มั่นใจ', 'no' => 'ขับไม่ได้']],
            ['key' => 'mileage', 'label' => 'เลขไมล์โดยประมาณ', 'type' => 'text', 'placeholder' => 'เช่น 85,000 กม.'],
            ['key' => 'parts', 'label' => 'อะไหล่', 'type' => 'choice', 'options' => $parts],
        ],
        'photo' => 'ถ่ายรูปไฟเตือนหรือจุดที่ผิดปกติ',
        'ready' => ['จอดรถในที่ร่ม พื้นราบ', 'เตรียมกุญแจและสมุดเช็กระยะถ้ามี'],
        'check' => ['ถามอาการและเสียงที่ได้ยินซ้ำ', 'บอกค่าตรวจ ค่าแรง และค่าอะไหล่แยกกัน', 'ขออนุญาตก่อนเปลี่ยนอะไหล่ทุกชิ้น'],
        'steps' => ['ออกเดินทาง', 'เริ่มซ่อม', 'ซ่อมเสร็จแล้ว'],
    ],

    'motorcycle-mechanic' => [
        'category' => ['name' => 'ซ่อมมอเตอร์ไซค์ถึงที่', 'description' => 'ปะยาง เปลี่ยนโซ่ สตาร์ตไม่ติด ช่างไปหาถึงจุดที่รถอยู่', 'color' => '#0891B2', 'sort_order' => 4],
        'provider' => 'ช่างมอเตอร์ไซค์', 'call' => 'เรียกช่างมอเตอร์ไซค์', 'place' => 'roadside', 'now' => true,
        'topic' => ['label' => 'รถเป็นอะไร', 'options' => [
            'tire' => ['ยางรั่ว / ยางแตก', 'urgent' => true, 'hint' => 'เข็นหลบข้างทาง อย่าขี่ต่อ'],
            'start' => ['สตาร์ตไม่ติด', 'urgent' => true],
            'chain' => ['โซ่ขาด / สายพานขาด', 'urgent' => true],
            'brake' => ['เบรกมีปัญหา', 'urgent' => true, 'hint' => 'อย่าขี่จนกว่าช่างจะดู'],
            'fuel' => ['น้ำมันหมด', 'urgent' => true],
            'key' => ['กุญแจหาย', 'urgent' => true],
            'service' => 'ถ่ายน้ำมันเครื่อง / เช็กระยะ',
            'other' => 'อาการอื่น',
        ]],
        'questions' => [
            ['key' => 'vehicle', 'label' => 'ประเภทรถ', 'type' => 'choice', 'required' => true, 'options' => ['auto' => 'ออโต้', 'family' => 'เกียร์ครอบครัว', 'big' => 'บิ๊กไบก์', 'ev' => 'มอเตอร์ไซค์ไฟฟ้า']],
            ['key' => 'model', 'label' => 'ยี่ห้อ รุ่น', 'type' => 'text', 'required' => true, 'placeholder' => 'เช่น Wave 110i'],
            ['key' => 'wheel', 'label' => 'ล้อไหน', 'type' => 'choice', 'required' => true, 'for' => ['tire'], 'options' => ['front' => 'ล้อหน้า', 'rear' => 'ล้อหลัง', 'both' => 'ทั้งสองล้อ']],
            ['key' => 'tube', 'label' => 'ยางแบบไหน', 'type' => 'choice', 'for' => ['tire'], 'options' => ['tube' => 'มียางใน', 'tubeless' => 'ไม่มียางใน', 'unsure' => 'ไม่แน่ใจ']],
            ['key' => 'plate', 'label' => 'ทะเบียนรถ', 'type' => 'text', 'private' => true],
        ],
        'photo' => 'ถ่ายรูปล้อหรือจุดที่เสีย',
        'ready' => ['เข็นรถเข้าที่ปลอดภัย มีแสงสว่าง', 'เปิดเสียงโทรศัพท์ไว้รับสายช่าง'],
        'check' => ['ถามขนาดยางและรุ่นรถ', 'บอกราคาและเวลาที่จะถึงก่อนออกไป'],
        'safety' => 'รออยู่นอกแนวรถวิ่ง และเปิดไฟหรือใช้ไฟฉายตอนกลางคืน',
        'steps' => ['กำลังไปหาลูกค้า', 'ถึงแล้ว เริ่มซ่อม', 'ซ่อมเสร็จแล้ว'],
    ],

    'car-wash' => [
        'provider' => 'ทีมล้างรถ', 'call' => 'เรียกล้างรถถึงที่', 'place' => 'onsite', 'now' => true,
        'topic' => ['label' => 'อยากล้างแบบไหน', 'multi' => true, 'options' => [
            'basic' => 'ล้างสีดูดฝุ่น', 'wax' => 'เคลือบเงา / แวกซ์', 'interior' => 'ซักเบาะ / พรม', 'engine' => 'ล้างห้องเครื่อง',
            'polish' => 'ขัดสี / ลบรอย', 'glass' => 'ขจัดคราบกระจก', 'smell' => 'อบโอโซน / กำจัดกลิ่น',
        ]],
        'questions' => [
            ['key' => 'vehicle', 'label' => 'ประเภทรถ', 'type' => 'choice', 'required' => true, 'options' => $carType],
            ['key' => 'cars', 'label' => 'กี่คัน', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 20, 'unit' => 'คัน'],
            ['key' => 'water', 'label' => 'มีน้ำและปลั๊กไฟไหม', 'type' => 'choice', 'required' => true, 'options' => ['both' => 'มีทั้งคู่', 'water' => 'มีแต่น้ำ', 'power' => 'มีแต่ไฟ', 'none' => 'ไม่มีเลย']],
            ['key' => 'dirt', 'label' => 'ความสกปรก', 'type' => 'choice', 'options' => ['normal' => 'ปกติ', 'mud' => 'โคลนหนา', 'pet' => 'ขนสัตว์ / คราบอาเจียน']],
        ],
        'photo' => 'ถ่ายรูปรถและจุดที่อยากให้เน้น',
        'ready' => ['เก็บของมีค่าออกจากรถ', 'จอดในที่ที่ระบายน้ำได้'],
        'check' => ['ยืนยันว่ามีน้ำและไฟ', 'แจ้งราคาต่อคันก่อนเริ่ม'],
        'steps' => ['ออกเดินทาง', 'เริ่มล้างรถ', 'ล้างเสร็จแล้ว'],
    ],
];
