{{--
    ติดตามสถานะการสมัครไรเดอร์ (user.rider.status) — ธีมโนวาเต็ม
    Controller: User\RiderController@status (อนุมัติแล้ว → แดชบอร์ด)
    ตัวแปร: rider, riderData, documents [{type,label,uploaded,required,url}], missingDocuments, missingDocumentLabels,
            canReapply, needsKyc, needsPdpa, kycVerified, kycPending, mustStudy (ติดด่านสอบ), pageTitle
--}}
@extends('layouts.rider-nova')

@section('title', $pageTitle ?? 'ติดตามสถานะการสมัคร')

@php
    $ui = \App\Support\RiderWebUi::class;
    $docsComplete = count($missingDocuments) === 0;
    // ทีมงานเริ่มตรวจได้เมื่อผู้สมัครทำส่วนของตัวเองครบ: เอกสาร + ยืนยันตัวตน + ยินยอม PDPA
    $readyForReview = $docsComplete && ! $needsKyc && ! $needsPdpa;
    $pendingDesc = match (true) {
        ! $docsComplete => 'อัปโหลดเอกสารให้ครบ ทีมงานจึงจะเริ่มตรวจใบสมัครได้',
        $autoApproves && $needsKyc => 'เหลือยืนยันตัวตน ผ่านแล้วระบบอนุมัติให้อัตโนมัติ ไม่ต้องอัปโหลดเอกสารเพิ่ม',
        $autoApproves && ! $needsPdpa => 'เงื่อนไขครบแล้ว ระบบจะอนุมัติให้อัตโนมัติภายในไม่กี่นาที',
        $needsPdpa => 'ใบสมัครนี้ยังไม่มีความยินยอม PDPA กดส่งใบสมัครอีกครั้ง ทีมงานจึงจะอนุมัติได้',
        $needsKyc && $kycPending => 'ทีมงานกำลังตรวจการยืนยันตัวตนของคุณ เมื่อผ่านแล้วจึงจะอนุมัติใบสมัครได้',
        $needsKyc => 'เหลือยืนยันตัวตน ทีมงานจึงจะอนุมัติใบสมัครได้',
        default => 'ทีมงานกำลังตรวจสอบใบสมัครและเอกสารของคุณ จะแจ้งผลผ่านการแจ้งเตือนโดยเร็ว',
    };

    // สถานะ → ไอคอน / โทนสี (pill + badge) / ข้อความ
    $statusMap = [
        'pending' => ['icon' => 'clock', 'pill' => 'warn', 'badge' => '', 'label' => 'รอตรวจสอบ',
            'desc' => $pendingDesc],
        'rejected' => ['icon' => 'x', 'pill' => 'bad', 'badge' => 'is-bad', 'label' => 'ไม่ผ่านการอนุมัติ',
            'desc' => $rider->rejection_reason ?: 'กรุณาแก้ไขข้อมูลแล้วส่งใบสมัครใหม่ หรือติดต่อทีมงานเพื่อสอบถาม'],
        'suspended' => ['icon' => 'lock', 'pill' => 'bad', 'badge' => 'is-bad', 'label' => 'ถูกระงับ',
            'desc' => $rider->suspension_reason ?: 'บัญชีไรเดอร์ถูกระงับชั่วคราว กรุณาติดต่อทีมงาน'],
        'inactive' => ['icon' => 'moon', 'pill' => 'glass', 'badge' => 'is-mute', 'label' => 'ไม่ได้ใช้งาน',
            'desc' => 'บัญชีไรเดอร์ปิดอยู่ ส่งใบสมัครใหม่เพื่อกลับมารับงาน'],
        'approved' => ['icon' => 'check', 'pill' => 'ok', 'badge' => 'is-ok', 'label' => 'อนุมัติแล้ว',
            'desc' => 'ยินดีด้วย! คุณพร้อมเริ่มรับงานแล้ว'],
    ];
    $cur = $statusMap[$rider->status] ?? $statusMap['pending'];

    // ขั้นตอนการสมัคร
    $steps = [
        ['label' => 'ส่งใบสมัคร', 'state' => 'done', 'sub' => $ui::date($rider->created_at, false)],
        ['label' => 'อัปโหลดเอกสาร', 'state' => $docsComplete ? 'done' : 'current', 'sub' => $docsComplete ? ($autoApproves ? 'ไม่ต้องใช้' : 'ครบแล้ว') : 'ยังขาด '.count($missingDocuments).' รายการ'],
        ['label' => 'ยืนยันตัวตน', 'state' => match (true) {
            $kycVerified => 'done',
            $needsKyc && $docsComplete => 'current',
            default => 'todo',
        }, 'sub' => $kycVerified ? 'ผ่านแล้ว' : ($kycPending ? 'รอทีมงานตรวจ' : 'ยังไม่ยืนยัน')],
        ['label' => $autoApproves ? 'ระบบอนุมัติอัตโนมัติ' : 'ทีมงานตรวจสอบ', 'state' => match ($rider->status) {
            'approved' => 'done',
            'rejected', 'suspended', 'inactive' => 'stopped',
            default => $readyForReview ? 'current' : 'todo',
        }, 'sub' => $cur['label']],
        ['label' => 'เริ่มรับงาน', 'state' => $rider->status === 'approved' ? 'done' : 'todo', 'sub' => null],
    ];
    // 🎓 ไรเดอร์ใหม่ต้องสอบผ่านคอร์สไรเดอร์ก่อนรับงาน (ทำได้เลย ไม่ต้องรอทีมงาน)
    if ($mustStudy) {
        array_splice($steps, 4, 0, [['label' => 'เรียนและสอบ', 'state' => 'current', 'sub' => 'เริ่มได้เลย']]);
    }
@endphp

@section('content')
<div class="nvm-stack">
    {{-- ── ฮีโร่: สถานะปัจจุบัน ──────────────────────────────── --}}
    <section class="nvm-ph" aria-labelledby="nvm-rd-st-h">
        <div class="nvm-ph__in">
            <div class="nvm-ph__txt">
                <div class="nvm-eyebrow nvm-latin">Rider application</div>
                <h1 id="nvm-rd-st-h">สถานะใบสมัครไรเดอร์</h1>
                <p class="nvm-ph__lead">ติดตามขั้นตอนการตรวจใบสมัครและเอกสารของคุณ</p>
                <div class="nvm-pills" data-tour="signup.rider-status.pill">
                    <span class="nvm-pill nvm-pill--{{ $cur['pill'] }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $cur['icon'] }}"/></svg>{{ $cur['label'] }}</span>
                </div>
            </div>
            <img class="nvm-ph__art" src="{{ asset('images/nova/svc/rider.webp') }}" alt="" width="200" height="200">
        </div>
    </section>

    <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-cur-h" data-tour="signup.rider-status.current">
        <div class="nvm-rd-head">
            <span class="nvm-rd-badge {{ $cur['badge'] }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $cur['icon'] }}"/></svg></span>
            <div>
                <h2 id="nvm-rd-cur-h">{{ $cur['label'] }}</h2>
                <p>{{ $cur['desc'] }}</p>
            </div>
        </div>
        <div class="nvm-rd-acts nvm-gap-t" data-tour="signup.rider-status.actions">
            @if($canReapply)
                <a href="{{ route('user.rider.register') }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>แก้ไขและส่งใบสมัครใหม่</a>
            @elseif(!$docsComplete)
                <a href="{{ route('user.rider.documents') }}" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-up"/></svg>อัปโหลดเอกสารที่ขาด</a>
            @elseif($rider->status === 'pending')
                <a href="{{ route('user.rider.register') }}" class="nvm-btn nvm-btn--line"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>แก้ไขใบสมัคร</a>
            @endif
            @if($rider->status === 'suspended')
                <a href="{{ route('user.rider.dashboard') }}" class="nvm-btn nvm-btn--line"><svg class="nvm-ico"><use href="#nvm-i-home"/></svg>ไปแดชบอร์ด</a>
            @endif
        </div>
    </section>

    {{-- ── ไรเดอร์ใหม่ที่ต้องสอบ: รวมทุกอย่างที่เหลือไว้การ์ดเดียว (แทนกล่องยืนยันตัวตน/PDPA ด้านล่าง) ── --}}
    @if($mustStudy)
        <x-classroom.start-checklist role="rider" :user="$rider->user"
            :steps="[
                ['label' => 'ส่งเอกสารให้ครบ', 'sub' => $docsComplete ? ($autoApproves ? 'ไม่ต้องใช้' : 'ครบแล้ว') : 'ยังขาด '.$missingDocumentLabels, 'done' => $docsComplete, 'href' => route('user.rider.documents'), 'cta' => 'อัปโหลด'],
                ...($kycVerified || $needsKyc ? [['label' => 'ยืนยันตัวตน (KYC)', 'sub' => $kycVerified ? 'ผ่านแล้ว' : ($kycPending ? 'ทีมงานกำลังตรวจ' : 'ยังไม่ยืนยัน'), 'done' => $kycVerified, 'wait' => $kycPending, 'href' => route('user.kyc.index'), 'cta' => $kycPending ? 'ดูสถานะ' : 'ยืนยันตัวตน']] : []),
                ...($needsPdpa ? [['label' => 'ยินยอม PDPA', 'sub' => 'เปิดใบสมัคร ติ๊กยินยอม แล้วส่งอีกครั้ง ข้อมูลเดิมยังอยู่', 'done' => false, 'href' => route('user.rider.register'), 'cta' => 'เปิดใบสมัคร']] : []),
            ]"
            :finish="['label' => 'เริ่มรับงาน', 'sub' => 'เมื่อทีมงานอนุมัติใบสมัครแล้ว ระหว่างรอเรียนและสอบไว้ก่อนได้']" />
    @endif

    {{-- ── ยังอนุมัติไม่ได้เพราะผู้สมัครต้องทำเอง: ยืนยันตัวตน / ยินยอม PDPA ── --}}
    @if($needsKyc && ! $mustStudy)
        <section class="nvm-card nvm-alert" role="status" data-tour="signup.rider-status.kyc">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg></span>
            <div class="nvm-alert__txt">
                @if($kycPending)
                    <b>กำลังตรวจการยืนยันตัวตน</b>
                    <p>ทีมงานได้รับเอกสารแล้ว จะแจ้งผลผ่านการแจ้งเตือน</p>
                @else
                    <b>ยืนยันตัวตนก่อน ทีมงานจึงจะอนุมัติได้</b>
                    <p>{{ \App\Services\Ekyc\EkycGate::aiEnabled() ? 'ทำในแอป (มีเฉพาะ Android) หรือส่งรูปบัตรบนเว็บให้ทีมงานตรวจก็ได้' : 'ส่งรูปบัตรประชาชนกับเซลฟี่บนเว็บ แล้วรอทีมงานตรวจ' }}</p>
                @endif
            </div>
            <x-ekyc-verify-actions :user="$rider->user" />
        </section>
    @endif
    @if($needsPdpa && ! $mustStudy)
        <section class="nvm-card nvm-alert" role="status" data-tour="signup.rider-status.pdpa">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>ใบสมัครนี้ยังไม่มีความยินยอม PDPA</b>
                <p>เปิดใบสมัคร ติ๊กยินยอม แล้วกดส่งอีกครั้ง ข้อมูลและเอกสารเดิมยังอยู่</p>
            </div>
            <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.rider.register') }}"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>เปิดใบสมัคร</a>
        </section>
    @endif

    {{-- ── ขั้นตอนการสมัคร ──────────────────────────────────── --}}
    <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-steps-h" data-tour="signup.rider-status.steps">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Steps</small><h2 id="nvm-rd-steps-h">ขั้นตอนการสมัคร</h2></div></div>
        @include('user.rider.partials.steps', ['steps' => $steps, 'stepsLabel' => 'ขั้นตอนการสมัคร'])
    </section>

    <div class="nvm-split">
        {{-- ── เอกสาร ────────────────────────────────────────── --}}
        <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-docs-h" data-tour="signup.rider-status.docs">
            <div class="nvm-sec-h">
                <div><small class="nvm-latin">Documents</small><h2 id="nvm-rd-docs-h">เอกสาร</h2></div>
                <a href="{{ route('user.rider.documents') }}" data-tour="signup.rider-status.manage-docs">จัดการเอกสาร<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
            </div>
            @if(!$docsComplete)
                <div class="nvm-status is-warn">
                    <svg class="nvm-ico"><use href="#nvm-i-info"/></svg>
                    <span>ยังขาด: {{ $missingDocumentLabels }}</span>
                </div>
            @endif
            <ul class="nvm-txs">
                @foreach($documents as $doc)
                    <li class="nvm-tx">
                        <span class="nvm-tx__ic {{ $doc['uploaded'] ? 'is-in' : ($doc['required'] ? 'is-due' : '') }}"><svg class="nvm-ico"><use href="#nvm-i-{{ $ui::novaDocumentIcon($doc['type']) }}"/></svg></span>
                        <div class="nvm-tx__t"><b>{{ $doc['label'] }}</b><small>{{ $doc['required'] ? 'จำเป็น' : 'ไม่บังคับ' }}</small></div>
                        <div class="nvm-tx__r">
                            <span class="nvm-chip {{ $doc['uploaded'] ? 'nvm-chip--ok' : ($doc['required'] ? 'nvm-chip--warn' : '') }}">
                                {{ $doc['uploaded'] ? 'อัปโหลดแล้ว' : ($doc['required'] ? 'ยังไม่อัปโหลด' : 'ไม่บังคับ') }}
                            </span>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        <div class="nvm-stack">
            {{-- ── ข้อมูลการสมัคร ─────────────────────────────── --}}
            <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-app-h" data-tour="signup.rider-status.application">
                <div class="nvm-sec-h"><div><small class="nvm-latin">Application</small><h2 id="nvm-rd-app-h">ข้อมูลการสมัคร</h2></div></div>
                <dl class="nvm-kv">
                    <dt>ชื่อ-นามสกุล</dt><dd>{{ $rider->full_name ?: '—' }}</dd>
                    <dt>เบอร์โทร</dt><dd class="nvm-num">{{ $rider->phone ?: '—' }}</dd>
                    <dt>ยานพาหนะ</dt><dd>{{ $rider->vehicle_type_text.($rider->vehicle_plate ? ' · '.$rider->vehicle_plate : '') }}</dd>
                    <dt>วันที่สมัคร</dt><dd class="nvm-num">{{ $ui::date($rider->created_at) }}</dd>
                </dl>
            </section>

            {{-- ── ช่วยเหลือ ──────────────────────────────────── --}}
            <a class="nvm-card nvm-alert nvm-alert--info" href="{{ route('user.tickets.create') }}" data-tour="signup.rider-status.help">
                <img class="nvm-alert__img" src="{{ asset('images/nova/account/support.webp') }}" alt="" width="58" height="58" loading="lazy">
                <div class="nvm-alert__txt"><b>มีคำถามเรื่องการสมัคร?</b><p>ติดต่อทีมงานได้ทันที เราพร้อมช่วยให้คุณเริ่มรับงานได้เร็วที่สุด</p></div>
            </a>
        </div>
    </div>
</div>
@endsection
