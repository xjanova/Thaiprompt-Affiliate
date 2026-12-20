{{--
    แอดมิน: ตั้งค่าแชท + โทรในระบบระหว่างออเดอร์ (admin.order-chat.settings)
    ตัวแปร: values (OrderChatSettings::all()), mediaDisk (r2|local), turnConfigured, stats
--}}
@extends('layouts.admin-v3')

@section('title', 'แชท & โทรระหว่างออเดอร์')

@section('content')
<div class="container mx-auto max-w-4xl px-4 py-8" x-data="{ enabled: @js((bool) old('enabled', $values['enabled'])), calls: @js((bool) old('calls_enabled', $values['calls_enabled'])) }">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">💬📞 แชท & โทรระหว่างออเดอร์</h1>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            ผู้ซื้อ · ร้าน · ไรเดอร์ คุยกันในห้องของออเดอร์ ส่งรูป ข้อความเสียง ปักหมุด และโทรผ่านแอป/เว็บได้ฟรี (ไม่ใช้เบอร์โทร)
        </p>
    </div>

    @if(session('success'))
        <div class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-200">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-900/30 dark:text-rose-200">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    {{-- สถิติ 7 วัน --}}
    <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-5">
        @foreach([
            ['ห้องแชททั้งหมด', $stats['conversations']],
            ['ข้อความ 7 วัน', $stats['messages_7d']],
            ['สายโทร 7 วัน', $stats['calls_7d']],
            ['นาทีโทร 7 วัน', $stats['call_minutes_7d']],
            ['ไฟล์ที่เก็บอยู่', $stats['media_files']],
        ] as [$label, $value])
            <div class="rounded-xl bg-white p-4 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format((int) $value) }}</p>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('admin.order-chat.settings.save') }}" class="space-y-6 rounded-2xl bg-white p-6 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
        @csrf

        {{-- สวิตช์ --}}
        <div class="grid gap-4 md:grid-cols-2">
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/40">
                <input type="hidden" name="enabled" :value="enabled ? 1 : 0">
                <button type="button" role="switch" :aria-checked="enabled.toString()" @click="enabled = !enabled"
                        class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full transition"
                        :class="enabled ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-600'">
                    <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition" :class="enabled ? 'left-5' : 'left-0.5'"></span>
                </button>
                <span>
                    <span class="block font-semibold text-gray-900 dark:text-white">เปิดแชทออเดอร์</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400">ปิด = ปุ่มแชทหายจากทุกหน้า (ข้อความเดิมยังเก็บไว้)</span>
                </span>
            </label>

            <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-gray-200 p-4 transition hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/40"
                   :class="!enabled && 'opacity-50'">
                <input type="hidden" name="calls_enabled" :value="calls ? 1 : 0">
                <button type="button" role="switch" :aria-checked="calls.toString()" @click="calls = !calls"
                        class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 rounded-full transition"
                        :class="calls ? 'bg-emerald-500' : 'bg-gray-300 dark:bg-gray-600'">
                    <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition" :class="calls ? 'left-5' : 'left-0.5'"></span>
                </button>
                <span>
                    <span class="block font-semibold text-gray-900 dark:text-white">เปิดโทรผ่านระบบ</span>
                    <span class="block text-xs text-gray-500 dark:text-gray-400">โทรเสียงผ่านเน็ต (WebRTC) ไม่บันทึกเสียง · ต้องเปิดแชทด้วย</span>
                </span>
            </label>
        </div>

        {{-- ตัวเลข --}}
        <div class="grid gap-4 md:grid-cols-3">
            <div>
                <label for="media_retention_days" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">เก็บรูป/ข้อความเสียง (วัน)</label>
                <input id="media_retention_days" type="number" name="media_retention_days" min="1" max="365" required
                       value="{{ old('media_retention_days', $values['media_retention_days']) }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">เกินแล้วลบไฟล์อัตโนมัติ (ตัวข้อความยังอยู่)</p>
            </div>
            <div>
                <label for="max_call_minutes" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">โทรได้นานสุด (นาทีต่อสาย)</label>
                <input id="max_call_minutes" type="number" name="max_call_minutes" min="1" max="120" required
                       value="{{ old('max_call_minutes', $values['max_call_minutes']) }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ครบเวลาแล้วตัดสายเอง (คุมค่า TURN)</p>
            </div>
            <div>
                <label for="read_only_after_hours" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">ปิดห้องหลังออเดอร์จบ (ชั่วโมง)</label>
                <input id="read_only_after_hours" type="number" name="read_only_after_hours" min="1" max="168" required
                       value="{{ old('read_only_after_hours', $values['read_only_after_hours']) }}"
                       class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ส่งถึง/ยกเลิกแล้วเกินนี้ = อ่านอย่างเดียว</p>
            </div>
        </div>

        {{-- สถานะโครงสร้าง --}}
        <div class="grid gap-3 rounded-xl bg-gray-50 p-4 text-sm dark:bg-gray-900/40 md:grid-cols-2">
            <div class="flex items-start gap-2">
                <span class="mt-0.5">{{ $mediaDisk === 'r2' ? '🟢' : '🟡' }}</span>
                <div>
                    <p class="font-medium text-gray-900 dark:text-white">ที่เก็บไฟล์: {{ $mediaDisk === 'r2' ? 'Cloudflare R2 (ส่วนตัว)' : 'ดิสก์ของเซิร์ฟเวอร์' }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">ตั้ง ORDER_CHAT_R2_BUCKET ใน .env เพื่อย้ายไป R2 · ลิงก์เปิดไฟล์ลงชื่อ อายุ {{ (int) config('order_chat.media.url_ttl_minutes', 60) }} นาที</p>
                </div>
            </div>
            <div class="flex items-start gap-2">
                <span class="mt-0.5">{{ $turnConfigured ? '🟢' : '🟡' }}</span>
                <div>
                    <p class="font-medium text-gray-900 dark:text-white">ตัวช่วยต่อสาย: {{ $turnConfigured ? 'STUN + Cloudflare TURN' : 'STUN อย่างเดียว' }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ $turnConfigured ? 'โทรติดได้แทบทุกเครือข่าย' : 'บางเครือข่ายมือถืออาจโทรไม่ติด — ตั้ง CLOUDFLARE_TURN_KEY_ID + CLOUDFLARE_TURN_KEY_API_TOKEN' }}</p>
                </div>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 px-6 py-3 font-semibold text-white shadow-lg transition hover:-translate-y-0.5 hover:shadow-xl md:w-auto">
                บันทึกการตั้งค่า
            </button>
        </div>
    </form>
</div>
@endsection
