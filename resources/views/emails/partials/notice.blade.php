{{--
    กล่องคำเตือน/หมายเหตุ
    @param string $type   warning (แดง) | info (ฟ้า) — ค่าเริ่มต้น warning
    @param string $title  หัวข้อตัวหนา (เช่น "คำเตือน:")
    @param string $slot   เนื้อหา (HTML ได้ — ผู้เรียกต้อง escape ค่าที่มาจากผู้ใช้เอง)
--}}
@php
    $font = "'Prompt','Sarabun','Leelawadee UI','Leelawadee','Tahoma',Arial,sans-serif";
    $isInfo = ($type ?? 'warning') === 'info';
    $bg = $isInfo ? '#EEF3FF' : '#FDF0EC';
    $border = $isInfo ? '#B9CBFF' : '#F3C4B8';
    $accent = $isInfo ? '#2F6BFF' : '#C8352B';
    $text = $isInfo ? '#1E3A7A' : '#6E2A22';
    $mark = $isInfo ? 'i' : '!';
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 0;">
    <tr>
        <td bgcolor="{{ $bg }}" style="background-color:{{ $bg }}; border:1px solid {{ $border }}; border-radius:14px; padding:14px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td valign="top" width="38" style="width:38px; padding-top:2px;">
                        <div style="width:28px; height:28px; line-height:26px; border:2px solid {{ $accent }}; border-radius:50%; text-align:center; font-family:Arial,sans-serif; font-weight:800; font-size:16px; color:{{ $accent }};">{{ $mark }}</div>
                    </td>
                    <td valign="top" style="font-family:{{ $font }}; font-size:14px; line-height:1.65; color:{{ $text }};">
                        @if (! empty($title))
                            <strong style="color:{{ $accent }}; font-size:15px;">{{ $title }}</strong>
                        @endif
                        {!! $slot !!}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
