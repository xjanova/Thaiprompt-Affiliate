{{-- เตือนให้ใช้รถคันที่ลงทะเบียนเท่านั้น + บทลงโทษ (ข้อความชุดเดียวทุกหน้า) --}}
<div class="nvm-status is-warn" role="note">
    <svg class="nvm-ico"><use href="#nvm-i-scooter"/></svg>
    <span>ใช้รถคันเดียวกับที่ลงทะเบียนไว้เท่านั้น
        <small>{{ \App\Services\Rider\VehicleViolationService::RULE }} · เปลี่ยนรถให้ส่งคำขอและรออนุมัติก่อนใช้คันใหม่</small>
    </span>
</div>
