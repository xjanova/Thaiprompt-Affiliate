{{--
    รายการใบประกาศของฉัน (หน้าใบประกาศ + หน้าคอร์สของฉัน)
    ตัวแปร: certificates (ClassroomPresenter::certificates)
--}}
@php
    $clDate = function (?string $iso): string {
        if (! $iso) {
            return '-';
        }
        $d = \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->locale('th');

        return $d->translatedFormat('j F').' '.($d->year + 543);
    };
@endphp
@if(empty($certificates))
    <div class="nvm-empty" data-tour="learn.certificates.empty">
        <img src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="86" height="86" loading="lazy">
        <b>ยังไม่มีใบประกาศ</b>
        เรียนหลักสูตรให้จบ (และสอบผ่านถ้ามีสอบท้ายคอร์ส) แล้วรับใบประกาศพร้อมรหัสตรวจสอบ
    </div>
@else
    <ul class="nvm-cv-lessons">
        @foreach($certificates as $cert)
            <li class="nvm-cv-lesson nvm-cv-lesson--cert" data-tour="learn.certificates.item">
                <a href="{{ route('user.classroom.certificate', $cert['code']) }}" class="nvm-cv-cert" tabindex="-1" aria-hidden="true">
                    <img src="{{ $cert['thumb_url'] }}" alt="" width="240" height="170" loading="lazy">
                    <img src="{{ $cert['trophy_url'] }}" alt="" width="64" height="64" loading="lazy">
                </a>
                <div class="nvm-cv-lesson__t">
                    <small>ออกเมื่อ {{ $clDate($cert['issued_at']) }} · รหัส <span class="nvm-num">{{ $cert['code'] }}</span></small>
                    <b>{{ $cert['course_title'] }}</b>
                    <div class="nvm-cv-row">
                        <a href="{{ route('user.classroom.certificate', $cert['code']) }}" class="nvm-btn nvm-btn--gold nvm-btn--sm"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>เปิด / พิมพ์</a>
                        @if($cert['verify_url'])
                            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" x-data x-on:click="window.nvmCopy(@js($cert['verify_url']), 'คัดลอกลิงก์ตรวจสอบแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกลิงก์ตรวจสอบ</button>
                        @endif
                    </div>
                </div>
                <span class="nvm-cv-check is-ok" aria-label="ใบประกาศที่ออกแล้ว"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg></span>
            </li>
        @endforeach
    </ul>
@endif
