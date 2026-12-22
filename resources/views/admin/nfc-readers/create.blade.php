@extends('layouts.admin-v3')

@section('title', 'เพิ่มเครื่องอ่านบัตร NFC')

@section('own-errors', '1')

@section('content')
<div class="">
    {{-- Header Section --}}
    <div class="flex items-center gap-4 mb-6">
        <a href="{{ route('admin.nfc-readers.index') }}"
           class="text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left text-xl"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-broadcast-tower text-tr-info"></i>
                เพิ่มเครื่องอ่านบัตร NFC
            </h1>
            <p class="text-sm text-tr-muted mt-1">
                กรอกข้อมูลเครื่องอ่านบัตร NFC เพื่อเพิ่มเข้าระบบ
            </p>
        </div>
    </div>

    {{-- Error Messages --}}
    @if($errors->any())
        <div class="border-l-4 border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft"
             x-data="{ show: true }"
             x-show="show"
             x-transition>
            <div class="flex items-start justify-between">
                <div class="flex-1">
                    <div class="flex items-center gap-3 mb-2">
                        <i class="fas fa-exclamation-circle text-xl"></i>
                        <span class="font-semibold">พบข้อผิดพลาด:</span>
                    </div>
                    <ul class="list-disc list-inside space-y-1 text-sm ml-8">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                <button @click="show = false" class="text-tr-danger hover:text-tr-danger">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    @endif

    {{-- Form --}}
    <div class="rounded-xl border border-tr-border bg-tr-surface">
        <form action="{{ route('admin.nfc-readers.store') }}" method="POST" x-data="{
            generatingId: false,
            generateReaderId() {
                this.generatingId = true;
                const timestamp = Date.now().toString(36);
                const random = Math.random().toString(36).substring(2, 7);
                document.getElementById('reader_id').value = `NFC-${timestamp}-${random}`.toUpperCase();
                setTimeout(() => this.generatingId = false, 500);
            }
        }">
            @csrf

            <div class="p-6 space-y-6">
                {{-- Basic Information Section --}}
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-info-circle text-tr-info"></i>
                        ข้อมูลพื้นฐาน
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- Name --}}
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                ชื่อเครื่องอ่านบัตร <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="name"
                                   value="{{ old('name') }}"
                                   required
                                   placeholder="เช่น: เครื่องอ่านบัตรหน้าร้าน, เครื่องอ่านบัตรชั้น 2"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        {{-- Reader ID --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                Reader ID <span class="text-tr-danger">*</span>
                            </label>
                            <div class="flex gap-2">
                                <input type="text"
                                       id="reader_id"
                                       name="reader_id"
                                       value="{{ old('reader_id') }}"
                                       required
                                       placeholder="NFC-XXXXX-XXXXX"
                                       class="flex-1 px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line font-mono">
                                <button type="button"
                                        @click="generateReaderId"
                                        :disabled="generatingId"
                                        class="px-4 py-3 hover:bg-tr-primary-hover rounded-lg transition-colors flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-magic" :class="{ 'fa-spin': generatingId }"></i>
                                    <span x-show="!generatingId">สร้าง ID</span>
                                    <span x-show="generatingId">กำลังสร้าง...</span>
                                </button>
                            </div>
                            <p class="text-xs text-tr-muted mt-1">
                                รหัสเฉพาะสำหรับเครื่องอ่านบัตร (ไม่ซ้ำกับเครื่องอื่น)
                            </p>
                        </div>

                        {{-- Serial Number --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                Serial Number <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="serial_number"
                                   value="{{ old('serial_number') }}"
                                   required
                                   placeholder="SN-XXXXXXXXXX"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line font-mono">
                            <p class="text-xs text-tr-muted mt-1">
                                Serial Number จากผู้ผลิต
                            </p>
                        </div>

                        {{-- Location --}}
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                สถานที่ติดตั้ง <span class="text-tr-danger">*</span>
                            </label>
                            <input type="text"
                                   name="location"
                                   value="{{ old('location') }}"
                                   required
                                   placeholder="เช่น: ห้องสมุด ชั้น 1, ร้านกาแฟ สาขา 2"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        {{-- Description --}}
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                คำอธิบาย
                            </label>
                            <textarea name="description"
                                      rows="3"
                                      placeholder="รายละเอียดเพิ่มเติมเกี่ยวกับเครื่องอ่านบัตร..."
                                      class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line resize-none">{{ old('description') }}</textarea>
                        </div>
                    </div>
                </div>

                {{-- Network Information Section --}}
                <div class="border-t border-tr-border pt-6">
                    <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-network-wired text-tr-info"></i>
                        ข้อมูลเครือข่าย
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        {{-- IP Address --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                IP Address
                            </label>
                            <input type="text"
                                   name="ip_address"
                                   value="{{ old('ip_address') }}"
                                   placeholder="192.168.1.100"
                                   pattern="^(?:[0-9]{1,3}\.){3}[0-9]{1,3}$"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line font-mono">
                            <p class="text-xs text-tr-muted mt-1">
                                ที่อยู่ IP ของเครื่องอ่านบัตรในเครือข่าย
                            </p>
                        </div>

                        {{-- MAC Address --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                MAC Address
                            </label>
                            <input type="text"
                                   name="mac_address"
                                   value="{{ old('mac_address') }}"
                                   placeholder="XX:XX:XX:XX:XX:XX"
                                   maxlength="17"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line font-mono">
                            <p class="text-xs text-tr-muted mt-1">
                                ที่อยู่ MAC ของอุปกรณ์
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Settings Section --}}
                <div class="border-t border-tr-border pt-6">
                    <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-cog text-tr-info"></i>
                        การตั้งค่า (JSON)
                    </h3>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            ตั้งค่าเพิ่มเติม (JSON Format)
                        </label>
                        <textarea name="settings"
                                  rows="5"
                                  placeholder='{"timeout": 30, "retry": 3, "beep_on_scan": true}'
                                  class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line font-mono text-sm resize-none">{{ old('settings') }}</textarea>
                        <p class="text-xs text-tr-muted mt-1">
                            ตั้งค่าเพิ่มเติมในรูปแบบ JSON (ถ้ามี)
                        </p>
                    </div>
                </div>
            </div>

            {{-- Form Actions --}}
            <div class="px-6 py-4 border-t border-tr-border flex items-center justify-between gap-4 rounded-b-xl bg-tr-sunken">
                <div class="text-sm text-tr-muted">
                    <i class="fas fa-info-circle mr-1"></i>
                    กรุณากรอกข้อมูลที่มีเครื่องหมาย <span class="text-tr-danger">*</span> ให้ครบถ้วน
                </div>
                <div class="flex gap-3">
                    <a href="{{ route('admin.nfc-readers.index') }}"
                       class="px-6 py-3 hover:bg-tr-sunken rounded-lg font-semibold transition-colors flex items-center gap-2 bg-tr-surface border border-tr-border text-tr-ink">
                        <i class="fas fa-times"></i>
                        ยกเลิก
                    </a>
                    <button type="submit"
                            class="px-6 py-3 rounded-lg font-semibold transition-all duration-200 flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-save"></i>
                        บันทึกข้อมูล
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Help Section --}}
    <div class="mt-6 border border-tr-info rounded-xl p-6 bg-tr-info-soft">
        <h3 class="text-lg font-semibold text-tr-info mb-3 flex items-center gap-2">
            <i class="fas fa-lightbulb"></i>
            คำแนะนำ
        </h3>
        <ul class="space-y-2 text-sm text-tr-info">
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-info"></i>
                <span><strong>Reader ID:</strong> ใช้ปุ่ม "สร้าง ID" เพื่อสร้างรหัสอัตโนมัติ หรือกรอกเองให้ไม่ซ้ำกับเครื่องอื่น</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-info"></i>
                <span><strong>Serial Number:</strong> ควรใช้ Serial Number จริงที่อยู่บนเครื่องอ่านบัตร</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-info"></i>
                <span><strong>IP Address:</strong> ถ้าเครื่องอ่านบัตรเชื่อมต่อผ่าน LAN/WiFi ให้กรอก IP Address</span>
            </li>
            <li class="flex items-start gap-2">
                <i class="fas fa-check-circle mt-0.5 text-tr-info"></i>
                <span><strong>การตั้งค่า:</strong> ใช้ JSON format เช่น <code class="px-1 rounded bg-tr-info-soft">{"timeout": 30}</code></span>
            </li>
        </ul>
    </div>
</div>
@endsection
