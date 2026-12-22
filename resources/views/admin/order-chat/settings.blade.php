{{--
    แอดมิน: ตั้งค่าแชท + โทรในระบบระหว่างออเดอร์ (admin.order-chat.settings)
    ตัวแปร: values (OrderChatSettings::all()), mediaDisk (r2|local), turnConfigured, stats
--}}
@extends('layouts.admin-royal')

@section('title', 'แชท & โทรระหว่างออเดอร์')

@section('content')
<x-royal.page-header title="แชท & โทรระหว่างออเดอร์" icon="fa-comments" sub="ผู้ซื้อ · ร้าน · ไรเดอร์ คุยกันในห้องของออเดอร์ ส่งรูป ข้อความเสียง ปักหมุด และโทรผ่านแอป/เว็บได้ฟรี (ไม่ใช้เบอร์โทร)" />

<div class="space-y-4 md:space-y-5" x-data="{ enabled: @js((bool) old('enabled', $values['enabled'])), calls: @js((bool) old('calls_enabled', $values['calls_enabled'])) }">
    {{-- สถิติ 7 วัน --}}
    <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 md:gap-4">
        <x-royal.kpi label="ห้องแชททั้งหมด" :value="number_format((int) $stats['conversations'])" icon="fa-comments" />
        <x-royal.kpi label="ข้อความ 7 วัน" :value="number_format((int) $stats['messages_7d'])" icon="fa-message" tone="info" />
        <x-royal.kpi label="สายโทร 7 วัน" :value="number_format((int) $stats['calls_7d'])" icon="fa-phone" tone="success" />
        <x-royal.kpi label="นาทีโทร 7 วัน" :value="number_format((int) $stats['call_minutes_7d'])" icon="fa-clock" />
        <x-royal.kpi label="ไฟล์ที่เก็บอยู่" :value="number_format((int) $stats['media_files'])" icon="fa-folder-open" class="col-span-2 xl:col-span-1" />
    </div>

    <form method="POST" action="{{ route('admin.order-chat.settings.save') }}" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        @csrf

        <div class="xl:col-span-2 space-y-4 md:space-y-5">
            <x-royal.card title="การเปิดใช้งาน" icon="fa-toggle-on">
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
                        <span><b class="block">เปิดโทรผ่านระบบ</b><span class="tr-hint">โทรเสียงผ่านเน็ต (WebRTC) ไม่บันทึกเสียง · ต้องเปิดแชทด้วย</span></span>
                    </label>
                </div>
            </x-royal.card>

            <x-royal.card title="ระยะเวลาและขีดจำกัด" icon="fa-clock">
                <div class="grid gap-4 md:grid-cols-3">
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
                </div>
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="สถานะโครงสร้าง" icon="fa-server">
                <div class="space-y-3">
                    <x-royal.alert :tone="$mediaDisk === 'r2' ? 'success' : 'warning'" :title="'ที่เก็บไฟล์: '.($mediaDisk === 'r2' ? 'Cloudflare R2 (ส่วนตัว)' : 'ดิสก์ของเซิร์ฟเวอร์')">
                        <span class="tr-hint">ตั้ง ORDER_CHAT_R2_BUCKET ใน .env เพื่อย้ายไป R2 · ลิงก์เปิดไฟล์ลงชื่อ อายุ {{ (int) config('order_chat.media.url_ttl_minutes', 60) }} นาที</span>
                    </x-royal.alert>
                    <x-royal.alert :tone="$turnConfigured ? 'success' : 'warning'" :title="'ตัวช่วยต่อสาย: '.($turnConfigured ? 'STUN + Cloudflare TURN' : 'STUN อย่างเดียว')">
                        <span class="tr-hint">{{ $turnConfigured ? 'โทรติดได้แทบทุกเครือข่าย' : 'บางเครือข่ายมือถืออาจโทรไม่ติด — ตั้ง CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN' }}</span>
                    </x-royal.alert>
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
                </div>
            </x-royal.card>
        </div>
    </form>
</div>
@endsection
