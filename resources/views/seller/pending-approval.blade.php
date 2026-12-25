{{--
 | ร้านค้ารอทีมงานอนุมัติ (EnsureHasVendorStore · store.status = pending) — ธีมโนวา
 | ตัวแปร: $store (VendorStore), $hasPendingPayment (bool)
 --}}
@php
    $nvPendingDetails = [
        ['label' => 'ร้านค้า', 'value' => $store->store_name],
        ['label' => 'สถานะ', 'value' => 'รอทีมงานตรวจสอบและอนุมัติ'],
        ['label' => 'ส่งคำขอเมื่อ', 'value' => optional($store->created_at)->format('d/m/Y H:i') ?? '-'],
    ];

    // 🎓 ยังสอบไม่ผ่าน = ยังอนุมัติไม่ได้ → บอกให้ไปสอบ พร้อมปุ่มเข้าห้องเรียน
    $nvTraining = app(\App\Services\Classroom\TrainingGate::class);
    $nvMustStudy = $nvTraining->blocks($store, \App\Models\ClassroomCourse::ROLE_SELLER);
    $nvMessage = $nvMustStudy
        ? $nvTraining->message(\App\Models\ClassroomCourse::ROLE_SELLER)
        : 'ทีมงานกำลังตรวจสอบข้อมูลร้าน "'.$store->store_name.'" เมื่ออนุมัติแล้วคุณจะได้รับการแจ้งเตือน และเข้าหลังร้านเพื่อลงสินค้าได้ทันที';
    $nvActions = [['href' => url('/'), 'label' => 'กลับหน้าแรก', 'icon' => 'fa-house', 'primary' => ! $nvMustStudy]];
    if ($nvMustStudy) {
        array_unshift($nvActions, ['href' => route('user.classroom.index'), 'label' => 'เข้าห้องเรียน', 'icon' => 'fa-graduation-cap', 'primary' => true]);
    }
@endphp
@include('errors.nova-page', [
    'nvCode' => '⏳',
    'nvTitle' => 'ร้านของคุณกำลังรอทีมงานอนุมัติ',
    'nvMessage' => $nvMessage
        .($hasPendingPayment ? ' · แพ็กเกจที่เลือกไว้ชำระเงินได้หลังร้านได้รับการอนุมัติ' : ''),
    'nvDeco' => 'bell.webp',
    'nvDetails' => $nvPendingDetails,
    'nvActions' => $nvActions,
])
