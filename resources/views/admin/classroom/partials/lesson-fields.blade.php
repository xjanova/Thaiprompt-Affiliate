{{--
    ช่องกรอกบทเรียน 3 ชนิด (วิดีโอ · บทความ · แบบฝึกหัด) — ใช้ทั้งฟอร์มเพิ่มและแก้ไขบทเรียน
    ต้องส่ง: $prefix (คำนำหน้า id ช่อง), $v (array ค่าเริ่มต้น), $bag (MessageBag ของฟอร์มนี้), $modules (โมดูลของคอร์ส)
    ห่อด้วย x-data="{ type: ... }" จากฟอร์มแม่ · ช่องเฉพาะชนิดบังคับกรอกเฉพาะเมื่อเลือกชนิดนั้น (:required)
--}}
<div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
    <div>
        <label class="tr-label" for="{{ $prefix }}_title">ชื่อบทเรียน</label>
        <input id="{{ $prefix }}_title" name="title" class="tr-input" maxlength="200" required value="{{ $v['title'] }}" placeholder="เช่น บทที่ 1 รับออเดอร์ให้ไว">
        @if($bag->has('title')) <div class="tr-error">{{ $bag->first('title') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_type">ชนิดบทเรียน</label>
        <select id="{{ $prefix }}_type" name="type" class="tr-select" x-model="type">
            @foreach(\App\Models\ClassroomLesson::TYPES as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" @selected($v['type'] === $typeKey)>{{ $typeLabel }}</option>
            @endforeach
        </select>
        @if($bag->has('type')) <div class="tr-error">{{ $bag->first('type') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_module">โมดูล</label>
        <select id="{{ $prefix }}_module" name="module_id" class="tr-select">
            <option value="">— ไม่อยู่ในโมดูล —</option>
            @foreach($modules as $mod)
                <option value="{{ $mod->id }}" @selected((string) $v['module_id'] === (string) $mod->id)>{{ $mod->title }}</option>
            @endforeach
        </select>
        @if($bag->has('module_id')) <div class="tr-error">{{ $bag->first('module_id') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_xp">XP เมื่อเรียนจบบทนี้</label>
        <input id="{{ $prefix }}_xp" name="xp_reward" type="number" min="0" max="1000" class="tr-input" value="{{ $v['xp_reward'] }}">
        @if($bag->has('xp_reward')) <div class="tr-error">{{ $bag->first('xp_reward') }}</div> @endif
    </div>
</div>

<div>
    <label class="tr-label" for="{{ $prefix }}_summary">สรุปสั้น (ไม่บังคับ)</label>
    <input id="{{ $prefix }}_summary" name="summary" class="tr-input" maxlength="500" value="{{ $v['summary'] }}" placeholder="บทนี้จะได้เรียนรู้อะไร 1–2 บรรทัด">
    @if($bag->has('summary')) <div class="tr-error">{{ $bag->first('summary') }}</div> @endif
</div>

{{-- วิดีโอ --}}
<div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]" x-show="type === 'video'" @if($v['type'] !== 'video') x-cloak @endif>
    <div>
        <label class="tr-label" for="{{ $prefix }}_youtube">ลิงก์ YouTube (วางลิงก์แบบไหนก็ได้)</label>
        <input id="{{ $prefix }}_youtube" name="youtube_url" class="tr-input" x-bind:required="type === 'video'" value="{{ $v['youtube_url'] }}" placeholder="https://youtu.be/xxxxxxxxxxx">
        <div class="tr-help">ใช้วิดีโอแบบ "ไม่เป็นสาธารณะ (unlisted)" ได้ · ระบบแยกรหัสวิดีโอให้เอง</div>
        @if($bag->has('youtube_url')) <div class="tr-error">{{ $bag->first('youtube_url') }}</div> @endif
    </div>
    <div>
        <label class="tr-label" for="{{ $prefix }}_duration">ความยาววิดีโอ (นาที:วินาที)</label>
        <input id="{{ $prefix }}_duration" name="duration" class="tr-input" x-bind:required="type === 'video'" value="{{ $v['duration'] }}" placeholder="5:30">
        <div class="tr-help">ใส่ให้ตรงกับความยาวจริง — ผู้เรียนต้องดูอย่างน้อย 90% ของค่านี้</div>
        @if($bag->has('duration')) <div class="tr-error">{{ $bag->first('duration') }}</div> @endif
    </div>
</div>

{{-- บทความ --}}
<div class="flex flex-col gap-3" x-show="type === 'article'" @if($v['type'] !== 'article') x-cloak @endif>
    <div>
        <label class="tr-label" for="{{ $prefix }}_content">เนื้อหาบทความ (Markdown)</label>
        <textarea id="{{ $prefix }}_content" name="content" class="tr-textarea text-sm" rows="10" maxlength="100000" x-bind:required="type === 'article'" style="font-family:ui-monospace, SFMono-Regular, Menlo, monospace" placeholder="## หัวข้อ&#10;&#10;เนื้อหา... ใช้ **ตัวหนา** - รายการ [ลิงก์](https://...)">{{ $v['content'] }}</textarea>
        <div class="tr-help">รองรับ Markdown · HTML ดิบจะแสดงเป็นข้อความ (ปลอดภัย)</div>
        @if($bag->has('content')) <div class="tr-error">{{ $bag->first('content') }}</div> @endif
    </div>
    <div class="max-w-[260px]">
        <label class="tr-label" for="{{ $prefix }}_minread">เวลาอ่านขั้นต่ำ (วินาที)</label>
        <input id="{{ $prefix }}_minread" name="min_read_seconds" type="number" min="0" max="7200" class="tr-input" value="{{ $v['min_read_seconds'] }}">
        <div class="tr-help">ผู้เรียนต้องเปิดอ่านครบเวลานี้จึงกด "อ่านจบแล้ว" ได้ (0 = ไม่จำกัด)</div>
        @if($bag->has('min_read_seconds')) <div class="tr-error">{{ $bag->first('min_read_seconds') }}</div> @endif
    </div>
</div>

{{-- แบบฝึกหัด --}}
<div class="max-w-[320px]" x-show="type === 'exercise'" @if($v['type'] !== 'exercise') x-cloak @endif>
    <label class="tr-label" for="{{ $prefix }}_pass">เกณฑ์ผ่าน (% ที่ตอบถูก)</label>
    <input id="{{ $prefix }}_pass" name="pass_percent" type="number" min="1" max="100" class="tr-input" x-bind:required="type === 'exercise'" value="{{ $v['pass_percent'] }}">
    <div class="tr-help">ทำซ้ำได้ไม่จำกัด · เพิ่มข้อแบบฝึกหัดได้หลังบันทึกบทนี้ (ปุ่ม "จัดการข้อแบบฝึกหัด")</div>
    @if($bag->has('pass_percent')) <div class="tr-error">{{ $bag->first('pass_percent') }}</div> @endif
</div>
