{{--
 | แผนที่เขตผู้จัดการสายงาน (2026-12-17)
 | ดีไซน์ตามม็อกอัปจาก ChatGPT (docs/design/zone-map/*.png): กระจกมืด ม่วง-ฟ้า-ทอง
 | ตัวแผนที่/ตรรกะอยู่ที่ resources/js/zone-map.js (D3 + Alpine) · API อยู่ที่ ZoneMapController
 --}}
@extends('layouts.user-nova')

@section('title', 'แผนที่เขตผู้จัดการสายงาน')

@php
    $zmCfg = [
        'topoUrl' => $topoUrl,
        'mapsKey' => $mapsKey,
        'urls' => [
            'data' => route('user.zone-map.data'),
            'profile' => route('user.zone-map.profile'),
            'claim' => route('user.zone-map.claim'),
            'office' => route('user.zone-map.office'),
            'chat' => url('/user/zone-map/chat'),
        ],
    ];
@endphp

@push('styles')
<style>
    /* สีของแผนที่ (SVG ที่ D3 สร้าง — ใช้คลาส Tailwind กับ fill ที่เปลี่ยนตามข้อมูลไม่ได้ จึงต้องมีชุดนี้) */
    #zone-map-app { --zm-free: #e2e8f0; --zm-line: rgba(255,255,255,.9); --zm-pro: rgba(30,41,59,.35); --zm-reg: rgba(30,41,59,.7); --zm-label: #1e293b; --zm-label-halo: rgba(255,255,255,.9); }
    .dark #zone-map-app { --zm-free: rgba(148,163,184,.16); --zm-line: rgba(15,23,42,.85); --zm-pro: rgba(226,232,240,.28); --zm-reg: rgba(226,232,240,.6); --zm-label: #f8fafc; --zm-label-halo: rgba(15,23,42,.85); }
    #zone-map-app .zm-area { fill: var(--zm-free); stroke: var(--zm-line); stroke-width: .6; fill-opacity: .92; transition: fill .6s ease, opacity .45s ease, fill-opacity .3s; animation: zm-in .8s cubic-bezier(.2,.8,.2,1) backwards; }
    #zone-map-app .zm-area:hover { fill-opacity: 1; filter: brightness(1.15) saturate(1.2); }
    #zone-map-app .zm-dim { opacity: .28; }
    #zone-map-app .zm-pro path { fill: none; stroke: var(--zm-pro); stroke-width: 1.1; }
    #zone-map-app .zm-reg path { fill: none; stroke: var(--zm-reg); stroke-width: 2.2; }
    #zone-map-app .zm-selected { fill: rgba(251,191,36,.22); stroke: #fbbf24; stroke-width: 3.5; animation: zm-pulse 1.6s ease-in-out infinite; }
    #zone-map-app .zm-label { fill: var(--zm-label); stroke: var(--zm-label-halo); paint-order: stroke; font-weight: 600; font-family: Anuphan, sans-serif; animation: zm-fade .5s ease backwards; }
    #zone-map-app .zm-pin-drop { animation: zm-drop .65s cubic-bezier(.2,1.5,.4,1) backwards; }
    @keyframes zm-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    @keyframes zm-fade { from { opacity: 0; } to { opacity: 1; } }
    @keyframes zm-pulse { 0%,100% { stroke-opacity: 1; } 50% { stroke-opacity: .35; } }
    @keyframes zm-drop { from { opacity: 0; transform: translateY(-18px) scale(.6); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { #zone-map-app .zm-area, #zone-map-app .zm-pin-drop, #zone-map-app .zm-selected, #zone-map-app .zm-label { animation: none; } }
</style>
@endpush

@section('content')
<div id="zone-map-app" x-ignore x-data="zoneMap(@js($zmCfg))" class="relative space-y-4 pb-28 text-slate-800 dark:text-slate-100">

    {{-- หัวเรื่อง --}}
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-950 via-violet-900 to-sky-900 p-5 text-white shadow-xl ring-1 ring-white/10 md:p-6">
        <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-amber-400/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-20 left-10 h-56 w-56 rounded-full bg-fuchsia-500/20 blur-3xl"></div>
        <div class="relative flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
            <div class="flex items-center gap-4">
                <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-300 to-amber-500 text-3xl shadow-lg shadow-amber-500/30">🗺️</div>
                <div>
                    <h1 class="text-2xl font-bold tracking-tight md:text-3xl">แผนที่เขตผู้จัดการสายงาน</h1>
                    <p class="text-sm text-indigo-100/80">จองพื้นที่ดูแล · ปักหมุดออฟฟิศ · คุยกับผู้จัดการเขตคนอื่น</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="openOfficeTab()" class="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-gradient-to-r from-amber-300 to-amber-500 px-4 py-2 font-semibold text-indigo-950 shadow-lg shadow-amber-500/30 transition hover:-translate-y-0.5 hover:shadow-amber-500/50">
                    <span>🏢</span> ปักหมุดออฟฟิศ
                </button>
                <button type="button" @click="openChat(); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="relative inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-white/10 px-4 py-2 font-semibold ring-1 ring-white/25 backdrop-blur transition hover:bg-white/20">
                    <span>💬</span> แชทผู้จัดการเขต
                    <span x-show="me.unread > 0" x-cloak x-text="me.unread" class="absolute -right-2 -top-2 min-w-[1.4rem] rounded-full bg-rose-500 px-1.5 text-center text-xs font-bold leading-6 text-white shadow"></span>
                </button>
            </div>
        </div>
    </div>

    <div class="grid gap-4 xl:grid-cols-[18rem_minmax(0,1fr)_22rem]">

        {{-- ========== ซ้าย: รายชื่อผู้จัดการเขต ========== --}}
        <aside class="order-3 space-y-3 xl:order-1">
            <div class="rounded-2xl bg-white/80 p-4 shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/70 dark:ring-white/10">
                <div class="flex items-center gap-2 text-sm font-semibold text-slate-500 dark:text-slate-400">📍 พื้นที่ที่จองแล้วทั่วประเทศ</div>
                <div class="mt-1 flex items-end gap-1">
                    <span class="text-3xl font-bold text-violet-600 dark:text-amber-300" x-text="counter.toLocaleString('th-TH')">0</span>
                    <span class="pb-1 text-slate-500 dark:text-slate-400">/ <span x-text="total.toLocaleString('th-TH')"></span> อำเภอ</span>
                </div>
                <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-200 dark:bg-white/10">
                    <div class="h-full rounded-full bg-gradient-to-r from-violet-500 via-sky-400 to-amber-400 transition-all duration-1000" :style="'width:' + (ready ? percent : 0) + '%'"></div>
                </div>
                <div class="mt-1 text-right text-xs text-slate-500 dark:text-slate-400"><span x-text="percent"></span>%</div>
            </div>

            <div class="rounded-2xl bg-white/80 p-3 shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/70 dark:ring-white/10">
                <label class="relative block">
                    <span class="sr-only">ค้นหา</span>
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">🔍</span>
                    <input type="search" x-model.debounce.250ms="search" placeholder="ค้นหาชื่อ จังหวัด หรืออำเภอ" class="w-full rounded-xl border-0 bg-slate-100 py-2.5 pl-9 pr-3 text-sm ring-1 ring-transparent focus:ring-violet-400 dark:bg-white/5 dark:text-white dark:placeholder-slate-500">
                </label>

                <template x-if="placeResults.length">
                    <div class="mt-2 space-y-1">
                        <template x-for="r in placeResults" :key="r.kind + r.code">
                            <button type="button" @click="pickPlace(r)" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-violet-50 dark:hover:bg-white/10">
                                <span x-text="r.kind === 'province' ? '🏙️' : '📍'"></span><span x-text="r.label"></span>
                            </button>
                        </template>
                    </div>
                </template>

                <div class="mt-3 max-h-[28rem] space-y-1.5 overflow-y-auto pr-1">
                    <template x-for="m in filteredManagers" :key="m.id">
                        <button type="button" @click="toggleFocus(m)"
                                class="group flex w-full items-center gap-3 rounded-xl p-2.5 text-left transition hover:bg-violet-50 dark:hover:bg-white/5"
                                :class="focusManager === m.id ? 'bg-violet-100 ring-1 ring-violet-400 dark:bg-violet-500/20' : ''">
                            <span class="relative shrink-0">
                                <img :src="m.photo" alt="" class="h-11 w-11 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + m.color" loading="lazy">
                                <span x-show="m.office" class="absolute -bottom-1 -right-1 text-xs">🏢</span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold" x-text="m.name"></span>
                                <span class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    <span class="h-2.5 w-2.5 shrink-0 rounded-sm" :style="'background:' + m.color"></span>
                                    <span class="truncate" x-text="m.provinces.length ? m.provinces.join(', ') : 'ยังไม่จองพื้นที่'"></span>
                                </span>
                            </span>
                            <span class="shrink-0 text-right text-xs text-slate-500 dark:text-slate-400">ดูแล<br><b class="text-sm text-slate-800 dark:text-white" x-text="m.count"></b> อำเภอ</span>
                        </button>
                    </template>
                    <p x-show="ready && !filteredManagers.length" x-cloak class="px-2 py-6 text-center text-sm text-slate-500 dark:text-slate-400">ยังไม่มีผู้จัดการเขต — เป็นคนแรกที่จองพื้นที่ได้เลย</p>
                </div>

                <button type="button" @click="tab = 'profile'; $refs.panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' })"
                        class="mt-3 flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-amber-300 to-amber-500 font-bold text-indigo-950 shadow-lg shadow-amber-500/25 transition hover:-translate-y-0.5">
                    👥 <span x-text="me.profile ? 'แก้ไขโปรไฟล์ของฉัน' : 'สมัครเป็นผู้จัดการเขต'"></span>
                </button>
            </div>
        </aside>

        {{-- ========== กลาง: แผนที่ ========== --}}
        <section class="order-1 xl:order-2">
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-b from-slate-100 to-indigo-100 shadow-xl ring-1 ring-slate-200 dark:from-slate-950 dark:via-indigo-950 dark:to-violet-950 dark:ring-white/10">
                {{-- breadcrumb + ปุ่มระดับ --}}
                <div class="absolute inset-x-3 top-3 z-10 flex flex-wrap items-center justify-between gap-2">
                    <nav class="flex flex-wrap items-center gap-1 rounded-xl bg-white/80 px-3 py-2 text-sm shadow ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/70 dark:ring-white/10" aria-label="ระดับแผนที่">
                        <template x-for="(c, i) in crumbs" :key="i">
                            <span class="flex items-center gap-1">
                                <span x-show="i > 0" class="text-slate-400">›</span>
                                <button type="button" @click="c.go()" class="font-semibold hover:text-violet-600 dark:hover:text-amber-300" :class="i === crumbs.length - 1 ? 'text-violet-700 dark:text-amber-300' : ''" x-text="c.label"></button>
                            </span>
                        </template>
                    </nav>
                    <div class="flex items-center gap-1 rounded-xl bg-white/80 p-1 text-xs shadow ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/70 dark:ring-white/10">
                        <span class="px-2 text-slate-500 dark:text-slate-400">ระดับ:</span>
                        <span class="rounded-lg px-2.5 py-1" :class="level === 'country' || level === 'region' ? 'bg-violet-600 text-white' : ''">ภาค</span>
                        <span class="rounded-lg px-2.5 py-1" :class="level === 'region' ? 'bg-violet-600 text-white' : ''">จังหวัด</span>
                        <span class="rounded-lg px-2.5 py-1" :class="level === 'province' ? 'bg-amber-400 text-indigo-950' : ''">อำเภอ</span>
                    </div>
                </div>

                <div x-ref="mapBox" class="relative h-[68vh] min-h-[440px] w-full xl:h-[calc(100vh-12rem)] xl:min-h-[640px]"
                     @mouseleave="hover.show = false">
                    {{-- กำลังโหลด --}}
                    <div x-show="!ready && !loadError" class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-slate-500 dark:text-slate-300">
                        <div class="h-12 w-12 animate-spin rounded-full border-4 border-violet-300 border-t-amber-400"></div>
                        <span class="text-sm">กำลังโหลดแผนที่ประเทศไทย…</span>
                    </div>
                    <div x-show="loadError" x-cloak class="absolute inset-0 flex items-center justify-center p-6 text-center text-rose-600 dark:text-rose-300" x-text="loadError"></div>

                    {{-- ป้ายลอยตอนชี้ --}}
                    <div x-show="hover.show" x-cloak class="pointer-events-none absolute z-20 -translate-x-1/2 -translate-y-[130%] whitespace-nowrap rounded-xl bg-slate-900/90 px-3 py-1.5 text-center text-white shadow-xl ring-1 ring-white/10"
                         :style="'left:' + hover.x + 'px;top:' + hover.y + 'px'">
                        <div class="text-sm font-semibold" x-text="hover.title"></div>
                        <div class="text-xs text-slate-300" x-text="hover.sub"></div>
                    </div>
                </div>

                {{-- ปุ่มซูม --}}
                <div class="absolute bottom-4 right-3 z-10 flex flex-col overflow-hidden rounded-xl bg-white/85 shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/75 dark:ring-white/10">
                    <button type="button" @click="zoomBy(1.6)" class="h-11 w-11 text-xl hover:bg-violet-100 dark:hover:bg-white/10" aria-label="ซูมเข้า">＋</button>
                    <button type="button" @click="zoomBy(1 / 1.6)" class="h-11 w-11 text-xl hover:bg-violet-100 dark:hover:bg-white/10" aria-label="ซูมออก">－</button>
                    <button type="button" @click="resetView()" class="h-11 w-11 hover:bg-violet-100 dark:hover:bg-white/10" aria-label="ดูทั้งประเทศ">🇹🇭</button>
                </div>

                {{-- คำอธิบายสี --}}
                <div x-show="ready" x-cloak class="absolute bottom-4 left-3 z-10 hidden max-w-[15rem] md:block rounded-xl bg-white/85 p-3 text-xs shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/75 dark:ring-white/10">
                    <div class="mb-1.5 font-semibold">สัญลักษณ์บนแผนที่</div>
                    <div class="space-y-1">
                        <div class="flex items-center gap-2"><span>🏢</span> หมุดออฟฟิศ</div>
                        <template x-for="m in legend" :key="'lg' + m.id">
                            <div class="flex items-center gap-2"><span class="h-3 w-3 shrink-0 rounded-sm" :style="'background:' + m.color"></span><span class="truncate" x-text="'ดูแลโดย ' + m.name"></span></div>
                        </template>
                        <div class="flex items-center gap-2"><span class="h-3 w-3 shrink-0 rounded-sm bg-slate-200 ring-1 ring-slate-300 dark:bg-slate-400/20 dark:ring-white/20"></span> ยังว่าง</div>
                    </div>
                </div>
            </div>
            <p class="mt-2 text-right text-[11px] text-slate-400">ข้อมูลขอบเขตการปกครอง: OpenGISData-Thailand (CC BY 4.0)</p>
        </section>

        {{-- ========== ขวา: รายละเอียด / โปรไฟล์ / ออฟฟิศ / แชท ========== --}}
        <aside class="order-2 space-y-4 xl:order-3">
            <div x-ref="panel" class="scroll-mt-24 overflow-hidden rounded-2xl bg-white/85 shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/75 dark:ring-white/10">
                <div class="flex border-b border-slate-200 text-sm dark:border-white/10">
                    <button type="button" @click="tab = 'area'" class="min-h-[44px] flex-1 font-semibold" :class="tab === 'area' || tab === 'officeView' ? 'border-b-2 border-violet-500 text-violet-700 dark:text-amber-300' : 'text-slate-500'">📍 พื้นที่</button>
                    <button type="button" @click="tab = 'profile'" class="min-h-[44px] flex-1 font-semibold" :class="tab === 'profile' ? 'border-b-2 border-violet-500 text-violet-700 dark:text-amber-300' : 'text-slate-500'">👤 โปรไฟล์</button>
                    <button type="button" @click="openOfficeTab()" class="min-h-[44px] flex-1 font-semibold" :class="tab === 'office' ? 'border-b-2 border-violet-500 text-violet-700 dark:text-amber-300' : 'text-slate-500'">🏢 ออฟฟิศ</button>
                </div>

                {{-- ---- แท็บพื้นที่ ---- --}}
                <div x-show="tab === 'area'" class="p-4">
                    <template x-if="selectedInfo">
                        <div class="space-y-3">
                            <div>
                                <div class="text-xs text-slate-500 dark:text-slate-400" x-text="selectedInfo.region + ' · จ.' + selectedInfo.province"></div>
                                <h2 class="text-2xl font-bold" x-text="'อ.' + selectedInfo.name"></h2>
                            </div>
                            <template x-if="!selectedInfo.owner">
                                <div class="flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30">✅ สถานะ: ว่าง พร้อมให้จอง</div>
                            </template>
                            <template x-if="selectedInfo.owner">
                                <div class="flex items-center gap-3 rounded-xl bg-violet-50 px-3 py-2 ring-1 ring-violet-200 dark:bg-violet-500/10 dark:ring-violet-500/30">
                                    <img :src="selectedInfo.owner.photo" alt="" class="h-10 w-10 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + selectedInfo.owner.color">
                                    <div class="text-sm">
                                        <div class="font-semibold" x-text="selectedInfo.mine ? 'คุณดูแลพื้นที่นี้' : 'จองแล้วโดย'"></div>
                                        <div x-show="!selectedInfo.mine" class="text-slate-600 dark:text-slate-300" x-text="selectedInfo.owner.name"></div>
                                    </div>
                                </div>
                            </template>

                            <div class="grid gap-2">
                                <button type="button" x-show="!selectedInfo.owner" @click="claimSelected()" :disabled="busy"
                                        class="min-h-[48px] rounded-xl bg-gradient-to-r from-amber-300 to-amber-500 font-bold text-indigo-950 shadow-lg shadow-amber-500/25 transition hover:-translate-y-0.5 disabled:opacity-60">
                                    📅 จองพื้นที่นี้
                                </button>
                                <button type="button" x-show="selectedInfo.mine" @click="releaseSelected()" :disabled="busy"
                                        class="min-h-[48px] rounded-xl bg-rose-50 font-bold text-rose-600 ring-1 ring-rose-300 transition hover:bg-rose-100 disabled:opacity-60 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/40">
                                    ✖ ยกเลิกการจอง
                                </button>
                                <button type="button" x-show="selectedInfo.owner && !selectedInfo.mine" @click="openChat(selectedInfo.owner.id, selectedInfo.code); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                                        class="min-h-[48px] rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 font-bold text-white shadow-lg shadow-violet-500/30 transition hover:-translate-y-0.5">
                                    💬 แชทหาเจ้าของพื้นที่
                                </button>
                            </div>
                        </div>
                    </template>

                    <template x-if="!selectedInfo && provinceInfo">
                        <div class="space-y-3">
                            <div>
                                <div class="text-xs text-slate-500 dark:text-slate-400" x-text="provinceInfo.region"></div>
                                <h2 class="text-2xl font-bold" x-text="'จ.' + provinceInfo.name"></h2>
                            </div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-xl bg-slate-100 p-2 dark:bg-white/5"><div class="text-xl font-bold" x-text="provinceInfo.count"></div><div class="text-xs text-slate-500 dark:text-slate-400">อำเภอ</div></div>
                                <div class="rounded-xl bg-emerald-50 p-2 dark:bg-emerald-500/10"><div class="text-xl font-bold text-emerald-600 dark:text-emerald-300" x-text="provinceInfo.free"></div><div class="text-xs text-slate-500 dark:text-slate-400">ว่าง</div></div>
                                <div class="rounded-xl bg-violet-50 p-2 dark:bg-violet-500/10"><div class="text-xl font-bold text-violet-600 dark:text-violet-300" x-text="provinceInfo.mine"></div><div class="text-xs text-slate-500 dark:text-slate-400">ของฉัน</div></div>
                            </div>
                            <p class="text-sm text-slate-500 dark:text-slate-400">คลิกอำเภอบนแผนที่เพื่อดูรายละเอียดและจอง</p>
                            <button type="button" x-show="provinceInfo.free > 0" @click="claimProvince()" :disabled="busy" class="min-h-[44px] w-full rounded-xl bg-gradient-to-r from-amber-300 to-amber-500 font-bold text-indigo-950 transition hover:-translate-y-0.5 disabled:opacity-60">จองอำเภอที่ว่างทั้งจังหวัด</button>
                            <button type="button" x-show="provinceInfo.mine > 0" @click="releaseProvince()" :disabled="busy" class="min-h-[44px] w-full rounded-xl font-semibold text-rose-600 ring-1 ring-rose-300 transition hover:bg-rose-50 disabled:opacity-60 dark:text-rose-300 dark:ring-rose-500/40 dark:hover:bg-rose-500/10">ยกเลิกพื้นที่ของฉันในจังหวัดนี้</button>
                        </div>
                    </template>

                    <template x-if="!selectedInfo && !provinceInfo">
                        <div class="space-y-3 text-sm text-slate-600 dark:text-slate-300">
                            <div class="text-4xl">🧭</div>
                            <p class="font-semibold text-slate-800 dark:text-white">เลือกพื้นที่ที่อยากดูแล</p>
                            <ol class="list-inside list-decimal space-y-1">
                                <li>คลิกภาคบนแผนที่เพื่อซูมเข้า</li>
                                <li>คลิกจังหวัดเพื่อดูเส้นแบ่งอำเภอ</li>
                                <li>คลิกอำเภอแล้วกด <b>จองพื้นที่นี้</b></li>
                            </ol>
                            <p x-show="me.profile" class="rounded-xl bg-violet-50 px-3 py-2 dark:bg-violet-500/10">ตอนนี้คุณดูแล <b x-text="myCount"></b> อำเภอ (สูงสุด <span x-text="maxClaims"></span>)</p>
                        </div>
                    </template>
                </div>

                {{-- ---- ดูออฟฟิศของคนอื่น ---- --}}
                <div x-show="tab === 'officeView'" x-cloak class="p-4">
                    <template x-if="officeView">
                        <div class="space-y-3">
                            <div class="flex items-center gap-3">
                                <img :src="officeView.photo" alt="" class="h-14 w-14 rounded-2xl object-cover ring-2 ring-amber-400">
                                <div>
                                    <div class="text-xs text-amber-600 dark:text-amber-300">🏢 ออฟฟิศ</div>
                                    <div class="text-lg font-bold" x-text="officeView.office.name || ('ออฟฟิศ ' + officeView.name)"></div>
                                    <div class="text-sm text-slate-500 dark:text-slate-400" x-text="officeView.name"></div>
                                </div>
                            </div>
                            <div x-show="officeView.office.hours" class="text-sm">🕘 <span x-text="officeView.office.hours"></span></div>
                            <div x-show="officeView.office.address" class="text-sm text-slate-600 dark:text-slate-300">📍 <span x-text="officeView.office.address"></span></div>
                            <div class="grid grid-cols-2 gap-2">
                                <a :href="navUrl(officeView.office)" target="_blank" rel="noopener" class="flex min-h-[44px] items-center justify-center gap-1 rounded-xl bg-white font-semibold text-slate-700 ring-1 ring-slate-300 hover:bg-slate-50 dark:bg-white/10 dark:text-white dark:ring-white/20">🧭 นำทางด้วย Google Maps</a>
                                <button type="button" x-show="officeView.id !== me.id" @click="openChat(officeView.id); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="min-h-[44px] rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 font-semibold text-white">💬 แชท</button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- ---- แท็บโปรไฟล์ ---- --}}
                <div x-show="tab === 'profile'" x-cloak class="space-y-4 p-4">
                    <p x-show="!me.profile" class="rounded-xl bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30">ลงชื่อและรูปของคุณก่อน แล้วจึงจองพื้นที่ได้</p>
                    <label class="block">
                        <span class="text-sm font-semibold">ชื่อ-นามสกุล (ผู้จอง/ผู้ดูแล)</span>
                        <input type="text" maxlength="80" x-model="profileForm.display_name" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-3 py-2.5 focus:border-violet-500 focus:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-white">
                    </label>
                    <div>
                        <span class="text-sm font-semibold">อัปโหลดรูปตัวเอง</span>
                        <div class="mt-1 flex items-center gap-3">
                            <img :src="profileForm.preview || (myManager && myManager.photo) || me.suggested_photo" alt="" class="h-20 w-20 rounded-2xl object-cover ring-2 ring-violet-300 dark:ring-violet-500/50">
                            <label class="flex min-h-[80px] flex-1 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-violet-300 text-center text-sm text-slate-500 transition hover:bg-violet-50 dark:border-violet-500/40 dark:text-slate-400 dark:hover:bg-white/5">
                                <span class="text-xl">☁️</span>
                                <span>เลือกไฟล์รูป</span>
                                <span class="text-xs">(JPG, PNG, WEBP ไม่เกิน 5 MB)</span>
                                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="pickPhoto($event)">
                            </label>
                        </div>
                    </div>
                    <div>
                        <span class="text-sm font-semibold">สีประจำตัวบนแผนที่</span>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <template x-for="c in palette" :key="c">
                                <button type="button" @click="profileForm.color = c" class="h-9 w-9 rounded-full ring-offset-2 transition hover:scale-110 dark:ring-offset-slate-900" :class="profileForm.color === c ? 'ring-2 ring-slate-800 dark:ring-white' : ''" :style="'background:' + c" :aria-label="'สี ' + c"></button>
                            </template>
                        </div>
                    </div>
                    <button type="button" @click="saveProfile()" :disabled="busy" class="min-h-[48px] w-full rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 font-bold text-white shadow-lg shadow-violet-500/30 transition hover:-translate-y-0.5 disabled:opacity-60">
                        <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกข้อมูลผู้จัดการเขต'"></span>
                    </button>
                </div>

                {{-- ---- แท็บออฟฟิศของฉัน ---- --}}
                <div x-show="tab === 'office'" x-cloak class="space-y-3 p-4">
                    <div class="text-lg font-bold">🏢 ตั้งค่าออฟฟิศของฉัน</div>

                    <template x-if="mapsState !== 'nokey' && mapsState !== 'error'">
                        <div class="space-y-3">
                            <input type="search" x-ref="gsearch" @keydown.enter.prevent="searchAddress()" placeholder="ค้นหาสถานที่จาก Google Maps" class="w-full rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-violet-500 focus:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-white">
                            <div class="relative overflow-hidden rounded-2xl ring-1 ring-slate-200 dark:ring-white/10">
                                <div x-ref="gmap" class="h-60 w-full bg-slate-200 dark:bg-slate-800"></div>
                                <div x-show="mapsState === 'loading'" class="absolute inset-0 flex items-center justify-center text-sm text-slate-500">กำลังโหลด Google Maps…</div>
                                <div class="pointer-events-none absolute bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-amber-400 px-3 py-1 text-xs font-semibold text-indigo-950 shadow">ลากหมุดเพื่อย้ายตำแหน่ง</div>
                            </div>
                        </div>
                    </template>
                    <template x-if="mapsState === 'nokey' || mapsState === 'error'">
                        <div class="space-y-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30">
                            <p x-text="mapsState === 'nokey' ? 'ระบบยังไม่ได้ตั้งค่า Google Maps — ใช้ตำแหน่งปัจจุบันหรือกรอกพิกัดเองได้' : 'โหลด Google Maps ไม่สำเร็จ — ใช้ตำแหน่งปัจจุบันหรือกรอกพิกัดเองได้'"></p>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" step="0.0000001" x-model="officeForm.lat" placeholder="ละติจูด" class="rounded-lg border-slate-300 px-2 py-2 text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white">
                                <input type="number" step="0.0000001" x-model="officeForm.lng" placeholder="ลองจิจูด" class="rounded-lg border-slate-300 px-2 py-2 text-slate-800 dark:border-white/10 dark:bg-white/5 dark:text-white">
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="useMyLocation()" class="flex min-h-[44px] w-full items-center justify-center gap-2 rounded-xl font-semibold text-violet-700 ring-1 ring-violet-300 transition hover:bg-violet-50 dark:text-violet-200 dark:ring-violet-500/40 dark:hover:bg-white/5">🎯 ใช้ตำแหน่งปัจจุบันของฉัน</button>

                    <label class="block"><span class="text-sm font-semibold">ที่อยู่ออฟฟิศ (จาก Google Maps)</span>
                        <input type="text" maxlength="255" x-model="officeForm.address" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm focus:border-violet-500 focus:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-white"></label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="block"><span class="text-sm font-semibold">ชื่อออฟฟิศ</span>
                            <input type="text" maxlength="120" x-model="officeForm.name" placeholder="เช่น ออฟฟิศขอนแก่น" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-white/10 dark:bg-white/5 dark:text-white"></label>
                        <label class="block"><span class="text-sm font-semibold">เวลาทำการ</span>
                            <input type="text" maxlength="120" x-model="officeForm.hours" placeholder="จ.-ส. 08:30-17:30" class="mt-1 w-full rounded-xl border-slate-300 bg-white px-3 py-2.5 text-sm dark:border-white/10 dark:bg-white/5 dark:text-white"></label>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" @click="saveOffice()" :disabled="busy" class="min-h-[48px] rounded-xl bg-gradient-to-r from-amber-300 to-amber-500 font-bold text-indigo-950 shadow-lg shadow-amber-500/25 disabled:opacity-60">✔ บันทึกตำแหน่ง</button>
                        <button type="button" x-show="myManager && myManager.office" @click="removeOffice()" :disabled="busy" class="min-h-[48px] rounded-xl font-semibold text-rose-600 ring-1 ring-rose-300 hover:bg-rose-50 disabled:opacity-60 dark:text-rose-300 dark:ring-rose-500/40 dark:hover:bg-rose-500/10">เอาหมุดออก</button>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">ย้ายออฟฟิศ: ลากหมุดหรือค้นหาที่ใหม่ แล้วกดบันทึกอีกครั้ง</p>
                </div>
            </div>

            {{-- ---- แชทผู้จัดการเขต ---- --}}
            <div x-ref="chatBox" class="scroll-mt-24 overflow-hidden rounded-2xl bg-white/85 shadow-lg ring-1 ring-slate-200 backdrop-blur dark:bg-slate-900/75 dark:ring-white/10">
                <div class="flex items-center gap-2 border-b border-slate-200 px-4 py-3 dark:border-white/10">
                    <button type="button" x-show="chat.peer" x-cloak @click="backToThreads()" class="-ml-1 rounded-lg px-2 py-1 text-lg hover:bg-slate-100 dark:hover:bg-white/10" aria-label="กลับไปรายการแชท">‹</button>
                    <template x-if="chat.peer">
                        <img :src="chat.peer.photo" alt="" class="h-8 w-8 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + chat.peer.color">
                    </template>
                    <div class="flex-1 font-semibold" x-text="chat.peer ? chat.peer.name : '💬 แชทผู้จัดการเขต'"></div>
                    <button type="button" x-show="!chat.open" @click="openChat()" class="text-sm font-semibold text-violet-600 dark:text-amber-300">เปิด</button>
                </div>

                <div x-show="chat.open" x-cloak>
                    {{-- รายการห้อง --}}
                    <div x-show="!chat.peer" class="max-h-80 overflow-y-auto">
                        <template x-for="t in chat.threads" :key="t.user_id">
                            <button type="button" @click="openThread(t)" class="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-slate-50 dark:hover:bg-white/5">
                                <img :src="t.photo" alt="" class="h-10 w-10 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + t.color">
                                <span class="min-w-0 flex-1"><span class="block font-semibold" x-text="t.name"></span><span class="block truncate text-xs text-slate-500 dark:text-slate-400" x-text="t.last"></span></span>
                                <span x-show="t.unread" class="rounded-full bg-rose-500 px-2 text-xs font-bold leading-5 text-white" x-text="t.unread"></span>
                            </button>
                        </template>
                        <p x-show="!chat.threads.length" class="px-4 py-6 text-center text-sm text-slate-500 dark:text-slate-400">ยังไม่มีแชท — กดปุ่ม "แชทหาเจ้าของพื้นที่" บนการ์ดอำเภอเพื่อเริ่มคุย</p>
                    </div>

                    {{-- ห้องแชท --}}
                    <div x-show="chat.peer">
                        <div x-ref="chatList" class="h-72 space-y-2 overflow-y-auto bg-slate-50 px-3 py-3 dark:bg-black/20">
                            <div x-show="chat.loading" class="py-6 text-center text-sm text-slate-500">กำลังโหลด…</div>
                            <template x-for="m in chat.messages" :key="m.id">
                                <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
                                    <div class="max-w-[80%] rounded-2xl px-3 py-2 text-sm shadow-sm" :class="m.mine ? 'rounded-br-sm bg-gradient-to-r from-violet-600 to-indigo-600 text-white' : 'rounded-bl-sm bg-white text-slate-800 ring-1 ring-slate-200 dark:bg-white/10 dark:text-white dark:ring-white/10'">
                                        <div x-show="m.amp" class="mb-1 text-[11px] opacity-80" x-text="'📍 ' + m.amp"></div>
                                        <div class="whitespace-pre-line break-words" x-text="m.body"></div>
                                        <div class="mt-0.5 text-right text-[10px] opacity-70" x-text="timeText(m.at)"></div>
                                    </div>
                                </div>
                            </template>
                            <p x-show="!chat.loading && !chat.messages.length" class="py-6 text-center text-sm text-slate-500 dark:text-slate-400">เริ่มคุยได้เลย เช่น ขอแบ่งพื้นที่หรือนัดคุยงาน</p>
                        </div>
                        <form @submit.prevent="sendChat()" class="flex items-end gap-2 border-t border-slate-200 p-2 dark:border-white/10">
                            <textarea x-model="chat.draft" rows="2" maxlength="1000" placeholder="พิมพ์ข้อความ…" @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendChat(); }"
                                      class="min-h-[44px] flex-1 resize-none rounded-xl border-slate-300 bg-white px-3 py-2 text-sm focus:border-violet-500 focus:ring-violet-500 dark:border-white/10 dark:bg-white/5 dark:text-white"></textarea>
                            <button type="submit" :disabled="chat.sending || !chat.draft.trim()" class="h-11 w-11 shrink-0 rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 text-lg text-white disabled:opacity-50" aria-label="ส่งข้อความ">➤</button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
    @vite(['resources/js/zone-map.js'])
@endpush
