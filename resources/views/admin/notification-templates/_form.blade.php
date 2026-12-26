{{-- ฟิลด์ฟอร์มเทมเพลต (สร้าง/แก้ไข) · $template = null ตอนสร้าง --}}
@php
    $val = fn ($key, $default = null) => old($key, $template?->{$key} ?? $default);
    $on = fn ($key, $default = false) => $errors->any() ? old($key) : ($template ? $template->{$key} : $default);
@endphp

<x-royal.card title="ข้อความ" icon="fa-message" class="xl:col-span-2">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
            <label class="tr-label">ชื่อเทมเพลต <span class="req">*</span></label>
            <input type="text" name="name" value="{{ $val('name') }}" required class="tr-input w-full" placeholder="เช่น ยินดีต้อนรับสมาชิกใหม่">
        </div>
        <div>
            <label class="tr-label">คำอธิบาย</label>
            <input type="text" name="description" value="{{ $val('description') }}" class="tr-input w-full" placeholder="อธิบายว่าเทมเพลตนี้ใช้สำหรับอะไร">
        </div>
        <div>
            <label class="tr-label">ประเภท <span class="req">*</span></label>
            <select name="type" required class="tr-select w-full">
                <option value="">-- เลือกประเภท --</option>
                @foreach(['system' => 'ระบบ', 'announcement' => 'ประกาศ', 'alert' => 'แจ้งเตือน', 'wallet' => 'กระเป๋าเงิน', 'withdrawal' => 'ถอนเงิน', 'deposit' => 'ฝากเงิน', 'commission' => 'คอมมิชชั่น'] as $value => $label)
                    <option value="{{ $value }}" @selected($val('type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="tr-label">ระดับความสำคัญ <span class="req">*</span></label>
            <select name="priority" required class="tr-select w-full">
                @foreach(['low' => 'ต่ำ', 'normal' => 'ปกติ', 'high' => 'สูง', 'urgent' => 'เร่งด่วน'] as $value => $label)
                    <option value="{{ $value }}" @selected($val('priority', 'normal') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="md:col-span-2">
            <label class="tr-label">หัวข้อการแจ้งเตือน <span class="req">*</span></label>
            <input type="text" name="title" value="{{ $val('title') }}" required class="tr-input w-full" placeholder="เช่น ยินดีต้อนรับสู่ระบบ!">
        </div>
        <div class="md:col-span-2">
            <label class="tr-label">ข้อความ <span class="req">*</span></label>
            <textarea name="message" rows="6" required class="tr-textarea w-full" placeholder="พิมพ์ข้อความการแจ้งเตือน...">{{ $val('message') }}</textarea>
        </div>
        <div>
            <label class="tr-label">URL ปุ่มดำเนินการ</label>
            <input type="text" name="action_url" value="{{ $val('action_url') }}" class="tr-input w-full" placeholder="เช่น /dashboard">
        </div>
        <div>
            <label class="tr-label">ข้อความปุ่ม</label>
            <input type="text" name="action_text" value="{{ $val('action_text') }}" class="tr-input w-full" placeholder="เช่น ดูรายละเอียด">
        </div>
    </div>
</x-royal.card>

<div class="space-y-4 md:space-y-5 min-w-0">
    <x-royal.card title="การตั้งค่า" icon="fa-sliders">
        <div class="space-y-4">
            <div>
                <label class="tr-label">ไอคอน</label>
                <input type="text" name="icon" value="{{ $val('icon') }}" class="tr-input w-full">
                <p class="tr-hint mt-1">ใส่อีโมจิ 1 ตัว (เว้นว่างได้)</p>
            </div>
            <div>
                <label class="tr-label">สี</label>
                <select name="color" class="tr-select w-full">
                    <option value="">-- เลือกสี --</option>
                    @foreach(['blue' => 'น้ำเงิน', 'green' => 'เขียว', 'red' => 'แดง', 'orange' => 'ส้ม', 'purple' => 'ม่วง', 'gray' => 'เทา'] as $value => $label)
                        <option value="{{ $value }}" @selected($val('color') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_important" value="1" id="is_important" class="tr-check" @checked($on('is_important'))> <span>ทำเครื่องหมายเป็นสำคัญ</span></label>
            <label class="flex items-center gap-2"><input type="checkbox" name="show_immediately" value="1" id="show_immediately" class="tr-check" @checked($on('show_immediately'))> <span>แสดงป๊อบอัพทันที</span></label>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" id="is_active" class="tr-check" @checked($on('is_active', true))> <span>เปิดใช้งานเทมเพลต</span></label>
            @if($template)
                <p class="tr-hint">เทมเพลตนี้ถูกใช้งานไปแล้ว {{ number_format($template->usage_count) }} ครั้ง</p>
            @endif
        </div>
    </x-royal.card>
    <div class="flex flex-wrap gap-2">
        <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $template ? 'บันทึกการแก้ไข' : 'บันทึกเทมเพลต' }}</button>
        <a href="{{ route('admin.notification-templates.index') }}" class="tr-btn">ยกเลิก</a>
    </div>
</div>
