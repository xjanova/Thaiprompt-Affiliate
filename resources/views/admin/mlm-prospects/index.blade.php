{{--
    ผู้มุ่งหวัง (คนที่กดลิงก์เชิญของสมาชิก) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: MlmProspectController::index ส่ง $prospects (กรอง ?status= ?search= ?sponsor_id=) · $stats นับทั้งตาราง
    สิ่งที่เปลี่ยน:
      - 🐛 เลือกสถานะ "ทั้งหมด" แล้วไม่เจออะไรเลย (controller ใช้ has() → กรอง status = ค่าว่าง) → ใช้ filled() แล้ว
      - เปลี่ยนหน้าแล้วตัวกรองหาย → paginate()->withQueryString()
      - ชื่อผู้แนะนำที่เป็นสมาชิก MLM เดิมอ่าน $member->name ซึ่งไม่มีจริง → ใช้ชื่อจากบัญชีผู้ใช้ + รหัสสมาชิก
      - เพิ่มสถานะ "ยกเลิก" (มีในฐานข้อมูลแต่หน้าเดิมไม่รู้จัก) · ปุ่มหมดอายุรายการเก่ากันกดซ้ำ
      - เอา <style> ที่ทับคลาส Tailwind ทั้งหน้าออก
--}}
@extends('layouts.admin-v4')

@section('title', 'ผู้มุ่งหวัง')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $statusMeta = [
        'pending' => ['รอดำเนินการ', 'warn', 'fa-hourglass-half'],
        'in_progress' => ['กำลังสมัคร', 'pv', 'fa-person-walking-arrow-right'],
        'completed' => ['สมัครสำเร็จ', 'ok', 'fa-circle-check'],
        'expired' => ['หมดอายุ', 'bad', 'fa-clock'],
        'cancelled' => ['ยกเลิก', 'off', 'fa-ban'],
    ];
    $thDate = fn ($d, string $fmt = 'j M y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $curStatus = (string) request('status', '');
    $curSearch = trim((string) request('search', ''));
    $curSponsor = (string) request('sponsor_id', '');
    $filtered = $curStatus !== '' || $curSearch !== '' || $curSponsor !== '';
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ผู้มุ่งหวัง</div>
            <h1 class="mld-title">ผู้มุ่งหวัง 🎯</h1>
            <p class="mld-sub">ลิงก์เชิญที่สมาชิกสร้าง และคนที่กดลิงก์แล้วสมัครผ่าน LINE — ระหว่างนี้ผู้แนะนำถูกล็อกไว้ให้ จนสมัครเสร็จหรือหมดเวลา</p>
        </div>
        <div class="mld-actions">
            <form method="POST" action="{{ route('admin.mlm-prospects.expire-old') }}"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  @submit="if (busy || !confirm('ตั้งสถานะ “หมดอายุ” ให้ผู้มุ่งหวังที่เลยเวลาล็อกแล้วทั้งหมด?\n\nผู้แนะนำของรายการเหล่านั้นจะถูกปลดล็อก')) { $event.preventDefault(); return; } busy = true">
                @csrf
                <button type="submit" class="tp-btn" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-clock-rotate-left'"></i> หมดอายุรายการที่เลยเวลา</button>
            </form>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['ทั้งหมด', $stats['total'] ?? 0, 'fa-users', 'mld-tc-info'],
            ['รอดำเนินการ', $stats['pending'] ?? 0, 'fa-hourglass-half', 'mld-tc-warn'],
            ['กำลังสมัคร', $stats['in_progress'] ?? 0, 'fa-person-walking-arrow-right', 'mld-tree-mg'],
            ['สมัครสำเร็จ', $stats['completed'] ?? 0, 'fa-circle-check', 'mld-tree-pv'],
            ['หมดอายุ / ยกเลิก', ($stats['expired'] ?? 0) + ($stats['cancelled'] ?? 0), 'fa-clock', 'mld-tc-warn'],
        ] as [$label, $val, $icon, $tone])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ number_format((int) $val) }}</div></div>
            </div>
        @endforeach
    </div>

    {{-- ===== ตัวกรอง ===== --}}
    <div class="tp-card mld-card">
        <form method="GET" action="{{ route('admin.mlm-prospects.index') }}" class="mld-form">
            <label class="mld-field">
                <span class="mld-label">ค้นหา</span>
                <input type="search" name="search" value="{{ $curSearch }}" class="mld-input" maxlength="100" placeholder="ชื่อ LINE · Token · LINE User ID">
            </label>
            <label class="mld-field">
                <span class="mld-label">สถานะ</span>
                <select name="status" class="mld-input">
                    <option value="">ทั้งหมด</option>
                    @foreach($statusMeta as $key => [$label])
                        <option value="{{ $key }}" @selected($curStatus === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            @if($curSponsor !== '')
                <input type="hidden" name="sponsor_id" value="{{ $curSponsor }}">
            @endif
            <div class="mld-actions">
                <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
                @if($filtered)
                    <a href="{{ route('admin.mlm-prospects.index') }}" class="tp-btn"><i class="fas fa-rotate-left"></i> ล้างตัวกรอง</a>
                @endif
            </div>
        </form>
        @if($curSponsor !== '')
            <p class="mld-muted mld-gap-t"><i class="fas fa-filter"></i> กรองเฉพาะผู้แนะนำบัญชีผู้ใช้ #{{ $curSponsor }}</p>
        @endif
    </div>

    {{-- ===== รายการ ===== --}}
    <div class="tp-card mld-card">
        <div class="mld-h"><span><i class="fas fa-list"></i> รายการผู้มุ่งหวัง</span><small>{{ $filtered ? 'ตรงตัวกรอง' : 'ทั้งหมด' }} {{ number_format($prospects->total()) }} รายการ</small></div>
        <div class="mld-scroll">
            <table class="mld-table">
                <thead>
                    <tr><th>วันที่สร้าง</th><th>ผู้มุ่งหวัง (LINE)</th><th>Token</th><th>ผู้แนะนำ</th><th>สถานะ</th><th>สมัครแล้วเป็น</th><th class="r">ดู</th></tr>
                </thead>
                <tbody>
                    @forelse($prospects as $prospect)
                        @php
                            [$stTh, $stTone, $stIcon] = $statusMeta[$prospect->status] ?? [$prospect->status, 'off', 'fa-circle'];
                            $sponsorMemberUser = $prospect->sponsorMember?->user;
                        @endphp
                        <tr>
                            <td class="mld-nowrap">{{ $thDate($prospect->created_at) }}</td>
                            <td>
                                <div class="mld-person mld-person--flat mld-maxw">
                                    @if($prospect->line_picture_url)
                                        <img src="{{ $prospect->line_picture_url }}" alt="" class="mld-av mld-av--img" loading="lazy" referrerpolicy="no-referrer">
                                    @else
                                        <span class="mld-av mld-av--pv" aria-hidden="true"><i class="fab fa-line"></i></span>
                                    @endif
                                    <div class="mld-person__txt">
                                        <b>{{ $prospect->line_display_name ?: 'ยังไม่มีชื่อ LINE' }}</b>
                                        <small>{{ $prospect->line_user_id ? \Illuminate\Support\Str::limit($prospect->line_user_id, 20) : 'ยังไม่ได้ผูก LINE' }}</small>
                                    </div>
                                </div>
                            </td>
                            <td><span class="mld-code">{{ \Illuminate\Support\Str::limit((string) $prospect->referral_token, 12) }}</span></td>
                            <td>
                                @if($prospect->sponsorUser)
                                    {{ $prospect->sponsorUser->name }}
                                    <small>{{ $prospect->sponsorUser->email }}</small>
                                @elseif($prospect->sponsorMember)
                                    {{ $sponsorMemberUser?->name ?? 'สมาชิก #'.$prospect->sponsorMember->id }}
                                    <small>{{ $prospect->sponsorMember->member_code ?: 'สมาชิก #'.$prospect->sponsorMember->id }}</small>
                                @else
                                    <span class="mld-ink2">ไม่มีผู้แนะนำ</span>
                                @endif
                            </td>
                            <td><span class="mld-tag mld-tag--{{ $stTone }}"><i class="fas {{ $stIcon }}"></i> {{ $stTh }}</span></td>
                            <td>
                                @if($prospect->registeredUser)
                                    {{ $prospect->registeredUser->name }}
                                    <small>{{ $thDate($prospect->registered_at) }}</small>
                                @else
                                    <span class="mld-ink2">ยังไม่สมัคร</span>
                                @endif
                            </td>
                            <td class="r">
                                <div class="mld-actions mld-actions--end">
                                    <a href="{{ route('admin.mlm-prospects.show', $prospect->id) }}" class="tp-btn tp-btn-sm"><i class="fas fa-eye"></i> ดู</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <p class="mld-empty">
                                    @if($filtered)
                                        ไม่พบผู้มุ่งหวังตามตัวกรอง — <a class="mld-link" href="{{ route('admin.mlm-prospects.index') }}">ล้างตัวกรอง</a>
                                    @else
                                        ยังไม่มีผู้มุ่งหวัง — จะขึ้นที่นี่เมื่อมีคนกดลิงก์เชิญของสมาชิก
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($prospects->hasPages())
            <div class="mld-gap-t">{{ $prospects->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
