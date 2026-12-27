@extends('layouts.admin-royal')

@section('title', 'เชื่อมต่อ Admin Mobile App')

@php $needs2fa = (bool) auth()->user()?->twoFactorSettings?->enabled; @endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header title="เชื่อมต่อ Admin Mobile App" icon="fa-mobile-screen" sub="สแกน QR code ด้วย Thaiprompt Admin App บนมือถือเพื่อจับคู่อุปกรณ์" />

    <div class="grid xl:grid-cols-3 gap-4 items-start">
        {{-- จับคู่เครื่องใหม่ --}}
        <div class="space-y-4" x-data="adminMobilePair()">
            <x-royal.card title="จับคู่อุปกรณ์" icon="fa-qrcode">
                <template x-if="loading">
                    <div class="flex flex-col items-center py-16 text-tr-muted">
                        <i class="fas fa-circle-notch fa-spin text-4xl text-tr-gold-ink"></i>
                        <p class="mt-4">กำลังสร้างรหัสจับคู่...</p>
                    </div>
                </template>

                <template x-if="!loading && status === 'confirm'">
                    <div class="text-center py-10">
                        <i class="fas fa-user-shield text-5xl text-tr-gold-ink"></i>
                        <h2 class="text-xl font-bold mt-3">ยืนยันตัวก่อนสร้าง QR</h2>
                        <p class="text-tr-muted mt-1">QR นี้ให้แอปเข้าบัญชีแอดมินของคุณได้ จึงต้องยืนยันว่าคุณเป็นเจ้าของบัญชี</p>
                        <a class="tr-btn tr-btn-primary mt-4" href="{{ $confirmUrl }}"><i class="fas fa-lock"></i> ยืนยันตัว</a>
                        <p class="tr-hint mt-3">ยืนยัน 1 ครั้ง สร้าง QR ได้ 1 รหัส</p>
                    </div>
                </template>

                <template x-if="!loading && status === 'pending' && qrPayload">
                    <div class="flex flex-col items-center text-center">
                        {{-- พื้นขาวเสมอ ให้กล้องอ่าน QR ได้ --}}
                        <div class="p-4 rounded-lg border border-tr-border bg-white"><div id="qrcode"></div></div>
                        <p class="tr-hint mt-4">หรือกรอกรหัสด้วยมือ</p>
                        <div class="tr-num text-3xl font-bold text-tr-gold-ink tracking-[0.4em] mt-1" x-text="pairCode"></div>
                        <p class="mt-4 text-tr-muted">กำลังรอแอปจับคู่ · หมดอายุใน <span class="tr-num" x-text="countdown"></span> วินาที</p>
                        <p class="tr-hint">จะจับคู่กับ: <strong x-text="adminEmail"></strong></p>
                        @if($needs2fa)
                            <div class="tr-alert is-warning mt-3"><i class="fas fa-triangle-exclamation"></i><div>ต้องใส่รหัส 2FA ของคุณในแอปก่อนจับคู่สำเร็จ</div></div>
                        @endif
                        <button type="button" class="tr-btn mt-4" @click="cancel()">ยกเลิก</button>
                    </div>
                </template>

                <template x-if="status === 'claimed'">
                    <div class="text-center py-10">
                        <i class="fas fa-circle-check text-5xl text-tr-success"></i>
                        <h2 class="text-xl font-bold mt-3">จับคู่สำเร็จ!</h2>
                        <p class="text-tr-muted mt-1">อุปกรณ์: <strong x-text="claimedDevice"></strong></p>
                        <button type="button" class="tr-btn tr-btn-primary mt-4" @click="generate()">จับคู่อุปกรณ์อื่น</button>
                    </div>
                </template>

                <template x-if="status === 'expired'">
                    <div class="text-center py-10">
                        <i class="fas fa-hourglass-end text-5xl text-tr-muted"></i>
                        <h2 class="text-xl font-bold mt-3">รหัสหมดอายุ</h2>
                        <p class="text-tr-muted mt-1">กรุณาสร้างรหัสใหม่</p>
                        <button type="button" class="tr-btn tr-btn-primary mt-4" @click="generate()">สร้างรหัสใหม่</button>
                    </div>
                </template>

                <template x-if="error">
                    <div class="text-center py-6">
                        <div class="tr-alert is-danger"><i class="fas fa-circle-xmark"></i><div x-text="error"></div></div>
                        <button type="button" class="tr-btn mt-3" @click="generate()">ลองใหม่</button>
                    </div>
                </template>
            </x-royal.card>

            @if($mainApk)
                <div id="app-download" class="scroll-mt-24">
                    <x-royal.card title="โหลดแอปแอดมิน {{ $release['version'] }}" icon="fa-download">
                        <div class="flex flex-col items-center text-center">
                            @if($apkQr)
                                {{-- พื้นขาวเสมอ ให้กล้องอ่าน QR ได้ --}}
                                <div class="p-3 rounded-lg border border-tr-border bg-white" role="img" aria-label="QR โหลดแอปแอดมิน">{!! $apkQr !!}</div>
                                <p class="tr-hint mt-2">สแกนด้วยกล้องมือถือเครื่องที่จะลงแอป</p>
                            @endif
                            <a class="tr-btn tr-btn-primary tr-btn-block mt-3" href="{{ $mainApk['url'] }}" download><i class="fas fa-download" aria-hidden="true"></i> โหลดไฟล์ติดตั้ง ({{ number_format($mainApk['size'] / 1048576, 1) }} MB)</a>
                            <p class="tr-hint mt-2">ลงทับแอปเดิมได้ ไม่ต้องถอน · ออกเมื่อ {{ \Illuminate\Support\Carbon::parse($release['published_at'])->timezone('Asia/Bangkok')->locale('th')->isoFormat('D MMM YYYY HH:mm') }}</p>
                        </div>
                        @if($release['notes'])
                            <ul class="list-disc pl-5 mt-3 space-y-1">
                                @foreach($release['notes'] as $note)<li>{{ $note }}</li>@endforeach
                            </ul>
                        @endif
                        @if($otherApks->isNotEmpty())
                            <p class="tr-hint mt-3">ลงไม่ได้? เครื่องอาจเป็นรุ่นอื่น:
                                @foreach($otherApks as $f)<a class="underline" href="{{ $f['url'] }}" download>{{ $f['abi'] === 'armeabi-v7a' ? 'มือถือรุ่นเก่า 32 บิต' : 'เครื่องจำลอง x86' }}</a>@if(! $loop->last) · @endif @endforeach
                            </p>
                        @endif
                        <p class="tr-hint mt-2">ห้ามส่งลิงก์หรือ QR นี้ให้คนนอก</p>
                    </x-royal.card>
                </div>
            @endif

            <x-royal.card title="ขั้นตอน" icon="fa-list-ol">
                <ol class="list-decimal pl-5 space-y-1">
                    @if($mustConfirm)
                        <li>ยืนยันตัวเจ้าของบัญชี แล้วรอ QR ในหน้านี้</li>
                    @endif
                    <li>เปิด Thaiprompt Admin App บนมือถือ</li>
                    <li>เลือก "สแกน QR เพื่อเข้าสู่ระบบ"</li>
                    <li>ส่องกล้องไปที่ QR ในหน้านี้</li>
                    @if($needs2fa)
                        <li>ใส่รหัส 2FA จาก authenticator app</li>
                    @endif
                    <li>เสร็จสิ้น พร้อมใช้งาน</li>
                </ol>
            </x-royal.card>
        </div>

        {{-- เครื่องที่จับคู่แล้ว (ทุกแอดมิน) --}}
        <div class="xl:col-span-2 min-w-0" x-data="adminPairedDevices()" x-init="load()" @admin-pair-claimed.window="load()">
            <div class="tr-card">
                <div class="tr-card-body">
                    <div class="flex items-center justify-between gap-3 mb-4">
                        <div>
                            <h2 class="text-lg font-bold">เครื่องที่จับคู่แล้ว</h2>
                            <p class="tr-hint" x-show="!loading && !error"><span x-text="total"></span> เครื่อง · แอดมิน <span x-text="admins"></span> คน</p>
                        </div>
                        <button type="button" class="tr-btn tr-btn-sm" @click="load()" :disabled="loading">
                            <i class="fas fa-rotate" :class="loading && 'fa-spin'"></i> รีเฟรช
                        </button>
                    </div>

                    <template x-if="error">
                        <div class="tr-alert is-danger"><i class="fas fa-circle-xmark"></i><div x-text="error"></div></div>
                    </template>

                    <template x-if="!loading && !error && devices.length === 0">
                        <div><x-royal.empty title="ยังไม่มีเครื่องที่จับคู่แอปแอดมิน" icon="fa-mobile-screen" /></div>
                    </template>

                    <div class="space-y-3">
                        <template x-for="d in devices" :key="d.id">
                            <div class="flex flex-col sm:flex-row sm:items-center gap-3 p-4 rounded-lg border border-tr-border">
                                <i class="fas fa-mobile-screen text-2xl text-tr-gold-ink"></i>
                                <div class="flex-1 min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold truncate" x-text="d.device_name"></span>
                                        <span x-show="d.is_me" class="tr-pill is-info">เครื่องของฉัน</span>
                                        <span class="tr-pill" :class="d.push_enabled && 'is-success'">
                                            <i class="fas" :class="d.push_enabled ? 'fa-bell' : 'fa-bell-slash'"></i>
                                            <span x-text="d.push_enabled ? 'รับแจ้งเตือน' : 'ยังไม่รับแจ้งเตือน'"></span>
                                        </span>
                                    </div>
                                    <div class="tr-hint flex flex-wrap gap-x-3 gap-y-1 mt-1">
                                        <span><i class="fas fa-user"></i> <span x-text="d.admin.name"></span></span>
                                        <span x-text="d.method === 'qr' ? 'จับคู่ด้วย QR' : 'ล็อกอินด้วยรหัสผ่าน'"></span>
                                        <span>ใช้ล่าสุด <span x-text="formatTime(d.last_used_at)"></span></span>
                                        <span>จับคู่เมื่อ <span x-text="formatTime(d.paired_at)"></span></span>
                                    </div>
                                </div>
                                <form x-show="d.can_revoke" :data-confirm="confirmText(d)" data-confirm-ok="ถอดเครื่อง" data-confirm-tone="danger" @submit.prevent="revoke(d)">
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline tr-btn-block" :disabled="busyId === d.id">
                                        <span x-text="busyId === d.id ? 'กำลังถอด...' : 'ถอดเครื่อง'"></span>
                                    </button>
                                </form>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
    function adminMobilePair() {
        return {
            loading: false,
            error: null,
            pairCode: '',
            qrPayload: '',
            status: '{{ $confirmFirst ? 'confirm' : 'idle' }}', // idle | confirm | pending | claimed | expired
            adminEmail: '{{ auth()->user()?->email }}',
            claimedDevice: '',
            expiresIn: 300,
            countdown: 300,
            pollTimer: null,
            countdownTimer: null,

            async init() {
                if (this.status !== 'confirm') await this.generate();
            },

            async generate() {
                this.cleanup();
                this.loading = true;
                this.error = null;
                this.status = 'idle';

                try {
                    const res = await fetch('{{ route('admin.mobile-pair.init') }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                        },
                        credentials: 'same-origin',
                    });
                    const json = await res.json();
                    if (json.error_code === 'OWNER_CONFIRM_REQUIRED') {
                        this.status = 'confirm';
                        return;
                    }
                    if (!json.success) throw new Error(json.message || 'สร้างรหัสไม่สำเร็จ');

                    this.pairCode = json.data.pair_code;
                    this.qrPayload = json.data.qr_payload;
                    this.expiresIn = json.data.expires_in;
                    this.countdown = this.expiresIn;
                    this.status = 'pending';

                    this.$nextTick(() => this.renderQr(this.qrPayload));
                    this.startPolling();
                    this.startCountdown();
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.loading = false;
                }
            },

            renderQr(payload) {
                const el = document.getElementById('qrcode');
                if (!el) return;
                el.innerHTML = '';
                const qr = qrcode(0, 'M');
                qr.addData(payload);
                qr.make();
                el.innerHTML = qr.createImgTag(6, 8);
            },

            startPolling() {
                this.pollTimer = setInterval(async () => {
                    if (this.status !== 'pending') return;
                    try {
                        const url = '{{ route('admin.mobile-pair.status') }}?pair_code=' + encodeURIComponent(this.pairCode);
                        const res = await fetch(url, { credentials: 'same-origin' });
                        const json = await res.json();
                        if (json.success && json.data) {
                            if (json.data.status === 'claimed') {
                                this.status = 'claimed';
                                this.claimedDevice = json.data.device_name || '';
                                this.cleanup();
                                window.dispatchEvent(new CustomEvent('admin-pair-claimed'));
                            } else if (json.data.status === 'expired') {
                                this.status = 'expired';
                                this.cleanup();
                            }
                        }
                    } catch (e) {
                        // ignore network blip
                    }
                }, 2000);
            },

            startCountdown() {
                this.countdownTimer = setInterval(() => {
                    this.countdown--;
                    if (this.countdown <= 0) {
                        this.status = 'expired';
                        this.cleanup();
                    }
                }, 1000);
            },

            async cancel() {
                if (!this.pairCode) return;
                try {
                    await fetch('{{ route('admin.mobile-pair.cancel') }}', {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({ pair_code: this.pairCode }),
                    });
                } catch (e) { /* ignore */ }
                this.status = 'expired';
                this.cleanup();
            },

            cleanup() {
                if (this.pollTimer) { clearInterval(this.pollTimer); this.pollTimer = null; }
                if (this.countdownTimer) { clearInterval(this.countdownTimer); this.countdownTimer = null; }
            },
        };
    }

    // รายการเครื่องที่จับคู่แล้ว + ถอดเครื่อง
    function adminPairedDevices() {
        return {
            loading: false,
            error: null,
            devices: [],
            total: 0,
            admins: 0,
            busyId: null,

            async load() {
                this.loading = true;
                this.error = null;
                try {
                    const res = await fetch('{{ route('admin.mobile-pair.devices') }}', {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'โหลดรายการเครื่องไม่สำเร็จ');
                    this.devices = json.data.devices;
                    this.total = json.data.total;
                    this.admins = json.data.admins;
                } catch (e) {
                    this.error = e.message;
                } finally {
                    this.loading = false;
                }
            },

            async revoke(device) {
                this.busyId = device.id;
                try {
                    const url = '{{ route('admin.mobile-pair.devices.revoke', ['tokenId' => 0]) }}'.replace(/\/0\/revoke$/, '/' + device.id + '/revoke');
                    const res = await fetch(url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                        },
                        credentials: 'same-origin',
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) throw new Error(json.message || 'ถอดเครื่องไม่สำเร็จ');
                    await this.load();
                } catch (e) {
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: e.message } }));
                } finally {
                    this.busyId = null;
                }
            },

            confirmText(device) {
                const who = device.is_me ? 'ของคุณ' : 'ของ ' + device.admin.name;
                return 'ถอดเครื่อง "' + device.device_name + '" ' + who + '?\nแอปบนเครื่องนั้นจะออกจากระบบทันที';
            },

            formatTime(iso) {
                if (!iso) return 'ยังไม่เคยใช้';
                return new Date(iso).toLocaleString('th-TH', { dateStyle: 'medium', timeStyle: 'short' });
            },
        };
    }
</script>
@endpush
@endsection
