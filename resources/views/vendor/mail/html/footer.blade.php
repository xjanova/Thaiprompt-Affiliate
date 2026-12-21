{{-- ส่วนท้ายอีเมลแบรนด์: แถบกรมท่าลายกนก + ช่องทางติดต่อ --}}
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="footer-band" align="center" bgcolor="#002165" style="background-image: url('{{ asset('images/email/footer.jpg') }}'); background-size: cover; background-position: center bottom;">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</td>
</tr>
<tr>
<td class="footer-note" align="center">
อีเมลนี้ส่งอัตโนมัติจากระบบ {{ config('mail.brand.name', 'Thaiprompt') }} · © {{ date('Y') }} {{ config('mail.brand.name', 'Thaiprompt') }}
</td>
</tr>
</table>
</td>
</tr>
