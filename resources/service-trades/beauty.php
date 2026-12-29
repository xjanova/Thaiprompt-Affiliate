<?php

/** 💆 อาชีพกลุ่มนวด ความงาม และออกกำลังกาย (คำอธิบายช่องอยู่ที่ config/service_trades.php) */
$gender = ['any' => 'ใครก็ได้', 'female' => 'ผู้หญิง', 'male' => 'ผู้ชาย'];
$people = ['key' => 'people', 'label' => 'กี่คน', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 20, 'unit' => 'คน'];

return [
    'massage-spa' => [
        'provider' => 'หมอนวด', 'call' => 'เรียกหมอนวด', 'place' => 'onsite', 'now' => true,
        'topic' => ['label' => 'อยากนวดแบบไหน', 'multi' => true, 'options' => [
            'thai' => 'นวดไทย', 'oil' => 'นวดน้ำมัน / อโรมา', 'foot' => 'นวดเท้า', 'neck' => 'คอ บ่า ไหล่', 'office' => 'ออฟฟิศซินโดรม',
            'herbal' => 'ประคบสมุนไพร', 'sport' => 'นวดนักกีฬา', 'scrub' => 'ขัดผิว / สปา', 'postnatal' => 'นวดหลังคลอด / อยู่ไฟ',
            'stretch' => 'ยืดเหยียดคลายเส้น', 'stone' => 'หินร้อน', 'lymph' => 'รีดน้ำเหลือง',
        ]],
        'questions' => [
            array_merge($people, ['max' => 10]),
            ['key' => 'hours', 'label' => 'กี่ชั่วโมงต่อคน', 'type' => 'choice', 'required' => true, 'options' => ['h1' => '1 ชั่วโมง', 'h15' => '1 ชั่วโมงครึ่ง', 'h2' => '2 ชั่วโมง', 'h3' => '3 ชั่วโมง']],
            ['key' => 'gender', 'label' => 'อยากได้หมอนวด', 'type' => 'choice', 'required' => true, 'match' => 'gender', 'options' => $gender],
            ['key' => 'customer', 'label' => 'คนที่จะนวดเป็น', 'type' => 'multi', 'required' => true, 'options' => ['female' => 'ผู้หญิง', 'male' => 'ผู้ชาย', 'elder' => 'ผู้สูงอายุ']],
            ['key' => 'together', 'label' => 'ถ้าหลายคน นวดแบบไหน', 'type' => 'choice', 'options' => ['turn' => 'ทีละคน', 'same' => 'พร้อมกัน ขอหมอนวดหลายคน', 'one' => 'นวดคนเดียว']],
            ['key' => 'scent', 'label' => 'กลิ่นน้ำมัน', 'type' => 'choice', 'for' => ['oil', 'scrub'], 'options' => ['none' => 'ไม่มีกลิ่น', 'lavender' => 'ลาเวนเดอร์', 'lemongrass' => 'ตะไคร้', 'any' => 'แบบไหนก็ได้']],
            ['key' => 'pressure', 'label' => 'น้ำหนักมือ', 'type' => 'choice', 'options' => ['light' => 'เบา', 'medium' => 'กลาง', 'firm' => 'หนัก']],
            ['key' => 'focus', 'label' => 'เน้นตรงไหน', 'type' => 'multi', 'options' => ['neck' => 'คอ บ่า ไหล่', 'back' => 'หลัง', 'waist' => 'เอว', 'leg' => 'ขา', 'foot' => 'เท้า', 'arm' => 'แขน / มือ', 'head' => 'ศีรษะ']],
            ['key' => 'caution', 'label' => 'จุดที่ต้องระวัง', 'type' => 'multi', 'private' => true, 'options' => ['pregnant' => 'ตั้งครรภ์', 'surgery' => 'เพิ่งผ่าตัด', 'pressure' => 'ความดันสูง', 'bone' => 'กระดูก / หมอนรองกระดูก', 'skin' => 'แพ้น้ำมันหรือสมุนไพร', 'none' => 'ไม่มี']],
            ['key' => 'bed', 'label' => 'ที่นวด', 'type' => 'choice', 'options' => ['mattress' => 'มีที่นอนหรือเบาะ', 'provider' => 'ให้หมอนวดเอาเบาะมา', 'chair' => 'นวดบนเก้าอี้ได้']],
        ],
        'ready' => ['เตรียมพื้นที่โล่งขนาดเบาะนอน 1 ผืน', 'ไม่กินอาหารหนักก่อนนวด 1 ชั่วโมง', 'เตรียมผ้าเช็ดตัว 1 ถึง 2 ผืน'],
        'check' => ['ถามจุดที่ปวดและจุดที่ต้องระวังซ้ำ', 'เตรียมน้ำมัน ผ้า และเบาะตามที่ลูกค้าเลือก', 'ตกลงราคาต่อชั่วโมงและค่าเดินทาง'],
        'safety' => 'เรียกได้เฉพาะการนวดเพื่อสุขภาพ · มีโรคประจำตัวหรือตั้งครรภ์ ควรถามแพทย์ก่อนนวด',
        'steps' => ['ออกเดินทาง', 'เริ่มนวด', 'นวดเสร็จแล้ว'],
    ],

    'hair-salon' => [
        'provider' => 'ช่างผม', 'call' => 'เรียกช่างผม', 'place' => 'onsite', 'now' => true,
        'topic' => ['label' => 'อยากทำอะไรกับผม', 'multi' => true, 'options' => [
            'cut' => 'ตัดผม', 'wash' => 'สระไดร์', 'color' => 'ทำสีผม', 'bleach' => 'ฟอก / ไฮไลต์', 'perm' => 'ดัด', 'straight' => 'ยืด',
            'treatment' => 'ทรีตเมนต์', 'extension' => 'ต่อผม', 'style' => 'ทำผมออกงาน', 'beard' => 'โกนหนวด / กันหน้า',
            'braid' => 'ถักเปีย / เดรดล็อก', 'shave' => 'โกนผม / ปลงผมบวช', 'scalp' => 'ดูแลหนังศีรษะ',
        ]],
        'questions' => [
            $people,
            ['key' => 'who', 'label' => 'ทำให้ใคร', 'type' => 'multi', 'required' => true, 'options' => ['female' => 'ผู้หญิง', 'male' => 'ผู้ชาย', 'child' => 'เด็ก', 'elder' => 'ผู้สูงอายุ / ติดเตียง']],
            ['key' => 'length', 'label' => 'ความยาวผม', 'type' => 'choice', 'required' => true, 'options' => ['short' => 'สั้น', 'shoulder' => 'ประบ่า', 'long' => 'ยาว', 'verylong' => 'ยาวมาก']],
            ['key' => 'chemical', 'label' => 'เคยทำเคมีมาไหม', 'type' => 'choice', 'required' => true, 'for' => ['color', 'bleach', 'perm', 'straight'], 'options' => ['no' => 'ไม่เคย', 'm6' => 'ภายใน 6 เดือน', 'over' => 'นานกว่า 6 เดือน']],
            ['key' => 'tone', 'label' => 'สีหรือทรงที่อยากได้', 'type' => 'text', 'placeholder' => 'เช่น น้ำตาลช็อกโกแลต หรือบอกชื่อทรง'],
            ['key' => 'product', 'label' => 'น้ำยาทำผม', 'type' => 'choice', 'for' => ['color', 'bleach', 'perm', 'straight', 'treatment'], 'options' => ['provider' => 'ให้ช่างเอามา', 'customer' => 'มีแล้ว', 'talk' => 'ให้ช่างแนะนำ']],
            ['key' => 'gender', 'label' => 'อยากได้ช่างผม', 'type' => 'choice', 'match' => 'gender', 'options' => $gender],
            ['key' => 'allergy', 'label' => 'แพ้น้ำยาทำผมไหม', 'type' => 'choice', 'private' => true, 'for' => ['color', 'bleach', 'perm', 'straight', 'treatment'], 'options' => ['no' => 'ไม่แพ้', 'yes' => 'เคยแพ้', 'unsure' => 'ไม่แน่ใจ']],
        ],
        'photo' => 'แนบรูปผมตอนนี้และทรงที่อยากได้',
        'ready' => ['เตรียมเก้าอี้ ปลั๊กไฟ และที่สระผม', 'ปูผ้าหรือหนังสือพิมพ์รองพื้น'],
        'check' => ['ดูรูปทรงที่อยากได้และสภาพผม', 'ทดสอบอาการแพ้ก่อนลงน้ำยา', 'บอกราคารวมค่าเดินทาง'],
        'steps' => ['ออกเดินทาง', 'เริ่มทำผม', 'ทำผมเสร็จแล้ว'],
    ],

    'beauty' => [
        'provider' => 'ช่างเสริมสวย', 'call' => 'เรียกช่างเสริมสวย', 'place' => 'onsite', 'now' => true,
        'topic' => ['label' => 'อยากทำอะไร', 'multi' => true, 'options' => [
            'nail' => 'ทำเล็บเจล', 'spa' => 'สปามือเท้า', 'extension' => 'ต่อเล็บ', 'lash' => 'ต่อขนตา', 'lashlift' => 'ลิฟติ้งขนตา',
            'brow' => 'กันคิ้ว / ย้อมคิ้ว', 'browtattoo' => 'สักคิ้ว / สักปาก', 'facial' => 'ทำหน้า', 'wax' => 'แวกซ์ขน', 'makeup' => 'แต่งหน้า',
            'pedicure' => 'เจลเล็บเท้า', 'remove' => 'ถอดเล็บ / ถอดขนตา',
        ]],
        'questions' => [
            $people,
            ['key' => 'old', 'label' => 'มีของเก่าต้องถอดไหม', 'type' => 'choice', 'required' => true, 'for' => ['nail', 'pedicure', 'extension', 'lash', 'remove'], 'options' => ['no' => 'ไม่มี', 'gel' => 'เล็บเจล', 'ext' => 'เล็บต่อ', 'lash' => 'ขนตาต่อ']],
            ['key' => 'waxarea', 'label' => 'แวกซ์ตรงไหน', 'type' => 'multi', 'for' => ['wax'], 'options' => ['arm' => 'แขน', 'underarm' => 'รักแร้', 'leg' => 'ขา', 'face' => 'หน้า', 'back' => 'หลัง', 'bikini' => 'บิกินีไลน์']],
            ['key' => 'gender', 'label' => 'อยากได้ช่าง', 'type' => 'choice', 'match' => 'gender', 'options' => $gender],
            ['key' => 'design', 'label' => 'แบบที่อยากได้', 'type' => 'text', 'placeholder' => 'เช่น เจลสีพื้น หรือขนตาธรรมชาติ'],
            ['key' => 'allergy', 'label' => 'แพ้กาวหรือเครื่องสำอางไหม', 'type' => 'choice', 'private' => true, 'options' => ['no' => 'ไม่แพ้', 'yes' => 'เคยแพ้', 'unsure' => 'ไม่แน่ใจ']],
        ],
        'photo' => 'แนบรูปแบบที่ชอบ',
        'ready' => ['เตรียมโต๊ะ เก้าอี้ ปลั๊กไฟ และแสงสว่าง', 'ล้างมือและเช็ดเครื่องสำอางออกก่อน'],
        'check' => ['ถามเรื่องของเก่าที่ต้องถอด', 'บอกราคาต่อแบบและต่อคน'],
        'steps' => ['ออกเดินทาง', 'เริ่มทำ', 'ทำเสร็จแล้ว'],
    ],

    'makeup-artist' => [
        'category' => ['name' => 'ช่างแต่งหน้า', 'description' => 'แต่งหน้าทำผมเจ้าสาว รับปริญญา งานบุญ และถ่ายแบบ', 'color' => '#DB2777', 'sort_order' => 3],
        'provider' => 'ช่างแต่งหน้า', 'call' => 'จองช่างแต่งหน้า', 'place' => 'onsite', 'now' => false,
        'topic' => ['label' => 'แต่งหน้าไปงานอะไร', 'options' => [
            'wedding' => 'เจ้าสาว / งานแต่ง', 'graduation' => 'รับปริญญา', 'party' => 'ออกงาน / ปาร์ตี้', 'merit' => 'งานบุญ / งานบวช',
            'photoshoot' => 'ถ่ายแบบ', 'stage' => 'การแสดง / รำ', 'interview' => 'สมัครงาน / ลูกเรือ',
            'bridal' => 'เพื่อนเจ้าสาว / แม่บ่าวสาว', 'fancy' => 'แฟนซี / คอสเพลย์', 'lesson' => 'สอนแต่งหน้า',
        ]],
        'questions' => [
            array_merge($people, ['max' => 30]),
            ['key' => 'finish', 'label' => 'ต้องแต่งเสร็จกี่โมง', 'type' => 'text', 'required' => true, 'placeholder' => 'เช่น 06:30 น.'],
            ['key' => 'hair', 'label' => 'ทำผมด้วยไหม', 'type' => 'choice', 'required' => true, 'options' => ['yes' => 'แต่งหน้าและทำผม', 'no' => 'แต่งหน้าอย่างเดียว']],
            ['key' => 'look', 'label' => 'ลุคที่ชอบ', 'type' => 'choice', 'options' => ['natural' => 'ธรรมชาติ', 'glam' => 'จัดเต็ม', 'korean' => 'เกาหลี', 'thai' => 'ไทยประยุกต์', 'talk' => 'ให้ช่างแนะนำ']],
            ['key' => 'trial', 'label' => 'ลองแต่งก่อนวันจริงไหม', 'type' => 'choice', 'for' => ['wedding'], 'options' => ['yes' => 'อยากลอง', 'no' => 'ไม่ต้อง', 'talk' => 'คุยกันก่อน']],
            ['key' => 'dress', 'label' => 'ช่วยแต่งตัว / นุ่งผ้าไทยไหม', 'type' => 'choice', 'for' => ['wedding', 'bridal', 'merit', 'stage'], 'options' => ['yes' => 'ช่วยด้วย', 'no' => 'ไม่ต้อง']],
            ['key' => 'lash', 'label' => 'ติดขนตาปลอมไหม', 'type' => 'choice', 'options' => ['yes' => 'ติด', 'no' => 'ไม่ติด', 'talk' => 'ให้ช่างแนะนำ']],
            ['key' => 'gender', 'label' => 'อยากได้ช่างแต่งหน้า', 'type' => 'choice', 'match' => 'gender', 'options' => $gender],
            ['key' => 'follow', 'label' => 'ให้ตามเติมหน้าที่งานไหม', 'type' => 'choice', 'for' => ['wedding', 'graduation', 'photoshoot'], 'options' => ['no' => 'ไม่ต้อง', 'half' => 'ครึ่งวัน', 'full' => 'ทั้งวัน']],
            ['key' => 'skin', 'label' => 'สภาพผิว', 'type' => 'choice', 'private' => true, 'options' => ['oily' => 'มัน', 'dry' => 'แห้ง', 'mixed' => 'ผสม', 'sensitive' => 'แพ้ง่าย']],
        ],
        'photo' => 'แนบรูปลุคที่อยากได้',
        'ready' => ['เตรียมโต๊ะ เก้าอี้สูง ปลั๊กไฟ และแสงสว่าง', 'ล้างหน้าและทาครีมบำรุงไว้'],
        'check' => ['ยืนยันเวลาต้องเสร็จและจำนวนคน', 'ตกลงมัดจำและค่าเดินทาง'],
        'steps' => ['ออกเดินทาง', 'เริ่มแต่งหน้า', 'แต่งหน้าเสร็จแล้ว'],
    ],

    'fitness-training' => [
        'provider' => 'เทรนเนอร์', 'call' => 'หาเทรนเนอร์', 'place' => 'flexible', 'now' => false,
        'topic' => ['label' => 'อยากฝึกอะไร', 'multi' => true, 'options' => [
            'fatloss' => 'ลดไขมัน', 'muscle' => 'เพิ่มกล้าม', 'yoga' => 'โยคะ', 'pilates' => 'พิลาทิส', 'boxing' => 'มวยไทย / มวยสากล',
            'swim' => 'ว่ายน้ำ', 'run' => 'วิ่ง', 'dance' => 'เต้น', 'elder' => 'ผู้สูงอายุ', 'rehab' => 'ฟื้นฟูร่างกาย',
            'stretch' => 'ยืดเหยียด / แก้ปวดหลัง', 'postnatal' => 'หลังคลอด', 'racket' => 'แบดมินตัน / เทนนิส', 'kids' => 'เด็ก',
        ]],
        'questions' => [
            ['key' => 'level', 'label' => 'พื้นฐานตอนนี้', 'type' => 'choice', 'required' => true, 'options' => ['new' => 'เพิ่งเริ่ม', 'some' => 'ออกบ้างบางครั้ง', 'regular' => 'ออกประจำ', 'athlete' => 'นักกีฬา']],
            $people,
            ['key' => 'age', 'label' => 'คนฝึกอายุ', 'type' => 'multi', 'required' => true, 'options' => ['kid' => 'ไม่ถึง 12 ปี', 'teen' => '12 ถึง 17 ปี', 'adult' => '18 ถึง 59 ปี', 'elder' => '60 ปีขึ้นไป']],
            ['key' => 'days', 'label' => 'สะดวกวันไหน', 'type' => 'multi', 'required' => true, 'options' => ['weekday_am' => 'จันทร์ถึงศุกร์ เช้า', 'weekday_pm' => 'จันทร์ถึงศุกร์ เย็น', 'weekend_am' => 'เสาร์อาทิตย์ เช้า', 'weekend_pm' => 'เสาร์อาทิตย์ บ่าย']],
            ['key' => 'times', 'label' => 'สัปดาห์ละกี่ครั้ง', 'type' => 'choice', 'options' => ['trial' => 'ลองครั้งเดียวก่อน', 't1' => '1 ครั้ง', 't2' => '2 ครั้ง', 't3' => '3 ครั้งขึ้นไป']],
            ['key' => 'gender', 'label' => 'อยากได้เทรนเนอร์', 'type' => 'choice', 'match' => 'gender', 'options' => $gender],
            ['key' => 'gear', 'label' => 'สถานที่และอุปกรณ์', 'type' => 'choice', 'options' => ['none' => 'ไม่มีอุปกรณ์', 'some' => 'มีดัมบ์เบล / เสื่อ', 'gym' => 'มีฟิตเนสในที่พัก', 'park' => 'สวนสาธารณะ']],
            ['key' => 'caution', 'label' => 'อาการบาดเจ็บหรือเรื่องที่ต้องระวัง', 'type' => 'text', 'private' => true, 'placeholder' => 'เช่น เคยเจ็บเข่า'],
        ],
        'ready' => ['เตรียมน้ำดื่ม ผ้าขนหนู และชุดที่ขยับสะดวก', 'เคลียร์พื้นที่ประมาณ 2 x 2 เมตร'],
        'check' => ['ถามเป้าหมายและอาการบาดเจ็บ', 'ตกลงราคาต่อครั้งหรือเป็นคอร์ส'],
        'safety' => 'มีโรคหัวใจหรือเพิ่งผ่าตัด ควรถามแพทย์ก่อนเริ่มฝึก',
        'steps' => ['ออกเดินทาง', 'เริ่มฝึก', 'ฝึกเสร็จแล้ว'],
    ],
];
