{{--
 | แผนที่เขตผู้จัดการสายงาน (2026-12-17)
 | ดีไซน์ตามม็อกอัป docs/design/zone-map/zone-map-ui-v2-office.png: เวทีนีออนม่วงเข้ม กระจกเรืองแสง ทอง
 | ทั้งหน้าเป็นธีมมืดเสมอ (ตามแบบ — เหมือนจอบัญชาการ) ทั้งโหมดสว่างและมืดของเว็บ
 | ตัวแผนที่/ตรรกะอยู่ที่ resources/js/zone-map.js (D3 + Alpine) · API อยู่ที่ ZoneMapController
 | สิทธิ์ (2026-12-18): $isKeyman = คีย์แมนที่แอดมินกำหนด → สมัคร/จอง/ปักหมุดออฟฟิศได้
 |   คนอื่นเห็นแค่รายละเอียดเขต + ปุ่มแชทหาผู้จัดการเขต (server ปฏิเสธ 403 ด้วย ไม่ใช่แค่ซ่อนปุ่ม)
 |   (2026-12-23) $isSuperAdmin → จองให้สมาชิกคนอื่น / ยกเลิกการจองของใครก็ได้ (ZoneMapAdminController)
 --}}
@extends('layouts.user-nova')

@section('title', 'แผนที่เขตผู้จัดการสายงาน')

@php
    $zmCfg = [
        'topoUrl' => $topoUrl,
        'keyman' => $isKeyman,
        'mapsKey' => $mapsKey,
        'urls' => [
            'data' => route('user.zone-map.data'),
            'profile' => route('user.zone-map.profile'),
            'claim' => route('user.zone-map.claim'),
            'office' => route('user.zone-map.office'),
            'chat' => url('/user/zone-map/chat'),
            'suggest' => route('user.zone-map.suggest'),
        ],
        'superAdmin' => $isSuperAdmin,
    ];
    if ($isSuperAdmin) {
        $zmCfg['urls']['adminMembers'] = route('user.zone-map.admin.members');
        $zmCfg['urls']['adminClaims'] = route('user.zone-map.admin.claim');
    }
    // กล่องกระจกนีออน (ใช้ซ้ำทุกแผง)
    $glass = 'rounded-2xl bg-[#140a35]/80 ring-1 ring-fuchsia-400/30 shadow-[0_0_28px_-8px_rgba(192,132,252,.6)] backdrop-blur-xl';
    $goldBtn = 'bg-gradient-to-b from-amber-200 via-amber-400 to-amber-500 font-bold text-indigo-950 shadow-[0_0_22px_-4px_rgba(251,191,36,.75)] ring-1 ring-amber-200/70 transition hover:-translate-y-0.5 hover:shadow-[0_0_30px_-2px_rgba(251,191,36,.9)]';
    $violetBtn = 'bg-gradient-to-r from-violet-600 to-fuchsia-600 font-semibold text-white shadow-[0_0_18px_-4px_rgba(217,70,239,.8)] ring-1 ring-fuchsia-300/40 transition hover:-translate-y-0.5';
    $input = 'w-full rounded-xl border-0 bg-white/5 text-sm text-white placeholder-indigo-200/40 ring-1 ring-fuchsia-300/25 focus:ring-2 focus:ring-fuchsia-400';
@endphp

@push('styles')
<style>
    /* เวทีนีออน: ดาว + แสงม่วง/ชมพู (ทำด้วย utility ไม่ได้ จึงต้องมีชุดนี้) */
    #zone-map-app { background:
        radial-gradient(1px 1px at 12% 18%, rgba(255,255,255,.7), transparent 60%),
        radial-gradient(1px 1px at 68% 8%, rgba(255,255,255,.6), transparent 60%),
        radial-gradient(1.5px 1.5px at 84% 42%, rgba(255,255,255,.55), transparent 60%),
        radial-gradient(1px 1px at 32% 72%, rgba(255,255,255,.5), transparent 60%),
        radial-gradient(1px 1px at 52% 92%, rgba(255,255,255,.5), transparent 60%),
        radial-gradient(40rem 26rem at 8% 0%, rgba(124,58,237,.45), transparent 70%),
        radial-gradient(36rem 24rem at 100% 10%, rgba(219,39,119,.28), transparent 70%),
        radial-gradient(42rem 30rem at 50% 110%, rgba(56,189,248,.18), transparent 70%),
        linear-gradient(160deg, #0d0630 0%, #170a45 45%, #0a0b2e 100%); }
    /* มีการ์ดจองอยู่ล่างจอ → หลบปุ่มลอยน้อง Eve ไม่ให้ทับปุ่มจอง */
    @media (max-width: 1023px) { html.zm-card-open .eve-floating { display: none; } }
    /* สีของแผนที่ (SVG ที่ D3 สร้าง — fill เปลี่ยนตามข้อมูลจึงใช้คลาส Tailwind ไม่ได้) */
    #zone-map-app .zm-area { stroke: rgba(10,6,40,.85); stroke-width: .7; fill-opacity: .88; transition: fill .6s ease, opacity .45s ease, fill-opacity .3s; animation: zm-in .8s cubic-bezier(.2,.8,.2,1) backwards; }
    #zone-map-app .zm-area.zm-free { fill-opacity: .55; }
    #zone-map-app .zm-area:hover { fill-opacity: .95; filter: brightness(1.25) saturate(1.3); }
    #zone-map-app .zm-dim { opacity: .22; }
    #zone-map-app .zm-pro path { fill: none; stroke: rgba(233,213,255,.45); stroke-width: 1.1; }
    #zone-map-app .zm-reg path { fill: none; stroke: #f0abfc; stroke-width: 2.4; filter: drop-shadow(0 0 4px rgba(232,121,249,.9)); }
    #zone-map-app .zm-selected { fill: rgba(251,191,36,.22); stroke: #fcd34d; stroke-width: 4; animation: zm-pulse 1.6s ease-in-out infinite; }
    #zone-map-app .zm-label { fill: #fff; stroke: rgba(20,8,55,.92); paint-order: stroke; font-weight: 700; font-family: Anuphan, sans-serif; animation: zm-fade .5s ease backwards; }
    #zone-map-app .zm-pin-drop { animation: zm-drop .65s cubic-bezier(.2,1.5,.4,1) backwards; }
    #zone-map-app .zm-mini { fill-opacity: .8; stroke: rgba(13,6,48,.9); stroke-width: 3; transition: fill-opacity .4s, filter .4s; }
    #zone-map-app .zm-mini-off { fill-opacity: .3; }
    #zone-map-app .zm-mini-on { fill-opacity: 1; stroke: #fff; stroke-width: 5; filter: drop-shadow(0 0 10px rgba(255,255,255,.9)); }
    @keyframes zm-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    @keyframes zm-fade { from { opacity: 0; } to { opacity: 1; } }
    @keyframes zm-pulse { 0%,100% { stroke-opacity: 1; } 50% { stroke-opacity: .35; } }
    @keyframes zm-drop { from { opacity: 0; transform: translateY(-18px) scale(.6); } to { opacity: 1; transform: none; } }
    /* หน้านี้ใช้เต็มความกว้างจอ: ปลดเพดาน 1240px ของ layout (เฉพาะหน้าที่มี #zone-map-app) + ลดขอบรอบนอก */
    .nvm-main:has(#zone-map-app) { padding: 12px 16px 48px; }
    .nvm-main__in:has(> #zone-map-app) { max-width: none; }
    @media (max-width: 639px) { .nvm-main:has(#zone-map-app) { padding: 0 0 calc(96px + env(safe-area-inset-bottom)); } }
    @media (prefers-reduced-motion: reduce) { #zone-map-app .zm-area, #zone-map-app .zm-pin-drop, #zone-map-app .zm-selected, #zone-map-app .zm-label { animation: none; } }
</style>
@endpush

@section('content')
<div id="zone-map-app" x-ignore x-data="zoneMap(@js($zmCfg))" class="relative min-h-[calc(100vh-5rem)] w-full overflow-clip p-3 pb-28 text-slate-100 shadow-2xl sm:rounded-[1.75rem] sm:ring-1 sm:ring-fuchsia-500/30 md:p-5 md:pb-28 2xl:p-6">

    {{-- ===== หัวเรื่อง ===== --}}
    <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div class="flex items-center gap-3">
            <div class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-amber-200 to-amber-500 text-3xl shadow-[0_0_24px_-2px_rgba(251,191,36,.8)]">🗺️</div>
            <div>
                <h1 class="bg-gradient-to-r from-white via-fuchsia-100 to-amber-200 bg-clip-text text-2xl font-extrabold tracking-tight text-transparent drop-shadow-[0_0_12px_rgba(232,121,249,.55)] md:text-3xl">แผนที่เขตผู้จัดการสายงาน</h1>
                @if ($isKeyman)
                    <p class="text-sm text-indigo-100/75">จองพื้นที่ดูแล · ปักหมุดออฟฟิศ · บริหารเครือข่าย · ขยายตลาดไทยพร้อม</p>
                @else
                    <p class="text-sm text-indigo-100/75">ดูเขตและผู้จัดการเขตทั่วประเทศ · แชทติดต่อผู้จัดการเขตในพื้นที่ที่คุณสนใจ</p>
                @endif
                @if ($isSuperAdmin)
                    <p class="mt-1 inline-block rounded-full bg-amber-400/15 px-3 py-0.5 text-xs font-semibold text-amber-200 ring-1 ring-amber-300/40">🛡️ ผู้ดูแลระบบสูงสุด: จองแทนสมาชิกและยกเลิกการจองของใครก็ได้</p>
                @endif
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canReport)
            <a href="{{ route('user.zone-map.report.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-white/10 px-4 font-semibold ring-1 ring-amber-300/40 transition hover:bg-white/15">
                <span>📋</span> รายงานเขต
            </a>
            @endif
            @if ($candidate)
            <a href="{{ route('user.zone-map.qualification') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-white/10 px-4 font-semibold ring-1 ring-amber-300/40 transition hover:bg-white/15">
                <span>✅</span> คุณสมบัติของฉัน
                @if ($candidate['started_at'] && ! $candidate['passed'])
                    <span class="text-amber-300">{{ $candidate['bills'] }}/{{ $candidate['min_bills'] }} บิล · {{ $candidate['ends_at']->isPast() ? 'หมดเวลา' : 'เหลือ '.max(1, (int) ceil(now()->diffInDays($candidate['ends_at']))).' วัน' }}</span>
                @elseif (! $candidate['passed'] && $zoneDeadline)
                    <span class="text-amber-300">ต้องผ่านก่อนวันที่ {{ $zoneDeadline }} ไม่ทันระบบปล่อยเขตคืน</span>
                @endif
            </a>
            @endif
            @if ($isVisitor)
            <a href="{{ route('user.zone-map.index') }}" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-white/10 px-4 font-semibold ring-1 ring-amber-300/40 transition hover:bg-white/15">
                <span>📍</span> เขตใกล้ฉัน
            </a>
            @endif
            @if ($isKeyman)
            <button data-tour="network.zone-map.office" type="button" @click="openOfficeTab(); $refs.panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' })" class="inline-flex min-h-[48px] items-center gap-2 rounded-xl px-5 {{ $goldBtn }}">
                <span class="text-lg">🏢</span> ปักหมุดออฟฟิศ
            </button>
            @endif
            <button type="button" @click="openChat(); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="relative inline-flex min-h-[48px] items-center gap-2 rounded-xl bg-white/10 px-4 font-semibold ring-1 ring-fuchsia-300/40 backdrop-blur transition hover:bg-white/15">
                <span>💬</span> แชทผู้จัดการเขต
                <span x-show="me.unread > 0" x-cloak x-text="me.unread" class="absolute -right-2 -top-2 min-w-[1.4rem] rounded-full bg-rose-500 px-1.5 text-center text-xs font-bold leading-6 text-white shadow-[0_0_10px_rgba(244,63,94,.9)]"></span>
            </button>
        </div>
    </div>

    {{-- มือถือ: เรียงเป็นแถว · จอกลาง (lg): แผนที่ + แผงขวา, รายชื่อลงล่าง · จอใหญ่ (xl+): 3 คอลัมน์ ยืดเต็มจอ --}}
    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[20rem_minmax(0,1fr)_23rem] 2xl:grid-cols-[23rem_minmax(0,1fr)_26rem] 2xl:gap-5">

        {{-- ========== ซ้าย: ผู้จัดการเขตทั่วประเทศ ========== --}}
        <aside class="order-3 lg:col-span-2 xl:order-1 xl:col-span-1">
            <div class="{{ $glass }} flex h-full flex-col p-4">
                <h2 class="flex items-center gap-2 text-lg font-bold"><span class="text-xl">👥</span> {{ $isVisitor ? 'ผู้จัดการเขตใกล้คุณ' : 'ผู้จัดการเขตทั่วประเทศ' }}</h2>

                <div class="mt-3 rounded-xl bg-gradient-to-br from-violet-600/30 to-fuchsia-600/10 p-3 ring-1 ring-fuchsia-300/30">
                    <div class="flex items-center gap-2">
                        <span class="text-2xl drop-shadow-[0_0_8px_rgba(251,191,36,.8)]">📍</span>
                        <span class="text-sm text-indigo-100/80">จองแล้ว</span>
                        <span class="text-3xl font-extrabold text-amber-300 drop-shadow-[0_0_10px_rgba(251,191,36,.6)]" x-text="counter.toLocaleString('th-TH')">0</span>
                        <span class="text-sm text-indigo-100/80">/ <span x-text="total.toLocaleString('th-TH')"></span> อำเภอ</span>
                    </div>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="h-2.5 flex-1 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full rounded-full bg-gradient-to-r from-amber-300 via-amber-400 to-fuchsia-400 shadow-[0_0_10px_rgba(251,191,36,.8)] transition-all duration-1000" :style="'width:' + (ready ? percent : 0) + '%'"></div>
                        </div>
                        <span class="text-xs font-semibold text-indigo-100/80"><span x-text="percent"></span>%</span>
                    </div>
                </div>

                <label class="relative mt-3 block" data-tour="network.zone-map.search">
                    <span class="sr-only">ค้นหา</span>
                    <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-indigo-200/60">🔍</span>
                    <input type="search" x-model.debounce.250ms="search" placeholder="ค้นหาชื่อ จังหวัด หรืออำเภอ" class="{{ $input }} py-2.5 pl-9 pr-3">
                </label>

                <template x-if="placeResults.length">
                    <div class="mt-2 space-y-1">
                        <template x-for="r in placeResults" :key="r.kind + r.code">
                            <button type="button" @click="pickPlace(r)" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-left text-sm hover:bg-white/10">
                                <span x-text="r.kind === 'province' ? '🏙️' : '📍'"></span><span x-text="r.label"></span>
                            </button>
                        </template>
                    </div>
                </template>

                <div data-tour="network.zone-map.managers" class="mt-3 grid max-h-[30rem] flex-1 content-start gap-1 overflow-y-auto pr-1 sm:grid-cols-2 lg:grid-cols-3 xl:max-h-[calc(100vh-30rem)] xl:min-h-[12rem] xl:grid-cols-1">
                    {{-- ข้อความ "ยังไม่มีผู้จัดการเขต" ต้องกินเต็มแถวของ grid --}}
                    <template x-for="m in filteredManagers" :key="m.id">
                        <div class="flex items-center gap-1 rounded-xl transition"
                             :class="focusManager === m.id ? 'bg-gradient-to-r from-violet-600/50 to-fuchsia-600/20 ring-1 ring-fuchsia-300/60 shadow-[0_0_18px_-4px_rgba(217,70,239,.8)]' : 'border-b border-white/5'">
                        <button type="button" @click="toggleFocus(m)"
                                class="group flex min-w-0 flex-1 items-center gap-3 rounded-xl p-2.5 text-left transition hover:bg-white/5">
                            <span class="relative shrink-0">
                                <img :src="m.photo" alt="" class="h-12 w-12 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + m.color" loading="lazy">
                                <span x-show="m.office" class="absolute -bottom-1 -right-1 text-xs">🏢</span>
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-bold" x-text="m.name"></span>
                                <span class="flex items-center gap-1.5 text-xs text-indigo-100/70">
                                    <span class="h-3 w-3 shrink-0 rounded-[4px] ring-1 ring-white/40" :style="'background:' + m.color"></span>
                                    <span class="truncate" x-text="'เขต : ' + zoneText(m)"></span>
                                </span>
                            </span>
                            <span class="shrink-0 text-right text-xs text-indigo-100/70">ดูแล<br><b class="text-base text-white" x-text="m.count"></b> อำเภอ</span>
                            <span class="text-indigo-200/50 transition group-hover:translate-x-0.5">›</span>
                        </button>
                        {{-- แชทหาผู้จัดการเขตคนนี้ (ทุกคนกดได้ · ไม่ใช่ตัวเอง) --}}
                        <button type="button" x-show="m.id !== me.id" @click="openChat(m.id); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })"
                                class="mr-1 flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-white/5 text-lg ring-1 ring-fuchsia-300/30 transition hover:bg-fuchsia-500/20"
                                :aria-label="'แชทหา ' + m.name" :title="'แชทหา ' + m.name">💬</button>
                        </div>
                    </template>
                    <div x-show="ready && !filteredManagers.length" x-cloak class="col-span-full px-2 py-8 text-center">
                        <div class="text-4xl">🌟</div>
                        @if ($isKeyman)
                            <p class="mt-2 text-sm text-indigo-100/75">{{ $isVisitor ? 'ยังไม่มีผู้จัดการเขตใกล้ที่อยู่ของคุณ' : 'ยังไม่มีผู้จัดการเขต' }}<br>เป็นคนแรกที่จองพื้นที่ได้เลย</p>
                        @else
                            <p class="mt-2 text-sm text-indigo-100/75">ยังไม่มีผู้จัดการเขตที่ตรงกับคำค้น</p>
                        @endif
                    </div>
                </div>

                @if ($isKeyman)
                <button data-tour="network.zone-map.profile" type="button" @click="tab = 'profile'; $refs.panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' })"
                        class="mt-3 flex min-h-[52px] w-full items-center justify-center gap-2 rounded-xl text-base {{ $goldBtn }}">
                    👥 <span x-text="me.profile ? 'แก้ไขโปรไฟล์ของฉัน' : 'สมัครเป็นผู้จัดการเขต'"></span>
                </button>
                @else
                <p class="mt-3 rounded-xl bg-white/5 px-3 py-2 text-center text-xs text-indigo-100/70 ring-1 ring-white/10">กด 💬 เพื่อแชทติดต่อผู้จัดการเขตที่ต้องการ</p>
                @endif
            </div>
        </aside>

        {{-- ========== กลาง: แผนที่ ========== --}}
        <section class="order-1 min-w-0 xl:order-2">
            {{-- เลือกจังหวัด/อำเภอแล้วแผนที่บินไปเอง · คนที่จองได้ให้น้อง Eve เลือกเขตว่างให้ได้ (เจ้าของสั่ง 2026-12-25) --}}
            <div x-ref="picker" data-tour="network.zone-map.picker" class="{{ $glass }} relative z-30 mb-3 scroll-mt-20 p-3 md:p-4">
                <div class="grid grid-cols-2 items-end gap-2 md:gap-3 {{ $isKeyman ? 'md:max-xl:grid-cols-[1fr_1fr_auto]' : '' }}">
                    @include('user.zone-map.partials.combo', ['kind' => 'province', 'label' => 'จังหวัด', 'placeholder' => 'พิมพ์หรือเลือก'])
                    @include('user.zone-map.partials.combo', ['kind' => 'amphoe', 'label' => 'อำเภอ / เขต', 'placeholder' => 'พิมพ์หรือเลือก'])
                    @if ($isKeyman)
                    <button type="button" @click="eveChoose()" :disabled="!ready || eve.loading" class="col-span-2 flex min-h-[48px] items-center justify-center gap-2 rounded-xl px-4 {{ $violetBtn }} disabled:opacity-60 md:max-xl:col-span-1">
                        <span class="shrink-0 overflow-hidden rounded-full bg-white/90"><x-eve.avatar :size="30" crop /></span>
                        <span x-text="eve.loading ? 'กำลังเลือกให้…' : 'ให้น้อง Eve เลือกเขตให้'">ให้น้อง Eve เลือกเขตให้</span>
                    </button>
                    @endif
                </div>
                <p x-show="eve.note" x-cloak class="mt-2 rounded-xl bg-violet-500/20 px-3 py-2 text-sm ring-1 ring-violet-300/40" role="status" x-text="eve.note"></p>
            </div>

            {{-- breadcrumb + ระดับการแสดงผล --}}
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                <nav data-tour="network.zone-map.crumbs" class="flex flex-wrap items-center gap-1 rounded-xl bg-[#140a35]/80 px-3 py-2 text-sm ring-1 ring-fuchsia-400/30 backdrop-blur" aria-label="ระดับแผนที่">
                    <span class="mr-1">🏠</span>
                    <template x-for="(c, i) in crumbs" :key="i">
                        <span class="flex items-center gap-1">
                            <span x-show="i > 0" class="text-fuchsia-300/60">›</span>
                            <button type="button" @click="c.go()" class="font-semibold transition hover:text-amber-300" :class="i === crumbs.length - 1 ? 'text-amber-300' : 'text-white'" x-text="c.label"></button>
                        </span>
                    </template>
                </nav>
                <div class="hidden items-center gap-1 rounded-xl bg-[#140a35]/80 p-1 text-xs ring-1 sm:flex ring-fuchsia-400/30 backdrop-blur">
                    <span class="px-2 text-indigo-100/70">ระดับการแสดงผล :</span>
                    <span class="rounded-lg px-3 py-1 font-semibold ring-1" :class="level === 'country' ? 'bg-amber-400 text-indigo-950 ring-amber-200' : 'ring-white/15'">ภาค</span>
                    <span class="rounded-lg px-3 py-1 font-semibold ring-1" :class="level === 'region' ? 'bg-amber-400 text-indigo-950 ring-amber-200' : 'ring-white/15'">จังหวัด</span>
                    <span class="rounded-lg px-3 py-1 font-semibold ring-1" :class="level === 'province' ? 'bg-amber-400 text-indigo-950 ring-amber-200' : 'ring-white/15'">อำเภอ</span>
                </div>
            </div>

            <div class="relative overflow-clip rounded-3xl bg-[radial-gradient(ellipse_at_center,rgba(124,58,237,.25),rgba(10,6,40,.2)_70%)] ring-1 ring-fuchsia-400/25">
                <div x-ref="mapBox" data-tour="network.zone-map.map" class="relative h-[62vh] min-h-[420px] w-full sm:h-[68vh] lg:h-[calc(100vh-12rem)] lg:min-h-[600px] 2xl:min-h-[720px]"
                     @mouseleave="hover.show = false">
                    {{-- กำลังโหลด --}}
                    <div x-show="!ready && !loadError" class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-indigo-100">
                        <div class="h-12 w-12 animate-spin rounded-full border-4 border-fuchsia-400/40 border-t-amber-300"></div>
                        <span class="text-sm">กำลังโหลดแผนที่ประเทศไทย…</span>
                    </div>
                    <div x-show="loadError" x-cloak class="absolute inset-0 flex items-center justify-center p-6 text-center text-rose-300" x-text="loadError"></div>

                    {{-- ป้ายลอยตอนชี้ --}}
                    <div x-show="hover.show" x-cloak class="pointer-events-none absolute z-20 -translate-x-1/2 -translate-y-[130%] whitespace-nowrap rounded-xl bg-[#140a35]/95 px-3 py-1.5 text-center shadow-[0_0_18px_-4px_rgba(217,70,239,.9)] ring-1 ring-fuchsia-300/50"
                         :style="'left:' + hover.x + 'px;top:' + hover.y + 'px'">
                        <div class="text-sm font-bold" x-text="hover.title"></div>
                        <div class="text-xs text-indigo-100/75" x-text="hover.sub"></div>
                    </div>

                    {{-- ป๊อปอัปออฟฟิศบนแผนที่ --}}
                    <template x-if="officePop.show && officeView">
                        <div class="absolute z-30 w-[19rem] -translate-x-1/2 rounded-2xl bg-[#140a35]/95 p-3 shadow-[0_0_30px_-4px_rgba(217,70,239,.9)] ring-1 ring-fuchsia-300/60 backdrop-blur-xl"
                             :class="officePop.below ? 'translate-y-6' : '-translate-y-[calc(100%+3.25rem)]'"
                             :style="'left:' + officePop.x + 'px;top:' + officePop.y + 'px'" @click.stop>
                            <div class="mb-2 flex items-center gap-2">
                                <span>🏢</span>
                                <div class="flex-1 truncate font-bold" x-text="officeView.office.name || ('ออฟฟิศ' + officeView.name)"></div>
                                <button type="button" @click="officePop.show = false" class="h-8 w-8 rounded-lg text-lg hover:bg-white/10" aria-label="ปิด">✕</button>
                            </div>
                            <div class="flex gap-3">
                                <img :src="officeView.photo" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover ring-2 ring-amber-300">
                                <div class="min-w-0 space-y-1 text-xs text-indigo-100/85">
                                    <div class="font-semibold text-white" x-text="officeView.name"></div>
                                    <div x-show="officeView.office.hours">🕘 <span x-text="officeView.office.hours"></span></div>
                                    <div x-show="officeView.office.address" class="line-clamp-2">📍 <span x-text="officeView.office.address"></span></div>
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-[1fr_auto] gap-2">
                                <a :href="navUrl(officeView.office)" target="_blank" rel="noopener" class="flex min-h-[40px] items-center justify-center gap-1 rounded-xl bg-white/10 text-sm font-semibold ring-1 ring-white/20 hover:bg-white/15">🧭 นำทางด้วย Google Maps</a>
                                <button type="button" x-show="officeView.id !== me.id" @click="openChat(officeView.id); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="min-h-[40px] rounded-xl px-4 text-sm {{ $violetBtn }}">💬 แชท</button>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- แผนที่ย่อ (มุมซ้ายบน) --}}
                <div x-show="ready" x-cloak class="absolute left-3 top-3 z-10 hidden w-28 rounded-2xl bg-[#140a35]/60 p-2 ring-1 ring-fuchsia-400/30 backdrop-blur md:block lg:w-32">
                    <div x-ref="miniBox" class="h-44 lg:h-52"></div>
                    <div x-show="region" class="mt-1 truncate rounded-lg bg-fuchsia-500/30 px-2 py-0.5 text-center text-[11px] font-semibold" x-text="region ? crumbs[1]?.label : ''"></div>
                </div>

                {{-- การ์ดชื่อพื้นที่ (ทอง) --}}
                <template x-if="areaTitle">
                    <div :class="selectedInfo ? 'max-lg:hidden' : ''" class="pointer-events-none absolute left-3 top-3 z-10 rounded-2xl bg-gradient-to-br from-amber-300/25 to-amber-600/10 px-3 py-1.5 shadow-[0_0_24px_-6px_rgba(251,191,36,.8)] ring-1 ring-amber-300/70 backdrop-blur-md md:left-40 md:px-4 md:py-2.5 lg:left-44">
                        <div class="flex items-center gap-2">
                            <span class="text-lg drop-shadow-[0_0_8px_rgba(251,191,36,.9)] md:text-2xl">📍</span>
                            <div>
                                <div class="text-base font-extrabold leading-tight md:text-2xl" x-text="areaTitle.name"></div>
                                <div class="text-xs text-amber-100/90 md:text-sm" x-text="areaTitle.sub"></div>
                            </div>
                        </div>
                    </div>
                </template>

                {{-- ปุ่มซูม --}}
                <div class="absolute right-3 top-3 z-10 flex flex-col overflow-hidden rounded-xl bg-[#140a35]/85 ring-1 ring-fuchsia-400/30 backdrop-blur md:left-3 md:right-auto md:top-[16.5rem] lg:top-[19rem]">
                    <button type="button" @click="zoomBy(1.6)" class="h-11 w-11 text-xl hover:bg-white/10" aria-label="ซูมเข้า">＋</button>
                    <button type="button" @click="zoomBy(1 / 1.6)" class="h-11 w-11 border-t border-white/10 text-xl hover:bg-white/10" aria-label="ซูมออก">－</button>
                    <button type="button" @click="resetView()" class="h-11 w-11 border-t border-white/10 hover:bg-white/10" aria-label="ดูทั้งประเทศ">🎯</button>
                </div>

                {{-- การ์ดจองลอยบนแผนที่ (จอเล็ก) — เห็นแผนที่กับปุ่มจองพร้อมกัน ไม่ต้องเลื่อนหา · จอใหญ่ใช้แผงขวา
                     sticky = แผนที่ยาวเลยจอลงไป การ์ดก็ยังอยู่เหนือแถบเมนูล่าง (กล่องแม่ต้องใช้ overflow-clip ไม่ใช่ hidden) --}}
                <div class="pointer-events-none absolute inset-2 z-20 flex flex-col justify-end lg:hidden">
                <template x-if="selectedInfo">
                    <div x-ref="card" class="pointer-events-auto sticky bottom-[5.75rem] mx-auto w-full max-w-lg space-y-2 rounded-2xl bg-[#140a35]/95 p-3 shadow-[0_0_30px_-6px_rgba(217,70,239,.8)] ring-1 ring-fuchsia-300/50 backdrop-blur-xl">
                        <div class="flex items-start gap-2">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-lg font-extrabold leading-tight text-amber-300" x-text="selectedInfo.title"></div>
                                <div class="text-xs text-indigo-100/80"><span x-text="selectedInfo.province"></span> · <span x-text="!selectedInfo.owner ? '{{ $isKeyman ? 'ว่าง พร้อมให้จอง' : 'ยังไม่มีผู้จัดการเขต' }}' : (selectedInfo.mine ? 'คุณดูแลพื้นที่นี้' : careText(selectedInfo.owner))"></span></div>
                            </div>
                            <button type="button" @click="$refs.panel.scrollIntoView({ behavior: 'smooth', block: 'start' })" class="min-h-[40px] shrink-0 rounded-lg px-3 text-xs font-semibold ring-1 ring-white/20 hover:bg-white/10">รายละเอียด</button>
                            <button type="button" @click="clearCombo('amphoe')" class="-mr-1 h-10 w-10 shrink-0 rounded-lg text-lg hover:bg-white/10" aria-label="ปิด">✕</button>
                        </div>
                        @if ($isKeyman)
                            @include('user.zone-map.partials.eve-hint')
                            @include('user.zone-map.partials.book')
                        @endif
                        <button type="button" x-show="selectedInfo.owner && !selectedInfo.owner.hidden && !selectedInfo.mine" @click="openChat(selectedInfo.owner.id, selectedInfo.code); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="min-h-[48px] w-full rounded-xl {{ $violetBtn }}">💬 แชทหาผู้จัดการเขต</button>
                    </div>
                </template>
                </div>

                {{-- สัญลักษณ์บนแผนที่ --}}
                <div x-show="ready" x-cloak :class="selectedInfo ? 'max-lg:!hidden' : ''" class="absolute bottom-4 left-3 z-10 hidden max-w-[16rem] rounded-2xl bg-[#140a35]/85 p-3 text-xs ring-1 ring-fuchsia-400/30 backdrop-blur md:block">
                    <div class="mb-2 text-sm font-bold">สัญลักษณ์บนแผนที่</div>
                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2"><span class="w-4 text-center">🏢</span> หมุดออฟฟิศ (สำนักงาน)</div>
                        <div class="flex items-center gap-2"><span class="flex h-4 w-4 items-center justify-center rounded-full bg-fuchsia-500 ring-2 ring-white"></span> หมุดเขตที่จองแล้ว</div>
                        <div class="flex items-center gap-2"><span class="h-3.5 w-4 rounded-[4px] bg-violet-300/35 ring-1 ring-white/30"></span> {{ $isKeyman ? 'เขตว่าง (ยังไม่จอง)' : 'ยังไม่มีผู้จัดการเขต' }}</div>
                        <div class="flex items-center gap-2"><span class="h-3.5 w-4 rounded-[4px] ring-2 ring-amber-300 shadow-[0_0_8px_rgba(251,191,36,.9)]"></span> อำเภอที่กำลังดู</div>
                        <template x-for="m in legend" :key="'lg' + m.id">
                            <div class="flex items-center gap-2"><span class="h-3.5 w-4 shrink-0 rounded-[4px]" :style="'background:' + m.color"></span><span class="truncate" x-text="'พื้นที่ดูแล : ' + m.name"></span></div>
                        </template>
                    </div>
                </div>
            </div>
            <p class="mt-2 text-right text-[11px] text-indigo-200/50">ข้อมูลขอบเขตการปกครอง: OpenGISData-Thailand (CC BY 4.0)</p>
        </section>

        {{-- ========== ขวา: ออฟฟิศ / พื้นที่ / โปรไฟล์ / แชท ========== --}}
        <aside class="order-2 min-w-0 space-y-4 xl:order-3">
            <div x-ref="panel" data-tour="network.zone-map.panel" class="{{ $glass }} scroll-mt-24 overflow-hidden">
                {{-- การ์ดตัวฉัน --}}
                <template x-if="myManager">
                    <div class="flex items-center gap-3 border-b border-white/10 bg-gradient-to-r from-violet-600/30 to-transparent p-4">
                        <img :src="myManager.photo" alt="" class="h-14 w-14 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + myManager.color">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="truncate text-lg font-bold" x-text="myManager.name"></span>
                                <span class="rounded-full bg-fuchsia-500/30 px-2 py-0.5 text-[11px] font-semibold ring-1 ring-fuchsia-300/50">ผู้จัดการเขต</span>
                            </div>
                            <div class="flex items-center gap-1.5 text-xs text-indigo-100/75">
                                <span class="h-3 w-3 rounded-[4px]" :style="'background:' + myManager.color"></span>
                                <span x-text="'เขต : ' + zoneText(myManager) + ' | ดูแล ' + myCount + ' อำเภอ'"></span>
                            </div>
                        </div>
                    </div>
                </template>

                @if ($isKeyman)
                <div class="flex border-b border-white/10 text-sm">
                    <button type="button" @click="tab = 'area'" class="min-h-[46px] flex-1 font-semibold transition" :class="tab === 'area' || tab === 'officeView' ? 'border-b-2 border-amber-300 text-amber-300' : 'text-indigo-100/60 hover:text-white'">📍 พื้นที่</button>
                    <button type="button" @click="tab = 'profile'" class="min-h-[46px] flex-1 font-semibold transition" :class="tab === 'profile' ? 'border-b-2 border-amber-300 text-amber-300' : 'text-indigo-100/60 hover:text-white'">👤 โปรไฟล์</button>
                    <button type="button" @click="openOfficeTab()" class="min-h-[46px] flex-1 font-semibold transition" :class="tab === 'office' ? 'border-b-2 border-amber-300 text-amber-300' : 'text-indigo-100/60 hover:text-white'">🏢 ออฟฟิศ</button>
                </div>
                @endif

                {{-- ---- แท็บพื้นที่ ---- --}}
                <div x-show="tab === 'area'" class="p-4">
                    <template x-if="selectedInfo">
                        <div class="space-y-3">
                            <div>
                                <div class="text-xs text-indigo-100/70" x-text="selectedInfo.region + ' · ' + selectedInfo.province"></div>
                                <h2 class="text-2xl font-extrabold text-amber-300 drop-shadow-[0_0_10px_rgba(251,191,36,.5)]" x-text="selectedInfo.title"></h2>
                            </div>
                            <template x-if="!selectedInfo.owner">
                                @if ($isKeyman)
                                    <div class="flex items-center gap-2 rounded-xl bg-emerald-500/15 px-3 py-2 text-sm font-semibold text-emerald-300 ring-1 ring-emerald-400/40">✅ สถานะ: ว่าง พร้อมให้จอง</div>
                                @else
                                    <div class="rounded-xl bg-white/5 px-3 py-2 text-sm text-indigo-100/80 ring-1 ring-white/10">ยังไม่มีผู้จัดการเขตดูแลอำเภอนี้ — แชทหาผู้จัดการเขตในรายชื่อเพื่อสอบถามได้</div>
                                @endif
                            </template>
                            <template x-if="selectedInfo.owner">
                                <div class="flex items-center gap-3 rounded-xl bg-violet-500/15 px-3 py-2 ring-1 ring-violet-300/40">
                                    <img x-show="!selectedInfo.owner.hidden" :src="selectedInfo.owner.photo || null" alt="" class="h-10 w-10 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + selectedInfo.owner.color">
                                    <div class="text-sm">
                                        <div class="font-semibold" x-text="selectedInfo.mine ? 'คุณดูแลพื้นที่นี้' : '{{ $isKeyman ? 'จองแล้วโดย' : 'ผู้จัดการเขต' }}'"></div>
                                        <div x-show="!selectedInfo.mine" class="text-indigo-100/80" x-text="selectedInfo.owner.name"></div>
                                    </div>
                                </div>
                            </template>

                            <div class="grid gap-2">
                                @if ($isKeyman)
                                @include('user.zone-map.partials.eve-hint')
                                @include('user.zone-map.partials.book')
                                <button type="button" x-show="selectedInfo.mine" @click="releaseSelected()" :disabled="busy" class="min-h-[50px] rounded-xl bg-rose-500/10 font-bold text-rose-300 ring-1 ring-rose-400/50 transition hover:bg-rose-500/20 disabled:opacity-60">✖ ยกเลิกการจอง</button>
                                @endif
                                <button type="button" x-show="selectedInfo.owner && !selectedInfo.owner.hidden && !selectedInfo.mine" @click="openChat(selectedInfo.owner.id, selectedInfo.code); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="min-h-[50px] rounded-xl {{ $violetBtn }}">💬 {{ $isKeyman ? 'แชทหาเจ้าของพื้นที่' : 'แชทหาผู้จัดการเขต' }}</button>
                                @if ($isSuperAdmin)
                                <button type="button" x-show="!selectedInfo.owner" @click="openAssignSelected()" :disabled="busy" class="min-h-[46px] rounded-xl bg-amber-400/10 font-semibold text-amber-200 ring-1 ring-amber-300/50 transition hover:bg-amber-400/20 disabled:opacity-60">🛡️ จองให้สมาชิกคนอื่น</button>
                                <button type="button" x-show="selectedInfo.owner && !selectedInfo.mine" @click="adminReleaseSelected()" :disabled="busy" class="min-h-[46px] rounded-xl bg-rose-500/10 font-semibold text-rose-300 ring-1 ring-rose-400/50 transition hover:bg-rose-500/20 disabled:opacity-60">🛡️ ยกเลิกการจองของคนนี้</button>
                                @endif
                            </div>
                        </div>
                    </template>

                    <template x-if="!selectedInfo && provinceInfo">
                        <div class="space-y-3">
                            <div>
                                <div class="text-xs text-indigo-100/70" x-text="provinceInfo.region"></div>
                                <h2 class="text-2xl font-extrabold" x-text="'จ.' + provinceInfo.name"></h2>
                            </div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="rounded-xl bg-white/5 p-2 ring-1 ring-white/10"><div class="text-xl font-bold" x-text="provinceInfo.count"></div><div class="text-xs text-indigo-100/70">อำเภอ</div></div>
                                <div class="rounded-xl bg-emerald-500/10 p-2 ring-1 ring-emerald-400/30"><div class="text-xl font-bold text-emerald-300" x-text="provinceInfo.free"></div><div class="text-xs text-indigo-100/70">ว่าง</div></div>
                                @if ($isKeyman)
                                <div class="rounded-xl bg-fuchsia-500/10 p-2 ring-1 ring-fuchsia-400/30"><div class="text-xl font-bold text-fuchsia-300" x-text="provinceInfo.mine"></div><div class="text-xs text-indigo-100/70">ของฉัน</div></div>
                                @else
                                <div class="rounded-xl bg-fuchsia-500/10 p-2 ring-1 ring-fuchsia-400/30"><div class="text-xl font-bold text-fuchsia-300" x-text="provinceInfo.count - provinceInfo.free"></div><div class="text-xs text-indigo-100/70">มีผู้ดูแล</div></div>
                                @endif
                            </div>
                            @if ($isKeyman)
                            <p class="text-sm text-indigo-100/70">เลือกอำเภอจากช่องเหนือแผนที่ หรือคลิกบนแผนที่ แล้วกดจอง</p>
                            <button type="button" x-show="provinceInfo.free > 0" @click="claimProvince()" :disabled="busy" class="min-h-[46px] w-full rounded-xl {{ $goldBtn }} disabled:opacity-60">จองอำเภอที่ว่างทั้งจังหวัด</button>
                            <button type="button" x-show="provinceInfo.mine > 0" @click="releaseProvince()" :disabled="busy" class="min-h-[46px] w-full rounded-xl font-semibold text-rose-300 ring-1 ring-rose-400/50 transition hover:bg-rose-500/10 disabled:opacity-60">ยกเลิกพื้นที่ของฉันในจังหวัดนี้</button>
                            @else
                            <p class="text-sm text-indigo-100/70">คลิกอำเภอบนแผนที่เพื่อดูผู้จัดการเขตที่ดูแล แล้วกดแชทติดต่อได้เลย</p>
                            @endif
                            @if ($isSuperAdmin)
                            <button type="button" x-show="provinceInfo.free > 0" @click="openAssignProvince()" :disabled="busy" class="min-h-[46px] w-full rounded-xl bg-amber-400/10 font-semibold text-amber-200 ring-1 ring-amber-300/50 transition hover:bg-amber-400/20 disabled:opacity-60">🛡️ จองอำเภอที่ว่างทั้งจังหวัดให้สมาชิก</button>
                            <button type="button" x-show="provinceInfo.count - provinceInfo.free - provinceInfo.mine > 0" @click="adminReleaseProvince()" :disabled="busy" class="min-h-[46px] w-full rounded-xl bg-rose-500/10 font-semibold text-rose-300 ring-1 ring-rose-400/50 transition hover:bg-rose-500/20 disabled:opacity-60">🛡️ ยกเลิกการจองของคนอื่นในจังหวัดนี้</button>
                            @endif
                        </div>
                    </template>

                    <template x-if="!selectedInfo && !provinceInfo">
                        <div class="space-y-3 text-sm text-indigo-100/85">
                            <div class="text-4xl drop-shadow-[0_0_10px_rgba(192,132,252,.8)]">🧭</div>
                            @if ($isKeyman)
                            <p class="text-base font-bold text-white">เลือกพื้นที่ที่อยากดูแล</p>
                            <ol class="list-inside list-decimal space-y-1">
                                <li>เลือกจังหวัดและอำเภอเหนือแผนที่ แผนที่จะพาไปเอง</li>
                                <li>ยังไม่รู้จะเลือกเขตไหน กด <b class="text-white">ให้น้อง Eve เลือกเขตให้</b></li>
                                <li>กด <b class="text-amber-300">จองพื้นที่นี้</b></li>
                            </ol>
                            <p x-show="me.profile" class="rounded-xl bg-fuchsia-500/10 px-3 py-2 ring-1 ring-fuchsia-400/30">ตอนนี้คุณดูแล <b x-text="myCount"></b> อำเภอ (สูงสุด <span x-text="maxClaims"></span>)</p>
                            @else
                            <p class="text-base font-bold text-white">ติดต่อผู้จัดการเขต</p>
                            <ol class="list-inside list-decimal space-y-1">
                                <li>เลือกจังหวัดและอำเภอเหนือแผนที่ หรือคลิกบนแผนที่</li>
                                <li>ดูว่าใครเป็นผู้จัดการเขต แล้วกด <b class="text-amber-300">💬 แชทหาผู้จัดการเขต</b></li>
                            </ol>
                            <p class="rounded-xl bg-fuchsia-500/10 px-3 py-2 ring-1 ring-fuchsia-400/30">หรือกด 💬 ข้างชื่อผู้จัดการเขตในรายชื่อได้เลย — ผู้จัดการเขตจะได้รับแจ้งเตือนทั้งในแอปและบนเว็บ</p>
                            @endif
                        </div>
                    </template>

                    @if ($isSuperAdmin)
                    {{-- ---- เลือกสมาชิกที่จะจองให้ (ซูเปอร์แอดมิน) ---- --}}
                    <div x-show="assign.open" x-cloak x-ref="assignBox" class="mt-3 space-y-2 rounded-xl bg-amber-400/10 p-3 ring-1 ring-amber-300/40">
                        <div class="flex items-start gap-2">
                            <div class="flex-1 text-sm font-bold text-amber-200" x-text="'จอง ' + assign.label + ' ให้ใคร?'"></div>
                            <button type="button" @click="closeAssign()" class="-mt-1 h-8 w-8 shrink-0 rounded-lg hover:bg-white/10" aria-label="ปิด">✕</button>
                        </div>
                        <input type="search" x-model="assign.q" @input="assignTyped()" placeholder="ชื่อ เบอร์โทร อีเมล หรือรหัสสมาชิก" class="{{ $input }} px-3 py-2.5">
                        <p x-show="assign.loading" class="text-xs text-indigo-100/70">กำลังค้นหา…</p>
                        <p x-show="assign.searched && !assign.loading && !assign.results.length" class="text-xs text-indigo-100/70">ไม่พบสมาชิกที่ตรงกับคำค้น</p>
                        <p x-show="!assign.searched && !assign.loading && assignChoices.length" class="text-xs text-indigo-100/70">ผู้จัดการเขตบนแผนที่ (พิมพ์เพื่อหาสมาชิกคนอื่น)</p>
                        <div class="max-h-60 space-y-1 overflow-y-auto">
                            <template x-for="u in assignChoices" :key="u.id">
                                <button type="button" @click="assignTo(u)" :disabled="busy || !u.eligible" class="flex w-full items-center gap-2 rounded-lg px-2 py-2 text-left transition hover:bg-white/10 disabled:opacity-50">
                                    <img x-show="u.photo" :src="u.photo || null" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover">
                                    <span x-show="!u.photo" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-white/10">👤</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-semibold" x-text="u.name"></span>
                                        <span class="block truncate text-xs text-indigo-100/60" x-text="u.hint"></span>
                                    </span>
                                    <span class="shrink-0 text-right text-xs text-indigo-100/70" x-text="u.eligible ? u.count + ' อำเภอ' : 'ยังไม่อยู่ในรายชื่อ'"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    @endif
                </div>

                {{-- ---- ดูออฟฟิศของคนอื่น (จอเล็ก) ---- --}}
                <div x-show="tab === 'officeView'" x-cloak class="p-4">
                    <template x-if="officeView">
                        <div class="space-y-3">
                            <div class="flex items-center gap-3">
                                <img :src="officeView.photo" alt="" class="h-14 w-14 rounded-2xl object-cover ring-2 ring-amber-300">
                                <div>
                                    <div class="text-xs text-amber-300">🏢 ออฟฟิศ</div>
                                    <div class="text-lg font-bold" x-text="officeView.office.name || ('ออฟฟิศ' + officeView.name)"></div>
                                    <div class="text-sm text-indigo-100/70" x-text="officeView.name"></div>
                                </div>
                            </div>
                            <div x-show="officeView.office.hours" class="text-sm">🕘 <span x-text="officeView.office.hours"></span></div>
                            <div x-show="officeView.office.address" class="text-sm text-indigo-100/85">📍 <span x-text="officeView.office.address"></span></div>
                            <div class="grid grid-cols-2 gap-2">
                                <a :href="navUrl(officeView.office)" target="_blank" rel="noopener" class="flex min-h-[44px] items-center justify-center gap-1 rounded-xl bg-white/10 text-sm font-semibold ring-1 ring-white/20 hover:bg-white/15">🧭 นำทาง</a>
                                <button type="button" x-show="officeView.id !== me.id" @click="openChat(officeView.id); $refs.chatBox.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="min-h-[44px] rounded-xl {{ $violetBtn }}">💬 แชท</button>
                            </div>
                        </div>
                    </template>
                </div>

                @if ($isKeyman)
                {{-- ---- แท็บโปรไฟล์ ---- --}}
                <div x-show="tab === 'profile'" x-cloak class="space-y-4 p-4">
                    <p x-show="!me.profile" class="rounded-xl bg-amber-400/10 px-3 py-2 text-sm text-amber-200 ring-1 ring-amber-300/40">ลงชื่อและรูปของคุณก่อน แล้วจึงจองพื้นที่ได้</p>
                    <label class="block">
                        <span class="text-sm font-semibold">ชื่อ-นามสกุล (ผู้จอง/ผู้ดูแล)</span>
                        <input type="text" maxlength="80" x-model="profileForm.display_name" class="mt-1 {{ $input }} px-3 py-2.5">
                    </label>
                    <div>
                        <span class="text-sm font-semibold">อัปโหลดรูปตัวเอง</span>
                        <div class="mt-1 flex items-center gap-3">
                            <img :src="profileForm.preview || (myManager && myManager.photo) || me.suggested_photo" alt="" class="h-20 w-20 rounded-2xl object-cover ring-2 ring-fuchsia-400/60">
                            <label class="flex min-h-[80px] flex-1 cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-fuchsia-400/50 text-center text-sm text-indigo-100/75 transition hover:bg-white/5">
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
                                <button type="button" @click="profileForm.color = c" class="h-9 w-9 rounded-full ring-offset-2 ring-offset-[#140a35] transition hover:scale-110" :class="profileForm.color === c ? 'ring-2 ring-white' : ''" :style="'background:' + c" :aria-label="'สี ' + c"></button>
                            </template>
                        </div>
                    </div>
                    <button type="button" @click="saveProfile()" :disabled="busy" class="min-h-[50px] w-full rounded-xl {{ $violetBtn }} disabled:opacity-60">
                        <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกข้อมูลผู้จัดการเขต'"></span>
                    </button>
                </div>

                {{-- ---- แท็บออฟฟิศของฉัน ---- --}}
                <div x-show="tab === 'office'" x-cloak class="space-y-3 p-4">
                    <div class="text-lg font-bold">🏢 ตั้งค่าออฟฟิศของฉัน</div>

                    <template x-if="mapsState !== 'nokey' && mapsState !== 'error'">
                        <div class="space-y-3">
                            <input type="search" x-ref="gsearch" @keydown.enter.prevent="searchAddress()" placeholder="🔍 ค้นหาสถานที่จาก Google Maps" class="{{ $input }} px-3 py-2.5">
                            <div class="relative overflow-hidden rounded-2xl ring-1 ring-fuchsia-400/30">
                                <div x-ref="gmap" class="h-60 w-full bg-[#0d0630]"></div>
                                <div x-show="mapsState === 'loading'" class="absolute inset-0 flex items-center justify-center text-sm text-indigo-100/70">กำลังโหลด Google Maps…</div>
                                <div class="pointer-events-none absolute bottom-2 left-1/2 -translate-x-1/2 rounded-full bg-amber-400 px-3 py-1 text-xs font-bold text-indigo-950 shadow-[0_0_14px_rgba(251,191,36,.9)]">ลากหมุดเพื่อย้ายตำแหน่ง</div>
                            </div>
                        </div>
                    </template>
                    <template x-if="mapsState === 'nokey' || mapsState === 'error'">
                        <div class="space-y-2 rounded-xl bg-amber-400/10 p-3 text-sm text-amber-100 ring-1 ring-amber-300/40">
                            <p x-text="mapsState === 'nokey' ? 'ระบบยังไม่ได้ตั้งค่า Google Maps — ใช้ตำแหน่งปัจจุบันหรือกรอกพิกัดเองได้' : 'โหลด Google Maps ไม่สำเร็จ — ใช้ตำแหน่งปัจจุบันหรือกรอกพิกัดเองได้'"></p>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="number" step="0.0000001" x-model="officeForm.lat" placeholder="ละติจูด" class="{{ $input }} px-2 py-2">
                                <input type="number" step="0.0000001" x-model="officeForm.lng" placeholder="ลองจิจูด" class="{{ $input }} px-2 py-2">
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="useMyLocation()" class="flex min-h-[46px] w-full items-center justify-center gap-2 rounded-xl font-semibold ring-1 ring-fuchsia-300/50 transition hover:bg-white/5">🎯 ใช้ตำแหน่งปัจจุบันของฉัน</button>

                    <label class="block"><span class="text-sm font-semibold">📍 ที่อยู่ออฟฟิศ (จาก Google Maps)</span>
                        <input type="text" maxlength="255" x-model="officeForm.address" class="mt-1 {{ $input }} px-3 py-2.5"></label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="block"><span class="text-sm font-semibold">ชื่อออฟฟิศ</span>
                            <input type="text" maxlength="120" x-model="officeForm.name" placeholder="เช่น ออฟฟิศขอนแก่น" class="mt-1 {{ $input }} px-3 py-2.5"></label>
                        <label class="block"><span class="text-sm font-semibold">เวลาทำการ</span>
                            <input type="text" maxlength="120" x-model="officeForm.hours" placeholder="จ.-ส. 08:30-17:30" class="mt-1 {{ $input }} px-3 py-2.5"></label>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" @click="saveOffice()" :disabled="busy" class="min-h-[50px] rounded-xl {{ $goldBtn }} disabled:opacity-60">✔ บันทึกตำแหน่งออฟฟิศ</button>
                        <button type="button" x-show="myManager && myManager.office" @click="removeOffice()" :disabled="busy" class="min-h-[50px] rounded-xl font-semibold text-rose-300 ring-1 ring-rose-400/50 hover:bg-rose-500/10 disabled:opacity-60">เอาหมุดออก</button>
                    </div>
                    <p class="text-xs text-indigo-100/60">🔄 ย้ายออฟฟิศ: ลากหมุดหรือค้นหาที่ใหม่ แล้วกดบันทึกอีกครั้ง</p>
                </div>
                @endif
            </div>

            {{-- ---- แชทผู้จัดการเขต ---- --}}
            <div x-ref="chatBox" data-tour="network.zone-map.chat" class="{{ $glass }} scroll-mt-24 overflow-hidden">
                <div class="flex items-center gap-2 border-b border-white/10 px-4 py-3">
                    <button type="button" x-show="chat.peer" x-cloak @click="backToThreads()" class="-ml-1 rounded-lg px-2 py-1 text-lg hover:bg-white/10" aria-label="กลับไปรายการแชท">‹</button>
                    <template x-if="chat.peer">
                        <img :src="chat.peer.photo" alt="" class="h-8 w-8 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + chat.peer.color">
                    </template>
                    <div class="flex-1 font-bold">
                        <span x-text="chat.peer ? chat.peer.name : '💬 แชทผู้จัดการเขต'"></span>
                        <span x-show="!chat.peer" class="text-xs font-normal text-indigo-100/60">(ออนไลน์ 24 ชม.)</span>
                    </div>
                    <button type="button" x-show="!chat.open" @click="openChat()" class="text-sm font-semibold text-amber-300">เปิด</button>
                    <button type="button" x-show="chat.open" x-cloak @click="chat.open = false" class="h-8 w-8 rounded-lg hover:bg-white/10" aria-label="ย่อแชท">—</button>
                </div>

                <div x-show="chat.open" x-cloak>
                    {{-- รายการห้อง --}}
                    <div x-show="!chat.peer" class="max-h-80 overflow-y-auto">
                        <template x-for="t in chat.threads" :key="t.user_id">
                            <button type="button" @click="openThread(t)" class="flex w-full items-center gap-3 px-4 py-3 text-left hover:bg-white/5">
                                <img :src="t.photo" alt="" class="h-10 w-10 rounded-full object-cover ring-2" :style="'--tw-ring-color:' + t.color">
                                <span class="min-w-0 flex-1"><span class="flex items-center gap-1.5 font-semibold"><span class="truncate" x-text="t.name"></span><span x-show="!t.manager" class="shrink-0 rounded-full bg-white/10 px-1.5 text-[10px] font-normal text-indigo-100/70">สมาชิก</span></span><span class="block truncate text-xs text-indigo-100/60" x-text="t.last"></span></span>
                                <span x-show="t.unread" class="rounded-full bg-rose-500 px-2 text-xs font-bold leading-5 text-white" x-text="t.unread"></span>
                            </button>
                        </template>
                        <p x-show="!chat.threads.length" class="px-4 py-6 text-center text-sm text-indigo-100/60">ยังไม่มีแชท — กด 💬 ข้างชื่อผู้จัดการเขต หรือปุ่มแชทบนการ์ดอำเภอเพื่อเริ่มคุย</p>
                    </div>

                    {{-- ห้องแชท --}}
                    <div x-show="chat.peer">
                        <div x-ref="chatList" class="h-72 space-y-2 overflow-y-auto bg-black/20 px-3 py-3">
                            <div x-show="chat.loading" class="py-6 text-center text-sm text-indigo-100/60">กำลังโหลด…</div>
                            <template x-for="m in chat.messages" :key="m.id">
                                <div class="flex" :class="m.mine ? 'justify-end' : 'justify-start'">
                                    <div class="max-w-[80%] rounded-2xl px-3 py-2 text-sm" :class="m.mine ? 'rounded-br-sm bg-gradient-to-r from-violet-600 to-fuchsia-600 text-white shadow-[0_0_12px_-3px_rgba(217,70,239,.8)]' : 'rounded-bl-sm bg-white/10 text-white ring-1 ring-white/10'">
                                        <div x-show="m.amp" class="mb-1 text-[11px] opacity-80" x-text="'📍 ' + m.amp"></div>
                                        <div class="whitespace-pre-line break-words" x-text="m.body"></div>
                                        <div class="mt-0.5 text-right text-[10px] opacity-70" x-text="timeText(m.at)"></div>
                                    </div>
                                </div>
                            </template>
                            <p x-show="!chat.loading && !chat.messages.length" class="py-6 text-center text-sm text-indigo-100/60">{{ $isKeyman ? 'เริ่มคุยได้เลย เช่น ขอแบ่งพื้นที่หรือนัดคุยงาน' : 'เริ่มคุยได้เลย เช่น สอบถามสินค้า สมัครสมาชิก หรือนัดพบ' }}</p>
                        </div>
                        <form @submit.prevent="sendChat()" class="flex items-end gap-2 border-t border-white/10 p-2">
                            <textarea x-model="chat.draft" rows="2" maxlength="1000" placeholder="พิมพ์ข้อความ…" @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); sendChat(); }"
                                      class="min-h-[44px] flex-1 resize-none {{ $input }} px-3 py-2"></textarea>
                            <button type="submit" :disabled="chat.sending || !chat.draft.trim()" class="h-11 w-11 shrink-0 rounded-xl text-lg {{ $violetBtn }} disabled:opacity-50" aria-label="ส่งข้อความ">➤</button>
                        </form>
                    </div>
                </div>
            </div>
        </aside>
    </div>

    @if ($isKeyman)
        @include('user.zone-map.partials.income')
    @endif
</div>
@endsection

@push('scripts')
    @vite(['resources/js/zone-map.js'])
@endpush
