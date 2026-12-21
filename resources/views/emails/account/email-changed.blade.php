{{-- แจ้งอีเมลเดิมว่าอีเมลบัญชีถูกเปลี่ยน (AccountEmailChangedMail) --}}
@extends('emails.layouts.thaiprompt')

@section('title', 'อีเมลบัญชีของคุณถูกเปลี่ยน')
@section('preheader', 'อีเมลบัญชีถูกเปลี่ยนเมื่อ '.$changedAt.' น. ถ้าไม่ใช่คุณ ติดต่อทีมงานทันที')
@section('icon', 'security')
@section('heading', 'อีเมลบัญชีถูกเปลี่ยน')
@section('subheading', 'แจ้งเตือนความปลอดภัยของบัญชี '.config('mail.brand.name', 'Thaiprompt'))

@section('content')
    <p style="margin:0 0 12px;">สวัสดีคุณ <strong>{{ $userName }}</strong></p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;">
        <tr>
            <td bgcolor="#F4F6FB" style="background-color:#F4F6FB; border-left:4px solid #C8A24A; border-radius:10px; padding:12px 16px; font-size:15px; line-height:1.8; color:#26324D;">
                <div>อีเมลเดิม: <strong>{{ $oldEmail }}</strong></div>
                <div>อีเมลใหม่: <strong>{{ $newEmailMasked }}</strong></div>
                <div>เวลา: <strong>{{ $changedAt }} น.</strong></div>
            </td>
        </tr>
    </table>

    <p style="margin:0 0 6px;">อีเมลนี้จะไม่ได้รับข่าวสารของบัญชีอีกต่อไป ถ้าคุณเป็นคนเปลี่ยนเอง ไม่ต้องทำอะไรเพิ่ม</p>

    @include('emails.partials.notice', [
        'type' => 'warning',
        'title' => 'ถ้าคุณไม่ได้เปลี่ยนอีเมล',
        'slot' => 'บัญชีของคุณอาจถูกผู้อื่นเข้าใช้งาน กรุณาติดต่อทีมงานทันทีที่ <a href="mailto:'.e($supportEmail).'" style="color:#C8352B;">'.e($supportEmail).'</a> และถ้ายังเข้าสู่ระบบได้ ให้เปลี่ยนรหัสผ่านที่ <a href="'.e($profileUrl).'" style="color:#C8352B;">หน้าโปรไฟล์</a>',
    ])
@endsection
