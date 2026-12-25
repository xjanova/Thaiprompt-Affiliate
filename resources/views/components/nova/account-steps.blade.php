{{--
    การ์ดสิ่งที่บัญชีนี้ยังทำได้อีก วางเรียงข้างกัน (หน้าหลัก + แดชบอร์ดสมาชิก)
      1. ยืนยันตัวตน (KYC)      — ยังไม่ส่ง หรือไม่ผ่าน
      2. เชื่อมต่อ LINE         — สมัครด้วยอีเมล ยังไม่ได้ผูก LINE
      3. อัปเกรดเป็นนักธุรกิจ  — ยังเป็นผู้บริโภค (น้อง Eve อัปเกรดให้ในแชท การ์ดหายทันทีผ่านเหตุการณ์ member-upgraded)
    ทำเรื่องไหนเสร็จ การ์ดนั้นหายไป ครบทุกเรื่องแล้วไม่แสดงอะไรเลย

    member = แถวสายงานของผู้ใช้ (null ได้) · kyc = สถานะที่หน้าคำนวณไว้แล้ว (ไม่ส่ง = คิดเอง)
--}}
@props(['user', 'member' => null, 'kyc' => null])

@php
    $has = fn (string $name) => \Illuminate\Support\Facades\Route::has($name);
    $kyc ??= $user->isKycVerified() ? 'approved' : ($user->isKycPending() ? 'pending' : ($user->kyc_status === 'rejected' ? 'rejected' : 'not_submitted'));

    $showKyc = in_array($kyc, ['not_submitted', 'rejected'], true) && $has('user.kyc.index');
    $showLine = ! $user->line_user_id && $has('line.link') && app(\App\Services\LineService::class)->isConfigured();
    $showUpgrade = $has('user.mlm.management.upgrade') && app(\App\Services\BusinessUpgrade::class)->available($member);
    $here = '/'.ltrim(request()->path(), '/');
@endphp

@if($showKyc || $showLine || $showUpgrade)
<div x-data="{ open: false, busy: false, upgrade: @js($showUpgrade) }"
     @if(! $showKyc && ! $showLine) x-show="upgrade" @endif
     @member-upgraded.window="upgrade = false; open = false"
     @pageshow.window="busy = false"
     @keydown.escape.window="if (! busy) open = false">
    <section class="nvm-ready" aria-label="ทำบัญชีให้พร้อมใช้งาน">
        @if($showKyc)
            <div data-tour="member.dashboard.kyc" class="nvm-card nvm-ready__card {{ $kyc === 'rejected' ? 'nvm-ready__card--bad' : '' }}">
                <span class="nvm-ready__ic"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg></span>
                <div class="nvm-ready__txt">
                    @if($kyc === 'rejected')
                        <b>เอกสารยืนยันตัวตนไม่ผ่าน</b>
                        <p>ดูเหตุผลแล้วส่งใหม่ ผ่านแล้วถอนเงินได้</p>
                    @else
                        <b>ยืนยันตัวตนเพื่อปลดล็อกการถอนเงิน</b>
                        <p>ส่งรูปบัตรประชาชนกับเซลฟี่ ใช้เวลาไม่กี่นาที</p>
                    @endif
                </div>
                <a class="nvm-btn nvm-btn--gold" href="{{ route('user.kyc.index') }}">{{ $kyc === 'rejected' ? 'ส่งเอกสารใหม่' : 'ยืนยันตัวตน' }}</a>
            </div>
        @endif

        @if($showLine)
            <div data-tour="member.dashboard.line" class="nvm-card nvm-ready__card nvm-ready__card--line">
                <span class="nvm-ready__ic"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg></span>
                <div class="nvm-ready__txt">
                    <b>เชื่อมต่อ LINE</b>
                    <p>เข้าสู่ระบบด้วย LINE ได้เลย อีเมลกับรหัสผ่านเดิมยังใช้ได้</p>
                </div>
                <a class="nvm-btn nvm-btn--line-app" href="{{ route('line.link', ['back' => $here]) }}">เชื่อมต่อ LINE</a>
            </div>
        @endif

        @if($showUpgrade)
            <div data-tour="member.dashboard.upgrade" class="nvm-card nvm-ready__card" x-show="upgrade" x-transition.opacity data-upgrade-card>
                <span class="nvm-ready__ic"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg></span>
                <div class="nvm-ready__txt">
                    <b>อัปเกรดเป็นนักธุรกิจ</b>
                    <p>เข้าผังผู้บริหาร ผังผู้บริโภคเดิมยังอยู่ครบ</p>
                    @error('referral_code')<span class="nvm-err" role="alert">{{ $message }}</span>@enderror
                </div>
                <a class="nvm-btn nvm-btn--gold" href="{{ route('user.mlm.management') }}" role="button" aria-haspopup="dialog"
                   @click.prevent="open = true; $nextTick(() => $refs.go.focus())">อัปเกรดเลย</a>
            </div>
        @endif
    </section>

    @if($showUpgrade)
        <div class="nvm-modal" :class="{ 'is-open': open }" x-show="open" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-upg-h" @click.self="if (! busy) open = false">
            <form class="nvm-card nvm-modal__box" method="POST" action="{{ route('user.mlm.management.upgrade') }}"
                  @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                @csrf
                <input type="hidden" name="back" value="{{ $here }}">
                <span class="nvm-ready__ic nvm-ready__crown"><svg class="nvm-ico"><use href="#nvm-i-crown"/></svg></span>
                <h2 id="nvm-upg-h">อัปเกรดเป็นนักธุรกิจ?</h2>
                <ul class="nvm-ready__list">
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>เข้าผังผู้บริหาร มีสิทธิ์รับค่าบริหารสายงานเมื่อคำสั่งซื้อในทีมส่งสำเร็จ</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ผังผู้บริโภค ทีม และยอดเดิมอยู่ครบ</li>
                    <li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ไม่มีค่าใช้จ่าย ระบบต่อสายใต้นักธุรกิจที่แนะนำคุณให้เอง</li>
                </ul>
                <p class="nvm-ready__note">อัปเกรดแล้วเปลี่ยนกลับเองไม่ได้ ต้องแจ้งทีมงาน</p>
                <div class="nvm-filter__btns nvm-ready__acts">
                    <button type="button" class="nvm-btn nvm-btn--line" :disabled="busy" @click="open = false">ไว้ก่อน</button>
                    <button type="submit" class="nvm-btn nvm-btn--gold" x-ref="go" :disabled="busy"><span x-text="busy ? 'กำลังอัปเกรด…' : 'ยืนยันอัปเกรด'">ยืนยันอัปเกรด</span></button>
                </div>
                <a class="nvm-link nvm-ready__code" href="{{ route('user.mlm.management') }}">มีรหัสนักธุรกิจที่แนะนำคุณ ใส่รหัสเอง</a>
            </form>
        </div>
    @endif
</div>
@endif
