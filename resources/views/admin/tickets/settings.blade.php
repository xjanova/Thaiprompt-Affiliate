@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าระบบ Ticket')

@section('content')
{{--
    ตั้งค่าระบบ Ticket

    ของเดิมหน้านี้เป็น "ฟอร์มหลอก" ทั้งหน้า:
       - controller settings() ไม่ส่งข้อมูลอะไรมาเลย ทุกช่อง hardcode ค่าไว้ในหน้า
       - controller updateSettings() เป็นเมธอดว่าง แต่ redirect พร้อมข้อความ
         "อัปเดตการตั้งค่าเรียบร้อยแล้ว"
       ⇒ แอดมินกดบันทึก เห็นว่าสำเร็จ แต่ไม่มีอะไรถูกเก็บ พอ refresh ค่ากลับเป็นเดิม
       รอบนี้ต่อกับตาราง settings (กลุ่ม tickets) ผ่าน Setting::get/set ให้เก็บได้จริง
--}}
@php
    // [key, label, ไอคอน] ของสวิตช์แต่ละกลุ่ม — วนลูปสร้างแทนการเขียนซ้ำ
    $generalToggles = [
        ['auto_assign_enabled', 'เปิดใช้การมอบหมายอัตโนมัติ', 'fa-user-check'],
        ['sla_enabled',         'เปิดใช้นโยบาย SLA',           'fa-clock'],
        ['allow_user_reopen',   'อนุญาตให้ผู้ใช้เปิด Ticket ใหม่', 'fa-rotate-left'],
    ];
    $notifyToggles = [
        ['notify_admin_new_ticket',   'แจ้งเตือนแอดมินเมื่อมี Ticket ใหม่',  'fa-bell'],
        ['notify_user_reply',         'แจ้งเตือนผู้ใช้เมื่อมีข้อความตอบกลับ', 'fa-comment'],
        ['notify_user_status_change', 'แจ้งเตือนเมื่อสถานะเปลี่ยน',          'fa-arrows-rotate'],
        ['notify_sla_breach',         'แจ้งเตือนเมื่อเลยกำหนด SLA',          'fa-triangle-exclamation'],
    ];
    $kbToggles = [
        ['suggest_kb_articles', 'แนะนำบทความฐานความรู้ให้ผู้ใช้', 'fa-lightbulb'],
        ['public_kb_access',    'เปิดฐานความรู้ให้คนทั่วไปอ่าน',   'fa-globe'],
    ];
    $priorityOptions = ['low' => 'ต่ำ', 'medium' => 'ปานกลาง', 'high' => 'สูง', 'critical' => 'วิกฤต'];
    $weekDays = [1 => 'จันทร์', 2 => 'อังคาร', 3 => 'พุธ', 4 => 'พฤหัสบดี', 5 => 'ศุกร์', 6 => 'เสาร์', 7 => 'อาทิตย์'];
@endphp

<x-royal.page-header title="ตั้งค่าระบบ Ticket" icon="fa-gear" sub="ค่าที่ใช้กับการรับเรื่อง การแจ้งเตือน ไฟล์แนบ และเวลาทำการ" />

<div class="space-y-4 md:space-y-5">
    <section class="tr-card">
        @include('admin.tickets._tabs', ['current' => 'settings'])

        <form id="ticketSettingsForm" method="POST" action="{{ route('admin.tickets.settings.update') }}">
            @csrf
            @method('PUT')

            <x-royal.section title="การตั้งค่าทั่วไป" icon="fa-sliders">
                <label class="block">
                    <span class="tr-help block">ความสำคัญเริ่มต้นสำหรับ Ticket ใหม่</span>
                    <select name="default_priority" class="tr-select w-full md:w-80">
                        @foreach($priorityOptions as $key => $label)
                            <option value="{{ $key }}" {{ old('default_priority', $settings['default_priority']) === $key ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach($generalToggles as [$key, $label, $icon])
                        {{-- hidden 0 นำหน้า: checkbox ที่ไม่ติ๊กจะไม่ถูกส่งมาเลย --}}
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" class="tr-switch" @checked(old($key, $settings[$key]))>
                            <span class="text-sm"><i class="fas {{ $icon }} text-tr-gold-ink mr-1" aria-hidden="true"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </x-royal.section>

            <x-royal.section title="การแจ้งเตือนทางอีเมล" icon="fa-envelope">
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach($notifyToggles as [$key, $label, $icon])
                        {{-- hidden 0 นำหน้า: checkbox ที่ไม่ติ๊กจะไม่ถูกส่งมาเลย --}}
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" class="tr-switch" @checked(old($key, $settings[$key]))>
                            <span class="text-sm"><i class="fas {{ $icon }} text-tr-gold-ink mr-1" aria-hidden="true"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </x-royal.section>

            <x-royal.section title="ไฟล์แนบ" icon="fa-paperclip">
                <div class="grid md:grid-cols-2 gap-4">
                    <label class="block">
                        <span class="tr-help block">ขนาดไฟล์สูงสุด (MB)</span>
                        <input type="number" name="max_file_size" min="1" max="100" required value="{{ old('max_file_size', $settings['max_file_size']) }}" class="tr-input w-full">
                    </label>
                    <label class="block">
                        <span class="tr-help block">นามสกุลไฟล์ที่อนุญาต (คั่นด้วยจุลภาค เช่น jpg,png,pdf)</span>
                        <input type="text" name="allowed_extensions" required value="{{ old('allowed_extensions', $settings['allowed_extensions']) }}" class="tr-input w-full">
                    </label>
                </div>
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="hidden" name="scan_uploads" value="0">
                    <input type="checkbox" name="scan_uploads" value="1" class="tr-switch" @checked(old('scan_uploads', $settings['scan_uploads']))>
                    <span class="text-sm"><i class="fas fa-shield-virus text-tr-gold-ink mr-1" aria-hidden="true"></i> สแกนไวรัสไฟล์ที่อัปโหลด</span>
                </label>
            </x-royal.section>

            <x-royal.section title="ฐานความรู้" icon="fa-book">
                <div class="grid md:grid-cols-2 gap-4">
                    @foreach($kbToggles as [$key, $label, $icon])
                        {{-- hidden 0 นำหน้า: checkbox ที่ไม่ติ๊กจะไม่ถูกส่งมาเลย --}}
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="hidden" name="{{ $key }}" value="0">
                            <input type="checkbox" name="{{ $key }}" value="1" class="tr-switch" @checked(old($key, $settings[$key]))>
                            <span class="text-sm"><i class="fas {{ $icon }} text-tr-gold-ink mr-1" aria-hidden="true"></i> {{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </x-royal.section>

            <x-royal.section title="เวลาทำการ" icon="fa-business-time" hint="ใช้กับนโยบาย SLA ที่ตั้งค่าให้นับเฉพาะเวลาทำการ">
                <div class="grid md:grid-cols-2 gap-4">
                    <label class="block">
                        <span class="tr-help block">เวลาเปิดทำการ</span>
                        <input type="time" name="business_hours_start" required value="{{ old('business_hours_start', $settings['business_hours_start']) }}" class="tr-input w-full">
                    </label>
                    <label class="block">
                        <span class="tr-help block">เวลาปิดทำการ</span>
                        <input type="time" name="business_hours_end" required value="{{ old('business_hours_end', $settings['business_hours_end']) }}" class="tr-input w-full">
                    </label>
                </div>
                <fieldset>
                    <legend class="tr-help">วันทำการ</legend>
                    @php $selectedDays = old('working_days', $settings['working_days']); @endphp
                    <div class="flex flex-wrap gap-4">
                        @foreach($weekDays as $num => $dayLabel)
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="working_days[]" value="{{ $num }}" class="tr-check" @checked(in_array($num, (array) $selectedDays))>
                                <span class="text-sm">{{ $dayLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </x-royal.section>

            <x-royal.savebar />
        </form>
    </section>
</div>
@endsection
