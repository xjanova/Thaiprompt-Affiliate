{{-- ลิงก์ยืนยันอีเมลบัญชี (VerifyAccountEmailMail) --}}
@extends('emails.layouts.thaiprompt')

@section('title', 'ยืนยันอีเมลของคุณ')
@section('preheader', 'กดปุ่มเพื่อยืนยันอีเมลบัญชี '.config('mail.brand.name', 'Thaiprompt').' ลิงก์ใช้ได้ '.$hours.' ชั่วโมง')
@section('icon', 'verify')
@section('heading', 'ยืนยันอีเมลของคุณ')
@section('subheading', 'เพื่อเปิดใช้งานอีเมลนี้กับบัญชี '.config('mail.brand.name', 'Thaiprompt').' และรับข่าวสารสำคัญของบัญชี')

@section('content')
    <p style="margin:0 0 18px; text-align:center;">สวัสดีคุณ <strong>{{ $userName }}</strong> กดปุ่มด้านล่างเพื่อยืนยันว่าอีเมลนี้เป็นของคุณ</p>

    @include('emails.partials.button', ['url' => $verifyUrl, 'label' => 'ยืนยันอีเมล'])

    <p style="margin:16px 0 0; text-align:center; font-size:14px; color:#6B7896;">
        ลิงก์นี้ใช้ได้ {{ $hours }} ชั่วโมง ถ้าหมดอายุ ขอลิงก์ใหม่ได้ที่หน้าโปรไฟล์
    </p>

    @include('emails.partials.notice', [
        'type' => 'info',
        'title' => 'กดปุ่มไม่ได้?',
        'slot' => 'คัดลอกลิงก์นี้ไปเปิดในเบราว์เซอร์: <a href="'.e($verifyUrl).'" style="color:#2F6BFF; word-break:break-all;">'.e($verifyUrl).'</a>',
    ])

    <p style="margin:18px 0 0; text-align:center; font-size:14px; color:#6B7896;">
        ถ้าคุณไม่ได้ขอยืนยันอีเมลนี้ ไม่ต้องกดลิงก์ และเพิกเฉยต่ออีเมลนี้ได้
    </p>
@endsection
