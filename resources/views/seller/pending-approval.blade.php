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
@endphp
@include('errors.nova-page', [
    'nvCode' => '⏳',
    'nvTitle' => 'ร้านของคุณกำลังรอทีมงานอนุมัติ',
    'nvMessage' => 'ทีมงานกำลังตรวจสอบข้อมูลร้าน "'.$store->store_name.'" เมื่ออนุมัติแล้วคุณจะได้รับการแจ้งเตือน และเข้าหลังร้านเพื่อลงสินค้าได้ทันที'
        .($hasPendingPayment ? ' · แพ็กเกจที่เลือกไว้ชำระเงินได้หลังร้านได้รับการอนุมัติ' : ''),
    'nvDeco' => 'bell.webp',
    'nvDetails' => $nvPendingDetails,
    'nvActions' => [
        ['href' => url('/'), 'label' => 'กลับหน้าแรก', 'icon' => 'fa-house', 'primary' => true],
    ],
])
