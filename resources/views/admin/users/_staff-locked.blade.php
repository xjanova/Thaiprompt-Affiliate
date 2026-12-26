{{-- แจ้งว่าทำไมไม่มีปุ่มแก้ไข: บัญชีทีมงานของคนอื่น (ด่านจริงอยู่ที่ UserPolicy) --}}
<div class="tr-alert is-info">
    <i class="fas fa-lock" aria-hidden="true"></i>
    <div>{{ \App\Policies\UserPolicy::STAFF_DENIED_MESSAGE }}</div>
</div>
