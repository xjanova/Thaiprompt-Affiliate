{{--
    สร้างแม่แบบหน้ารับสมัคร — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง POST admin.recruit-templates.store · ชื่อช่องเหมือนเดิม (title, description, welcome_message, pitch_message,
    benefits[], features[], require_line_friend, show_team_leader_info, show_statistics, is_active, is_default)
    🐛 แก้ (2026-12-18):
      - ช่อง "ประโยชน์/ฟีเจอร์" ที่เว้นว่างเคยถูกส่งไปด้วย → validate ไม่ผ่าน ("benefits.0 must be a string" ภาษาอังกฤษ)
        → ส่งเฉพาะข้อที่มีข้อความผ่าน hidden input
      - ช่องติ๊กที่ไม่ติ๊กไม่ถูกส่ง → ใช้ค่าเริ่มต้นของฐานข้อมูลแทนสิ่งที่เลือก → มี hidden 0 นำหน้า
      - กดบันทึกซ้ำได้ → มี busy กันกดซ้ำ
    หมายเหตุ: ไฟล์นี้กับ edit.blade.php มีฟอร์มชุดเดียวกัน แก้ช่องไหนให้แก้ทั้งสองไฟล์
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'สร้างแม่แบบหน้ารับสมัคร')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // รายการประโยชน์/ฟีเจอร์ — ส่งไม่ผ่านแล้วกลับมา ใช้ค่าที่กรอกไว้ (ล้างหมดแล้วส่ง = ไม่มีรายการ)
    $listFrom = fn ($items) => array_values(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $items));
    $hasOld = session()->hasOldInput();
    $benefits = $listFrom($hasOld ? old('benefits') : []);
    $features = $listFrom($hasOld ? old('features') : []);
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · แม่แบบหน้ารับสมัคร · สร้าง</div>
            <h1 class="mld-title">สร้างแม่แบบหน้ารับสมัคร</h1>
            <p class="mld-sub">ข้อความและรายการในแม่แบบคือค่าตั้งต้นของหน้ารับสมัคร แม่ทีมเติมชื่อ รูป และคำชวนของตัวเองทีหลังได้</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.recruit-templates.index') }}" class="tp-btn"><i class="fas fa-arrow-left"></i> กลับรายการ</a>
        </div>
    </div>

    @if(session('error'))
        <div class="mld-alert mld-alert--bad" role="alert"><i class="fas fa-circle-exclamation"></i><div>{{ session('error') }}</div></div>
    @endif
    @if($errors->any())
        <div class="mld-alert mld-alert--bad" role="alert">
            <i class="fas fa-circle-exclamation"></i>
            <div>บันทึกไม่สำเร็จ — ตรวจช่องที่มีข้อความสีแดง<ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.recruit-templates.store') }}" class="mld-panel"
          x-data="mldRecruitForm(@js(['benefits' => $benefits, 'features' => $features]))"
          @pageshow.window="busy = false"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf

        <div class="mld-gp">
            <div class="mld-col">
                {{-- ===== ข้อมูลแม่แบบ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-file-lines"></i> ข้อมูลแม่แบบ</span></div>
                    <div class="mld-form">
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">ชื่อแม่แบบ *</span>
                            <input type="text" name="title" value="{{ old('title') }}" class="mld-input" maxlength="255" required placeholder="เช่น แม่แบบมาตรฐาน">
                            @error('title')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">คำอธิบาย (แอดมินเห็นเท่านั้น)</span>
                            <textarea name="description" rows="2" class="mld-input mld-input--area">{{ old('description') }}</textarea>
                            @error('description')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                {{-- ===== ข้อความ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-comment-dots"></i> ข้อความบนหน้ารับสมัคร</span></div>
                    <div class="mld-form">
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">ข้อความต้อนรับ *</span>
                            <textarea name="welcome_message" rows="5" class="mld-input mld-input--area" required>{{ old('welcome_message') }}</textarea>
                            <span class="mld-hint">ข้อความแรกที่ผู้มุ่งหวังเห็นเมื่อเปิดหน้ารับสมัคร</span>
                            @error('welcome_message')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">ข้อความชักชวน</span>
                            <textarea name="pitch_message" rows="5" class="mld-input mld-input--area">{{ old('pitch_message') }}</textarea>
                            <span class="mld-hint">เหตุผลที่ควรสมัคร · ขึ้นบรรทัดใหม่ได้</span>
                            @error('pitch_message')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                {{-- ===== รายการประโยชน์ / ฟีเจอร์ ===== --}}
                @foreach([
                    'benefits' => ['ประโยชน์ที่ได้รับ', 'fa-gift', 'เช่น รายได้ไม่จำกัด', 'ประโยชน์'],
                    'features' => ['ฟีเจอร์ที่ได้รับ', 'fa-wand-magic-sparkles', 'เช่น รับ QR Code และลิงก์ส่วนตัว', 'ฟีเจอร์'],
                ] as $listKey => [$listTitle, $listIcon, $listPlaceholder, $listNoun])
                    <div class="tp-card mld-card">
                        <div class="mld-h"><span><i class="fas {{ $listIcon }}"></i> {{ $listTitle }}</span><small>ข้อที่เว้นว่างจะไม่ถูกบันทึก</small></div>
                        <div class="mld-items">
                            <template x-for="(item, i) in {{ $listKey }}" :key="i">
                                <div class="mld-actions">
                                    <input type="text" class="mld-input mld-grow" x-model="{{ $listKey }}[i]"
                                           placeholder="{{ $listPlaceholder }}" :aria-label="'{{ $listNoun }}ข้อที่ ' + (i + 1)">
                                    <button type="button" class="tp-btn" @click="remove('{{ $listKey }}', i)" :aria-label="'ลบ{{ $listNoun }}ข้อที่ ' + (i + 1)"><i class="fas fa-xmark"></i></button>
                                </div>
                            </template>
                        </div>
                        <div class="mld-actions mld-gap-t">
                            <button type="button" class="tp-btn" @click="add('{{ $listKey }}')"><i class="fas fa-plus"></i> เพิ่ม{{ $listNoun }}</button>
                        </div>
                        @error($listKey)<p class="mld-err">{{ $message }}</p>@enderror
                        @error($listKey.'.*')<p class="mld-err">{{ $message }}</p>@enderror
                        {{-- ส่งเฉพาะข้อที่มีข้อความ · ว่างทั้งหมด = ส่งค่าว่าง (บันทึกเป็นไม่มีรายการ) --}}
                        <template x-for="value in filled('{{ $listKey }}')"><input type="hidden" name="{{ $listKey }}[]" :value="value"></template>
                        <template x-if="filled('{{ $listKey }}').length === 0"><input type="hidden" name="{{ $listKey }}" value=""></template>
                    </div>
                @endforeach
            </div>

            <div class="mld-col">
                {{-- ===== การตั้งค่าหน้า ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-sliders"></i> การตั้งค่าหน้า</span></div>
                    @foreach([
                        'require_line_friend' => ['บังคับเพิ่มเพื่อน LINE OA ก่อนสมัคร', true],
                        'show_team_leader_info' => ['แสดงข้อมูลแม่ทีม', true],
                        'show_statistics' => ['แสดงสถิติ', true],
                    ] as $field => [$fieldLabel, $fieldDefault])
                        <input type="hidden" name="{{ $field }}" value="0">
                        <label class="mld-check">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $fieldDefault))>
                            <span>{{ $fieldLabel }}</span>
                        </label>
                        @error($field)<p class="mld-err">{{ $message }}</p>@enderror
                    @endforeach
                </div>

                {{-- ===== สถานะ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-toggle-on"></i> สถานะ</span></div>
                    <input type="hidden" name="is_active" value="0">
                    <label class="mld-check">
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))>
                        <span>เปิดใช้งานแม่แบบนี้</span>
                    </label>
                    <label class="mld-check">
                        <input type="checkbox" name="is_default" value="1" @checked(old('is_default'))>
                        <span>ตั้งเป็นแม่แบบหลัก</span>
                    </label>
                    <p class="mld-muted">แม่แบบหลักมีได้อันเดียว — ติ๊กแล้วแม่แบบหลักเดิมจะถูกยกเลิก · แม่ทีมใหม่เริ่มด้วยแม่แบบหลัก</p>
                    @error('is_active')<p class="mld-err">{{ $message }}</p>@enderror
                    @error('is_default')<p class="mld-err">{{ $message }}</p>@enderror
                </div>
            </div>
        </div>

        <div class="mld-actions">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกแม่แบบ'">บันทึกแม่แบบ</span>
            </button>
            <a href="{{ route('admin.recruit-templates.index') }}" class="tp-btn">ยกเลิก</a>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    /**
     * ฟอร์มแม่แบบหน้ารับสมัคร — รายการประโยชน์/ฟีเจอร์ที่เพิ่ม-ลบได้ + กันกดบันทึกซ้ำ
     * ช่องที่พิมพ์ไม่มี name · ค่าที่ส่งจริงมาจาก filled() (ตัดช่องว่างทิ้ง)
     */
    function mldRecruitForm(cfg) {
        const clean = (list) => (Array.isArray(list) ? list : []).map((v) => (v === null || v === undefined ? '' : String(v)));
        return {
            benefits: clean(cfg.benefits),
            features: clean(cfg.features),
            busy: false,
            init() {
                // มีช่องว่างให้พิมพ์อย่างน้อยหนึ่งช่องเสมอ
                if (!this.benefits.length) this.benefits.push('');
                if (!this.features.length) this.features.push('');
            },
            add(key) { this[key].push(''); },
            remove(key, i) {
                this[key].splice(i, 1);
                if (!this[key].length) this[key].push('');
            },
            filled(key) { return this[key].map((v) => String(v).trim()).filter((v) => v !== ''); },
        };
    }
</script>
@endpush
