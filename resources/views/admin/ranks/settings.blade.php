{{--
    เงื่อนไข · รางวัล · สิทธิพิเศษ ของยศหนึ่งยศ — ธีม V4 (2026-12-18 ยกจาก v3)
    ข้อมูล: RankController::settings ส่ง $rank (โหลด requirements, bonuses) · $requirementTypes · $bonusTypes · $availablePrivileges
    ฟอร์ม (ชื่อช่อง/route/method เหมือนเดิม):
      เงื่อนไข  POST admin.ranks.requirements.store · PUT .requirements.update · DELETE .requirements.destroy
      รางวัล    POST admin.ranks.bonuses.store      · PUT .bonuses.update      · DELETE .bonuses.destroy
      สิทธิพิเศษ POST admin.ranks.update-privileges (privileges[])
    🐛 แก้ (2026-12-18):
      - ติ๊ก "บังคับ / เปิดใช้งาน / ให้อัตโนมัติ" ออกแล้วบันทึกไม่ได้ (checkbox ที่ไม่ติ๊กไม่ถูกส่ง ค่าเดิมค้าง/ค่าเริ่มต้น DB = true)
        → มี hidden 0 นำหน้าทุกช่อง
      - ส่งไม่ผ่าน validation แล้วไม่เห็นข้อผิดพลาด และฟอร์มเพิ่มปิดไปพร้อมค่าที่กรอกหาย
        → ทุกฟอร์มมี _form บอกว่าเป็นฟอร์มไหน (controller ไม่อ่าน — validate() คืนเฉพาะช่องที่ตรวจ) เปิดฟอร์มนั้นค้างไว้พร้อม old() + รายการข้อผิดพลาด
      - เพิ่ม/แก้ในแท็บรางวัลแล้วกลับมาที่แท็บเงื่อนไข → จำแท็บล่าสุดไว้ใน sessionStorage
      - ฟอร์มแก้ไขเดิมไม่มีช่องคำอธิบาย (ไทย) และตัวดำเนินการมีแค่ 3 แบบ (ค่า ≤ / < ที่บันทึกไว้จะถูกเปลี่ยนเป็น ≥ เงียบ ๆ ตอนแก้)
    คำศัพท์: "ยศ" = Rank (ไม่ใช่ "ระดับสมาชิก")
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'เงื่อนไขยศ · '.($rank->name_th ?: $rank->name))

@php
    $rankName = $rank->name_th ?: $rank->name;
    $fmt = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';

    // ฟอร์มที่ส่งไม่ผ่านล่าสุด (hidden _form) → เปิดฟอร์มนั้นค้างไว้พร้อมค่าเดิม
    $formKey = (string) old('_form', '');
    $errTab = match (true) {
        str_starts_with($formKey, 'req') => 'requirements',
        str_starts_with($formKey, 'bonus') => 'bonuses',
        $formKey === 'privileges' => 'privileges',
        default => '',
    };

    // ครบ 5 แบบตามที่ controller รับ — ค่า ≤ / < ที่บันทึกไว้จะไม่ถูกเปลี่ยนตอนแก้
    $operators = ['>=' => '≥ มากกว่าหรือเท่ากับ', '>' => '> มากกว่า', '=' => '= เท่ากับ', '<=' => '≤ น้อยกว่าหรือเท่ากับ', '<' => '< น้อยกว่า'];
    $opSymbol = ['>=' => '≥', '>' => '>', '=' => '=', '<=' => '≤', '<' => '<'];
    $firstReqType = array_key_first($requirementTypes);
    $firstBonusType = array_key_first($bonusTypes);

    // รายการแรก (null) = ฟอร์มเพิ่มใหม่ · ที่เหลือ = รายการเดิม (ช่องกรอกชุดเดียวกัน)
    $reqItems = collect([null])->concat($rank->requirements);
    $bonusItems = collect([null])->concat($rank->bonuses);

    $selectedPrivileges = $formKey === 'privileges' ? (array) old('privileges', []) : (array) ($rank->privileges ?? []);
    $usersCount = $rank->users()->count();
@endphp

@section('content')
<div class="min-w-0 space-y-4 md:space-y-5" x-data="mldRankSettings(@js([
        'rankId' => $rank->id,
        'errTab' => $errTab,
        'addReq' => $formKey === 'req-new',
        'addBonus' => $formKey === 'bonus-new',
    ]))">

    <x-royal.page-header :title="trim('ยศ '.$rankName.' '.$rank->badge_icon)" icon="fa-list-check" class="!mb-0" :sub="'เงื่อนไขการเลื่อนยศ โบนัส/รางวัล และสิทธิพิเศษของยศลำดับ '.$rank->level.' — อัตราคอมและเงื่อนไขขั้นต่ำหลักแก้ที่หน้าแก้ไขยศ'" :back="route('admin.ranks.index')">
        <a href="{{ route('admin.ranks.edit', $rank) }}" class="tr-btn"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไขข้อมูลยศ</a>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-alert is-danger" role="alert"><i class="fas fa-circle-exclamation"></i><div>บันทึกไม่สำเร็จ — ดูรายละเอียดในฟอร์มที่เปิดค้างไว้ด้านล่าง ค่าที่กรอกยังอยู่</div></div>
    @endif

    <x-royal.stats :items="collect([
        ['เงื่อนไข', $rank->requirements->count(), 'fa-list-check', '[--tc:var(--tr-success-fill)]'],
        ['โบนัส / รางวัล', $rank->bonuses->count(), 'fa-gift', '[--tc:var(--tr-violet-fill)]'],
        ['สิทธิพิเศษ', count((array) ($rank->privileges ?? [])), 'fa-star', '[--tc:var(--tr-warning)]'],
        ['สมาชิกที่ถือยศนี้', $usersCount, 'fa-users', '[--tc:var(--tr-info-fill)]'],
    ])->map(fn ($r) => ['label' => $r[0], 'value' => number_format($r[1]), 'icon' => $r[2]])->all()" />

    <div class="tr-card tr-card-body">
        <nav class="tr-tabs" role="tablist" aria-label="ส่วนตั้งค่ายศ">
            @foreach([
                'requirements' => ['เงื่อนไข', 'fa-list-check', $rank->requirements->count()],
                'bonuses' => ['โบนัส / รางวัล', 'fa-gift', $rank->bonuses->count()],
                'privileges' => ['สิทธิพิเศษ', 'fa-star', count($selectedPrivileges)],
            ] as $tabKey => [$tabLabel, $tabIcon, $tabCount])
                <a href="#rs-{{ $tabKey }}" role="tab" class="tr-tab" :aria-current="tab === @js($tabKey) ? 'page' : false" :aria-selected="(tab === @js($tabKey)).toString()" @click.prevent="setTab(@js($tabKey))">
                    <i class="fas {{ $tabIcon }}"></i> {{ $tabLabel }} <span class="tr-pill">{{ number_format($tabCount) }}</span>
                </a>
            @endforeach
        </nav>

        {{-- ================= เงื่อนไข ================= --}}
        <section class="mt-3" role="tabpanel" aria-label="เงื่อนไข" x-show="tab === 'requirements'">
            <div class="flex flex-wrap gap-2">
                <button type="button" class="tr-btn tr-btn-primary" @click="addReq = !addReq" :aria-expanded="addReq.toString()">
                    <i class="fas" :class="addReq ? 'fa-xmark' : 'fa-plus'"></i> <span x-text="addReq ? 'ปิดฟอร์มเพิ่ม' : 'เพิ่มเงื่อนไข'">เพิ่มเงื่อนไข</span>
                </button>
            </div>

            <div class="flex flex-col gap-2.5 mt-3">
                @foreach($reqItems as $req)
                    @php
                        $isNew = $req === null;
                        $key = $isNew ? 'req-new' : 'req-'.$req->id;
                        $useOld = $formKey === $key;
                        // ค่าในช่อง: ส่งไม่ผ่าน → old() · รายการเดิม → ค่าจากฐานข้อมูล · ฟอร์มใหม่ → ค่าเริ่มต้น
                        $val = fn (string $field, $default = null) => $useOld ? old($field, $default) : ($isNew ? $default : ($req->{$field} ?? $default));
                        $type = $isNew ? null : ($requirementTypes[$req->requirement_type] ?? null);
                        $curType = (string) $val('requirement_type', $firstReqType);
                        $curOp = (string) $val('operator', '>=');
                    @endphp
                    <div class="flex flex-wrap items-start gap-3 p-3 rounded-lg border border-tr-border [&>form]:basis-full" @if($isNew) x-show="addReq" x-cloak @else x-data="{ editing: {{ $useOld ? 'true' : 'false' }} }" @endif>
                        @if($isNew)
                            <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true">➕</div>
                            <div class="flex-1 min-w-[180px] [&>b]:block [&>small]:block [&>small]:text-xs [&>small]:text-tr-muted"><b>เพิ่มเงื่อนไขใหม่</b><small>สมาชิกต้องผ่านเงื่อนไขที่ติ๊ก "บังคับ" ทุกข้อจึงเลื่อนเป็นยศนี้</small></div>
                        @else
                            <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true">{{ $type['icon'] ?? '📌' }}</div>
                            <div class="flex-1 min-w-[180px] [&>b]:block [&>small]:block [&>small]:text-xs [&>small]:text-tr-muted">
                                <b>
                                    {{ $req->thai_label }}
                                    @if($req->is_required)<span class="tr-pill is-warning">บังคับ</span>@endif
                                </b>
                                <small>{{ $type['name'] ?? $req->requirement_type }} {{ $opSymbol[$req->operator] ?? $req->operator }} {{ $fmt($req->target_value) }} {{ $req->unit }}</small>
                                @if($req->description_th)<small>{{ $req->description_th }}</small>@endif
                            </div>
                            <div class="flex-none flex flex-wrap items-center gap-1.5">
                                <span class="tr-pill {{ $req->is_active ? 'is-success' : '' }}">{{ $req->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}</span>
                                <button type="button" class="tr-btn tr-btn-sm" @click="editing = !editing" :aria-expanded="editing.toString()"><i class="fas fa-pen"></i> <span x-text="editing ? 'ปิด' : 'แก้ไข'">แก้ไข</span></button>
                                <form method="POST" action="{{ route('admin.ranks.requirements.destroy', $req) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      data-confirm="{{ 'ลบเงื่อนไข '.($req->name_th ?: $req->name).' ?' }}" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
                                </form>
                            </div>
                        @endif

                        <form method="POST" action="{{ $isNew ? route('admin.ranks.requirements.store', $rank) : route('admin.ranks.requirements.update', $req) }}"
                              @unless($isNew) x-show="editing" x-cloak @endunless
                              x-data="{ busy: false }" @pageshow.window="busy = false"
                              @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                            @csrf
                            @unless($isNew) @method('PUT') @endunless
                            <input type="hidden" name="_form" value="{{ $key }}">

                            @if($useOld && $errors->any())
                                <div class="tr-alert is-danger" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                            @endif

                            <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3">
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ประเภทเงื่อนไข *</span>
                                    <select name="requirement_type" class="tr-select" required>
                                        @foreach($requirementTypes as $typeKey => $t)
                                            <option value="{{ $typeKey }}" @selected($curType === $typeKey)>{{ $t['icon'] }} {{ $t['name'] }}</option>
                                        @endforeach
                                        @unless(array_key_exists($curType, $requirementTypes))
                                            <option value="{{ $curType }}" selected>{{ $curType }} (ประเภทเดิม)</option>
                                        @endunless
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ตัวเทียบ *</span>
                                    <select name="operator" class="tr-select" required>
                                        @foreach($operators as $op => $opLabel)
                                            <option value="{{ $op }}" @selected($curOp === $op)>{{ $opLabel }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ค่าเป้าหมาย *</span>
                                    <input type="number" name="target_value" value="{{ $val('target_value') }}" class="tr-input" min="0" step="0.01" inputmode="decimal" required>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">หน่วย</span>
                                    <input type="text" name="unit" value="{{ $val('unit') }}" class="tr-input" maxlength="50" placeholder="เช่น คะแนน, คน, บาท">
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ชื่อเงื่อนไข (อังกฤษ) *</span>
                                    <input type="text" name="name" value="{{ $val('name') }}" class="tr-input" maxlength="255" required>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ชื่อเงื่อนไข (ไทย)</span>
                                    <input type="text" name="name_th" value="{{ $val('name_th') }}" class="tr-input" maxlength="255">
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">น้ำหนัก (ลำดับความสำคัญ) *</span>
                                    <input type="number" name="weight" value="{{ $val('weight', 0) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                                </label>
                                <div class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ตัวเลือก</span>
                                    <input type="hidden" name="is_required" value="0">
                                    <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="is_required" value="1" @checked((bool) $val('is_required', true))><span>เป็นเงื่อนไขบังคับ</span></label>
                                    @unless($isNew)
                                        <input type="hidden" name="is_active" value="0">
                                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))><span>เปิดใช้งาน</span></label>
                                    @endunless
                                </div>
                                <label class="flex flex-col gap-1.5 min-w-0 col-span-full">
                                    <span class="tr-label">คำอธิบาย (ไทย)</span>
                                    <textarea name="description_th" rows="2" class="tr-textarea">{{ $val('description_th') }}</textarea>
                                </label>
                            </div>

                            <div class="flex flex-wrap gap-2 justify-end mt-3">
                                <button type="button" class="tr-btn" @click="{{ $isNew ? 'addReq = false' : 'editing = false' }}">ยกเลิก</button>
                                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ $isNew ? 'เพิ่มเงื่อนไข' : 'บันทึก' }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach

                @if($rank->requirements->isEmpty())
                    <p class="text-center text-tr-muted py-4 px-2">ยศนี้ยังไม่มีเงื่อนไข — กด “เพิ่มเงื่อนไข” เพื่อเริ่ม</p>
                @endif
            </div>
        </section>

        {{-- ================= โบนัส / รางวัล ================= --}}
        <section class="mt-3" role="tabpanel" aria-label="โบนัส / รางวัล" x-show="tab === 'bonuses'" x-cloak>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="tr-btn tr-btn-primary" @click="addBonus = !addBonus" :aria-expanded="addBonus.toString()">
                    <i class="fas" :class="addBonus ? 'fa-xmark' : 'fa-plus'"></i> <span x-text="addBonus ? 'ปิดฟอร์มเพิ่ม' : 'เพิ่มโบนัส / รางวัล'">เพิ่มโบนัส / รางวัล</span>
                </button>
            </div>

            <div class="flex flex-col gap-2.5 mt-3">
                @foreach($bonusItems as $bonus)
                    @php
                        $isNew = $bonus === null;
                        $key = $isNew ? 'bonus-new' : 'bonus-'.$bonus->id;
                        $useOld = $formKey === $key;
                        $val = fn (string $field, $default = null) => $useOld ? old($field, $default) : ($isNew ? $default : ($bonus->{$field} ?? $default));
                        $type = $isNew ? null : ($bonusTypes[$bonus->bonus_type] ?? null);
                        $curType = (string) $val('bonus_type', $firstBonusType);
                    @endphp
                    <div class="flex flex-wrap items-start gap-3 p-3 rounded-lg border border-tr-border [&>form]:basis-full" @if($isNew) x-show="addBonus" x-cloak @else x-data="{ editing: {{ $useOld ? 'true' : 'false' }} }" @endif>
                        @if($isNew)
                            <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true">➕</div>
                            <div class="flex-1 min-w-[180px] [&>b]:block [&>small]:block [&>small]:text-xs [&>small]:text-tr-muted"><b>เพิ่มโบนัส / รางวัลใหม่</b><small>ใส่จำนวนเงิน หรือเปอร์เซ็นต์ อย่างใดอย่างหนึ่งหรือทั้งคู่ตามประเภท</small></div>
                        @else
                            <div class="flex-none w-11 h-11 rounded-lg grid place-items-center text-xl bg-tr-sunken" aria-hidden="true">{{ $type['icon'] ?? '🎁' }}</div>
                            <div class="flex-1 min-w-[180px] [&>b]:block [&>small]:block [&>small]:text-xs [&>small]:text-tr-muted">
                                <b>{{ $bonus->name_th ?: $bonus->name }}</b>
                                <small>
                                    {{ $type['name'] ?? $bonus->bonus_type }}
                                    @if((float) $bonus->amount > 0) · ฿{{ number_format((float) $bonus->amount, 2) }}@endif
                                    @if((float) $bonus->percentage > 0) · {{ $fmt($bonus->percentage) }}%@endif
                                </small>
                                @if($bonus->description_th)<small>{{ $bonus->description_th }}</small>@endif
                            </div>
                            <div class="flex-none flex flex-wrap items-center gap-1.5">
                                <span class="tr-pill {{ $bonus->is_active ? 'is-success' : '' }}">{{ $bonus->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}</span>
                                @if($bonus->auto_apply)<span class="tr-pill is-success">สร้างคำขอเมื่อเลื่อนยศ</span>@endif
                                <button type="button" class="tr-btn tr-btn-sm" @click="editing = !editing" :aria-expanded="editing.toString()"><i class="fas fa-pen"></i> <span x-text="editing ? 'ปิด' : 'แก้ไข'">แก้ไข</span></button>
                                <form method="POST" action="{{ route('admin.ranks.bonuses.destroy', $bonus) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      data-confirm="{{ 'ลบโบนัส/รางวัล '.($bonus->name_th ?: $bonus->name).' ?' }}" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
                                </form>
                            </div>
                        @endif

                        <form method="POST" action="{{ $isNew ? route('admin.ranks.bonuses.store', $rank) : route('admin.ranks.bonuses.update', $bonus) }}"
                              @unless($isNew) x-show="editing" x-cloak @endunless
                              x-data="{ busy: false }" @pageshow.window="busy = false"
                              @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                            @csrf
                            @unless($isNew) @method('PUT') @endunless
                            <input type="hidden" name="_form" value="{{ $key }}">

                            @if($useOld && $errors->any())
                                <div class="tr-alert is-danger" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                            @endif

                            <div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))] mt-3">
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ประเภท *</span>
                                    <select name="bonus_type" class="tr-select" required>
                                        @foreach($bonusTypes as $typeKey => $t)
                                            <option value="{{ $typeKey }}" @selected($curType === $typeKey)>{{ $t['icon'] }} {{ $t['name'] }} — {{ $t['description'] }}</option>
                                        @endforeach
                                        @unless(array_key_exists($curType, $bonusTypes))
                                            <option value="{{ $curType }}" selected>{{ $curType }} (ประเภทเดิม)</option>
                                        @endunless
                                    </select>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">จำนวนเงิน (บาท)</span>
                                    <input type="number" name="amount" value="{{ $val('amount') }}" class="tr-input" min="0" step="0.01" inputmode="decimal">
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">เปอร์เซ็นต์ (%)</span>
                                    <input type="number" name="percentage" value="{{ $val('percentage') }}" class="tr-input" min="0" max="100" step="0.01" inputmode="decimal">
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ชื่อ (อังกฤษ) *</span>
                                    <input type="text" name="name" value="{{ $val('name') }}" class="tr-input" maxlength="255" required>
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ชื่อ (ไทย)</span>
                                    <input type="text" name="name_th" value="{{ $val('name_th') }}" class="tr-input" maxlength="255">
                                </label>
                                <label class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ลำดับความสำคัญ *</span>
                                    <input type="number" name="priority" value="{{ $val('priority', 0) }}" class="tr-input" min="0" step="1" inputmode="numeric" required>
                                </label>
                                <div class="flex flex-col gap-1.5 min-w-0">
                                    <span class="tr-label">ตัวเลือก</span>
                                    <input type="hidden" name="auto_apply" value="0">
                                    <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="auto_apply" value="1" @checked((bool) $val('auto_apply', true))><span>สร้างคำขอโบนัสเมื่อเลื่อนยศ (รอแอดมินอนุมัติ)</span></label>
                                    @unless($isNew)
                                        <input type="hidden" name="is_active" value="0">
                                        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))><span>เปิดใช้งาน</span></label>
                                    @endunless
                                </div>
                                <label class="flex flex-col gap-1.5 min-w-0 col-span-full">
                                    <span class="tr-label">คำอธิบาย (ไทย)</span>
                                    <textarea name="description_th" rows="2" class="tr-textarea">{{ $val('description_th') }}</textarea>
                                </label>
                            </div>

                            <div class="flex flex-wrap gap-2 justify-end mt-3">
                                <button type="button" class="tr-btn" @click="{{ $isNew ? 'addBonus = false' : 'editing = false' }}">ยกเลิก</button>
                                <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ $isNew ? 'เพิ่มโบนัส / รางวัล' : 'บันทึก' }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach

                @if($rank->bonuses->isEmpty())
                    <p class="text-center text-tr-muted py-4 px-2">ยศนี้ยังไม่มีโบนัส/รางวัล — กด “เพิ่มโบนัส / รางวัล” เพื่อเริ่ม</p>
                @endif
            </div>
        </section>

        {{-- ================= สิทธิพิเศษ ================= --}}
        <section class="mt-3" role="tabpanel" aria-label="สิทธิพิเศษ" x-show="tab === 'privileges'" x-cloak>
            <form method="POST" action="{{ route('admin.ranks.update-privileges', $rank) }}" class="space-y-4"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                @csrf
                <input type="hidden" name="_form" value="privileges">
                <p class="text-xs text-tr-muted">สิทธิพิเศษที่เลือกจะแสดงให้สมาชิกที่ถือยศนี้เห็น — ไม่เลือกเลยแล้วบันทึก = ล้างสิทธิพิเศษทั้งหมดของยศนี้</p>

                @if($formKey === 'privileges' && $errors->any())
                    <div class="tr-alert is-danger" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                @endif

                <div class="grid gap-2.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
                    @foreach($availablePrivileges as $privKey => $privilege)
                        <label class="flex gap-2.5 items-start p-3 rounded-lg border border-tr-border cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:disabled]:opacity-50 [&_input]:mt-1 [&_b]:block [&_small]:block [&_small]:text-xs [&_small]:text-tr-muted">
                            <input type="checkbox" name="privileges[]" value="{{ $privKey }}" @checked(in_array($privKey, $selectedPrivileges, true))>
                            <span>
                                <b>{{ $privilege['icon'] }} {{ $privilege['name_th'] ?? $privilege['name'] }}</b>
                                <small>{{ $privilege['description_th'] ?? $privilege['description'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึกสิทธิพิเศษ</button>
                </div>
            </form>
        </section>
    </div>

    {{-- ===== ทางลัด ===== --}}
    <div class="tr-card tr-card-body">
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3 text-base font-bold [&>span]:flex [&>span]:items-center [&>span]:gap-2 [&>span>i]:text-tr-gold-ink [&>i]:text-tr-gold-ink [&>small]:text-xs [&>small]:font-medium [&>small]:text-tr-muted"><span><i class="fas fa-bolt"></i> ทางลัด</span></div>
        <div class="flex flex-wrap gap-2">
            <a class="tr-btn" href="{{ route('admin.ranks.edit', $rank) }}"><i class="fas fa-pen"></i> แก้ไขชื่อ อัตราคอม เงื่อนไขขั้นต่ำ</a>
            <a class="tr-btn" href="{{ route('admin.ranks.avatar-frames') }}"><i class="fas fa-image-portrait"></i> กรอบอวาต้าร์</a>
            <a class="tr-btn" href="{{ route('admin.ranks.promotions.index') }}"><i class="fas fa-arrow-up"></i> การเลื่อนยศ</a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    /**
     * หน้าเงื่อนไข/รางวัลของยศ — สลับแท็บ + จำแท็บล่าสุด
     * ลำดับเลือกแท็บตอนเปิดหน้า: ฟอร์มที่ส่งไม่ผ่าน → #rs-แท็บ ใน URL → แท็บล่าสุดของยศนี้ (sessionStorage) → เงื่อนไข
     * (บันทึกแล้ว controller redirect back ซึ่งไม่มี #hash จึงต้องจำไว้ใน sessionStorage)
     */
    function mldRankSettings(cfg) {
        const tabs = ['requirements', 'bonuses', 'privileges'];
        const storeKey = 'mld-rank-settings-tab-' + cfg.rankId;
        let tab = cfg.errTab || '';
        if (!tab) {
            const fromHash = (window.location.hash || '').replace('#rs-', '');
            if (tabs.includes(fromHash)) tab = fromHash;
        }
        if (!tab) {
            try { const saved = sessionStorage.getItem(storeKey); if (tabs.includes(saved)) tab = saved; } catch (e) { /* โหมดส่วนตัวบางเบราว์เซอร์ห้ามใช้ storage */ }
        }

        return {
            tab: tab || 'requirements',
            addReq: !!cfg.addReq,
            addBonus: !!cfg.addBonus,
            setTab(next) {
                if (!tabs.includes(next)) return;
                this.tab = next;
                try { sessionStorage.setItem(storeKey, next); } catch (e) { /* ไม่จำก็ได้ */ }
                try { history.replaceState(null, '', '#rs-' + next); } catch (e) { /* เบราว์เซอร์เก่า */ }
            },
        };
    }
</script>
@endpush
