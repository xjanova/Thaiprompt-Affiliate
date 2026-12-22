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
@extends('layouts.admin-royal')

@section('title', 'ผู้มุ่งหวัง')

@php
    $statusMeta = [
        'pending' => ['รอดำเนินการ', 'warning', 'fa-hourglass-half'],
        'in_progress' => ['กำลังสมัคร', 'info', 'fa-person-walking-arrow-right'],
        'completed' => ['สมัครสำเร็จ', 'success', 'fa-circle-check'],
        'expired' => ['หมดอายุ', 'danger', 'fa-clock'],
        'cancelled' => ['ยกเลิก', 'neutral', 'fa-ban'],
    ];
    $thDate = fn ($d, string $fmt = 'd/m/Y H:i') => $d ? \Illuminate\Support\Carbon::parse($d)->locale('th')->translatedFormat($fmt) : '-';
    $curStatus = (string) request('status', '');
    $curSearch = trim((string) request('search', ''));
    $curSponsor = (string) request('sponsor_id', '');
    $filtered = $curStatus !== '' || $curSearch !== '' || $curSponsor !== '';
@endphp

@section('content')
    <x-royal.page-header title="ผู้มุ่งหวัง" icon="fa-user-clock" sub="ลิงก์เชิญที่สมาชิกสร้าง และคนที่กดลิงก์แล้วสมัครผ่าน LINE — ระหว่างนี้ผู้แนะนำถูกล็อกไว้ให้ จนสมัครเสร็จหรือหมดเวลา">
        <form method="POST" action="{{ route('admin.mlm-prospects.expire-old') }}"
              data-confirm="ตั้งสถานะ “หมดอายุ” ให้ผู้มุ่งหวังที่เลยเวลาล็อกแล้วทั้งหมด?&#10;&#10;ผู้แนะนำของรายการเหล่านั้นจะถูกปลดล็อก" data-confirm-ok="ตั้งหมดอายุ">
            @csrf
            <button type="submit" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> หมดอายุรายการที่เลยเวลา</button>
        </form>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format((int) ($stats['total'] ?? 0)), 'icon' => 'fa-users'],
        ['label' => 'รอดำเนินการ', 'value' => number_format((int) ($stats['pending'] ?? 0)), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
        ['label' => 'กำลังสมัคร', 'value' => number_format((int) ($stats['in_progress'] ?? 0)), 'icon' => 'fa-person-walking-arrow-right', 'tone' => 'info'],
        ['label' => 'สมัครสำเร็จ', 'value' => number_format((int) ($stats['completed'] ?? 0)), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'หมดอายุ / ยกเลิก', 'value' => number_format((int) (($stats['expired'] ?? 0) + ($stats['cancelled'] ?? 0))), 'icon' => 'fa-clock'],
    ]" />

    {{-- ===== รายการ ===== --}}
    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.mlm-prospects.index')" search="search" placeholder="ชื่อ LINE · Token · LINE User ID">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($statusMeta as $key => [$label])
                    <option value="{{ $key }}" @selected($curStatus === $key)>{{ $label }}</option>
                @endforeach
            </select>
            @if($curSponsor !== '')
                <input type="hidden" name="sponsor_id" value="{{ $curSponsor }}">
            @endif
        </x-royal.toolbar>
        @if($curSponsor !== '')
            <p class="tr-hint m-0 px-4 py-2"><i class="fas fa-filter" aria-hidden="true"></i> กรองเฉพาะผู้แนะนำบัญชีผู้ใช้ #{{ $curSponsor }}</p>
        @endif
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>วันที่สร้าง</th><th>ผู้มุ่งหวัง (LINE)</th><th>Token</th><th>ผู้แนะนำ</th><th>สถานะ</th><th>สมัครแล้วเป็น</th><th class="act">ดู</th></tr>
                </thead>
                <tbody>
                    @forelse($prospects as $prospect)
                        @php
                            [$stTh, $stTone, $stIcon] = $statusMeta[$prospect->status] ?? [$prospect->status, 'off', 'fa-circle'];
                            $sponsorMemberUser = $prospect->sponsorMember?->user;
                        @endphp
                        <tr>
                            <td data-label="วันที่สร้าง" class="whitespace-nowrap">{{ $thDate($prospect->created_at) }}</td>
                            <td data-label="ผู้มุ่งหวัง">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($prospect->line_picture_url)
                                        <img src="{{ $prospect->line_picture_url }}" alt="" class="w-9 h-9 rounded-full object-cover shrink-0" loading="lazy" referrerpolicy="no-referrer">
                                    @else
                                        <span class="tr-page-ic shrink-0" style="width:36px;height:36px;font-size:16px;" aria-hidden="true"><i class="fab fa-line"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <b>{{ $prospect->line_display_name ?: 'ยังไม่มีชื่อ LINE' }}</b>
                                        <span class="sub">{{ $prospect->line_user_id ? \Illuminate\Support\Str::limit($prospect->line_user_id, 20) : 'ยังไม่ได้ผูก LINE' }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="Token"><span class="tr-code">{{ \Illuminate\Support\Str::limit((string) $prospect->referral_token, 12) }}</span></td>
                            <td data-label="ผู้แนะนำ">
                                @if($prospect->sponsorUser)
                                    {{ $prospect->sponsorUser->name }}
                                    <span class="sub">{{ $prospect->sponsorUser->email }}</span>
                                @elseif($prospect->sponsorMember)
                                    {{ $sponsorMemberUser?->name ?? 'สมาชิก #'.$prospect->sponsorMember->id }}
                                    <span class="sub">{{ $prospect->sponsorMember->member_code ?: 'สมาชิก #'.$prospect->sponsorMember->id }}</span>
                                @else
                                    <span class="text-tr-muted">ไม่มีผู้แนะนำ</span>
                                @endif
                            </td>
                            <td data-label="สถานะ"><x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" /></td>
                            <td data-label="สมัครแล้วเป็น">
                                @if($prospect->registeredUser)
                                    {{ $prospect->registeredUser->name }}
                                    <span class="sub">{{ $thDate($prospect->registered_at) }}</span>
                                @else
                                    <span class="text-tr-muted">ยังไม่สมัคร</span>
                                @endif
                            </td>
                            <td class="act">
                                <div class="flex justify-end">
                                    <a href="{{ route('admin.mlm-prospects.show', $prospect->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye"></i> ดู</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="full">
                                @if($filtered)
                                    <x-royal.empty icon="fa-user-clock" title="ไม่พบผู้มุ่งหวังตามตัวกรอง">
                                        <a class="tr-btn" href="{{ route('admin.mlm-prospects.index') }}"><i class="fas fa-xmark" aria-hidden="true"></i> ล้างตัวกรอง</a>
                                    </x-royal.empty>
                                @else
                                    <x-royal.empty icon="fa-user-clock" title="ยังไม่มีผู้มุ่งหวัง" text="จะขึ้นที่นี่เมื่อมีคนกดลิงก์เชิญของสมาชิก" />
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $prospects->links('components.royal.pagination') }}
</div>
@endsection
