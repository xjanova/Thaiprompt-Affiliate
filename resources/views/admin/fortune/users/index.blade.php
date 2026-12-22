@extends('layouts.admin-royal')

@section('title', 'ผู้ใช้ดูดวง')

@section('content')
{{-- ผู้ใช้ดูดวง — รายการ: แท็บช่องทาง + ค้นหา + ตาราง · ฟอร์ม send-message / broadcast / quick-add-credits คงเดิม --}}
@php
    $tpPlat = (string) request('platform');
    $tpQ = fn (?string $p) => request()->fullUrlWithQuery(['platform' => $p, 'page' => null]);
    $tpPlatforms = [
        'facebook' => ['Facebook', 'fab fa-facebook-f'],
        'line' => ['LINE', 'fab fa-line'],
        'telegram' => ['Telegram', 'fab fa-telegram'],
    ];
    // ส่งรายคนไม่ผ่าน (controller ส่งกลับพร้อมข้อความเดิม) → เปิดฟอร์มค้างไว้
    $tpOldSend = old('facebook_user_id') !== null;
    $tpOldCast = old('target') !== null;
@endphp
<div x-data="fortuneUsers()">
<x-royal.page-header title="ผู้ใช้ดูดวง" icon="fa-users" sub="ทุกคนที่เคยดูดวง แยกตามช่องทาง">
    <button type="button" class="tr-btn" @click="showBroadcast = !showBroadcast; showSendMessage = false">
        <i class="fas fa-bullhorn" aria-hidden="true"></i> ส่งถึงทุกคน
    </button>
    <button type="button" class="tr-btn tr-btn-primary" @click="showSendMessage = !showSendMessage; showBroadcast = false">
        <i class="fas fa-comment-dots" aria-hidden="true"></i> ส่งข้อความรายคน
    </button>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ผู้ใช้ทั้งหมด', 'value' => number_format($stats['total_users']), 'unit' => 'คน', 'icon' => 'fa-users'],
        ['label' => 'ลูกค้าจ่ายเงิน', 'value' => number_format($stats['paying_users']), 'unit' => 'คน', 'icon' => 'fa-hand-holding-dollar', 'tone' => 'success'],
        ['label' => 'รายได้รวม', 'value' => '฿'.number_format($stats['total_revenue'], 2), 'icon' => 'fa-coins'],
    ]" />

    {{-- ส่งข้อความรายคน --}}
    <section class="tr-card" x-show="showSendMessage" x-cloak x-ref="sendCard">
        <div class="tr-card-h"><i class="fas fa-comment-dots" aria-hidden="true"></i><h2>ส่งข้อความรายคน</h2></div>
        <form action="{{ route('admin.fortune.users.send-message') }}" method="POST" class="tr-card-body space-y-4" data-once>
            @csrf
            <div class="grid md:grid-cols-3 gap-4">
                <div>
                    <label class="tr-label" for="send-platform">Platform <span class="req">*</span></label>
                    <select id="send-platform" name="platform" x-model="sendPlatform" class="tr-select">
                        <option value="facebook">Facebook Messenger</option>
                        <option value="line">LINE</option>
                        <option value="telegram">Telegram</option>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="tr-label" for="send-user">User ID <span class="req">*</span></label>
                    <input id="send-user" type="text" name="facebook_user_id" x-model="sendUserId" required class="tr-input" placeholder="Facebook/LINE User ID หรือ Telegram tg_…">
                </div>
            </div>
            <div>
                <label class="tr-label" for="send-message">ข้อความ <span class="req">*</span></label>
                <textarea id="send-message" name="message" rows="4" required maxlength="2000" class="tr-textarea" placeholder="พิมพ์ข้อความที่ต้องการส่ง...">{{ $tpOldSend ? old('message') : '' }}</textarea>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งข้อความ</button>
                <button type="button" class="tr-btn" @click="showSendMessage = false">ยกเลิก</button>
            </div>
        </form>
    </section>

    {{-- Broadcast --}}
    <section class="tr-card" x-show="showBroadcast" x-cloak>
        <div class="tr-card-h"><i class="fas fa-bullhorn" aria-hidden="true"></i><h2>ส่งข้อความถึงทุกคน (Broadcast)</h2></div>
        <form action="{{ route('admin.fortune.users.broadcast') }}" method="POST" class="tr-card-body space-y-4" data-once
              data-confirm="ยืนยันส่งข้อความ Broadcast? จะส่งไปทุกคนตามเงื่อนไขที่เลือก" data-confirm-ok="ส่ง Broadcast">
            @csrf
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="tr-label" for="cast-platform">ช่องทาง</label>
                    <select id="cast-platform" name="platform" class="tr-select">
                        @foreach(['all' => 'ทุกช่องทาง', 'facebook' => 'Facebook เท่านั้น', 'line' => 'LINE เท่านั้น', 'telegram' => 'Telegram เท่านั้น'] as $v => $l)
                            <option value="{{ $v }}" @selected($tpOldCast && old('platform') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="tr-label" for="cast-target">กลุ่มเป้าหมาย</label>
                    <select id="cast-target" name="target" class="tr-select">
                        @foreach(['all' => 'ทุกคนที่เคยดูดวง', 'paid' => 'เฉพาะลูกค้าจ่ายเงิน', 'recent' => 'ดูดวงภายใน 7 วันล่าสุด'] as $v => $l)
                            <option value="{{ $v }}" @selected(old('target') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div>
                <label class="tr-label" for="cast-message">ข้อความ <span class="req">*</span></label>
                <textarea id="cast-message" name="message" rows="4" required maxlength="2000" class="tr-textarea" placeholder="พิมพ์ข้อความ Broadcast...">{{ $tpOldCast ? old('message') : '' }}</textarea>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่ง Broadcast</button>
                <button type="button" class="tr-btn" @click="showBroadcast = false">ยกเลิก</button>
            </div>
        </form>
    </section>

    <section class="tr-card">
        <x-royal.tabs label="ช่องทาง" :items="[
            ['label' => 'ทั้งหมด', 'href' => $tpQ(null), 'active' => $tpPlat === '', 'count' => $stats['total_users'], 'icon' => 'fa-users'],
            ['label' => 'Facebook', 'href' => $tpQ('facebook'), 'active' => $tpPlat === 'facebook', 'count' => $stats['facebook_users'], 'icon' => 'fa-comment'],
            ['label' => 'LINE', 'href' => $tpQ('line'), 'active' => $tpPlat === 'line', 'count' => $stats['line_users'], 'icon' => 'fa-comment-dots'],
            ['label' => 'Telegram', 'href' => $tpQ('telegram'), 'active' => $tpPlat === 'telegram', 'count' => $stats['telegram_users'] ?? 0, 'icon' => 'fa-paper-plane'],
        ]" />
        <x-royal.toolbar :action="route('admin.fortune.users.index')" search="search" placeholder="User ID หรือชื่อ" :keep="['platform']">
            <select name="sort" class="tr-select" aria-label="เรียงลำดับ">
                <option value="last_reading_at" @selected(request('sort') === 'last_reading_at')>ล่าสุด</option>
                <option value="total_readings" @selected(request('sort') === 'total_readings')>จำนวนดู</option>
                <option value="total_spent" @selected(request('sort') === 'total_spent')>ยอดจ่าย</option>
            </select>
            <label class="tr-check-row"><input type="checkbox" name="paid_only" value="1" class="tr-check" @checked(request('paid_only'))> จ่ายเงินแล้ว</label>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>ผู้ใช้</th><th>ช่องทาง</th><th class="num">ดูดวง</th><th class="num">จ่ายเงิน</th><th class="num">ยอดจ่ายรวม</th><th>ดูล่าสุด</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($users as $user)
                        @php
                            $tpP = $user->platform ?? 'facebook';
                            $tpPf = $tpPlatforms[$tpP] ?? $tpPlatforms['facebook'];
                            $tpUid = (string) $user->facebook_user_id;
                            $tpLast = \Carbon\Carbon::parse($user->last_reading_at);
                        @endphp
                        <tr>
                            <td data-label="ผู้ใช้">
                                <span>
                                    {{-- บิลลอยไม่มีรหัสผู้ใช้ → ไม่มีหน้ารายละเอียด --}}
                                    @if($tpUid !== '')
                                        <a class="tr-link" href="{{ route('admin.fortune.users.show', ['platform' => $tpP, 'userId' => $tpUid]) }}">{{ $user->facebook_user_name ?? '-' }}</a>
                                        <span class="sub tr-code">{{ $tpUid }}</span>
                                    @else
                                        <span class="text-tr-muted">ไม่ทราบเจ้าของ (บิลลอย)</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="ช่องทาง" class="whitespace-nowrap"><span><i class="{{ $tpPf[1] }}" aria-hidden="true"></i> {{ $tpPf[0] }}</span></td>
                            <td data-label="ดูดวง" class="num"><span>{{ number_format($user->total_readings) }}@if($user->deep_readings > 0)<span class="sub">{{ number_format($user->deep_readings) }} ละเอียด</span>@endif</span></td>
                            <td data-label="จ่ายเงิน" class="num">{{ $user->paid_readings > 0 ? number_format($user->paid_readings).' ครั้ง' : 'ฟรี' }}</td>
                            <td data-label="ยอดจ่ายรวม" class="num">{{ $user->total_spent > 0 ? '฿'.number_format($user->total_spent, 2) : '—' }}</td>
                            <td data-label="ดูล่าสุด" class="whitespace-nowrap"><span>{{ $tpLast->format('d/m/Y') }}<span class="sub">{{ $tpLast->format('H:i') }} น.</span></span></td>
                            <td class="act">
                                @if($tpUid !== '')
                                    <button type="button" class="tr-btn tr-btn-sm" @click="openSendTo(@js($tpP), @js($tpUid))"><i class="fas fa-comment-dots" aria-hidden="true"></i> ส่งข้อความ</button>
                                    <form action="{{ route('admin.fortune.users.quick-add-credits') }}" method="POST" class="inline" data-once>
                                        @csrf
                                        <input type="hidden" name="facebook_user_id" value="{{ $tpUid }}">
                                        <input type="hidden" name="platform" value="{{ $tpP }}">
                                        <input type="hidden" name="facebook_user_name" value="{{ $user->facebook_user_name }}">
                                        <input type="hidden" name="amount" value="3">
                                        <button type="submit" class="tr-btn tr-btn-sm" title="เพิ่ม 3 เครดิตฟรี" aria-label="เพิ่ม 3 เครดิตฟรี"><i class="fas fa-gift" aria-hidden="true"></i> +3</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty icon="fa-users" title="ยังไม่มีผู้ใช้ดูดวง" text="เมื่อมีคนเริ่มดูดวง ข้อมูลจะแสดงที่นี่" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $users->links('components.royal.pagination') }}
</div>
</div>
@endsection

@push('scripts')
<script>
    // คอมโพเนนต์ Alpine จัดการฟอร์มส่งข้อความรายคน/Broadcast
    function fortuneUsers() {
        return {
            showSendMessage: @js($tpOldSend),
            showBroadcast: @js($tpOldCast),
            sendPlatform: @js($tpOldSend ? old('platform', 'facebook') : 'facebook'),
            sendUserId: @js($tpOldSend ? old('facebook_user_id') : ''),

            // เปิดฟอร์มส่งข้อความ พร้อมเติม platform + userId ของผู้ใช้ที่เลือก
            openSendTo(platform, userId) {
                this.sendPlatform = platform;
                this.sendUserId = userId;
                this.showSendMessage = true;
                this.showBroadcast = false;
                this.$nextTick(() => this.$refs.sendCard.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            }
        }
    }
</script>
@endpush
