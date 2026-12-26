{{--
    ระบบคุก (Ban/Jail) — ห้ามบอทคุยกับ user ที่ไม่เหมาะสม

    ตัวแปรจาก FortuneBanController@index:
    - $bans     : paginator ของ FortuneUserBan (with bannedBy)
    - $stats    : ['total_active','permanent','temporary','total_expired']
    - $filter   : 'active'|'expired'|'all'
    - $platform : 'facebook'|'line'|'telegram'|null
    - $search   : string
--}}
@extends('layouts.admin-royal')

@section('title', 'ลูกค้าที่ถูกระงับ')

@section('content')
@php
    $banPlatforms = ['facebook' => ['Facebook', 'fab fa-facebook'], 'line' => ['LINE', 'fab fa-line'], 'telegram' => ['Telegram', 'fab fa-telegram']];
@endphp
{{-- เปิดฟอร์มอัตโนมัติถ้ามี validation error (จะได้เห็นค่า old() ที่กรอกไว้) --}}
<div x-data="{ showBanForm: {{ $errors->any() ? 'true' : 'false' }}, durationType: @js(old('duration_type', 'permanent')) }">
    <x-royal.page-header title="ลูกค้าที่ถูกระงับ" icon="fa-ban" sub="แบนผู้ก่อกวน — Facebook บล็อกจากเพจจริง ส่วน LINE และ Telegram ระงับการตอบของบอท">
        <button type="button" class="tr-btn tr-btn-primary" @click="showBanForm = !showBanForm" :aria-expanded="showBanForm">
            <i class="fas" :class="showBanForm ? 'fa-xmark' : 'fa-ban'" aria-hidden="true"></i>
            <span x-text="showBanForm ? 'ปิดฟอร์ม' : 'แบน user ใหม่'">แบน user ใหม่</span>
        </button>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
        <x-royal.stats :items="[
            ['label' => 'ติดแบนอยู่', 'value' => number_format($stats['total_active']), 'icon' => 'fa-ban'],
            ['label' => 'แบนถาวร', 'value' => number_format($stats['permanent']), 'icon' => 'fa-lock', 'tone' => 'danger'],
            ['label' => 'แบนชั่วคราว', 'value' => number_format($stats['temporary']), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
            ['label' => 'หมดอายุแล้ว', 'value' => number_format($stats['total_expired']), 'icon' => 'fa-clock-rotate-left'],
        ]" />

        <form method="POST" action="{{ route('admin.fortune.bans.store') }}" class="tr-card" x-show="showBanForm" x-cloak data-once>
            @csrf
            <x-royal.section title="แบน user ใหม่" icon="fa-ban" hint="เหตุผลเก็บไว้ตรวจย้อนหลัง">
                <div class="grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="ban-platform">แพลตฟอร์ม <span class="req">*</span></label>
                        <select id="ban-platform" name="platform" required class="tr-select w-full">
                            @foreach($banPlatforms as $value => [$label])
                                <option value="{{ $value }}" @selected(old('platform', 'facebook') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="tr-label" for="ban-uid">User ID <span class="req">*</span></label>
                        <input type="text" id="ban-uid" name="platform_user_id" required value="{{ old('platform_user_id') }}" placeholder="เช่น 28046354201620818" class="tr-input w-full font-mono">
                        <p class="tr-hint mt-1">PSID, LINE userId หรือ Telegram tg_…</p>
                    </div>
                    <div>
                        <label class="tr-label" for="ban-name">ชื่อ (แสดงในรายการ)</label>
                        <input type="text" id="ban-name" name="display_name" value="{{ old('display_name') }}" placeholder="ดึงจาก reading อัตโนมัติถ้าไม่กรอก" class="tr-input w-full">
                    </div>
                    <div>
                        <label class="tr-label" for="ban-type">ระยะเวลา <span class="req">*</span></label>
                        <select id="ban-type" name="duration_type" x-model="durationType" required class="tr-select w-full">
                            <option value="permanent">ถาวร</option>
                            <option value="minutes">นาที</option>
                            <option value="hours">ชั่วโมง</option>
                            <option value="days">วัน</option>
                        </select>
                    </div>
                    <div x-show="durationType !== 'permanent'">
                        <label class="tr-label" for="ban-value">จำนวน <span class="req">*</span></label>
                        <input type="number" id="ban-value" name="duration_value" min="1" max="100000" value="{{ old('duration_value', 7) }}" x-bind:required="durationType !== 'permanent'" class="tr-input w-full">
                    </div>
                    <div class="md:col-span-2">
                        <label class="tr-label" for="ban-reason">เหตุผล</label>
                        <textarea id="ban-reason" name="reason" rows="2" placeholder="เช่น สแปม, ก่อกวน, ขู่/คุกคาม..." class="tr-textarea w-full">{{ old('reason') }}</textarea>
                    </div>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="tr-btn" @click="showBanForm = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-ban" aria-hidden="true"></i> ยืนยันการแบน</button>
                </div>
            </x-royal.section>
        </form>

        <section class="tr-card">
            <x-royal.toolbar :action="route('admin.fortune.bans.index')" search="search" placeholder="ค้นหาชื่อ, user id, เหตุผล">
                <select name="filter" class="tr-select" aria-label="สถานะ">
                    <option value="active" @selected($filter === 'active')>ติดแบนอยู่</option>
                    <option value="expired" @selected($filter === 'expired')>หมดอายุ</option>
                    <option value="all" @selected($filter === 'all')>ทั้งหมด</option>
                </select>
                <select name="platform" class="tr-select" aria-label="แพลตฟอร์ม">
                    <option value="">ทุก Platform</option>
                    @foreach($banPlatforms as $value => [$label])
                        <option value="{{ $value }}" @selected($platform === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-royal.toolbar>

            @if($bans->isEmpty())
                <x-royal.empty title="ไม่มี user ที่ถูกแบนในสถานะนี้" icon="fa-dove" />
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr><th>ผู้ใช้</th><th>Platform</th><th>สถานะ</th><th>เหตุผล</th><th class="num">พยายามทัก</th><th>แบนเมื่อ</th><th class="act">จัดการ</th></tr>
                        </thead>
                        <tbody>
                            @foreach($bans as $ban)
                                <tr>
                                    <td data-label="ผู้ใช้">
                                        <div class="min-w-0">
                                            <span class="font-semibold text-tr-ink">{{ $ban->display_name ?: '(ไม่มีชื่อ)' }}</span>
                                            <span class="sub font-mono break-all">{{ $ban->platform_user_id }}</span>
                                        </div>
                                    </td>
                                    <td data-label="Platform">
                                        {{-- ช่องทางที่ 3 (Telegram) ต้องไม่ตกเป็นป้าย LINE --}}
                                        @php [$banLabel, $banIcon] = $banPlatforms[$ban->platform] ?? $banPlatforms['line']; @endphp
                                        <span class="tr-pill"><i class="{{ $banIcon }}" aria-hidden="true"></i> {{ $banLabel }}</span>
                                    </td>
                                    <td data-label="สถานะ">
                                        <div class="min-w-0">
                                            @if($ban->platform === 'facebook')
                                                <div class="mb-1 text-sm {{ $ban->isFullyEnforced() ? 'text-tr-success' : 'text-tr-warning' }}">
                                                    <i class="fas {{ $ban->page_block_status !== 'unblock_failed' && $ban->isFullyEnforced() ? 'fa-circle-check' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i>
                                                    {{ $ban->page_block_status === 'unblock_failed' ? 'รอปลดบล็อกจากเพจ' : ($ban->isFullyEnforced() ? 'บล็อกจากเพจแล้ว' : 'ยังไม่ยืนยันการบล็อกจากเพจ') }}
                                                </div>
                                                @if($ban->page_block_error)
                                                    <div class="mb-1 break-words text-xs text-tr-warning">{{ $ban->page_block_error }}</div>
                                                @endif
                                            @endif
                                            @if($ban->isPermanent())
                                                <x-royal.status tone="danger" icon="fa-lock" label="ถาวร" />
                                            @elseif($ban->isActive())
                                                <x-royal.status tone="warning" icon="fa-hourglass-half" :label="$ban->remainingHumanReadable()" />
                                                <span class="sub">ถึง: {{ $ban->banned_until->format('d/m/Y H:i') }} น.</span>
                                            @else
                                                <x-royal.status tone="neutral" icon="fa-clock-rotate-left" label="หมดอายุ" />
                                            @endif
                                        </div>
                                    </td>
                                    <td data-label="เหตุผล" class="max-w-xs">{{ $ban->reason ?: '—' }}</td>
                                    <td data-label="พยายามทัก" class="num">
                                        <div class="min-w-0">
                                            {{ number_format($ban->attempt_count) }} ครั้ง
                                            @if($ban->last_notified_at)<span class="sub">แจ้งล่าสุด: {{ $ban->last_notified_at->diffForHumans() }}</span>@endif
                                        </div>
                                    </td>
                                    <td data-label="แบนเมื่อ">
                                        <div class="min-w-0">
                                            {{ $ban->created_at->format('d/m/Y') }}
                                            <span class="sub">{{ $ban->created_at->format('H:i') }} น.</span>
                                            @if($ban->bannedBy)<span class="sub">โดย: {{ $ban->bannedBy->name }}</span>@endif
                                        </div>
                                    </td>
                                    <td data-label="จัดการ" class="act">
                                        <form method="POST" action="{{ route('admin.fortune.bans.destroy', $ban) }}" class="inline"
                                              data-confirm="ปลดแบน {{ $ban->platform }}:{{ $ban->platform_user_id }} ?" data-confirm-ok="ปลดแบน">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดแบน</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if($bans->hasPages())
            {{ $bans->links('components.royal.pagination') }}
        @endif
    </div>
</div>
@endsection
