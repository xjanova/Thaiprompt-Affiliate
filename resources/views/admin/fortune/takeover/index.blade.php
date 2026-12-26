@extends('layouts.admin-royal')

@section('title', 'เทคโอเวอร์ — ระบบดูดวง')

@section('content')
{{-- รายการเทคโอเวอร์ (แม่หมอ/แอดมินคุยเอง): ฟิลเตอร์ GET · เปิดคุย · แบน user (POST .../ban) --}}
@php
    $tpPlatforms = ['line' => ['LINE', 'fab fa-line'], 'facebook' => ['Facebook', 'fab fa-facebook-f'], 'telegram' => ['Telegram', 'fab fa-telegram']];
    // ป้ายจากระบบมีอีโมจินำหน้า — ตัดออกตอนแสดง
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $tpTab = fn (string $f) => request()->fullUrlWithQuery(['filter' => $f, 'page' => null]);
@endphp
<div x-data="{
        showBan: false,
        banForm: { id: null, name: '', platform: 'facebook', userId: '', duration: 'permanent' },
        openBan(id, name, platform, userId) {
            this.banForm = { id: id, name: name || '(ไม่ระบุชื่อ)', platform: platform, userId: userId, duration: 'permanent' };
            this.showBan = true;
        },
        closeBan() { this.showBan = false; }
     }">
<x-royal.page-header title="แม่หมอคุยเอง (เทคโอเวอร์)" icon="fa-headset" sub="หยุด AI แล้วให้แอดมินคุยเองได้ทั้ง LINE, Facebook และ Telegram">
    <a href="{{ route('admin.fortune.settings.index') }}#takeover" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่าเทคโอเวอร์</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @if(! $settings->isTakeoverEnabled())
        <x-royal.alert tone="warning" title="ระบบเทคโอเวอร์ถูกปิดอยู่">
            เปิดใช้งานที่ <a href="{{ route('admin.fortune.settings.index') }}#takeover" class="tr-link">ตั้งค่าระบบดูดวง → ระบบเทคโอเวอร์</a>
        </x-royal.alert>
    @endif

    <x-royal.stats :items="[
        ['label' => 'กำลังเทคโอเวอร์', 'value' => number_format($stats['total_taken_over']), 'unit' => 'ห้อง', 'icon' => 'fa-headset', 'tone' => $stats['total_taken_over'] ? 'warning' : null],
        ['label' => 'บทสนทนา Active (7 วัน)', 'value' => number_format($stats['total_active']), 'icon' => 'fa-comments'],
        ['label' => 'เทคโอเวอร์วันนี้', 'value' => number_format($stats['takeovers_today']), 'unit' => 'ครั้ง', 'icon' => 'fa-calendar-day'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="สถานะบทสนทนา" :items="[
            ['label' => 'กำลังสนทนา (7 วัน)', 'href' => $tpTab('active'), 'active' => $filter === 'active', 'count' => $stats['total_active'], 'icon' => 'fa-comments'],
            ['label' => 'ถูกเทคโอเวอร์', 'href' => $tpTab('taken_over'), 'active' => $filter === 'taken_over', 'count' => $stats['total_taken_over'], 'icon' => 'fa-headset', 'hot' => true],
            ['label' => 'ทั้งหมด', 'href' => $tpTab('all'), 'active' => $filter === 'all', 'icon' => 'fa-list'],
        ]" />
        <x-royal.toolbar :action="route('admin.fortune.takeover.index')" search="search" placeholder="ชื่อ, user id, bill reference" :keep="['filter']">
            <select name="platform" class="tr-select" aria-label="Platform">
                <option value="">ทุก Platform</option>
                @foreach($tpPlatforms as $v => $p)
                    <option value="{{ $v }}" @selected($platform === $v)>{{ $p[0] }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ผู้ใช้</th><th>ช่องทาง</th><th>สถานะ</th><th>ใครตอบอยู่</th><th>อัปเดตล่าสุด</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @forelse($readings as $reading)
                        @php $tpPf = $tpPlatforms[$reading->platform] ?? $tpPlatforms['facebook']; @endphp
                        <tr>
                            <td data-label="ผู้ใช้"><span><a class="tr-link" href="{{ route('admin.fortune.takeover.show', $reading) }}">{{ $reading->facebook_user_name ?? 'ไม่ระบุชื่อ' }}</a><span class="sub tr-code">{{ Str::limit($reading->platform_user_id ?: $reading->facebook_user_id, 20) }}</span></span></td>
                            <td data-label="ช่องทาง" class="whitespace-nowrap"><span><i class="{{ $tpPf[1] }}" aria-hidden="true"></i> {{ $tpPf[0] }}</span></td>
                            <td data-label="สถานะ"><span title="{{ $reading->conversation_status }}">{{ $tpClean(\App\Support\FortuneFunnelStage::label($reading)) }}</span></td>
                            <td data-label="ใครตอบอยู่">
                                @if($reading->isAdminTakenOver())
                                    <x-royal.status tone="warning" icon="fa-headset" :label="'แอดมิน · เหลือ '.$reading->takeoverRemainingMinutes().' นาที'" />
                                @else
                                    <x-royal.status tone="neutral" icon="fa-robot" label="AI ทำงาน" />
                                @endif
                            </td>
                            <td data-label="อัปเดตล่าสุด" class="whitespace-nowrap"><span>{{ $reading->updated_at->format('d/m/Y') }}<span class="sub">{{ $reading->updated_at->diffForHumans() }}</span></span></td>
                            <td class="act">
                                <a href="{{ route('admin.fortune.takeover.show', $reading) }}" class="tr-btn tr-btn-sm"><i class="fas fa-comment-dots" aria-hidden="true"></i> เปิดคุย</a>
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="แบน user คนนี้" aria-label="แบน user คนนี้"
                                        @click="openBan({{ $reading->id }}, @js($reading->facebook_user_name), @js($reading->platform ?? 'facebook'), @js($reading->platform_user_id ?: $reading->facebook_user_id))"><i class="fas fa-ban" aria-hidden="true"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-comments" title="ไม่พบบทสนทนา" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $readings->links('components.royal.pagination') }}
</div>

{{-- 🚫 (2026-05-23) หน้าต่างแบน user — เลือกระยะเวลา --}}
<div class="tr-modal" x-show="showBan" x-cloak role="dialog" aria-modal="true" aria-labelledby="ban-title"
     @keydown.escape.window="closeBan()" @click.self="closeBan()">
    <div class="tr-modal-box">
        <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i><h2 id="ban-title">แบน user คนนี้</h2></div>
        <form method="POST" :action="'{{ url('admin/fortune/takeover') }}/' + banForm.id + '/ban'" data-once>
            @csrf
            <input type="hidden" name="from" value="index">
            <div class="tr-modal-b space-y-4">
                <p class="tr-hint">บอทจะไม่ตอบ user คนนี้อีก (admin ยังคุยผ่าน Page Inbox / LINE OA ได้)</p>
                <div>
                    <b x-text="banForm.name"></b>
                    <span class="block tr-hint"><span x-text="banForm.platform === 'line' ? 'LINE' : (banForm.platform === 'telegram' ? 'Telegram' : 'Facebook')"></span> · <span class="tr-code" x-text="banForm.userId"></span></span>
                </div>
                <fieldset class="space-y-2">
                    <legend class="tr-label">ระยะเวลาแบน</legend>
                    @foreach(['10m' => '10 นาที — เตือนสั้นๆ', '1h' => '1 ชั่วโมง', '24h' => '24 ชั่วโมง', '7d' => '7 วัน', 'permanent' => 'ถาวร'] as $v => $l)
                        <label class="flex items-center gap-3"><input type="radio" name="duration" value="{{ $v }}" x-model="banForm.duration" class="tr-check"> <span @class(['text-tr-danger font-semibold' => $v === 'permanent'])>{{ $l }}</span></label>
                    @endforeach
                </fieldset>
            </div>
            <div class="tr-modal-f">
                <button type="button" @click="closeBan()" class="tr-btn">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันแบน</button>
            </div>
        </form>
    </div>
</div>
</div>
@endsection
