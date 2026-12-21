{{--
    อีเมลรหัส OTP (EmailOtpService::sendOtpEmail) — สมัครสมาชิก / เข้าสู่ระบบ / รีเซ็ตรหัสผ่าน / เปลี่ยนอีเมล / ลบบัญชี
    @param string   $otp
    @param int      $minutes
    @param string   $heading
    @param string   $subheading
    @param string   $icon      otp | security
    @param string[] $details   บรรทัดอธิบายคำขอ (มีชื่อ/อีเมลที่ผู้ใช้พิมพ์ → แสดงผ่าน {{ }} เท่านั้น)
--}}
@extends('emails.layouts.thaiprompt')

@section('title', $heading)
@section('preheader', $heading.' — รหัสหมดอายุใน '.$minutes.' นาที ห้ามบอกรหัสนี้กับใคร')
@section('icon', $icon)
@section('heading', $heading)
@section('subheading', $subheading)

@section('content')
    @if (! empty($details))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;">
            <tr>
                <td bgcolor="#F4F6FB" style="background-color:#F4F6FB; border-left:4px solid #C8A24A; border-radius:10px; padding:12px 16px; font-size:15px; line-height:1.7; color:#26324D;">
                    @foreach ($details as $line)
                        <div>{{ $line }}</div>
                    @endforeach
                </td>
            </tr>
        </table>
    @endif

    @include('emails.partials.code', ['code' => $otp, 'minutes' => $minutes])

    @include('emails.partials.notice', [
        'type' => 'warning',
        'title' => 'คำเตือน:',
        'slot' => 'ห้ามบอกรหัสนี้กับใคร รวมถึงคนที่อ้างว่าเป็นทีมงาน '.e(config('mail.brand.name', 'Thaiprompt')).' — ทีมงานจะไม่ขอรหัส OTP จากคุณไม่ว่ากรณีใด ๆ',
    ])

    <p style="margin:18px 0 0; text-align:center; font-size:14px; color:#6B7896;">
        ถ้าคุณไม่ได้ทำรายการนี้ ไม่ต้องทำอะไร และไม่ต้องตอบกลับอีเมลนี้
    </p>
@endsection
