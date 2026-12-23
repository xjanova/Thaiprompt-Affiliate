{{-- แจ้งการเปลี่ยน PIN กระเป๋าเงิน หรือบัญชี LINE ที่ใช้เข้าสู่ระบบ (AccountSecurityNoticeMail) --}}
@extends('emails.layouts.thaiprompt')

@section('title', $title)
@section('preheader', $title.' เมื่อ '.$changedAt.' ถ้าไม่ใช่คุณ ติดต่อทีมงานทันที')
@section('icon', 'security')
@section('heading', $title)
@section('subheading', 'แจ้งเตือนความปลอดภัยของบัญชี '.config('mail.brand.name', 'Thaiprompt'))

@section('content')
    <p style="margin:0 0 12px;">สวัสดีคุณ <strong>{{ $userName }}</strong></p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;">
        <tr>
            <td bgcolor="#F4F6FB" style="background-color:#F4F6FB; border-left:4px solid #C8A24A; border-radius:10px; padding:12px 16px; font-size:15px; line-height:1.8; color:#26324D;">
                <div>{{ $notice }}</div>
                <div>เวลา: <strong>{{ $changedAt }}</strong></div>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 6px;">ถ้าคุณเป็นคนทำเอง ไม่ต้องทำอะไรเพิ่ม</p>

    @include('emails.partials.notice', [
        'type' => 'warning',
        'title' => 'ถ้าคุณไม่ได้ทำรายการนี้',
        'slot' => 'บัญชีของคุณอาจถูกผู้อื่นใช้งาน กรุณาติดต่อทีมงานทันทีที่ <a href="mailto:'.e($supportEmail).'" style="color:#C8352B;">'.e($supportEmail).'</a> และเปลี่ยนรหัสผ่านที่ <a href="'.e($profileUrl).'" style="color:#C8352B;">หน้าโปรไฟล์</a>',
    ])
@endsection
