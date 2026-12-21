{{--
    แม่แบบอีเมลกลางของ Thaiprompt (โทนน้ำเงินกรมท่า + ทอง + ลายกนก) — ทุกอีเมลที่ส่งถึงลูกค้าใช้ตัวนี้

    ส่วนที่หน้าลูกต้องกำหนด (@section):
      - title       หัวเรื่องในแท็บ/ชื่ออีเมล
      - preheader   ข้อความสั้นที่กล่องจดหมายแสดงต่อท้ายหัวเรื่อง (ไม่โชว์ในตัวอีเมล)
      - icon        otp | verify | security | bell  → ไอคอน 3D ใต้แบนเนอร์ (ไม่ใส่ = ไม่มีไอคอน)
      - heading     หัวข้อใหญ่ของอีเมล
      - subheading  คำอธิบายสั้นใต้หัวข้อ (ไม่บังคับ)
      - content     เนื้อหา

    ทำเป็นตาราง + inline style ทั้งหมด เพราะ Gmail/Outlook ตัด <style> และ CSS สมัยใหม่ออกเกือบหมด
    ภาพอยู่ที่ public/images/email/ (ภาพทั้งหมดจาก ChatGPT ตามดีไซน์ที่เจ้าของเลือก 2026-12-21)
--}}
@php
    $brand = config('mail.brand.name', 'Thaiprompt');
    $supportEmail = \App\Support\ContactInfo::supportEmail();
    $siteUrl = rtrim((string) config('app.url'), '/');
    $img = fn (string $file) => asset('images/email/'.$file);
    $icon = trim($__env->yieldContent('icon'));
    $icons = ['otp' => 'icon-otp.png', 'verify' => 'icon-verify.png', 'security' => 'icon-security.png', 'bell' => 'icon-bell.png'];
    $font = "'Prompt','Sarabun','Leelawadee UI','Leelawadee','Tahoma',Arial,sans-serif";
@endphp
<!DOCTYPE html>
<html lang="th" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title', $brand)</title>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        body { margin: 0 !important; padding: 0 !important; width: 100% !important; }
        img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
        a { text-decoration: none; }
        @media only screen and (max-width: 620px) {
            .tp-container { width: 100% !important; }
            .tp-pad { padding-left: 22px !important; padding-right: 22px !important; }
            .tp-h1 { font-size: 24px !important; }
            .tp-code { font-size: 34px !important; letter-spacing: 8px !important; }
            .tp-btn a { display: block !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#00144A;">
    {{-- ข้อความพรีวิวในกล่องจดหมาย (ซ่อนในตัวอีเมล) --}}
    <div style="display:none; max-height:0; overflow:hidden; mso-hide:all; font-size:1px; line-height:1px; color:#0B1A3F; opacity:0;">
        @yield('preheader')&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;&#8199;&#65279;&#847;
    </div>

    {{-- พื้นหลังรอบนอก: ริ้วแสงทองด้านบน ไล่จางลงเป็นสีพื้น #00144A (แอปที่ไม่แสดงภาพพื้นหลังจะเห็นสีพื้นอย่างเดียว) --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#00144A"
           style="background-color:#00144A; background-image:url('{{ $img('bg.jpg') }}'); background-position:center top; background-size:100% auto; background-repeat:no-repeat;">
        <tr>
            <td align="center" style="padding:28px 12px 36px;">

                <table role="presentation" class="tp-container" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px; max-width:600px;">
                    {{-- แบนเนอร์หัวอีเมล --}}
                    <tr>
                        <td style="border-radius:18px 18px 0 0; overflow:hidden; background-color:#0B1A3F; line-height:0; font-size:0;">
                            <a href="{{ $siteUrl }}" target="_blank" style="display:block;">
                                <img src="{{ $img('header.jpg') }}" width="600" alt="{{ $brand }} — แพลตฟอร์ม AI + E-commerce + Affiliate ของคนไทย"
                                     style="display:block; width:100%; max-width:600px; height:auto; border-radius:18px 18px 0 0; color:#F2D27A; font-family:{{ $font }}; font-size:22px; font-weight:700; line-height:1.4;">
                            </a>
                        </td>
                    </tr>

                    {{-- การ์ดเนื้อหา --}}
                    <tr>
                        <td bgcolor="#FFFFFF" class="tp-pad" style="background-color:#FFFFFF; background-image:linear-gradient(180deg,#FFFFFF 0%,#F5F7FC 100%); padding:30px 44px 12px; border-left:1px solid #C8A24A; border-right:1px solid #C8A24A;">
                            @if ($icon !== '' && isset($icons[$icon]))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td align="center" style="padding:0 0 6px;">
                                            <img src="{{ $img($icons[$icon]) }}" width="132" height="132" alt="" style="display:block; width:132px; height:132px;">
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            {{-- หัวข้อใหญ่ + ช่อใบทองสองข้าง --}}
                            <table role="presentation" align="center" cellpadding="0" cellspacing="0" border="0" style="margin:0 auto;">
                                <tr>
                                    <td valign="middle" style="padding:0 10px 0 0;">
                                        <img src="{{ $img('leaf-left.png') }}" width="30" height="38" alt="" style="display:block; width:30px; height:38px;">
                                    </td>
                                    <td valign="middle" align="center">
                                        <h1 class="tp-h1" style="margin:0; font-family:{{ $font }}; font-size:28px; line-height:1.35; font-weight:700; color:#0B1A3F;">@yield('heading')</h1>
                                    </td>
                                    <td valign="middle" style="padding:0 0 0 10px;">
                                        <img src="{{ $img('leaf-right.png') }}" width="30" height="38" alt="" style="display:block; width:30px; height:38px;">
                                    </td>
                                </tr>
                            </table>

                            @hasSection('subheading')
                                <p style="margin:10px 0 0; text-align:center; font-family:{{ $font }}; font-size:16px; line-height:1.6; color:#3B4A6B;">@yield('subheading')</p>
                            @endif

                            <div style="font-family:{{ $font }}; font-size:16px; line-height:1.75; color:#26324D; padding-top:22px;">
                                @yield('content')
                            </div>

                            {{-- เส้นคั่นลายกนก --}}
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" style="padding:22px 0 18px; line-height:0; font-size:0;">
                                        <img src="{{ $img('divider.png') }}" width="420" alt="" style="display:block; width:100%; max-width:420px; height:auto;">
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- ส่วนท้าย --}}
                    <tr>
                        <td bgcolor="#002165" background="{{ $img('footer.jpg') }}"
                            style="background-color:#002165; background-image:url('{{ $img('footer.jpg') }}'); background-size:cover; background-position:center bottom; border-radius:0 0 18px 18px; border:1px solid #C8A24A; border-top:0; padding:24px 76px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td align="center" style="font-family:{{ $font }}; font-size:20px; font-weight:700; color:#F2D27A; letter-spacing:0.5px;">
                                        <a href="{{ $siteUrl }}" target="_blank" style="color:#F2D27A; text-decoration:none;">{{ $brand }}</a>
                                    </td>
                                </tr>
                                <tr>
                                    <td align="center" style="padding-top:6px; font-family:{{ $font }}; font-size:14px; line-height:1.7; color:#C9D3EE;">
                                        มีคำถามหรือต้องการความช่วยเหลือ ติดต่อ
                                        <a href="mailto:{{ $supportEmail }}" style="color:#F2D27A; text-decoration:underline;">{{ $supportEmail }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" style="padding:16px 10px 0; font-family:{{ $font }}; font-size:12px; line-height:1.6; color:#8C9BC4;">
                            อีเมลนี้ส่งอัตโนมัติจากระบบ {{ $brand }} · © {{ date('Y') }} {{ $brand }}
                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>
</body>
</html>
