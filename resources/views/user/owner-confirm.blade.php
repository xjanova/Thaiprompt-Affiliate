{{--
    ยืนยันตัวเจ้าของบัญชี (ธีมโนวาเต็ม) — ก่อนใช้ PIN ที่เพิ่งตั้ง ให้แอปเข้าบัญชี จับคู่แอปแอดมิน เพิ่มอีเมลแรก ตั้งรหัสผ่านแรก เปิด 2FA หรือเชื่อมต่อ เปลี่ยน ยกเลิก LINE ที่ใช้เข้าสู่ระบบ
    แสดงเฉพาะวิธีที่บัญชีนี้ใช้ได้ แต่ละวิธีเป็นฟอร์มแยก ไม่ต้องพึ่ง fetch

    @see app/Services/Security/OwnerConfirmationService.php
--}}
@extends('layouts.user-nova')

@section('title', 'ยืนยันตัวเจ้าของบัญชี')

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/user-misc.css') }}?v={{ filemtime(public_path('theme-nova/member/user-misc.css')) }}">@endpush

@php
    // วิธียืนยัน: [ไอคอน, ชื่อบนแท็บ]
    $tabs = [
        'pin' => ['lock', 'PIN'],
        'password' => ['user', 'รหัสผ่าน'],
        'email' => ['send', 'อีเมล'],
        'line' => ['line', 'LINE'],
    ];

    // [คำอธิบายใต้หัวข้อ, คำเตือน, ปุ่มยืนยัน]
    [$lead, $warning, $submit] = match ($purpose) {
        'wallet-pin' => [
            'ยืนยันตัวแล้ว PIN ที่เพิ่งตั้งจะโอนเงินและส่งของขวัญได้ทันที ไม่ต้องรอ 24 ชั่วโมง',
            'ถ้าคุณไม่ได้ตั้ง PIN กระเป๋าเงินเอง อย่ายืนยัน และติดต่อทีมงานทันที',
            'ยืนยัน',
        ],
        'app-login' => [
            'หลังยืนยัน แอปที่ขอเข้าสู่ระบบจะดูข้อมูลและทำรายการในบัญชีนี้ได้',
            'ถ้าคุณไม่ได้กำลังเข้าสู่ระบบในแอป อย่ายืนยัน',
            'ยืนยัน',
        ],
        'admin-pair' => [
            'ยืนยันแล้วจะได้ QR สำหรับให้แอปแอดมินเข้าบัญชีนี้',
            'ถ้าคุณไม่ได้กำลังจับคู่แอปแอดมิน อย่ายืนยัน',
            'ยืนยัน',
        ],
        'email-add' => [
            'อีเมลของบัญชีใช้ตั้งรหัสผ่านใหม่ได้ ยืนยันแล้วกลับไปใส่อีเมลที่หน้าโปรไฟล์',
            'ถ้าคุณไม่ได้ขอเพิ่มอีเมลเอง อย่ายืนยัน',
            'ยืนยัน',
        ],
        'password-set' => [
            'รหัสผ่านที่ตั้งใช้เข้าสู่ระบบบัญชีนี้ได้ ยืนยันแล้วกลับไปตั้งรหัสที่หน้าโปรไฟล์',
            'ถ้าคุณไม่ได้ขอตั้งรหัสผ่านเอง อย่ายืนยัน',
            'ยืนยัน',
        ],
        'two-factor' => [
            'เปิดแล้ว ทุกครั้งที่ถอนหรือโอนเงินต้องใช้รหัสจากแอปในมือถือเครื่องที่สแกน QR ยืนยันแล้วกลับไปสร้าง QR ได้เลย',
            'ถ้าคุณไม่ได้กำลังเปิด 2FA เอง อย่ายืนยัน',
            'ยืนยัน',
        ],
        'line-unlink' => [
            'หลังยืนยัน LINE ที่ผูกไว้จะเข้าสู่ระบบบัญชีนี้ไม่ได้อีก',
            'ถ้าคุณไม่ได้ขอยกเลิกเอง อย่ายืนยัน',
            'เลิกเชื่อมต่อ',
        ],
        default => [
            'LINE ที่เชื่อมต่อจะใช้เข้าสู่ระบบบัญชีนี้ได้ จึงต้องยืนยันว่าคุณเป็นเจ้าของบัญชีก่อน',
            'ถ้าคุณไม่ได้ขอเชื่อมต่อ LINE เอง อย่ายืนยัน',
            'ไปที่ LINE',
        ],
    };
@endphp

@section('content')

<div class="nvm-stack nvm-um-narrow">

<section class="nvm-ph" aria-labelledby="nvm-oc-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <a class="nvm-ph__back" href="{{ $backUrl }}"><svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg>ย้อนกลับ</a>
            <div class="nvm-eyebrow nvm-latin">Security</div>
            <h1 id="nvm-oc-h">ยืนยันตัวเจ้าของบัญชี</h1>
            <p class="nvm-ph__lead">{{ $label }}</p>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/account/shield.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<section data-tour="member.owner-confirm.read" class="nvm-card nvm-alert" role="status">
    <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
    <div class="nvm-alert__txt">
        <b>{{ $warning }}</b>
        <p>{{ $lead }}</p>
        @if($pinUsableAt && $purpose === 'wallet-pin')<p>ถ้าไม่ยืนยัน PIN นี้จะใช้ได้เองตั้งแต่ {{ $pinUsableAt }}</p>@endif
    </div>
</section>

<section data-tour="member.owner-confirm.method" class="nvm-card nvm-box" aria-labelledby="nvm-oc-how" x-data="{ method: @js($method), busy: false }" @pageshow.window="busy = false">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Verify</small><h2 id="nvm-oc-how">{{ count($methods) > 1 ? 'เลือกวิธียืนยัน' : 'วิธียืนยัน' }}</h2></div></div>

    @error('confirm')<p class="nvm-err" role="alert">{{ $message }}</p>@enderror

    @if($methods === [])
        <p class="nvm-help">
            บัญชีนี้ยังไม่มีวิธียืนยันตัว อีเมลหรือ LINE ที่เพิ่งเพิ่มใช้ยืนยันได้หลัง 24 ชั่วโมง
            @if($pinUsableAt)
                PIN ที่เพิ่งตั้งใช้ได้เองตั้งแต่ {{ $pinUsableAt }}
            @else
                หรือติดต่อทีมงาน
            @endif
        </p>
        <div class="nvm-filter__btns nvm-gap-t">
            <a class="nvm-btn nvm-btn--line" href="{{ $backUrl }}">ย้อนกลับ</a>
        </div>
    @else
        @if(count($methods) > 1)
            <div class="nvm-tabs" role="tablist" aria-label="วิธียืนยัน">
                @foreach($methods as $m)
                    <button type="button" role="tab" id="oc-tab-{{ $m }}" aria-controls="oc-panel-{{ $m }}" :class="{ 'is-on': method === '{{ $m }}' }" :aria-selected="method === '{{ $m }}'" @click="method = '{{ $m }}'"><svg class="nvm-ico"><use href="#nvm-i-{{ $tabs[$m][0] }}"/></svg>{{ $tabs[$m][1] }}</button>
                @endforeach
            </div>
        @endif

        @if(in_array('pin', $methods, true))
            <form method="POST" action="{{ route('account.confirm.submit', $purpose) }}" class="nvm-form nvm-gap-t" id="oc-panel-pin" x-show="method === 'pin'" @if($method !== 'pin') x-cloak @endif @submit="busy = true">
                @csrf
                <input type="hidden" name="method" value="pin">
                <div class="nvm-field">
                    <label class="nvm-label" for="oc-pin">PIN กระเป๋าเงิน <em>*</em></label>
                    <input id="oc-pin" type="password" name="pin" required maxlength="6" pattern="[0-9]{4,6}" inputmode="numeric" autocomplete="off" class="nvm-input nvm-pin" placeholder="••••••">
                    <span class="nvm-help">ใส่ผิด 5 ครั้ง กระเป๋าเงินจะถูกล็อก 30 นาที</span>
                </div>
                <div class="nvm-filter__btns">
                    <a class="nvm-btn nvm-btn--line" href="{{ $backUrl }}">ยกเลิก</a>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>{{ $submit }}</button>
                </div>
            </form>
        @endif

        @if(in_array('password', $methods, true))
            <form method="POST" action="{{ route('account.confirm.submit', $purpose) }}" class="nvm-form nvm-gap-t" id="oc-panel-password" x-show="method === 'password'" @if($method !== 'password') x-cloak @endif @submit="busy = true">
                @csrf
                <input type="hidden" name="method" value="password">
                <div class="nvm-field">
                    <label class="nvm-label" for="oc-password">รหัสผ่านของบัญชี <em>*</em></label>
                    {{-- new-password: ไม่ให้เบราว์เซอร์ของเครื่องที่ใช้ร่วมกันเติมรหัสที่จำไว้ให้เอง --}}
                    <input id="oc-password" type="password" name="password" required maxlength="255" autocomplete="new-password" class="nvm-input">
                    <span class="nvm-help">ไม่เคยตั้งรหัสผ่าน? ใช้รหัสทางอีเมลแทนได้</span>
                </div>
                <div class="nvm-filter__btns">
                    <a class="nvm-btn nvm-btn--line" href="{{ $backUrl }}">ยกเลิก</a>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>{{ $submit }}</button>
                </div>
            </form>
        @endif

        @if(in_array('email', $methods, true))
            <div class="nvm-form nvm-gap-t" id="oc-panel-email" x-show="method === 'email'" @if($method !== 'email') x-cloak @endif>
                <form method="POST" action="{{ route('account.confirm.code', $purpose) }}" @submit="busy = true">
                    @csrf
                    <p class="nvm-help">ส่งรหัส 6 หลักไปที่ {{ $emailMasked }}</p>
                    <button type="submit" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-gap-t" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>{{ session('confirm_code_sent') ? 'ส่งรหัสอีกครั้ง' : 'ส่งรหัส' }}</button>
                    @if(session('confirm_code_sent'))<p class="nvm-help nvm-pf-ok" role="status">{{ session('confirm_code_sent') }}</p>@endif
                </form>
                <form method="POST" action="{{ route('account.confirm.submit', $purpose) }}" class="nvm-form" @submit="busy = true">
                    @csrf
                    <input type="hidden" name="method" value="email">
                    <div class="nvm-field">
                        <label class="nvm-label" for="oc-code">รหัส 6 หลักจากอีเมล <em>*</em></label>
                        <input id="oc-code" type="text" name="email_code" required maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" class="nvm-input nvm-pin" placeholder="000000">
                    </div>
                    <div class="nvm-filter__btns">
                        <a class="nvm-btn nvm-btn--line" href="{{ $backUrl }}">ยกเลิก</a>
                        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>{{ $submit }}</button>
                    </div>
                </form>
            </div>
        @endif

        @if(in_array('line', $methods, true))
            <form method="POST" action="{{ route('account.confirm.line', $purpose) }}" class="nvm-form nvm-gap-t" id="oc-panel-line" x-show="method === 'line'" @if($method !== 'line') x-cloak @endif @submit="busy = true">
                @csrf
                <p class="nvm-help">ล็อกอิน LINE ที่ผูกกับบัญชีนี้อีกครั้ง ด้วยอีเมลและรหัสผ่าน LINE หรือสแกน QR ด้วยมือถือของคุณ</p>
                @if(! in_array('pin', $methods, true) && $purpose !== 'wallet-pin')<p class="nvm-help">ไม่รู้รหัสผ่าน LINE? ตั้ง PIN กระเป๋าเงินในแอป แล้วกลับมายืนยันด้วย PIN</p>@endif
                <div class="nvm-filter__btns">
                    <a class="nvm-btn nvm-btn--line" href="{{ $backUrl }}">ยกเลิก</a>
                    <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg>ล็อกอิน LINE</button>
                </div>
            </form>
        @endif
    @endif
</section>

</div>
@endsection
