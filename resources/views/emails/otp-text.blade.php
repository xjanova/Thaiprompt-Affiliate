{{-- ฉบับข้อความล้วนของอีเมล OTP (แอปเมลที่ไม่แสดง HTML / ตัวกรองสแปมดูคู่กัน) — text/plain จึงไม่ต้อง escape เป็น HTML entity --}}
{!! $heading !!}

@foreach ($details as $line)
{!! $line !!}
@endforeach

รหัส OTP ของคุณคือ: {!! $otp !!}

รหัสนี้จะหมดอายุใน {!! $minutes !!} นาที ห้ามบอกรหัสนี้กับใคร รวมถึงคนที่อ้างว่าเป็นทีมงาน

หากคุณไม่ได้ทำการนี้ กรุณาเพิกเฉยต่ออีเมลนี้

— {!! config('mail.brand.name', 'Thaiprompt') !!}
