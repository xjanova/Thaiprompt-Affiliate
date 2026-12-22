@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', ($course->isRoleTraining() ? 'แก้ไขคอร์ส'.$course->roleLabel() : 'แก้ไขหลักสูตร'))

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: แก้ไขคอร์ส + โมดูล + บทเรียน (หลังบ้านห้องเรียน)
     ข้อมูลจาก Admin\ClassroomAdminController@editCourse:
       $course (ClassroomCourse + lessons (+exercise_questions_count) เรียงตาม sort_order, modules, category),
       $completedByLesson (lesson_id → จำนวนคนเรียนจบ), $certifiedCount (ผู้ผ่านการอบรมของบทบาท / ใบประกาศของหลักสูตรทั่วไป),
       $categories, $examQuestionCount (ข้อสอบท้ายคอร์สที่เปิด)
     error bag: default (คอร์ส) · module / module_{id} (โมดูล) · lesson (เพิ่มบท) · lesson_{id} (แก้บท)
     บทบาทของคอร์สแก้ไม่ได้ · คอร์สอบรมตามบทบาทลบไม่ได้ · หลักสูตรทั่วไปลบได้เมื่อยังไม่เคยออกใบประกาศ
     ════════════════════════════════════════════════════════════ --}}
@php
    $roleTraining = $course->isRoleTraining();
    $courseKind = $roleTraining ? 'คอร์ส'.$course->roleLabel() : 'หลักสูตรทั่วไป';
    $newLessonErrors = $errors->getBag('lesson');
    $newModuleErrors = $errors->getBag('module');
    $lessonCount = $course->lessons->count();
    $modules = $course->modules;
    $moduleCount = $modules->count();
    $versionNow = (string) old('rules_version', $course->rules_version);
    $courseActive = (bool) old('is_active', $course->is_active);

    // จัดกลุ่มบทเรียนตามโมดูล (ลำดับโมดูล → ลำดับบท) + กลุ่ม "ไม่อยู่ในโมดูล" ท้ายสุด — ตรงกับที่ผู้เรียนเห็น
    $moduleIds = $modules->pluck('id')->map(fn ($id) => (int) $id)->all();
    $groups = [];
    foreach ($modules as $mod) {
        $groups[] = ['module' => $mod, 'lessons' => $course->lessons->filter(fn ($l) => (int) $l->module_id === (int) $mod->id)->values()];
    }
    $loose = $course->lessons->filter(fn ($l) => $l->module_id === null || ! in_array((int) $l->module_id, $moduleIds, true))->values();
    if ($loose->isNotEmpty() || $moduleCount === 0) {
        $groups[] = ['module' => null, 'lessons' => $loose];
    }

    $newLessonType = (string) ($newLessonErrors->any() ? old('type', 'video') : 'video');
    $newLessonValues = [
        'title' => $newLessonErrors->any() ? old('title') : '',
        'type' => $newLessonType,
        'module_id' => $newLessonErrors->any() ? old('module_id') : ($moduleCount > 0 ? $modules->last()->id : ''),
        'summary' => $newLessonErrors->any() ? old('summary') : '',
        'xp_reward' => $newLessonErrors->any() ? old('xp_reward') : 10,
        'youtube_url' => $newLessonErrors->any() ? old('youtube_url') : '',
        'duration' => $newLessonErrors->any() ? old('duration') : '',
        'content' => $newLessonErrors->any() ? old('content') : '',
        'min_read_seconds' => $newLessonErrors->any() ? old('min_read_seconds') : 60,
        'pass_percent' => $newLessonErrors->any() ? old('pass_percent') : 60,
    ];
    $issuedCertificates = $roleTraining ? 0 : $certifiedCount;
@endphp
<div class="ac-scope">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · {{ $courseKind }}</div>
            <h1 class="ac-h1">{{ $course->title }}</h1>
        </div>
        <div class="ac-row">
            <a href="{{ route('admin.classroom.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ทุกคอร์ส</a>
            <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-list-check"></i> คลังข้อสอบ</a>
            <a href="{{ route('admin.classroom.learners', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-users"></i> ผู้เรียน</a>
            <a href="{{ route('admin.classroom.stats', $course) }}" class="tp-btn tp-btn-sm"><i class="fas fa-chart-simple"></i> สถิติ</a>
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card ac-flash">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="tp-card ac-flash-bad">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="tp-card ac-flash-bad">{{ $errors->first() }}</div>
    @endif

    {{-- ── ตั้งค่าคอร์ส ── --}}
    <form method="POST" action="{{ route('admin.classroom.courses.update', $course) }}" class="tp-card" style="display:flex; flex-direction:column; gap:14px;"
          x-data="{ version: {{ \Illuminate\Support\Js::from($versionNow) }}, original: {{ \Illuminate\Support\Js::from((string) $course->rules_version) }} }">
        @csrf
        @method('PUT')
        <h2 class="ac-h2"><i class="fas fa-sliders" style="color:var(--deep1);"></i> ตั้งค่า{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</h2>

        <div>
            <label class="ac-label" for="title">ชื่อ{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</label>
            <input id="title" name="title" class="tp-input" maxlength="150" required value="{{ old('title', $course->title) }}">
            @error('title') <div class="ac-error">{{ $message }}</div> @enderror
        </div>
        <div>
            <label class="ac-label" for="description">คำอธิบาย</label>
            <textarea id="description" name="description" class="tp-input" rows="3" maxlength="3000">{{ old('description', $course->description) }}</textarea>
            @error('description') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        @include('admin.classroom.partials.course-meta-fields', ['course' => $course, 'categories' => $categories])

        <h3 class="ac-label" style="margin:4px 0 0; font-size:.85rem; color:var(--ink);">
            {{ $roleTraining ? 'การสอบ' : 'ข้อสอบท้ายหลักสูตร (ไม่บังคับ)' }}
        </h3>
        @unless($roleTraining)
            <div class="ac-help" style="margin-top:-8px;">
                ใช้เมื่อมีข้อสอบท้ายหลักสูตรที่เปิดอยู่เท่านั้น — ตอนนี้มี {{ number_format($examQuestionCount) }} ข้อ
                {{ $examQuestionCount === 0 ? '(ไม่มีข้อสอบ = เรียนครบทุกบทก็จบหลักสูตร)' : '' }}
            </div>
        @endunless
        <div class="ac-form-grid">
            @if($roleTraining)
                <div>
                    <label class="ac-label" for="rules_version">รุ่นกติกา</label>
                    <input id="rules_version" name="rules_version" class="tp-input" maxlength="20" required x-model="version">
                    <div class="ac-help">เปลี่ยนเมื่อกติกาตลาดเปลี่ยน — ผู้ผ่านรุ่นเก่าจะขึ้น "ควรทบทวน" (คะแนนไม่หาย)</div>
                    @error('rules_version') <div class="ac-error">{{ $message }}</div> @enderror
                </div>
            @endif
            <div>
                <label class="ac-label" for="question_count">จำนวนข้อที่สุ่มต่อการสอบ</label>
                <input id="question_count" name="question_count" type="number" min="1" max="100" class="tp-input" required value="{{ old('question_count', $course->question_count) }}">
                @error('question_count') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="pass_score">เกณฑ์ผ่าน (ตอบถูกอย่างน้อย)</label>
                <input id="pass_score" name="pass_score" type="number" min="1" max="100" class="tp-input" required value="{{ old('pass_score', $course->pass_score) }}">
                @error('pass_score') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            @if($roleTraining)
                <div>
                    <label class="ac-label" for="points_reward">คะแนนความประพฤติเมื่อผ่านครั้งแรก</label>
                    <input id="points_reward" name="points_reward" type="number" min="0" max="1000" class="tp-input" required value="{{ old('points_reward', $course->points_reward) }}">
                    @error('points_reward') <div class="ac-error">{{ $message }}</div> @enderror
                </div>
            @endif
            <div>
                <label class="ac-label" for="retry_cooldown_seconds">รอสอบใหม่หลังไม่ผ่าน (วินาที)</label>
                <input id="retry_cooldown_seconds" name="retry_cooldown_seconds" type="number" min="0" max="86400" class="tp-input" required value="{{ old('retry_cooldown_seconds', $course->retry_cooldown_seconds) }}">
                @error('retry_cooldown_seconds') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <span class="ac-label">สถานะ{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</span>
                <label class="ac-row" style="gap:8px; min-height:44px; cursor:pointer;">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" @checked($courseActive) style="width:18px; height:18px;">
                    <span style="color:var(--ink); font-weight:600;">{{ $roleTraining ? 'เปิดสอน (ปิดคอร์สอื่นของบทบาทนี้อัตโนมัติ)' : 'เปิดสอน' }}</span>
                </label>
            </div>
        </div>

        @if($roleTraining)
            <div x-show="version.trim() !== original" x-cloak class="tp-card ac-flash-bad" style="box-shadow:none; padding:12px 14px;">
                ⚠️ กำลังเปลี่ยนรุ่นกติกาจาก <strong x-text="original"></strong> เป็น <strong x-text="version"></strong> —
                ผู้ผ่านการอบรม{{ $course->roleLabel() }} {{ number_format($certifiedCount) }} คนจะขึ้นว่า "ควรทบทวน" จนกว่าจะสอบผ่านรุ่นใหม่ (ป้ายและคะแนนเดิมยังอยู่)
            </div>
        @endif

        <div class="ac-row" style="justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึก{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</button>
        </div>
    </form>

    {{-- ── โมดูล ── --}}
    <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
        <div class="ac-row ac-between">
            <h2 class="ac-h2"><i class="fas fa-layer-group" style="color:var(--deep1);"></i> โมดูล ({{ $moduleCount }})</h2>
            <span class="tp-muted" style="font-size:.78rem;">จัดกลุ่มบทเรียนเป็นบทใหญ่ · ลบโมดูลแล้วบทเรียนยังอยู่</span>
        </div>

        @forelse($modules as $mi => $mod)
            @php
                $modBag = $errors->getBag('module_'.$mod->id);
                $modEditing = $modBag->any();
                $modLessonCount = $course->lessons->where('module_id', $mod->id)->count();
                $modDeleteConfirm = 'ลบโมดูล "'.$mod->title.'" ? บทเรียน '.$modLessonCount.' บทในโมดูลนี้จะย้ายไป "ไม่อยู่ในโมดูล" (บทเรียนไม่หาย)';
            @endphp
            <div x-data="{ edit: {{ $modEditing ? 'true' : 'false' }} }" class="tp-inset-sm" style="padding:10px 12px; border-radius:16px; display:flex; flex-direction:column; gap:10px;">
                <div class="ac-row ac-between">
                    <div class="ac-row" style="gap:8px; flex:1; min-width:200px;">
                        <div class="ac-order">
                            <form method="POST" action="{{ route('admin.classroom.modules.move', $mod) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button type="submit" class="tp-icon-btn" style="width:32px; height:28px;" aria-label="เลื่อนโมดูลขึ้น" @disabled($mi === 0)><i class="fas fa-chevron-up"></i></button>
                            </form>
                            <form method="POST" action="{{ route('admin.classroom.modules.move', $mod) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" class="tp-icon-btn" style="width:32px; height:28px;" aria-label="เลื่อนโมดูลลง" @disabled($mi === $moduleCount - 1)><i class="fas fa-chevron-down"></i></button>
                            </form>
                        </div>
                        <div style="min-width:0;">
                            <div class="tp-muted" style="font-size:.75rem;">โมดูลที่ {{ $mi + 1 }} · {{ number_format($modLessonCount) }} บท</div>
                            <div style="font-weight:700; color:var(--ink);">{{ $mod->title }}</div>
                            @if($mod->description)
                                <div class="tp-muted" style="font-size:.78rem;">{{ $mod->description }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="ac-row" style="gap:6px;">
                        <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> เปลี่ยนชื่อ</button>
                        <form method="POST" action="{{ route('admin.classroom.modules.destroy', $mod) }}"
                              x-on:submit="if (!confirm({{ \Illuminate\Support\Js::from($modDeleteConfirm) }})) $event.preventDefault()">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>
                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.modules.update', $mod) }}" class="ac-form-grid" style="align-items:end;">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="ac-label">ชื่อโมดูล</label>
                        <input name="title" class="tp-input" maxlength="200" required value="{{ $modEditing ? old('title') : $mod->title }}">
                        @if($modBag->has('title')) <div class="ac-error">{{ $modBag->first('title') }}</div> @endif
                    </div>
                    <div>
                        <label class="ac-label">คำอธิบาย (ไม่บังคับ)</label>
                        <input name="description" class="tp-input" maxlength="1000" value="{{ $modEditing ? old('description') : $mod->description }}">
                        @if($modBag->has('description')) <div class="ac-error">{{ $modBag->first('description') }}</div> @endif
                    </div>
                    <div class="ac-row" style="justify-content:flex-end;">
                        <button type="button" class="tp-btn tp-btn-sm" x-on:click="edit = false">ยกเลิก</button>
                        <button type="submit" class="tp-btn tp-btn-primary tp-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึก</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="tp-muted" style="margin:0;">ยังไม่มีโมดูล — ไม่ใช้โมดูลก็ได้ บทเรียนจะเรียงต่อกันเป็นรายการเดียว</p>
        @endforelse

        <form method="POST" action="{{ route('admin.classroom.modules.store', $course) }}" class="ac-form-grid" style="align-items:end;">
            @csrf
            <div>
                <label class="ac-label" for="new_module_title">เพิ่มโมดูลใหม่</label>
                <input id="new_module_title" name="title" class="tp-input" maxlength="200" required value="{{ $newModuleErrors->any() ? old('title') : '' }}" placeholder="เช่น บทที่ 1 พื้นฐาน">
                @if($newModuleErrors->has('title')) <div class="ac-error">{{ $newModuleErrors->first('title') }}</div> @endif
            </div>
            <div>
                <label class="ac-label" for="new_module_desc">คำอธิบาย (ไม่บังคับ)</label>
                <input id="new_module_desc" name="description" class="tp-input" maxlength="1000" value="{{ $newModuleErrors->any() ? old('description') : '' }}">
                @if($newModuleErrors->has('description')) <div class="ac-error">{{ $newModuleErrors->first('description') }}</div> @endif
            </div>
            <div class="ac-row" style="justify-content:flex-end;">
                <button type="submit" class="tp-btn tp-btn-sm"><i class="fas fa-plus"></i> เพิ่มโมดูล</button>
            </div>
        </form>
    </div>

    {{-- ── บทเรียน ── --}}
    <div class="tp-card" style="display:flex; flex-direction:column; gap:12px;">
        <div class="ac-row ac-between">
            <h2 class="ac-h2"><i class="fas fa-circle-play" style="color:var(--deep1);"></i> บทเรียน ({{ $lessonCount }})</h2>
            <span class="tp-muted" style="font-size:.78rem;">ผู้เรียนต้องจบทุกบทที่ "เปิด" (วิดีโอดูอย่างน้อย 90% · บทความอ่านครบเวลา · แบบฝึกหัดทำผ่าน)</span>
        </div>

        @if($lessonCount === 0)
            <p class="tp-muted" style="margin:0;">ยังไม่มีบทเรียน — เพิ่มบทแรกด้านล่าง</p>
        @else
            @php $number = 0; @endphp
            @foreach($groups as $group)
                @if($moduleCount > 0)
                    <div class="ac-row" style="gap:8px; margin-top:4px;">
                        <span class="tp-pill {{ $group['module'] ? 'ac-pill-navy' : 'ac-pill-off' }}">{{ $group['module'] ? $group['module']->title : 'ไม่อยู่ในโมดูล' }}</span>
                        <span class="tp-muted" style="font-size:.75rem;">{{ $group['lessons']->count() }} บท</span>
                    </div>
                @endif
                @forelse($group['lessons'] as $gi => $lesson)
                    @php $number++; @endphp
                    @include('admin.classroom.partials.lesson-row', [
                        'lesson' => $lesson,
                        'number' => $number,
                        'isFirst' => $gi === 0,
                        'isLast' => $gi === $group['lessons']->count() - 1,
                        'course' => $course,
                        'modules' => $modules,
                        'completedByLesson' => $completedByLesson,
                    ])
                @empty
                    <p class="tp-muted" style="margin:0 0 0 4px; font-size:.8rem;">ยังไม่มีบทเรียนในโมดูลนี้</p>
                @endforelse
            @endforeach
        @endif
    </div>

    {{-- ── เพิ่มบทเรียน ── --}}
    <form method="POST" action="{{ route('admin.classroom.lessons.store', $course) }}" class="tp-card" style="display:flex; flex-direction:column; gap:12px;"
          x-data="{ type: {{ \Illuminate\Support\Js::from($newLessonType) }} }">
        @csrf
        <h2 class="ac-h2"><i class="fas fa-plus" style="color:var(--deep1);"></i> เพิ่มบทเรียน</h2>
        @include('admin.classroom.partials.lesson-fields', ['prefix' => 'new', 'v' => $newLessonValues, 'bag' => $newLessonErrors, 'modules' => $modules])
        <input type="hidden" name="is_active" value="1">
        <div class="ac-row" style="justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> เพิ่มบทเรียน</button>
        </div>
    </form>

    {{-- ── ลบหลักสูตร (เฉพาะหลักสูตรทั่วไป) ── --}}
    @unless($roleTraining)
        <div class="tp-card" style="display:flex; flex-direction:column; gap:10px;">
            <h2 class="ac-h2"><i class="fas fa-triangle-exclamation" style="color:var(--tr-danger);"></i> ลบหลักสูตร</h2>
            @if($issuedCertificates > 0)
                <p class="tp-muted" style="margin:0; font-size:.85rem;">
                    หลักสูตรนี้ออกใบประกาศไปแล้ว {{ number_format($issuedCertificates) }} ใบ จึงลบไม่ได้ — ถ้าไม่ใช้แล้วให้ปิดหลักสูตร (เอาติ๊ก "เปิดสอน" ออก) ใบประกาศเดิมยังตรวจสอบได้
                </p>
            @else
                @php $courseDeleteConfirm = 'ลบหลักสูตร "'.$course->title.'" ถาวร? โมดูล บทเรียน ข้อสอบ และความคืบหน้าของผู้เรียนทั้งหมดจะหายด้วย ย้อนกลับไม่ได้'; @endphp
                <p class="tp-muted" style="margin:0; font-size:.85rem;">ลบแล้วโมดูล บทเรียน ข้อสอบ และความคืบหน้าของผู้เรียนหายทั้งหมด ย้อนกลับไม่ได้ — ถ้าแค่ไม่อยากให้เห็น ให้ปิดหลักสูตรแทน</p>
                <form method="POST" action="{{ route('admin.classroom.courses.destroy', $course) }}" class="ac-row" style="justify-content:flex-end;"
                      x-data x-on:submit="if (!confirm({{ \Illuminate\Support\Js::from($courseDeleteConfirm) }})) $event.preventDefault()">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tp-btn tp-btn-sm ac-danger"><i class="fas fa-trash"></i> ลบหลักสูตรนี้</button>
                </form>
            @endif
        </div>
    @endunless
</div>
@endsection
