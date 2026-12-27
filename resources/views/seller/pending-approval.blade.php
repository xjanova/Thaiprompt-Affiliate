{{--
 | ร้านค้ารอทีมงานอนุมัติ (EnsureHasVendorStore · store.status = pending) — ธีมโนวา
 | ตัวแปร: $store (VendorStore), $hasPendingPayment (bool)
 --}}
@php
    // 🎓 ยังสอบไม่ผ่าน = ยังอนุมัติไม่ได้ → บอกให้ไปสอบ พร้อมปุ่มเข้าห้องเรียน
    $nvTraining = app(\App\Services\Classroom\TrainingGate::class);
    $nvMustStudy = $nvTraining->blocks($store, \App\Models\ClassroomCourse::ROLE_SELLER);
    $nvCourse = $nvMustStudy ? $nvTraining->requirementFor($store->user, \App\Models\ClassroomCourse::ROLE_SELLER) : null;
    // 🪪 สถานะ KYC จากชุดขั้นตอนเดียวกับหลังบ้าน
    $nvKyc = collect(app(\App\Services\Seller\SellerApplicationService::class)->pendingProgress($store)['steps'] ?? [])->firstWhere('key', 'kyc');
    $nvPendingDetails = array_values(array_filter([
        ['label' => 'ร้านค้า', 'value' => $store->store_name],
        $nvKyc ? ['label' => $nvKyc['label'], 'value' => $nvKyc['detail']] : null,
        $nvCourse ? ['label' => 'คอร์สที่ต้องเรียน (คอร์สเดียว)', 'value' => $nvCourse['title']] : null,
        $nvCourse ? ['label' => 'เรียนแล้ว', 'value' => $nvCourse['completed_lessons'].' จาก '.$nvCourse['lesson_count'].' บท'] : null,
        $nvCourse ? ['label' => 'ข้อสอบ', 'value' => 'ต้องตอบถูก '.$nvCourse['pass_score'].' จาก '.$nvCourse['question_count'].' ข้อ'] : null,
        $nvMustStudy ? null : ['label' => 'สถานะ', 'value' => 'รอทีมงานตรวจสอบและอนุมัติ'],
        ['label' => 'ส่งคำขอเมื่อ', 'value' => optional($store->created_at)->format('d/m/Y H:i') ?? '-'],
    ]));
    $nvMessage = $nvMustStudy
        ? $nvTraining->message(\App\Models\ClassroomCourse::ROLE_SELLER)
        : 'ทีมงานกำลังตรวจสอบข้อมูลร้าน "'.$store->store_name.'" เมื่ออนุมัติแล้วคุณจะได้รับการแจ้งเตือน และเข้าหลังร้านเพื่อลงสินค้าได้ทันที';
    $nvActions = [['href' => url('/'), 'label' => 'กลับหน้าแรก', 'icon' => 'fa-house', 'primary' => ! $nvMustStudy]];
    if ($nvMustStudy) {
        array_unshift($nvActions, ['href' => $nvCourse ? route('user.classroom.course', $nvCourse['id']) : route('user.classroom.index'), 'label' => 'ไปเรียนและสอบ', 'icon' => 'fa-graduation-cap', 'primary' => true]);
    }
@endphp
@include('errors.nova-page', [
    'nvCode' => '⏳',
    'nvTitle' => $nvMustStudy ? 'เหลือเรียนและสอบ ก่อนเปิดร้านได้' : 'ร้านของคุณกำลังรอทีมงานอนุมัติ',
    'nvMessage' => $nvMessage
        .($hasPendingPayment ? ' · แพ็กเกจที่เลือกไว้ชำระเงินได้หลังร้านได้รับการอนุมัติ' : ''),
    'nvDeco' => 'bell.webp',
    'nvDetails' => $nvPendingDetails,
    'nvActions' => $nvActions,
])
