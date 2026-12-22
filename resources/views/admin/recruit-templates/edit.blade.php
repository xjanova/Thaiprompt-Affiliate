{{--
    แก้ไขแม่แบบหน้ารับสมัคร — ธีม V4 (2026-12-18 ยกจาก v3)
    ส่ง PUT admin.recruit-templates.update · ชื่อช่องเหมือนเดิมทุกช่อง (ดู create.blade.php)
    🐛 แก้ (2026-12-18):
      - ติ๊กช่องตั้งค่า/เปิดใช้งานออกแล้วบันทึกไม่ได้ (checkbox ที่ไม่ติ๊กไม่ถูกส่ง → ค่าเดิมค้าง) → มี hidden 0 นำหน้า
      - ลบประโยชน์/ฟีเจอร์ออกหมดแล้วบันทึก รายการเดิมยังอยู่ (ไม่มีช่องถูกส่ง) → ส่งค่าว่างเมื่อไม่มีรายการ
      - ช่องที่เว้นว่างทำให้ validate ไม่ผ่านเป็นภาษาอังกฤษ → ส่งเฉพาะข้อที่มีข้อความ
      - กดบันทึกซ้ำได้ → มี busy กันกดซ้ำ
    แม่แบบหลัก: เอาออกจากหน้านี้ไม่ได้ (ต้องมีแม่แบบหลักเสมอ — controller ห้ามลบแม่แบบหลัก)
      → เปลี่ยนด้วยปุ่ม "ตั้งเป็นหลัก" ที่แม่แบบอื่น · ไม่ส่ง is_default เมื่อเป็นแม่แบบหลักอยู่แล้ว (ค่าไม่เปลี่ยน)
    หมายเหตุ: ฟอร์มชุดเดียวกับ create.blade.php แก้ช่องไหนให้แก้ทั้งสองไฟล์
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', 'แก้ไขแม่แบบ · '.$template->title)

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    // รายการประโยชน์/ฟีเจอร์ — ส่งไม่ผ่านแล้วกลับมา ใช้ค่าที่กรอกไว้ (ล้างหมดแล้วส่ง = ไม่มีรายการ)
    $listFrom = fn ($items) => array_values(array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $items));
    $hasOld = session()->hasOldInput();
    $benefits = $listFrom($hasOld ? old('benefits') : ($template->benefits ?? []));
    $features = $listFrom($hasOld ? old('features') : ($template->features ?? []));
    $usedCount = $template->customizations()->count();
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · แม่แบบหน้ารับสมัคร · แก้ไข</div>
            <h1 class="mld-title">แก้ไขแม่แบบ</h1>
            <p class="mld-sub">{{ $template->title }} · แก้แล้วมีผลกับหน้ารับสมัครของแม่ทีมที่ใช้แม่แบบนี้ทุกคน ({{ number_format($usedCount) }} คน)</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.recruit-templates.preview', $template) }}" target="_blank" rel="noopener" class="tp-btn"><i class="fas fa-eye"></i> ดูตัวอย่าง</a>
            <a href="{{ route('admin.recruit-templates.show', $template) }}" class="tp-btn"><i class="fas fa-circle-info"></i> รายละเอียด</a>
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

    <form method="POST" action="{{ route('admin.recruit-templates.update', $template) }}" class="mld-panel"
          x-data="mldRecruitForm(@js(['benefits' => $benefits, 'features' => $features]))"
          @pageshow.window="busy = false"
          @submit="if (busy) { $event.preventDefault(); return; } busy = true">
        @csrf
        @method('PUT')

        <div class="mld-gp">
            <div class="mld-col">
                {{-- ===== ข้อมูลแม่แบบ ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-file-lines"></i> ข้อมูลแม่แบบ</span></div>
                    <div class="mld-form">
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">ชื่อแม่แบบ *</span>
                            <input type="text" name="title" value="{{ old('title', $template->title) }}" class="mld-input" maxlength="255" required>
                            @error('title')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">คำอธิบาย (แอดมินเห็นเท่านั้น)</span>
                            <textarea name="description" rows="2" class="mld-input mld-input--area">{{ old('description', $template->description) }}</textarea>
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
                            <textarea name="welcome_message" rows="5" class="mld-input mld-input--area" required>{{ old('welcome_message', $template->welcome_message) }}</textarea>
                            <span class="mld-hint">ข้อความแรกที่ผู้มุ่งหวังเห็นเมื่อเปิดหน้ารับสมัคร</span>
                            @error('welcome_message')<span class="mld-err">{{ $message }}</span>@enderror
                        </label>
                        <label class="mld-field mld-field--full">
                            <span class="mld-label">ข้อความชักชวน</span>
                            <textarea name="pitch_message" rows="5" class="mld-input mld-input--area">{{ old('pitch_message', $template->pitch_message) }}</textarea>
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
                        {{-- ส่งเฉพาะข้อที่มีข้อความ · ว่างทั้งหมด = ส่งค่าว่าง (ล้างรายการเดิม) --}}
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
                        'require_line_friend' => 'บังคับเพิ่มเพื่อน LINE OA ก่อนสมัคร',
                        'show_team_leader_info' => 'แสดงข้อมูลแม่ทีม',
                        'show_statistics' => 'แสดงสถิติ',
                    ] as $field => $fieldLabel)
                        <input type="hidden" name="{{ $field }}" value="0">
                        <label class="mld-check">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, $template->{$field}))>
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
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $template->is_active))>
                        <span>เปิดใช้งานแม่แบบนี้</span>
                    </label>
                    @if($usedCount > 0)
                        <p class="mld-muted">ปิดแล้ว แม่ทีม {{ number_format($usedCount) }} คนที่ใช้อยู่จะเห็นแม่แบบหลักแทน</p>
                    @endif
                    @error('is_active')<p class="mld-err">{{ $message }}</p>@enderror

                    <div class="tp-divider mld-gap-t"></div>
                    @if($template->is_default)
                        <div class="mld-chips"><span class="mld-tag mld-tag--warn"><i class="fas fa-star"></i> แม่แบบหลัก</span></div>
                        <p class="mld-muted mld-gap-t">ต้องมีแม่แบบหลักเสมอ — เปลี่ยนได้โดยกด “ตั้งเป็นหลัก” ที่แม่แบบอื่นในหน้ารายการ</p>
                    @else
                        <label class="mld-check mld-gap-t">
                            <input type="checkbox" name="is_default" value="1" @checked(old('is_default'))>
                            <span>ตั้งเป็นแม่แบบหลัก</span>
                        </label>
                        <p class="mld-muted">ติ๊กแล้วแม่แบบหลักเดิมจะถูกยกเลิก · แม่ทีมใหม่เริ่มด้วยแม่แบบหลัก</p>
                    @endif
                    @error('is_default')<p class="mld-err">{{ $message }}</p>@enderror
                </div>

                {{-- ===== สรุป ===== --}}
                <div class="tp-card mld-card">
                    <div class="mld-h"><span><i class="fas fa-circle-info"></i> แม่แบบนี้ตอนนี้</span></div>
                    <ul class="mld-rows">
                        <li><span>แม่ทีมที่ใช้</span><span class="amt">{{ number_format($usedCount) }} คน</span></li>
                        <li><span>สร้างเมื่อ</span><span class="amt">{{ $template->created_at?->locale('th')->translatedFormat('j M Y H:i') ?? '-' }}</span></li>
                        <li><span>แก้ไขล่าสุด</span><span class="amt">{{ $template->updated_at?->locale('th')->translatedFormat('j M Y H:i') ?? '-' }}</span></li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="mld-actions">
            <button type="submit" class="tp-btn tp-btn-primary" :disabled="busy">
                <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-floppy-disk'"></i>
                <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึกการแก้ไข'">บันทึกการแก้ไข</span>
            </button>
            <a href="{{ route('admin.recruit-templates.show', $template) }}" class="tp-btn">ยกเลิก</a>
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
