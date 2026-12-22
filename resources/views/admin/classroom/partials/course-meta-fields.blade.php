{{--
    ช่องข้อมูลหลักสูตร (หมวด · ระดับ · ปก · XP · ใบประกาศ · แนะนำ) — ใช้ทั้งหน้าสร้างและหน้าแก้ไขคอร์ส
    ต้องส่ง: $categories (ClassroomCategory ทั้งหมด), $course (ClassroomCourse — หน้าสร้างส่งตัวเปล่า)
    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> XP เป็นแต้มประสบการณ์ ไม่ใช่เงิน
--}}
@php
    $metaCategory = (string) old('category_id', $course->category_id);
    $metaLevel = (string) old('level', $course->level ?? 'beginner');
    $metaAudience = (string) old('audience', $course->audience ?? 'all');
    $metaRoleTraining = $course->exists && $course->isRoleTraining();
    $metaCert = (bool) old('certificate_enabled', $course->certificate_enabled ?? true);
    $metaFeatured = (bool) old('is_featured', $course->is_featured ?? false);
@endphp
<div class="ac-form-grid">
    <div>
        <label class="ac-label" for="audience">หลักสูตรนี้สำหรับ</label>
        @if($metaRoleTraining)
            <input type="text" class="tp-input" value="{{ $course->audienceLabel() }} (ตามบทบาทของคอร์ส)" disabled>
        @else
            <select id="audience" name="audience" class="tp-input">
                @foreach(\App\Models\ClassroomCourse::AUDIENCES as $audKey => $audLabel)
                    <option value="{{ $audKey }}" @selected($metaAudience === $audKey)>{{ $audLabel }}</option>
                @endforeach
            </select>
        @endif
        @error('audience') <div class="ac-error">{{ $message }}</div> @enderror
    </div>
    <div>
        <label class="ac-label" for="category_id">หมวด</label>
        <select id="category_id" name="category_id" class="tp-input">
            <option value="">— ไม่มีหมวด —</option>
            @foreach($categories as $cat)
                <option value="{{ $cat->id }}" @selected($metaCategory === (string) $cat->id)>{{ trim(($cat->icon ?? '').' '.$cat->name) }}{{ $cat->is_active ? '' : ' (ปิดอยู่)' }}</option>
            @endforeach
        </select>
        @error('category_id') <div class="ac-error">{{ $message }}</div> @enderror
    </div>
    <div>
        <label class="ac-label" for="level">ระดับ</label>
        <select id="level" name="level" class="tp-input">
            @foreach(\App\Models\ClassroomCourse::LEVELS as $levelKey => $levelLabel)
                <option value="{{ $levelKey }}" @selected($metaLevel === $levelKey)>{{ $levelLabel }}</option>
            @endforeach
        </select>
        @error('level') <div class="ac-error">{{ $message }}</div> @enderror
    </div>
    <div>
        <label class="ac-label" for="xp_reward">XP เมื่อเรียนจบหลักสูตร</label>
        <input id="xp_reward" name="xp_reward" type="number" min="0" max="1000" class="tp-input" value="{{ old('xp_reward', $course->xp_reward ?? 50) }}">
        <div class="ac-help">แต้มประสบการณ์ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน แลกเหรียญไม่ได้</div>
        @error('xp_reward') <div class="ac-error">{{ $message }}</div> @enderror
    </div>
</div>

<div>
    <label class="ac-label" for="cover_url">ลิงก์รูปปก (ไม่บังคับ)</label>
    <input id="cover_url" name="cover_url" type="url" class="tp-input" maxlength="500" value="{{ old('cover_url', $course->cover_url) }}" placeholder="https://...">
    <div class="ac-help">รูปแนวนอน 16:9 · ใช้ลิงก์ https</div>
    @error('cover_url') <div class="ac-error">{{ $message }}</div> @enderror
</div>

<div class="ac-row" style="gap:18px;">
    <label class="ac-row" style="gap:8px; cursor:pointer;">
        <input type="hidden" name="certificate_enabled" value="0">
        <input type="checkbox" name="certificate_enabled" value="1" @checked($metaCert) style="width:18px; height:18px;">
        <span style="color:var(--ink); font-weight:600;">ออกใบประกาศเมื่อเรียนจบ</span>
    </label>
    <label class="ac-row" style="gap:8px; cursor:pointer;">
        <input type="hidden" name="is_featured" value="0">
        <input type="checkbox" name="is_featured" value="1" @checked($metaFeatured) style="width:18px; height:18px;">
        <span style="color:var(--ink); font-weight:600;">แนะนำ (แสดงเด่นในหน้าห้องเรียน)</span>
    </label>
</div>
