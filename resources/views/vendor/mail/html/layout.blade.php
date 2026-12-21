{{-- โครงอีเมลแจ้งเตือนของ Laravel (MailMessage / markdown) — หน้าตาเดียวกับ emails/layouts/thaiprompt.blade.php --}}
@php
    $brand = config('mail.brand.name', 'Thaiprompt');
    $bg = asset('images/email/bg.jpg');
@endphp
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="th">
<head>
<title>{{ $brand }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@400;600;700&display=swap" rel="stylesheet">
<style>
@media only screen and (max-width: 620px) {
.inner-body, .footer, .header-table { width: 100% !important; }
.content-cell { padding-left: 22px !important; padding-right: 22px !important; }
}
@media only screen and (max-width: 500px) {
.button { width: 100% !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#00144A" style="background-image:url('{{ $bg }}'); background-position:center top; background-size:100% auto; background-repeat:no-repeat;">
<tr>
<td align="center" style="padding: 28px 12px 36px;">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}

<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center" style="padding: 22px 0 4px; line-height: 0; font-size: 0;">
<img src="{{ asset('images/email/divider.png') }}" width="420" alt="" style="display: block; width: 100%; max-width: 420px; height: auto; border: 0;">
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
