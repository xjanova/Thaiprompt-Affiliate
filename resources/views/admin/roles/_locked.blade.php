{{-- แจ้งว่าทำไมไม่มีปุ่มจัดการบทบาท (ด่านจริงอยู่ที่ RolePolicy) --}}
<div class="tr-alert is-info">
    <i class="fas fa-lock" aria-hidden="true"></i>
    <div>{{ \App\Policies\RolePolicy::DENIED_MESSAGE }}</div>
</div>
