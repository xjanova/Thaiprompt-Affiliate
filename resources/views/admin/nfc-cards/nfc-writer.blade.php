@extends('layouts.admin-v3')

@section('title', 'NFC Writer - เขียนข้อมูลลงบัตร')

@section('content')
<div class="" x-data="nfcWriter()">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-2">
                <i class="fas fa-edit text-tr-info"></i>
                NFC Writer - เขียนข้อมูลลงบัตร
            </h1>
            <p class="text-tr-muted mt-1">
                เลือกประเภทข้อมูลและเขียนลงบัตร NFC
            </p>
        </div>
        <div class="mt-4 md:mt-0">
            <a href="{{ route('admin.nfc-cards.index') }}"
               class="inline-flex items-center px-4 py-2 hover:bg-tr-sunken rounded-lg transition bg-tr-surface border border-tr-border text-tr-ink">
                <i class="fas fa-arrow-left mr-2"></i>
                กลับ
            </a>
        </div>
    </div>

    {{-- Web NFC Support Check --}}
    <template x-if="!isNfcSupported">
        <div class="border border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft">
            <div class="flex items-center gap-3">
                <i class="fas fa-exclamation-triangle text-2xl"></i>
                <div>
                    <h3 class="font-bold">เบราว์เซอร์ไม่รองรับ Web NFC</h3>
                    <p class="text-sm mt-1">กรุณาใช้ Chrome บน Android หรือเปิดใช้งาน Web NFC flag ใน chrome://flags</p>
                </div>
            </div>
        </div>
    </template>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Left Column: Template Selection & Form --}}
        <div class="lg:col-span-2 space-y-6">

            {{-- Step 1: เลือกประเภทข้อมูล --}}
            <div class="rounded-xl overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full flex items-center justify-center text-sm bg-white/15">1</span>
                        เลือกประเภทข้อมูล
                    </h2>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                        @foreach(config('nfc-templates.templates') as $key => $template)
                        <button type="button"
                                @click="selectTemplate('{{ $key }}')"
                                :class="{
                                    'ring-2 ring-tr-gold-line bg-tr-info-soft': selectedTemplate === '{{ $key }}',
                                    'hover:bg-tr-sunken': selectedTemplate !== '{{ $key }}'
                                }"
                                class="p-4 rounded-xl border border-tr-border transition-all text-center group">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-full bg-{{ $template['color'] }}-100  dark:bg-{{ $template['color'] }}-900/30 flex items-center justify-center">
                                <i class="fas {{ $template['icon'] }}  text-{{ $template['color'] }}-500 text-xl"></i>
                            </div>
                            <h3 class="font-medium text-tr-ink text-sm">{{ $template['name'] }}</h3>
                            <p class="text-xs text-tr-muted mt-1">{{ $template['name_en'] }}</p>
                        </button>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Step 2: กรอกข้อมูล --}}
            <div class="rounded-xl overflow-hidden bg-tr-surface" x-show="selectedTemplate" x-transition>
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full flex items-center justify-center text-sm bg-white/15">2</span>
                        กรอกข้อมูล
                        <span class="ml-2 text-white/85" x-text="templates[selectedTemplate]?.name || ''"></span>
                    </h2>
                </div>
                <div class="p-6">
                    {{-- Dynamic Form Fields --}}
                    @foreach(config('nfc-templates.templates') as $key => $template)
                    <div x-show="selectedTemplate === '{{ $key }}'" class="space-y-4">
                        <p class="text-sm text-tr-muted mb-4">
                            <i class="fas fa-info-circle mr-1"></i>
                            {{ $template['description'] }}
                        </p>

                        @foreach($template['fields'] as $fieldKey => $field)
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                {{ $field['label'] }}
                                @if($field['required'] ?? false)
                                <span class="text-tr-danger">*</span>
                                @endif
                            </label>

                            @if(($field['type'] ?? 'text') === 'select')
                                <select x-model="formData.{{ $fieldKey }}"
                                        class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                                    <option value="">-- เลือก --</option>
                                    @foreach($field['options'] ?? [] as $optValue => $optLabel)
                                    <option value="{{ $optValue }}">{{ $optLabel }}</option>
                                    @endforeach
                                </select>
                            @elseif(($field['type'] ?? 'text') === 'textarea')
                                <textarea x-model="formData.{{ $fieldKey }}"
                                          rows="3"
                                          placeholder="{{ $field['placeholder'] ?? '' }}"
                                          class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface"></textarea>
                            @elseif(($field['type'] ?? 'text') === 'checkbox')
                                <label class="inline-flex items-center">
                                    <input type="checkbox"
                                           x-model="formData.{{ $fieldKey }}"
                                           class="w-5 h-5 rounded border-tr-field text-tr-info focus:ring-tr-gold-line">
                                    <span class="ml-2 text-tr-ink">{{ $field['label'] }}</span>
                                </label>
                            @else
                                <input type="{{ $field['type'] ?? 'text' }}"
                                       x-model="formData.{{ $fieldKey }}"
                                       placeholder="{{ $field['placeholder'] ?? '' }}"
                                       class="w-full px-4 py-3 rounded-lg border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent bg-tr-surface">
                            @endif
                        </div>
                        @endforeach
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Step 3: อ่านและเขียน NFC --}}
            <div class="rounded-xl overflow-hidden bg-tr-surface" x-show="selectedTemplate" x-transition>
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                        <span class="w-8 h-8 rounded-full flex items-center justify-center text-sm bg-white/15">3</span>
                        อ่านและเขียน NFC
                    </h2>
                </div>
                <div class="p-6">
                    {{-- NFC Status --}}
                    <div class="flex items-center justify-center mb-6">
                        <div class="text-center">
                            {{-- NFC Animation --}}
                            <div class="relative w-32 h-32 mx-auto mb-4">
                                <div class="absolute inset-0 rounded-full border-4 border-tr-border"></div>
                                <div x-show="isScanning"
                                     class="absolute inset-0 rounded-full border-4 border-tr-info"></div>
                                <div class="absolute inset-0 flex items-center justify-center">
                                    <i class="fas fa-wifi text-4xl"
                                       :class="{
                                           'text-tr-muted': !isScanning && !nfcUid,
                                           'text-tr-info animate-pulse': isScanning,
                                           'text-tr-success': nfcUid && !isScanning
                                       }"></i>
                                </div>
                            </div>

                            {{-- Status Text --}}
                            <p class="text-lg font-medium"
                               :class="{
                                   'text-tr-muted': !isScanning && !nfcUid,
                                   'text-tr-info': isScanning,
                                   'text-tr-success': nfcUid && !isScanning
                               }">
                                <span x-show="!isScanning && !nfcUid">พร้อมสแกน</span>
                                <span x-show="isScanning">กำลังรอบัตร NFC...</span>
                                <span x-show="nfcUid && !isScanning">พบบัตร NFC</span>
                            </p>

                            {{-- NFC UID --}}
                            <template x-if="nfcUid">
                                <div class="mt-2 px-4 py-2 rounded-lg inline-block bg-tr-sunken">
                                    <span class="text-sm text-tr-muted">UID:</span>
                                    <span class="font-mono font-bold text-tr-ink" x-text="nfcUid"></span>
                                </div>
                            </template>
                        </div>
                    </div>

                    {{-- Action Buttons --}}
                    <div class="flex flex-col sm:flex-row gap-4 justify-center">
                        {{-- Read Button --}}
                        <button type="button"
                                @click="startReading()"
                                :disabled="isScanning || isWriting"
                                class="px-6 py-3 hover:bg-tr-primary-hover rounded-lg font-medium transition flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                            <i class="fas" :class="isScanning ? 'fa-spinner fa-spin' : 'fa-broadcast-tower'"></i>
                            <span x-text="isScanning ? 'กำลังสแกน...' : 'อ่านบัตร NFC'"></span>
                        </button>

                        {{-- Write Button --}}
                        <button type="button"
                                @click="writeToNfc()"
                                :disabled="!nfcUid || isWriting || !isFormValid()"
                                class="px-6 py-3 hover:opacity-90 text-white rounded-lg font-medium transition flex items-center justify-center gap-2 bg-tr-success-fill">
                            <i class="fas" :class="isWriting ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                            <span x-text="isWriting ? 'กำลังเขียน...' : 'เขียนลงบัตร'"></span>
                        </button>

                        {{-- Stop Button --}}
                        <button type="button"
                                x-show="isScanning"
                                @click="stopReading()"
                                class="px-6 py-3 hover:opacity-90 text-white rounded-lg font-medium transition flex items-center justify-center gap-2 bg-tr-danger-fill">
                            <i class="fas fa-stop"></i>
                            หยุดสแกน
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Right Column: Preview & Status --}}
        <div class="space-y-6">
            {{-- Preview Card --}}
            <div class="rounded-xl overflow-hidden sticky top-6 bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                        <i class="fas fa-eye"></i>
                        ตัวอย่างข้อมูล
                    </h2>
                </div>
                <div class="p-6">
                    <template x-if="!selectedTemplate">
                        <div class="text-center text-tr-muted py-8">
                            <i class="fas fa-hand-pointer text-4xl mb-3 opacity-50"></i>
                            <p>เลือกประเภทข้อมูลเพื่อดูตัวอย่าง</p>
                        </div>
                    </template>

                    <template x-if="selectedTemplate">
                        <div class="space-y-3">
                            {{-- Template Icon --}}
                            <div class="text-center mb-4">
                                <div class="w-16 h-16 mx-auto rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas text-tr-gold-ink text-2xl" :class="templates[selectedTemplate]?.icon"></i>
                                </div>
                                <h3 class="mt-2 font-bold text-tr-ink" x-text="templates[selectedTemplate]?.name"></h3>
                            </div>

                            {{-- NDEF Records Preview --}}
                            <div class="border-t border-tr-border pt-4">
                                <h4 class="text-sm font-medium text-tr-muted mb-2">
                                    <i class="fas fa-list mr-1"></i>
                                    NDEF Records ที่จะเขียน:
                                </h4>
                                <div class="space-y-2 max-h-64 overflow-y-auto">
                                    <template x-for="(record, index) in previewRecords" :key="index">
                                        <div class="px-3 py-2 rounded-lg text-sm bg-tr-sunken">
                                            <span class="inline-block px-2 py-0.5 text-xs rounded mr-2"
                                                  :class="{
                                                      'text-tr-info bg-tr-info-soft': record.type === 'text',
                                                      'text-tr-success bg-tr-success-soft': record.type === 'url'
                                                  }"
                                                  x-text="record.type.toUpperCase()"></span>
                                            <span class="text-tr-ink break-all" x-text="record.data"></span>
                                        </div>
                                    </template>
                                    <template x-if="previewRecords.length === 0">
                                        <p class="text-tr-muted text-sm italic">กรอกข้อมูลเพื่อดูตัวอย่าง</p>
                                    </template>
                                </div>
                            </div>

                            {{-- Estimated Size --}}
                            <div class="border-t border-tr-border pt-4 mt-4">
                                <div class="flex justify-between text-sm">
                                    <span class="text-tr-muted">ขนาดโดยประมาณ:</span>
                                    <span class="font-medium"
                                          :class="estimatedSize > 144 ? 'text-tr-warning' : 'text-tr-success'"
                                          x-text="estimatedSize + ' bytes'"></span>
                                </div>
                                <div class="mt-2 h-2 rounded-full overflow-hidden bg-tr-sunken">
                                    <div class="h-full transition-all bg-tr-navy"
                                         :style="'width: ' + Math.min(100, (estimatedSize / 144) * 100) + '%'"></div>
                                </div>
                                <p class="text-xs text-tr-muted mt-1">
                                    NTAG213: 144 bytes | NTAG215: 504 bytes | NTAG216: 888 bytes
                                </p>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Write History --}}
            <div class="rounded-xl overflow-hidden bg-tr-surface">
                <div class="px-6 py-4 bg-tr-navy">
                    <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                        <i class="fas fa-history"></i>
                        ประวัติการเขียน
                    </h2>
                </div>
                <div class="p-6">
                    <template x-if="writeHistory.length === 0">
                        <p class="text-center text-tr-muted py-4">
                            ยังไม่มีประวัติการเขียน
                        </p>
                    </template>
                    <div class="space-y-3 max-h-64 overflow-y-auto">
                        <template x-for="(item, index) in writeHistory" :key="index">
                            <div class="flex items-center gap-3 p-3 rounded-lg bg-tr-sunken">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center"
                                     :class="item.success ? 'bg-tr-success-soft' : 'bg-tr-danger-soft'">
                                    <i class="fas"
                                       :class="item.success ? 'fa-check text-tr-success' : 'fa-times text-tr-danger'"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p class="font-medium text-tr-ink text-sm" x-text="item.template"></p>
                                    <p class="text-xs text-tr-muted" x-text="item.uid"></p>
                                </div>
                                <span class="text-xs text-tr-muted" x-text="item.time"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Toast Notification --}}
    <div x-show="toast.show"
         x-transition:enter="transform ease-out duration-300 transition"
         x-transition:enter-start="translate-y-2 opacity-0"
         x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed bottom-6 right-6 z-50">
        <div class="px-6 py-4 rounded-xl flex items-center gap-3"
             :class="{
                 'text-white bg-tr-success-fill': toast.type === 'success',
                 'text-white bg-tr-danger-fill': toast.type === 'error',
                 'text-white bg-tr-info-fill': toast.type === 'info'
             }">
            <i class="fas text-xl"
               :class="{
                   'fa-check-circle': toast.type === 'success',
                   'fa-exclamation-circle': toast.type === 'error',
                   'fa-info-circle': toast.type === 'info'
               }"></i>
            <span x-text="toast.message"></span>
        </div>
    </div>
</div>

@push('scripts')
<script>
function nfcWriter() {
    return {
        // Web NFC Support
        isNfcSupported: 'NDEFReader' in window,

        // Templates Configuration
        templates: @json(config('nfc-templates.templates')),

        // Selected Template
        selectedTemplate: null,

        // Form Data
        formData: {},

        // NFC State
        isScanning: false,
        isWriting: false,
        nfcUid: null,
        nfcReader: null,
        abortController: null,

        // Preview
        previewRecords: [],
        estimatedSize: 0,

        // History
        writeHistory: [],

        // Toast
        toast: {
            show: false,
            message: '',
            type: 'info'
        },

        /**
         * เลือก Template
         */
        selectTemplate(key) {
            this.selectedTemplate = key;
            this.formData = {};
            this.nfcUid = null;
            this.updatePreview();
        },

        /**
         * ตรวจสอบ Form Valid
         */
        isFormValid() {
            if (!this.selectedTemplate) return false;

            const template = this.templates[this.selectedTemplate];
            if (!template) return false;

            // ตรวจสอบ required fields
            for (const [key, field] of Object.entries(template.fields)) {
                if (field.required && !this.formData[key]) {
                    return false;
                }
            }

            return true;
        },

        /**
         * อัพเดท Preview
         */
        updatePreview() {
            if (!this.selectedTemplate) {
                this.previewRecords = [];
                this.estimatedSize = 0;
                return;
            }

            this.previewRecords = this.buildRecords();
            this.estimatedSize = this.calculateSize();
        },

        /**
         * สร้าง NDEF Records
         */
        buildRecords() {
            const template = this.templates[this.selectedTemplate];
            if (!template) return [];

            const records = [];
            const data = this.formData;

            switch (this.selectedTemplate) {
                case 'member_card':
                    if (data.member_id) records.push({ type: 'text', data: `MEMBER:${data.member_id}` });
                    if (data.member_name) records.push({ type: 'text', data: `NAME:${data.member_name}` });
                    if (data.card_number) records.push({ type: 'text', data: `CARD:${data.card_number}` });
                    if (data.rank) records.push({ type: 'text', data: `RANK:${data.rank}` });
                    if (data.expiry_date) records.push({ type: 'text', data: `EXPIRE:${data.expiry_date}` });
                    if (data.card_number) {
                        records.push({ type: 'url', data: `${window.location.origin}/nfc/verify/${data.card_number}` });
                    }
                    break;

                case 'business_card':
                    if (data.name) records.push({ type: 'text', data: `NAME:${data.name}` });
                    if (data.phone) records.push({ type: 'text', data: `TEL:${data.phone}` });
                    if (data.email) records.push({ type: 'text', data: `EMAIL:${data.email}` });
                    if (data.position) records.push({ type: 'text', data: `POSITION:${data.position}` });
                    if (data.company) records.push({ type: 'text', data: `COMPANY:${data.company}` });
                    if (data.website) records.push({ type: 'url', data: data.website });
                    // vCard
                    let vcard = 'BEGIN:VCARD\nVERSION:3.0\n';
                    if (data.name) vcard += `FN:${data.name}\n`;
                    if (data.company) vcard += `ORG:${data.company}\n`;
                    if (data.position) vcard += `TITLE:${data.position}\n`;
                    if (data.phone) vcard += `TEL:${data.phone}\n`;
                    if (data.email) vcard += `EMAIL:${data.email}\n`;
                    if (data.website) vcard += `URL:${data.website}\n`;
                    if (data.address) vcard += `ADR:${data.address}\n`;
                    vcard += 'END:VCARD';
                    records.push({ type: 'text', data: vcard, mediaType: 'text/vcard' });
                    break;

                case 'product_info':
                    if (data.product_name) records.push({ type: 'text', data: `PRODUCT:${data.product_name}` });
                    if (data.sku) records.push({ type: 'text', data: `SKU:${data.sku}` });
                    if (data.price) records.push({ type: 'text', data: `PRICE:${data.price} THB` });
                    if (data.category) records.push({ type: 'text', data: `CATEGORY:${data.category}` });
                    if (data.description) records.push({ type: 'text', data: `DESC:${data.description}` });
                    if (data.product_url) records.push({ type: 'url', data: data.product_url });
                    break;

                case 'access_card':
                    if (data.employee_id) records.push({ type: 'text', data: `EMP:${data.employee_id}` });
                    if (data.employee_name) records.push({ type: 'text', data: `NAME:${data.employee_name}` });
                    if (data.department) records.push({ type: 'text', data: `DEPT:${data.department}` });
                    if (data.access_level) records.push({ type: 'text', data: `ACCESS:${data.access_level}` });
                    if (data.valid_from || data.valid_until) {
                        records.push({ type: 'text', data: `VALID:${data.valid_from || 'N/A'} - ${data.valid_until || 'N/A'}` });
                    }
                    break;

                case 'wifi_share':
                    if (data.ssid && data.password) {
                        const hidden = data.hidden ? 'true' : 'false';
                        const encryption = data.encryption || 'WPA';
                        records.push({
                            type: 'text',
                            data: `WIFI:T:${encryption};S:${data.ssid};P:${data.password};H:${hidden};;`,
                            mediaType: 'application/vnd.wfa.wsc'
                        });
                    }
                    break;

                case 'url_shortcut':
                    if (data.title) records.push({ type: 'text', data: data.title });
                    if (data.url) records.push({ type: 'url', data: data.url });
                    break;

                case 'social_links':
                    if (data.name) records.push({ type: 'text', data: `NAME:${data.name}` });
                    if (data.facebook) records.push({ type: 'url', data: data.facebook });
                    if (data.line) records.push({ type: 'text', data: `LINE:${data.line}` });
                    if (data.instagram) records.push({ type: 'url', data: data.instagram });
                    if (data.twitter) records.push({ type: 'url', data: data.twitter });
                    if (data.tiktok) records.push({ type: 'url', data: data.tiktok });
                    break;
            }

            return records;
        },

        /**
         * คำนวณขนาด
         */
        calculateSize() {
            let size = 0;
            for (const record of this.previewRecords) {
                // Approximate NDEF record size
                size += 3; // Header bytes
                size += new TextEncoder().encode(record.data).length;
            }
            return size;
        },

        /**
         * เริ่มอ่าน NFC
         */
        async startReading() {
            if (!this.isNfcSupported) {
                this.showToast('เบราว์เซอร์ไม่รองรับ Web NFC', 'error');
                return;
            }

            try {
                this.abortController = new AbortController();
                this.nfcReader = new NDEFReader();

                await this.nfcReader.scan({ signal: this.abortController.signal });
                this.isScanning = true;
                this.showToast('กำลังรอบัตร NFC...', 'info');

                this.nfcReader.addEventListener('reading', ({ serialNumber }) => {
                    this.nfcUid = serialNumber.replace(/:/g, '').toUpperCase();
                    this.isScanning = false;
                    this.showToast(`พบบัตร NFC: ${this.nfcUid}`, 'success');
                });

                this.nfcReader.addEventListener('readingerror', () => {
                    this.showToast('ไม่สามารถอ่านบัตร NFC ได้', 'error');
                });

            } catch (error) {
                this.isScanning = false;
                console.error('NFC Error:', error);
                this.showToast('เกิดข้อผิดพลาด: ' + error.message, 'error');
            }
        },

        /**
         * หยุดอ่าน NFC
         */
        stopReading() {
            if (this.abortController) {
                this.abortController.abort();
                this.abortController = null;
            }
            this.isScanning = false;
            this.showToast('หยุดสแกนแล้ว', 'info');
        },

        /**
         * เขียนลง NFC
         */
        async writeToNfc() {
            if (!this.isNfcSupported || !this.nfcUid) {
                this.showToast('กรุณาอ่านบัตร NFC ก่อน', 'error');
                return;
            }

            if (!this.isFormValid()) {
                this.showToast('กรุณากรอกข้อมูลที่จำเป็นให้ครบ', 'error');
                return;
            }

            this.isWriting = true;

            try {
                const writer = new NDEFReader();
                const records = [];

                // สร้าง NDEF records
                for (const record of this.previewRecords) {
                    if (record.type === 'url') {
                        records.push({
                            recordType: 'url',
                            data: record.data
                        });
                    } else if (record.type === 'text') {
                        if (record.mediaType) {
                            records.push({
                                recordType: 'mime',
                                mediaType: record.mediaType,
                                data: new TextEncoder().encode(record.data)
                            });
                        } else {
                            records.push({
                                recordType: 'text',
                                data: record.data
                            });
                        }
                    }
                }

                // เขียนลงบัตร
                await writer.write({ records });

                // บันทึกประวัติ
                this.writeHistory.unshift({
                    template: this.templates[this.selectedTemplate]?.name || this.selectedTemplate,
                    uid: this.nfcUid,
                    success: true,
                    time: new Date().toLocaleTimeString('th-TH')
                });

                // บันทึกลง Database
                await this.saveToDatabase();

                this.showToast('เขียนข้อมูลลงบัตร NFC สำเร็จ!', 'success');

            } catch (error) {
                console.error('Write Error:', error);

                this.writeHistory.unshift({
                    template: this.templates[this.selectedTemplate]?.name || this.selectedTemplate,
                    uid: this.nfcUid,
                    success: false,
                    time: new Date().toLocaleTimeString('th-TH')
                });

                this.showToast('เกิดข้อผิดพลาด: ' + error.message, 'error');
            } finally {
                this.isWriting = false;
            }
        },

        /**
         * บันทึกลง Database
         */
        async saveToDatabase() {
            try {
                const response = await fetch('{{ route("admin.nfc-cards.save-nfc-write-log") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        nfc_uid: this.nfcUid,
                        template: this.selectedTemplate,
                        data: this.formData,
                        records: this.previewRecords
                    })
                });

                const result = await response.json();
                if (!result.success) {
                    console.error('Save error:', result.message);
                }
            } catch (error) {
                console.error('Save error:', error);
            }
        },

        /**
         * แสดง Toast
         */
        showToast(message, type = 'info') {
            this.toast.message = message;
            this.toast.type = type;
            this.toast.show = true;

            setTimeout(() => {
                this.toast.show = false;
            }, 3000);
        },

        /**
         * Watch formData changes
         */
        init() {
            this.$watch('formData', () => {
                this.updatePreview();
            });
        }
    };
}
</script>
@endpush
@endsection
