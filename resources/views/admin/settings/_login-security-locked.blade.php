{{-- แจ้งว่าทำไมแก้ไม่ได้ (ด่านจริงอยู่ที่ gate manage-login-security) --}}
<div class="tr-alert is-info">
    <i class="fas fa-lock" aria-hidden="true"></i>
    <div>{{ \App\Policies\SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE }}</div>
</div>
