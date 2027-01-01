{{--
 | 📞 จอสายเรียกเข้า + จอระหว่างโทร — ใช้ในคอมโพเนนต์ที่มี window.orderCallMixin (order-chat/_call-script)
 |   $callNoun     คำนำหน้าเลขที่ของสาย ('ออเดอร์' | 'งาน' | 'สอบถาม' — เลขที่ของสายสอบถามคือชื่อร้าน)
 |   $callIncoming true = มีจอรับสาย (ปุ่มโทรหาร้านของลูกค้าโทรออกอย่างเดียว ไม่ต้องมี)
 |   z-index 100010 = ทับน้อง Eve (99991) และทัวร์สอน (100001) ไม่งั้นบนมือถือกล่องน้อง Eve บังปุ่มรับสาย
 |   $callBlock    true = มีปุ่มบล็อกผู้โทร (คอมโพเนนต์ต้องมี blockAsk, blocking, blockCaller())
--}}
@php
    $callIncoming = $callIncoming ?? true;
    $callBlock = $callBlock ?? false;
@endphp
@if($callIncoming)
<div x-show="call && callPhase === 'incoming'" x-cloak role="alertdialog" aria-label="สายเรียกเข้า" style="z-index:100010" class="fixed inset-0 flex items-end sm:items-center justify-center bg-black/60 p-4">
    <div class="w-full max-w-sm rounded-3xl bg-white dark:bg-gray-900 p-6 text-center shadow-2xl">
        <div class="text-5xl mb-2 animate-pulse">📞</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">สายเรียกเข้าผ่านระบบ · {{ $callNoun }} <span x-text="call && call.order ? call.order.number : ''"></span></div>
        <div class="mt-1 text-xl font-bold text-gray-900 dark:text-gray-100" x-text="call ? call.peer.name : ''"></div>
        <div class="text-sm text-emerald-600 dark:text-emerald-400" x-text="call ? call.peer.role_label : ''"></div>
        <p x-show="call && call.recorded" class="mt-3 rounded-2xl bg-amber-50 dark:bg-amber-500/10 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">🔴 {{ \App\Services\OrderChat\CallRecordingService::NOTICE }} กดรับสายถือว่ารับทราบ</p>
        <p x-show="!rtcOk" class="mt-3 text-sm text-amber-600 dark:text-amber-400">เบราว์เซอร์นี้รับสายไม่ได้ เปิดในแอปหรือ Chrome/Safari รุ่นใหม่</p>
        <p x-show="error" x-text="error" class="mt-3 text-sm text-red-600 dark:text-red-400"></p>
        <div class="mt-6 grid grid-cols-2 gap-3" @if($callBlock) x-show="!blockAsk" @endif>
            <button type="button" @click="declineCall()" class="px-4 py-3 rounded-2xl bg-red-500 hover:bg-red-600 text-white font-semibold">ปฏิเสธ</button>
            <button type="button" @click="acceptCall()" :disabled="!rtcOk || callBusy" class="px-4 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-semibold" x-text="callBusy ? 'กำลังรับ…' : 'รับสาย'">รับสาย</button>
        </div>
        @if($callBlock)
            <button type="button" x-show="!blockAsk" @click="blockAsk = true" class="mt-4 min-h-[44px] px-4 text-sm text-gray-500 dark:text-gray-400 underline">บล็อกคนนี้</button>
            <div x-show="blockAsk" x-cloak class="mt-6">
                <p class="text-sm text-gray-700 dark:text-gray-200">บล็อกแล้วลูกค้าคนนี้จะโทรหาและสั่งของจากร้านคุณไม่ได้ ปลดบล็อกได้ที่หน้า “บล็อก &amp; รายงาน”</p>
                <div class="mt-4 grid grid-cols-2 gap-3">
                    <button type="button" @click="blockAsk = false" class="px-4 py-3 rounded-2xl bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 font-semibold">ไม่บล็อก</button>
                    <button type="button" @click="blockCaller()" :disabled="blocking" class="px-4 py-3 rounded-2xl bg-red-500 hover:bg-red-600 disabled:opacity-50 text-white font-semibold">บล็อก</button>
                </div>
            </div>
        @endif
    </div>
</div>
@endif

<div x-show="call && ['outgoing','connecting','active','ended'].includes(callPhase)" x-cloak role="dialog" aria-label="กำลังโทร" style="z-index:100010" class="fixed inset-0 flex items-center justify-center bg-gradient-to-b from-emerald-900 to-gray-950 p-6">
    <div class="w-full max-w-sm text-center text-white">
        <div class="text-sm text-emerald-200">โทรผ่านระบบ · {{ $callNoun }} <span x-text="call && call.order ? call.order.number : ''"></span></div>
        <div class="mt-6 mx-auto w-24 h-24 rounded-full bg-white/10 flex items-center justify-center text-5xl" :class="callPhase === 'outgoing' ? 'animate-pulse' : ''">📞</div>
        <div class="mt-4 text-2xl font-bold" x-text="call ? call.peer.name : ''"></div>
        <div class="text-emerald-200" x-text="call ? call.peer.role_label : ''"></div>
        <div class="mt-3 text-lg" aria-live="polite" x-text="callStatusText()"></div>
        <p x-show="call && call.recorded && callPhase !== 'ended'" class="mt-4 rounded-2xl bg-white/10 px-3 py-2 text-sm text-amber-100">🔴 {{ \App\Services\OrderChat\CallRecordingService::NOTICE }}</p>
        <div class="mt-10 flex items-center justify-center gap-6" x-show="callPhase !== 'ended'">
            <button type="button" @click="toggleMute()" class="w-16 h-16 rounded-full flex items-center justify-center text-2xl transition" :class="muted ? 'bg-white text-gray-900' : 'bg-white/15 text-white'" :aria-label="muted ? 'เปิดไมค์' : 'ปิดไมค์'">
                <span x-text="muted ? '🔇' : '🎙️'"></span>
            </button>
            <button type="button" @click="hangup()" class="w-20 h-20 rounded-full bg-red-500 hover:bg-red-600 flex items-center justify-center text-3xl shadow-lg" aria-label="วางสาย">✖</button>
        </div>
    </div>
</div>
