@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $badge->exists ? 'แก้ไขตราสัญลักษณ์' : 'เพิ่มตราสัญลักษณ์')

@push('styles')
    @include('admin.classroom.partials.styles')
@endpush

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: เพิ่ม/แก้ไขตราสัญลักษณ์ห้องเรียน (หลังบ้าน)
     ข้อมูลจาก Admin\Classroom\ClassroomBadgeController@create / edit: $badge, $courses, $awardedCount (เฉพาะแก้ไข)
     กติกา "เรียนจบหลักสูตรที่เลือก" ต้องเลือกหลักสูตร · กติกาอื่นใช้จำนวน N
     ════════════════════════════════════════════════════════════ --}}
@php
    $ruleNow = (string) old('rule', $badge->rule);
    $colorNow = (string) old('color', $badge->color);
    $courseNow = (string) old('course_id', $badge->course_id);
    $badgeActive = (bool) old('is_active', $badge->is_active ?? true);
    $action = $badge->exists ? route('admin.classroom.badges.update', $badge) : route('admin.classroom.badges.store');
    $colorLabels = ['amber' => 'เหลืองอำพัน', 'teal' => 'เขียวน้ำทะเล', 'violet' => 'ม่วง', 'rose' => 'ชมพูแดง', 'sky' => 'ฟ้า', 'emerald' => 'เขียวมรกต'];
@endphp
<div class="ac-scope" style="">
    <div class="ac-row ac-between">
        <div style="flex:1; min-width:240px;">
            <div class="ac-eyebrow">หลังบ้าน · ห้องเรียน · ตราสัญลักษณ์</div>
            <h1 class="ac-h1">{{ $badge->exists ? 'แก้ไขตรา "'.$badge->name.'"' : 'เพิ่มตราสัญลักษณ์' }}</h1>
            @if($badge->exists)
                <p class="tp-muted" style="margin:6px 0 0; font-size:.85rem;">ได้รับแล้ว {{ number_format($awardedCount ?? 0) }} คน · แก้กติกาแล้วผู้ที่ได้ไปแล้วยังเก็บตราไว้</p>
            @endif
        </div>
        <a href="{{ route('admin.classroom.badges.index') }}" class="tp-btn tp-btn-sm"><i class="fas fa-arrow-left"></i> ตราทั้งหมด</a>
    </div>

    @if($errors->any())
        <div class="tp-card ac-flash-bad">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $action }}" class="tp-card" style="display:flex; flex-direction:column; gap:14px;"
          x-data="{ rule: {{ \Illuminate\Support\Js::from($ruleNow) }} }">
        @csrf
        @if($badge->exists)
            @method('PUT')
        @endif

        <div class="ac-form-grid">
            <div>
                <label class="ac-label" for="name">ชื่อตรา</label>
                <input id="name" name="name" class="tp-input" maxlength="100" required value="{{ old('name', $badge->name) }}" placeholder="เช่น นักเรียนขยัน">
                @error('name') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="key">รหัสตรา (key)</label>
                <input id="key" name="key" class="tp-input" maxlength="60" required pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('key', $badge->key) }}" placeholder="ten-lessons">
                <div class="ac-help">a-z ตัวเลข และขีด (-) · ห้ามซ้ำ</div>
                @error('key') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="icon">ไอคอน (อีโมจิ)</label>
                <input id="icon" name="icon" class="tp-input" maxlength="16" required value="{{ old('icon', $badge->icon) }}" placeholder="🏅">
                @error('icon') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="color">สี</label>
                <select id="color" name="color" class="tp-input">
                    @foreach(\App\Models\ClassroomBadge::COLORS as $color)
                        <option value="{{ $color }}" @selected($colorNow === $color)>{{ $colorLabels[$color] ?? $color }}</option>
                    @endforeach
                </select>
                @error('color') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <div>
            <label class="ac-label" for="description">คำอธิบาย (ไม่บังคับ)</label>
            <input id="description" name="description" class="tp-input" maxlength="255" value="{{ old('description', $badge->description) }}" placeholder="เช่น เรียนจบครบ 10 บท">
            @error('description') <div class="ac-error">{{ $message }}</div> @enderror
        </div>

        <div class="ac-form-grid">
            <div>
                <label class="ac-label" for="rule">กติกาการได้รับ</label>
                <select id="rule" name="rule" class="tp-input" x-model="rule">
                    @foreach(\App\Models\ClassroomBadge::RULES as $ruleKey => $ruleLabel)
                        <option value="{{ $ruleKey }}" @selected($ruleNow === $ruleKey)>{{ $ruleLabel }}</option>
                    @endforeach
                </select>
                @error('rule') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div x-show="rule !== '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" @if($ruleNow === \App\Models\ClassroomBadge::RULE_COURSE) x-cloak @endif>
                <label class="ac-label" for="threshold">จำนวน (N)</label>
                <input id="threshold" name="threshold" type="number" min="1" max="1000000" class="tp-input" x-bind:required="rule !== '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" value="{{ old('threshold', $badge->threshold ?? 1) }}">
                @error('threshold') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div x-show="rule === '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" @if($ruleNow !== \App\Models\ClassroomBadge::RULE_COURSE) x-cloak @endif>
                <label class="ac-label" for="course_id">หลักสูตร</label>
                <select id="course_id" name="course_id" class="tp-input" x-bind:required="rule === '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'">
                    <option value="">— เลือกหลักสูตร —</option>
                    @foreach($courses as $c)
                        <option value="{{ $c->id }}" @selected($courseNow === (string) $c->id)>{{ $c->title }} ({{ $c->roleLabel() }})</option>
                    @endforeach
                </select>
                @error('course_id') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="xp_reward">XP เมื่อได้รับตรา</label>
                <input id="xp_reward" name="xp_reward" type="number" min="0" max="1000" class="tp-input" required value="{{ old('xp_reward', $badge->xp_reward ?? 0) }}">
                <div class="ac-help">แต้มประสบการณ์ ไม่ใช่เงิน</div>
                @error('xp_reward') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="ac-label" for="sort_order">ลำดับ</label>
                <input id="sort_order" name="sort_order" type="number" min="0" max="9999" class="tp-input" value="{{ old('sort_order', $badge->sort_order ?? 0) }}">
                @error('sort_order') <div class="ac-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <label class="ac-row" style="gap:8px; cursor:pointer;">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked($badgeActive) style="width:18px; height:18px;">
            <span style="color:var(--ink); font-weight:600;">เปิดใช้ (ผู้เรียนได้รับตรานี้ได้)</span>
        </label>

        <div class="ac-row" style="justify-content:flex-end;">
            <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกตรา</button>
        </div>
    </form>
</div>
@endsection
