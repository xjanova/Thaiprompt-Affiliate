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
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', 'ย้ายทีมโดยตรง')

@php
    $noteStep = $binaryEnabled ? 4 : 3;
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5" x-data="mldDirectTransfer(@js([
        'binary' => $binaryEnabled,
        'searchUrl' => route('admin.team-transfer.direct.search-members'),
        'positionsUrl' => route('admin.team-transfer.direct.binary-positions', '__ID__'),
        'picked' => $picked,
    ]))">
    <x-royal.page-header icon="fa-right-left" :back="route('admin.team-transfer.index')" class="!mb-0" title="ย้ายทีมโดยตรง">
        <x-slot:sub>แอดมินย้ายสมาชิกไปอยู่ใต้แม่ทีมใหม่ในผังผู้บริโภคได้ทันที ไม่ต้องรอคำขอ · ลูกทีมทั้งสายย้ายตาม · ผังผู้บริหารไม่เปลี่ยน</x-slot:sub>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>ย้ายไม่สำเร็จ ตรวจข้อมูลอีกครั้ง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.team-transfer.direct.process') }}" class="grid gap-4 md:gap-5 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] items-start" :data-confirm="confirmText()" data-confirm-title="ยืนยันการย้ายทีม" data-confirm-ok="ย้ายทีม" @submit="submit($event)" @pageshow.window="busy = false">
        @csrf
        <input type="hidden" name="member_id" :value="member ? member.id : ''">

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== 1. สมาชิกที่จะย้าย ===== --}}
            <section class="tr-card tr-card-body" aria-labelledby="dt-member-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dt-member-h"><span class="flex-none w-7 h-7 rounded-full grid place-items-center text-xs font-bold bg-tr-raised border border-tr-gold-line">1</span> สมาชิกที่จะย้าย</span></div>

                @include('admin.team-transfer.partials.member-picker', ['key' => 'member', 'label' => 'ค้นหาสมาชิก', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิก'])

                <template x-if="member">
                    <div class="flex flex-col gap-2.5">
                        <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line is-picked">
                            <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] !w-16 !h-16 !text-2xl" :class="member.is_business ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]'" x-text="initial(member.user_name)" aria-hidden="true"></span>
                            <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted [&_b]:!whitespace-normal [&_small]:!whitespace-normal">
                                <b x-text="member.user_name"></b>
                                <small x-text="member.member_code + (member.user_email ? ' · ' + member.user_email : '')"></small>
                                <span class="tr-pill" :class="member.is_business ? 'is-info' : 'is-success'" x-text="member.is_business ? 'นักธุรกิจ' : 'ผู้บริโภค'"></span>
                            </div>
                            <button type="button" class="tr-btn tr-btn-sm flex-none" @click="clear('member')"><i class="fas fa-rotate"></i> เปลี่ยน</button>
                        </div>
                        <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
                            <li><span><i class="fas fa-leaf text-tr-muted"></i> แม่ทีมตอนนี้ (ผังผู้บริโภค)</span><span x-text="member.sponsor_id ? member.sponsor_name + ' · ' + member.sponsor_code : 'ไม่มีแม่ทีม (บนสุดของผัง)'"></span></li>
                            @if($binaryEnabled)
                                <li><span><i class="fas fa-code-branch text-tr-muted"></i> แม่ทีมตอนนี้ (ผัง Binary)</span><span x-text="member.binary_parent_code ? member.binary_parent_name + ' · ' + member.binary_parent_code + ' ' + sideTh(member.binary_position) : 'ไม่มี (บนสุดของผัง)'"></span></li>
                            @endif
                        </ul>
                        <p class="text-xs text-tr-muted" x-show="member.is_business">
                            สมาชิกนี้เป็นนักธุรกิจ — ตำแหน่งในผังผู้บริหารไม่ย้ายตาม ถ้าต้องการย้ายแม่ในผังผู้บริหาร ไปที่
                            <a class="tr-link inline-flex items-center gap-1.5 min-h-[32px] font-semibold" :href="memberUrl(member.id)">หน้ารายละเอียดสมาชิก</a>
                        </p>
                    </div>
                </template>
            </section>

            {{-- ===== 2. แม่ทีมใหม่ในผังผู้บริโภค ===== --}}
            <section class="tr-card tr-card-body border-t-[3px] border-t-tr-success-fill" aria-labelledby="dt-pv-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                    <span id="dt-pv-h"><span class="flex-none w-7 h-7 rounded-full grid place-items-center text-xs font-bold bg-tr-raised border border-tr-gold-line">2</span> แม่ทีมใหม่ในผังผู้บริโภค</span>
                    @if($binaryEnabled)
                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="transfer_unilevel" value="1" x-model="moveConsumer"> <span>ย้ายในผังนี้</span></label>
                    @else
                        <input type="hidden" name="transfer_unilevel" value="1">
                        <small>ลูกทีมทั้งสายย้ายตาม</small>
                    @endif
                </div>
                <input type="hidden" name="new_unilevel_sponsor_id" :value="sponsor ? sponsor.id : ''" :disabled="!moveConsumer">

                <fieldset class="border-0 m-0 min-w-0 disabled:opacity-50" :disabled="!member || !moveConsumer">
                    <legend class="text-xs text-tr-muted" x-show="!member">เลือกสมาชิกที่จะย้ายก่อน</legend>
                    @include('admin.team-transfer.partials.member-picker', ['key' => 'sponsor', 'label' => 'ค้นหาแม่ทีมใหม่', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิกของแม่ทีมใหม่'])

                    <template x-if="sponsor">
                        <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2.5">
                            <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line">
                                <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))] [--ac:var(--tr-success-fill)]" x-text="member && member.sponsor_id ? initial(member.sponsor_name) : '–'" aria-hidden="true"></span>
                                <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted [&_b]:!whitespace-normal [&_small]:!whitespace-normal">
                                    <small>แม่ทีมเดิม</small>
                                    <b x-text="member && member.sponsor_id ? member.sponsor_name : 'ไม่มีแม่ทีม'"></b>
                                    <small x-text="member && member.sponsor_code ? member.sponsor_code : 'บนสุดของผัง'"></small>
                                </div>
                            </div>
                            <i class="fas fa-arrow-right text-lg text-center text-tr-gold-ink" aria-label="ย้ายไป"></i>
                            <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line is-picked">
                                <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]" :class="sponsor.is_business ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]'" x-text="initial(sponsor.user_name)" aria-hidden="true"></span>
                                <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted [&_b]:!whitespace-normal [&_small]:!whitespace-normal">
                                    <small>แม่ทีมใหม่</small>
                                    <b x-text="sponsor.user_name"></b>
                                    <small x-text="sponsor.member_code"></small>
                                </div>
                                <button type="button" class="tr-btn tr-btn-sm flex-none" @click="clear('sponsor')" aria-label="เปลี่ยนแม่ทีมใหม่"><i class="fas fa-rotate"></i></button>
                            </div>
                        </div>
                    </template>
                    <p class="tr-help mt-3">แม่ทีมใหม่ต้องไม่ใช่ลูกทีมในสายของสมาชิกเอง — ระบบตรวจให้ตอนกดย้าย</p>
                </fieldset>
            </section>

            @if($binaryEnabled)
                {{-- ===== 3. ผัง Binary (เฉพาะเมื่อเปิดใช้) ===== --}}
                <section class="tr-card tr-card-body border-t-[3px] border-t-tr-violet-fill" aria-labelledby="dt-bin-h">
                    <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted">
                        <span id="dt-bin-h"><span class="flex-none w-7 h-7 rounded-full grid place-items-center text-xs font-bold bg-tr-raised border border-tr-gold-line">3</span> ตำแหน่งใหม่ในผัง Binary</span>
                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="transfer_binary" value="1" x-model="moveBinary"> <span>ย้ายในผังนี้</span></label>
                    </div>
                    <input type="hidden" name="new_binary_parent_id" :value="parent ? parent.id : ''" :disabled="!moveBinary">

                    <fieldset class="border-0 m-0 min-w-0 disabled:opacity-50" :disabled="!member || !moveBinary">
                        @include('admin.team-transfer.partials.member-picker', ['key' => 'parent', 'label' => 'ค้นหาแม่ทีมใหม่ในผัง Binary', 'placeholder' => 'ชื่อ · อีเมล · รหัสสมาชิก'])

                        <template x-if="parent">
                            <div class="flex flex-col gap-2.5">
                                <div class="flex items-center gap-3 p-2.5 rounded-lg border border-tr-border [&.is-bad]:border-dashed [&.is-bad]:border-tr-danger [&.is-picked]:border-tr-gold-line is-picked">
                                    <span class="flex-none w-[38px] h-[38px] rounded-lg grid place-items-center font-bold text-white bg-[var(--ac,var(--tr-navy))]" :class="parent.is_business ? '[--ac:var(--tr-violet-fill)]' : '[--ac:var(--tr-success-fill)]'" x-text="initial(parent.user_name)" aria-hidden="true"></span>
                                    <div class="flex-1 min-w-0 [&>b]:block [&>b]:truncate [&>small]:block [&>small]:truncate [&>small]:text-xs [&>small]:text-tr-muted [&_b]:!whitespace-normal [&_small]:!whitespace-normal">
                                        <small>อยู่ใต้</small>
                                        <b x-text="parent.user_name"></b>
                                        <small x-text="parent.member_code"></small>
                                    </div>
                                    <button type="button" class="tr-btn tr-btn-sm flex-none" @click="clear('parent')" aria-label="เปลี่ยนแม่ทีมในผัง Binary"><i class="fas fa-rotate"></i></button>
                                </div>
                                <p class="text-xs text-tr-muted" x-show="posState === 'loading'"><i class="fas fa-spinner fa-spin"></i> กำลังตรวจขาที่ว่าง…</p>
                                <p class="tr-error" x-show="posState === 'error'" role="alert">ตรวจขาที่ว่างไม่สำเร็จ — <button type="button" class="tr-btn tr-btn-sm" @click="loadPositions()">ลองอีกครั้ง</button></p>
                                <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]" role="radiogroup" aria-label="เลือกขา">
                                    @foreach(['left' => ['ขาซ้าย', 'fa-arrow-left'], 'right' => ['ขาขวา', 'fa-arrow-right']] as $side => [$sideLabel, $sideIcon])
                                        <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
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

        <div class="flex flex-col gap-4 min-w-0">
            {{-- ===== หมายเหตุ + ยืนยัน ===== --}}
            <section class="tr-card tr-card-body space-y-4" aria-labelledby="dt-go-h">
                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span id="dt-go-h"><span class="flex-none w-7 h-7 rounded-full grid place-items-center text-xs font-bold bg-tr-raised border border-tr-gold-line">{{ $noteStep }}</span> ตรวจแล้วย้าย</span></div>

                <ul class="list-none m-0 p-0 divide-y divide-tr-border [&>li]:flex [&>li]:items-center [&>li]:justify-between [&>li]:gap-2.5 [&>li]:py-2 [&>li.is-stack]:flex-col [&>li.is-stack]:items-stretch [&_.amt]:font-bold [&_.amt]:whitespace-nowrap [&_.amt]:text-right [&_.amt_small]:block [&_.amt_small]:text-xs [&_.amt_small]:text-tr-muted [&>li>span:first-child]:flex-none [&>li>span:first-child]:text-tr-muted [&>li>:last-child]:min-w-0 [&>li>:last-child]:text-right [&>li>:last-child]:break-words">
                    <li><span>สมาชิก</span><span x-text="member ? member.user_name + ' · ' + member.member_code : 'ยังไม่เลือก'"></span></li>
                    <li><span>ผังผู้บริโภค</span><span x-text="!moveConsumer ? 'ไม่ย้าย' : (sponsor ? 'ไปอยู่ใต้ ' + sponsor.user_name + ' · ' + sponsor.member_code : 'ยังไม่เลือกแม่ทีมใหม่')"></span></li>
                    @if($binaryEnabled)
                        <li><span>ผัง Binary</span><span x-text="!moveBinary ? 'ไม่ย้าย' : (parent ? 'ไปอยู่ใต้ ' + parent.user_name + ' ' + (sideTh(position) || '(ยังไม่เลือกขา)') : 'ยังไม่เลือก')"></span></li>
                    @endif
                    <li><span>ผังผู้บริหาร</span><span>ไม่เปลี่ยน</span></li>
                </ul>

                <div class="tr-alert is-warning" role="note">
                    <i class="fas fa-triangle-exclamation"></i>
                    <ul>
                        <li>มีผลทันที — ย้อนกลับต้องย้ายกลับเองที่หน้านี้</li>
                        <li>ลูกทีมของสมาชิกในผังผู้บริโภคย้ายตามไปทั้งสาย</li>
                        <li>คอม PV ที่เกิดไปแล้วไม่ถูกคำนวณใหม่ · ออเดอร์หลังจากนี้คิดตามผังใหม่</li>
                        <li>ระบบส่ง LINE แจ้งสมาชิกที่ถูกย้าย 1 ข้อความ</li>
                    </ul>
                </div>

                <label class="flex flex-col gap-1.5 min-w-0">
                    <span class="tr-label">หมายเหตุ (ไม่บังคับ)</span>
                    <textarea name="admin_notes" rows="3" maxlength="1000" class="tr-textarea" placeholder="เหตุผลที่ย้าย — เก็บไว้ในบันทึกระบบ สมาชิกไม่เห็น">{{ old('admin_notes') }}</textarea>
                    @error('admin_notes')<span class="tr-error">{{ $message }}</span>@enderror
                </label>

                <ul class="space-y-2 [&>li]:flex [&>li]:gap-2 [&>li]:items-start [&>li>i]:mt-1 [&>li>i]:text-tr-success" x-show="problems.length > 0" aria-live="polite">
                    <template x-for="text in problems" :key="text">
                        <li><i class="fas fa-circle-info text-tr-muted"></i><span x-text="text"></span></li>
                    </template>
                </ul>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy || problems.length > 0">
                        <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-right-left'"></i>
                        <span x-text="busy ? 'กำลังย้ายทีม…' : 'ย้ายทีม'">ย้ายทีม</span>
                    </button>
                    <a href="{{ route('admin.team-transfer.index') }}" class="tr-btn">ยกเลิก</a>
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
