{{-- ฟอร์มเครื่องอ่านบัตร ใช้ร่วมหน้าเพิ่ม/แก้ไข ($reader = null คือเพิ่มใหม่) --}}
@php
    $settings = old('settings', $reader?->settings);
    if (is_array($settings)) {
        $settings = $settings ? json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : '';
    }
@endphp
<form action="{{ $reader ? route('admin.nfc-readers.update', $reader) : route('admin.nfc-readers.store') }}" method="POST" class="space-y-4 md:space-y-5">
    @csrf
    @if($reader) @method('PUT') @endif

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลพื้นฐาน" icon="fa-circle-info" class="xl:col-span-2">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label class="block md:col-span-2"><span class="tr-label">ชื่อเครื่องอ่านบัตร <span class="text-tr-danger">*</span></span>
                    <input type="text" name="name" value="{{ old('name', $reader?->name) }}" required class="tr-input" placeholder="เช่น: เครื่องอ่านบัตรหน้าร้าน, เครื่องอ่านบัตรชั้น 2"></label>
                @if($reader)
                    <label class="block"><span class="tr-label">Reader ID</span>
                        <input type="text" value="{{ $reader->reader_id }}" readonly disabled class="tr-input font-mono"><span class="tr-hint">Reader ID ไม่สามารถแก้ไขได้</span></label>
                    <label class="block"><span class="tr-label">Serial Number</span>
                        <input type="text" value="{{ $reader->serial_number }}" readonly disabled class="tr-input font-mono"><span class="tr-hint">Serial Number ไม่สามารถแก้ไขได้</span></label>
                @else
                    <div>
                        <label class="tr-label" for="reader_id">Reader ID <span class="text-tr-danger">*</span></label>
                        <div class="flex gap-2">
                            <input type="text" id="reader_id" name="reader_id" value="{{ old('reader_id') }}" required placeholder="NFC-XXXXX-XXXXX" class="tr-input font-mono flex-1 min-w-0">
                            <button type="button" class="tr-btn" x-data
                                    @click="document.getElementById('reader_id').value = `NFC-${Date.now().toString(36)}-${Math.random().toString(36).substring(2, 7)}`.toUpperCase()"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> สร้าง ID</button>
                        </div>
                        <span class="tr-hint">รหัสเฉพาะ ไม่ซ้ำกับเครื่องอื่น ใช้ปุ่ม "สร้าง ID" หรือกรอกเอง</span>
                    </div>
                    <label class="block"><span class="tr-label">Serial Number <span class="text-tr-danger">*</span></span>
                        <input type="text" name="serial_number" value="{{ old('serial_number') }}" required placeholder="SN-XXXXXXXXXX" class="tr-input font-mono"><span class="tr-hint">Serial Number จริงบนตัวเครื่องจากผู้ผลิต</span></label>
                @endif
                <label class="block md:col-span-2"><span class="tr-label"><i class="fas fa-location-dot" aria-hidden="true"></i> สถานที่ติดตั้ง <span class="text-tr-danger">*</span></span>
                    <input type="text" name="location" value="{{ old('location', $reader?->location) }}" required class="tr-input" placeholder="เช่น: ห้องสมุด ชั้น 1, ร้านกาแฟ สาขา 2"></label>
                <label class="block md:col-span-2"><span class="tr-label">คำอธิบาย</span>
                    <textarea name="description" rows="3" class="tr-textarea" placeholder="รายละเอียดเพิ่มเติมเกี่ยวกับเครื่องอ่านบัตร...">{{ old('description', $reader?->description) }}</textarea></label>
            </div>
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลเครือข่าย" icon="fa-network-wired">
                <div class="space-y-4">
                    <label class="block"><span class="tr-label">IP Address</span>
                        <input type="text" name="ip_address" value="{{ old('ip_address', $reader?->ip_address) }}" placeholder="192.168.1.100" pattern="^(?:[0-9]{1,3}\.){3}[0-9]{1,3}$" class="tr-input font-mono">
                        <span class="tr-hint">กรอกเมื่อเครื่องเชื่อมต่อผ่าน LAN/WiFi</span></label>
                    <label class="block"><span class="tr-label">MAC Address</span>
                        <input type="text" name="mac_address" value="{{ old('mac_address', $reader?->mac_address) }}" placeholder="XX:XX:XX:XX:XX:XX" maxlength="17" class="tr-input font-mono"></label>
                </div>
            </x-royal.card>
            <x-royal.card title="การตั้งค่า (JSON)" icon="fa-gear">
                <textarea name="settings" rows="5" class="tr-textarea font-mono" aria-label="การตั้งค่า (JSON)" placeholder='{"timeout": 30, "retry": 3, "beep_on_scan": true}'>{{ $settings }}</textarea>
                <span class="tr-hint">ตั้งค่าเพิ่มเติมในรูปแบบ JSON (ถ้ามี)</span>
            </x-royal.card>
        </div>
    </div>

    <div class="tr-card p-4 flex flex-wrap items-center justify-between gap-3">
        <span class="tr-hint">กรอกช่องที่มีเครื่องหมาย <span class="text-tr-danger">*</span> ให้ครบ@if($reader) · เปลี่ยนสถานะการทำงานได้ที่หน้ารายละเอียด@endif</span>
        <div class="flex gap-2">
            <a href="{{ $reader ? route('admin.nfc-readers.show', $reader) : route('admin.nfc-readers.index') }}" class="tr-btn">ยกเลิก</a>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $reader ? 'บันทึกการแก้ไข' : 'บันทึกข้อมูล' }}</button>
        </div>
    </div>
</form>
