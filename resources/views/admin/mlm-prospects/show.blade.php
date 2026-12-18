{{--
    รายละเอียดผู้มุ่งหวัง — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: MlmProspectController::show ส่ง $prospect (โหลด sponsorUser, sponsorMember.user, registeredUser)
    🐛 แก้ (2026-12-18): หน้าเดิมอ่านคอลัมน์ที่ไม่มีจริง → รูป ข้อมูลการสมัคร ขั้นตอน และวันหมดอายุไม่เคยขึ้น
       line_profile_picture → line_picture_url · signup_data → conversation_data · current_step → conversation_step
       expires_at → locked_until (ล็อกผู้แนะนำถึง) · ชื่อผู้แนะนำที่เป็นสมาชิก MLM อ่านจากบัญชีผู้ใช้ (สมาชิกไม่มีคอลัมน์ชื่อ)
       เอา <style> ที่ทับคลาส Tailwind ทั้งหน้าออก · อักษรย่อชื่อใช้ mb_substr (substr ตัดภาษาไทยเพี้ยน)
--}}
@extends('layouts.admin-v4')

@section('title', 'ผู้มุ่งหวัง · '.($prospect->line_display_name ?: '#'.$prospect->id))

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $thDate = fn ($d, string $fmt = 'j M Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $initial = fn (?string $name) => mb_strtoupper(mb_substr(trim((string) $name) ?: '?', 0, 1));

    [$stTh, $stTone, $stIcon, $stDesc] = match ($prospect->status) {
        'pending' => ['รอดำเนินการ', 'warn', 'fa-hourglass-half', $prospect->clicked_at ? 'กดลิงก์แล้ว ยังไม่เริ่มกรอกข้อมูล' : 'สร้างลิงก์เชิญแล้ว รอคนกดลิงก์'],
        'in_progress' => ['กำลังสมัคร', 'pv', 'fa-person-walking-arrow-right', 'อยู่ระหว่างกรอกข้อมูลสมัครผ่าน LINE'],
        'completed' => ['สมัครสำเร็จ', 'ok', 'fa-circle-check', 'สมัครสมาชิกเรียบร้อยแล้ว'],
        'expired' => ['หมดอายุ', 'bad', 'fa-clock', 'เลยเวลาล็อกผู้แนะนำแล้ว'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban', 'รายการนี้ถูกยกเลิก'],
        default => [(string) $prospect->status, 'off', 'fa-circle', ''],
    };

    $lockActive = $prospect->is_locked && $prospect->locked_until && $prospect->locked_until->isFuture();
    $progress = max(0, min(100, (int) $prospect->conversation_progress_percent));
    $data = is_array($prospect->conversation_data) ? $prospect->conversation_data : [];
    $sponsorMemberUser = $prospect->sponsorMember?->user;

    // ค่าที่เก็บระหว่างสมัคร → ข้อความอ่านง่าย (array แสดงเป็น JSON แยกบล็อก)
    $plain = fn ($v) => match (true) {
        is_bool($v) => $v ? 'ใช่' : 'ไม่ใช่',
        $v === null || $v === '' => '-',
        default => (string) $v,
    };
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ผู้มุ่งหวัง · รายละเอียด</div>
            <h1 class="mld-title">รายละเอียดผู้มุ่งหวัง</h1>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm-prospects.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    {{-- ===== โปรไฟล์ ===== --}}
    <section class="tp-card mld-profile" aria-label="ข้อมูลผู้มุ่งหวัง">
        @if($prospect->line_picture_url)
            <img src="{{ $prospect->line_picture_url }}" alt="" class="mld-av mld-av--lg mld-av--img" referrerpolicy="no-referrer">
        @else
            <span class="mld-av mld-av--lg mld-av--pv" aria-hidden="true"><i class="fab fa-line"></i></span>
        @endif
        <div class="mld-profile__txt">
            <h2 class="mld-profile__name">{{ $prospect->line_display_name ?: 'ยังไม่มีชื่อ LINE' }}</h2>
            <div class="mld-profile__meta">สร้างเมื่อ {{ $thDate($prospect->created_at) }}@if($stDesc) · {{ $stDesc }}@endif</div>
            <div class="mld-chips">
                <span class="mld-tag mld-tag--{{ $stTone }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span>
                @if($lockActive)
                    <span class="mld-tag mld-tag--mg"><i class="fas fa-lock"></i> ล็อกผู้แนะนำถึง {{ $thDate($prospect->locked_until, 'j M H:i') }}</span>
                @endif
                @if($prospect->conversation_expired)
                    <span class="mld-tag mld-tag--bad"><i class="fas fa-comment-slash"></i> บทสนทนาหมดเวลา</span>
                @endif
            </div>
        </div>
        <div class="mld-profile__code">
            <small>รหัสรายการ</small>
            <b>#{{ $prospect->id }}</b>
        </div>
    </section>

    <div class="mld-kpis">
        <div class="tp-card mld-kpi mld-tc-info">
            <span class="mld-kpi__ic"><i class="fas fa-arrow-pointer"></i></span>
            <div><div class="mld-kpi__lbl">เปิดลิงก์</div><div class="mld-kpi__val">{{ number_format((int) $prospect->visit_count) }}</div><div class="mld-kpi__sub">ครั้ง</div></div>
        </div>
        <div class="tp-card mld-kpi mld-tree-pv">
            <span class="mld-kpi__ic"><i class="fas fa-list-ol"></i></span>
            <div>
                <div class="mld-kpi__lbl">ความคืบหน้าการสมัคร</div>
                <div class="mld-kpi__val">{{ $progress }}%</div>
                <div class="mld-kpi__sub">{{ (int) $prospect->conversation_completed_steps }} / {{ (int) $prospect->conversation_total_steps }} ขั้นตอน</div>
            </div>
        </div>
        <div class="tp-card mld-kpi mld-tree-mg">
            <span class="mld-kpi__ic"><i class="fas fa-comments"></i></span>
            <div><div class="mld-kpi__lbl">ข้อความในบทสนทนา</div><div class="mld-kpi__val">{{ number_format((int) $prospect->conversation_message_count) }}</div><div class="mld-kpi__sub">ถามซ้ำ {{ number_format((int) $prospect->conversation_retry_count) }} ครั้ง</div></div>
        </div>
    </div>

    <div class="mld-gp">
        <div class="mld-col">
            {{-- ===== ข้อมูล LINE ===== --}}
            <section class="tp-card mld-card" aria-labelledby="pp-line-h">
                <div class="mld-h"><span id="pp-line-h"><i class="fab fa-line"></i> ข้อมูล LINE และลิงก์เชิญ</span></div>
                <ul class="mld-rows mld-rows--kv">
                    <li><span>ชื่อ LINE</span><span>{{ $prospect->line_display_name ?: '-' }}</span></li>
                    <li><span>LINE User ID</span><span>@if($prospect->line_user_id)<span class="mld-code">{{ $prospect->line_user_id }}</span>@else - @endif</span></li>
                    <li><span>Token ลิงก์เชิญ</span><span><span class="mld-code">{{ $prospect->referral_token }}</span></span></li>
                    @if($prospect->invitation_url)
                        <li><span>ลิงก์เชิญ</span><span><span class="mld-code">{{ $prospect->invitation_url }}</span></span></li>
                    @endif
                </ul>
            </section>

            {{-- ===== ขั้นตอนการสมัคร ===== --}}
            <section class="tp-card mld-card mld-card--pv" aria-labelledby="pp-step-h">
                <div class="mld-h"><span id="pp-step-h"><i class="fas fa-route"></i> ขั้นตอนการสมัคร</span></div>
                <div class="mld-bar {{ $progress >= 100 ? '' : ($progress >= 50 ? 'is-warn' : 'is-bad') }}" role="progressbar"
                     aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="ความคืบหน้าการสมัคร">
                    <span style="--p: {{ $progress }}%"></span>{{-- ความกว้างส่งผ่านตัวแปร CSS (แบบเดียวกับหน้ารายละเอียดสมาชิก) --}}
                </div>
                <ul class="mld-rows mld-rows--kv mld-gap-t">
                    <li><span>ขั้นตอนปัจจุบัน</span><span>@if($prospect->conversation_step)<span class="mld-code">{{ $prospect->conversation_step }}</span>@else ยังไม่เริ่ม @endif</span></li>
                    <li><span>เริ่มคุย</span><span>{{ $thDate($prospect->conversation_started_at) }}</span></li>
                    <li><span>คุยล่าสุด</span><span>{{ $thDate($prospect->conversation_updated_at) }}</span></li>
                    @if($prospect->conversation_timeout_at)
                        <li><span>หมดเวลาบทสนทนา</span><span>{{ $thDate($prospect->conversation_timeout_at) }}</span></li>
                    @endif
                </ul>
            </section>

            {{-- ===== ข้อมูลที่เก็บระหว่างสมัคร ===== --}}
            <section class="tp-card mld-card" aria-labelledby="pp-data-h">
                <div class="mld-h"><span id="pp-data-h"><i class="fas fa-clipboard-list"></i> ข้อมูลที่เก็บระหว่างสมัคร</span><small>{{ count($data) }} รายการ</small></div>
                @if(empty($data))
                    <p class="mld-empty">ยังไม่มีข้อมูลที่เก็บ</p>
                @else
                    <ul class="mld-rows mld-rows--kv">
                        @foreach($data as $field => $value)
                            @if(is_array($value) || is_object($value))
                                <li class="is-stack">
                                    <span>{{ ucfirst(str_replace('_', ' ', (string) $field)) }}</span>
                                    <pre class="mld-pre">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                                </li>
                            @else
                                <li><span>{{ ucfirst(str_replace('_', ' ', (string) $field)) }}</span><span>{{ $plain($value) }}</span></li>
                            @endif
                        @endforeach
                    </ul>
                @endif
            </section>

            @if($prospect->notes)
                <section class="tp-card mld-card" aria-labelledby="pp-note-h">
                    <div class="mld-h"><span id="pp-note-h"><i class="fas fa-note-sticky"></i> หมายเหตุ</span></div>
                    <p class="mld-muted">{{ $prospect->notes }}</p>
                </section>
            @endif
        </div>

        <div class="mld-col">
            {{-- ===== ผู้แนะนำ ===== --}}
            <section class="tp-card mld-card mld-card--mg" aria-labelledby="pp-sp-h">
                <div class="mld-h"><span id="pp-sp-h"><i class="fas fa-user-tie"></i> ผู้แนะนำ</span></div>
                @if($prospect->sponsorUser || $prospect->sponsorMember)
                    @php $spName = $prospect->sponsorUser?->name ?? $sponsorMemberUser?->name ?? 'สมาชิก #'.$prospect->sponsorMember?->id; @endphp
                    <div class="mld-person">
                        <span class="mld-av mld-av--mg" aria-hidden="true">{{ $initial($spName) }}</span>
                        <div class="mld-person__txt">
                            <b>{{ $spName }}</b>
                            <small>{{ $prospect->sponsorUser?->email ?? $sponsorMemberUser?->email ?? '-' }}</small>
                        </div>
                    </div>
                    <ul class="mld-rows mld-gap-t">
                        @if($prospect->sponsorMember)
                            <li>
                                <span>รหัสสมาชิก</span>
                                <a class="mld-link" href="{{ route('admin.mlm.members.show', $prospect->sponsorMember) }}">{{ $prospect->sponsorMember->member_code ?: 'สมาชิก #'.$prospect->sponsorMember->id }} <i class="fas fa-arrow-right"></i></a>
                            </li>
                        @endif
                        @if($prospect->sponsorUser)
                            <li>
                                <span>บัญชีผู้ใช้</span>
                                <a class="mld-link" href="{{ route('admin.users.show', $prospect->sponsorUser->id) }}">ดูโปรไฟล์ <i class="fas fa-arrow-right"></i></a>
                            </li>
                        @endif
                    </ul>
                @else
                    <p class="mld-empty">ไม่มีผู้แนะนำ</p>
                @endif
            </section>

            {{-- ===== สมัครแล้วเป็น ===== --}}
            <section class="tp-card mld-card mld-card--pv" aria-labelledby="pp-reg-h">
                <div class="mld-h"><span id="pp-reg-h"><i class="fas fa-user-check"></i> บัญชีที่สมัคร</span></div>
                @if($prospect->registeredUser)
                    <div class="mld-person">
                        <span class="mld-av mld-av--pv" aria-hidden="true">{{ $initial($prospect->registeredUser->name) }}</span>
                        <div class="mld-person__txt">
                            <b>{{ $prospect->registeredUser->name }}</b>
                            <small>{{ $prospect->registeredUser->email ?? '-' }}</small>
                        </div>
                    </div>
                    <ul class="mld-rows mld-gap-t">
                        <li><span>สมัครเมื่อ</span><span class="amt">{{ $thDate($prospect->registered_at) }}</span></li>
                        <li><span>บัญชีผู้ใช้</span><a class="mld-link" href="{{ route('admin.users.show', $prospect->registeredUser->id) }}">ดูโปรไฟล์ <i class="fas fa-arrow-right"></i></a></li>
                    </ul>
                @else
                    <p class="mld-empty">ยังไม่ได้สมัคร</p>
                @endif
            </section>

            {{-- ===== เวลา ===== --}}
            <section class="tp-card mld-card" aria-labelledby="pp-time-h">
                <div class="mld-h"><span id="pp-time-h"><i class="fas fa-clock"></i> เวลา</span></div>
                <ul class="mld-rows mld-rows--kv">
                    <li><span>สร้างรายการ</span><span>{{ $thDate($prospect->created_at) }}</span></li>
                    <li><span>กดลิงก์ครั้งแรก</span><span>{{ $thDate($prospect->clicked_at) }}</span></li>
                    <li><span>เข้าชมล่าสุด</span><span>{{ $thDate($prospect->last_visited_at) }}</span></li>
                    @if($prospect->locked_until)
                        <li>
                            <span>ล็อกผู้แนะนำถึง</span>
                            <span>{{ $thDate($prospect->locked_until) }}<small class="mld-block {{ $lockActive ? '' : 'mld-ink2' }}">{{ $lockActive ? 'ยังล็อกอยู่' : 'พ้นเวลาล็อกแล้ว' }}</small></span>
                        </li>
                    @endif
                    <li><span>อัปเดตล่าสุด</span><span>{{ $thDate($prospect->updated_at) }}</span></li>
                </ul>
            </section>
        </div>
    </div>
</div>
@endsection
