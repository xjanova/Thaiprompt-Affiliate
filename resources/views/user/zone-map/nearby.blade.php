{{--
 | ผู้จัดการเขตใกล้คุณ (เจ้าของสั่ง 2026-12-25) — หน้าเขตที่ผู้ใช้ทั่วไปเห็น
 | เห็นเฉพาะเขตที่อยู่ตอนนี้และเขตรอบ ๆ · แชท/ติดต่อผู้จัดการเขต · ร้องเรียน (เปิดเป็น Ticket ถึงทีมงาน)
 | เปิดจาก ZoneMapController::index · ข้อมูลมาจาก ZoneNearbyController (เซิร์ฟเวอร์ส่งเฉพาะเขตใกล้ตัว) · ตรรกะหน้าอยู่ที่ resources/js/zone-nearby.js
 --}}
@extends('layouts.user-nova')

@section('title', 'ผู้จัดการเขตใกล้คุณ')

@php
    $znCfg = [
        'me' => auth()->id(),
        'topoUrl' => $topoUrl,
        'chatPeer' => $chatPeer,
        'urls' => [
            'nearby' => route('user.zone-map.nearby'),
            'complaints' => route('user.zone-map.complaints'),
            'chat' => url('/user/zone-map/chat'),
        ],
    ];
    $card = 'rounded-3xl bg-white ring-1 ring-slate-200 shadow-sm dark:bg-[#101b3b] dark:ring-white/10';
    $gold = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 font-bold text-slate-900 shadow-sm transition hover:brightness-105 disabled:opacity-60';
    $navy = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl bg-[#14224d] px-5 font-semibold text-white transition hover:bg-[#1c2f68] disabled:opacity-60 dark:bg-indigo-500/80 dark:hover:bg-indigo-500';
    $soft = 'inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl px-4 font-semibold text-slate-700 ring-1 ring-slate-300 transition hover:bg-slate-50 dark:text-slate-100 dark:ring-white/20 dark:hover:bg-white/5';
    $field = 'w-full rounded-2xl border-0 bg-slate-50 px-4 py-3 text-base text-slate-900 ring-1 ring-slate-300 focus:ring-2 focus:ring-amber-500 disabled:opacity-60 dark:bg-white/5 dark:text-white dark:ring-white/15 [&>option]:text-slate-900';
@endphp

@push('styles')
<style>
    /* เปิดแชท/ร้องเรียนอยู่: ล็อกหน้าไม่ให้เลื่อน และซ่อนปุ่มลอยน้อง Eve ไม่ให้ทับปุ่มส่ง */
    html.zn-sheet { overflow: hidden; }
    html.zn-sheet .eve-floating { display: none; }
</style>
@endpush

@section('content')
<div id="zone-nearby-app" x-ignore x-data="zoneNearby(@js($znCfg))" @keydown.escape.window="closeSheet()" class="mx-auto max-w-6xl space-y-5 pb-10">

    {{-- ===== หัวเรื่อง + ที่อยู่ตอนนี้ ===== --}}
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-[#0b1533] via-[#14224d] to-[#2a1b5c] p-5 text-white shadow-lg ring-1 ring-amber-300/30 sm:p-7">
        <div class="pointer-events-none absolute -right-16 -top-20 h-56 w-56 rounded-full bg-amber-300/20 blur-3xl"></div>
        <div class="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold sm:text-3xl">ผู้จัดการเขตใกล้คุณ</h1>
                <p class="mt-1 text-sm text-indigo-100/80">สอบถาม ขอความช่วยเหลือ หรือร้องเรียนเรื่องในพื้นที่ของคุณได้ที่นี่</p>
                <div class="mt-4 flex items-center gap-3" aria-live="polite">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-300 text-slate-900"><i class="fa-solid fa-location-dot"></i></span>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-bold text-amber-200" x-text="locating ? 'กำลังหาตำแหน่งของคุณ…' : (hereLabel || (loading ? 'กำลังหาเขตของคุณ…' : 'ยังไม่รู้ว่าคุณอยู่เขตไหน'))"></p>
                        <p class="text-sm text-indigo-100/75" x-text="hereLabel ? fromText : 'กดใช้ตำแหน่งตอนนี้ หรือเลือกอำเภอเอง'"></p>
                    </div>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2 sm:flex lg:shrink-0">
                <button type="button" data-tour="network.zone-near.locate" @click="useMyLocation()" :disabled="locating" class="{{ $gold }} col-span-2">
                    <i class="fa-solid" :class="locating ? 'fa-spinner fa-spin' : 'fa-location-crosshairs'"></i> ใช้ตำแหน่งตอนนี้
                </button>
                <button type="button" data-tour="network.zone-near.pick" @click="picker.open = !picker.open" :aria-expanded="picker.open" aria-controls="zn-picker" class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl px-5 font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/10">
                    <i class="fa-solid fa-map-pin"></i> เลือกอำเภอเอง
                </button>
                <button type="button" data-tour="network.zone-near.messages" @click="openThreads()" class="relative inline-flex min-h-[48px] items-center justify-center gap-2 rounded-2xl px-5 font-semibold text-white ring-1 ring-white/30 transition hover:bg-white/10">
                    <i class="fa-solid fa-comments"></i> ข้อความ
                    <span x-show="me.unread > 0" x-cloak x-text="me.unread" class="min-w-[1.4rem] rounded-full bg-rose-500 px-1.5 text-center text-xs font-bold leading-6"></span>
                </button>
            </div>
        </div>

        <div id="zn-picker" x-show="picker.open" x-cloak x-transition.opacity class="relative mt-5 grid gap-3 rounded-2xl bg-white/10 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <label class="block text-sm font-semibold">จังหวัด
                <select x-model="picker.province" @change="picker.amphoe = ''" :disabled="!placesReady" class="mt-1 w-full rounded-xl border-0 bg-white px-3 py-3 text-base text-slate-900 focus:ring-2 focus:ring-amber-400 disabled:opacity-60">
                    <option value="">เลือกจังหวัด</option>
                    <template x-for="p in provinces" :key="p.code"><option :value="p.code" x-text="p.name" :selected="p.code === picker.province"></option></template>
                </select>
            </label>
            <label class="block text-sm font-semibold">อำเภอ / เขต
                <select x-model="picker.amphoe" :disabled="!picker.province" class="mt-1 w-full rounded-xl border-0 bg-white px-3 py-3 text-base text-slate-900 focus:ring-2 focus:ring-amber-400 disabled:opacity-60">
                    <option value="">เลือกอำเภอ</option>
                    <template x-for="a in amphoes" :key="a.code"><option :value="a.code" x-text="a.name" :selected="a.code === picker.amphoe"></option></template>
                </select>
            </label>
            <button type="button" @click="pickAmphoe()" :disabled="!picker.amphoe || loading" class="{{ $gold }}">ดูเขตนี้</button>
        </div>
        <p x-show="note" x-cloak x-text="note" role="status" class="relative mt-4 rounded-2xl bg-amber-300/15 px-4 py-3 text-sm text-amber-100 ring-1 ring-amber-300/40"></p>
    </section>

    {{-- ===== ยังไม่รู้เขต / โหลดไม่สำเร็จ ===== --}}
    <section x-show="!loading && !zones.length" x-cloak class="{{ $card }} px-6 py-12 text-center">
        <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-amber-100 text-2xl text-amber-600 dark:bg-amber-400/15 dark:text-amber-300"><i class="fa-solid fa-map-location-dot"></i></span>
        <h2 class="mt-4 text-xl font-bold text-slate-900 dark:text-white" x-text="status === 'error' ? 'โหลดข้อมูลเขตไม่สำเร็จ' : 'บอกตำแหน่งของคุณก่อน'"></h2>
        <p class="mx-auto mt-2 max-w-md text-sm text-slate-600 dark:text-slate-300" x-text="status === 'error' ? 'ตรวจอินเทอร์เน็ตแล้วลองอีกครั้ง' : 'แล้วเราจะแสดงผู้จัดการเขตที่ดูแลพื้นที่ใกล้คุณ ตำแหน่งนี้ใช้หาเขตเท่านั้น ไม่มีการบันทึก'"></p>
        <button type="button" x-show="status === 'error'" @click="find({})" class="{{ $navy }} mt-5">ลองอีกครั้ง</button>
    </section>
    <div x-show="loading && !zones.length" class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_24rem]" aria-hidden="true">
        <div class="h-80 animate-pulse rounded-3xl bg-slate-200/70 dark:bg-white/5"></div>
        <div class="h-80 animate-pulse rounded-3xl bg-slate-200/70 dark:bg-white/5"></div>
    </div>

    {{-- ===== เขตใกล้คุณ ===== --}}
    <div x-show="zones.length" x-cloak class="grid items-start gap-5 transition-opacity lg:grid-cols-[minmax(0,1fr)_24rem]" :class="loading ? 'opacity-60' : ''" :aria-busy="loading">

        {{-- รายละเอียดเขตที่เลือก (มือถืออยู่บนสุด) --}}
        <section x-ref="detail" data-tour="network.zone-near.detail" class="{{ $card }} scroll-mt-24 overflow-hidden lg:order-2 lg:sticky lg:top-24" aria-label="ผู้จัดการของเขตที่เลือก">
            <template x-if="zone">
                <div>
                    <div class="border-b border-slate-100 p-5 dark:border-white/10">
                        <p class="text-sm font-semibold text-amber-700 dark:text-amber-300" x-text="zone.code === here ? hereWord : 'ห่างจาก' + hereWord + 'ราว ' + zone.km + ' กม.'"></p>
                        <h2 class="mt-0.5 text-xl font-bold text-slate-900 dark:text-white" x-text="zone.label"></h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300" x-show="zone.shops" x-text="'มีร้านในระบบ ' + zone.shops.toLocaleString('th-TH') + ' ร้าน'"></p>
                    </div>
                    <div class="flex flex-col gap-4 p-5">
                        <template x-if="zoneManager">
                            <div class="space-y-4">
                                <div class="flex items-center gap-4">
                                    <img :src="zoneManager.photo" alt="" class="h-16 w-16 shrink-0 rounded-2xl object-cover ring-2" :style="'--tw-ring-color:' + zoneManager.color">
                                    <div class="min-w-0">
                                        <p class="text-sm text-slate-500 dark:text-slate-400">ผู้จัดการเขต</p>
                                        <p class="break-words text-lg font-bold text-slate-900 dark:text-white" x-text="zoneManager.name"></p>
                                    </div>
                                </div>
                                <div x-show="zoneManager.office" class="space-y-2 rounded-2xl bg-slate-50 p-4 text-sm text-slate-700 dark:bg-white/5 dark:text-slate-200">
                                    <p class="font-semibold text-slate-900 dark:text-white"><i class="fa-solid fa-building mr-1.5 text-amber-600 dark:text-amber-300"></i><span x-text="zoneManager.office?.name || 'ออฟฟิศผู้จัดการเขต'"></span></p>
                                    <p x-show="zoneManager.office?.hours"><i class="fa-regular fa-clock mr-1.5 opacity-60"></i><span x-text="zoneManager.office?.hours"></span></p>
                                    <p x-show="zoneManager.office?.address" class="break-words" x-text="zoneManager.office?.address"></p>
                                    <a :href="zoneManager.office ? navUrl(zoneManager.office) : null" target="_blank" rel="noopener" class="inline-flex min-h-[44px] items-center gap-2 font-semibold text-indigo-700 hover:underline dark:text-indigo-300"><i class="fa-solid fa-diamond-turn-right"></i> นำทางไปออฟฟิศ</a>
                                </div>
                                <button type="button" x-show="zoneManager.id !== me.id" @click="chatWith(zoneManager, zone)" class="{{ $navy }} w-full"><i class="fa-solid fa-comment-dots"></i> แชทกับผู้จัดการเขต</button>
                            </div>
                        </template>
                        <template x-if="!zoneManager">
                            <div class="space-y-4">
                                <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">เขตนี้ยังไม่มีผู้จัดการเขต ทีมงานไทยพร้อมดูแลให้โดยตรง</p>
                                <a href="{{ route('user.tickets.create') }}" class="{{ $navy }} w-full"><i class="fa-solid fa-headset"></i> ติดต่อทีมงาน</a>
                            </div>
                        </template>
                        <button type="button" data-tour="network.zone-near.complain" @click="openComplaint(zone.code)" class="{{ $soft }} w-full"><i class="fa-solid fa-bullhorn text-rose-500"></i> ร้องเรียนเรื่องในเขตนี้</button>
                    </div>
                </div>
            </template>
        </section>

        <div class="min-w-0 space-y-5 lg:order-1">
            {{-- แผนที่เล็ก: หมายเลขตรงกับรายการด้านล่าง (คีย์บอร์ด/โปรแกรมอ่านจอใช้รายการแทน) --}}
            <section x-show="map.shapes.length" class="{{ $card }} overflow-hidden">
                <div x-html="mapSvg" @click="pickOnMap($event)" class="bg-sky-50 dark:bg-[#0a1230]"></div>
                <div class="flex flex-wrap gap-x-5 gap-y-1 border-t border-slate-100 px-5 py-3 text-sm text-slate-600 dark:border-white/10 dark:text-slate-300">
                    <span class="inline-flex items-center gap-2"><i class="h-3.5 w-3.5 rounded bg-indigo-300 ring-1 ring-slate-400 dark:bg-indigo-500/70"></i>มีผู้จัดการเขต</span>
                    <span class="inline-flex items-center gap-2"><i class="h-3.5 w-3.5 rounded bg-white ring-1 ring-slate-400 dark:bg-white/15"></i>ทีมงานดูแล</span>
                    <span class="inline-flex items-center gap-2"><i class="h-3.5 w-3.5 rounded-full bg-amber-400/60"></i><span x-text="hereWord"></span></span>
                </div>
            </section>

            <section data-tour="network.zone-near.list" class="{{ $card }} p-2 sm:p-3" aria-labelledby="zn-list-h">
                <h2 id="zn-list-h" class="px-3 pb-2 pt-3 text-lg font-bold text-slate-900 dark:text-white" x-text="hereWord + 'และเขตรอบ ๆ'"></h2>
                <ul>
                    <template x-for="(z, i) in zones" :key="z.code">
                        <li>
                            <button type="button" @click="select(z.code, true)" :aria-pressed="z.code === selected"
                                    class="flex min-h-[64px] w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-left transition"
                                    :class="z.code === selected ? 'bg-amber-50 ring-1 ring-amber-300 dark:bg-amber-400/10 dark:ring-amber-300/40' : 'hover:bg-slate-50 dark:hover:bg-white/5'">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-sm font-bold" :class="z.code === selected ? 'bg-amber-400 text-slate-900' : 'bg-[#14224d] text-white'" x-text="i + 1"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-semibold text-slate-900 dark:text-white" x-text="z.label"></span>
                                    <span class="block text-sm text-slate-600 dark:text-slate-300" x-text="z.manager && managerById[z.manager] ? managerById[z.manager].name : 'ยังไม่มีผู้จัดการเขต'"></span>
                                </span>
                                <span class="shrink-0 text-right text-sm text-slate-500 dark:text-slate-400" x-text="z.code === here ? (from === 'picked' ? 'ที่เลือก' : 'คุณอยู่ที่นี่') : z.km + ' กม.'"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </section>

            @if ($canBook || \App\Services\ZoneManagerQualification::enabled())
                <section class="{{ $card }} flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="font-bold text-slate-900 dark:text-white">อยากเป็นผู้จัดการเขต?</h2>
                        <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $canBook ? 'บัญชีของคุณจองเขตที่ยังว่างได้ ดูแผนที่แล้วเลือกเขตของคุณ' : 'เข้ารับการสอบให้ผ่านครบก่อน แล้วจึงจองเขตและเริ่มทำผลงานได้' }}</p>
                    </div>
                    <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                        @if (\App\Services\ZoneManagerQualification::enabled())
                            <a href="{{ route('user.zone-map.qualification') }}" class="{{ $soft }}"><i class="fa-solid fa-list-check text-amber-600 dark:text-amber-300"></i> {{ $canBook ? 'ดูความคืบหน้า' : 'เข้ารับการสอบเป็นผู้จัดการเขต' }}</a>
                        @endif
                        @if ($canBook)
                            <a href="{{ route('user.zone-map.index', ['view' => 'book']) }}" class="{{ $soft }}"><i class="fa-solid fa-map text-amber-600 dark:text-amber-300"></i> เปิดแผนที่จองเขต</a>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>

    {{-- ===== กล่องแชท / ร้องเรียน (มือถือเลื่อนขึ้นจากล่าง · จอใหญ่ชิดขวา) ===== --}}
    <template x-teleport="body">
        <div x-show="chat.open || complaint.open" x-cloak class="fixed inset-0 z-[120]">
            <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-sm" @click="closeSheet()" x-show="chat.open || complaint.open" x-transition.opacity></div>

            {{-- แชท --}}
            <section x-show="chat.open" x-ref="chatBox" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="zn-chat-h"
                     x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full sm:translate-x-full sm:translate-y-0" x-transition:enter-end="translate-x-0 translate-y-0"
                     class="absolute inset-x-0 bottom-0 flex h-[88dvh] flex-col overflow-hidden rounded-t-3xl bg-white text-slate-900 shadow-2xl outline-none dark:bg-[#101b3b] dark:text-white sm:inset-y-0 sm:left-auto sm:right-0 sm:h-full sm:w-[26rem] sm:rounded-none">
                <header class="flex items-center gap-3 border-b border-slate-200 px-3 py-3 dark:border-white/10">
                    <button type="button" x-show="chat.peer" @click="backToThreads()" class="flex h-11 w-11 items-center justify-center rounded-xl hover:bg-slate-100 dark:hover:bg-white/10" aria-label="กลับไปรายการข้อความ"><i class="fa-solid fa-chevron-left"></i></button>
                    <img x-show="chat.peer" :src="chat.peer?.photo || null" alt="" class="h-10 w-10 rounded-full object-cover">
                    <h2 id="zn-chat-h" class="min-w-0 flex-1 truncate px-1 text-lg font-bold" x-text="chat.peer ? chat.peer.name : 'ข้อความของคุณ'"></h2>
                    <button type="button" @click="closeSheet()" class="flex h-11 w-11 items-center justify-center rounded-xl hover:bg-slate-100 dark:hover:bg-white/10" aria-label="ปิด"><i class="fa-solid fa-xmark text-lg"></i></button>
                </header>

                <div x-show="!chat.peer" class="flex-1 overflow-y-auto overscroll-contain p-2">
                    <template x-for="t in chat.threads" :key="t.user_id">
                        <button type="button" @click="openThread(t)" class="flex min-h-[64px] w-full items-center gap-3 rounded-2xl px-3 py-2 text-left hover:bg-slate-50 dark:hover:bg-white/5">
                            <img :src="t.photo" alt="" class="h-11 w-11 rounded-full object-cover">
                            <span class="min-w-0 flex-1"><span class="block truncate font-semibold" x-text="t.name"></span><span class="block truncate text-sm text-slate-500 dark:text-slate-400" x-text="t.last"></span></span>
                            <span x-show="t.unread" class="rounded-full bg-rose-500 px-2 text-xs font-bold leading-6 text-white" x-text="t.unread"></span>
                        </button>
                    </template>
                    <p x-show="!chat.threads.length" class="px-6 py-16 text-center text-slate-500 dark:text-slate-400">ยังไม่มีข้อความ<br>เลือกเขตแล้วกดแชทกับผู้จัดการเขตเพื่อเริ่มคุย</p>
                </div>

                <div x-show="chat.peer" class="flex min-h-0 flex-1 flex-col">
                    <div x-ref="chatList" class="flex-1 space-y-2.5 overflow-y-auto overscroll-contain bg-slate-50 px-4 py-4 dark:bg-[#0a1230]" aria-live="polite">
                        <p x-show="chat.loading" class="py-8 text-center text-slate-500">กำลังโหลด…</p>
                        <template x-for="m in chat.messages" :key="m.id">
                            <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
                                <div class="max-w-[82%] rounded-2xl px-4 py-2.5 text-[15px]" :class="m.mine ? 'rounded-br-md bg-[#14224d] text-white dark:bg-indigo-500' : 'rounded-bl-md bg-white ring-1 ring-slate-200 dark:bg-white/10 dark:ring-white/10'">
                                    <p x-show="m.amp" class="mb-0.5 text-xs opacity-75" x-text="m.amp"></p>
                                    <p class="whitespace-pre-line break-words" x-text="m.body"></p>
                                    <p class="mt-0.5 text-right text-[11px] opacity-70" x-text="timeText(m.at)"></p>
                                </div>
                            </div>
                        </template>
                        <p x-show="!chat.loading && !chat.messages.length" class="py-10 text-center text-slate-500 dark:text-slate-400">พิมพ์ข้อความถึงผู้จัดการเขตได้เลย</p>
                    </div>
                    <form @submit.prevent="sendChat()" class="flex items-end gap-2 border-t border-slate-200 p-3 pb-[max(.75rem,env(safe-area-inset-bottom))] dark:border-white/10">
                        <textarea x-ref="chatInput" x-model="chat.draft" rows="2" maxlength="1000" placeholder="พิมพ์ข้อความ…" aria-label="ข้อความ" @keydown.enter="if (!$event.shiftKey && !$event.isComposing) { $event.preventDefault(); sendChat(); }" class="{{ $field }} flex-1 resize-none"></textarea>
                        <button type="submit" :disabled="chat.sending || !chat.draft.trim()" class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-amber-400 text-lg text-slate-900 transition hover:bg-amber-300 disabled:opacity-50" aria-label="ส่งข้อความ"><i class="fa-solid" :class="chat.sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i></button>
                    </form>
                </div>
            </section>

            {{-- ร้องเรียน --}}
            <section x-show="complaint.open" x-ref="complaintBox" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="zn-cp-h"
                     x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full sm:translate-x-full sm:translate-y-0" x-transition:enter-end="translate-x-0 translate-y-0"
                     class="absolute inset-x-0 bottom-0 flex max-h-[92dvh] flex-col overflow-hidden rounded-t-3xl bg-white text-slate-900 shadow-2xl outline-none dark:bg-[#101b3b] dark:text-white sm:inset-y-0 sm:left-auto sm:right-0 sm:max-h-none sm:w-[28rem] sm:rounded-none">
                <header class="flex items-center gap-3 border-b border-slate-200 px-5 py-3 dark:border-white/10">
                    <h2 id="zn-cp-h" class="flex-1 text-lg font-bold" x-text="complaint.done ? 'ส่งเรื่องแล้ว' : 'ร้องเรียนเรื่องในพื้นที่'"></h2>
                    <button type="button" @click="closeSheet()" class="flex h-11 w-11 items-center justify-center rounded-xl hover:bg-slate-100 dark:hover:bg-white/10" aria-label="ปิด"><i class="fa-solid fa-xmark text-lg"></i></button>
                </header>

                <form x-show="!complaint.done" @submit.prevent="sendComplaint()" class="flex min-h-0 flex-1 flex-col">
                    <div class="min-h-0 flex-1 space-y-5 overflow-y-auto overscroll-contain p-5">
                        <label class="block font-semibold">เขตที่เกิดเรื่อง
                            <select x-model="complaint.code" class="{{ $field }} mt-1.5 font-normal">
                                <template x-for="z in zones" :key="z.code"><option :value="z.code" x-text="z.label" :selected="z.code === complaint.code"></option></template>
                            </select>
                        </label>
                        <fieldset>
                            <legend class="mb-1.5 font-semibold">เรื่องอะไร</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($topics as $key => $name)
                                    <label class="cursor-pointer">
                                        <input type="radio" name="zn-topic" value="{{ $key }}" x-model="complaint.topic" class="peer sr-only">
                                        <span class="inline-flex min-h-[44px] items-center rounded-full px-4 ring-1 ring-slate-300 transition peer-checked:bg-[#14224d] peer-checked:font-semibold peer-checked:text-white peer-checked:ring-[#14224d] peer-focus-visible:outline peer-focus-visible:outline-2 peer-focus-visible:outline-amber-500 dark:ring-white/20 dark:peer-checked:bg-amber-400 dark:peer-checked:text-slate-900">{{ $name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                        <label class="block font-semibold">รายละเอียด
                            <textarea x-model="complaint.details" rows="6" maxlength="2000" placeholder="เกิดอะไรขึ้น ที่ไหน เมื่อไหร่ ถ้ามีเลขออเดอร์หรือชื่อร้าน ใส่มาด้วย" class="{{ $field }} mt-1.5 font-normal"></textarea>
                            <span class="mt-1 block text-right text-xs font-normal text-slate-500 dark:text-slate-400" x-text="complaint.details.length.toLocaleString('th-TH') + ' / 2,000'"></span>
                        </label>
                        <label x-show="canTell" class="flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-4 dark:bg-white/5">
                            <input type="checkbox" x-model="complaint.tell" class="mt-0.5 h-5 w-5 rounded border-slate-400 text-amber-500 focus:ring-amber-500">
                            <span><b>ให้ผู้จัดการเขตช่วยดูด้วย</b><span class="block text-sm text-slate-600 dark:text-slate-300">ผู้จัดการเขตจะเห็นชื่อคุณและเรื่องนี้ในแชท แล้วคุยต่อกันได้</span></span>
                        </label>
                        <p x-show="complaint.topic === 'manager'" class="rounded-2xl bg-slate-50 p-4 text-sm text-slate-600 dark:bg-white/5 dark:text-slate-300">เรื่องนี้ส่งถึงทีมงานเท่านั้น ผู้จัดการเขตไม่เห็น</p>
                    </div>
                    <div class="border-t border-slate-200 p-4 pb-[max(1rem,env(safe-area-inset-bottom))] dark:border-white/10">
                        <p x-show="complaint.error" x-text="complaint.error" role="alert" class="mb-3 rounded-xl bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-700 dark:bg-rose-500/15 dark:text-rose-200"></p>
                        <button type="submit" :disabled="complaint.sending" class="{{ $gold }} w-full" x-text="complaint.sending ? 'กำลังส่ง…' : 'ส่งเรื่องถึงทีมงาน'"></button>
                    </div>
                </form>

                <div x-show="complaint.done" class="space-y-5 p-6 text-center">
                    <span class="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-2xl text-emerald-600 dark:bg-emerald-400/15 dark:text-emerald-300"><i class="fa-solid fa-check"></i></span>
                    <div>
                        <p class="text-lg font-bold" x-text="complaint.done?.message"></p>
                        <p class="mt-1 text-slate-600 dark:text-slate-300">เลขที่เรื่อง <b x-text="complaint.done?.ticket_number"></b></p>
                        <p x-show="complaint.done?.manager" class="mt-1 text-sm text-slate-600 dark:text-slate-300" x-text="complaint.done?.manager + ' ได้รับเรื่องในแชทแล้ว'"></p>
                    </div>
                    <div class="grid gap-2">
                        <a :href="complaint.done?.ticket_url" class="{{ $navy }}">ติดตามเรื่องนี้</a>
                        <button type="button" x-show="complaint.done?.manager && managerById[complaintZone?.manager]" @click="chatWith(managerById[complaintZone.manager])" class="{{ $soft }}">เปิดแชทกับผู้จัดการเขต</button>
                    </div>
                </div>
            </section>
        </div>
    </template>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/zone-nearby.js'])
@endpush
