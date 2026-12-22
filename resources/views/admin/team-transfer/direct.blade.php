{{--
    ย้ายทีมโดยตรง (แอดมินย้ายเอง ไม่ต้องมีคำขอ) — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: TeamTransferController::directTransferForm ส่ง $binaryEnabled · $picked (member / sponsor / binaryParent = ข้อมูลชุดเดียวกับ
           API ค้นหา หรือ null · binaryPosition · moveConsumer · moveBinary) — ส่งไม่ผ่านแล้วกลับมา ค่าที่เลือกไว้ยังอยู่
    ส่ง POST admin.team-transfer.direct.process → MlmTeamTransferService::adminDirectTransfer
    การย้าย = ย้ายแม่ทีมในผังผู้บริโภค ลูกทีมทั้งสายย้ายตาม · ผังผู้บริหารไม่เปลี่ยน (ย้ายแม่ผังผู้บริหารที่หน้ารายละเอียดสมาชิก)
    ส่วนผัง Binary แสดงเฉพาะเมื่อเปิด binary_enabled · ปิดอยู่ → ฟอร์มส่ง transfer_unilevel=1 เสมอ
    🐛 แก้ (2026-12-18):
      - ฟอร์มเดิมใช้ $selectedMember ที่ controller ไม่ได้ส่งแล้ว + ฝังชื่อสมาชิกลงสตริง JS ตรง ๆ (ชื่อมี ' ทำ JS พัง) → ส่งผ่าน @js
      - เลือกสมาชิกแล้วไม่เห็นแม่ทีมปัจจุบัน (ฟังก์ชันโหลดว่างเปล่า) → API ค้นหาส่งแม่ทีมปัจจุบันมาด้วย แสดง "เดิม → ใหม่"
      - ค้นหาเร็ว ๆ ผลเก่ามาทับผลใหม่ · error จากเซิร์ฟเวอร์ (หมดเวลาเข้าสู่ระบบ) เงียบหาย → ใช้ลำดับคำค้น + แจ้งค้นหาไม่สำเร็จ
      - ส่งไม่ผ่านแล้วกลับมา ต้องค้นหาใหม่หมด → เติมค่าที่เลือกไว้คืน
      - กดปุ่มซ้ำได้ / ไม่มีการยืนยัน → ยืนยันพร้อมสรุปชื่อ + ปุ่มค้าง "กำลังย้าย" ระหว่างส่ง
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'ย้ายทีมโดยตรง')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $noteStep = $binaryEnabled ? 4 : 3;
@endphp

@section('content')
<div class="mld" x-data="mldDirectTransfer(@js([
        'binary' => $binaryEnabled,
        'searchUrl' => route('admin.team-transfer.direct.search-members'),
        'positionsUrl' => route('admin.team-transfer.direct.binary-positions', '__ID__'),
        'picked' => $picked,
    ]))">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ย้ายทีม · ย้ายโดยตรง</div>
            <h1 class="mld-title">ย้ายทีมโดยตรง</h1>
            <p class="mld-sub">แอดมินย้ายสมาชิกไปอยู่ใต้แม่ทีมใหม่ในผังผู้บริโภคได้ทันที ไม่ต้องรอคำขอ · ลูกทีมทั้งสายย้ายตาม · ผังผู้บริหารไม่เปลี่ยน</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> รายการคำขอย้ายทีม</a>
        </div>
    </div>

    @if(session('success'))
        <div class="mld-alert mld-alert--ok" role="status"><i class="fas fa-circle-check"></i><div>{{ session('success') }}</div></div>
    @endif
    @if(session('error'))
        <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><div>{{ session('error') }}</div></div>
    @endif
    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ย้ายไม่สำเร็จ ตรวจข้อมูลอีกครั้ง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.team-transfer.direct.process') }}" class="mld-gp" :data-confirm="confirmText()" data-confirm-title="ยืนยันการย้ายทีม" data-confirm-ok="ย้ายทีม" @submit="submit($event)" @pageshow.window="busy = false">
        @csrf
        <input type="hidden" name="member_id" :value="member ? member.id : ''">

        <div class="mld-col">
            {{-- ===== 1. สมาชิกที่จะย้าย ===== --}}
            <section class="tp-card mld-card" aria-labelledby="dt-member-h">
                <div class="mld-h"><span id="dt-member-h"><span class="mld-step">1</span> สมาชิกที่จะย้าย</span></div>

                @include('admin.team-transfer.partials.member-picker', ['key' => 'member', 'label' => 'ค้นหาสมาชิก', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิก'])

                <template x-if="member">
                    <div class="mld-people">
                        <div class="mld-person is-picked">
                            <span class="mld-av mld-av--lg" :class="member.is_business ? 'mld-av--mg' : 'mld-av--pv'" x-text="initial(member.user_name)" aria-hidden="true"></span>
                            <div class="mld-person__txt mld-wrap">
                                <b x-text="member.user_name"></b>
                                <small x-text="member.member_code + (member.user_email ? ' · ' + member.user_email : '')"></small>
                                <span class="mld-tag" :class="member.is_business ? 'mld-tag--mg' : 'mld-tag--pv'" x-text="member.is_business ? 'นักธุรกิจ' : 'ผู้บริโภค'"></span>
                            </div>
                            <button type="button" class="tp-btn tp-btn-sm mld-person__go" @click="clear('member')"><i class="fas fa-rotate"></i> เปลี่ยน</button>
                        </div>
                        <ul class="mld-rows mld-rows--kv">
                            <li><span><i class="fas fa-leaf mld-ink2"></i> แม่ทีมตอนนี้ (ผังผู้บริโภค)</span><span x-text="member.sponsor_id ? member.sponsor_name + ' · ' + member.sponsor_code : 'ไม่มีแม่ทีม (บนสุดของผัง)'"></span></li>
                            @if($binaryEnabled)
                                <li><span><i class="fas fa-code-branch mld-ink2"></i> แม่ทีมตอนนี้ (ผัง Binary)</span><span x-text="member.binary_parent_code ? member.binary_parent_name + ' · ' + member.binary_parent_code + ' ' + sideTh(member.binary_position) : 'ไม่มี (บนสุดของผัง)'"></span></li>
                            @endif
                        </ul>
                        <p class="mld-muted" x-show="member.is_business">
                            สมาชิกนี้เป็นนักธุรกิจ — ตำแหน่งในผังผู้บริหารไม่ย้ายตาม ถ้าต้องการย้ายแม่ในผังผู้บริหาร ไปที่
                            <a class="mld-link" :href="memberUrl(member.id)">หน้ารายละเอียดสมาชิก</a>
                        </p>
                    </div>
                </template>
            </section>

            {{-- ===== 2. แม่ทีมใหม่ในผังผู้บริโภค ===== --}}
            <section class="tp-card mld-card mld-card--pv" aria-labelledby="dt-pv-h">
                <div class="mld-h">
                    <span id="dt-pv-h"><span class="mld-step">2</span> แม่ทีมใหม่ในผังผู้บริโภค</span>
                    @if($binaryEnabled)
                        <label class="mld-check"><input type="checkbox" name="transfer_unilevel" value="1" x-model="moveConsumer"> <span>ย้ายในผังนี้</span></label>
                    @else
                        <input type="hidden" name="transfer_unilevel" value="1">
                        <small>ลูกทีมทั้งสายย้ายตาม</small>
                    @endif
                </div>
                <input type="hidden" name="new_unilevel_sponsor_id" :value="sponsor ? sponsor.id : ''" :disabled="!moveConsumer">

                <fieldset class="mld-fieldset" :disabled="!member || !moveConsumer">
                    <legend class="mld-muted" x-show="!member">เลือกสมาชิกที่จะย้ายก่อน</legend>
                    @include('admin.team-transfer.partials.member-picker', ['key' => 'sponsor', 'label' => 'ค้นหาแม่ทีมใหม่', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิกของแม่ทีมใหม่'])

                    <template x-if="sponsor">
                        <div class="mld-move">
                            <div class="mld-person">
                                <span class="mld-av mld-av--pv" x-text="member && member.sponsor_id ? initial(member.sponsor_name) : '–'" aria-hidden="true"></span>
                                <div class="mld-person__txt mld-wrap">
                                    <small>แม่ทีมเดิม</small>
                                    <b x-text="member && member.sponsor_id ? member.sponsor_name : 'ไม่มีแม่ทีม'"></b>
                                    <small x-text="member && member.sponsor_code ? member.sponsor_code : 'บนสุดของผัง'"></small>
                                </div>
                            </div>
                            <i class="fas fa-arrow-right mld-move__arrow" aria-label="ย้ายไป"></i>
                            <div class="mld-person is-picked">
                                <span class="mld-av" :class="sponsor.is_business ? 'mld-av--mg' : 'mld-av--pv'" x-text="initial(sponsor.user_name)" aria-hidden="true"></span>
                                <div class="mld-person__txt mld-wrap">
                                    <small>แม่ทีมใหม่</small>
                                    <b x-text="sponsor.user_name"></b>
                                    <small x-text="sponsor.member_code"></small>
                                </div>
                                <button type="button" class="tp-btn tp-btn-sm mld-person__go" @click="clear('sponsor')" aria-label="เปลี่ยนแม่ทีมใหม่"><i class="fas fa-rotate"></i></button>
                            </div>
                        </div>
                    </template>
                    <p class="mld-hint mld-gap-t">แม่ทีมใหม่ต้องไม่ใช่ลูกทีมในสายของสมาชิกเอง — ระบบตรวจให้ตอนกดย้าย</p>
                </fieldset>
            </section>

            @if($binaryEnabled)
                {{-- ===== 3. ผัง Binary (เฉพาะเมื่อเปิดใช้) ===== --}}
                <section class="tp-card mld-card mld-card--mg" aria-labelledby="dt-bin-h">
                    <div class="mld-h">
                        <span id="dt-bin-h"><span class="mld-step">3</span> ตำแหน่งใหม่ในผัง Binary</span>
                        <label class="mld-check"><input type="checkbox" name="transfer_binary" value="1" x-model="moveBinary"> <span>ย้ายในผังนี้</span></label>
                    </div>
                    <input type="hidden" name="new_binary_parent_id" :value="parent ? parent.id : ''" :disabled="!moveBinary">

                    <fieldset class="mld-fieldset" :disabled="!member || !moveBinary">
                        @include('admin.team-transfer.partials.member-picker', ['key' => 'parent', 'label' => 'ค้นหาแม่ทีมใหม่ในผัง Binary', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิก'])

                        <template x-if="parent">
                            <div class="mld-people">
                                <div class="mld-person is-picked">
                                    <span class="mld-av" :class="parent.is_business ? 'mld-av--mg' : 'mld-av--pv'" x-text="initial(parent.user_name)" aria-hidden="true"></span>
                                    <div class="mld-person__txt mld-wrap">
                                        <small>อยู่ใต้</small>
                                        <b x-text="parent.user_name"></b>
                                        <small x-text="parent.member_code"></small>
                                    </div>
                                    <button type="button" class="tp-btn tp-btn-sm mld-person__go" @click="clear('parent')" aria-label="เปลี่ยนแม่ทีมในผัง Binary"><i class="fas fa-rotate"></i></button>
                                </div>
                                <p class="mld-muted" x-show="posState === 'loading'"><i class="fas fa-spinner fa-spin"></i> กำลังตรวจขาที่ว่าง…</p>
                                <p class="mld-err" x-show="posState === 'error'" role="alert">ตรวจขาที่ว่างไม่สำเร็จ — <button type="button" class="tp-btn tp-btn-sm" @click="loadPositions()">ลองอีกครั้ง</button></p>
                                <div class="mld-radio-cards" role="radiogroup" aria-label="เลือกขา">
                                    @foreach(['left' => ['ขาซ้าย', 'fa-arrow-left'], 'right' => ['ขาขวา', 'fa-arrow-right']] as $side => [$sideLabel, $sideIcon])
                                        <label class="mld-radio-card">
                                            <input type="radio" name="new_binary_position" value="{{ $side }}" x-model="position"
                                                   :disabled="!moveBinary || posState !== 'ready' || !positions.{{ $side }}.available">
                                            <span>
                                                <b><i class="fas {{ $sideIcon }}"></i> {{ $sideLabel }}</b>
                                                <small x-text="posState !== 'ready' ? '-' : (positions.{{ $side }}.available ? 'ว่าง' : 'มีคนอยู่แล้ว: ' + occupant('{{ $side }}'))"></small>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        </template>
                    </fieldset>
                </section>
            @endif
        </div>

        <div class="mld-col">
            {{-- ===== หมายเหตุ + ยืนยัน ===== --}}
            <section class="tp-card mld-card mld-panel" aria-labelledby="dt-go-h">
                <div class="mld-h"><span id="dt-go-h"><span class="mld-step">{{ $noteStep }}</span> ตรวจแล้วย้าย</span></div>

                <ul class="mld-rows mld-rows--kv">
                    <li><span>สมาชิก</span><span x-text="member ? member.user_name + ' · ' + member.member_code : 'ยังไม่เลือก'"></span></li>
                    <li><span>ผังผู้บริโภค</span><span x-text="!moveConsumer ? 'ไม่ย้าย' : (sponsor ? 'ไปอยู่ใต้ ' + sponsor.user_name + ' · ' + sponsor.member_code : 'ยังไม่เลือกแม่ทีมใหม่')"></span></li>
                    @if($binaryEnabled)
                        <li><span>ผัง Binary</span><span x-text="!moveBinary ? 'ไม่ย้าย' : (parent ? 'ไปอยู่ใต้ ' + parent.user_name + ' ' + (sideTh(position) || '(ยังไม่เลือกขา)') : 'ยังไม่เลือก')"></span></li>
                    @endif
                    <li><span>ผังผู้บริหาร</span><span>ไม่เปลี่ยน</span></li>
                </ul>

                <div class="mld-alert mld-alert--warn" role="note">
                    <i class="fas fa-triangle-exclamation"></i>
                    <ul>
                        <li>มีผลทันที — ย้อนกลับต้องย้ายกลับเองที่หน้านี้</li>
                        <li>ลูกทีมของสมาชิกในผังผู้บริโภคย้ายตามไปทั้งสาย</li>
                        <li>คอม PV ที่เกิดไปแล้วไม่ถูกคำนวณใหม่ · ออเดอร์หลังจากนี้คิดตามผังใหม่</li>
                        <li>ระบบส่ง LINE แจ้งสมาชิกที่ถูกย้าย 1 ข้อความ</li>
                    </ul>
                </div>

                <label class="mld-field">
                    <span class="mld-label">หมายเหตุ (ไม่บังคับ)</span>
                    <textarea name="admin_notes" rows="3" maxlength="1000" class="mld-input mld-input--area" placeholder="เหตุผลที่ย้าย — เก็บไว้ในบันทึกระบบ สมาชิกไม่เห็น">{{ old('admin_notes') }}</textarea>
                    @error('admin_notes')<span class="mld-err">{{ $message }}</span>@enderror
                </label>

                <ul class="mld-list" x-show="problems.length > 0" aria-live="polite">
                    <template x-for="text in problems" :key="text">
                        <li><i class="fas fa-circle-info mld-ink2"></i><span x-text="text"></span></li>
                    </template>
                </ul>

                <div class="mld-actions">
                    <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy || problems.length > 0">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-right-left'"></i>
                        <span x-text="busy ? 'กำลังย้ายทีม…' : 'ย้ายทีม'">ย้ายทีม</span>
                    </button>
                    <a href="{{ route('admin.team-transfer.index') }}" class="tp-btn">ยกเลิก</a>
                </div>
            </section>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    /**
     * หน้าย้ายทีมโดยตรง — เลือกสมาชิก / แม่ทีมใหม่ (ผังผู้บริโภค) / แม่ทีม Binary แล้วส่งฟอร์มปกติ
     * cfg: binary (เปิดผัง Binary ไหม) · searchUrl · positionsUrl (มี __ID__) · picked (ค่าที่เลือกไว้จากเซิร์ฟเวอร์)
     */
    function mldDirectTransfer(cfg) {
        const picked = cfg.picked || {};
        const blankPositions = () => ({ left: { available: false, occupied_by: null }, right: { available: false, occupied_by: null } });
        const box = () => ({ q: '', results: [], state: 'idle', seq: 0 });
        const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };

        return {
            member: picked.member || null,
            sponsor: picked.sponsor || null,
            parent: cfg.binary ? (picked.binaryParent || null) : null,
            position: cfg.binary ? (picked.binaryPosition || '') : '',
            // ปิด Binary → ย้ายผังผู้บริโภคเสมอ
            moveConsumer: cfg.binary ? !!picked.moveConsumer : true,
            moveBinary: cfg.binary && !!picked.moveBinary,
            positions: blankPositions(),
            posState: 'idle', // idle | loading | ready | error
            busy: false,
            boxes: { member: box(), sponsor: box(), parent: box() },

            init() {
                if (this.parent) this.loadPositions();
            },

            initial(name) {
                const first = Array.from(String(name || '').trim())[0];
                return first ? first.toUpperCase() : '?';
            },
            sideTh(side) {
                return side === 'left' ? 'ขาซ้าย' : (side === 'right' ? 'ขาขวา' : '');
            },
            memberUrl(id) {
                return @js(route('admin.mlm.members.show', '__ID__')).replace('__ID__', encodeURIComponent(id));
            },
            occupant(side) {
                const o = this.positions[side] && this.positions[side].occupied_by;
                return o ? (o.user_name || o.member_code || '') : '';
            },
            // แม่ทีมใหม่ต้องไม่ใช่ตัวสมาชิกเอง (API ตัดออกให้แล้ว แต่กันไว้อีกชั้นตอนเลือกสมาชิกทีหลัง)
            isSelf(key, row) {
                return key !== 'member' && !!this.member && row.id === this.member.id;
            },

            async search(key) {
                const b = this.boxes[key];
                const q = b.q.trim();
                const seq = ++b.seq;
                if (Array.from(q).length < 2) { b.results = []; b.state = 'idle'; return; }
                b.state = 'loading';
                const params = new URLSearchParams({ q });
                if (key !== 'member' && this.member) params.set('exclude_id', this.member.id);
                try {
                    const res = await fetch(cfg.searchUrl + '?' + params.toString(), { headers, credentials: 'same-origin' });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const data = await res.json();
                    if (seq !== b.seq) return; // คำค้นเปลี่ยนไปแล้ว ทิ้งผลเก่า
                    b.results = Array.isArray(data) ? data : [];
                    b.state = b.results.length ? 'done' : 'empty';
                } catch (e) {
                    if (seq !== b.seq) return;
                    b.results = [];
                    b.state = 'error';
                }
            },

            pick(key, row) {
                const b = this.boxes[key];
                b.seq++; b.q = ''; b.results = []; b.state = 'idle';
                if (key === 'member') {
                    this.member = row;
                    // เลือกสมาชิกใหม่ที่บังเอิญเป็นแม่ทีมที่เลือกไว้ → ล้างช่องนั้น
                    if (this.sponsor && this.sponsor.id === row.id) this.sponsor = null;
                    if (this.parent && this.parent.id === row.id) this.clear('parent', false);
                } else if (key === 'sponsor') {
                    this.sponsor = row;
                } else {
                    this.parent = row;
                    this.position = '';
                    this.loadPositions();
                }
            },

            // ล้างค่าที่เลือก · focus = ย้ายเคอร์เซอร์ไปช่องค้นหาของช่องนั้น (เฉพาะตอนแอดมินกด "เปลี่ยน" เอง)
            clear(key, focus = true) {
                this[key] = null;
                if (key === 'parent') { this.position = ''; this.positions = blankPositions(); this.posState = 'idle'; }
                if (!focus) return;
                this.$nextTick(() => {
                    const input = document.querySelector('[data-picker="' + key + '"]');
                    if (input) input.focus();
                });
            },

            async loadPositions() {
                const id = this.parent && this.parent.id;
                if (!id) return;
                this.posState = 'loading';
                this.positions = blankPositions();
                try {
                    const res = await fetch(cfg.positionsUrl.replace('__ID__', encodeURIComponent(id)), { headers, credentials: 'same-origin' });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    const data = await res.json();
                    if (!this.parent || this.parent.id !== id) return; // เปลี่ยนแม่ทีมไปแล้ว
                    this.positions = {
                        left: { available: !!(data.left && data.left.available), occupied_by: data.left ? data.left.occupied_by : null },
                        right: { available: !!(data.right && data.right.available), occupied_by: data.right ? data.right.occupied_by : null },
                    };
                    this.posState = 'ready';
                    if (this.position && !this.positions[this.position].available) this.position = '';
                    if (!this.position) {
                        if (this.positions.left.available && !this.positions.right.available) this.position = 'left';
                        else if (this.positions.right.available && !this.positions.left.available) this.position = 'right';
                    }
                } catch (e) {
                    if (this.parent && this.parent.id === id) this.posState = 'error';
                }
            },

            // เหตุที่ยังกดย้ายไม่ได้ (ว่าง = พร้อม)
            get problems() {
                const list = [];
                if (!this.member) list.push('เลือกสมาชิกที่จะย้าย');
                if (cfg.binary && !this.moveConsumer && !this.moveBinary) list.push('ติ๊กอย่างน้อย 1 อย่าง: ย้ายในผังผู้บริโภค หรือผัง Binary');
                if (this.moveConsumer) {
                    if (!this.sponsor) list.push('เลือกแม่ทีมใหม่ในผังผู้บริโภค');
                    else if (this.member && this.sponsor.id === this.member.id) list.push('แม่ทีมใหม่ต้องไม่ใช่ตัวสมาชิกเอง');
                    else if (this.member && this.member.sponsor_id === this.sponsor.id) list.push('แม่ทีมใหม่คือแม่ทีมเดิม — ไม่ต้องย้าย');
                }
                if (cfg.binary && this.moveBinary) {
                    if (!this.parent) list.push('เลือกแม่ทีมใหม่ในผัง Binary');
                    else if (this.member && this.parent.id === this.member.id) list.push('แม่ทีมในผัง Binary ต้องไม่ใช่ตัวสมาชิกเอง');
                    else if (!this.position) list.push(this.posState === 'ready' && !this.positions.left.available && !this.positions.right.available
                        ? 'แม่ทีมนี้เต็มทั้งสองขาในผัง Binary — เลือกคนอื่น'
                        : 'เลือกขาซ้ายหรือขาขวาในผัง Binary');
                }
                return list;
            },

            submit(event) {
                if (this.busy || this.problems.length > 0) { event.preventDefault(); return; }
                this.busy = true;
            },

            // ข้อความในกล่องยืนยัน — ว่างเมื่อข้อมูลยังไม่ครบ (ปุ่มย้ายถูกปิดอยู่แล้ว)
            confirmText() {
                if (this.problems.length > 0 || !this.member) return '';
                const lines = ['ยืนยันย้ายทีมของ ' + this.member.user_name + ' (' + this.member.member_code + ') ?', ''];
                if (this.moveConsumer) lines.push('• ผังผู้บริโภค: ไปอยู่ใต้ ' + this.sponsor.user_name + ' (' + this.sponsor.member_code + ') — ลูกทีมย้ายตามทั้งสาย');
                if (cfg.binary && this.moveBinary) lines.push('• ผัง Binary: ไปอยู่ใต้ ' + this.parent.user_name + ' ' + this.sideTh(this.position));
                lines.push('', 'มีผลทันที · ผังผู้บริหารไม่เปลี่ยน');
                return lines.join('\n');
            },
        };
    }
</script>
@endpush
