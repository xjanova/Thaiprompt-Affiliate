@extends('layouts.admin-royal')

@section('title', 'สร้าง Broadcast ใหม่')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="{
    scheduleType: @js(old('scheduled_at') ? 'scheduled' : 'now'),
    messageType: @js(old('message_type', 'text'))
}">
    <x-royal.page-header title="สร้าง Broadcast ใหม่" icon="fa-bullhorn" sub="บันทึกแคมเปญก่อน แล้วค่อยกดส่งจากหน้ารายการ" :back="route('admin.line-bot.broadcast.index')" />

    <form method="POST" action="{{ route('admin.line-bot.broadcast.store') }}" class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start" data-once>
        @csrf
        <div class="xl:col-span-2 space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลแคมเปญ" icon="fa-circle-info">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="tr-label" for="bc-name">ชื่อแคมเปญ <span class="req">*</span></label>
                        <input id="bc-name" type="text" name="name" value="{{ old('name') }}" required maxlength="255" class="tr-input" placeholder="เช่น โปรโมชั่นพิเศษ, ข่าวสารใหม่">
                    </div>
                    <div>
                        <label class="tr-label" for="bc-target">กลุ่มเป้าหมาย <span class="req">*</span></label>
                        <select id="bc-target" name="target_type" required class="tr-select">
                            <option value="all" @selected(old('target_type', 'all') === 'all')>ผู้ใช้ทั้งหมด</option>
                            <option value="users" @selected(old('target_type') === 'users')>สมาชิกทั่วไป</option>
                            <option value="sellers" @selected(old('target_type') === 'sellers')>ผู้ขายเท่านั้น</option>
                        </select>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="ข้อความ" icon="fa-comment-dots">
                {{-- รูปภาพ/วิดีโอ/กำหนดผู้รับเอง ยังไม่เปิดให้เลือก: ฟอร์มไม่มีช่องเก็บ URL หรือรายชื่อผู้รับ สร้างแล้วส่งไม่ได้ --}}
                <div class="grid grid-cols-2 gap-2 mb-4">
                    @foreach(['text' => ['fa-keyboard', 'ข้อความ'], 'flex' => ['fa-shapes', 'Flex Template']] as $value => [$icon, $label])
                        <label class="tr-option">
                            <input type="radio" class="tr-check" name="message_type" value="{{ $value }}" x-model="messageType">
                            <span><i class="fas {{ $icon }} text-tr-gold-ink" aria-hidden="true"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <div x-show="messageType === 'text'">
                    <label class="tr-label" for="bc-content">เนื้อหาข้อความ <span class="req">*</span></label>
                    <textarea id="bc-content" name="content" rows="6" class="tr-textarea" :required="messageType === 'text'" placeholder="พิมพ์ข้อความที่ต้องการส่ง">{{ old('content') }}</textarea>
                </div>
                <div x-show="messageType === 'flex'" x-cloak>
                    <label class="tr-label" for="bc-flex">เลือก Flex Template <span class="req">*</span></label>
                    <select id="bc-flex" name="flex_template_id" class="tr-select" :required="messageType === 'flex'" :disabled="messageType !== 'flex'">
                        <option value="">-- เลือก Template --</option>
                        @foreach($flexTemplates as $template)
                            <option value="{{ $template->id }}" @selected(old('flex_template_id') == $template->id)>{{ $template->name }}</option>
                        @endforeach
                    </select>
                    @if($flexTemplates->isEmpty())<p class="tr-help">ยังไม่มี Flex Template ที่เปิดใช้งาน</p>@endif
                </div>
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="เวลาส่ง" icon="fa-calendar">
                <div class="grid gap-2">
                    <label class="tr-option"><input type="radio" class="tr-check" value="now" x-model="scheduleType"><span><b>บันทึกเป็นแบบร่าง</b><span class="block tr-hint">กดส่งเองจากหน้ารายการ</span></span></label>
                    <label class="tr-option"><input type="radio" class="tr-check" value="scheduled" x-model="scheduleType"><span><b>ตั้งเวลา</b><span class="block tr-hint">กำหนดวันและเวลาส่ง</span></span></label>
                </div>
                <div x-show="scheduleType === 'scheduled'" x-cloak class="mt-3">
                    <label class="tr-label" for="bc-when">วันและเวลา <span class="req">*</span></label>
                    <input id="bc-when" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}" min="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}" class="tr-input" :required="scheduleType === 'scheduled'" :disabled="scheduleType !== 'scheduled'">
                </div>
                <div class="grid gap-2 mt-4">
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกแคมเปญ</button>
                    <a href="{{ route('admin.line-bot.broadcast.index') }}" class="tr-btn tr-btn-block">ยกเลิก</a>
                </div>
            </x-royal.card>

            <x-royal.card title="คำแนะนำ" icon="fa-lightbulb">
                <ul class="list-disc pl-5 space-y-1 m-0 text-tr-muted">
                    <li>ใช้ข้อความสั้น ได้ใจความ บอกสิ่งที่อยากให้ทำให้ชัด</li>
                    <li>เวลาที่เหมาะ: 9:00–21:00 น.</li>
                    <li>ข้อความ Broadcast นับโควต้าข้อความของ LINE OA</li>
                </ul>
            </x-royal.card>
        </div>
    </form>
</div>
@endsection
