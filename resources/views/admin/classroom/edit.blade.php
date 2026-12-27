@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', ($course->isRoleTraining() ? 'แก้ไขคอร์ส'.$course->roleLabel() : 'แก้ไขหลักสูตร'))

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
<div class="min-w-0 space-y-4 md:space-y-5">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.index')" class="!mb-0" title="">
        <x-slot:title>{{ $course->title }}</x-slot:title>
        <x-slot:sub>{{ $courseKind }}</x-slot:sub>
            <a href="{{ route('admin.classroom.questions.index', $course) }}" class="tr-btn"><i class="fas fa-list-check"></i> คลังข้อสอบ</a>
            <a href="{{ route('admin.classroom.learners', $course) }}" class="tr-btn"><i class="fas fa-users"></i> ผู้เรียน</a>
            <a href="{{ route('admin.classroom.stats', $course) }}" class="tr-btn"><i class="fas fa-chart-simple"></i> สถิติ</a>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-card tr-card-body border-l-4 border-l-tr-danger">{{ $errors->first() }}</div>
    @endif

    {{-- ── ตั้งค่าคอร์ส ── --}}
    <form method="POST" action="{{ route('admin.classroom.courses.update', $course) }}" class="tr-card tr-card-body flex flex-col gap-3.5"
          x-data="{ version: {{ \Illuminate\Support\Js::from($versionNow) }}, original: {{ \Illuminate\Support\Js::from((string) $course->rules_version) }} }">
        @csrf
        @method('PUT')
        <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-sliders text-tr-gold-ink"></i> ตั้งค่า{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</h2>

        <div>
            <label class="tr-label" for="title">ชื่อ{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</label>
            <input id="title" name="title" class="tr-input" maxlength="150" required value="{{ old('title', $course->title) }}">
            @error('title') <div class="tr-error">{{ $message }}</div> @enderror
        </div>
        <div>
            <label class="tr-label" for="description">คำอธิบาย</label>
            <textarea id="description" name="description" class="tr-textarea" rows="3" maxlength="3000">{{ old('description', $course->description) }}</textarea>
            @error('description') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        @include('admin.classroom.partials.course-meta-fields', ['course' => $course, 'categories' => $categories])

        <h3 class="tr-label mt-1 text-sm text-tr-ink">
            {{ $roleTraining ? 'การสอบ' : 'ข้อสอบท้ายหลักสูตร (ไม่บังคับ)' }}
        </h3>
        @unless($roleTraining)
            <div class="tr-help" style="margin-top:-8px;">
                ใช้เมื่อมีข้อสอบท้ายหลักสูตรที่เปิดอยู่เท่านั้น — ตอนนี้มี {{ number_format($examQuestionCount) }} ข้อ
                {{ $examQuestionCount === 0 ? '(ไม่มีข้อสอบ = เรียนครบทุกบทก็จบหลักสูตร)' : '' }}
            </div>
        @endunless
        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
            @if($roleTraining)
                <div>
                    <label class="tr-label" for="rules_version">รุ่นกติกา</label>
                    <input id="rules_version" name="rules_version" class="tr-input" maxlength="20" required x-model="version">
                    <div class="tr-help">เปลี่ยนเมื่อกติกาตลาดเปลี่ยน — ผู้ผ่านรุ่นเก่าจะขึ้น "ควรทบทวน" (คะแนนไม่หาย)</div>
                    @error('rules_version') <div class="tr-error">{{ $message }}</div> @enderror
                </div>
            @endif
            <div>
                <label class="tr-label" for="question_count">จำนวนข้อที่สุ่มต่อการสอบ</label>
                <input id="question_count" name="question_count" type="number" min="1" max="100" class="tr-input" required value="{{ old('question_count', $course->question_count) }}">
                @error('question_count') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="pass_score">เกณฑ์ผ่าน (ตอบถูกอย่างน้อย)</label>
                <input id="pass_score" name="pass_score" type="number" min="1" max="100" class="tr-input" required value="{{ old('pass_score', $course->pass_score) }}">
                @error('pass_score') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            @if($roleTraining)
                <div>
                    <label class="tr-label" for="points_reward">คะแนนความประพฤติเมื่อผ่านครั้งแรก</label>
                    <input id="points_reward" name="points_reward" type="number" min="0" max="1000" class="tr-input" required value="{{ old('points_reward', $course->points_reward) }}">
                    @error('points_reward') <div class="tr-error">{{ $message }}</div> @enderror
                </div>
            @endif
            <div>
                <label class="tr-label" for="retry_cooldown_seconds">รอสอบใหม่อย่างน้อย (วินาที)</label>
                <input id="retry_cooldown_seconds" name="retry_cooldown_seconds" type="number" min="0" max="86400" class="tr-input" required value="{{ old('retry_cooldown_seconds', $course->retry_cooldown_seconds) }}">
                <div class="tr-help">ใส่ 0 = ไม่ต้องรอ · มากกว่า 0 = ไม่ผ่านซ้ำแล้วระบบให้รอนานขึ้นเอง กันการสุ่มเดา</div>
                @error('retry_cooldown_seconds') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <span class="tr-label">สถานะ{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</span>
                <label class="flex flex-wrap items-center gap-2 min-h-[44px] cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input class="w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked($courseActive)>
                    <span class="text-tr-ink font-semibold">{{ $roleTraining ? 'เปิดสอน (ปิดคอร์สอื่นของบทบาทนี้อัตโนมัติ)' : 'เปิดสอน' }}</span>
                </label>
            </div>
        </div>

        @if($roleTraining)
            <div x-show="version.trim() !== original" x-cloak class="tr-card tr-card-body border-l-4 border-l-tr-danger shadow-none py-3 px-3.5">
                <i class="fas fa-triangle-exclamation" aria-hidden="true"></i> กำลังเปลี่ยนรุ่นกติกาจาก <strong x-text="original"></strong> เป็น <strong x-text="version"></strong> —
                ผู้ผ่านการอบรม{{ $course->roleLabel() }} {{ number_format($certifiedCount) }} คนจะขึ้นว่า "ควรทบทวน" จนกว่าจะสอบผ่านรุ่นใหม่ (ป้ายและคะแนนเดิมยังอยู่)
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-2.5 justify-end">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึก{{ $roleTraining ? 'คอร์ส' : 'หลักสูตร' }}</button>
        </div>
    </form>

    {{-- ── โมดูล ── --}}
    <div class="tr-card tr-card-body flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2.5 justify-between">
            <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-layer-group text-tr-gold-ink"></i> โมดูล ({{ $moduleCount }})</h2>
            <span class="text-tr-muted text-xs">จัดกลุ่มบทเรียนเป็นบทใหญ่ · ลบโมดูลแล้วบทเรียนยังอยู่</span>
        </div>

        @forelse($modules as $mi => $mod)
            @php
                $modBag = $errors->getBag('module_'.$mod->id);
                $modEditing = $modBag->any();
                $modLessonCount = $course->lessons->where('module_id', $mod->id)->count();
                $modDeleteConfirm = 'ลบโมดูล "'.$mod->title.'" ? บทเรียน '.$modLessonCount.' บทในโมดูลนี้จะย้ายไป "ไม่อยู่ในโมดูล" (บทเรียนไม่หาย)';
            @endphp
            <div x-data="{ edit: {{ $modEditing ? 'true' : 'false' }} }" class="border border-tr-border bg-tr-sunken py-2.5 px-3 rounded-xl flex flex-col gap-2.5">
                <div class="flex flex-wrap items-center gap-2.5 justify-between">
                    <div class="flex flex-wrap items-center gap-2 flex-1 min-w-[200px]">
                        <div class="flex flex-col gap-1">
                            <form method="POST" action="{{ route('admin.classroom.modules.move', $mod) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button type="submit" class="tr-btn tr-btn-sm w-8 h-7" aria-label="เลื่อนโมดูลขึ้น" @disabled($mi === 0)><i class="fas fa-chevron-up"></i></button>
                            </form>
                            <form method="POST" action="{{ route('admin.classroom.modules.move', $mod) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button type="submit" class="tr-btn tr-btn-sm w-8 h-7" aria-label="เลื่อนโมดูลลง" @disabled($mi === $moduleCount - 1)><i class="fas fa-chevron-down"></i></button>
                            </form>
                        </div>
                        <div class="min-w-0">
                            <div class="text-tr-muted text-xs">โมดูลที่ {{ $mi + 1 }} · {{ number_format($modLessonCount) }} บท</div>
                            <div class="font-bold text-tr-ink">{{ $mod->title }}</div>
                            @if($mod->description)
                                <div class="text-tr-muted text-xs">{{ $mod->description }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = !edit"><i class="fas fa-pen"></i> เปลี่ยนชื่อ</button>
                        <form method="POST" action="{{ route('admin.classroom.modules.destroy', $mod) }}"
                              data-confirm="{{ $modDeleteConfirm }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash"></i> ลบ</button>
                        </form>
                    </div>
                </div>
                <form x-show="edit" x-cloak method="POST" action="{{ route('admin.classroom.modules.update', $mod) }}" class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))] items-end">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="tr-label">ชื่อโมดูล</label>
                        <input name="title" class="tr-input" maxlength="200" required value="{{ $modEditing ? old('title') : $mod->title }}">
                        @if($modBag->has('title')) <div class="tr-error">{{ $modBag->first('title') }}</div> @endif
                    </div>
                    <div>
                        <label class="tr-label">คำอธิบาย (ไม่บังคับ)</label>
                        <input name="description" class="tr-input" maxlength="1000" value="{{ $modEditing ? old('description') : $mod->description }}">
                        @if($modBag->has('description')) <div class="tr-error">{{ $modBag->first('description') }}</div> @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2.5 justify-end">
                        <button type="button" class="tr-btn tr-btn-sm" x-on:click="edit = false">ยกเลิก</button>
                        <button type="submit" class="tr-btn tr-btn-primary tr-btn-sm"><i class="fas fa-floppy-disk"></i> บันทึก</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="text-tr-muted m-0">ยังไม่มีโมดูล — ไม่ใช้โมดูลก็ได้ บทเรียนจะเรียงต่อกันเป็นรายการเดียว</p>
        @endforelse

        <form method="POST" action="{{ route('admin.classroom.modules.store', $course) }}" class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))] items-end">
            @csrf
            <div>
                <label class="tr-label" for="new_module_title">เพิ่มโมดูลใหม่</label>
                <input id="new_module_title" name="title" class="tr-input" maxlength="200" required value="{{ $newModuleErrors->any() ? old('title') : '' }}" placeholder="เช่น บทที่ 1 พื้นฐาน">
                @if($newModuleErrors->has('title')) <div class="tr-error">{{ $newModuleErrors->first('title') }}</div> @endif
            </div>
            <div>
                <label class="tr-label" for="new_module_desc">คำอธิบาย (ไม่บังคับ)</label>
                <input id="new_module_desc" name="description" class="tr-input" maxlength="1000" value="{{ $newModuleErrors->any() ? old('description') : '' }}">
                @if($newModuleErrors->has('description')) <div class="tr-error">{{ $newModuleErrors->first('description') }}</div> @endif
            </div>
            <div class="flex flex-wrap items-center gap-2.5 justify-end">
                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-plus"></i> เพิ่มโมดูล</button>
            </div>
        </form>
    </div>

    {{-- ── บทเรียน ── --}}
    <div class="tr-card tr-card-body flex flex-col gap-3">
        <div class="flex flex-wrap items-center gap-2.5 justify-between">
            <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-circle-play text-tr-gold-ink"></i> บทเรียน ({{ $lessonCount }})</h2>
            <span class="text-tr-muted text-xs">ผู้เรียนต้องจบทุกบทที่ "เปิด" (วิดีโอดูอย่างน้อย 90% · บทความอ่านครบเวลา · แบบฝึกหัดทำผ่าน)</span>
        </div>

        @if($lessonCount === 0)
            <p class="text-tr-muted m-0">ยังไม่มีบทเรียน — เพิ่มบทแรกด้านล่าง</p>
        @else
            @php $number = 0; @endphp
            @foreach($groups as $group)
                @if($moduleCount > 0)
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <span class="tr-pill {{ $group['module'] ? 'is-info' : '' }}">{{ $group['module'] ? $group['module']->title : 'ไม่อยู่ในโมดูล' }}</span>
                        <span class="text-tr-muted text-xs">{{ $group['lessons']->count() }} บท</span>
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
                    <p class="text-tr-muted ml-1 text-sm">ยังไม่มีบทเรียนในโมดูลนี้</p>
                @endforelse
            @endforeach
        @endif
    </div>

    {{-- ── เพิ่มบทเรียน ── --}}
    <form method="POST" action="{{ route('admin.classroom.lessons.store', $course) }}" class="tr-card tr-card-body flex flex-col gap-3"
          x-data="{ type: {{ \Illuminate\Support\Js::from($newLessonType) }} }">
        @csrf
        <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-plus text-tr-gold-ink"></i> เพิ่มบทเรียน</h2>
        @include('admin.classroom.partials.lesson-fields', ['prefix' => 'new', 'v' => $newLessonValues, 'bag' => $newLessonErrors, 'modules' => $modules])
        <input type="hidden" name="is_active" value="1">
        <div class="flex flex-wrap items-center gap-2.5 justify-end">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus"></i> เพิ่มบทเรียน</button>
        </div>
    </form>

    {{-- ── ลบหลักสูตร (เฉพาะหลักสูตรทั่วไป) ── --}}
    @unless($roleTraining)
        <div class="tr-card tr-card-body flex flex-col gap-2.5">
            <h2 class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink"><i class="fas fa-triangle-exclamation text-tr-danger"></i> ลบหลักสูตร</h2>
            @if($issuedCertificates > 0)
                <p class="text-tr-muted m-0 text-sm">
                    หลักสูตรนี้ออกใบประกาศไปแล้ว {{ number_format($issuedCertificates) }} ใบ จึงลบไม่ได้ — ถ้าไม่ใช้แล้วให้ปิดหลักสูตร (เอาติ๊ก "เปิดสอน" ออก) ใบประกาศเดิมยังตรวจสอบได้
                </p>
            @else
                @php $courseDeleteConfirm = 'ลบหลักสูตร "'.$course->title.'" ถาวร? โมดูล บทเรียน ข้อสอบ และความคืบหน้าของผู้เรียนทั้งหมดจะหายด้วย ย้อนกลับไม่ได้'; @endphp
                <p class="text-tr-muted m-0 text-sm">ลบแล้วโมดูล บทเรียน ข้อสอบ และความคืบหน้าของผู้เรียนหายทั้งหมด ย้อนกลับไม่ได้ — ถ้าแค่ไม่อยากให้เห็น ให้ปิดหลักสูตรแทน</p>
                <form method="POST" action="{{ route('admin.classroom.courses.destroy', $course) }}" class="flex flex-wrap items-center gap-2.5 justify-end"
                      x-data data-confirm="{{ $courseDeleteConfirm }}" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash"></i> ลบหลักสูตรนี้</button>
                </form>
            @endif
        </div>
    @endunless
</div>
@endsection
