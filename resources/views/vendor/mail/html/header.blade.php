{{-- แบนเนอร์หัวอีเมลแบรนด์ (แทนชื่อแอปตัวหนังสือของ Laravel) --}}
@props(['url'])
<tr>
<td class="header">
<table class="header-table" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td style="line-height: 0; font-size: 0; border-radius: 18px 18px 0 0; background-color: #0B1A3F;">
<a href="{{ $url }}" target="_blank" style="display: block;">
<img src="{{ asset('images/email/header.jpg') }}" width="600" alt="{{ config('mail.brand.name', 'Thaiprompt') }} — แพลตฟอร์ม AI + E-commerce + Affiliate ของคนไทย" style="display: block; width: 100%; max-width: 600px; height: auto; border: 0; border-radius: 18px 18px 0 0; color: #F2D27A; font-size: 22px; font-weight: 700;">
</a>
</td>
</tr>
</table>
</td>
</tr>
