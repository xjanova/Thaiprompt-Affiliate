@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $badge->exists ? 'แก้ไขตราสัญลักษณ์' : 'เพิ่มตราสัญลักษณ์')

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
<div class="min-w-0 space-y-4 md:space-y-5" style="">
    <x-royal.page-header icon="fa-graduation-cap" :back="route('admin.classroom.badges.index')" class="!mb-0" title="">
        <x-slot:title>{{ $badge->exists ? 'แก้ไขตรา "'.$badge->name.'"' : 'เพิ่มตราสัญลักษณ์' }}</x-slot:title>
        <x-slot:sub>@if($badge->exists)
                ได้รับแล้ว {{ number_format($awardedCount ?? 0) }} คน · แก้กติกาแล้วผู้ที่ได้ไปแล้วยังเก็บตราไว้
            @endif</x-slot:sub>
    </x-royal.page-header>

    @if($errors->any())
        <div class="tr-card tr-card-body border-l-4 border-l-tr-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ $action }}" class="min-w-0"
          x-data="{ rule: {{ \Illuminate\Support\Js::from($ruleNow) }} }">
        @csrf
        @if($badge->exists)
            @method('PUT')
        @endif
        <section class="tr-card">
        <x-royal.section :title="'ตราสัญลักษณ์'" icon="fa-medal">
        <div class="flex flex-col gap-3.5">

        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
            <div>
                <label class="tr-label" for="name">ชื่อตรา</label>
                <input id="name" name="name" class="tr-input" maxlength="100" required value="{{ old('name', $badge->name) }}" placeholder="เช่น นักเรียนขยัน">
                @error('name') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="key">รหัสตรา (key)</label>
                <input id="key" name="key" class="tr-input" maxlength="60" required pattern="[a-z0-9]+(-[a-z0-9]+)*" value="{{ old('key', $badge->key) }}" placeholder="ten-lessons">
                <div class="tr-help">a-z ตัวเลข และขีด (-) · ห้ามซ้ำ</div>
                @error('key') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="icon">ไอคอน (อีโมจิ)</label>
                <input id="icon" name="icon" class="tr-input" maxlength="16" required value="{{ old('icon', $badge->icon) }}" placeholder="🏅">
                @error('icon') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="color">สี</label>
                <select id="color" name="color" class="tr-select">
                    @foreach(\App\Models\ClassroomBadge::COLORS as $color)
                        <option value="{{ $color }}" @selected($colorNow === $color)>{{ $colorLabels[$color] ?? $color }}</option>
                    @endforeach
                </select>
                @error('color') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <div>
            <label class="tr-label" for="description">คำอธิบาย (ไม่บังคับ)</label>
            <input id="description" name="description" class="tr-input" maxlength="255" value="{{ old('description', $badge->description) }}" placeholder="เช่น เรียนจบครบ 10 บท">
            @error('description') <div class="tr-error">{{ $message }}</div> @enderror
        </div>

        <div class="grid gap-3.5 grid-cols-[repeat(auto-fit,minmax(min(100%,200px),1fr))]">
            <div>
                <label class="tr-label" for="rule">กติกาการได้รับ</label>
                <select id="rule" name="rule" class="tr-select" x-model="rule">
                    @foreach(\App\Models\ClassroomBadge::RULES as $ruleKey => $ruleLabel)
                        <option value="{{ $ruleKey }}" @selected($ruleNow === $ruleKey)>{{ $ruleLabel }}</option>
                    @endforeach
                </select>
                @error('rule') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div x-show="rule !== '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" @if($ruleNow === \App\Models\ClassroomBadge::RULE_COURSE) x-cloak @endif>
                <label class="tr-label" for="threshold">จำนวน (N)</label>
                <input id="threshold" name="threshold" type="number" min="1" max="1000000" class="tr-input" x-bind:required="rule !== '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" value="{{ old('threshold', $badge->threshold ?? 1) }}">
                @error('threshold') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div x-show="rule === '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'" @if($ruleNow !== \App\Models\ClassroomBadge::RULE_COURSE) x-cloak @endif>
                <label class="tr-label" for="course_id">หลักสูตร</label>
                <select id="course_id" name="course_id" class="tr-select" x-bind:required="rule === '{{ \App\Models\ClassroomBadge::RULE_COURSE }}'">
                    <option value="">— เลือกหลักสูตร —</option>
                    @foreach($courses as $c)
                        <option value="{{ $c->id }}" @selected($courseNow === (string) $c->id)>{{ $c->title }} ({{ $c->roleLabel() }})</option>
                    @endforeach
                </select>
                @error('course_id') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="xp_reward">XP เมื่อได้รับตรา</label>
                <input id="xp_reward" name="xp_reward" type="number" min="0" max="1000" class="tr-input" required value="{{ old('xp_reward', $badge->xp_reward ?? 0) }}">
                <div class="tr-help">แต้มประสบการณ์ ไม่ใช่เงิน</div>
                @error('xp_reward') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
            <div>
                <label class="tr-label" for="sort_order">ลำดับ</label>
                <input id="sort_order" name="sort_order" type="number" min="0" max="9999" class="tr-input" value="{{ old('sort_order', $badge->sort_order ?? 0) }}">
                @error('sort_order') <div class="tr-error">{{ $message }}</div> @enderror
            </div>
        </div>

        <label class="flex flex-wrap items-center gap-2 cursor-pointer">
            <input type="hidden" name="is_active" value="0">
            <input class="w-[18px] h-[18px]" type="checkbox" name="is_active" value="1" @checked($badgeActive)>
            <span class="text-tr-ink font-semibold">เปิดใช้ (ผู้เรียนได้รับตรานี้ได้)</span>
        </label>
        </div>
        </x-royal.section>
        </section>
        <div class="tr-savebar">
            <span class="flex-1"></span>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk"></i> บันทึกตรา</button>
        </div>
    </form>
</div>
@endsection
