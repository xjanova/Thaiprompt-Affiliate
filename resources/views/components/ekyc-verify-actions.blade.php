{{--
 | 🪪 ปุ่ม "ยืนยันตัวตน" 2 ทาง (ธีมโนวา) — 2026-12-22
 | วางในกล่อง .nvm-alert ได้เลย (ปุ่มเรียงต่อกันและตัดบรรทัดเองบนจอเล็ก)
 |   - ในแอป (Android): AI ตรวจ ส่วนใหญ่รู้ผลทันที
 |   - บนเว็บ: ส่งรูปบัตร + รูปคู่บัตร แล้วรอทีมงานตรวจ (ใช้ได้ทุกเครื่อง รวม iPhone)
 | แอดมินปิด AI eKYC (หน้า KYC) → เหลือปุ่มเดียว ส่งรูปบนเว็บให้ทีมงานตรวจ
 | เปิดจาก iPhone/iPad → เหลือปุ่มเว็บอย่างเดียว เพราะแอปมีเฉพาะ Android
 | รอทีมงานตรวจอยู่แล้ว → เหลือปุ่มดูสถานะ
 | @example <x-ekyc-verify-actions />
 --}}
@props(['user' => null])
@php
    $gate = \App\Services\Ekyc\EkycGate::class;
    $owner = $user ?? auth()->user();
    $waiting = (bool) $owner?->isKycPending();
    $webOnly = ! $gate::aiEnabled() || $gate::isIosBrowser(request()->userAgent());
@endphp
@if($waiting)
    <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="{{ $gate::webVerifyUrl() }}"><svg class="nvm-ico"><use href="#nvm-i-clock"/></svg>ดูสถานะการยืนยันตัวตน</a>
@else
    @unless($webOnly)
        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ $gate::downloadUrl() }}"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>ยืนยันในแอป (Android)</a>
    @endunless
    <a class="nvm-btn {{ $webOnly ? 'nvm-btn--gold' : 'nvm-btn--line' }} nvm-btn--sm" href="{{ $gate::webVerifyUrl() }}"><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>ยืนยันบนเว็บ</a>
@endif
