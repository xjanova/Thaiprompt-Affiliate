{{--
 | 💬📞 แชท + โทรในระบบระหว่างออเดอร์ (2026-12-20) — ปุ่มบนหน้าออเดอร์ + แผงแชท/โทร
 |
 | ใช้: @include('order-chat._widget', ['chatType' => 'shop'|'fresh-market'|'service', 'chatOrderId' => $order->id])
 | วางได้ที่หน้าออเดอร์ของผู้ซื้อ · ร้าน · ไรเดอร์ — ไม่ใช่ผู้ร่วมห้อง / ออเดอร์ไม่มีห้อง / ปิดระบบ = ไม่แสดงอะไรเลย
 | ?chat=1 ในลิงก์ (มาจากการแจ้งเตือน) = เปิดแผงแชทให้ทันที
 |
 | ข้อมูลทั้งหมดผ่าน JSON /order-chat/* (session + CSRF) · ข้อความผู้ใช้แสดงด้วย x-text เท่านั้น (กัน XSS)
 | โทร = WebRTC ของเบราว์เซอร์ (ไม่มี WebRTC/ไม่ใช่ https = ซ่อนปุ่มโทรเอง) · เสียงไม่ผ่าน server ยกเว้นใช้ TURN
--}}
@php
    $chatUser = auth()->user();
    // คำเรียกในห้อง: งานบริการไม่ใช่ "ออเดอร์"
    $chatIsJob = ($chatType ?? null) === 'service';
    $chatNoun = $chatIsJob ? 'งาน' : 'ออเดอร์';
    $chatBadge = null;
    if ($chatUser && isset($chatType, $chatOrderId) && in_array($chatType, ['shop', 'fresh-market', 'service'], true)) {
        try {
            $chatBadge = app(\App\Services\OrderChat\OrderChatService::class)->badge($chatUser, $chatType, (int) $chatOrderId);
        } catch (\Throwable $e) {
            $chatBadge = null; // ระบบแชทขัดข้อง = ไม่แสดงปุ่ม (หน้าออเดอร์ต้องเปิดได้เสมอ)
        }
    }
@endphp

@if ($chatBadge && $chatBadge['available'])
@php
    $chatCfg = [
        'base' => url('/order-chat/'.$chatType.'/'.(int) $chatOrderId),
        'callsBase' => url('/order-chat/calls'),
        'categoriesUrl' => url('/order-chat/report-categories'),
        'unread' => (int) $chatBadge['unread'],
        'writable' => (bool) $chatBadge['writable'],
        'autoOpen' => request()->boolean('chat'),
    ];
@endphp
<div x-data="orderChatWidget(@js($chatCfg))" @keydown.escape.window="if (open && !call) close()" class="order-chat-widget">
    {{-- ===== การ์ดปุ่มบนหน้าออเดอร์ ===== --}}
    <div data-tour="order-chat.widget.card" class="my-4 rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-gradient-to-r from-emerald-50 to-teal-50 dark:from-emerald-900/30 dark:to-teal-900/30 p-4 flex flex-col sm:flex-row sm:items-center gap-3">
        <div class="flex-1 min-w-0">
            <div class="font-semibold text-gray-900 dark:text-gray-100">💬 แชท &amp; โทรในระบบ</div>
            <div class="text-sm text-gray-600 dark:text-gray-300">
                <span x-show="writable">{{ $chatIsJob ? 'คุยราคาและนัดเวลากับอีกฝ่ายของงานนี้' : 'คุยกับผู้ซื้อ · ร้าน · ไรเดอร์ของออเดอร์นี้' }} ส่งรูป ข้อความเสียง หรือโทรผ่านเน็ต ไม่เสียค่าโทร</span>
                <span x-show="!writable" x-cloak>{{ $chatNoun }}นี้จบแล้ว เปิดดูข้อความเก่าได้อย่างเดียว</span>
            </div>
        </div>
        <button type="button" @click="openPanel()"
                class="relative inline-flex items-center justify-center gap-2 w-full sm:w-auto px-5 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 dark:bg-emerald-500 dark:hover:bg-emerald-600 text-white font-semibold shadow transition">
            <span>เปิดแชท</span>
            <span x-show="unread > 0" x-cloak x-text="unread > 99 ? '99+' : unread"
                  class="min-w-[1.5rem] h-6 px-1.5 rounded-full bg-red-500 text-white text-xs font-bold flex items-center justify-center"></span>
        </button>
    </div>

    <template x-teleport="body">
        <div>
            {{-- ===== สายเรียกเข้า (แม้ยังไม่เปิดแผงแชท) ===== --}}
            <div x-show="call && callPhase === 'incoming'" x-cloak class="fixed inset-0 z-[120] flex items-end sm:items-center justify-center bg-black/60 p-4">
                <div class="w-full max-w-sm rounded-3xl bg-white dark:bg-gray-900 p-6 text-center shadow-2xl">
                    <div class="text-5xl mb-2 animate-pulse">📞</div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">สายเรียกเข้าผ่านระบบ · {{ $chatNoun }} <span x-text="call && call.order ? call.order.number : ''"></span></div>
                    <div class="mt-1 text-xl font-bold text-gray-900 dark:text-gray-100" x-text="call ? call.peer.name : ''"></div>
                    <div class="text-sm text-emerald-600 dark:text-emerald-400" x-text="call ? call.peer.role_label : ''"></div>
                    <p x-show="!rtcOk" class="mt-3 text-sm text-amber-600 dark:text-amber-400">เบราว์เซอร์นี้รับสายไม่ได้ เปิดในแอปหรือ Chrome/Safari รุ่นใหม่</p>
                    <div class="mt-6 grid grid-cols-2 gap-3">
                        <button type="button" @click="declineCall()" class="px-4 py-3 rounded-2xl bg-red-500 hover:bg-red-600 text-white font-semibold">ปฏิเสธ</button>
                        <button type="button" @click="acceptCall()" :disabled="!rtcOk || callBusy" class="px-4 py-3 rounded-2xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-semibold">รับสาย</button>
                    </div>
                </div>
            </div>

            {{-- ===== หน้าจอระหว่างโทร ===== --}}
            <div x-show="call && ['outgoing','connecting','active','ended'].includes(callPhase)" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center bg-gradient-to-b from-emerald-900 to-gray-950 p-6">
                <div class="w-full max-w-sm text-center text-white">
                    <div class="text-sm text-emerald-200">โทรผ่านระบบ · {{ $chatNoun }} <span x-text="call && call.order ? call.order.number : ''"></span></div>
                    <div class="mt-6 mx-auto w-24 h-24 rounded-full bg-white/10 flex items-center justify-center text-5xl" :class="callPhase === 'outgoing' ? 'animate-pulse' : ''">📞</div>
                    <div class="mt-4 text-2xl font-bold" x-text="call ? call.peer.name : ''"></div>
                    <div class="text-emerald-200" x-text="call ? call.peer.role_label : ''"></div>
                    <div class="mt-3 text-lg" x-text="callStatusText()"></div>
                    <div class="mt-10 flex items-center justify-center gap-6" x-show="callPhase !== 'ended'">
                        <button type="button" @click="toggleMute()" class="w-16 h-16 rounded-full flex items-center justify-center text-2xl transition" :class="muted ? 'bg-white text-gray-900' : 'bg-white/15 text-white'" :aria-label="muted ? 'เปิดไมค์' : 'ปิดไมค์'">
                            <span x-text="muted ? '🔇' : '🎙️'"></span>
                        </button>
                        <button type="button" @click="hangup()" class="w-20 h-20 rounded-full bg-red-500 hover:bg-red-600 flex items-center justify-center text-3xl shadow-lg" aria-label="วางสาย">✖</button>
                    </div>
                </div>
            </div>

            {{-- ===== แผงแชท ===== --}}
            <div x-show="open" x-cloak class="fixed inset-0 z-[110] flex justify-end">
                <div class="absolute inset-0 bg-black/40" @click="close()"></div>
                <div class="relative w-full sm:max-w-md h-full flex flex-col bg-white dark:bg-gray-900 shadow-2xl"
                     x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0">
                    {{-- หัว --}}
                    <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-200 dark:border-gray-700">
                        <button type="button" @click="close()" class="w-10 h-10 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 text-gray-700 dark:text-gray-200" aria-label="ปิดแชท">←</button>
                        <div class="flex-1 min-w-0">
                            <div class="font-semibold text-gray-900 dark:text-gray-100 truncate">แชท{{ $chatNoun }} <span x-text="room ? room.order.number : ''"></span></div>
                            <div class="text-xs text-gray-500 dark:text-gray-400 truncate" x-text="participantLine()"></div>
                        </div>
                    </div>

                    {{-- ปุ่มโทรหาแต่ละคน --}}
                    <div x-show="room && room.calls_enabled && rtcOk && callTargets().length" x-cloak class="flex gap-2 px-4 py-2 overflow-x-auto border-b border-gray-100 dark:border-gray-800">
                        <template x-for="p in callTargets()" :key="p.user_id">
                            <button type="button" @click="startCall(p)" :disabled="!p.can_call || callBusy || !!call"
                                    class="shrink-0 inline-flex items-center gap-1.5 px-3 py-2 rounded-full text-sm font-medium bg-emerald-50 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 disabled:opacity-40">
                                <span>📞</span><span x-text="'โทรหา' + p.role_label"></span>
                            </button>
                        </template>
                    </div>

                    {{-- ข้อความ --}}
                    <div id="ocw-list" @scroll.passive="onScroll()" class="flex-1 overflow-y-auto px-3 py-3 space-y-2 bg-gray-50 dark:bg-gray-950">
                        <div x-show="loading" class="py-10 text-center text-gray-500 dark:text-gray-400">กำลังโหลด…</div>
                        <div x-show="loadError" x-cloak class="py-10 text-center">
                            <div class="text-gray-600 dark:text-gray-300" x-text="loadError"></div>
                            <button type="button" @click="loadRoom()" class="mt-3 px-4 py-2 rounded-xl bg-emerald-600 text-white text-sm">ลองใหม่</button>
                        </div>
                        <div x-show="hasMore && !loading" class="text-center">
                            <button type="button" @click="loadOlder()" class="text-sm text-emerald-700 dark:text-emerald-400 hover:underline" x-text="loadingOlder ? 'กำลังโหลด…' : 'ดูข้อความก่อนหน้า'"></button>
                        </div>
                        <div x-show="!loading && !loadError && messages.length === 0" x-cloak class="py-10 text-center text-sm text-gray-500 dark:text-gray-400">
                            ยังไม่มีข้อความ ทักทายกันได้เลย 👋<br>ทุกข้อความเก็บไว้ในระบบ ทีมงานช่วยตรวจสอบได้ถ้ามีปัญหา
                        </div>

                        <template x-for="m in messages" :key="m.id">
                            <div>
                                {{-- ข้อความระบบ / บันทึกการโทร --}}
                                <template x-if="m.type === 'system' || m.type === 'call'">
                                    <div class="text-center">
                                        <span class="inline-block px-3 py-1 rounded-full text-xs bg-gray-200 dark:bg-gray-800 text-gray-600 dark:text-gray-300">
                                            <span x-show="m.type === 'call'">📞 </span><span x-text="(m.type === 'call' && m.sender.name ? m.sender.name + ' · ' : '') + (m.body || '')"></span>
                                            · <span x-text="timeOf(m.created_at)"></span>
                                        </span>
                                    </div>
                                </template>

                                <template x-if="m.type !== 'system' && m.type !== 'call'">
                                    <div class="flex" :class="m.is_mine ? 'justify-end' : 'justify-start'">
                                        <div class="max-w-[80%]">
                                            <div x-show="!m.is_mine" class="text-xs text-gray-500 dark:text-gray-400 mb-0.5 px-1">
                                                <span x-text="m.sender.name"></span> · <span x-text="m.sender.role_label"></span>
                                            </div>
                                            <div class="rounded-2xl px-3 py-2 shadow-sm break-words whitespace-pre-line"
                                                 :class="m.is_mine ? 'bg-emerald-600 text-white rounded-br-md' : 'bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 rounded-bl-md'">
                                                <template x-if="m.type === 'image'">
                                                    <div>
                                                        <template x-if="m.media && m.media.url">
                                                            <a :href="m.media.url" target="_blank" rel="noopener">
                                                                <img :src="m.media.url" x-on:error="mediaFailed()" alt="รูปในแชท" loading="lazy" class="rounded-xl max-h-64 w-auto bg-gray-100 dark:bg-gray-700">
                                                            </a>
                                                        </template>
                                                        <div x-show="!m.media || !m.media.url" class="text-sm italic opacity-80">รูปนี้ถูกลบตามระยะเวลาเก็บไฟล์แล้ว</div>
                                                    </div>
                                                </template>
                                                <template x-if="m.type === 'voice'">
                                                    <div>
                                                        <template x-if="m.media && m.media.url">
                                                            <audio :src="m.media.url" controls preload="none" x-on:error="mediaFailed()" class="max-w-[240px] h-10"></audio>
                                                        </template>
                                                        <div x-show="!m.media || !m.media.url" class="text-sm italic opacity-80">ข้อความเสียงนี้ถูกลบตามระยะเวลาเก็บไฟล์แล้ว</div>
                                                        <div class="text-xs opacity-75 mt-0.5" x-text="'🎤 ' + secondsLabel(m.media ? m.media.duration_ms : 0)"></div>
                                                    </div>
                                                </template>
                                                <template x-if="m.type === 'location' && m.location">
                                                    <a :href="m.location.maps_url" target="_blank" rel="noopener" class="underline font-medium">📍 เปิดตำแหน่งในแผนที่</a>
                                                </template>
                                                <div x-show="m.body && m.type !== 'voice'" x-text="m.body" :class="m.type === 'image' ? 'mt-1 text-sm' : ''"></div>
                                            </div>
                                            <div class="flex items-center gap-2 mt-0.5 px-1 text-[11px] text-gray-400 dark:text-gray-500" :class="m.is_mine ? 'justify-end' : 'justify-start'">
                                                <span x-text="timeOf(m.created_at)"></span>
                                                <span x-show="m.is_mine && m.read" class="text-emerald-600 dark:text-emerald-400">อ่านแล้ว</span>
                                                <button type="button" x-show="!m.is_mine && m.sender.user_id" @click="openReport(m)" class="hover:text-red-500">รายงาน</button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>

                    {{-- แจ้งข้อผิดพลาด --}}
                    <div x-show="error" x-cloak class="px-4 py-2 text-sm bg-red-50 dark:bg-red-900/30 text-red-700 dark:text-red-300 flex items-center gap-2">
                        <span class="flex-1" x-text="error"></span>
                        <button type="button" @click="error = ''" class="font-bold" aria-label="ปิด">×</button>
                    </div>

                    <div x-show="notice" x-cloak class="px-4 py-2 text-sm bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-300" x-text="notice"></div>

                    {{-- ห้องปิดแล้ว --}}
                    <div x-show="room && !room.writable" x-cloak class="px-4 py-3 text-sm text-center bg-gray-100 dark:bg-gray-800 text-gray-600 dark:text-gray-300 border-t border-gray-200 dark:border-gray-700">
                        {{ $chatNoun }}นี้จบแล้ว ห้องแชทเป็นแบบอ่านอย่างเดียว
                    </div>

                    {{-- ช่องพิมพ์ --}}
                    <div x-show="room && room.writable" x-cloak class="border-t border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 pb-[env(safe-area-inset-bottom)]">
                        <div x-show="quickOpen && room && room.quick_replies.length" class="flex gap-2 px-3 pt-2 overflow-x-auto">
                            <template x-for="q in (room ? room.quick_replies : [])" :key="q">
                                <button type="button" @click="sendQuick(q)" class="shrink-0 px-3 py-1.5 rounded-full text-sm bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-200 dark:hover:bg-gray-700" x-text="q"></button>
                            </template>
                        </div>

                        {{-- กำลังอัดเสียง --}}
                        <div x-show="recording" x-cloak class="flex items-center gap-3 px-4 py-3">
                            <span class="w-3 h-3 rounded-full bg-red-500 animate-pulse"></span>
                            <span class="flex-1 text-sm text-gray-700 dark:text-gray-200">กำลังอัดเสียง <span x-text="recSeconds"></span>/<span x-text="room ? room.limits.max_voice_seconds : 60"></span> วินาที</span>
                            <button type="button" @click="cancelRecording()" class="px-3 py-2 rounded-xl text-sm bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200">ยกเลิก</button>
                            <button type="button" @click="finishRecording()" class="px-4 py-2 rounded-xl text-sm bg-emerald-600 text-white font-semibold">ส่ง</button>
                        </div>

                        <form x-show="!recording" @submit.prevent="sendText()" class="flex items-end gap-1.5 px-2 py-2">
                            <button type="button" @click="quickOpen = !quickOpen" class="w-10 h-10 shrink-0 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 text-lg" aria-label="ข้อความด่วน">⚡</button>
                            <button type="button" @click="document.getElementById('ocw-photo').click()" :disabled="sending" class="w-10 h-10 shrink-0 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 text-lg" aria-label="ส่งรูป">📷</button>
                            <button type="button" @click="sendLocation()" :disabled="sending" class="w-10 h-10 shrink-0 rounded-full hover:bg-gray-100 dark:hover:bg-gray-800 text-lg" aria-label="ส่งตำแหน่ง">📍</button>
                            <input type="file" id="ocw-photo" accept="image/*" class="hidden" @change="sendPhoto($event)">
                            <textarea x-model="text" rows="1" :maxlength="room ? room.limits.max_text_length : 1000"
                                      @keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); sendText(); }"
                                      placeholder="พิมพ์ข้อความ…"
                                      class="flex-1 min-w-0 resize-none max-h-32 rounded-2xl border border-gray-300 dark:border-gray-600 bg-gray-50 dark:bg-gray-800 text-gray-900 dark:text-gray-100 px-3 py-2 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"></textarea>
                            <button type="button" x-show="!text.trim() && recOk" @click="startRecording()" :disabled="sending" class="w-11 h-11 shrink-0 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white text-lg" aria-label="อัดข้อความเสียง">🎤</button>
                            <button type="submit" x-show="text.trim() || !recOk" :disabled="sending || !text.trim()" class="w-11 h-11 shrink-0 rounded-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-lg" aria-label="ส่ง">➤</button>
                        </form>
                    </div>
                </div>

                {{-- รายงานข้อความ --}}
                <div x-show="report" x-cloak class="absolute inset-0 z-10 flex items-end sm:items-center justify-center bg-black/50 p-4">
                    <div class="w-full max-w-md rounded-2xl bg-white dark:bg-gray-900 p-5 shadow-xl" @click.outside="report = null">
                        <div class="font-semibold text-gray-900 dark:text-gray-100">รายงานข้อความนี้</div>
                        <div class="mt-1 text-sm text-gray-500 dark:text-gray-400 line-clamp-2" x-text="report ? (report.message.body || 'ไฟล์แนบ') : ''"></div>
                        <select x-model="reportCategory"
                                class="mt-3 w-full rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100">
                            <option value="">— เลือกเหตุผล —</option>
                            <template x-for="c in (report ? report.categories : [])" :key="c.key">
                                <option :value="c.key" x-text="c.label"></option>
                            </template>
                        </select>
                        <textarea x-model="reportDetail" rows="2" maxlength="500" placeholder="รายละเอียดเพิ่มเติม (ไม่บังคับ)"
                                  class="mt-2 w-full rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100"></textarea>
                        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" x-model="reportBlock" class="rounded"> บล็อกคนนี้ด้วย (ยังแชทเรื่องส่งของได้ แต่โทรหากันไม่ได้)
                        </label>
                        <div class="mt-4 flex gap-2 justify-end">
                            <button type="button" @click="report = null" class="px-4 py-2 rounded-xl bg-gray-100 dark:bg-gray-800 text-gray-700 dark:text-gray-200">ยกเลิก</button>
                            <button type="button" @click="submitReport()" :disabled="!report || !reportCategory || sending" class="px-4 py-2 rounded-xl bg-red-500 hover:bg-red-600 disabled:opacity-50 text-white font-semibold">ส่งรายงาน</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>

@once
@include('order-chat._rtc-script')
<script>
/**
 * 💬📞 คอมโพเนนต์ Alpine ของแชท/โทรออเดอร์ (หน้าเว็บ) — ดูคำอธิบายบนหัวไฟล์ order-chat/_widget.blade.php
 */
window.orderChatWidget = function (cfg) {
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    /** เรียก API → { ok, status, data, code, message } (ไม่ throw) */
    function api(method, url, body) {
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf };
        var opts = { method: method, headers: headers, credentials: 'same-origin' };
        if (body instanceof FormData) {
            opts.body = body;
        } else if (body !== undefined) {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(url, opts).then(function (res) {
            if (res.status === 304) {
                return { ok: true, status: 304, data: null, etag: res.headers.get('ETag') };
            }
            return res.json().catch(function () { return {}; }).then(function (json) {
                return {
                    ok: res.ok && json.success !== false,
                    status: res.status,
                    data: json.data,
                    code: json.code || null,
                    message: json.message || (res.status === 419 ? 'หน้าเว็บหมดอายุ รีเฟรชหน้าแล้วลองใหม่นะ' : 'เกิดข้อผิดพลาด ลองใหม่อีกครั้งนะ'),
                    etag: res.headers.get('ETag'),
                };
            });
        }).catch(function () {
            return { ok: false, status: 0, data: null, code: 'NETWORK', message: 'เชื่อมต่อไม่ได้ ตรวจสอบอินเทอร์เน็ตแล้วลองใหม่นะ' };
        });
    }

    function uuid() {
        if (window.crypto && crypto.randomUUID) {
            return crypto.randomUUID();
        }
        return 'w' + Date.now().toString(36) + Math.random().toString(36).slice(2, 12);
    }

    return {
        unread: cfg.unread || 0,
        writable: cfg.writable,
        open: false,
        loading: false,
        loadError: '',
        loadingOlder: false,
        room: null,
        messages: [],
        hasMore: false,
        etag: null,
        text: '',
        sending: false,
        error: '',
        quickOpen: false,
        lastReadSent: 0,
        mediaRetryAt: 0,
        // อัดเสียง
        recOk: !!(window.OrderChatRecorder && window.OrderChatRecorder.supported()),
        recording: false,
        recSeconds: 0,
        recorder: null,
        // โทร
        rtcOk: !!(window.OrderChatPeer && window.OrderChatPeer.supported()),
        call: null,
        callPhase: 'idle',
        callBusy: false,
        muted: false,
        peer: null,
        candidateAfter: 0,
        outbox: [],
        outboxTimer: null,
        callTimer: null,
        clock: 0,
        tick: null,
        // รายงาน
        report: null,
        reportDetail: '',
        reportBlock: false,
        reportCategory: '',
        notice: '',
        noticeTimer: null,
        // ตัวจับเวลา
        roomTimer: null,
        badgeTimer: null,

        init: function () {
            var self = this;
            this.badgeTimer = setInterval(function () { self.pollBadge(); }, 15000);
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) {
                    self.open ? self.pollRoom() : self.pollBadge();
                }
            });
            window.addEventListener('pagehide', function () {
                if (self.call && self.callPhase !== 'ended') {
                    navigator.sendBeacon && navigator.sendBeacon(cfg.callsBase + '/' + self.call.id + '/hangup', new Blob([JSON.stringify({ _token: csrf })], { type: 'application/json' }));
                }
            });
            if (cfg.autoOpen) {
                this.openPanel();
            } else {
                this.pollBadge();
            }
        },

        // =====================================================
        // แผงแชท
        // =====================================================

        openPanel: function () {
            this.open = true;
            document.documentElement.classList.add('overflow-hidden');
            this.loadRoom();
        },

        close: function () {
            this.open = false;
            document.documentElement.classList.remove('overflow-hidden');
            if (this.recording) {
                this.cancelRecording();
            }
            clearInterval(this.roomTimer);
            this.roomTimer = null;
        },

        loadRoom: function () {
            var self = this;
            this.loading = !this.room;
            this.loadError = '';
            return api('GET', cfg.base).then(function (r) {
                self.loading = false;
                if (!r.ok) {
                    self.loadError = r.message;
                    return;
                }
                self.room = r.data;
                self.writable = r.data.writable;
                self.messages = r.data.messages || [];
                self.hasMore = !!r.data.has_more;
                self.unread = 0;
                self.etag = null;
                self.handleActiveCall(r.data.active_call);
                self.scrollBottom();
                self.markRead();
                clearInterval(self.roomTimer);
                self.roomTimer = setInterval(function () { self.pollRoom(); }, Math.max(2000, r.data.poll_ms || 3000));
            });
        },

        lastId: function () {
            return this.messages.length ? this.messages[this.messages.length - 1].id : 0;
        },

        pollRoom: function () {
            var self = this;
            if (!this.open || !this.room || document.hidden) {
                return;
            }
            var url = cfg.base + '/poll?after_id=' + this.lastId() + '&candidate_after=' + this.candidateAfter;
            var headers = this.etag ? { 'If-None-Match': this.etag } : {};
            fetch(url, { headers: Object.assign({ 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, headers), credentials: 'same-origin' })
                .then(function (res) {
                    if (res.status === 304) {
                        return null;
                    }
                    self.etag = res.headers.get('ETag');
                    return res.json().then(function (j) { return { status: res.status, json: j }; });
                })
                .then(function (r) {
                    if (!r) {
                        return;
                    }
                    if (r.status === 404 || r.status === 503) {
                        self.room = Object.assign({}, self.room, { writable: false, calls_enabled: false });
                        return;
                    }
                    if (!r.json || !r.json.success) {
                        return;
                    }
                    var d = r.json.data;
                    var nearBottom = self.isNearBottom();
                    self.mergeMessages(d.messages || []);
                    self.applyReads(d.reads || []);
                    self.room.writable = d.writable;
                    self.room.calls_enabled = d.calls_enabled;
                    self.writable = d.writable;
                    // สายที่ได้มาพร้อม poll ใช้แค่เปิดจอสายเข้า — ระหว่างโทรมีตัวโพลสายของตัวเอง
                    if (!self.call) {
                        self.handleActiveCall(d.active_call);
                    }
                    if ((d.messages || []).length) {
                        if (nearBottom) {
                            self.scrollBottom();
                        }
                        self.markRead();
                    }
                })
                .catch(function () { /* เน็ตสะดุด — รอบหน้าลองใหม่ */ });
        },

        pollBadge: function () {
            var self = this;
            if (this.open || document.hidden) {
                return;
            }
            api('GET', cfg.base + '/badge').then(function (r) {
                if (!r.ok || !r.data) {
                    return;
                }
                self.unread = r.data.unread || 0;
                self.writable = r.data.writable;
                if (!self.call && r.data.incoming_call) {
                    self.handleActiveCall(r.data.incoming_call);
                }
            });
        },

        mergeMessages: function (list) {
            var known = {};
            this.messages.forEach(function (m) { known[m.id] = true; });
            var added = list.filter(function (m) { return !known[m.id]; });
            if (added.length) {
                this.messages = this.messages.concat(added).sort(function (a, b) { return a.id - b.id; });
            }
        },

        applyReads: function (reads) {
            var maxRead = 0;
            reads.forEach(function (r) { maxRead = Math.max(maxRead, r.last_read_message_id || 0); });
            this.messages.forEach(function (m) {
                if (m.is_mine && maxRead >= m.id) {
                    m.read = true;
                }
            });
        },

        markRead: function () {
            var last = this.lastId();
            if (!last || last <= this.lastReadSent) {
                return;
            }
            this.lastReadSent = last;
            api('POST', cfg.base + '/read', { last_message_id: last });
        },

        loadOlder: function () {
            var self = this;
            if (this.loadingOlder || !this.messages.length) {
                return;
            }
            this.loadingOlder = true;
            var list = this.listEl();
            var before = list.scrollHeight;
            api('GET', cfg.base + '/messages?before_id=' + this.messages[0].id).then(function (r) {
                self.loadingOlder = false;
                if (!r.ok) {
                    return;
                }
                self.messages = (r.data.messages || []).concat(self.messages);
                self.hasMore = !!r.data.has_more;
                self.$nextTick(function () { list.scrollTop = list.scrollHeight - before; });
            });
        },

        onScroll: function () {
            if (this.hasMore && this.listEl().scrollTop < 40) {
                this.loadOlder();
            }
        },

        /** อยู่ใน x-teleport — ใช้ id แทน $refs */
        listEl: function () {
            return document.getElementById('ocw-list');
        },

        isNearBottom: function () {
            var el = this.listEl();
            return !el || el.scrollHeight - el.scrollTop - el.clientHeight < 120;
        },

        scrollBottom: function () {
            var self = this;
            this.$nextTick(function () {
                var el = self.listEl();
                if (el) {
                    el.scrollTop = el.scrollHeight;
                }
            });
        },

        /** ลิงก์รูป/เสียงหมดอายุ (เปิดหน้าทิ้งไว้นาน) → โหลดห้องใหม่ได้ลิงก์ใหม่ (ไม่เกินนาทีละครั้ง) */
        mediaFailed: function () {
            if (Date.now() - this.mediaRetryAt < 60000) {
                return;
            }
            this.mediaRetryAt = Date.now();
            this.loadRoom();
        },

        // =====================================================
        // ส่งข้อความ
        // =====================================================

        post: function (payload, file, fileName) {
            var self = this;
            var body;
            if (file) {
                body = new FormData();
                Object.keys(payload).forEach(function (k) {
                    if (payload[k] !== null && payload[k] !== undefined) {
                        body.append(k, payload[k]);
                    }
                });
                body.append('file', file, fileName || 'file');
            } else {
                body = payload;
            }
            this.sending = true;
            this.error = '';
            return api('POST', cfg.base + '/messages', body).then(function (r) {
                self.sending = false;
                if (!r.ok) {
                    self.error = r.message;
                    if (r.code === 'ORDER_CHAT_READ_ONLY' && self.room) {
                        self.room.writable = false;
                    }
                    return false;
                }
                self.mergeMessages([r.data]);
                self.scrollBottom();
                self.lastReadSent = Math.max(self.lastReadSent, r.data.id);
                return true;
            });
        },

        sendText: function () {
            var self = this;
            var body = this.text.trim();
            if (!body || this.sending) {
                return;
            }
            this.post({ type: 'text', body: body, client_uuid: uuid() }).then(function (ok) {
                if (ok) {
                    self.text = '';
                }
            });
        },

        sendQuick: function (q) {
            this.quickOpen = false;
            this.post({ type: 'quick', body: q, client_uuid: uuid() });
        },

        sendLocation: function () {
            var self = this;
            if (!navigator.geolocation) {
                this.error = 'เครื่องนี้ส่งตำแหน่งไม่ได้';
                return;
            }
            this.sending = true;
            navigator.geolocation.getCurrentPosition(function (pos) {
                self.sending = false;
                self.post({ type: 'location', latitude: pos.coords.latitude, longitude: pos.coords.longitude, client_uuid: uuid() });
            }, function () {
                self.sending = false;
                self.error = 'อ่านตำแหน่งไม่ได้ อนุญาตสิทธิ์ตำแหน่งในเบราว์เซอร์แล้วลองใหม่นะ';
            }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 30000 });
        },

        /** ย่อรูปก่อนส่ง (ด้านยาวสุด 1600px · JPEG) — ย่อไม่ได้ (เช่น HEIC) = ส่งไฟล์เดิม */
        sendPhoto: function (e) {
            var self = this;
            var file = e.target.files && e.target.files[0];
            e.target.value = '';
            if (!file) {
                return;
            }
            var maxKb = this.room ? this.room.limits.max_image_kb : 8192;
            this.shrink(file).then(function (out) {
                if (out.size > maxKb * 1024) {
                    self.error = 'รูปใหญ่เกินไป (สูงสุด ' + Math.round(maxKb / 1024) + ' MB)';
                    return;
                }
                self.post({ type: 'image', client_uuid: uuid() }, out, out.name || 'photo.jpg');
            });
        },

        shrink: function (file) {
            if (!window.createImageBitmap || !/^image\/(jpeg|png|webp)$/.test(file.type)) {
                return Promise.resolve(file);
            }
            return createImageBitmap(file).then(function (bmp) {
                var scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                if (scale === 1 && file.size < 900 * 1024) {
                    return file;
                }
                var canvas = document.createElement('canvas');
                canvas.width = Math.round(bmp.width * scale);
                canvas.height = Math.round(bmp.height * scale);
                canvas.getContext('2d').drawImage(bmp, 0, 0, canvas.width, canvas.height);
                return new Promise(function (resolve) {
                    canvas.toBlob(function (blob) {
                        resolve(blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file);
                    }, 'image/jpeg', 0.85);
                });
            }).catch(function () { return file; });
        },

        // ---------- ข้อความเสียง ----------
        startRecording: function () {
            var self = this;
            if (!this.recOk || this.recording) {
                return;
            }
            var max = this.room ? this.room.limits.max_voice_seconds : 60;
            this.recorder = new window.OrderChatRecorder();
            this.recSeconds = 0;
            this.recorder.start(max, function (s) { self.recSeconds = s; }, function () { self.finishRecording(); })
                .then(function () { self.recording = true; })
                .catch(function () {
                    self.recorder = null;
                    self.error = 'เปิดไมโครโฟนไม่ได้ อนุญาตสิทธิ์ไมโครโฟนในเบราว์เซอร์แล้วลองใหม่นะ';
                });
        },

        finishRecording: function () {
            var self = this;
            if (!this.recorder || !this.recording) {
                return;
            }
            var rec = this.recorder;
            this.recorder = null;
            this.recording = false;
            rec.stop().then(function (out) {
                if (!out || out.durationMs < 800) {
                    self.error = 'ข้อความเสียงสั้นเกินไป กดค้างพูดให้นานขึ้นอีกนิดนะ';
                    return;
                }
                var max = (self.room ? self.room.limits.max_voice_seconds : 60) * 1000;
                self.post({ type: 'voice', duration_ms: Math.min(out.durationMs, max), client_uuid: uuid() }, out.blob, 'voice.' + out.ext);
            });
        },

        cancelRecording: function () {
            if (this.recorder) {
                this.recorder.cancel();
            }
            this.recorder = null;
            this.recording = false;
        },

        // ---------- รายงาน ----------
        openReport: function (m) {
            var self = this;
            this.reportDetail = '';
            this.reportBlock = false;
            api('GET', cfg.categoriesUrl + '?role=' + encodeURIComponent(m.sender.role)).then(function (r) {
                var cats = (r.ok && r.data && r.data.categories) || [];
                // หมวดอาจมาเป็น {key: label} หรือ [{key,label}]
                var list = Array.isArray(cats) ? cats.map(function (c) { return typeof c === 'string' ? { key: c, label: c } : { key: c.key || c.value, label: c.label || c.name || c.key }; })
                    : Object.keys(cats).map(function (k) { return { key: k, label: typeof cats[k] === 'string' ? cats[k] : (cats[k].label || k) }; });
                self.reportCategory = '';
                self.report = { message: m, categories: list };
            });
        },

        submitReport: function () {
            var self = this;
            if (!this.report || !this.reportCategory) {
                return;
            }
            this.sending = true;
            api('POST', cfg.base + '/messages/' + this.report.message.id + '/report', {
                category: this.reportCategory,
                detail: this.reportDetail || null,
                also_block: this.reportBlock,
            }).then(function (r) {
                self.sending = false;
                if (!r.ok) {
                    self.error = r.message;
                    return;
                }
                self.report = null;
                self.error = '';
                self.flash(r.message || 'ส่งรายงานแล้ว');
                if (self.reportBlock) {
                    self.loadRoom();
                }
            });
        },

        // =====================================================
        // โทร
        // =====================================================

        callTargets: function () {
            if (!this.room) {
                return [];
            }
            return this.room.participants.filter(function (p) { return !p.is_me; });
        },

        participantLine: function () {
            if (!this.room) {
                return '';
            }
            return this.room.participants.map(function (p) { return p.role_label + (p.is_me ? ' (คุณ)' : ': ' + p.name); }).join(' · ');
        },

        /** สายจากเซิร์ฟเวอร์ (poll/badge) — สายเรียกเข้าหาฉัน = เปิดจอรับสาย */
        handleActiveCall: function (c) {
            if (!c || this.call) {
                return;
            }
            if (c.status === 'ringing' && !c.is_caller) {
                this.call = c;
                this.callPhase = 'incoming';
                this.startCallPoll();
            }
        },

        ice: function () {
            return api('GET', cfg.base + '/ice-servers').then(function (r) {
                return r.ok && r.data ? r.data.ice_servers : [];
            });
        },

        makePeer: function (iceServers) {
            var self = this;
            this.peer = new window.OrderChatPeer(iceServers, {
                onCandidate: function (c) { self.queueCandidate(c); },
                onState: function (state) {
                    if (state === 'connected' && self.call && self.callPhase !== 'ended') {
                        self.callPhase = 'active';
                        if (!self.clock) {
                            self.clock = Date.now();
                        }
                    }
                    if (state === 'failed' && self.call && self.callPhase !== 'ended') {
                        self.endCall('failed');
                    }
                },
            });
        },

        startCall: function (p) {
            var self = this;
            if (!this.rtcOk || this.call || this.callBusy || !p.can_call) {
                return;
            }
            this.callBusy = true;
            this.error = '';
            this.ice().then(function (servers) {
                self.makePeer(servers);
                return self.peer.openMic();
            }).then(function () {
                return self.peer.createOffer();
            }).then(function (sdp) {
                return api('POST', cfg.base + '/calls', { callee_user_id: p.user_id, offer_sdp: sdp });
            }).then(function (r) {
                self.callBusy = false;
                if (!r.ok) {
                    self.cleanupCall();
                    self.error = r.message;
                    return;
                }
                self.call = r.data;
                self.callPhase = 'outgoing';
                self.flushCandidates();
                self.startCallPoll();
            }).catch(function () {
                self.callBusy = false;
                self.cleanupCall();
                self.error = 'เปิดไมโครโฟนไม่ได้ อนุญาตสิทธิ์ไมโครโฟนในเบราว์เซอร์แล้วลองใหม่นะ';
            });
        },

        acceptCall: function () {
            var self = this;
            if (!this.call || this.callBusy || !this.call.offer_sdp) {
                return;
            }
            this.callBusy = true;
            var callId = this.call.id;
            this.ice().then(function (servers) {
                self.makePeer(servers);
                return self.peer.openMic();
            }).then(function () {
                return self.peer.acceptOffer(self.call.offer_sdp);
            }).then(function (answer) {
                return api('POST', cfg.callsBase + '/' + callId + '/accept', { answer_sdp: answer });
            }).then(function (r) {
                self.callBusy = false;
                if (!r.ok) {
                    self.error = r.message;
                    self.cleanupCall();
                    return;
                }
                self.call = r.data;
                self.callPhase = 'connecting';
                self.flushCandidates();
            }).catch(function () {
                self.callBusy = false;
                self.error = 'เปิดไมโครโฟนไม่ได้ อนุญาตสิทธิ์ไมโครโฟนในเบราว์เซอร์แล้วลองใหม่นะ';
                api('POST', cfg.callsBase + '/' + callId + '/hangup', { reason: 'failed' });
                self.cleanupCall();
            });
        },

        declineCall: function () {
            if (this.call) {
                api('POST', cfg.callsBase + '/' + this.call.id + '/decline');
            }
            this.cleanupCall();
        },

        hangup: function () {
            this.endCall('hangup');
        },

        endCall: function (reason) {
            var self = this;
            if (!this.call) {
                return;
            }
            var id = this.call.id;
            this.callPhase = 'ended';
            api('POST', cfg.callsBase + '/' + id + '/hangup', { reason: reason === 'failed' ? 'failed' : 'hangup' });
            if (this.peer) {
                this.peer.close();
                this.peer = null;
            }
            setTimeout(function () { self.cleanupCall(); if (self.open) { self.pollRoom(); } }, 1500);
        },

        toggleMute: function () {
            this.muted = !this.muted;
            if (this.peer) {
                this.peer.setMuted(this.muted);
            }
        },

        queueCandidate: function (c) {
            var self = this;
            this.outbox.push(c);
            if (this.call && !this.outboxTimer) {
                this.outboxTimer = setTimeout(function () { self.flushCandidates(); }, 250);
            }
        },

        flushCandidates: function () {
            var self = this;
            clearTimeout(this.outboxTimer);
            this.outboxTimer = null;
            if (!this.call || !this.outbox.length) {
                return;
            }
            var batch = this.outbox.splice(0, 20);
            api('POST', cfg.callsBase + '/' + this.call.id + '/candidates', { candidates: batch }).then(function () {
                if (self.outbox.length) {
                    self.flushCandidates();
                }
            });
        },

        startCallPoll: function () {
            var self = this;
            clearInterval(this.callTimer);
            var ms = (this.call && this.call.poll_ms) || 1500;
            this.callTimer = setInterval(function () { self.pollCall(); }, ms);
            clearInterval(this.tick);
            this.tick = setInterval(function () { self.__t = Date.now(); }, 1000);
        },

        pollCall: function () {
            var self = this;
            if (!this.call || this.callPhase === 'ended') {
                return;
            }
            var id = this.call.id;
            api('GET', cfg.callsBase + '/' + id + '?candidate_after=' + this.candidateAfter).then(function (r) {
                if (!self.call || self.call.id !== id) {
                    return;
                }
                if (!r.ok) {
                    if (r.status === 404 || r.status === 409) {
                        self.cleanupCall();
                    }
                    return;
                }
                var c = r.data;
                var offer = self.call.offer_sdp;
                self.call = Object.assign({}, c, { offer_sdp: c.offer_sdp || offer });
                if (['ended', 'declined', 'missed', 'cancelled', 'failed'].indexOf(c.status) !== -1) {
                    self.callPhase = 'ended';
                    if (self.peer) {
                        self.peer.close();
                        self.peer = null;
                    }
                    setTimeout(function () { self.cleanupCall(); if (self.open) { self.pollRoom(); } }, 2000);
                    return;
                }
                if (self.peer && c.answer_sdp && self.call.is_caller) {
                    self.peer.setAnswer(c.answer_sdp).then(function () {
                        if (self.callPhase === 'outgoing') {
                            self.callPhase = 'connecting';
                        }
                    }).catch(function () { self.endCall('failed'); });
                }
                if (c.candidates && c.candidates.length) {
                    self.candidateAfter = c.candidates[c.candidates.length - 1].id;
                    if (self.peer) {
                        self.peer.addRemoteCandidates(c.candidates.map(function (x) { return x.candidate; }));
                    }
                }
            });
        },

        cleanupCall: function () {
            clearInterval(this.callTimer);
            clearInterval(this.tick);
            clearTimeout(this.outboxTimer);
            this.callTimer = null;
            this.tick = null;
            this.outboxTimer = null;
            this.outbox = [];
            if (this.peer) {
                this.peer.close();
                this.peer = null;
            }
            this.call = null;
            this.callPhase = 'idle';
            this.candidateAfter = 0;
            this.muted = false;
            this.clock = 0;
        },

        callStatusText: function () {
            void this.__t;
            if (!this.call) {
                return '';
            }
            if (this.callPhase === 'outgoing') {
                return 'กำลังเรียกสาย…';
            }
            if (this.callPhase === 'connecting') {
                return 'กำลังเชื่อมต่อ…';
            }
            if (this.callPhase === 'ended') {
                return this.call.status_text || 'วางสายแล้ว';
            }
            if (this.callPhase === 'active' && this.clock) {
                var s = Math.floor((Date.now() - this.clock) / 1000);
                return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
            }
            return '';
        },

        // =====================================================
        // แสดงผล
        // =====================================================

        timeOf: function (iso) {
            if (!iso) {
                return '';
            }
            var d = new Date(iso);
            return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
        },

        flash: function (msg) {
            var self = this;
            this.notice = msg;
            clearTimeout(this.noticeTimer);
            this.noticeTimer = setTimeout(function () { self.notice = ''; }, 4000);
        },

        secondsLabel: function (ms) {
            var s = Math.round((ms || 0) / 1000);
            return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        },

        __t: 0,
    };
};
</script>
@endonce
@endif
