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

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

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
<div class="mld" x-data="mldRankSettings(@js([
        'rankId' => $rank->id,
        'errTab' => $errTab,
        'addReq' => $formKey === 'req-new',
        'addBonus' => $formKey === 'bonus-new',
    ]))">

    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · ยศสมาชิก · เงื่อนไข</div>
            <h1 class="mld-title">ยศ {{ $rankName }} {{ $rank->badge_icon }}</h1>
            <p class="mld-sub">เงื่อนไขการเลื่อนยศ โบนัส/รางวัล และสิทธิพิเศษของยศลำดับ {{ $rank->level }} — อัตราคอมและเงื่อนไขขั้นต่ำหลักแก้ที่หน้าแก้ไขยศ</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.ranks.edit', $rank) }}" class="tp-btn"><i class="fas fa-pen"></i> แก้ไขข้อมูลยศ</a>
            <a href="{{ route('admin.ranks.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการยศ</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}" role="{{ $tone === 'ok' ? 'status' : 'alert' }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><div>บันทึกไม่สำเร็จ — ดูรายละเอียดในฟอร์มที่เปิดค้างไว้ด้านล่าง ค่าที่กรอกยังอยู่</div></div>
    @endif

    <div class="mld-kpis">
        @foreach([
            ['เงื่อนไข', $rank->requirements->count(), 'fa-list-check', 'mld-tree-pv'],
            ['โบนัส / รางวัล', $rank->bonuses->count(), 'fa-gift', 'mld-tree-mg'],
            ['สิทธิพิเศษ', count((array) ($rank->privileges ?? [])), 'fa-star', 'mld-tc-warn'],
            ['สมาชิกที่ถือยศนี้', $usersCount, 'fa-users', 'mld-tc-info'],
        ] as [$label, $val, $icon, $tone])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ number_format($val) }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        <nav class="mld-tabs mld-tabs--lg" role="tablist" aria-label="ส่วนตั้งค่ายศ">
            @foreach([
                'requirements' => ['เงื่อนไข', 'fa-list-check', $rank->requirements->count()],
                'bonuses' => ['โบนัส / รางวัล', 'fa-gift', $rank->bonuses->count()],
                'privileges' => ['สิทธิพิเศษ', 'fa-star', count($selectedPrivileges)],
            ] as $tabKey => [$tabLabel, $tabIcon, $tabCount])
                <a href="#rs-{{ $tabKey }}" role="tab" :class="{ 'is-on': tab === @js($tabKey) }" :aria-selected="(tab === @js($tabKey)).toString()" @click.prevent="setTab(@js($tabKey))">
                    <i class="fas {{ $tabIcon }}"></i> {{ $tabLabel }} <span class="mld-tag mld-tag--off">{{ number_format($tabCount) }}</span>
                </a>
            @endforeach
        </nav>

        {{-- ================= เงื่อนไข ================= --}}
        <section class="mld-gap-t" role="tabpanel" aria-label="เงื่อนไข" x-show="tab === 'requirements'">
            <div class="mld-actions">
                <button type="button" class="tp-btn tp-btn-primary" @click="addReq = !addReq" :aria-expanded="addReq.toString()">
                    <i class="fas" :class="addReq ? 'fa-xmark' : 'fa-plus'"></i> <span x-text="addReq ? 'ปิดฟอร์มเพิ่ม' : 'เพิ่มเงื่อนไข'">เพิ่มเงื่อนไข</span>
                </button>
            </div>

            <div class="mld-items mld-gap-t">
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
                    <div class="mld-item" @if($isNew) x-show="addReq" x-cloak @else x-data="{ editing: {{ $useOld ? 'true' : 'false' }} }" @endif>
                        @if($isNew)
                            <div class="mld-item__ic" aria-hidden="true">➕</div>
                            <div class="mld-item__txt"><b>เพิ่มเงื่อนไขใหม่</b><small>สมาชิกต้องผ่านเงื่อนไขที่ติ๊ก "บังคับ" ทุกข้อจึงเลื่อนเป็นยศนี้</small></div>
                        @else
                            <div class="mld-item__ic" aria-hidden="true">{{ $type['icon'] ?? '📌' }}</div>
                            <div class="mld-item__txt">
                                <b>
                                    {{ $req->name_th ?: $req->name }}
                                    @if($req->is_required)<span class="mld-tag mld-tag--warn">บังคับ</span>@endif
                                </b>
                                <small>{{ $type['name'] ?? $req->requirement_type }} {{ $opSymbol[$req->operator] ?? $req->operator }} {{ $fmt($req->target_value) }} {{ $req->unit }}</small>
                                @if($req->description_th)<small>{{ $req->description_th }}</small>@endif
                            </div>
                            <div class="mld-item__act">
                                <span class="mld-tag {{ $req->is_active ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $req->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}</span>
                                <button type="button" class="tp-btn tp-btn-sm" @click="editing = !editing" :aria-expanded="editing.toString()"><i class="fas fa-pen"></i> <span x-text="editing ? 'ปิด' : 'แก้ไข'">แก้ไข</span></button>
                                <form method="POST" action="{{ route('admin.ranks.requirements.destroy', $req) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      @submit="if (busy || !confirm(@js('ลบเงื่อนไข '.($req->name_th ?: $req->name).' ?'))) { $event.preventDefault(); return; } busy = true">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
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
                                <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                            @endif

                            <div class="mld-form mld-gap-t">
                                <label class="mld-field">
                                    <span class="mld-label">ประเภทเงื่อนไข *</span>
                                    <select name="requirement_type" class="mld-input" required>
                                        @foreach($requirementTypes as $typeKey => $t)
                                            <option value="{{ $typeKey }}" @selected($curType === $typeKey)>{{ $t['icon'] }} {{ $t['name'] }}</option>
                                        @endforeach
                                        @unless(array_key_exists($curType, $requirementTypes))
                                            <option value="{{ $curType }}" selected>{{ $curType }} (ประเภทเดิม)</option>
                                        @endunless
                                    </select>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ตัวเทียบ *</span>
                                    <select name="operator" class="mld-input" required>
                                        @foreach($operators as $op => $opLabel)
                                            <option value="{{ $op }}" @selected($curOp === $op)>{{ $opLabel }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ค่าเป้าหมาย *</span>
                                    <input type="number" name="target_value" value="{{ $val('target_value') }}" class="mld-input" min="0" step="0.01" inputmode="decimal" required>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">หน่วย</span>
                                    <input type="text" name="unit" value="{{ $val('unit') }}" class="mld-input" maxlength="50" placeholder="เช่น คะแนน, คน, บาท">
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ชื่อเงื่อนไข (อังกฤษ) *</span>
                                    <input type="text" name="name" value="{{ $val('name') }}" class="mld-input" maxlength="255" required>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ชื่อเงื่อนไข (ไทย)</span>
                                    <input type="text" name="name_th" value="{{ $val('name_th') }}" class="mld-input" maxlength="255">
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">น้ำหนัก (ลำดับความสำคัญ) *</span>
                                    <input type="number" name="weight" value="{{ $val('weight', 0) }}" class="mld-input" min="0" step="1" inputmode="numeric" required>
                                </label>
                                <div class="mld-field">
                                    <span class="mld-label">ตัวเลือก</span>
                                    <input type="hidden" name="is_required" value="0">
                                    <label class="mld-check"><input type="checkbox" name="is_required" value="1" @checked((bool) $val('is_required', true))><span>เป็นเงื่อนไขบังคับ</span></label>
                                    @unless($isNew)
                                        <input type="hidden" name="is_active" value="0">
                                        <label class="mld-check"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))><span>เปิดใช้งาน</span></label>
                                    @endunless
                                </div>
                                <label class="mld-field mld-field--full">
                                    <span class="mld-label">คำอธิบาย (ไทย)</span>
                                    <textarea name="description_th" rows="2" class="mld-input">{{ $val('description_th') }}</textarea>
                                </label>
                            </div>

                            <div class="mld-actions mld-actions--end mld-gap-t">
                                <button type="button" class="tp-btn" @click="{{ $isNew ? 'addReq = false' : 'editing = false' }}">ยกเลิก</button>
                                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ $isNew ? 'เพิ่มเงื่อนไข' : 'บันทึก' }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach

                @if($rank->requirements->isEmpty())
                    <p class="mld-empty">ยศนี้ยังไม่มีเงื่อนไข — กด “เพิ่มเงื่อนไข” เพื่อเริ่ม</p>
                @endif
            </div>
        </section>

        {{-- ================= โบนัส / รางวัล ================= --}}
        <section class="mld-gap-t" role="tabpanel" aria-label="โบนัส / รางวัล" x-show="tab === 'bonuses'" x-cloak>
            <div class="mld-actions">
                <button type="button" class="tp-btn tp-btn-primary" @click="addBonus = !addBonus" :aria-expanded="addBonus.toString()">
                    <i class="fas" :class="addBonus ? 'fa-xmark' : 'fa-plus'"></i> <span x-text="addBonus ? 'ปิดฟอร์มเพิ่ม' : 'เพิ่มโบนัส / รางวัล'">เพิ่มโบนัส / รางวัล</span>
                </button>
            </div>

            <div class="mld-items mld-gap-t">
                @foreach($bonusItems as $bonus)
                    @php
                        $isNew = $bonus === null;
                        $key = $isNew ? 'bonus-new' : 'bonus-'.$bonus->id;
                        $useOld = $formKey === $key;
                        $val = fn (string $field, $default = null) => $useOld ? old($field, $default) : ($isNew ? $default : ($bonus->{$field} ?? $default));
                        $type = $isNew ? null : ($bonusTypes[$bonus->bonus_type] ?? null);
                        $curType = (string) $val('bonus_type', $firstBonusType);
                    @endphp
                    <div class="mld-item" @if($isNew) x-show="addBonus" x-cloak @else x-data="{ editing: {{ $useOld ? 'true' : 'false' }} }" @endif>
                        @if($isNew)
                            <div class="mld-item__ic" aria-hidden="true">➕</div>
                            <div class="mld-item__txt"><b>เพิ่มโบนัส / รางวัลใหม่</b><small>ใส่จำนวนเงิน หรือเปอร์เซ็นต์ อย่างใดอย่างหนึ่งหรือทั้งคู่ตามประเภท</small></div>
                        @else
                            <div class="mld-item__ic" aria-hidden="true">{{ $type['icon'] ?? '🎁' }}</div>
                            <div class="mld-item__txt">
                                <b>{{ $bonus->name_th ?: $bonus->name }}</b>
                                <small>
                                    {{ $type['name'] ?? $bonus->bonus_type }}
                                    @if((float) $bonus->amount > 0) · ฿{{ number_format((float) $bonus->amount, 2) }}@endif
                                    @if((float) $bonus->percentage > 0) · {{ $fmt($bonus->percentage) }}%@endif
                                </small>
                                @if($bonus->description_th)<small>{{ $bonus->description_th }}</small>@endif
                            </div>
                            <div class="mld-item__act">
                                <span class="mld-tag {{ $bonus->is_active ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $bonus->is_active ? 'เปิดใช้งาน' : 'ปิดอยู่' }}</span>
                                @if($bonus->auto_apply)<span class="mld-tag mld-tag--pv">ให้อัตโนมัติ</span>@endif
                                <button type="button" class="tp-btn tp-btn-sm" @click="editing = !editing" :aria-expanded="editing.toString()"><i class="fas fa-pen"></i> <span x-text="editing ? 'ปิด' : 'แก้ไข'">แก้ไข</span></button>
                                <form method="POST" action="{{ route('admin.ranks.bonuses.destroy', $bonus) }}"
                                      x-data="{ busy: false }" @pageshow.window="busy = false"
                                      @submit="if (busy || !confirm(@js('ลบโบนัส/รางวัล '.($bonus->name_th ?: $bonus->name).' ?'))) { $event.preventDefault(); return; } busy = true">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-trash'"></i> ลบ</button>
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
                                <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                            @endif

                            <div class="mld-form mld-gap-t">
                                <label class="mld-field">
                                    <span class="mld-label">ประเภท *</span>
                                    <select name="bonus_type" class="mld-input" required>
                                        @foreach($bonusTypes as $typeKey => $t)
                                            <option value="{{ $typeKey }}" @selected($curType === $typeKey)>{{ $t['icon'] }} {{ $t['name'] }} — {{ $t['description'] }}</option>
                                        @endforeach
                                        @unless(array_key_exists($curType, $bonusTypes))
                                            <option value="{{ $curType }}" selected>{{ $curType }} (ประเภทเดิม)</option>
                                        @endunless
                                    </select>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">จำนวนเงิน (บาท)</span>
                                    <input type="number" name="amount" value="{{ $val('amount') }}" class="mld-input" min="0" step="0.01" inputmode="decimal">
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">เปอร์เซ็นต์ (%)</span>
                                    <input type="number" name="percentage" value="{{ $val('percentage') }}" class="mld-input" min="0" max="100" step="0.01" inputmode="decimal">
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ชื่อ (อังกฤษ) *</span>
                                    <input type="text" name="name" value="{{ $val('name') }}" class="mld-input" maxlength="255" required>
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ชื่อ (ไทย)</span>
                                    <input type="text" name="name_th" value="{{ $val('name_th') }}" class="mld-input" maxlength="255">
                                </label>
                                <label class="mld-field">
                                    <span class="mld-label">ลำดับความสำคัญ *</span>
                                    <input type="number" name="priority" value="{{ $val('priority', 0) }}" class="mld-input" min="0" step="1" inputmode="numeric" required>
                                </label>
                                <div class="mld-field">
                                    <span class="mld-label">ตัวเลือก</span>
                                    <input type="hidden" name="auto_apply" value="0">
                                    <label class="mld-check"><input type="checkbox" name="auto_apply" value="1" @checked((bool) $val('auto_apply', true))><span>ให้อัตโนมัติเมื่อเลื่อนยศ</span></label>
                                    @unless($isNew)
                                        <input type="hidden" name="is_active" value="0">
                                        <label class="mld-check"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))><span>เปิดใช้งาน</span></label>
                                    @endunless
                                </div>
                                <label class="mld-field mld-field--full">
                                    <span class="mld-label">คำอธิบาย (ไทย)</span>
                                    <textarea name="description_th" rows="2" class="mld-input">{{ $val('description_th') }}</textarea>
                                </label>
                            </div>

                            <div class="mld-actions mld-actions--end mld-gap-t">
                                <button type="button" class="tp-btn" @click="{{ $isNew ? 'addBonus = false' : 'editing = false' }}">ยกเลิก</button>
                                <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> {{ $isNew ? 'เพิ่มโบนัส / รางวัล' : 'บันทึก' }}</button>
                            </div>
                        </form>
                    </div>
                @endforeach

                @if($rank->bonuses->isEmpty())
                    <p class="mld-empty">ยศนี้ยังไม่มีโบนัส/รางวัล — กด “เพิ่มโบนัส / รางวัล” เพื่อเริ่ม</p>
                @endif
            </div>
        </section>

        {{-- ================= สิทธิพิเศษ ================= --}}
        <section class="mld-gap-t" role="tabpanel" aria-label="สิทธิพิเศษ" x-show="tab === 'privileges'" x-cloak>
            <form method="POST" action="{{ route('admin.ranks.update-privileges', $rank) }}" class="mld-panel"
                  x-data="{ busy: false }" @pageshow.window="busy = false"
                  @submit="if (busy) { $event.preventDefault(); return; } busy = true">
                @csrf
                <input type="hidden" name="_form" value="privileges">
                <p class="mld-muted">สิทธิพิเศษที่เลือกจะแสดงให้สมาชิกที่ถือยศนี้เห็น — ไม่เลือกเลยแล้วบันทึก = ล้างสิทธิพิเศษทั้งหมดของยศนี้</p>

                @if($formKey === 'privileges' && $errors->any())
                    <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
                @endif

                <div class="mld-radio-cards">
                    @foreach($availablePrivileges as $privKey => $privilege)
                        <label class="mld-radio-card">
                            <input type="checkbox" name="privileges[]" value="{{ $privKey }}" @checked(in_array($privKey, $selectedPrivileges, true))>
                            <span>
                                <b>{{ $privilege['icon'] }} {{ $privilege['name_th'] ?? $privilege['name'] }}</b>
                                <small>{{ $privilege['description_th'] ?? $privilege['description'] }}</small>
                            </span>
                        </label>
                    @endforeach
                </div>

                <div class="mld-actions">
                    <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i> บันทึกสิทธิพิเศษ</button>
                </div>
            </form>
        </section>
    </div>

    {{-- ===== ทางลัด ===== --}}
    <div class="tp-card mld-card">
        <div class="mld-h"><span><i class="fas fa-bolt"></i> ทางลัด</span></div>
        <div class="mld-tabs mld-tabs--lg">
            <a href="{{ route('admin.ranks.edit', $rank) }}"><i class="fas fa-pen"></i> แก้ไขชื่อ อัตราคอม เงื่อนไขขั้นต่ำ</a>
            <a href="{{ route('admin.ranks.avatar-frames') }}"><i class="fas fa-image-portrait"></i> กรอบอวาต้าร์</a>
            <a href="{{ route('admin.ranks.promotions.index') }}"><i class="fas fa-arrow-up"></i> การเลื่อนยศ</a>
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
