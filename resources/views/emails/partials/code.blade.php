{{--
    กล่องรหัส OTP — ตัวเลขใหญ่สีทองบนพื้นกรมท่า จุดที่เด่นที่สุดของอีเมล
    @param string $code     รหัส (ตัวเลขติดกัน กดค้างคัดลอกแล้วไม่มีช่องว่างปน)
    @param int    $minutes  อายุของรหัส (นาที)
--}}
@php($font = "'Prompt','Sarabun','Leelawadee UI','Leelawadee','Tahoma',Arial,sans-serif")
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 0;">
    <tr>
        <td align="center">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:440px;">
                <tr>
                    <td align="center" bgcolor="#0B1A3F"
                        style="background-color:#0B1A3F; background-image:linear-gradient(135deg,#0B1A3F 0%,#13285E 55%,#0B1A3F 100%); border:2px solid #C8A24A; border-radius:16px; padding:20px 12px; box-shadow:0 6px 18px rgba(11,26,63,0.25);">
                        <div class="tp-code" style="font-family:'Segoe UI',Arial,Helvetica,sans-serif; font-size:44px; line-height:1.1; font-weight:800; letter-spacing:12px; color:#F2D27A; padding-left:12px; mso-line-height-rule:exactly;">{{ $code }}</div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td align="center" style="padding:14px 0 0; font-family:{{ $font }}; font-size:15px; color:#3B4A6B;">
            ⏱ รหัสนี้หมดอายุภายใน
            <span style="display:inline-block; background-color:#FCEFC7; color:#0B1A3F; font-weight:700; border-radius:8px; padding:2px 10px;">{{ $minutes }} นาที</span>
        </td>
    </tr>
</table>
