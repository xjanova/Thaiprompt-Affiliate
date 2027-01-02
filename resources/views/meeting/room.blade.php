{{--
 | ห้องประชุมไทยพร้อม (2026-12-30) — หน้าเดียวตั้งแต่เตรียมกล้อง รอหัวห้อง ไปจนอยู่ในห้อง
 | ตัวทำงาน: resources/js/meeting/room.js · หน้าตา 3 ธีม: resources/css/meeting.css
--}}
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a1530">
    <title>{{ $room->title }} · ห้องประชุมไทยพร้อม</title>
    <meta property="og:title" content="ห้องประชุม {{ $room->title }}">
    <meta property="og:description" content="กดเพื่อเข้าประชุมออนไลน์กับไทยพร้อม">
    <link rel="icon" href="{{ asset('images/brand/favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Anuphan:wght@400;500;600;700&family=Trirong:wght@500;600;700&display=swap" rel="stylesheet">
    <script>window.__meeting = {{ Js::from($boot + ['csrf' => csrf_token()]) }};</script>
    @vite(['resources/css/app.css', 'resources/css/meeting.css', 'resources/js/meeting/room.js'])
</head>
<body>
<div class="mt-root" x-data="meetingRoom" :class="calm && phase === 'room' && 'is-calm'" :data-theme="theme" data-theme="{{ $room->theme }}" @keydown.window="keys($event)">
    <div class="mt-bg" data-part="scene"></div>
    <div class="mt-sparks" aria-hidden="true">@for ($i = 0; $i < 14; $i++)<i></i>@endfor</div>
    <div class="mt-wave" data-part="wave" aria-hidden="true"></div>
    <div data-part="audio" class="hidden"></div>

    {{-- ── คลิปโลโก้หน้าห้อง (เล่นก่อนหน้าเตรียมตัว) ── --}}
    @unless ($boot['ended'])
        <div class="mt-intro" data-part="intro" x-show="intro" x-transition:leave.opacity.duration.600ms role="dialog" aria-label="คลิปต้อนรับห้องประชุมไทยพร้อม">
            <video playsinline preload="auto" disablepictureinpicture></video>
            <div class="mt-intro-btns">
                <button type="button" class="mt-act" x-show="introMuted" x-cloak @click="introSound()"><span class="w-4 h-4 inline-block">@include('meeting._icon', ['name' => 'sound'])</span><span>เปิดเสียง</span></button>
                <button type="button" class="mt-act" @click="endIntro()">ข้าม</button>
            </div>
        </div>
        <script>
            // ตัดสินก่อนวาดหน้า: เคยดูแล้วในแท็บนี้ หรือตั้งเครื่องให้ลดการเคลื่อนไหว = ไม่เล่น
            (() => {
                const box = document.querySelector('[data-part=intro]');
                let seen = matchMedia('(prefers-reduced-motion: reduce)').matches;
                try { seen = seen || !!sessionStorage.getItem('mt-intro' + window.__meeting.base); } catch { /* อ่านไม่ได้ = เล่นตามปกติ */ }
                if (seen) box.remove();
                else box.querySelector('video').src = matchMedia('(max-aspect-ratio: 1/1)').matches ? '/images/meeting/intro-tall.mp4' : '/images/meeting/intro.mp4';
            })();
        </script>
    @endunless

    {{-- ── แถบบน ── --}}
    <header class="mt-top">
        <div class="mt-brand">
            <img :src="theme === 'market' ? '/images/brand/thaiprompt-logo-light.webp' : '/images/brand/thaiprompt-logo-dark.webp'" src="/images/brand/thaiprompt-logo-{{ $room->theme === 'market' ? 'light' : 'dark' }}.webp" alt="Thaiprompt">
            <h1 class="mt-title" x-text="state.title">{{ $room->title }}</h1>
        </div>
        <div class="mt-spacer"></div>
        {{-- กิจกรรมที่กำลังเดินอยู่: ทุกคนเห็น · มือถือลงไปเป็นแถวของตัวเอง --}}
        <template x-if="phase === 'room' && (state.timer || state.poll)">
            <div class="mt-live">
                <button type="button" class="mt-chip mt-time" x-show="state.timer" :class="timerLevel" :disabled="!moderator" @click="openActivities('timer')" aria-label="เวลาพูดที่เหลือ">
                    <span class="w-4 h-4">@include('meeting._icon', ['name' => 'clock'])</span><b role="timer" x-text="timerText"></b><span class="who" x-text="(state.timer?.who || '') + (state.timer && state.timer?.left !== null ? ' พักอยู่' : '')"></span>
                </button>
                <button type="button" class="mt-chip" x-show="state.poll" @click="openPanel('poll')" :aria-expanded="panel === 'poll'">
                    <span class="w-4 h-4">@include('meeting._icon', ['name' => 'poll'])</span><span x-text="state.poll?.open ? (voted() === null && !moderator ? 'โหวตโพล' : 'โพลเปิดอยู่') : 'ผลโพล'"></span>
                </button>
            </div>
        </template>
        <template x-if="phase === 'room'">
            <div class="flex items-center gap-2">
                <span class="mt-chip" x-show="link === 'wait'" x-cloak><span class="mt-dot"></span>กำลังต่อใหม่</span>
                <span class="mt-chip mt-hide-m"><span x-text="clock || '00:00'"></span></span>
                {{-- ป้ายบันทึก: ทุกคนในห้องเห็น · ปุ่มพักกับหยุดมีเฉพาะคนที่สั่งได้ --}}
                <template x-if="rec">
                    <div class="mt-rec" :class="rec.state === 'paused' && 'is-paused'" role="group" aria-label="การบันทึก">
                        <span class="mt-dot"></span>
                        {{-- มือถือของคนที่บันทึก: มีปุ่มสองปุ่มแล้ว เหลือที่ให้แค่เวลา --}}
                        <span><span :class="rec.me && 'mt-hide-m'" x-text="(rec.state === 'paused' ? 'พักบันทึก' : 'กำลังบันทึก') + ' '"></span><span x-show="rec.me" x-text="recTime"></span></span>
                        <button type="button" x-show="recMine" @click="pauseRec()" :disabled="recBusy" :aria-label="rec.state === 'paused' ? 'บันทึกต่อ' : 'พักการบันทึก'" :title="rec.state === 'paused' ? 'บันทึกต่อ' : 'พักการบันทึก'">
                            <span x-show="rec.state !== 'paused'">@include('meeting._icon', ['name' => 'pause'])</span><span x-show="rec.state === 'paused'">@include('meeting._icon', ['name' => 'rec'])</span></button>
                        <button type="button" x-show="recMine" @click="stopRec()" :disabled="recBusy" aria-label="หยุดบันทึก" title="หยุดบันทึก"><span>@include('meeting._icon', ['name' => 'stop'])</span></button>
                    </div>
                </template>
                <span class="mt-chip mt-hide-m" x-show="state.locked">@include('meeting._icon', ['name' => 'lock'])</span>
                <button type="button" class="mt-act small" @click="invite()" x-show="moderator" aria-label="เชิญ"><span class="w-4 h-4 inline-block">@include('meeting._icon', ['name' => 'link'])</span><span class="mt-hide-m">เชิญ</span></button>
                {{-- มือถือ: แถบล่างเต็มแล้ว ปุ่มส่งใจจึงอยู่ตรงนี้ --}}
                <button type="button" class="mt-act small mt-only-m" @click="modal = 'react'" x-show="can.chat && !rec?.me" aria-label="ส่งใจ"><span class="w-4 h-4 inline-block">@include('meeting._icon', ['name' => 'smile'])</span></button>
                <button type="button" class="mt-act small" @click="modal = 'settings'" aria-label="ตั้งค่า"><span class="w-4 h-4 inline-block">@include('meeting._icon', ['name' => 'gear'])</span><span class="mt-hide-m">ตั้งค่า</span></button>
            </div>
        </template>
    </header>

    {{-- ── ก่อนเข้าห้อง ── --}}
    <section class="mt-lobby" x-show="phase === 'lobby' || phase === 'waiting'" x-cloak>
        <div class="mt-panel mt-lobby-card">
            <div>
                <div class="mt-preview">
                    <video data-part="preview" autoplay playsinline muted x-show="wantCam"></video>
                    <div class="mt-face" x-show="!wantCam"><img :src="boot.me.avatar" alt="" referrerpolicy="no-referrer" x-on:error="$el.src = letter(boot.me.name)"></div>
                    <div class="mt-preview-btns" x-show="phase === 'lobby'">
                        <button type="button" class="mt-btn" :class="wantMic ? 'on' : 'off'" @click="wantMic = !wantMic" :disabled="!moderator && (state.mute_on_join || !state.allow_unmute)">
                            <span x-show="wantMic">@include('meeting._icon', ['name' => 'mic'])</span><span x-show="!wantMic">@include('meeting._icon', ['name' => 'mic-off'])</span>
                            <span x-text="wantMic ? 'ไมค์เปิด' : 'ไมค์ปิด'"></span>
                        </button>
                        <button type="button" class="mt-btn" :class="wantCam ? 'on' : 'off'" @click="togglePreview()" :disabled="!moderator && !state.allow_camera">
                            <span x-show="wantCam">@include('meeting._icon', ['name' => 'cam'])</span><span x-show="!wantCam">@include('meeting._icon', ['name' => 'cam-off'])</span>
                            <span x-text="wantCam ? 'กล้องเปิด' : 'กล้องปิด'"></span>
                        </button>
                    </div>
                </div>
            </div>
            <div class="flex flex-col justify-center gap-3">
                <div>
                    <h2 class="mt-title !text-2xl !whitespace-normal" x-text="state.title"></h2>
                    <p class="mt-sub text-sm" x-show="boot.startsAt" x-text="'นัดประชุม ' + boot.startsAt"></p>
                    <p class="mt-sub text-sm" x-text="'หัวห้อง ' + boot.host"></p>
                </div>
                <p>เข้าห้องในชื่อ <b x-text="boot.me.name"></b></p>
                <p class="mt-sub text-sm" x-show="!moderator && state.mute_on_join" x-text="state.allow_unmute ? 'เข้าห้องโดยปิดไมค์ก่อน เปิดเองได้เมื่ออยู่ในห้อง' : 'เข้าห้องโดยปิดไมค์ ยกมือเพื่อขอพูด'"></p>
                <div class="space-y-2" x-show="phase === 'lobby'">
                    <button type="button" class="mt-act small" @click="testMic()" x-text="testing ? 'หยุดทดสอบไมค์' : 'ทดสอบไมค์'"></button>
                    <div x-show="testing" class="space-y-2">
                        <div class="mt-level"><i data-level="mic"></i></div>
                        <p class="mt-sub text-sm" x-text="micSilent ? 'ยังไม่ได้ยินเสียง ลองเลือกไมค์ตัวอื่น' : 'พูดแล้วแถบสีขยับ แปลว่าไมค์ใช้ได้'"></p>
                        <select class="mt-input" x-model="picked.audioinput" @change="pick('audioinput')" aria-label="เลือกไมค์">
                            <option value="">ไมค์เริ่มต้นของเครื่อง</option>
                            <template x-for="d in devices.audioinput" :key="d.id"><option :value="d.id" x-text="d.label"></option></template>
                        </select>
                    </div>
                </div>
                <p class="mt-sub text-sm" x-show="phase === 'lobby'">การประชุมอาจถูกบันทึกภาพและเสียง เมื่อบันทึกจะมีป้ายบอกทุกคนในห้อง</p>
                <template x-if="!boot.ready"><p class="text-red-400">ระบบประชุมยังไม่พร้อมใช้งาน</p></template>
                <p class="text-red-400" x-show="lobbyError" x-text="lobbyError" role="alert"></p>
                <template x-if="phase === 'lobby'">
                    <button type="button" class="mt-act primary text-base min-h-[52px]" @click="ask()" :disabled="busy || !boot.ready || opensIn > 0">
                        <span x-text="opensIn ? opensText : busy ? 'กำลังเข้าห้อง…' : (!moderator && (state.waiting_room || state.locked) ? 'ขอเข้าห้อง' : 'เข้าห้องประชุม')"></span>
                    </button>
                </template>
                <p class="mt-sub text-sm" x-show="phase === 'lobby' && opensIn">เปิดหน้านี้ค้างไว้ได้ ถึงเวลาแล้วปุ่มจะกดได้เอง ระหว่างนี้ลองไมค์กับกล้องก่อนได้</p>
                <template x-if="phase === 'lobby' && opensIn > 900 && boot.remind !== null">
                    <div>
                        <button type="button" class="mt-act w-full min-h-[44px]" x-show="!boot.remind" @click="remindMe()" :disabled="actBusy"><span class="w-5 h-5 inline-block">@include('meeting._icon', ['name' => 'clock'])</span><span>เตือนฉันก่อนเริ่ม 15 นาที</span></button>
                        <p class="text-sm font-semibold" role="status" x-show="boot.remind">จะเตือนในกล่องแจ้งเตือนและแอปไทยพร้อม ก่อนเริ่ม 15 นาที</p>
                    </div>
                </template>
                <template x-if="phase === 'waiting'">
                    <div class="space-y-3">
                        <p class="font-semibold" role="status">รอหัวห้องให้เข้าห้อง… เปิดหน้านี้ค้างไว้ได้เลย</p>
                        <button type="button" class="mt-act" @click="cancelWait()">ยกเลิก</button>
                    </div>
                </template>
                @include('meeting._recordings', ['list' => 'unsaved'])
            </div>
        </div>
    </section>

    {{-- ── ออกจากห้องแล้ว ── --}}
    <section class="mt-lobby" x-show="phase === 'gone'" x-cloak>
        <div class="mt-panel p-8 text-center w-full max-w-md space-y-4">
            <h2 class="mt-title !text-2xl !whitespace-normal" x-text="gone.title"></h2>
            <p class="mt-sub text-base" x-text="gone.text"></p>
            @include('meeting._recordings', ['list' => 'unsaved'])
            <div class="flex flex-wrap justify-center gap-3">
                <button type="button" class="mt-act primary" x-show="gone.retry" @click="back()">กลับเข้าห้อง</button>
                <a class="mt-act" :href="boot.back" x-text="boot.back === '/' ? 'ไปหน้าแรก' : 'ห้องประชุมของฉัน'"></a>
            </div>
        </div>
    </section>

    {{-- ── ในห้อง ── --}}
    <template x-if="phase === 'room'">
        <main class="mt-main">
            <div class="mt-stage" :class="focus && 'has-focus'">
                <div class="mt-focus mt-panel" x-show="focus" data-part="focus" x-init="watchFocus($el)">
                    {{-- ดูเต็มจออยู่ไม่เห็นแถบบน ป้ายบันทึกจึงต้องอยู่ในจอใหญ่ด้วย (CSS โชว์เฉพาะตอนเต็มจอ) --}}
                    <template x-if="rec">
                        <div class="mt-recfull" :class="rec.state === 'paused' && 'is-paused'"><span class="mt-dot"></span><span x-text="rec.state === 'paused' ? 'พักบันทึก' : 'กำลังบันทึก'"></span></div>
                    </template>
                    <div class="mt-recfull mt-timefull" :class="timerLevel" x-show="state.timer"><b x-text="timerText"></b></div>
                    <template x-if="focus === 'share' && !sharer.me">
                        <video autoplay playsinline muted x-effect="bind($el, sharer.id, 'share')"></video>
                    </template>
                    <template x-if="focus === 'share' && sharer.me && presenting">
                        @include('meeting._presenting')
                    </template>
                    <template x-if="focus === 'share' && sharer.me && !presenting">
                        <div class="mt-sharecard">
                            <p class="mt-title !text-xl !whitespace-normal text-center">คุณกำลังแชร์หน้าจออยู่</p>
                            <div class="mt-soundrow">
                                <span class="ic">@include('meeting._icon', ['name' => 'sound'])</span>
                                <div class="who"><b x-text="sharer.sound ? 'กำลังส่งเสียงจากจอ' : 'ไม่มีเสียงจากจอ'"></b><div class="mt-level" x-show="sharer.sound"><i data-level="clip"></i></div></div>
                                <button type="button" class="mt-act small primary" x-show="!sharer.sound" @click="shareScreen('clip')">แชร์แท็บพร้อมเสียง</button>
                            </div>
                            <div class="mt-soundrow">
                                <span class="ic">@include('meeting._icon', ['name' => 'mic'])</span>
                                <div class="who"><b x-text="mic ? 'ไมค์ของคุณเปิดอยู่' : 'ไมค์ของคุณปิดอยู่'"></b><div class="mt-level" x-show="mic"><i data-level="mic"></i></div></div>
                                <button type="button" class="mt-act small" :class="!mic && 'primary'" @click="setMic(!mic)" x-text="mic ? 'ปิดไมค์' : 'เปิดไมค์'"></button>
                            </div>
                            <div class="flex flex-wrap justify-center gap-3">
                                <button type="button" class="mt-act primary" @click="modal = 'share'">เลือกไฟล์หรือเปลี่ยนจอ</button>
                                <button type="button" class="mt-act danger" @click="stopShare()">หยุดแชร์</button>
                            </div>
                        </div>
                    </template>
                    {{-- คนบนจอใหญ่: ขยายเอง (pin) หรือสปอตไลต์ตามคนที่กำลังพูด --}}
                    <template x-if="focus === 'pin' || focus === 'spot'">
                        <div class="mt-big" data-part="big" :class="{ 'is-me': big?.me, 'is-back': big?.me && backCam, 'is-speaking': big?.speaking }">
                            <video autoplay playsinline muted x-show="big?.cam" x-effect="bind($el, big?.src, 'camera', people)"></video>
                            <div class="mt-face" x-show="!big?.cam"><img :src="big?.avatar || letter(big?.name)" alt="" referrerpolicy="no-referrer" x-on:error="$el.src = letter(big?.name)"></div>
                            <span class="mt-hand" x-show="big?.hand">✋</span>
                            <div class="mt-name">
                                <i class="not-italic off" x-show="!big?.mic">@include('meeting._icon', ['name' => 'mic-off'])</i>
                                <span x-text="(big?.name || '') + (big?.me ? ' (คุณ)' : '')"></span>
                            </div>
                        </div>
                    </template>
                    {{-- คลิป YouTube: แถบควบคุมอยู่ใต้ภาพ ไม่บังตัวเล่นของ YouTube --}}
                    <div class="mt-clip" x-show="focus === 'clip'" x-cloak>
                        <div class="mt-clip-view" data-part="clip"></div>
                        <div class="mt-clip-bar">
                            <div class="who"><b x-text="state.clip?.title"></b><small x-text="clipDuck ? 'เบาเสียงคลิป เพราะ MC กำลังพูด' : (state.clip?.paused ? 'หยุดไว้' : (state.clip?.shuffle ? 'ฉายสุ่มต่อเนื่อง' : 'กำลังฉาย'))"></small></div>
                            <button type="button" class="mt-act small primary" x-show="clipTap && !clipTouch" @click="clipUnmute()">เปิดเสียงคลิป</button>
                            <b class="mt-clip-hint" x-show="clipTap && clipTouch">แตะรูปลำโพงบนคลิปเพื่อเปิดเสียง</b>
                            <template x-if="moderator">
                                <span class="mt-clip-btns">
                                    <button type="button" @click="clipSend(state.clip?.paused ? 'resume' : 'pause')" :disabled="clipBusy" :aria-label="state.clip?.paused ? 'เล่นคลิปต่อ' : 'หยุดคลิปชั่วคราว'"><span x-show="state.clip?.paused">@include('meeting._icon', ['name' => 'play'])</span><span x-show="!state.clip?.paused">@include('meeting._icon', ['name' => 'pause'])</span></button>
                                    <button type="button" x-show="state.clip?.shuffle" @click="clipSend('next', { seq: state.clip.seq })" :disabled="clipBusy" aria-label="คลิปถัดไป"><span>@include('meeting._icon', ['name' => 'right'])</span></button>
                                    <button type="button" @click="openClips()" aria-label="เลือกคลิป"><span>@include('meeting._icon', ['name' => 'search'])</span></button>
                                    <button type="button" @click="clipSend('stop')" :disabled="clipBusy" aria-label="เลิกฉายคลิป"><span>@include('meeting._icon', ['name' => 'close'])</span></button>
                                </span>
                            </template>
                            <span class="mt-clip-btns">
                                <button type="button" @click="clipMute = !clipMute; applyClipSound()" :aria-pressed="clipMute" :aria-label="clipMute ? 'เปิดเสียงคลิปเครื่องนี้' : 'ปิดเสียงคลิปเครื่องนี้'"><span x-show="!clipMute">@include('meeting._icon', ['name' => 'sound'])</span><span x-show="clipMute">@include('meeting._icon', ['name' => 'sound-off'])</span></button>
                                <input type="range" min="0" max="1" step="0.05" x-show="!clipTouch" x-model="clipVolume" @input="setClipVolume()" aria-label="ความดังของคลิป">
                                <button type="button" x-show="canFull" @click="fullscreen()" aria-label="เต็มจอ"><span>@include('meeting._icon', ['name' => 'full'])</span></button>
                            </span>
                        </div>
                    </div>
                    <template x-if="focus === 'slides'"><canvas data-part="slide" x-init="$nextTick(() => drawSlide())"></canvas></template>
                    <p x-show="focus === 'slides' && deckState === 'loading'" class="absolute">กำลังเปิดสไลด์…</p>
                    <div x-show="focus === 'slides' && deckState === 'error'" class="absolute text-center space-y-3">
                        <p>เปิดสไลด์ไม่ได้</p><button type="button" class="mt-act" @click="openDeck()">ลองใหม่</button>
                    </div>
                    <div class="mt-sharewait" x-show="focus === 'share' && !sharer?.me && shareView" x-cloak role="status">
                        <p x-text="shareView === 'stuck' ? 'ภาพจอยังไม่ขึ้นบนเครื่องนี้' : 'กำลังเปิดภาพจอ…'"></p>
                        <button type="button" class="mt-act primary" x-show="shareView === 'stuck'" @click="tapAudio(); reloadShare()" :disabled="reloading">โหลดภาพใหม่</button>
                    </div>
                    <span class="mt-chip mt-focus-label mt-onhover" x-show="focus === 'share' && !sharer?.me" x-text="(sharer?.name || '') + (sharer?.sound ? ' กำลังแชร์จอพร้อมเสียง' : ' กำลังแชร์จอ')"></span>
                    <div class="mt-slidebar" x-show="focus === 'slides' && pages">
                        <button type="button" x-show="moderator" @click="turn(-1)" :disabled="page <= 1" aria-label="หน้าก่อน"><span class="w-6 h-6">@include('meeting._icon', ['name' => 'left'])</span></button>
                        <span class="px-3 text-sm whitespace-nowrap" x-text="'หน้า ' + page + ' / ' + pages"></span>
                        <button type="button" x-show="moderator" @click="turn(1)" :disabled="page >= pages" aria-label="หน้าถัดไป"><span class="w-6 h-6">@include('meeting._icon', ['name' => 'right'])</span></button>
                        <button type="button" x-show="canFull" @click="fullscreen()" aria-label="เต็มจอ"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'full'])</span></button>
                    </div>
                    <div class="mt-slidebar mt-onhover" x-show="focus === 'pin' || focus === 'spot' && canFull || focus === 'share' && !sharer?.me">
                        <label class="mt-volume" x-show="focus === 'share' && sharer?.sound"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'sound'])</span><input type="range" min="0" max="1" step="0.05" x-model="clipVolume" @input="setClipVolume()" aria-label="ความดังของเสียงจากจอ"></label>
                        <button type="button" x-show="focus === 'share'" @click="reloadShare()" :disabled="reloading" aria-label="โหลดภาพจอใหม่" title="ภาพไม่ขึ้นหรือสีเพี้ยน กดโหลดใหม่"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'refresh'])</span></button>
                        <button type="button" x-show="canFull" @click="fullscreen()" aria-label="เต็มจอ"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'full'])</span></button>
                        <button type="button" x-show="focus === 'pin'" @click="pin(pinned)" aria-label="เลิกขยาย"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'close'])</span></button>
                    </div>
                </div>

                <div class="mt-grid" :style="gridStyle" x-init="watchGrid($el)">
                    <template x-for="p in tiles" :key="p.id">
                        <div class="mt-tile" :class="{ 'is-speaking': p.speaking, 'is-me': p.me, 'is-back': p.me && backCam }" @dblclick="p.cam && pin(p.id)">
                            <video autoplay playsinline muted x-show="p.cam" x-effect="bind($el, p.src, 'camera', p.cam, p.camSid)"></video>
                            <div class="mt-face" x-show="!p.cam"><img :src="p.avatar" alt="" referrerpolicy="no-referrer" loading="lazy" x-on:error="$el.src = letter(p.name)"></div>
                            <span class="mt-hand" x-show="p.hand">✋</span>
                            <button type="button" class="mt-flip" x-show="p.me && canFlip && p.src === myId" @click.stop="flipCam()" @dblclick.stop :disabled="flipping" aria-label="สลับกล้องหน้าหลัง">@include('meeting._icon', ['name' => 'flip'])</button>
                            <div class="mt-name">
                                <i class="not-italic off" x-show="!p.mic">@include('meeting._icon', ['name' => 'mic-off'])</i>
                                <i class="not-italic weak" x-show="p.weak" title="เน็ตไม่ค่อยดี" aria-label="เน็ตไม่ค่อยดี" role="img">@include('meeting._icon', ['name' => 'weak'])</i>
                                <span x-text="p.name + (p.me ? ' (คุณ)' : '')"></span>
                            </div>
                        </div>
                    </template>
                    <button type="button" class="mt-tile mt-more" x-show="hidden" @click="openPanel('people')"><span x-text="'อีก ' + hidden + ' คน'"></span></button>
                </div>
            </div>

            {{-- แผงข้าง: แชท / คนในห้อง --}}
            <aside class="mt-side mt-panel" x-show="panel" x-cloak>
                <div class="mt-side-head">
                    <span x-text="panel === 'chat' ? 'แชท' : panel === 'poll' ? 'โพล' : 'คนในห้อง ' + people.length + ' คน'"></span>
                    <button type="button" class="w-10 h-10 grid place-items-center" @click="openPanel(panel)" aria-label="ปิดแผง"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'close'])</span></button>
                </div>

                <div class="mt-scroll" data-part="chat" x-show="panel === 'chat'">
                    <p class="mt-sub text-center py-6" x-show="!messages.length">ยังไม่มีข้อความ</p>
                    <template x-for="m in messages" :key="m.id">
                        <div class="mt-msg" :class="m.me && 'me'">
                            <b x-show="!m.me" x-text="m.name"></b>
                            <div><p><template x-for="(part, i) in m.parts" :key="i"><span><a x-show="part.url" :href="part.url ? part.s : null" target="_blank" rel="noopener noreferrer nofollow" class="underline" x-text="part.url ? part.s : ''"></a><span x-show="!part.url" x-text="part.url ? '' : part.s"></span></span></template></p></div>
                        </div>
                    </template>
                </div>
                <form class="p-3 flex gap-2" x-show="panel === 'chat'" @submit.prevent="sendChat()">
                    <input class="mt-input" type="text" maxlength="1000" x-model="draft" :disabled="!can.chat" :placeholder="can.chat ? 'พิมพ์ข้อความ' : 'หัวห้องปิดแชทอยู่'" aria-label="ข้อความ">
                    <button class="mt-act primary px-3" :disabled="!can.chat || !draft.trim()" aria-label="ส่ง"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'send'])</span></button>
                </form>

                @include('meeting._poll')
                <div class="mt-scroll" x-show="panel === 'people'">
                    <div x-show="moderator && waiting.length" class="mb-4">
                        <div class="flex items-center justify-between mb-1">
                            <b x-text="'รอเข้าห้อง ' + waiting.length + ' คน'"></b>
                            <button type="button" class="mt-act small primary" @click="admit(null, true)">ให้เข้าทุกคน</button>
                        </div>
                        <template x-for="w in waiting" :key="w.id">
                            <div class="mt-person">
                                <img :src="w.avatar" alt="" referrerpolicy="no-referrer" x-on:error="$el.src = letter(w.name)">
                                <div class="who"><div x-text="w.name"></div></div>
                                <button type="button" class="mt-act small primary" @click="admit(w.id, true)">ให้เข้า</button>
                                <button type="button" class="mt-act small" @click="admit(w.id, false)">ไม่ให้</button>
                            </div>
                        </template>
                    </div>
                    <button type="button" class="mt-act w-full mb-2" x-show="moderator" @click="muteAll()">ปิดไมค์ทุกคนตอนนี้</button>
                    <template x-for="p in [...hands, ...people.filter((q) => !q.hand)]" :key="p.id">
                        <div>
                            <div class="mt-person">
                                <img :src="p.avatar" alt="" referrerpolicy="no-referrer" loading="lazy" x-on:error="$el.src = letter(p.name)">
                                <div class="who">
                                    <div x-text="p.name + (p.me ? ' (คุณ)' : '')"></div>
                                    <div class="mt-sub" x-text="(p.hand ? '✋ ยกมือขอพูด · ' : '') + ({ host: 'หัวห้อง', cohost: 'ผู้ช่วยหัวห้อง' }[p.role] || 'สมาชิก') + (p.devices > 1 ? ' · ' + p.devices + ' เครื่อง' : '') + (p.mic ? ' · เปิดไมค์' : '')"></div>
                                </div>
                                <button type="button" class="mt-act small primary" x-show="moderator && p.hand && !p.me" @click="person(p, 'allow_mic')">ให้พูด</button>
                                <button type="button" class="mt-act small" x-show="moderator && p.mic && !p.me && p.role === 'member' && !p.hand" @click="person(p, 'mute')">ปิดไมค์</button>
                                <button type="button" class="mt-act small px-2" x-show="moderator && !p.me && p.role !== 'host' && (role === 'host' || p.role === 'member')" @click="menuFor = menuFor === p.id ? null : p.id" :aria-expanded="menuFor === p.id" aria-label="คำสั่งเพิ่มเติม"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'more'])</span></button>
                            </div>
                            <div class="flex flex-wrap gap-2 py-2" x-show="menuFor === p.id">
                                <button type="button" class="mt-act small" @click="person(p, 'allow_mic')">ให้เปิดไมค์ได้</button>
                                <button type="button" class="mt-act small" @click="person(p, 'deny_mic')">ห้ามเปิดไมค์</button>
                                <button type="button" class="mt-act small" @click="person(p, 'allow_share')">ให้แชร์จอได้</button>
                                <button type="button" class="mt-act small" @click="person(p, 'deny_share')">ห้ามแชร์จอ</button>
                                <button type="button" class="mt-act small" @click="timeFor(p)">จับเวลาพูด</button>
                                <button type="button" class="mt-act small" x-show="p.hand" @click="person(p, 'lower_hand')">เอามือลง</button>
                                <button type="button" class="mt-act small" x-show="role === 'host' && p.role === 'member'" @click="person(p, 'cohost')">ตั้งเป็นผู้ช่วย</button>
                                <button type="button" class="mt-act small" x-show="role === 'host' && p.role === 'cohost'" @click="person(p, 'uncohost')">ปลดผู้ช่วย</button>
                                <button type="button" class="mt-act small danger" @click="person(p, 'remove')">เชิญออก</button>
                            </div>
                        </div>
                    </template>
                </div>
            </aside>
        </main>
    </template>

    {{-- ── แถบปุ่มล่าง ── --}}
    <template x-if="phase === 'room'">
        <nav class="mt-dock-wrap" aria-label="ปุ่มควบคุม">
            <button type="button" class="mt-act primary mt-micwarn" x-show="micSilent" x-cloak @click="modal = 'settings'">ไมค์เปิดอยู่ แต่ยังไม่มีเสียงเข้า กดเพื่อเลือกไมค์</button>
            <div class="mt-dock mt-panel">
                <button type="button" class="mt-btn" :class="mic ? 'on' : 'off'" @click="setMic(!mic)" :aria-pressed="mic" title="ปุ่มลัด M">
                    <span x-show="mic">@include('meeting._icon', ['name' => 'mic'])</span><span x-show="!mic">@include('meeting._icon', ['name' => 'mic-off'])</span><span x-text="mic ? 'ไมค์เปิด' : 'ไมค์ปิด'"></span>
                    <span class="mt-level in-btn" x-show="mic"><i data-level="mic"></i></span>
                </button>
                <button type="button" class="mt-btn" :class="quiet && 'off'" x-show="others" @click="toggleQuiet()" :aria-pressed="!quiet">
                    <span x-show="!quiet">@include('meeting._icon', ['name' => 'sound'])</span><span x-show="quiet">@include('meeting._icon', ['name' => 'sound-off'])</span><span x-text="quiet ? 'เสียงปิด' : 'เสียงเปิด'"></span>
                </button>
                <button type="button" class="mt-btn" :class="cam ? 'on' : 'off'" @click="setCam(!cam)" :aria-pressed="cam" title="ปุ่มลัด V">
                    <span x-show="cam">@include('meeting._icon', ['name' => 'cam'])</span><span x-show="!cam">@include('meeting._icon', ['name' => 'cam-off'])</span><span>กล้อง</span>
                </button>
                <button type="button" class="mt-btn" :class="sharing && 'on'" x-show="moderator || can.share" @click="modal = 'share'">@include('meeting._icon', ['name' => 'share'])<span>แชร์</span></button>
                <button type="button" class="mt-btn" :class="hand && 'on'" x-show="!moderator" @click="toggleHand()" :aria-pressed="hand" title="ปุ่มลัด H">@include('meeting._icon', ['name' => 'hand'])<span x-text="hand ? 'เอามือลง' : 'ยกมือ'"></span></button>
                <button type="button" class="mt-btn mt-hide-m" :class="spotOn && 'on'" @click="toggleSpot()" :aria-pressed="spotOn">@include('meeting._icon', ['name' => 'spot'])<span>สปอตไลต์</span></button>
                <button type="button" class="mt-btn mt-hide-m" :class="rec && 'rec'" x-show="canRecord" @click="modal = 'record'">@include('meeting._icon', ['name' => 'rec'])<span>บันทึก</span></button>
                <button type="button" class="mt-btn mt-hide-m" :class="modal === 'activities' && 'on'" x-show="moderator" @click="openActivities()">@include('meeting._icon', ['name' => 'poll'])<span>กิจกรรม</span></button>
                <button type="button" class="mt-btn mt-hide-m" x-show="can.chat" @click="modal = 'react'">@include('meeting._icon', ['name' => 'smile'])<span>ส่งใจ</span></button>
                <button type="button" class="mt-btn" :class="panel === 'people' && 'on'" @click="openPanel('people')">@include('meeting._icon', ['name' => 'people'])<span>คน</span>
                    <span class="mt-badge" x-show="moderator && (waiting.length || hands.length)" x-text="waiting.length + hands.length"></span></button>
                <button type="button" class="mt-btn" :class="panel === 'chat' && 'on'" @click="openPanel('chat')">@include('meeting._icon', ['name' => 'chat'])<span>แชท</span>
                    <span class="mt-badge" x-show="unread" x-text="unread > 99 ? '99+' : unread"></span></button>
                <button type="button" class="mt-btn leave" @click="role === 'host' ? modal = 'leave' : leave()">@include('meeting._icon', ['name' => 'leave'])<span>ออก</span></button>
            </div>
        </nav>
    </template>

    {{-- ── หน้าต่างลอย ── --}}
    <div class="mt-veil" x-show="modal && phase === 'room'" x-cloak @click.self="modal = ''" @keydown.escape.window="modal = ''">
        <div class="mt-panel mt-modal" role="dialog" aria-modal="true">
            {{-- แชร์ --}}
            <div x-show="modal === 'share'">
                <h2 class="mt-title mb-3">แชร์ให้ทุกคนดู</h2>
                <button type="button" class="mt-choice primary !mt-0 mb-3" x-show="moderator" @click="openClips()">
                    <span class="ic">@include('meeting._icon', ['name' => 'play'])</span>
                    <span><b>ฉายคลิป YouTube</b><small>เลือกจากช่องไทยพร้อมหรือ Metal-X ฉายสุ่มรอคนเข้า หรือวางลิงก์</small></span>
                </button>
                @include('meeting._files')
                <template x-if="canShareScreen">
                    <div>
                        <button type="button" class="mt-choice primary" @click="shareScreen('clip')">
                            <span class="ic">@include('meeting._icon', ['name' => 'play'])</span>
                            <span><b>เปิดคลิปให้ดู พร้อมเสียง</b><small>เปิดคลิปไว้ในแท็บของ Chrome แล้วเลือกแท็บนั้น</small></span>
                        </button>
                        <button type="button" class="mt-choice" @click="shareScreen('screen')">
                            <span class="ic">@include('meeting._icon', ['name' => 'share'])</span>
                            <span><b>แชร์หน้าจอหรือโปรแกรม</b><small>ถ้าต้องการเสียง ให้เปิดสวิตช์แชร์เสียงตอนเลือกจอ</small></span>
                        </button>
                        <div class="mt-soundrow mt-3" x-show="!mic">
                            <span class="ic">@include('meeting._icon', ['name' => 'mic-off'])</span>
                            <div class="who"><b>ไมค์ของคุณปิดอยู่</b></div>
                            <button type="button" class="mt-act small" @click="setMic(true)">เปิดไมค์</button>
                        </div>
                        <button type="button" class="mt-act danger w-full mt-3" x-show="sharing && !presenting" @click="stopShare(); modal = ''">หยุดแชร์หน้าจอ</button>
                    </div>
                </template>
                <template x-if="!canShareScreen"><p class="mt-sub" x-text="supportsFiles ? 'เครื่องนี้นำเสนอจากไฟล์ได้ แต่แชร์ทั้งจอไม่ได้' : 'เครื่องนี้ไม่รองรับการแชร์จอ ใช้ Chrome บนคอมพิวเตอร์'"></p></template>
                <div x-show="moderator" class="mt-4 pt-4 border-t border-current/20">
                    <h3 class="font-semibold mb-2">สไลด์ PDF</h3>
                    <template x-if="state.slides">
                        <div class="mb-2">
                            <p class="truncate mb-2" x-text="state.slides.name"></p>
                            <button type="button" class="mt-act w-full" @click="showSlides(!state.slides.showing)" x-text="state.slides.showing ? 'ซ่อนสไลด์' : 'แสดงสไลด์'"></button>
                        </div>
                    </template>
                    <label class="mt-act w-full" :class="uploading && 'opacity-60'"><span x-text="uploading ? 'กำลังส่งไฟล์…' : (state.slides ? 'เปลี่ยนไฟล์ PDF' : 'เลือกไฟล์ PDF')"></span><input type="file" accept="application/pdf" class="sr-only" @change="upload($event)" :disabled="uploading"></label>
                    <p class="mt-sub mt-2" x-text="'PDF ไม่เกิน ' + boot.slidesMaxMb + ' MB · ไฟล์ .ppt รุ่นเก่าให้บันทึกเป็น .pptx หรือ PDF ก่อน'"></p>
                </div>
            </div>

            {{-- คลิป YouTube --}}
            <div x-show="modal === 'clips'" class="space-y-3">
                <h2 class="mt-title">ฉายคลิป YouTube</h2>
                <form class="flex gap-2" @submit.prevent="clipLink.trim() && clipSend('play', { link: clipLink })">
                    <input type="text" inputmode="url" class="mt-input" x-model="clipLink" maxlength="500" placeholder="วางลิงก์คลิป YouTube" aria-label="ลิงก์คลิป YouTube">
                    <button type="submit" class="mt-act primary" :disabled="clipBusy || !clipLink.trim()">ฉาย</button>
                </form>
                <p class="mt-sub" role="alert" x-show="clipError" x-text="clipError"></p>
                <div class="mt-clip-tabs" x-show="clips.length">
                    <button type="button" class="mt-act small" :class="!clipTab && 'primary'" :aria-pressed="!clipTab" @click="clipTab = ''">ทั้งหมด</button>
                    <template x-for="(label, key) in clipTabs" :key="key">
                        <button type="button" class="mt-act small" :class="clipTab === key && 'primary'" :aria-pressed="clipTab === key" @click="clipTab = key" x-text="label"></button>
                    </template>
                </div>
                <button type="button" class="mt-choice" :disabled="clipBusy" @click="clipSend('shuffle', { channel: clipTab || null })">
                    <span class="ic">@include('meeting._icon', ['name' => 'refresh'])</span>
                    <span><b x-text="'ฉายสุ่มต่อเนื่อง ' + (clipTabs[clipTab] || 'ทุกช่อง')"></b><small>เล่นไปเรื่อยๆ ระหว่างรอคนเข้า จนกว่าจะกดเลิกฉาย</small></span>
                </button>
                <button type="button" class="mt-act danger w-full" x-show="state.clip" :disabled="clipBusy" @click="clipSend('stop')">เลิกฉายคลิป</button>
                <input type="search" class="mt-input" x-show="clips.length" x-model="clipFind" placeholder="ค้นหาชื่อคลิป" aria-label="ค้นหาชื่อคลิป">
                <p x-show="clipLoading" role="status">กำลังโหลดรายการคลิป…</p>
                <p class="mt-sub" x-show="!clipLoading && clips.length && !clipRows().length">ไม่พบคลิปชื่อนี้</p>
                <ul class="mt-cliplist">
                    <template x-for="c in clipRows()" :key="c.id">
                        <li><button type="button" :class="state.clip?.id === c.id && 'live'" :disabled="clipBusy" @click="clipSend('play', { link: c.id })">
                            <span class="mt-thumb"><img :src="'https://i.ytimg.com/vi/' + c.id + '/mqdefault.jpg'" alt="" loading="lazy"></span>
                            <span class="min-w-0"><b x-text="c.title"></b><small x-text="clipTabs[c.channel] + (c.seconds ? ' · ' + Math.floor(c.seconds / 60) + ':' + String(c.seconds % 60).padStart(2, '0') : '')"></small></span>
                        </button></li>
                    </template>
                </ul>
            </div>

            @include('meeting._activities')

            {{-- เลือกแท็บแล้วแต่ไม่มีเสียงติดมา --}}
            <div x-show="modal === 'nosound'" class="space-y-3">
                <h2 class="mt-title">ยังไม่มีเสียงคลิป</h2>
                <p>ตอนเลือกแท็บ ให้เปิดสวิตช์ <b>แชร์เสียงของแท็บ</b> ด้านล่างหน้าต่าง แล้วค่อยกดแชร์</p>
                <button type="button" class="mt-act primary w-full" @click="shareScreen('clip')">เลือกใหม่พร้อมเสียง</button>
                <button type="button" class="mt-act w-full" @click="shareSilent()">แชร์ต่อแบบไม่มีเสียง</button>
                <button type="button" class="mt-act w-full" @click="modal = ''">ยกเลิก</button>
            </div>

            {{-- บันทึกการประชุม --}}
            <div x-show="modal === 'record'" class="space-y-3">
                <h2 class="mt-title">บันทึกการประชุม</h2>
                <template x-if="!rec">
                    <div class="space-y-3">
                        <p>เก็บเป็นไฟล์วิดีโอในเครื่องนี้ ทุกคนในห้องจะเห็นป้ายกำลังบันทึก</p>
                        <label class="mt-switch"><span>คมชัดสูง 1080p<br><small class="mt-sub">ไฟล์ใหญ่ขึ้นราว 2 เท่า เหมาะกับการแชร์จอที่มีตัวหนังสือเล็ก</small></span>
                            <input type="checkbox" x-model="sharp"></label>
                        <div class="mt-soundrow" x-show="canPickFolder">
                            <div class="who"><b>เก็บไฟล์ไว้ที่</b><div class="truncate" x-text="folderName ? 'โฟลเดอร์ ' + folderName : 'โฟลเดอร์ดาวน์โหลด'"></div></div>
                            <button type="button" class="mt-act small" x-show="folderName" @click="clearFolder()">ใช้ดาวน์โหลด</button>
                            <button type="button" class="mt-act small" @click="chooseFolder()">เลือกโฟลเดอร์</button>
                        </div>
                        <button type="button" class="mt-act danger w-full min-h-[48px]" @click="startRec()" :disabled="recBusy"><span class="w-5 h-5 inline-block">@include('meeting._icon', ['name' => 'rec'])</span><span x-text="recBusy ? 'กำลังเริ่ม…' : 'เริ่มบันทึก'"></span></button>
                        <p class="mt-sub">เปิดแท็บนี้ค้างไว้จนบันทึกเสร็จ สลับไปแท็บหรือโปรแกรมอื่นได้ ใช้คอมพิวเตอร์จะได้ไฟล์ดีที่สุด</p>
                    </div>
                </template>
                <template x-if="rec">
                    <div class="space-y-3">
                        <p class="font-semibold" x-text="rec.me ? (rec.state === 'paused' ? 'พักไว้ที่ ' : 'บันทึกมาแล้ว ') + recTime : rec.name + (rec.state === 'paused' ? ' พักการบันทึกอยู่' : ' กำลังบันทึกอยู่')"></p>
                        <div class="grid grid-cols-2 gap-3" x-show="recMine">
                            <button type="button" class="mt-act min-h-[48px]" @click="pauseRec()" :disabled="recBusy" x-text="rec.state === 'paused' ? 'บันทึกต่อ' : 'พักบันทึก'"></button>
                            <button type="button" class="mt-act danger min-h-[48px]" @click="stopRec()" :disabled="recBusy">หยุดและเก็บไฟล์</button>
                        </div>
                        <p class="mt-sub" x-show="recMine && !rec.me" x-text="'ไฟล์อยู่ในเครื่องของ ' + rec.name"></p>
                    </div>
                </template>
                @include('meeting._recordings', ['list' => 'files'])
                <button type="button" class="mt-act w-full" @click="modal = ''">ปิด</button>
            </div>

            {{-- บันทึกเสร็จแล้ว --}}
            <div x-show="modal === 'recorded'" class="space-y-3">
                <h2 class="mt-title">บันทึกเสร็จแล้ว</h2>
                <p x-text="saving ? 'กำลังเก็บไฟล์ อย่าเพิ่งปิดหน้านี้' : 'ถ้าหาไฟล์ไม่เจอ กดเซฟอีกครั้งได้'"></p>
                @include('meeting._recordings', ['list' => 'recent'])
                <button type="button" class="mt-act primary w-full" @click="modal = ''">กลับเข้าห้อง</button>
            </div>

            {{-- ตั้งค่า --}}
            <div x-show="modal === 'settings'">
                <h2 class="mt-title mb-1">ตั้งค่า</h2>
                {{-- มือถือ: แถบล่างเต็มแล้ว ปุ่มกิจกรรมและบันทึกจึงอยู่ตรงนี้ --}}
                <button type="button" class="mt-act primary w-full mt-2 mt-only-m min-h-[48px]" x-show="moderator" @click="openActivities()"><span class="w-5 h-5 inline-block">@include('meeting._icon', ['name' => 'poll'])</span><span>กิจกรรม โพล วงล้อ จับเวลา</span></button>
                <button type="button" class="mt-act w-full mt-2 mt-only-m min-h-[48px]" x-show="canRecord" @click="modal = 'record'"><span class="w-5 h-5 inline-block">@include('meeting._icon', ['name' => 'rec'])</span><span x-text="rec ? 'กำลังบันทึกอยู่ พักหรือหยุด' : 'บันทึกการประชุม'"></span></button>
                <label class="mt-switch" x-show="!moderator"><span>สปอตไลต์คนกำลังพูด<br><small class="mt-sub">จอใหญ่ตามคนที่พูด เฉพาะจอของคุณ</small></span>
                    <input type="checkbox" :checked="spotOn" @change="toggleSpot()"></label>
                <div x-show="moderator">
                    <p class="font-semibold mt-3">ธีมห้อง ทุกคนเห็นเหมือนกัน</p>
                    <div class="mt-themes">
                        @foreach (\App\Models\MeetingRoom::THEMES as $key => $label)
                            <button type="button" class="mt-theme" :class="theme === '{{ $key }}' && 'on'" :aria-pressed="theme === '{{ $key }}'" @click="save({ theme: '{{ $key }}' })"><i class="{{ $key }}"></i>{{ $label }}</button>
                        @endforeach
                    </div>
                    @foreach ([
                        'spotlight' => ['สปอตไลต์คนกำลังพูด', 'จอใหญ่ตามคนที่พูด ทุกคนเห็นเหมือนกัน'],
                        'mute_on_join' => ['ปิดไมค์ทุกคนตอนเข้าห้อง', null],
                        'allow_unmute' => ['สมาชิกเปิดไมค์เองได้', 'ปิดสวิตช์นี้ = ไมค์ทุกคนปิดทันที ต้องยกมือขอพูด'],
                        'allow_camera' => ['สมาชิกเปิดกล้องได้', null],
                        'allow_share' => ['สมาชิกแชร์หน้าจอได้', null],
                        'allow_chat' => ['สมาชิกพิมพ์แชทได้', null],
                        'waiting_room' => ['ต้องรออนุมัติก่อนเข้าห้อง', null],
                        'multi_device' => ['ไอดีเดียวเข้าได้หลายเครื่อง', 'ปิดสวิตช์นี้ = เหลือคนละเครื่อง เครื่องอื่นออกจากห้องทันที'],
                        'locked' => ['ล็อกห้อง', 'คนที่ยังไม่เคยเข้าต้องรออนุมัติ'],
                    ] as $key => [$label, $hint])
                        <label class="mt-switch"><span>{{ $label }}@if ($hint)<br><small class="mt-sub">{{ $hint }}</small>@endif</span>
                            <input type="checkbox" :checked="state.{{ $key }}" @change="save({ {{ $key }}: $event.target.checked })"></label>
                    @endforeach
                </div>
                <label class="mt-switch" x-show="moderator"><span>เสียงเตือนหัวห้อง<br><small class="mt-sub">ดังเบา ๆ เมื่อมีคนยกมือหรือรอเข้าห้อง ได้ยินเฉพาะเครื่องนี้</small></span>
                    <input type="checkbox" :checked="alerts" @change="toggleAlerts()"></label>
                <label class="mt-switch"><span>ประหยัดเน็ต<br><small class="mt-sub">ไม่รับภาพกล้องของคนอื่น เสียง จอที่แชร์ และสไลด์ยังมาครบ</small></span>
                    <input type="checkbox" :checked="lite" @change="toggleLite()"></label>
                <label class="mt-switch" x-show="others"><span>ฟังเสียงไมค์จากอีกเครื่องของฉัน<br><small class="mt-sub">เปิดเมื่ออยู่คนละที่กัน ถ้าอยู่ใกล้กันเสียงจะหอน</small></span>
                    <input type="checkbox" x-model="hearOwn" @change="applySound()"></label>
                <p class="mt-sub mt-3 mt-hide-m" x-text="'ปุ่มลัดบนแป้นพิมพ์: M ไมค์ V กล้อง' + (moderator ? '' : ' H ยกมือ')"></p>
                <p class="font-semibold mt-4 mb-2">อุปกรณ์ของคุณ</p>
                @foreach (['audioinput' => 'ไมค์', 'videoinput' => 'กล้อง', 'audiooutput' => 'ลำโพง'] as $kind => $label)
                    <label class="block mb-2" x-show="devices.{{ $kind }}.length"><span class="mt-sub">{{ $label }}</span>
                        <select class="mt-input" x-model="picked.{{ $kind }}" @change="pick('{{ $kind }}')">
                            <option value="">ค่าเริ่มต้นของเครื่อง</option>
                            <template x-for="d in devices.{{ $kind }}" :key="d.id"><option :value="d.id" x-text="d.label"></option></template>
                        </select>
                        @if ($kind === 'audioinput')
                            <div class="mt-level mt-2" x-show="mic"><i data-level="mic"></i></div>
                            <span class="mt-sub" x-text="mic ? (micSilent ? 'ยังไม่มีเสียงเข้า ลองเลือกไมค์ตัวอื่น' : 'พูดแล้วแถบสีขยับ แปลว่าไมค์ใช้ได้') : 'เปิดไมค์ก่อน แล้วจะเห็นแถบเสียงตรงนี้'"></span>
                        @endif
                    </label>
                @endforeach
                <button type="button" class="mt-act primary w-full mt-3" @click="modal = ''">เสร็จแล้ว</button>
            </div>

            {{-- อีโมจิ --}}
            <div x-show="modal === 'react'" class="text-center">
                <h2 class="mt-title mb-3">ส่งกำลังใจ</h2>
                <div class="flex flex-wrap justify-center gap-3">
                    <template x-for="e in reactions" :key="e"><button type="button" class="mt-act !text-3xl w-16 h-16" @click="react(e)" x-text="e"></button></template>
                </div>
            </div>

            {{-- ออก --}}
            <div x-show="modal === 'leave'" class="space-y-3">
                <h2 class="mt-title">ออกจากห้องประชุม</h2>
                <button type="button" class="mt-act w-full" @click="leave()">ออกคนเดียว ให้คนอื่นประชุมต่อ</button>
                <button type="button" class="mt-act danger w-full" @click="endForAll()">จบประชุมสำหรับทุกคน</button>
                <button type="button" class="mt-act w-full" @click="modal = ''">อยู่ในห้องต่อ</button>
            </div>
        </div>
    </div>

    @include('meeting._wheel')

    <button type="button" class="mt-toast is-key" x-show="needTap && phase === 'room'" x-cloak @click="tapAudio()">แตะที่นี่เพื่อเปิดภาพและเสียงห้องประชุม</button>
    <div class="mt-toast" x-show="toastText && !(needTap && phase === 'room')" x-cloak x-text="toastText" role="status"></div>
    <div class="mt-reacts" aria-hidden="true"><template x-for="f in flying" :key="f.id"><span class="mt-react" :style="{ left: f.x + 'px' }"><span x-text="f.e"></span><small x-text="f.name"></small></span></template></div>
</div>
</body>
</html>
