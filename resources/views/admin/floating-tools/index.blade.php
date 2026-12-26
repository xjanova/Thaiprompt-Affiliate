@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า Floating Tools')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="การตั้งค่า Floating Tools" icon="fa-screwdriver-wrench" sub="จัดการปุ่มลอยและเครื่องมือต่างๆ ที่แสดงบนหน้าเว็บ" />

        <!-- Settings Form -->
        <form method="POST" action="{{ route('admin.floating-tools.update') }}" class="tr-card p-5">
            @csrf

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start">
                <!-- Enable/Disable Features -->
                <div>
                    <h3 class="text-lg font-semibold text-tr-ink mb-4">
                        <i class="fas fa-toggle-on text-tr-gold-ink mr-2" aria-hidden="true"></i>เครื่องมือที่เปิดใช้งาน
                    </h3>

                    <div class="space-y-3">
                        <!-- Dark Mode Toggle -->
                        <label class="flex items-center p-4 rounded-lg cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                            <input
                                type="checkbox"
                                name="floating_dark_mode_enabled"
                                value="1"
                                {{ $settings['floating_dark_mode_enabled'] ? 'checked' : '' }}
                                class="w-5 h-5 text-tr-success border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken"
                            >
                            <div class="ml-3">
                                <div class="text-sm font-medium text-tr-ink">
                                    <i class="fas fa-moon fa-fw text-tr-gold-ink mr-1" aria-hidden="true"></i>Dark Mode Toggle
                                </div>
                                <div class="text-xs text-tr-muted">
                                    ปุ่มสลับโหมดมืด/สว่าง
                                </div>
                            </div>
                        </label>

                        <!-- Scroll to Top -->
                        <label class="flex items-center p-4 rounded-lg cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                            <input
                                type="checkbox"
                                name="floating_scroll_top_enabled"
                                value="1"
                                {{ $settings['floating_scroll_top_enabled'] ? 'checked' : '' }}
                                class="w-5 h-5 text-tr-success border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken"
                            >
                            <div class="ml-3">
                                <div class="text-sm font-medium text-tr-ink">
                                    <i class="fas fa-arrow-up fa-fw text-tr-gold-ink mr-1" aria-hidden="true"></i>Scroll to Top
                                </div>
                                <div class="text-xs text-tr-muted">
                                    ปุ่มเลื่อนขึ้นด้านบน
                                </div>
                            </div>
                        </label>

                        <!-- ChatBot -->
                        <label class="flex items-center p-4 rounded-lg cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                            <input
                                type="checkbox"
                                name="floating_chatbot_enabled"
                                value="1"
                                {{ $settings['floating_chatbot_enabled'] ? 'checked' : '' }}
                                class="w-5 h-5 text-tr-success border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken"
                            >
                            <div class="ml-3">
                                <div class="text-sm font-medium text-tr-ink">
                                    <i class="fas fa-comments fa-fw text-tr-gold-ink mr-1" aria-hidden="true"></i>AI ChatBot
                                </div>
                                <div class="text-xs text-tr-muted">
                                    ปุ่มเปิดแชทบอท AI
                                </div>
                            </div>
                        </label>

                        <!-- Language Switcher -->
                        <label class="flex items-center p-4 rounded-lg cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                            <input
                                type="checkbox"
                                name="floating_language_enabled"
                                value="1"
                                {{ $settings['floating_language_enabled'] ? 'checked' : '' }}
                                class="w-5 h-5 text-tr-success border-tr-field rounded focus:ring-tr-gold-line bg-tr-sunken"
                            >
                            <div class="ml-3">
                                <div class="text-sm font-medium text-tr-ink">
                                    <i class="fas fa-globe fa-fw text-tr-gold-ink mr-1" aria-hidden="true"></i>Language Switcher
                                </div>
                                <div class="text-xs text-tr-muted">
                                    ปุ่มสลับภาษา
                                </div>
                            </div>
                        </label>
                    </div>
                </div>

                <div class="space-y-5">
                <!-- FAB Icon -->
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ไอคอนปุ่มหลัก (FAB Icon)
                    </label>
                    <input
                        type="text"
                        name="floating_fab_icon"
                        value="{{ $settings['floating_fab_icon'] }}"
                        maxlength="10"
                        class="tr-input"
                        placeholder="⚙️"
                    >
                    <p class="mt-1 text-xs text-tr-muted">
                        ใส่ Emoji หรือ ข้อความสั้นๆ (เช่น ⚙️ 🛠️ ⭐ 🎯)
                    </p>
                </div>

                <!-- Position -->
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ตำแหน่งปุ่ม
                    </label>
                    <select
                        name="floating_fab_position"
                        class="tr-select"
                    >
                        <option value="bottom-right" {{ $settings['floating_fab_position'] === 'bottom-right' ? 'selected' : '' }}>
                            มุมขวาล่าง
                        </option>
                        <option value="bottom-left" {{ $settings['floating_fab_position'] === 'bottom-left' ? 'selected' : '' }}>
                            มุมซ้ายล่าง
                        </option>
                    </select>
                </div>

                <!-- Color Theme -->
                <div>
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        สีธีม
                    </label>
                    <div class="grid grid-cols-5 gap-3">
                        @foreach(['green' => 'เขียว', 'blue' => 'น้ำเงิน', 'purple' => 'ม่วง', 'red' => 'แดง', 'orange' => 'ส้ม'] as $color => $label)
                        <label class="flex flex-col items-center p-3 border-2 border-tr-border rounded-lg cursor-pointer has-[:checked]:border-tr-gold-line has-[:checked]:bg-tr-raised has-[:focus-visible]:ring-2">
                            <input
                                type="radio"
                                name="floating_fab_color"
                                value="{{ $color }}"
                                {{ $settings['floating_fab_color'] === $color ? 'checked' : '' }}
                                class="sr-only"
                            >
                            <div class="w-8 h-8 rounded-full bg-{{ $color }}-500 mb-1"></div>
                            <span class="text-xs text-tr-ink">{{ $label }}</span>
                        </label>
                        @endforeach
                    </div>
                </div>

                </div>

                <!-- Submit Button -->
                <div class="xl:col-span-2 flex items-center justify-end gap-3 pt-4 border-t border-tr-border">
                    <a
                        href="{{ route('admin.dashboard') }}"
                        class="tr-btn"
                    >
                        ยกเลิก
                    </a>
                    <button
                        type="submit"
                        class="tr-btn tr-btn-primary"
                    >
                        <i class="fas fa-floppy-disk" aria-hidden="true"></i>บันทึกการตั้งค่า
                    </button>
                </div>
            </div>
        </form>

        <!-- Preview -->
        <div class="border border-tr-info rounded-lg p-6 bg-tr-info-soft">
            <h3 class="text-lg font-semibold text-tr-info mb-3">
                <i class="fas fa-circle-info mr-2" aria-hidden="true"></i>วิธีใช้งาน
            </h3>
            <ul class="space-y-2 text-sm text-tr-info list-disc pl-5">
                <li>เลื่อนเมาส์ไปที่ปุ่มลอย (มุมขวาล่าง) เพื่อดูเมนูเครื่องมือ</li>
                <li>ปุ่มจะโผล่ออกมาเมื่อ hover และหายไปเมื่อเมาส์ออก</li>
                <li>ปุ่ม Scroll to Top จะแสดงเมื่อเลื่อนหน้าลงไปมากกว่า 300px</li>
                <li>สามารถเปิด/ปิดเครื่องมือแต่ละตัวได้อิสระ</li>
            </ul>
        </div>
</div>
@endsection
