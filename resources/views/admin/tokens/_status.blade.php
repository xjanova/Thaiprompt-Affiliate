{{-- ป้ายสถานะ Token (ค่าตาม enum ของ tpix_tokens.status) --}}
@php($tk = [
    'draft' => ['neutral', 'fa-pen-ruler', 'ฉบับร่าง'], 'deploying' => ['info', 'fa-spinner', 'กำลัง Deploy'],
    'deployed' => ['success', 'fa-rocket', 'Deploy แล้ว'], 'verified' => ['success', 'fa-shield-halved', 'ตรวจสอบแล้ว'],
    'active' => ['success', 'fa-circle-check', 'ใช้งาน'], 'paused' => ['warning', 'fa-circle-pause', 'พักไว้'],
    'suspended' => ['danger', 'fa-ban', 'ระงับ'], 'failed' => ['danger', 'fa-circle-xmark', 'ไม่สำเร็จ'],
    'pending' => ['warning', 'fa-clock', 'รออนุมัติ'], 'rejected' => ['danger', 'fa-circle-xmark', 'ปฏิเสธ'],
][$token->status] ?? ['neutral', 'fa-circle', $token->status])
<x-royal.status :tone="$tk[0]" :icon="$tk[1]" :label="$tk[2]" />
