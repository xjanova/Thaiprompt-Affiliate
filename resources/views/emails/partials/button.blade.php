{{--
    ปุ่มทองไล่เฉดแบบ bulletproof (ตาราง + bgcolor สำรอง สำหรับ Outlook ที่ไม่รู้จัก gradient)
    @param string $url
    @param string $label
--}}
@php($font = "'Prompt','Sarabun','Leelawadee UI','Leelawadee','Tahoma',Arial,sans-serif")
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 4px;">
    <tr>
        <td align="center">
            <table role="presentation" class="tp-btn" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td align="center" bgcolor="#D4AF52"
                        style="background-color:#D4AF52; background-image:linear-gradient(180deg,#F7DE8E 0%,#D9B356 45%,#B88E2F 100%); border:1px solid #A67C22; border-radius:14px; box-shadow:0 6px 16px rgba(184,142,47,0.35);">
                        <a href="{{ $url }}" target="_blank"
                           style="display:inline-block; padding:16px 44px; font-family:{{ $font }}; font-size:21px; font-weight:700; line-height:1.2; color:#0B1A3F; text-decoration:none; border-radius:14px;">
                            {{ $label }}&nbsp;&nbsp;›
                        </a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
