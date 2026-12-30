{{--
 | แต่งตั้งผู้จัดการเขต (2026-12-18) — เฉพาะไอดี CEO และซูเปอร์แอดมิน
 | 1) ตั้งผู้ลงนาม + ลายเซ็น (เซ็นบนจอหรืออัปโหลดรูป)  2) เลือกคีย์แมนที่ลงทะเบียนผู้จัดการเขตแล้ว → ออกหนังสือ
 | 3) รายการที่ออกแล้ว: พิมพ์หนังสือ/ใบประกาศ (ออฟไลน์) · ลิงก์ใบประกาศออนไลน์ · เพิกถอน
 | ผู้รับแต่งตั้งและเขตรับผิดชอบมาจากหน้าแผนที่ผู้จัดการเขต (/user/zone-map) — สอดคล้องกับหน้าสมัครเสมอ
 --}}
@extends('layouts.user-nova')

@section('title', 'แต่งตั้งผู้จัดการเขต')

@section('content')
@php
    $card = 'rounded-2xl bg-white dark:bg-gray-800 ring-1 ring-gray-200 dark:ring-gray-700 shadow-sm';
    $input = 'w-full rounded-xl border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 text-sm focus:border-amber-500 focus:ring-amber-500';
    $label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1';
    $goldBtn = 'inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-b from-amber-300 to-amber-500 px-5 py-3 text-sm font-bold text-slate-900 shadow hover:from-amber-200 hover:to-amber-400 transition disabled:opacity-50';
    $ghostBtn = 'inline-flex items-center justify-center gap-1.5 rounded-lg px-3 py-2 text-xs font-semibold ring-1 ring-gray-300 dark:ring-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 transition';
@endphp

<script>
    // แผ่นเซ็นลายมือชื่อ (เมาส์/นิ้ว/ปากกา) → PNG พื้นใส ส่งไปกับฟอร์มผู้ลงนาม
    window.zaSigner = function () {
        return {
            drawn: false,
            ctx: null,
            drawing: false,
            init() {
                const c = this.$refs.pad;
                const ratio = window.devicePixelRatio || 1;
                c.width = c.offsetWidth * ratio;
                c.height = c.offsetHeight * ratio;
                this.ctx = c.getContext('2d');
                this.ctx.scale(ratio, ratio);
                this.ctx.lineWidth = 2.6;
                this.ctx.lineCap = 'round';
                this.ctx.lineJoin = 'round';
                this.ctx.strokeStyle = '#0b1b3f';
            },
            pos(e) {
                const r = this.$refs.pad.getBoundingClientRect();
                return { x: e.clientX - r.left, y: e.clientY - r.top };
            },
            start(e) {
                this.drawing = true;
                this.$refs.pad.setPointerCapture(e.pointerId);
                const p = this.pos(e);
                this.ctx.beginPath();
                this.ctx.moveTo(p.x, p.y);
            },
            move(e) {
                if (!this.drawing) return;
                const p = this.pos(e);
                this.ctx.lineTo(p.x, p.y);
                this.ctx.stroke();
                this.drawn = true;
            },
            end() { this.drawing = false; },
            clear() {
                const c = this.$refs.pad;
                this.ctx.clearRect(0, 0, c.width, c.height);
                this.drawn = false;
            },
            submit(e) {
                if (this.drawn) this.$refs.data.value = this.$refs.pad.toDataURL('image/png');
            },
        };
    };

    // ฟอร์มออกหนังสือ: เลือกผู้จัดการเขต → ดึงชื่อ + เขตปัจจุบันมาเติม
    window.zaIssue = function (cfg) {
        return {
            userId: cfg.oldUserId || '',
            name: cfg.oldName || '',
            territory: [],
            amphoes: 0,
            loading: false,
            error: '',
            async pick(id) {
                this.userId = id;
                this.loading = true;
                this.error = '';
                try {
                    const res = await fetch(cfg.prefillUrl.replace('__ID__', id), { headers: { 'Accept': 'application/json' } });
                    const j = await res.json();
                    if (!res.ok || !j.success) throw new Error('load');
                    this.name = j.name;
                    this.territory = j.territory;
                    this.amphoes = j.amphoe_count;
                } catch (e) {
                    this.error = 'โหลดข้อมูลผู้จัดการเขตไม่สำเร็จ ลองใหม่อีกครั้ง';
                } finally {
                    this.loading = false;
                }
                this.$nextTick(() => this.$refs.form.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
        };
    };

    // คัดลอกลิงก์ใบประกาศออนไลน์
    window.zaCopy = function (url, el) {
        const done = () => { const t = el.innerText; el.innerText = '✓ คัดลอกแล้ว'; setTimeout(() => el.innerText = t, 1500); };
        if (navigator.clipboard) navigator.clipboard.writeText(url).then(done, () => window.prompt('คัดลอกลิงก์นี้', url));
        else window.prompt('คัดลอกลิงก์นี้', url);
    };
</script>

<div class="mx-auto max-w-6xl space-y-6 px-3 py-6 sm:px-6">
    {{-- หัวเรื่อง --}}
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 p-6 text-white shadow-lg ring-1 ring-amber-400/30 sm:p-8">
        <div class="absolute -right-10 -top-10 h-40 w-40 rounded-full bg-amber-400/20 blur-3xl"></div>
        <div class="relative flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase tracking-[.3em] text-amber-300">Thaiprompt Platform</p>
                <h1 class="mt-1 text-2xl font-bold sm:text-3xl">📜 แต่งตั้งผู้จัดการเขต</h1>
                <p class="mt-2 max-w-2xl text-sm text-indigo-100/80">
                    ออกหนังสือแต่งตั้งพร้อมใบประกาศให้ผู้จัดการเขตที่ลงทะเบียนบนแผนที่แล้ว พิมพ์ได้ทั้งแบบกระดาษ
                    และส่งลิงก์ใบประกาศออนไลน์ที่ทุกคนสแกน QR ตรวจสอบได้ · เมนูนี้เห็นเฉพาะ CEO และผู้ดูแลระบบสูงสุด
                </p>
            </div>
            <a href="{{ route('user.zone-map.index') }}" class="{{ $ghostBtn }} !text-amber-100 !ring-amber-300/40 hover:!bg-white/10 shrink-0">🗺️ เปิดแผนที่ผู้จัดการเขต</a>
        </div>
    </div>

    {{-- ข้อความสำเร็จแสดงเป็น toast จาก layout อยู่แล้ว --}}
    @if (session('error'))
        <div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200 dark:bg-rose-900/30 dark:text-rose-200 dark:ring-rose-800">⚠️ {{ session('error') }}</div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-200 dark:bg-rose-900/30 dark:text-rose-200 dark:ring-rose-800">
            @foreach ($errors->all() as $err)<div>⚠️ {{ $err }}</div>@endforeach
        </div>
    @endif
    @unless ($ceoSet)
        <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200 dark:bg-amber-900/30 dark:text-amber-100 dark:ring-amber-800">
            ยังไม่ได้ตั้งไอดี CEO ในหน้าแอดมิน "CEO · คีย์แมน · แบ่ง GP" — ตอนนี้มีแค่ผู้ดูแลระบบสูงสุดที่เข้าหน้านี้ได้
        </div>
    @endunless

    @if (session('issued_id') && ($issued = $appointments->firstWhere('id', session('issued_id'))))
        <div class="{{ $card }} flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between ring-amber-300 dark:ring-amber-600">
            <div class="text-sm text-gray-700 dark:text-gray-200">
                <b class="text-gray-900 dark:text-white">ออกหนังสือเลขที่ {{ $issued->appointment_no }} แล้ว</b><br>
                พิมพ์หรือส่งลิงก์ใบประกาศออนไลน์ให้ {{ $issued->appointee_name }} ได้เลย
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('user.zone-appointments.letter', $issued) }}" target="_blank" class="{{ $ghostBtn }}">📄 หนังสือแต่งตั้ง</a>
                <a href="{{ route('user.zone-appointments.certificate', $issued) }}" target="_blank" class="{{ $ghostBtn }}">🏅 ใบประกาศ</a>
                <a href="{{ $issued->publicUrl() }}" target="_blank" class="{{ $goldBtn }} !py-2 !text-xs">🌐 เปิดใบประกาศออนไลน์</a>
            </div>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-5">
        {{-- ผู้ลงนาม --}}
        <section class="{{ $card }} p-5 lg:col-span-2" x-data="zaSigner()">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">✍️ ผู้ลงนาม</h2>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">พิมพ์บนหนังสือและใบประกาศทุกฉบับที่ออกหลังจากนี้ (ฉบับที่ออกไปแล้วไม่เปลี่ยน)</p>

            <form method="POST" action="{{ route('user.zone-appointments.signer') }}" enctype="multipart/form-data" class="mt-4 space-y-4" @submit="submit">
                @csrf
                <div data-tour="network.zone-appointments.signer">
                    <label class="{{ $label }}" for="signer_name">ชื่อผู้ลงนาม</label>
                    <input id="signer_name" name="signer_name" class="{{ $input }}" required maxlength="150" value="{{ old('signer_name', $signer['name']) }}" placeholder="เช่น ดร.วิรุฬห์ ชลหาญ">
                </div>
                <div>
                    <label class="{{ $label }}" for="signer_title">ตำแหน่ง</label>
                    <input id="signer_title" name="signer_title" class="{{ $input }}" required maxlength="150" value="{{ old('signer_title', $signer['title']) }}">
                </div>

                <div>
                    <span class="{{ $label }}">ลายเซ็นปัจจุบัน</span>
                    <div class="flex h-24 items-center justify-center rounded-xl bg-[#fbf6e8] ring-1 ring-amber-200 dark:ring-amber-700">
                        @if ($signaturePreview)
                            <img src="{{ $signaturePreview }}" alt="ลายเซ็นปัจจุบัน" class="max-h-20 max-w-[80%] object-contain">
                        @else
                            <span class="text-xs text-gray-500">ยังไม่มีลายเซ็น — เอกสารจะเว้นช่องให้เซ็นด้วยปากกา</span>
                        @endif
                    </div>
                </div>

                <div>
                    <div class="mb-1 flex items-center justify-between">
                        <span class="{{ $label }} !mb-0">เซ็นใหม่บนจอ</span>
                        <button type="button" class="text-xs font-semibold text-amber-600 hover:underline" @click="clear()">ล้าง</button>
                    </div>
                    <canvas x-ref="pad" data-tour="network.zone-appointments.signature" class="h-36 w-full touch-none rounded-xl bg-white border-2 border-dashed border-amber-300 dark:border-amber-600"
                            @pointerdown.prevent="start($event)" @pointermove.prevent="move($event)" @pointerup="end()" @pointerleave="end()"></canvas>
                    <input type="hidden" name="signature_data" x-ref="data">
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">ใช้เมาส์ นิ้ว หรือปากกาเซ็นในกรอบ</p>
                </div>

                <div>
                    <label class="{{ $label }}" for="signature_file">หรืออัปโหลดรูปลายเซ็น (PNG พื้นใสดีที่สุด ไม่เกิน 2 MB)</label>
                    <input id="signature_file" type="file" name="signature_file" accept="image/png,image/jpeg,image/webp"
                           class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-amber-100 file:px-3 file:py-2 file:text-amber-900 dark:text-gray-300">
                </div>

                @if ($signaturePreview)
                    <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                        <input type="checkbox" name="clear_signature" value="1" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500">
                        ลบลายเซ็นปัจจุบัน (ใช้เซ็นด้วยปากกาแทน)
                    </label>
                @endif

                <button type="submit" class="{{ $goldBtn }} w-full">บันทึกผู้ลงนาม</button>
            </form>
        </section>

        {{-- ออกหนังสือ --}}
        <section class="{{ $card }} p-5 lg:col-span-3"
                 x-data="zaIssue({ prefillUrl: @js(route('user.zone-appointments.prefill', ['user' => '__ID__'])), oldUserId: @js(old('user_id')), oldName: @js(old('appointee_name')) })">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">🏅 ออกหนังสือแต่งตั้ง</h2>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                เลือกได้เฉพาะผู้จัดการเขตที่ลงทะเบียน จองอำเภอบนแผนที่ และคุณสมบัติครบตามเกณฑ์แล้ว · เขตรับผิดชอบดึงจากอำเภอที่จองไว้ ณ วันออก
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-2" data-tour="network.zone-appointments.candidates">
                @forelse ($candidates as $c)
                    @php($ready = $c['registered'] && $c['amphoe_count'] > 0 && ($c['qualification']['passed'] ?? true))
                    <button type="button" @if ($ready) @click="pick({{ $c['user_id'] }})" @else disabled @endif
                            :class="userId == {{ $c['user_id'] }} ? 'ring-2 ring-amber-500 bg-amber-50 dark:bg-amber-900/20' : 'ring-1 ring-gray-200 dark:ring-gray-700'"
                            class="flex items-center gap-3 rounded-xl p-3 text-left transition hover:shadow-md disabled:cursor-not-allowed disabled:opacity-60">
                        <span class="h-12 w-12 shrink-0 overflow-hidden rounded-full bg-gradient-to-br from-amber-200 to-amber-500 ring-2 ring-amber-300">
                            @if ($c['photo'])<img src="{{ $c['photo'] }}" alt="" class="h-full w-full object-cover" loading="lazy">@endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block break-words font-semibold leading-snug text-gray-900 dark:text-white">{{ $c['display_name'] ?: $c['name'] }}</span>
                            <span class="block break-words text-xs leading-relaxed text-gray-500 dark:text-gray-400">{{ $c['name'] }} · ไอดี {{ $c['user_id'] }}</span>
                            <span class="mt-1 flex flex-wrap gap-1 text-[11px]">
                                @if (! $c['registered'])
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-600 dark:bg-gray-700 dark:text-gray-300">ยังไม่ลงทะเบียนบนแผนที่</span>
                                @else
                                    <span class="rounded-full bg-indigo-50 px-2 py-0.5 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-200">{{ number_format($c['amphoe_count']) }} อำเภอ</span>
                                @endif
                                @if ($c['current'])
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">มีหนังสือ {{ $c['current']->appointment_no }}</span>
                                @endif
                                @if ($c['qualification']['passed'] ?? false)
                                    <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">คุณสมบัติครบ</span>
                                @endif
                            </span>
                            @foreach ($c['qualification']['missing'] ?? [] as $missing)
                                <span class="mt-1 block break-words text-xs leading-relaxed text-amber-700 dark:text-amber-300">• {{ $missing }}</span>
                            @endforeach
                        </span>
                    </button>
                @empty
                    <div class="sm:col-span-2 rounded-xl bg-gray-50 p-6 text-center text-sm text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">
                        ยังไม่มีผู้จัดการเขต — แอดมินตั้งรายชื่อได้ที่หน้าแบ่งค่า GP การ์ด "ผู้จัดการเขต" จากนั้นให้แต่ละคนลงทะเบียนและจองอำเภอบนแผนที่ผู้จัดการเขต
                    </div>
                @endforelse
            </div>

            <form x-ref="form" data-tour="network.zone-appointments.form" method="POST" action="{{ route('user.zone-appointments.store') }}" class="mt-6 space-y-4 border-t border-gray-100 pt-5 dark:border-gray-700"
                  @submit="if (!confirm('ออกหนังสือแต่งตั้งให้ ' + name + ' ใช่ไหม? เลขที่หนังสือจะถูกใช้ทันทีและแก้ไขภายหลังไม่ได้ (เพิกถอนแล้วออกใหม่ได้)')) $event.preventDefault()">
                @csrf
                <input type="hidden" name="user_id" :value="userId">

                <template x-if="!userId">
                    <p class="rounded-xl bg-gray-50 p-4 text-sm text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">👆 เลือกผู้จัดการเขตจากรายชื่อด้านบนก่อน</p>
                </template>
                <p x-show="loading" class="text-sm text-gray-500">กำลังโหลดข้อมูล…</p>
                <p x-show="error" x-text="error" class="text-sm text-rose-600"></p>

                <div x-show="userId" x-cloak class="space-y-4">
                    <div x-show="territory.length" class="rounded-xl bg-indigo-50/60 p-3 text-xs text-indigo-900 ring-1 ring-indigo-100 dark:bg-indigo-900/20 dark:text-indigo-100 dark:ring-indigo-800">
                        <b>เขตรับผิดชอบที่จะพิมพ์ลงหนังสือ (<span x-text="amphoes"></span> อำเภอ)</b>
                        <ul class="mt-1 space-y-0.5">
                            <template x-for="p in territory" :key="p.pro_code">
                                <li><b x-text="p.province"></b> — <span x-text="p.amphoes.join(' · ')"></span></li>
                            </template>
                        </ul>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="{{ $label }}" for="appointee_name">ชื่อ-นามสกุลผู้ได้รับแต่งตั้ง (ตามบัตรประชาชน)</label>
                            <input id="appointee_name" name="appointee_name" x-model="name" class="{{ $input }}" required maxlength="150">
                        </div>
                        <div>
                            <label class="{{ $label }}" for="position_title">ตำแหน่ง</label>
                            <input id="position_title" name="position_title" class="{{ $input }}" maxlength="100" value="{{ old('position_title', \App\Services\ZoneAppointmentService::DEFAULT_POSITION) }}">
                        </div>
                        <div>
                            <label class="{{ $label }}" for="effective_date">มีผลตั้งแต่วันที่</label>
                            <input id="effective_date" type="date" name="effective_date" class="{{ $input }}" required value="{{ old('effective_date', now()->toDateString()) }}">
                        </div>
                        <div>
                            <label class="{{ $label }}" for="end_date">ถึงวันที่ (เว้นว่าง = จนกว่าจะเพิกถอน)</label>
                            <input id="end_date" type="date" name="end_date" class="{{ $input }}" value="{{ old('end_date') }}">
                        </div>
                    </div>

                    <div>
                        <label class="{{ $label }}" for="responsibilities">ขอบเขตความรับผิดชอบ (บรรทัดละ 1 ข้อ — เอกสารใส่เลขข้อให้เอง)</label>
                        <textarea id="responsibilities" name="responsibilities" rows="9" class="{{ $input }} leading-relaxed">{{ old('responsibilities', implode("\n", $defaultResponsibilities)) }}</textarea>
                    </div>

                    <button type="submit" class="{{ $goldBtn }} w-full sm:w-auto" :disabled="loading || !userId">📜 ออกหนังสือแต่งตั้ง</button>
                </div>
            </form>
        </section>
    </div>

    {{-- รายการที่ออกแล้ว --}}
    <section class="{{ $card }} overflow-hidden">
        <div class="flex items-center justify-between border-b border-gray-100 px-5 py-4 dark:border-gray-700" data-tour="network.zone-appointments.issued">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">📚 หนังสือที่ออกแล้ว</h2>
            <span class="text-xs text-gray-500 dark:text-gray-400">ทั้งหมด {{ number_format($appointments->total()) }} ฉบับ</span>
        </div>

        <div class="divide-y divide-gray-100 dark:divide-gray-700">
            @forelse ($appointments as $ap)
                @php($ds = $ap->displayStatus())
                <div class="flex flex-col gap-3 px-5 py-4 lg:flex-row lg:items-center" x-data="{ revoking: false }">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ $ap->appointment_no }}</span>
                            @if ($ds === 'valid')
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-200">มีผล</span>
                            @elseif ($ds === 'expired')
                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-700 dark:bg-amber-900/40 dark:text-amber-200">หมดอายุ</span>
                            @else
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-semibold text-rose-700 dark:bg-rose-900/40 dark:text-rose-200">เพิกถอนแล้ว</span>
                            @endif
                        </div>
                        <div class="mt-0.5 break-words text-sm leading-relaxed text-gray-800 dark:text-gray-200">{{ $ap->appointee_name }} · {{ $ap->position_title }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $ap->territorySummary() }} · มีผล {{ \App\Models\ZoneManagerAppointment::thaiDate($ap->effective_date) }}
                            @if ($ds === 'revoked' && $ap->revoke_reason) · เหตุผล: {{ $ap->revoke_reason }} @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2" data-tour="network.zone-appointments.actions">
                        <a href="{{ route('user.zone-appointments.letter', $ap) }}" target="_blank" class="{{ $ghostBtn }}">📄 หนังสือ</a>
                        <a href="{{ route('user.zone-appointments.certificate', $ap) }}" target="_blank" class="{{ $ghostBtn }}">🏅 ใบประกาศ</a>
                        <a href="{{ $ap->publicUrl() }}" target="_blank" class="{{ $ghostBtn }}">🌐 ออนไลน์</a>
                        <button type="button" class="{{ $ghostBtn }}" onclick="zaCopy(@js($ap->publicUrl()), this)">🔗 คัดลอกลิงก์</button>
                        @if ($ap->status === 'active')
                            <button type="button" class="{{ $ghostBtn }} !text-rose-600 !ring-rose-200 dark:!ring-rose-800" @click="revoking = !revoking">เพิกถอน</button>
                        @endif
                    </div>
                    @if ($ap->status === 'active')
                        <form x-show="revoking" x-cloak method="POST" action="{{ route('user.zone-appointments.revoke', $ap) }}"
                              class="flex w-full flex-col gap-2 rounded-xl bg-rose-50 p-3 sm:flex-row dark:bg-rose-900/20 lg:basis-full"
                              @submit="if (!confirm('เพิกถอนหนังสือเลขที่ {{ $ap->appointment_no }} ใช่ไหม? ใบประกาศออนไลน์จะขึ้นว่าเพิกถอนแล้วทันที และย้อนกลับไม่ได้')) $event.preventDefault()">
                            @csrf
                            <input name="reason" required maxlength="255" class="{{ $input }}" placeholder="เหตุผลการเพิกถอน (แสดงในระบบ ไม่แสดงบนหน้าสาธารณะ)">
                            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">ยืนยันเพิกถอน</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="px-5 py-10 text-center text-sm text-gray-500 dark:text-gray-400">ยังไม่มีหนังสือแต่งตั้ง</div>
            @endforelse
        </div>

        @if ($appointments->hasPages())
            <div class="border-t border-gray-100 px-5 py-3 dark:border-gray-700">{{ $appointments->links() }}</div>
        @endif
    </section>
</div>
@endsection
