@extends('layouts.admin-royal')

@section('title', 'ออกบัตร NFC ใหม่')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ออกบัตร NFC ใหม่" icon="fa-plus" sub="สร้างบัตร NFC พร้อมอ่าน/เขียนบัตรจริง" :back="route('admin.nfc-cards.index')" class="!mb-0" />

    <form action="{{ route('admin.nfc-cards.store') }}" method="POST" x-data="nfcCardForm()" class="space-y-4 md:space-y-5">
        @csrf
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
            <x-royal.card title="ข้อมูลบัตร" icon="fa-credit-card">
                <div class="space-y-4">
                    <div>
                        <label class="tr-label" for="card_number">เลขบัตร <span class="text-tr-danger">*</span></label>
                        {{-- ใช้ readonly ไม่ใช่ disabled มิฉะนั้นเลขบัตรอัตโนมัติจะไม่ถูกส่งไปกับฟอร์ม --}}
                        <input type="text" id="card_number" name="card_number" x-ref="cardNumber" value="{{ old('card_number') }}" :readonly="autoGenerateNumber" required class="tr-input font-mono">
                        <label class="flex items-center gap-2 mt-2 cursor-pointer">
                            <input type="checkbox" class="tr-check" x-model="autoGenerateNumber" @change="generateCardNumber()"> สร้างเลขบัตรอัตโนมัติ
                        </label>
                    </div>
                    <label class="block"><span class="tr-label">ชื่อบัตร (ไม่บังคับ)</span>
                        <input type="text" name="card_name" value="{{ old('card_name') }}" placeholder="เช่น บัตรพนักงาน, บัตร VIP" class="tr-input"></label>
                    <div><span class="tr-label">ประเภทบัตร <span class="text-tr-danger">*</span></span>
                        @include('admin.nfc-cards._type-radios', ['selected' => old('card_type', 'standard')])</div>
                </div>
            </x-royal.card>

            <x-royal.card title="ยอดเงินและวันหมดอายุ" icon="fa-wallet">
                <div class="space-y-4">
                    <label class="block"><span class="tr-label"><i class="fas fa-coins" aria-hidden="true"></i> ยอดเงินเริ่มต้น (บาท)</span>
                        <input type="number" name="initial_balance" value="{{ old('initial_balance', 0) }}" min="0" step="0.01" class="tr-input">
                        <span class="tr-hint">จำนวนเงินที่จะเติมให้บัตรเมื่อออกบัตร</span></label>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            <input type="checkbox" class="tr-check" x-model="hasCreditLimit"> เปิดใช้วงเงินเครดิต
                        </label>
                        <input type="number" name="credit_limit" value="{{ old('credit_limit', 0) }}" min="0" step="0.01" :disabled="!hasCreditLimit" class="tr-input" aria-label="วงเงินเครดิต (บาท)">
                        <span class="tr-hint">วงเงินสูงสุดที่ใช้เกินยอดคงเหลือได้ (บาท)</span>
                    </div>
                    <div>
                        <label class="flex items-center gap-2 cursor-pointer mb-2">
                            <input type="checkbox" class="tr-check" x-model="hasExpiry"> กำหนดวันหมดอายุ
                        </label>
                        <div x-show="hasExpiry" x-cloak>
                            <input type="date" name="expires_at" value="{{ old('expires_at') }}" min="{{ date('Y-m-d') }}" :required="hasExpiry" :disabled="!hasExpiry" class="tr-input" aria-label="วันหมดอายุ">
                            <span class="tr-hint">บัตรจะใช้งานไม่ได้หลังวันที่กำหนด</span>
                        </div>
                        <span class="tr-hint" x-show="!hasExpiry">ไม่กำหนด = ระบบตั้งวันหมดอายุให้ 5 ปี</span>
                    </div>
                    <label class="block"><span class="tr-label"><i class="fas fa-note-sticky" aria-hidden="true"></i> หมายเหตุ</span>
                        <textarea name="notes" rows="3" class="tr-textarea" placeholder="บันทึกข้อมูลเพิ่มเติมเกี่ยวกับบัตรนี้...">{{ old('notes') }}</textarea></label>
                </div>
            </x-royal.card>
        </div>

        <x-royal.card title="อ่านและเขียนบัตร NFC" icon="fa-wifi">
            <div x-show="!nfcSupported">
                <x-royal.alert tone="warning"><b>อุปกรณ์ไม่รองรับ NFC</b> — เบราว์เซอร์ของคุณไม่รองรับ Web NFC API โปรดใช้ Chrome บน Android (เวอร์ชัน 89+) และเปิดใช้งานผ่าน HTTPS</x-royal.alert>
            </div>
            <div x-show="nfcSupported" x-cloak class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <button type="button" @click="readNFCCard()" :disabled="nfcReading || nfcWriting" class="tr-btn tr-btn-primary tr-btn-block">
                            <i class="fas" :class="nfcReading ? 'fa-spinner fa-spin' : 'fa-book-open-reader'" aria-hidden="true"></i>
                            <span x-text="nfcReading ? 'กำลังอ่านบัตร...' : 'อ่านบัตร NFC'"></span></button>
                        <p class="tr-hint text-center">แตะบัตร NFC ที่เครื่องอ่าน</p>
                    </div>
                    <div>
                        <button type="button" @click="writeNFCCard()" :disabled="!cardDataReady || nfcReading || nfcWriting" class="tr-btn tr-btn-block">
                            <i class="fas" :class="nfcWriting ? 'fa-spinner fa-spin' : 'fa-pen'" aria-hidden="true"></i>
                            <span x-text="nfcWriting ? 'กำลังเขียนข้อมูล...' : 'เขียนข้อมูลลงบัตร'"></span></button>
                        <p class="tr-hint text-center">เขียนข้อมูลและรหัสป้องกันปลอม</p>
                    </div>
                </div>

                <div x-show="nfcReadData" x-cloak class="tr-card p-4">
                    <b><i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> ข้อมูลที่อ่านได้จากบัตร</b>
                    <dl class="tr-dl mt-2">
                        <div><dt>Serial Number (UID)</dt><dd class="font-mono" x-text="nfcReadData?.uid || '-'"></dd></div>
                        <div><dt>Card Type</dt><dd x-text="nfcReadData?.cardType || '-'"></dd></div>
                        <template x-for="(record, index) in nfcReadData?.records" :key="index">
                            <div><dt x-text="record.type"></dt><dd class="break-all" x-text="record.data"></dd></div>
                        </template>
                    </dl>
                </div>

                <div x-show="nfcWriteSuccess" x-cloak>
                    <x-royal.alert tone="success">
                        <b>เขียนข้อมูลลงบัตรสำเร็จ!</b><br>
                        หมายเลขบัตร: <span class="font-mono" x-text="nfcWriteData?.cardNumber"></span><br>
                        รหัสป้องกันปลอม: <span class="font-mono text-xs break-all" x-text="nfcWriteData?.antiCounterfeitCode?.substring(0, 32) + '...'"></span><br>
                        Signature: เขียนแล้ว · บัตรถูกป้องกันด้วยระบบเข้ารหัสและลายเซ็นดิจิทัล
                    </x-royal.alert>
                </div>

                <div x-show="nfcError" x-cloak>
                    <x-royal.alert tone="danger"><b>เกิดข้อผิดพลาด</b> <span x-text="nfcErrorMessage"></span></x-royal.alert>
                </div>
            </div>
        </x-royal.card>

        <div class="tr-card p-4 flex flex-wrap items-center justify-between gap-3">
            <span class="tr-hint">กรอกช่องที่มีเครื่องหมาย <span class="text-tr-danger">*</span> ให้ครบ</span>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.nfc-cards.index') }}" class="tr-btn">ยกเลิก</a>
                <button type="reset" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต</button>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-check" aria-hidden="true"></i> ออกบัตร NFC</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    /**
     * NFC Card Form - Alpine.js Component
     *
     * จัดการฟอร์มออกบัตร NFC พร้อมระบบอ่าน-เขียนบัตรจริง
     * รองรับ Web NFC API (Chrome Android 89+)
     */
    function nfcCardForm() {
        return {
            // ข้อมูลฟอร์ม
            autoGenerateNumber: @js(! old('card_number')),
            hasExpiry: @js((bool) old('expires_at')),
            hasCreditLimit: @js((float) old('credit_limit', 0) > 0),

            // NFC State
            nfcSupported: false,
            nfcReading: false,
            nfcWriting: false,
            nfcReadData: null,
            nfcWriteData: null,
            nfcWriteSuccess: false,
            nfcError: false,
            nfcErrorMessage: '',
            cardDataReady: false,

            /**
             * เริ่มต้น Component
             */
            init() {
                // สร้างเลขบัตรอัตโนมัติ
                this.generateCardNumber();

                // ตรวจสอบการรองรับ NFC
                this.checkNFCSupport();
            },

            /**
             * สร้างเลขบัตรอัตโนมัติ
             */
            generateCardNumber() {
                if (this.autoGenerateNumber && this.$refs.cardNumber) {
                    const timestamp = Date.now();
                    const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
                    this.$refs.cardNumber.value = `NFC${timestamp}${random}`;
                    this.cardDataReady = true;
                }
            },

            /**
             * ตรวจสอบการรองรับ Web NFC API
             */
            checkNFCSupport() {
                if ('NDEFReader' in window) {
                    this.nfcSupported = true;
                    console.log('✓ Web NFC API is supported');
                } else {
                    this.nfcSupported = false;
                    console.warn('✗ Web NFC API is not supported');
                    console.info('Please use Chrome on Android (v89+) with HTTPS');
                }
            },

            /**
             * อ่านบัตร NFC
             */
            async readNFCCard() {
                if (!this.nfcSupported) {
                    this.showError('เบราว์เซอร์ไม่รองรับ Web NFC API');
                    return;
                }

                this.nfcReading = true;
                this.nfcError = false;
                this.nfcReadData = null;

                try {
                    const ndef = new NDEFReader();

                    // ขออนุญาตและเริ่มสแกน
                    await ndef.scan();

                    console.log('📱 กำลังรอการแตะบัตร NFC...');

                    // ฟังก์ชันอ่านข้อมูล
                    ndef.onreading = async (event) => {
                        console.log('✓ อ่านบัตร NFC สำเร็จ');

                        const { message, serialNumber } = event;

                        // แปลง Serial Number เป็น Hex
                        const uid = this.arrayBufferToHex(serialNumber);

                        // อ่าน NDEF Records
                        const records = [];
                        for (const record of message.records) {
                            const textDecoder = new TextDecoder(record.encoding || 'utf-8');
                            const data = textDecoder.decode(record.data);

                            records.push({
                                type: this.getRecordTypeName(record.recordType),
                                data: data,
                                id: record.id || ''
                            });
                        }

                        // เก็บข้อมูล
                        this.nfcReadData = {
                            uid: uid,
                            cardType: 'NDEF',
                            records: records,
                            timestamp: new Date().toISOString()
                        };

                        this.nfcReading = false;

                        console.log('📋 ข้อมูลที่อ่านได้:', this.nfcReadData);
                    };

                    // จับข้อผิดพลาด
                    ndef.onreadingerror = (error) => {
                        console.error('✗ อ่านบัตรล้มเหลว:', error);
                        this.showError('ไม่สามารถอ่านบัตรได้: ' + error.message);
                        this.nfcReading = false;
                    };

                    // Auto timeout หลัง 30 วินาที
                    setTimeout(() => {
                        if (this.nfcReading) {
                            this.nfcReading = false;
                            this.showError('หมดเวลารอการแตะบัตร (30 วินาที)');
                        }
                    }, 30000);

                } catch (error) {
                    console.error('✗ เกิดข้อผิดพลาด:', error);
                    this.showError(this.getNFCErrorMessage(error));
                    this.nfcReading = false;
                }
            },

            /**
             * เขียนข้อมูลลงบัตร NFC
             */
            async writeNFCCard() {
                if (!this.nfcSupported) {
                    this.showError('เบราว์เซอร์ไม่รองรับ Web NFC API');
                    return;
                }

                if (!this.$refs.cardNumber || !this.$refs.cardNumber.value) {
                    this.showError('กรุณากรอกเลขบัตรก่อน');
                    return;
                }

                this.nfcWriting = true;
                this.nfcError = false;
                this.nfcWriteSuccess = false;

                try {
                    const cardNumber = this.$refs.cardNumber.value;

                    // ขอรหัสป้องกันปลอมจาก Backend
                    console.log('🔐 กำลังสร้างรหัสป้องกันปลอม...');
                    const antiCounterfeitData = await this.generateAntiCounterfeitCode(cardNumber);

                    if (!antiCounterfeitData.success) {
                        throw new Error(antiCounterfeitData.message || 'ไม่สามารถสร้างรหัสป้องกันปลอมได้');
                    }

                    // สร้าง NDEF Message
                    const records = [
                        {
                            recordType: "text",
                            data: `CARD:${cardNumber}`
                        },
                        {
                            recordType: "text",
                            data: `AUTH:${antiCounterfeitData.code}`
                        },
                        {
                            recordType: "text",
                            data: `SIGN:${antiCounterfeitData.signature}`
                        },
                        {
                            recordType: "text",
                            data: `UID:${this.nfcReadData?.uid || 'N/A'}`
                        },
                        {
                            recordType: "text",
                            data: `ISSUED:${new Date().toISOString()}`
                        },
                        {
                            recordType: "url",
                            data: `{{ url('/') }}/nfc/verify/${cardNumber}`
                        }
                    ];

                    // เขียนลงบัตร
                    const ndef = new NDEFReader();
                    await ndef.write({ records });

                    console.log('✓ เขียนข้อมูลลงบัตรสำเร็จ');

                    // เก็บข้อมูล
                    this.nfcWriteData = {
                        cardNumber: cardNumber,
                        antiCounterfeitCode: antiCounterfeitData.code,
                        signature: antiCounterfeitData.signature,
                        timestamp: new Date().toISOString()
                    };

                    this.nfcWriteSuccess = true;
                    this.nfcWriting = false;

                    // แจ้งเตือนสำเร็จ
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'success',
                            title: 'เขียนข้อมูลสำเร็จ!',
                            text: 'บัตรพร้อมใช้งานและถูกป้องกันด้วยระบบเข้ารหัส',
                            timer: 3000,
                            timerProgressBar: true
                        });
                    }

                } catch (error) {
                    console.error('✗ เขียนบัตรล้มเหลว:', error);
                    this.showError(this.getNFCErrorMessage(error));
                    this.nfcWriting = false;
                }
            },

            /**
             * สร้างรหัสป้องกันปลอมจาก Backend
             */
            async generateAntiCounterfeitCode(cardNumber) {
                try {
                    const response = await fetch('{{ route("admin.nfc-cards.generate-anti-counterfeit") }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        },
                        body: JSON.stringify({
                            card_number: cardNumber,
                            uid: this.nfcReadData?.uid || null
                        })
                    });

                    return await response.json();
                } catch (error) {
                    console.error('Error generating anti-counterfeit code:', error);
                    return {
                        success: false,
                        message: error.message
                    };
                }
            },

            /**
             * แปลง ArrayBuffer เป็น Hex String
             */
            arrayBufferToHex(buffer) {
                return [...new Uint8Array(buffer)]
                    .map(x => x.toString(16).padStart(2, '0'))
                    .join(':')
                    .toUpperCase();
            },

            /**
             * รับชื่อประเภท Record
             */
            getRecordTypeName(type) {
                const types = {
                    'text': 'Text',
                    'url': 'URL',
                    'mime': 'MIME',
                    'absolute-url': 'Absolute URL',
                    'empty': 'Empty',
                    'smart-poster': 'Smart Poster',
                    'external': 'External'
                };
                return types[type] || type;
            },

            /**
             * รับข้อความ Error ที่อ่านง่าย
             */
            getNFCErrorMessage(error) {
                const errorMessages = {
                    'NotAllowedError': 'ไม่ได้รับอนุญาตให้เข้าถึง NFC กรุณาอนุญาตในเบราว์เซอร์',
                    'NotSupportedError': 'อุปกรณ์ไม่รองรับ NFC',
                    'NotReadableError': 'ไม่สามารถอ่านบัตรได้ กรุณาลองใหม่',
                    'InvalidStateError': 'สถานะ NFC ไม่ถูกต้อง',
                    'NetworkError': 'เกิดข้อผิดพลาดในการเชื่อมต่อ',
                    'AbortError': 'การอ่านถูกยกเลิก',
                    'TimeoutError': 'หมดเวลารอ'
                };

                return errorMessages[error.name] || error.message || 'เกิดข้อผิดพลาดที่ไม่ทราบสาเหตุ';
            },

            /**
             * แสดงข้อความ Error
             */
            showError(message) {
                this.nfcError = true;
                this.nfcErrorMessage = message;

                // Auto hide หลัง 5 วินาที
                setTimeout(() => {
                    this.nfcError = false;
                }, 5000);
            }
        };
    }
</script>
@endpush
