{{--
    แอดมิน: ตั้งค่าแชท + โทรในระบบระหว่างออเดอร์ (admin.order-chat.settings)
    ตัวแปร: values (OrderChatSettings::all()), mediaDisk (r2|local), ownRelay, cloudflareTurn, stats
--}}
@extends('layouts.admin-royal')

@section('title', 'แชท & โทรระหว่างออเดอร์')

@section('content')
<x-royal.page-header title="แชท & โทรระหว่างออเดอร์" icon="fa-comments" sub="ผู้ซื้อ · ร้าน · ไรเดอร์ คุยกันในห้องของออเดอร์ ส่งรูป ข้อความเสียง ปักหมุด และโทรผ่านแอป/เว็บได้ฟรี (ไม่ใช้เบอร์โทร)">
    <a href="{{ route('admin.calls.index') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> สถิติการโทร</a>
    <a href="{{ route('admin.order-chat.recordings') }}" class="tr-btn"><i class="fas fa-headphones" aria-hidden="true"></i> เสียงสายที่บันทึก</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{ enabled: @js((bool) old('enabled', $values['enabled'])), calls: @js((bool) old('calls_enabled', $values['calls_enabled'])), shopCalls: @js((bool) old('shop_calls_enabled', $values['shop_calls_enabled'])), recording: @js((bool) old('call_recording_enabled', $values['call_recording_enabled'])) }">
    {{-- สถิติ 7 วัน --}}
    <x-royal.stats :items="[
        ['label' => 'ห้องแชททั้งหมด', 'value' => number_format((int) $stats['conversations']), 'icon' => 'fa-comments'],
        ['label' => 'ข้อความ 7 วัน', 'value' => number_format((int) $stats['messages_7d']), 'icon' => 'fa-message', 'tone' => 'info'],
        ['label' => 'สายโทร 7 วัน', 'value' => number_format((int) $stats['calls_7d']), 'icon' => 'fa-phone', 'tone' => 'success'],
        ['label' => 'นาทีโทร 7 วัน', 'value' => number_format((int) $stats['call_minutes_7d']), 'icon' => 'fa-clock'],
        ['label' => 'ไฟล์ที่เก็บอยู่', 'value' => number_format((int) $stats['media_files']), 'icon' => 'fa-folder-open'],
    ]" />

    <form method="POST" action="{{ route('admin.order-chat.settings.save') }}" >
        @csrf

        <section class="tr-card">
            <x-royal.section title="การเปิดใช้งาน" icon="fa-toggle-on">
                <div class="grid gap-3 md:grid-cols-2">
                    <label class="tr-option">
                        {{-- ส่งค่า 1/0 เสมอผ่าน hidden (กติกา required|boolean) --}}
                        <input type="hidden" name="enabled" :value="enabled ? 1 : 0">
                        <input type="checkbox" class="tr-switch" x-model="enabled">
                        <span><b class="block">เปิดแชทออเดอร์</b><span class="tr-hint">ปิด = ปุ่มแชทหายจากทุกหน้า (ข้อความเดิมยังเก็บไว้)</span></span>
                    </label>
                    <label class="tr-option" :class="!enabled && 'opacity-50'">
                        <input type="hidden" name="calls_enabled" :value="calls ? 1 : 0">
                        <input type="checkbox" class="tr-switch" x-model="calls">
                        <span><b class="block">เปิดโทรผ่านระบบ</b><span class="tr-hint">โทรเสียงผ่านเน็ต (WebRTC) · ต้องเปิดแชทด้วย</span></span>
                    </label>
                    <label class="tr-option" :class="(!enabled || !calls) && 'opacity-50'">
                        <input type="hidden" name="shop_calls_enabled" :value="shopCalls ? 1 : 0">
                        <input type="checkbox" class="tr-switch" x-model="shopCalls">
                        <span><b class="block">ลูกค้าโทรสอบถามร้านได้</b><span class="tr-hint">ปุ่ม “โทรหาร้าน” ที่หน้าร้านและหน้าสินค้า ใช้ได้ตอนร้านเปิดและมีคนรับสายได้ · ต้องเปิดโทรผ่านระบบด้วย</span></span>
                    </label>
                    <label class="tr-option" :class="(!enabled || !calls) && 'opacity-50'">
                        <input type="hidden" name="call_recording_enabled" :value="recording ? 1 : 0">
                        <input type="checkbox" class="tr-switch" x-model="recording">
                        <span><b class="block">บันทึกเสียงสายเป็นหลักฐาน</b><span class="tr-hint">จอสายบอกทั้งสองฝั่งก่อนรับสายว่ามีการบันทึก · ฟังได้เฉพาะแอดมิน และจดชื่อคนที่เปิดฟัง · ปิดแล้วมีผลกับสายใหม่</span></span>
                    </label>
                </div>
            </x-royal.section>

            <x-royal.section title="ระยะเวลาและขีดจำกัด" icon="fa-clock">
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <label for="media_retention_days" class="tr-label">เก็บรูป/ข้อความเสียง (วัน)</label>
                        <input id="media_retention_days" type="number" name="media_retention_days" min="1" max="365" required value="{{ old('media_retention_days', $values['media_retention_days']) }}" class="tr-input">
                        <p class="tr-help">เกินแล้วลบไฟล์อัตโนมัติ (ตัวข้อความยังอยู่)</p>
                    </div>
                    <div>
                        <label for="max_call_minutes" class="tr-label">โทรได้นานสุด (นาทีต่อสาย)</label>
                        <input id="max_call_minutes" type="number" name="max_call_minutes" min="1" max="120" required value="{{ old('max_call_minutes', $values['max_call_minutes']) }}" class="tr-input">
                        <p class="tr-help">ครบเวลาแล้วตัดสายเอง (คุมค่า TURN)</p>
                    </div>
                    <div>
                        <label for="read_only_after_hours" class="tr-label">ปิดห้องหลังออเดอร์จบ (ชั่วโมง)</label>
                        <input id="read_only_after_hours" type="number" name="read_only_after_hours" min="1" max="168" required value="{{ old('read_only_after_hours', $values['read_only_after_hours']) }}" class="tr-input">
                        <p class="tr-help">ส่งถึง/ยกเลิกแล้วเกินนี้ = อ่านอย่างเดียว</p>
                    </div>
                    <div>
                        <label for="call_recording_days" class="tr-label">เก็บเสียงสาย (วัน)</label>
                        <input id="call_recording_days" type="number" name="call_recording_days" min="1" max="7" required value="{{ old('call_recording_days', $values['call_recording_days']) }}" class="tr-input">
                        <p class="tr-help">ครบแล้วลบทิ้งอัตโนมัติ ตั้งได้ไม่เกิน 7 วัน</p>
                    </div>
                </div>
            </x-royal.section>

            <x-royal.section title="สถานะโครงสร้าง" icon="fa-server">
                <div class="space-y-3">
                    <x-royal.alert :tone="$mediaDisk === 'r2' ? 'success' : 'warning'" :title="'ที่เก็บไฟล์: '.($mediaDisk === 'r2' ? 'Cloudflare R2 (ส่วนตัว)' : 'ดิสก์ของเซิร์ฟเวอร์')">
                        <span class="tr-hint">ตั้ง ORDER_CHAT_R2_BUCKET ใน .env เพื่อย้ายไป R2 · ลิงก์เปิดไฟล์ลงชื่อ อายุ {{ (int) config('order_chat.media.url_ttl_minutes', 60) }} นาที</span>
                    </x-royal.alert>
                    <x-royal.alert :tone="$recordingReady ? 'success' : 'warning'" :title="$recordingReady ? 'บันทึกเสียงสาย: พร้อม' : 'บันทึกเสียงสาย: ยังไม่ทำงาน เพราะยังไม่ได้ตั้ง R2'">
                        <span class="tr-hint">{{ $recordingReady ? 'เสียงเก็บที่ R2 แบบส่วนตัว' : 'ตั้ง ORDER_CHAT_R2_ACCOUNT_ID, ORDER_CHAT_R2_ACCESS_KEY_ID, ORDER_CHAT_R2_SECRET_ACCESS_KEY และ ORDER_CHAT_R2_BUCKET แล้วรัน php artisan config:cache · ระหว่างนี้สายโทรใช้ได้ตามปกติ ไม่อัดเสียงและไม่ขึ้นป้าย' }}</span>
                    </x-royal.alert>
                    @php
                        [$relayTone, $relayTitle, $relayHint] = match (true) {
                            $ownRelay && $cloudflareTurn => ['success', 'รีเลย์ของเรา + Cloudflare สำรอง', 'โทรติดได้แทบทุกเครือข่าย และยังโทรได้เมื่อรีเลย์ของเราหยุด'],
                            $ownRelay => ['warning', 'รีเลย์ของเรา (ยังไม่มีสำรอง)', 'รีเลย์ของเราหยุดเมื่อไร บางเครือข่ายมือถืออาจโทรไม่ติด — ตั้ง CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN เป็นทางสำรอง'],
                            $cloudflareTurn => ['success', 'Cloudflare TURN', 'โทรติดได้แทบทุกเครือข่าย — ตั้ง ORDER_CALL_TURN_URLS + ORDER_CALL_TURN_SECRET เพื่อใช้รีเลย์ของเราก่อน'],
                            default => ['warning', 'STUN อย่างเดียว', 'บางเครือข่ายมือถืออาจโทรไม่ติด — ตั้ง ORDER_CALL_TURN_URLS + ORDER_CALL_TURN_SECRET (รีเลย์ของเรา) และ CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN (สำรอง)'],
                        };
                    @endphp
                    <x-royal.alert :tone="$relayTone" :title="'ตัวช่วยต่อสาย: '.$relayTitle">
                        <span class="tr-hint">{{ $relayHint }}</span>
                    </x-royal.alert>
                </div>
            </x-royal.section>
        </section>

        <x-royal.savebar label="บันทึกการตั้งค่า" :cancel="route('admin.order-chat.settings')" />
    </form>
</div>
@endsection
