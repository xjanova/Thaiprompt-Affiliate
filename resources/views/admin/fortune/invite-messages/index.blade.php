@extends('layouts.admin-royal')

@section('title', 'ข้อความชวนดูดวง')

@section('content')
{{-- ภาชนะหลักของหน้า + Alpine root (showAdd/editing/openEdit) --}}
<div x-data="inviteMessages()">
<x-royal.page-header title="ข้อความชวนดูดวง" icon="fa-comment-dots" sub="ข้อความสุ่มที่ส่งแทนรูปแบนเนอร์ เมื่อลูกค้าได้รูปไปแล้วในสัปดาห์นี้">
    <button type="button" class="tr-btn tr-btn-primary" @click="showAdd = !showAdd" :aria-expanded="showAdd"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มข้อความใหม่</button>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ข้อความทั้งหมด', 'value' => number_format($totalMessages), 'icon' => 'fa-comment-dots'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($activeCount), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ส่งไปแล้ว', 'value' => number_format($totalSent), 'unit' => 'ครั้ง', 'icon' => 'fa-paper-plane', 'tone' => 'info'],
    ]" />

    <div class="tr-card p-4" x-data="{ open: false }">
        <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-2 text-left font-semibold text-tr-ink">
            <i class="fas fa-circle-info text-tr-gold-strong" aria-hidden="true"></i> ระบบนี้ทำงานยังไง
            <i class="fas ml-auto text-tr-muted" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
        </button>
        <ul x-show="open" x-cloak class="list-disc pl-5 mt-3 text-sm leading-relaxed space-y-1">
            <li>ลูกค้าคอมเมนต์/กดไลก์ครั้งแรกในสัปดาห์ → บอท DM กลับพร้อม<strong>รูปแบนเนอร์</strong> (เหมือนเดิม)</li>
            <li>ครั้งถัดไป<strong>ในสัปดาห์เดียวกัน</strong> → ไม่ส่งรูปซ้ำ แต่<strong>สุ่ม</strong>ข้อความจากคลังนี้ส่งแทน + ปุ่มดูดวง</li>
            <li>พิมพ์ <code class="tr-pill">{name}</code> เพื่อแทนชื่อลูกค้าอัตโนมัติ (เช่น "คุณ{name}")</li>
            <li>"สัปดาห์" รีเซ็ตทุกวันจันทร์ • ข้อความใช้เสียงแม่หมอ (ผู้หญิง)</li>
            {{-- ⏰ (2026-08-08) ช่วงเวลาส่ง — กันข้อความ "ดึกแล้ว...ก่อนนอน" ยิงตอนเที่ยง --}}
            <li>
                <strong>ช่วงเวลาส่ง</strong> — ข้อความที่เขียนผูกเวลา
                (เช่น "อรุณสวัสดิ์" หรือ "ดึกแล้ว...ก่อนนอน") ตั้งช่วงชั่วโมงไว้ได้
                บอทจะสุ่มเฉพาะข้อความที่ตรงเวลานั้น <span class="text-tr-muted">(เว้นว่าง = ส่งได้ทุกเวลา)</span>
            </li>
        </ul>
    </div>

    {{-- ===== ฟอร์มเพิ่มข้อความใหม่ ===== --}}
    <div x-show="showAdd" x-cloak x-transition>
        <x-royal.card title="เพิ่มข้อความใหม่" icon="fa-plus">
            <form action="{{ route('admin.fortune.invite-messages.store') }}" method="POST" class="space-y-3" data-once>
                @csrf
                <textarea name="message" rows="3" maxlength="1000" required aria-label="ข้อความ" class="tr-textarea w-full"
                          placeholder="เช่น ช่วงนี้ดาวกำลังเปลี่ยนผ่านนะคะคุณ{name} ถ้าอยากรู้ว่าควรไปทางไหน ทักมาหาแม่หมอได้เลยค่ะ">{{ old('message') }}</textarea>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" name="category" list="categoryList" value="{{ old('category') }}" placeholder="หมวด (เช่น timing, love)" aria-label="หมวด" class="tr-input w-full md:w-60">
                    {{-- โหมดที่ใช้ข้อความนี้ — กันข้อความชวน "ทักมาในแชท" หลุดไปโหมดพาไปเว็บ --}}
                    <select name="mode" title="โหมดที่ใช้ข้อความนี้" aria-label="โหมดที่ใช้ข้อความนี้" class="tr-select w-full md:w-auto">
                        <option value="all" @selected(old('mode') === 'all')>ใช้ได้ทุกโหมด</option>
                        <option value="classic" @selected(old('mode') === 'classic')>เฉพาะโหมดเดิม (คุยในแชท)</option>
                        <option value="transfer" @selected(old('mode') === 'transfer')>เฉพาะโหมดพาไปเว็บ/LINE</option>
                        <option value="daily" @selected(old('mode') === 'daily')>เฉพาะโหมดดวงรายวัน (ขอวันเกิด)</option>
                        <option value="web" @selected(old('mode') === 'web')>เฉพาะ FB พาเข้าห้องแม่หมอ (ห้ามพูดเรื่องเงิน/ลิงก์)</option>
                    </select>
                    {{-- ช่วงเวลาที่ส่งได้ — เว้นว่าง = ทุกเวลา --}}
                    <div class="flex items-center gap-2 text-sm">
                        <span>ส่งช่วง</span>
                        <input type="number" name="hour_from" min="0" max="23" value="{{ old('hour_from') }}" placeholder="—" aria-label="ชั่วโมงเริ่ม" class="tr-input w-20 text-center">
                        <span>ถึง</span>
                        <input type="number" name="hour_to" min="0" max="23" value="{{ old('hour_to') }}" placeholder="—" aria-label="ชั่วโมงสิ้นสุด" class="tr-input w-20 text-center">
                        <span>น.</span>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        {{-- ส่ง 0 เมื่อไม่ติ๊ก — ไม่งั้น controller ถือว่าเปิดเสมอ --}}
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" checked class="tr-check">
                        เปิดใช้งานทันที
                    </label>
                    <button type="submit" class="tr-btn tr-btn-primary ml-auto"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                </div>
                <p class="tr-hint">
                    <strong>เว้นว่างทั้งคู่ = ส่งได้ทุกเวลา</strong> • ใส่ <code>5</code> ถึง <code>9</code> = ส่งเฉพาะ 05:00–09:59 •
                    ใส่ <code>21</code> ถึง <code>2</code> = 21:00–02:59 (ข้ามคืนได้)
                </p>
            </form>
        </x-royal.card>
    </div>

    {{-- datalist หมวด (autocomplete ในฟอร์มเพิ่ม/แก้ไข) — $categories มาจาก controller (ทุกหมวด) --}}
    <datalist id="categoryList">
        @foreach($categories as $cat)
            <option value="{{ $cat }}"></option>
        @endforeach
    </datalist>

    {{-- ===== รายการข้อความ ===== --}}
    <section class="tr-card">
        @if($categories->count() > 1 || $curCategory !== '')
            {{-- กรองหมวด (server-side — กรองครบทุกหน้า) --}}
            <form method="GET" action="{{ route('admin.fortune.invite-messages.index') }}" class="tr-toolbar">
                <select name="category" class="tr-select" aria-label="หมวด" onchange="this.form.submit()">
                    <option value="">ทุกหมวด</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat }}" @selected($curCategory === $cat)>{{ $cat }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="tr-btn">กรอง</button></noscript>
            </form>
        @endif

        @if($messages->isEmpty())
            <x-royal.empty title="ยังไม่มีข้อความ" text="รัน php artisan db:seed --class=FortuneInviteMessageSeeder เพื่อใส่ 100 ข้อความเริ่มต้น หรือกดเพิ่มเอง" icon="fa-comment-dots">
                <button type="button" class="tr-btn tr-btn-primary" @click="showAdd = true"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มข้อความใหม่</button>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>#</th><th>ข้อความ</th><th>หมวด / โหมด / เวลา</th><th class="num">ส่งแล้ว (ครั้ง)</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($messages as $msg)
                            {{-- payload ปุ่มแก้ไข ส่งเป็นก้อนเดียวเข้า openEdit() --}}
                            @php
                                $editPayload = [
                                    'id' => $msg->id,
                                    'message' => $msg->message,
                                    'category' => $msg->category,
                                    'mode' => $msg->mode ?? 'all',
                                    'hour_from' => $msg->hour_from,
                                    'hour_to' => $msg->hour_to,
                                    'is_active' => (bool) $msg->is_active,
                                ];
                                $windowLabel = $msg->timeWindowLabel();
                                $modeLabel = [
                                    'transfer' => 'โหมดพาไปเว็บ/LINE', 'classic' => 'โหมดเดิม',
                                    'daily' => 'โหมดดวงรายวัน', 'web' => 'FB พาเข้าห้องแม่หมอ',
                                ][$msg->mode ?? 'all'] ?? null;
                            @endphp
                            <tr>
                                <td data-label="#">{{ $messages->firstItem() + $loop->index }}</td>
                                <td data-label="ข้อความ">
                                    <div class="whitespace-pre-wrap break-words max-w-2xl {{ $msg->is_active ? '' : 'text-tr-muted line-through' }}">{{ $msg->message }}</div>
                                </td>
                                <td data-label="หมวด / โหมด / เวลา">
                                    <div class="flex flex-wrap gap-1">
                                        <span class="tr-pill">{{ $msg->category }}</span>
                                        @if($modeLabel)<span class="tr-pill">{{ $modeLabel }}</span>@endif
                                        {{-- ไม่มีป้ายเวลา = ส่งได้ทุกเวลา --}}
                                        @if($windowLabel)<span class="tr-pill" title="บอทจะสุ่มข้อความนี้เฉพาะช่วงเวลานี้"><i class="fas fa-clock" aria-hidden="true"></i> {{ $windowLabel }}</span>@endif
                                    </div>
                                </td>
                                <td data-label="ส่งแล้ว (ครั้ง)" class="num">{{ number_format($msg->send_count) }}</td>
                                <td data-label="สถานะ">
                                    <x-royal.status :tone="$msg->is_active ? 'success' : 'neutral'" :icon="$msg->is_active ? 'fa-circle-check' : 'fa-circle-pause'" :label="$msg->is_active ? 'เปิดอยู่' : 'ปิดอยู่'" />
                                </td>
                                <td data-label="จัดการ" class="act">
                                    <div class="flex justify-end gap-1">
                                        <button type="button" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข" @click="openEdit(@js($editPayload))"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                        <form action="{{ route('admin.fortune.invite-messages.toggle', $msg) }}" method="POST" class="inline" data-once>
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="{{ $msg->is_active ? 'ปิด' : 'เปิด' }}" aria-label="{{ $msg->is_active ? 'ปิด' : 'เปิด' }}">
                                                <i class="fas {{ $msg->is_active ? 'fa-pause' : 'fa-play' }}" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                        <form action="{{ route('admin.fortune.invite-messages.destroy', $msg) }}" method="POST" class="inline"
                                              data-confirm="ลบข้อความนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if(! $messages->isEmpty())
        {{ $messages->withQueryString()->links('components.royal.pagination') }}
    @endif

    {{-- ===== เปิด/ปิดระบบสุ่มข้อความ ===== --}}
    <x-royal.card title="การส่งข้อความ" icon="fa-toggle-on">
        <form action="{{ route('admin.fortune.invite-messages.settings') }}" method="POST" class="space-y-4" data-once>
            @csrf
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="enable_invite_rotation" value="1" class="tr-check mt-1" @checked($settings->enable_invite_rotation ?? true)>
                <span>
                    <span class="block font-semibold text-tr-ink">เปิดใช้งานระบบสุ่มข้อความแทนรูป</span>
                    <span class="tr-hint block">ปิด = ส่งรูปแบนเนอร์ทุกครั้งตามเดิม (ไม่สลับเป็นข้อความ)</span>
                </span>
            </label>

            {{-- แนบกล่องดวงรายวันนำหน้า DM --}}
            <div class="pt-4 border-t border-tr-border">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="dm_daily_horoscope_enabled" value="1" class="tr-check mt-1" @checked($settings->dm_daily_horoscope_enabled ?? false)>
                <span>
                    <span class="block font-semibold text-tr-ink">ส่งดวงรายวันไปกับ DM ด้วย</span>
                    <span class="tr-hint block">
                        เปิด = DM กลับหาลูกค้าจะมี<strong>กล่องดวงรายวัน</strong>นำหน้า
                        แล้วค่อยต่อด้วยข้อความ DM ปกติอีกหนึ่งกล่อง<br>
                        • ใช้บทความที่ AI สร้างทุกวัน <strong>06:00</strong> —
                        ส่งเฉพาะบทความ<strong>ของวันเดียวกัน</strong>เท่านั้น<br>
                        • ลูกค้าที่ระบบ<strong>ไม่มีวันเกิด</strong> → ส่งครบทั้ง 7 วันเกิด ให้เลือกอ่านเอง<br>
                        • ส่ง<strong>ครั้งแรกของวัน</strong>ครั้งเดียวต่อลูกค้า<br>
                        • วันไหนยังไม่มีบทความ → เหลือแค่ข้อความ DM ปกติ (ไม่มีกล่องดวง)
</span>
                </span>
            </label>
            </div>

            {{-- ติ๊กช่องข้างบนแล้วไม่มีอะไรเกิดขึ้นถ้าสวิตช์ใหญ่ปิด — บอกตรงนี้ว่าตัวคุมจริงอยู่ที่ไหน --}}
            @unless($settings->daily_free_horoscope_enabled ?? true)
                <div class="rounded-tr border border-tr-border p-3 text-sm">
                    <i class="fas fa-ban text-tr-danger" aria-hidden="true"></i> <strong>ระบบชวนรับดวงรายวันฟรีถูกปิดอยู่</strong> —
                    ติ๊กช่องด้านบนไว้ก็จะยังไม่ส่งกล่องดวงรายวัน<br>
                    เปิดคืนได้ที่ <strong>ตั้งค่าดูดวง → โหมดบอท → ระบบชวนรับดวงรายวันฟรี</strong>
                </div>
            @endunless

            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
        </form>
    </x-royal.card>

    {{-- ===== กรองกลุ่มเป้าหมาย DM กลับ (สัญชาติ + อายุ) ===== --}}
    <section class="tr-card" x-data="{
            sendForeigners: {{ ($settings->dm_send_to_foreigners ?? true) ? 'true' : 'false' }},
            ageEnabled: {{ ($settings->dm_filter_age_enabled ?? false) ? 'true' : 'false' }}
         }">
        <div class="tr-card-h"><i class="fas fa-earth-asia" aria-hidden="true"></i><h2>กรองกลุ่มเป้าหมาย (DM กลับ)</h2></div>
        <div class="tr-card-body space-y-4">
        <p class="tr-hint">
            เลือกได้ว่าจะ DM กลับหาคนที่คอมเมนต์/กดไลก์ ตามสัญชาติหรืออายุ —
            ใช้เฉพาะ DM อัตโนมัติ (ไม่กระทบคนที่ทักมาเอง/จ่ายเงิน)
        </p>

        {{-- ข้อจำกัดของ Facebook --}}
        <div class="rounded-tr border border-tr-border p-3 text-sm">
            <span class="font-semibold text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Facebook ไม่บอกสัญชาติ/อายุของคนคอมเมนต์โดยตรง</span> — ระบบจึง<strong>เดา</strong>ให้:
            <ul class="list-disc pl-5 mt-1">
                <li><strong>สัญชาติ</strong> → ดูจากตัวอักษรในชื่อ + ข้อความ (ไทย/ลาว/จีน/อังกฤษ ฯลฯ)</li>
                <li><strong>อายุ</strong> → รู้เฉพาะลูกค้าที่<strong>เคยกรอกวันเกิดตอนดูดวง</strong>มาก่อนเท่านั้น</li>
            </ul>
        </div>

        <form action="{{ route('admin.fortune.invite-messages.audience-filters') }}" method="POST" class="space-y-4" data-once>
            @csrf

            {{-- สัญชาติ --}}
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="dm_send_to_foreigners" value="1" x-model="sendForeigners" class="tr-check mt-1">
                <div>
                    <div class="font-semibold text-tr-ink">ส่ง DM ให้คนต่างชาติด้วย</div>
                    <div class="tr-hint">
                        ติ๊ก = ส่งทุกคน (ค่าเริ่มต้น) • ไม่ติ๊ก = ไม่ส่งให้คนที่ตรวจว่าเป็นต่างชาติ
                    </div>
                </div>
            </label>

            {{-- วิธีตรวจสัญชาติ (โชว์เมื่อเลือกไม่ส่งต่างชาติ) --}}
            <div x-show="!sendForeigners" x-cloak class="ml-8 max-w-md">
                <label class="tr-label">วิธีตรวจว่าใคร "ต่างชาติ"</label>
                <select name="dm_foreigner_detect_basis" class="tr-select w-full">
                        <option value="script" @selected(($settings->dm_foreigner_detect_basis ?? 'script') === 'script')>
                            ดูจากชื่อเป็นภาษาต่างชาติ (ลาว/พม่า/เขมร/จีน/เกาหลี/อาหรับ ฯลฯ) ยกเว้นอังกฤษ — แนะนำ
                        </option>
                        <option value="no_thai" @selected(($settings->dm_foreigner_detect_basis ?? 'script') === 'no_thai')>
                            ไม่มีอักษรไทยเลย = ต่างชาติ (รวมชื่ออังกฤษ) — เข้มสุด
                        </option>
                        <option value="lao_only" @selected(($settings->dm_foreigner_detect_basis ?? 'script') === 'lao_only')>
                            เฉพาะคนลาว
                        </option>
                    </select>
                <p class="tr-hint mt-1">
                    "แนะนำ" ปลอดภัยสุด — ไม่บล็อกคนไทยที่ตั้งชื่อ FB เป็นภาษาอังกฤษ
                </p>
            </div>

            <div class="border-t border-tr-border"></div>

            {{-- อายุ --}}
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" name="dm_filter_age_enabled" value="1" x-model="ageEnabled" class="tr-check mt-1">
                <div>
                    <div class="font-semibold text-tr-ink">กรองตามอายุ</div>
                    <div class="tr-hint">
                        ส่งเฉพาะช่วงอายุที่กำหนด (มีผลเฉพาะคนที่เรารู้อายุ)
                    </div>
                </div>
            </label>

            <div x-show="ageEnabled" x-cloak class="ml-8 space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span>อายุ</span>
                    <input type="number" name="dm_age_min" min="0" max="120" value="{{ $settings->dm_age_min }}" placeholder="ต่ำสุด" aria-label="อายุต่ำสุด" class="tr-input w-24">
                    <span>ถึง</span>
                    <input type="number" name="dm_age_max" min="0" max="120" value="{{ $settings->dm_age_max }}" placeholder="สูงสุด" aria-label="อายุสูงสุด" class="tr-input w-24">
                    <span>ปี</span>
                </div>
                <div>
                    <label class="tr-label">ถ้า "ไม่รู้อายุ" ของคนนั้น</label>
                    <select name="dm_age_unknown_action" class="tr-select w-full">
                            <option value="send" @selected(($settings->dm_age_unknown_action ?? 'send') === 'send')>
                                ส่งตามปกติ (แนะนำ — คนส่วนใหญ่ไม่รู้อายุ)
                            </option>
                            <option value="skip" @selected(($settings->dm_age_unknown_action ?? 'send') === 'skip')>
                                ไม่ส่ง (บอทจะแทบไม่ DM ใครเลย)
                            </option>
                        </select>
                </div>
            </div>

            <button type="submit" class="tr-btn tr-btn-primary">
                <i class="fas fa-floppy-disk"></i> บันทึกตัวกรอง
            </button>
        </form>
        </div>
    </section>

    {{-- ===== เปิด/ปิดหมวดข้อความ ===== --}}
    @if($categoryStats->count() > 0)
    <section class="tr-card p-4" x-data="{ open: {{ count($disabledCategories) > 0 ? 'true' : 'false' }} }">
        <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-3 text-left">
            <span class="flex-1">
                <span class="block font-semibold text-tr-ink"><i class="fas fa-folder-tree text-tr-gold-strong" aria-hidden="true"></i> เปิด/ปิดหมวดข้อความ</span>
                <span class="tr-hint block">
                    ปิดหมวดไหน = บอทจะไม่สุ่มข้อความจากหมวดนั้นไปส่ง
                    @if(count($disabledCategories) > 0)
                        <b class="text-tr-warning">• ปิดอยู่ {{ count($disabledCategories) }} หมวด</b>
                    @endif
                </span>
            </span>
            <i class="fas text-tr-muted" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
        </button>

        <div x-show="open" x-cloak x-transition class="mt-4">
            <form action="{{ route('admin.fortune.invite-messages.categories') }}" method="POST" class="space-y-3" data-once>
                @csrf
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="tr-btn tr-btn-sm" @click="$root.querySelectorAll('.cat-cb').forEach(c => c.checked = true)"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดทั้งหมด</button>
                    <button type="button" class="tr-btn tr-btn-sm" @click="$root.querySelectorAll('.cat-cb').forEach(c => c.checked = false)"><i class="fas fa-circle-pause" aria-hidden="true"></i> ปิดทั้งหมด</button>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach($categoryStats as $cat)
                        <label class="flex items-center gap-2 rounded-tr border border-tr-border p-2 cursor-pointer">
                            <input type="checkbox" class="tr-check cat-cb" name="enabled_categories[]" value="{{ $cat['category'] }}" @checked($cat['enabled'])>
                            <span class="flex-1 truncate text-sm" title="{{ $cat['category'] }}">{{ $cat['category'] }}</span>
                            <span class="text-xs {{ $cat['enabled'] ? 'text-tr-muted' : 'text-tr-warning font-semibold' }}">{{ $cat['active'] }}/{{ $cat['total'] }}{{ $cat['enabled'] ? '' : ' ปิด' }}</span>
                        </label>
                    @endforeach
                </div>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกหมวด</button>
            </form>
        </div>
    </section>
    @endif
</div>

    {{-- ===== หน้าต่างแก้ไขข้อความ ===== --}}
    <div x-show="editing.show" x-cloak class="tr-modal" @click.self="editing.show = false" @keydown.escape.window="editing.show = false" role="dialog" aria-modal="true">
        <div class="tr-modal-box">
            <div class="tr-modal-h"><i class="fas fa-pen" aria-hidden="true"></i><h2>แก้ไขข้อความ</h2></div>
            <form :action="updateUrl" method="POST" data-once>
                @csrf
                @method('PUT')
                <div class="tr-modal-b space-y-3">
                <textarea name="message" rows="4" maxlength="1000" required x-model="editing.message" class="tr-textarea w-full"></textarea>
                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" name="category" list="categoryList" x-model="editing.category" placeholder="หมวด" class="tr-input w-full">
                    {{-- 🔀 (2026-07-28) โหมดที่ใช้ข้อความนี้ --}}
                    <select name="mode" x-model="editing.mode" class="tr-select w-full">
                            <option value="all">ใช้ได้ทุกโหมด</option>
                            <option value="classic">เฉพาะโหมดเดิม</option>
                            <option value="transfer">เฉพาะโหมดพาไปเว็บ/LINE</option>
                            <option value="daily">เฉพาะโหมดดวงรายวัน</option>
                            <option value="web">เฉพาะ FB พาเข้าห้องแม่หมอ</option>
                        </select>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" x-model="editing.is_active" class="tr-check">
                        เปิดใช้งาน
                    </label>
                </div>

                {{-- ⏰ (2026-08-08) ช่วงเวลาที่ส่งได้ — เว้นว่าง = ทุกเวลา --}}
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span>ส่งช่วง</span>
                    <input type="number" name="hour_from" min="0" max="23" placeholder="—" x-model="editing.hour_from" aria-label="ชั่วโมงเริ่ม" class="tr-input w-20 text-center">
                    <span>ถึง</span>
                    <input type="number" name="hour_to" min="0" max="23" placeholder="—" x-model="editing.hour_to" aria-label="ชั่วโมงสิ้นสุด" class="tr-input w-20 text-center">
                    <span>น.</span>
                    <button type="button" class="tr-btn tr-btn-sm ml-auto"
                            @click="editing.hour_from = ''; editing.hour_to = ''">
                        ล้าง (ทุกเวลา)
                    </button>
                </div>
                <p class="tr-hint"
                   x-text="windowHint()"></p>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="editing.show = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Alpine component สำหรับหน้าคลังข้อความเชิญชวน (logic เดิมทั้งหมด — ย้ายมาไว้ scripts stack ท้าย body)
    function inviteMessages() {
        return {
            showAdd: false,
            // base URL ที่มี __ID__ ไว้แทนด้วย id จริงตอนเปิด modal
            updateUrlBase: "{{ route('admin.fortune.invite-messages.update', '__ID__') }}",
            updateUrl: '',
            editing: { show: false, id: null, message: '', category: '', mode: 'all', hour_from: '', hour_to: '', is_active: true },

            // รับเป็นก้อนเดียว — เพิ่มฟิลด์ใหม่แล้วไม่ต้องแก้ลำดับอาร์กิวเมนต์
            openEdit(data) {
                this.editing = {
                    show: true,
                    id: data.id,
                    message: data.message || '',
                    category: data.category || '',
                    mode: data.mode || 'all',
                    // ⏰ null (= ทุกเวลา) ต้องกลายเป็นช่องว่าง ไม่ใช่คำว่า "null"
                    hour_from: data.hour_from ?? '',
                    hour_to: data.hour_to ?? '',
                    is_active: data.is_active,
                };
                this.updateUrl = this.updateUrlBase.replace('__ID__', data.id);
            },

            // ⏰ อธิบายช่วงเวลาที่กรอกอยู่ให้เป็นภาษาคน (กันแอดมินตีความ 21-2 ผิด)
            windowHint() {
                const from = this.editing.hour_from;
                const to = this.editing.hour_to;
                const blank = (v) => v === '' || v === null || v === undefined;

                if (blank(from) && blank(to)) {
                    return 'ส่งได้ทุกเวลา (ไม่จำกัดช่วงเวลา)';
                }
                if (blank(from) || blank(to)) {
                    return 'กรอกไม่ครบทั้งสองช่อง — ระบบจะถือว่า "ส่งได้ทุกเวลา"';
                }

                const f = Number(from), t = Number(to);
                const pad = (n) => String(n).padStart(2, '0');
                const range = `${pad(f)}:00–${pad(t)}:59`;

                return f > t
                    ? `ส่งเฉพาะ ${range} (ข้ามคืน)`
                    : `ส่งเฉพาะ ${range}`;
            },
        };
    }
</script>
@endpush
