@extends('layouts.admin-v3')

@section('title', 'จับคู่และเขียนบัตร NFC')

@section('content')
<div class="" x-data="nfcPairAndWrite()">
    {{-- Header --}}
    <div class="flex items-center gap-3 mb-6">
        <a href="{{ route('admin.nfc-cards.show', $nfcCard) }}"
           class="text-tr-muted hover:text-tr-ink transition-colors">
            <i class="fas fa-arrow-left text-xl"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <i class="fas fa-wifi text-tr-gold-ink"></i>
                จับคู่และเขียนบัตร NFC
            </h1>
            <p class="text-sm text-tr-muted mt-1">
                เขียนข้อมูลลงบัตร NFC และจับคู่กับผู้ใช้
            </p>
        </div>
    </div>

    {{-- Alert Messages --}}
    @if(session('success'))
        <div class="border-l-4 border-tr-success text-tr-success px-6 py-4 rounded-lg mb-6 bg-tr-success-soft">
            <div class="flex items-center gap-3">
                <i class="fas fa-check-circle text-xl"></i>
                <span>{{ session('success') }}</span>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="border-l-4 border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft">
            <div class="flex items-center gap-3">
                <i class="fas fa-exclamation-circle text-xl"></i>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    {{-- Web NFC Support Check --}}
    <template x-if="!nfcSupported">
        <div class="border-l-4 border-tr-warning text-tr-warning px-6 py-4 rounded-lg mb-6 bg-tr-warning-soft">
            <div class="flex items-start gap-3">
                <i class="fas fa-exclamation-triangle text-xl mt-0.5"></i>
                <div>
                    <h3 class="font-semibold">เบราว์เซอร์ไม่รองรับ Web NFC</h3>
                    <p class="text-sm mt-1">กรุณาใช้ Chrome บน Android เวอร์ชัน 89 ขึ้นไป หรือ Edge บน Windows</p>
                    <p class="text-sm mt-1">หรือตรวจสอบว่าเปิดใช้งาน HTTPS แล้ว</p>
                </div>
            </div>
        </div>
    </template>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Step 1: อ่านบัตร NFC --}}
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink flex items-center gap-3">
                        <span class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center text-sm font-bold bg-tr-raised border border-tr-gold-line">1</span>
                        อ่านบัตร NFC
                    </h2>
                    <p class="text-sm text-tr-muted mt-2">แตะบัตร NFC กับเครื่องอ่านเพื่ออ่านข้อมูล</p>
                </div>

                <div class="p-6">
                    {{-- NFC Reading Status --}}
                    <div class="mb-6">
                        <div class="flex items-center justify-center p-8 rounded-xl transition-all duration-300"
                             :class="{
                                 'bg-tr-sunken': readState === 'idle',
                                 'animate-pulse bg-tr-info-soft': readState === 'reading',
                                 'bg-tr-success-soft': readState === 'success',
                                 'bg-tr-danger-soft': readState === 'error'
                             }">
                            <div class="text-center">
                                {{-- Icon --}}
                                <div class="mb-4">
                                    <template x-if="readState === 'idle'">
                                        <i class="fas fa-wifi text-6xl text-tr-muted"></i>
                                    </template>
                                    <template x-if="readState === 'reading'">
                                        <i class="fas fa-spinner fa-spin text-6xl text-tr-info"></i>
                                    </template>
                                    <template x-if="readState === 'success'">
                                        <i class="fas fa-check-circle text-6xl text-tr-success"></i>
                                    </template>
                                    <template x-if="readState === 'error'">
                                        <i class="fas fa-times-circle text-6xl text-tr-danger"></i>
                                    </template>
                                </div>

                                {{-- Status Text --}}
                                <p class="font-semibold text-lg"
                                   :class="{
                                       'text-tr-muted': readState === 'idle',
                                       'text-tr-info': readState === 'reading',
                                       'text-tr-success': readState === 'success',
                                       'text-tr-danger': readState === 'error'
                                   }">
                                    <span x-text="readStatusText"></span>
                                </p>

                                {{-- Card UID --}}
                                <template x-if="cardUID">
                                    <div class="mt-4 p-3 rounded-lg bg-tr-surface">
                                        <p class="text-xs text-tr-muted mb-1">NFC UID ที่อ่านได้</p>
                                        <p class="font-mono font-bold text-lg text-tr-ink" x-text="cardUID"></p>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Read Button --}}
                    <div class="flex gap-4">
                        <button type="button"
                                @click="startReading()"
                                :disabled="readState === 'reading' || !nfcSupported"
                                class="flex-1 px-6 py-3 rounded-lg font-semibold transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-wifi"></i>
                            <span x-text="readState === 'reading' ? 'กำลังอ่าน...' : 'เริ่มอ่านบัตร NFC'"></span>
                        </button>

                        <template x-if="readState === 'reading'">
                            <button type="button"
                                    @click="stopReading()"
                                    class="px-6 py-3 hover:bg-tr-sunken rounded-lg font-semibold transition-all flex items-center justify-center gap-2 bg-tr-surface border border-tr-border text-tr-ink">
                                <i class="fas fa-stop"></i>
                                หยุด
                            </button>
                        </template>
                    </div>

                    {{-- Card Info (after reading) --}}
                    <template x-if="cardInfo">
                        <div class="mt-6 p-4 rounded-lg bg-tr-sunken">
                            <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                                <i class="fas fa-id-card text-tr-info"></i>
                                ข้อมูลบัตรที่อ่านได้
                            </h3>
                            <div class="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <span class="text-tr-muted">ประเภทบัตร:</span>
                                    <span class="ml-2 font-semibold text-tr-ink" x-text="cardInfo.cardType || 'ไม่ทราบ'"></span>
                                </div>
                                <div>
                                    <span class="text-tr-muted">หน่วยความจำ:</span>
                                    <span class="ml-2 font-semibold text-tr-ink" x-text="cardInfo.memorySize ? cardInfo.memorySize + ' bytes' : 'ไม่ทราบ'"></span>
                                </div>
                                <div>
                                    <span class="text-tr-muted">เขียน NDEF ได้:</span>
                                    <span class="ml-2 font-semibold" :class="cardInfo.isWritable ? 'text-tr-success' : 'text-tr-danger'" x-text="cardInfo.isWritable ? 'ใช่' : 'ไม่'"></span>
                                </div>
                                <div>
                                    <span class="text-tr-muted">จำนวน Records:</span>
                                    <span class="ml-2 font-semibold text-tr-ink" x-text="cardInfo.recordsCount || 0"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Step 2: เขียนข้อมูลลงบัตร --}}
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink flex items-center gap-3">
                        <span class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center text-sm font-bold bg-tr-raised border border-tr-gold-line">2</span>
                        เขียนข้อมูลลงบัตร NFC
                    </h2>
                    <p class="text-sm text-tr-muted mt-2">เขียนรหัสป้องกันปลอมและข้อมูลบัตรลงบัตร NFC</p>
                </div>

                <div class="p-6">
                    {{-- Write Template Selection --}}
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-tr-ink mb-2">
                            เลือก Template ที่จะเขียน
                        </label>
                        <select x-model="selectedTemplate"
                                class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                            <option value="member_card">บัตรสมาชิก (Member Card)</option>
                            <option value="url_shortcut">URL Shortcut</option>
                            <option value="business_card">นามบัตร (Business Card)</option>
                            <option value="access_card">บัตรเข้า-ออก (Access Card)</option>
                        </select>
                    </div>

                    {{-- Write Data Fields --}}
                    <div class="space-y-4 mb-6">
                        {{-- Card Number (auto-filled) --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                เลขบัตร (Card Number)
                            </label>
                            <input type="text"
                                   value="{{ $nfcCard->card_number }}"
                                   readonly
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg text-tr-ink font-mono bg-tr-sunken">
                        </div>

                        {{-- URL (for URL template) --}}
                        <template x-if="selectedTemplate === 'url_shortcut'">
                            <div>
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    URL ที่จะเขียน
                                </label>
                                <input type="url"
                                       x-model="writeData.url"
                                       placeholder="https://example.com"
                                       class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                            </div>
                        </template>

                        {{-- Custom Text --}}
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                ข้อความเพิ่มเติม (ถ้ามี)
                            </label>
                            <input type="text"
                                   x-model="writeData.customText"
                                   placeholder="ข้อความที่ต้องการเขียนลงบัตร"
                                   class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                        </div>
                    </div>

                    {{-- Write Status --}}
                    <div class="mb-6">
                        <div class="flex items-center justify-center p-6 rounded-xl transition-all duration-300"
                             :class="{
                                 'bg-tr-sunken': writeState === 'idle',
                                 'animate-pulse bg-tr-raised': writeState === 'writing',
                                 'bg-tr-success-soft': writeState === 'success',
                                 'bg-tr-danger-soft': writeState === 'error'
                             }">
                            <div class="text-center">
                                <template x-if="writeState === 'idle'">
                                    <p class="text-tr-muted">พร้อมเขียนข้อมูล</p>
                                </template>
                                <template x-if="writeState === 'writing'">
                                    <p class="text-tr-gold-ink flex items-center gap-2">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        กำลังเขียน... แตะบัตรค้างไว้
                                    </p>
                                </template>
                                <template x-if="writeState === 'success'">
                                    <p class="text-tr-success flex items-center gap-2">
                                        <i class="fas fa-check-circle"></i>
                                        เขียนข้อมูลสำเร็จ!
                                    </p>
                                </template>
                                <template x-if="writeState === 'error'">
                                    <p class="text-tr-danger flex items-center gap-2">
                                        <i class="fas fa-times-circle"></i>
                                        <span x-text="writeError"></span>
                                    </p>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Write Buttons --}}
                    <div class="flex gap-4">
                        <button type="button"
                                @click="generateAndWrite()"
                                :disabled="writeState === 'writing' || !nfcSupported || !cardUID"
                                class="flex-1 px-6 py-3 rounded-lg font-semibold transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-pen"></i>
                            <span x-text="writeState === 'writing' ? 'กำลังเขียน...' : 'เขียนข้อมูลลงบัตร'"></span>
                        </button>
                    </div>

                    <p class="text-xs text-tr-muted mt-3 text-center">
                        <i class="fas fa-info-circle mr-1"></i>
                        ต้องอ่านบัตรก่อนเพื่อให้ได้ NFC UID สำหรับสร้างรหัสป้องกันปลอม
                    </p>
                </div>
            </div>

            {{-- Step 3: จับคู่กับผู้ใช้ --}}
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink flex items-center gap-3">
                        <span class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center text-sm font-bold bg-tr-raised border border-tr-gold-line">3</span>
                        จับคู่บัตรกับผู้ใช้
                    </h2>
                    <p class="text-sm text-tr-muted mt-2">เลือกผู้ใช้ที่ต้องการจับคู่กับบัตรนี้</p>
                </div>

                <div class="p-6">
                    @if($nfcCard->isPaired())
                        {{-- Already Paired --}}
                        <div class="p-4 rounded-lg border border-tr-success mb-6 bg-tr-success-soft">
                            <div class="flex items-center gap-4">
                                <div class="w-12 h-12 rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line">
                                    {{ substr($nfcCard->user?->name ?? '?', 0, 2) }}
                                </div>
                                <div class="flex-1">
                                    <p class="font-semibold text-tr-ink">{{ $nfcCard->user?->name ?? 'Unknown' }}</p>
                                    <p class="text-sm text-tr-muted">{{ $nfcCard->user?->email ?? '' }}</p>
                                </div>
                                <span class="px-3 py-1 text-white text-xs font-semibold rounded-full bg-tr-success-fill">จับคู่แล้ว</span>
                            </div>
                        </div>

                        <form action="{{ route('admin.nfc-cards.unpair', $nfcCard) }}" method="POST">
                            @csrf
                            <button type="submit"
                                    onclick="return confirm('ยืนยันยกเลิกการจับคู่บัตรนี้?')"
                                    class="w-full px-6 py-3 hover:opacity-90 text-white rounded-lg font-semibold transition-all flex items-center justify-center gap-2 bg-tr-danger-fill">
                                <i class="fas fa-unlink"></i>
                                ยกเลิกการจับคู่
                            </button>
                        </form>
                    @else
                        {{-- User Selection --}}
                        <form action="{{ route('admin.nfc-cards.pair', $nfcCard) }}" method="POST">
                            @csrf

                            {{-- Search Box --}}
                            <div class="mb-4">
                                <label class="block text-sm font-medium text-tr-ink mb-2">
                                    <i class="fas fa-search mr-1"></i>
                                    ค้นหาผู้ใช้
                                </label>
                                <input type="text"
                                       x-model="userSearch"
                                       placeholder="ค้นหาด้วย ชื่อ, อีเมล, หรือรหัสผู้ใช้..."
                                       class="w-full px-4 py-3 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                            </div>

                            {{-- Selected User Display with Business Card Preview --}}
                            <div x-show="selectedUser" x-transition class="p-4 rounded-lg border border-tr-success mb-4 bg-tr-success-soft">
                                <div class="flex items-center justify-between mb-4">
                                    <h4 class="font-semibold text-tr-success flex items-center gap-2">
                                        <i class="fas fa-address-card"></i>
                                        นามบัตรที่จะเขียนลงบัตร NFC
                                    </h4>
                                    <button type="button"
                                            @click="selectedUser = null"
                                            class="text-tr-danger hover:text-tr-danger">
                                        <i class="fas fa-times-circle"></i>
                                    </button>
                                </div>

                                {{-- Business Card Preview --}}
                                <div class="rounded-lg p-4 bg-tr-surface">
                                    <div class="flex items-start gap-4">
                                        <div class="w-16 h-16 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-xl shrink-0 bg-tr-raised border border-tr-gold-line">
                                            <span x-text="selectedUser ? selectedUser.name.substring(0, 2).toUpperCase() : ''"></span>
                                        </div>
                                        <div class="flex-1 space-y-1">
                                            <div class="font-bold text-lg text-tr-ink" x-text="selectedUser ? selectedUser.name : ''"></div>
                                            <div class="text-sm text-tr-muted flex items-center gap-2" x-show="selectedUser && selectedUser.member_number">
                                                <i class="fas fa-id-badge text-tr-info"></i>
                                                <span x-text="selectedUser ? selectedUser.member_number : ''"></span>
                                            </div>
                                            <div class="text-sm text-tr-muted flex items-center gap-2" x-show="selectedUser && selectedUser.phone">
                                                <i class="fas fa-phone text-tr-success"></i>
                                                <span x-text="selectedUser ? selectedUser.phone : ''"></span>
                                            </div>
                                            <div class="text-sm text-tr-muted flex items-center gap-2">
                                                <i class="fas fa-envelope text-tr-danger"></i>
                                                <span x-text="selectedUser ? selectedUser.email : ''"></span>
                                            </div>
                                            <div class="text-sm text-tr-muted flex items-center gap-2" x-show="selectedUser && selectedUser.line_id">
                                                <i class="fab fa-line text-tr-success"></i>
                                                <span x-text="selectedUser ? selectedUser.line_id : ''"></span>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Referral Link Preview --}}
                                    <div class="mt-4 p-3 rounded-lg border border-tr-warning bg-tr-warning-soft">
                                        <div class="text-xs text-tr-warning mb-1 flex items-center gap-1">
                                            <i class="fas fa-link"></i>
                                            Referral Link (เมื่อแตะบัตรจะไปหน้านี้)
                                        </div>
                                        <div class="font-mono text-xs text-tr-warning break-all" x-text="getReferralUrl()"></div>
                                    </div>
                                </div>

                                <input type="hidden" name="user_id" x-bind:value="selectedUser ? selectedUser.id : ''">
                            </div>

                            {{-- Users List --}}
                            <div class="border border-tr-border rounded-lg overflow-hidden max-h-64 overflow-y-auto mb-4">
                                <template x-for="user in filteredUsers" :key="user.id">
                                    <div @click="selectedUser = user"
                                         :class="selectedUser && selectedUser.id === user.id ? 'border-l-4 border-tr-success bg-tr-success-soft' : 'hover:bg-tr-sunken'"
                                         class="p-3 border-b border-tr-border cursor-pointer transition-colors">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-tr-gold-ink font-bold text-xs bg-tr-raised border border-tr-gold-line">
                                                <span x-text="user.name.substring(0, 2).toUpperCase()"></span>
                                            </div>
                                            <div class="flex-1">
                                                <div class="font-medium text-sm text-tr-ink" x-text="user.name"></div>
                                                <div class="text-xs text-tr-muted" x-text="user.email"></div>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <div x-show="filteredUsers.length === 0"
                                     class="p-8 text-center text-tr-muted">
                                    <i class="fas fa-search text-3xl mb-2 text-tr-muted"></i>
                                    <p class="text-sm">ไม่พบผู้ใช้ที่ตรงกับคำค้นหา</p>
                                </div>
                            </div>

                            <button type="submit"
                                    x-bind:disabled="!selectedUser"
                                    class="w-full px-6 py-3 text-white rounded-lg font-semibold transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-success-fill">
                                <i class="fas fa-link"></i>
                                จับคู่บัตรกับผู้ใช้
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            {{-- Step 4: บันทึกข้อมูล NFC ลงระบบ --}}
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h2 class="text-xl font-bold text-tr-ink flex items-center gap-3">
                        <span class="w-8 h-8 text-tr-gold-ink rounded-full flex items-center justify-center text-sm font-bold bg-tr-raised border border-tr-gold-line">4</span>
                        บันทึกข้อมูล NFC ลงระบบ
                    </h2>
                    <p class="text-sm text-tr-muted mt-2">บันทึก NFC UID และรหัสป้องกันปลอมลงฐานข้อมูล</p>
                </div>

                <div class="p-6">
                    {{-- Save Status --}}
                    <div class="mb-6">
                        <div class="flex items-center justify-center p-6 rounded-xl transition-all duration-300"
                             :class="{
                                 'bg-tr-sunken': saveState === 'idle',
                                 'animate-pulse bg-tr-warning-soft': saveState === 'saving',
                                 'bg-tr-success-soft': saveState === 'success',
                                 'bg-tr-danger-soft': saveState === 'error'
                             }">
                            <div class="text-center">
                                <template x-if="saveState === 'idle'">
                                    <div>
                                        <p class="text-tr-muted mb-2">ข้อมูลที่จะบันทึก:</p>
                                        <div class="text-left text-sm space-y-1">
                                            <p><span class="text-tr-muted">NFC UID:</span> <span class="font-mono font-semibold" x-text="cardUID || '-'"></span></p>
                                            <p><span class="text-tr-muted">Anti-Counterfeit Code:</span> <span class="font-mono text-xs" x-text="antiCounterfeitCode ? antiCounterfeitCode.substring(0, 16) + '...' : '-'"></span></p>
                                            <p><span class="text-tr-muted">Signature:</span> <span class="font-mono text-xs" x-text="signature ? signature.substring(0, 16) + '...' : '-'"></span></p>
                                        </div>
                                    </div>
                                </template>
                                <template x-if="saveState === 'saving'">
                                    <p class="text-tr-warning flex items-center gap-2">
                                        <i class="fas fa-spinner fa-spin"></i>
                                        กำลังบันทึก...
                                    </p>
                                </template>
                                <template x-if="saveState === 'success'">
                                    <p class="text-tr-success flex items-center gap-2">
                                        <i class="fas fa-check-circle"></i>
                                        บันทึกข้อมูลสำเร็จ!
                                    </p>
                                </template>
                                <template x-if="saveState === 'error'">
                                    <p class="text-tr-danger flex items-center gap-2">
                                        <i class="fas fa-times-circle"></i>
                                        <span x-text="saveError"></span>
                                    </p>
                                </template>
                            </div>
                        </div>
                    </div>

                    <button type="button"
                            @click="saveToDatabase()"
                            :disabled="saveState === 'saving' || !cardUID || !antiCounterfeitCode"
                            class="w-full px-6 py-3 text-white rounded-lg font-semibold transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-warning-fill">
                        <i class="fas fa-database"></i>
                        <span x-text="saveState === 'saving' ? 'กำลังบันทึก...' : 'บันทึกลงฐานข้อมูล'"></span>
                    </button>

                    <p class="text-xs text-tr-muted mt-3 text-center">
                        <i class="fas fa-info-circle mr-1"></i>
                        ต้องเขียนข้อมูลลงบัตรก่อนเพื่อให้ได้รหัสป้องกันปลอม
                    </p>
                </div>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Card Preview --}}
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="font-semibold text-white/85 mb-4">ข้อมูลบัตร</h3>

                <div class="space-y-3">
                    <div>
                        <div class="text-xs text-white/85 mb-1">เลขบัตร</div>
                        <div class="font-mono font-bold text-lg">{{ $nfcCard->card_number }}</div>
                    </div>

                    @if($nfcCard->card_name)
                        <div>
                            <div class="text-xs text-white/85 mb-1">ชื่อบัตร</div>
                            <div class="font-semibold">{{ $nfcCard->card_name }}</div>
                        </div>
                    @endif

                    <div>
                        <div class="text-xs text-white/85 mb-1">ประเภท</div>
                        <div class="font-semibold">{{ $nfcCard->card_type_label }}</div>
                    </div>

                    <div>
                        <div class="text-xs text-white/85 mb-1">สถานะ</div>
                        <span class="px-2 py-1 text-xs font-semibold rounded-full @if($nfcCard->status === 'active') bg-tr-success-fill @elseif($nfcCard->status === 'blocked') bg-tr-danger-fill @else bg-white/15 @endif">
                            {{ $nfcCard->status_label }}
                        </span>
                    </div>

                    <div>
                        <div class="text-xs text-white/85 mb-1">ยอดเงินคงเหลือ</div>
                        <div class="text-2xl font-bold">฿{{ number_format($nfcCard->balance, 2) }}</div>
                    </div>

                    @if($nfcCard->nfc_uid)
                        <div>
                            <div class="text-xs text-white/85 mb-1">NFC UID (ในระบบ)</div>
                            <div class="font-mono text-sm">{{ $nfcCard->nfc_uid }}</div>
                        </div>
                    @endif

                    @if($nfcCard->nfc_written_at)
                        <div>
                            <div class="text-xs text-white/85 mb-1">เขียนข้อมูลเมื่อ</div>
                            <div class="text-sm">{{ $nfcCard->nfc_written_at->diffForHumans() }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Status Checklist --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-tasks text-tr-info"></i>
                    สถานะการดำเนินการ
                </h3>
                <ul class="space-y-3">
                    <li class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center"
                              :class="cardUID ? 'text-tr-success bg-tr-success-soft' : 'text-tr-muted bg-tr-sunken'">
                            <i :class="cardUID ? 'fas fa-check' : 'fas fa-circle'" class="text-xs"></i>
                        </span>
                        <span :class="cardUID ? 'text-tr-success' : 'text-tr-muted'">อ่านบัตร NFC</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center"
                              :class="antiCounterfeitCode ? 'text-tr-success bg-tr-success-soft' : 'text-tr-muted bg-tr-sunken'">
                            <i :class="antiCounterfeitCode ? 'fas fa-check' : 'fas fa-circle'" class="text-xs"></i>
                        </span>
                        <span :class="antiCounterfeitCode ? 'text-tr-success' : 'text-tr-muted'">เขียนข้อมูลลงบัตร</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center {{ $nfcCard->isPaired() ? 'text-tr-success bg-tr-success-soft' : 'text-tr-muted bg-tr-sunken' }}">
                            <i class="fas {{ $nfcCard->isPaired() ? 'fa-check' : 'fa-circle' }} text-xs"></i>
                        </span>
                        <span class="{{ $nfcCard->isPaired() ? 'text-tr-success' : 'text-tr-muted' }}">จับคู่กับผู้ใช้</span>
                    </li>
                    <li class="flex items-center gap-3">
                        <span class="w-6 h-6 rounded-full flex items-center justify-center"
                              :class="saveState === 'success' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-muted bg-tr-sunken'">
                            <i :class="saveState === 'success' ? 'fas fa-check' : 'fas fa-circle'" class="text-xs"></i>
                        </span>
                        <span :class="saveState === 'success' ? 'text-tr-success' : 'text-tr-muted'">บันทึกลงระบบ</span>
                    </li>
                </ul>
            </div>

            {{-- Help Card --}}
            <div class="rounded-xl p-6 border border-tr-info bg-tr-info-soft">
                <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                    <i class="fas fa-question-circle text-tr-info"></i>
                    วิธีใช้งาน
                </h3>
                <ol class="space-y-2 text-sm text-tr-ink list-decimal list-inside">
                    <li>กด "เริ่มอ่านบัตร NFC" แล้วแตะบัตร</li>
                    <li>รอจนได้ NFC UID</li>
                    <li>กด "เขียนข้อมูลลงบัตร" แล้วแตะบัตรอีกครั้ง</li>
                    <li>เลือกผู้ใช้และกดจับคู่</li>
                    <li>กด "บันทึกลงฐานข้อมูล"</li>
                </ol>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
function nfcPairAndWrite() {
    return {
        // NFC Support
        nfcSupported: 'NDEFReader' in window,

        // Read State
        readState: 'idle', // idle, reading, success, error
        cardUID: '{{ $nfcCard->nfc_uid }}' || null,
        cardInfo: null,
        ndefReader: null,
        readAbortController: null,

        // Write State
        writeState: 'idle', // idle, writing, success, error
        writeError: '',
        selectedTemplate: 'member_card',
        writeData: {
            url: '{{ route("nfc.verify", ["card" => $nfcCard->card_number]) }}',
            customText: '',
        },

        // Anti-Counterfeit
        antiCounterfeitCode: '{{ $nfcCard->anti_counterfeit_code }}' || null,
        signature: '{{ $nfcCard->nfc_signature }}' || null,

        // Save State
        saveState: 'idle', // idle, saving, success, error
        saveError: '',

        // User Selection
        userSearch: '',
        selectedUser: null,
        users: @json($users ?? []),

        // Referral URL
        referralBaseUrl: '{{ $referralBaseUrl ?? route("register") }}',

        // Computed
        get readStatusText() {
            switch(this.readState) {
                case 'idle': return 'พร้อมอ่านบัตร';
                case 'reading': return 'กำลังรอบัตร NFC... แตะบัตรเดี๋ยวนี้';
                case 'success': return 'อ่านบัตรสำเร็จ!';
                case 'error': return 'เกิดข้อผิดพลาด กรุณาลองใหม่';
                default: return '';
            }
        },

        get filteredUsers() {
            if (!this.userSearch) return this.users;
            const query = this.userSearch.toLowerCase();
            return this.users.filter(user =>
                user.name.toLowerCase().includes(query) ||
                user.email.toLowerCase().includes(query) ||
                (user.id + '').includes(query)
            );
        },

        // สร้าง Referral URL จาก member_number ของ user ที่เลือก
        getReferralUrl() {
            if (!this.selectedUser || !this.selectedUser.member_number) {
                return this.referralBaseUrl;
            }
            return `${this.referralBaseUrl}?ref=${this.selectedUser.member_number}`;
        },

        // Methods
        async startReading() {
            if (!this.nfcSupported) {
                alert('เบราว์เซอร์ไม่รองรับ Web NFC');
                return;
            }

            try {
                this.readState = 'reading';
                this.ndefReader = new NDEFReader();
                this.readAbortController = new AbortController();

                await this.ndefReader.scan({ signal: this.readAbortController.signal });

                this.ndefReader.addEventListener('reading', ({ serialNumber, message }) => {
                    console.log('NFC Reading:', serialNumber, message);

                    // Get UID
                    this.cardUID = serialNumber;

                    // Get card info
                    this.cardInfo = {
                        cardType: this.detectCardType(serialNumber),
                        memorySize: null,
                        isWritable: true,
                        recordsCount: message.records.length,
                    };

                    this.readState = 'success';

                    // Stop scanning after successful read
                    this.stopReading();
                });

                this.ndefReader.addEventListener('readingerror', () => {
                    this.readState = 'error';
                    console.error('NFC reading error');
                });

            } catch (error) {
                console.error('NFC Error:', error);
                this.readState = 'error';

                if (error.name === 'NotAllowedError') {
                    alert('กรุณาอนุญาตการใช้งาน NFC');
                } else if (error.name === 'NotSupportedError') {
                    alert('อุปกรณ์ไม่รองรับ NFC');
                }
            }
        },

        stopReading() {
            if (this.readAbortController) {
                this.readAbortController.abort();
                this.readAbortController = null;
            }
            if (this.readState === 'reading') {
                this.readState = 'idle';
            }
        },

        detectCardType(serialNumber) {
            // Simple detection based on UID length
            const uidLength = serialNumber.replace(/:/g, '').length / 2;
            if (uidLength === 4) return 'MIFARE_CLASSIC';
            if (uidLength === 7) return 'NTAG213/215/216';
            return 'Unknown';
        },

        async generateAndWrite() {
            if (!this.nfcSupported || !this.cardUID) {
                alert('กรุณาอ่านบัตรก่อน');
                return;
            }

            try {
                this.writeState = 'writing';

                // Step 1: Generate anti-counterfeit code from server
                const codeResponse = await fetch('{{ route("admin.nfc-cards.generate-anti-counterfeit") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        card_number: '{{ $nfcCard->card_number }}',
                        uid: this.cardUID,
                    }),
                });

                const codeData = await codeResponse.json();

                if (!codeData.success) {
                    throw new Error(codeData.message || 'Failed to generate code');
                }

                this.antiCounterfeitCode = codeData.code;
                this.signature = codeData.signature;

                // Step 2: Write to NFC card
                const ndefWriter = new NDEFReader();

                // Build NDEF records
                const records = [];

                // 🔗 URL Record - Referral Link (เมื่อแตะบัตรจะไปหน้าชวนคน)
                // ใช้ referral URL ถ้าเลือก user แล้ว, ไม่งั้นใช้ verification URL
                let primaryUrl;
                if (this.selectedUser && this.selectedUser.member_number) {
                    // Referral URL - ไปหน้าสมัครสมาชิกพร้อม referral code
                    primaryUrl = this.getReferralUrl();
                } else {
                    // Verification URL - ตรวจสอบบัตร
                    primaryUrl = `{{ route("nfc.verify", ["card" => $nfcCard->card_number]) }}?code=${this.antiCounterfeitCode.substring(0, 16)}`;
                }
                records.push({
                    recordType: 'url',
                    data: primaryUrl,
                });

                // 👤 นามบัตรของลูกค้า (ถ้าเลือก user แล้ว)
                if (this.selectedUser) {
                    // ชื่อ
                    records.push({
                        recordType: 'text',
                        data: `NAME:${this.selectedUser.name}`,
                        lang: 'th',
                    });

                    // Member Number
                    if (this.selectedUser.member_number) {
                        records.push({
                            recordType: 'text',
                            data: `MEMBER:${this.selectedUser.member_number}`,
                            lang: 'en',
                        });
                    }

                    // เบอร์โทร
                    if (this.selectedUser.phone) {
                        records.push({
                            recordType: 'text',
                            data: `TEL:${this.selectedUser.phone}`,
                            lang: 'en',
                        });
                    }

                    // อีเมล
                    if (this.selectedUser.email) {
                        records.push({
                            recordType: 'text',
                            data: `EMAIL:${this.selectedUser.email}`,
                            lang: 'en',
                        });
                    }

                    // LINE ID
                    if (this.selectedUser.line_id) {
                        records.push({
                            recordType: 'text',
                            data: `LINE:${this.selectedUser.line_id}`,
                            lang: 'en',
                        });
                    }
                }

                // 🔐 Card Info & Anti-Counterfeit
                records.push({
                    recordType: 'text',
                    data: `TP-NFC:${this.cardUID}:${this.antiCounterfeitCode.substring(0, 8)}`,
                    lang: 'en',
                });

                // Custom text if provided
                if (this.writeData.customText) {
                    records.push({
                        recordType: 'text',
                        data: this.writeData.customText,
                        lang: 'th',
                    });
                }

                await ndefWriter.write({ records });

                this.writeState = 'success';

            } catch (error) {
                console.error('Write Error:', error);
                this.writeState = 'error';
                this.writeError = error.message || 'เกิดข้อผิดพลาดในการเขียน';
            }
        },

        async saveToDatabase() {
            if (!this.cardUID || !this.antiCounterfeitCode) {
                alert('กรุณาอ่านและเขียนบัตรก่อน');
                return;
            }

            try {
                this.saveState = 'saving';

                const response = await fetch('{{ route("admin.nfc-cards.save-nfc-uid", $nfcCard) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        nfc_uid: this.cardUID,
                        anti_counterfeit_code: this.antiCounterfeitCode,
                        signature: this.signature,
                    }),
                });

                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to save');
                }

                this.saveState = 'success';

                // Also save card info if available
                if (this.cardInfo) {
                    await fetch('{{ route("admin.nfc-cards.save-card-info", $nfcCard) }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        },
                        body: JSON.stringify({
                            card_type_detected: this.cardInfo.cardType,
                            memory_size: this.cardInfo.memorySize,
                            ndef_writeable: this.cardInfo.isWritable,
                            ndef_records_count: this.cardInfo.recordsCount,
                            nfc_uid: this.cardUID,
                        }),
                    });
                }

            } catch (error) {
                console.error('Save Error:', error);
                this.saveState = 'error';
                this.saveError = error.message || 'เกิดข้อผิดพลาดในการบันทึก';
            }
        },
    };
}
</script>
@endpush
@endsection
