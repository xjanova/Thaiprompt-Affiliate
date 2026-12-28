{{-- สวิตช์รับงานอัตโนมัติ — ตัวแปร: $provider (null ได้) --}}
@php $auto = old() ? (bool) old('auto_accept') : (bool) $provider?->auto_accept_bookings; @endphp
<label class="nvm-pref">
    <span class="nvm-pref__ic"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
    <span class="nvm-pref__t"><b>รับงานให้อัตโนมัติ</b><small>ระบบกดรับแทนคุณทันทีที่งานเข้า เหมาะกับคนที่พร้อมออกงานตลอดเวลาที่เปิดรับ</small></span>
    <span class="nvm-sw"><input type="checkbox" name="auto_accept" value="1" @checked($auto)><i></i></span>
</label>
