@extends('layouts.admin-royal')

@section('title', 'โอนเงินถอนผ่าน SCB')

@section('content')
<x-royal.page-header title="โอนเงินถอนผ่าน SCB" icon="fa-building-columns"
                     sub="โอนเงินจากบัญชีบริษัทเข้าบัญชีผู้ถอน (ไรเดอร์ ร้านค้า สมาชิก) ด้วย SCB API Credit Transfer">
    <a href="{{ route('admin.withdrawals.pending') }}" class="tr-btn">คำขอถอนเงิน <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    {{-- สถานะรวม --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="สถานะระบบ"
                     :value="$settings->isReady() ? 'เปิดใช้งาน' : ($settings->is_enabled ? 'ข้อมูลไม่ครบ' : 'ปิดอยู่')"
                     :tone="$settings->isReady() ? 'success' : ($settings->is_enabled ? 'warning' : 'gold')"
                     icon="fa-power-off"
                     :note="$settings->isSandbox() ? 'Sandbox (ทดสอบ ไม่มีเงินจริง)' : 'Production (เงินจริง)'" />
        <x-royal.kpi label="รอผลจากธนาคาร" :value="number_format($stats['open'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="โอนสำเร็จวันนี้" :value="number_format($stats['completed_today'])" icon="fa-circle-check" tone="success"
                     :note="number_format($stats['completed_amount_today'], 2).' บาท'" />
        <x-royal.kpi label="โอนไม่สำเร็จวันนี้" :value="number_format($stats['failed_today'])" icon="fa-circle-xmark" tone="danger" />
    </div>

    @if($missing !== [])
        <x-royal.alert tone="warning" title="ยังกรอกไม่ครบ: {{ implode(' · ', $missing) }}">
            ได้ข้อมูลจาก SCB หลังสมัครบริการ API Credit Transfer (บัญชีบริษัทต้องเป็นบัญชีนิติบุคคลของ SCB)
        </x-royal.alert>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 md:gap-5 items-start">
        {{-- ฟอร์มตั้งค่า --}}
        <form action="{{ route('admin.bank-payout.update') }}" method="POST" enctype="multipart/form-data"
              x-data="{ env: @js(old('environment', $settings->environment ?: 'sandbox')), enabled: @js((bool) old('is_enabled', $settings->is_enabled)), auto: @js((bool) old('auto_payout_on_approve', $settings->auto_payout_on_approve)) }"
              class="lg:col-span-2 min-w-0 space-y-4 md:space-y-5">
            @csrf

            <x-royal.card title="การใช้งานและสภาพแวดล้อม" icon="fa-toggle-on">
                <div class="space-y-4">
                    <label class="tr-option">
                        <input type="hidden" name="is_enabled" value="0">
                        <input type="checkbox" name="is_enabled" value="1" x-model="enabled" class="tr-switch">
                        <span>
                            <span class="block font-semibold">เปิดใช้การโอนผ่าน SCB</span>
                            <span class="block tr-hint">เปิดแล้วหน้าคำขอถอนที่อนุมัติแล้วจะมีปุ่ม "โอนผ่าน SCB" · ปิด = แอดมินโอนเองแนบสลิปเหมือนเดิม</span>
                        </span>
                    </label>
                    <fieldset>
                        <legend class="tr-label">สภาพแวดล้อม</legend>
                        <div class="grid sm:grid-cols-2 gap-3">
                            <label class="tr-option">
                                <input type="radio" name="environment" value="sandbox" x-model="env" class="tr-check">
                                <span>Sandbox (ทดสอบ ไม่ปิดคำขอจริง)</span>
                            </label>
                            <label class="tr-option">
                                <input type="radio" name="environment" value="production" x-model="env" class="tr-check">
                                <span class="text-tr-danger font-semibold">Production (เงินจริง)</span>
                            </label>
                        </div>
                    </fieldset>
                    <div x-show="enabled && env === 'production'" x-cloak>
                        <x-royal.alert tone="danger" icon="fa-triangle-exclamation">
                            <strong>Production = เงินจริงออกจากบัญชีบริษัท ต้องกดทดสอบการเชื่อมต่อให้ผ่านก่อน ระบบจึงยอมให้เปิด</strong>
                        </x-royal.alert>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="ข้อมูลจาก SCB (คีย์ API)" icon="fa-key">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="api_key" class="tr-label">API Key (Application Key)</label>
                        <input id="api_key" name="api_key" type="password" autocomplete="off" class="tr-input"
                               placeholder="{{ $settings->api_key ? '•••••••• (บันทึกแล้ว เว้นว่างเพื่อคงค่าเดิม)' : 'วางคีย์จาก developer.scb' }}">
                    </div>
                    <div>
                        <label for="api_secret" class="tr-label">API Secret (Application Secret)</label>
                        <input id="api_secret" name="api_secret" type="password" autocomplete="off" class="tr-input"
                               placeholder="{{ $settings->api_secret ? '•••••••• (บันทึกแล้ว เว้นว่างเพื่อคงค่าเดิม)' : 'วาง Secret จาก developer.scb' }}">
                    </div>
                    <div>
                        <label for="corporate_id" class="tr-label">Corporate ID</label>
                        <input id="corporate_id" name="corporate_id" type="text" maxlength="35" class="tr-input" value="{{ old('corporate_id', $settings->corporate_id) }}">
                        <p class="tr-help">SCB ให้มาตอนเปิดบริการ</p>
                    </div>
                    <div>
                        <label for="base_url" class="tr-label">API URL (ไม่บังคับ)</label>
                        <input id="base_url" name="base_url" type="url" class="tr-input" value="{{ old('base_url', $settings->base_url) }}" placeholder="{{ $defaultBaseUrl }}">
                        <p class="tr-help">เว้นว่าง = ใช้ค่ามาตรฐาน · กรอกเมื่อ SCB ให้ URL อื่น</p>
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="ใบรับรอง SSL" icon="fa-certificate" hint="(production บังคับ · sandbox ไม่ต้อง)">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="cert_file" class="tr-label">ใบรับรอง (.pem / .crt)</label>
                        <input id="cert_file" name="cert_file" type="file" accept=".pem,.crt,.cer" class="tr-input">
                        <p class="tr-help">@if($settings->cert_path)<i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> @endif{{ $settings->cert_path ? 'มีไฟล์แล้ว (อัปโหลดใหม่เพื่อแทนที่)' : 'ยังไม่มีไฟล์' }}</p>
                    </div>
                    <div>
                        <label for="key_file" class="tr-label">กุญแจ (.pem / .key)</label>
                        <input id="key_file" name="key_file" type="file" accept=".pem,.key" class="tr-input">
                        <p class="tr-help">@if($settings->key_path)<i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i> @endif{{ $settings->key_path ? 'มีไฟล์แล้ว (อัปโหลดใหม่เพื่อแทนที่)' : 'ยังไม่มีไฟล์' }}</p>
                    </div>
                    <div>
                        <label for="cert_password" class="tr-label">รหัสผ่านกุญแจ (ถ้ามี)</label>
                        <input id="cert_password" name="cert_password" type="password" autocomplete="off" class="tr-input"
                               placeholder="{{ $settings->cert_password ? '•••••••• (บันทึกแล้ว)' : '' }}">
                    </div>
                    @if($settings->cert_path || $settings->key_path)
                        <label class="tr-option self-end">
                            <input type="checkbox" name="clear_cert" value="1" class="tr-check">
                            <span class="text-tr-danger">ลบใบรับรองและกุญแจที่บันทึกไว้</span>
                        </label>
                    @endif
                </div>
            </x-royal.card>

            <x-royal.card title="บัญชีบริษัทที่ใช้จ่ายเงิน" icon="fa-money-check">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="payer_account_no" class="tr-label">เลขบัญชี SCB ของบริษัท (10 หลัก)</label>
                        <input id="payer_account_no" name="payer_account_no" type="text" inputmode="numeric" maxlength="10" class="tr-input tr-num" value="{{ old('payer_account_no', $settings->payer_account_no) }}">
                    </div>
                    <div>
                        <label for="payer_tax_id" class="tr-label">เลขผู้เสียภาษีบริษัท (ไม่บังคับ)</label>
                        <input id="payer_tax_id" name="payer_tax_id" type="text" inputmode="numeric" maxlength="13" class="tr-input tr-num" value="{{ old('payer_tax_id', $settings->payer_tax_id) }}" placeholder="0675563000120">
                    </div>
                </div>
            </x-royal.card>

            <x-royal.card title="เพดานโอนอัตโนมัติ" icon="fa-gauge-high">
                <div class="space-y-4">
                    <label class="tr-option" :class="enabled ? '' : 'opacity-50'">
                        <input type="hidden" name="auto_payout_on_approve" value="0">
                        <input type="checkbox" name="auto_payout_on_approve" value="1" x-model="auto" :disabled="!enabled" class="tr-switch">
                        <span>
                            <span class="block font-semibold">โอนอัตโนมัติทันทีที่อนุมัติ</span>
                            <span class="block tr-hint">รวมคำขอที่ระบบอนุมัติเองตามเกณฑ์ในหน้าตั้งค่ากระเป๋าเงิน · เงินออกจากบัญชีบริษัทโดยไม่มีคนกดซ้ำ</span>
                        </span>
                    </label>
                    <div x-show="enabled && auto" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="max_auto_amount" class="tr-label">เพดานต่อรายการ (บาท) <span class="req">*</span></label>
                            <div class="tr-affix"><span>฿</span><input id="max_auto_amount" name="max_auto_amount" type="number" step="0.01" min="1" max="2000000" class="tr-input tr-num" value="{{ old('max_auto_amount', $settings->max_auto_amount) }}" placeholder="เช่น 5000" :required="enabled && auto"></div>
                        </div>
                        <div>
                            <label for="max_auto_daily_amount" class="tr-label">เพดานรวมต่อวัน (บาท) <span class="req">*</span></label>
                            <div class="tr-affix"><span>฿</span><input id="max_auto_daily_amount" name="max_auto_daily_amount" type="number" step="0.01" min="1" max="50000000" class="tr-input tr-num" value="{{ old('max_auto_daily_amount', $settings->max_auto_daily_amount) }}" placeholder="เช่น 50000" :required="enabled && auto"></div>
                            <p class="tr-help">วันนี้โอนอัตโนมัติไปแล้ว {{ number_format($stats['auto_today'], 2) }} บาท</p>
                        </div>
                        <p class="tr-help md:col-span-2">ต้องตั้งทั้งสองช่อง · ยอดเกินเพดานใดเพดานหนึ่ง = รอแอดมินกดปุ่ม "โอนผ่าน SCB" เอง</p>
                    </div>
                </div>
            </x-royal.card>

            <button type="submit" class="tr-btn tr-btn-primary w-full sm:w-auto"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
        </form>

        {{-- ทดสอบ + วิธีใช้ --}}
        <div class="min-w-0 space-y-4 md:space-y-5">
            <x-royal.card title="ทดสอบการเชื่อมต่อ" icon="fa-plug">
                <div class="space-y-3">
                    <p class="text-tr-muted m-0">ขอ token จาก SCB ด้วยค่าที่บันทึกไว้ ไม่มีการโอนเงิน</p>
                    <form action="{{ route('admin.bank-payout.test') }}" method="POST" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <button type="submit" :disabled="busy" class="tr-btn tr-btn-block">
                            <span x-show="!busy"><i class="fas fa-plug" aria-hidden="true"></i> ทดสอบ</span><span x-show="busy" x-cloak>กำลังทดสอบ…</span>
                        </button>
                    </form>
                    @if($settings->last_test_at)
                        <p class="m-0 break-words {{ $settings->last_test_ok ? 'text-tr-success' : 'text-tr-danger' }}">
                            <i class="fas {{ $settings->last_test_ok ? 'fa-circle-check' : 'fa-circle-xmark' }}" aria-hidden="true"></i> {{ $settings->last_test_message }}
                            <span class="block tr-hint">{{ $settings->last_test_at->format('d/m/Y H:i') }}</span>
                        </p>
                    @endif
                </div>
            </x-royal.card>

            <x-royal.card title="ระบบทำงานอย่างไร" icon="fa-circle-info">
                <ol class="list-decimal pl-5 space-y-2 m-0">
                    <li>ผู้ใช้ถอนได้เฉพาะเข้าบัญชีที่ยืนยันแล้ว เงินถูกกันจากกระเป๋าตอนยื่นคำขอ</li>
                    <li>อนุมัติแล้ว ระบบสั่ง SCB โอนยอดสุทธิเข้าบัญชีนั้น (อัตโนมัติ หรือกดปุ่ม)</li>
                    <li>SCB ตอบสำเร็จ → คำขอเปลี่ยนเป็น "โอนแล้ว" และแจ้งผู้ใช้</li>
                    <li>ธนาคารตอบไม่ชัด → ระบบไม่โอนซ้ำ แต่ถามสถานะทุก 5 นาทีจนได้ผล</li>
                    <li>ธนาคารแจ้งว่าไม่สำเร็จ → รอครบ 45 นาทีให้ผลเป็นที่สิ้นสุดก่อน (กันจ่ายซ้ำ) · รหัสที่ไม่ชัดเจนต้องให้แอดมินตรวจรายการเดินบัญชี</li>
                    <li>โอนไม่สำเร็จแน่นอน → คำขอยังรอโอน แอดมินได้แจ้งเตือน (สั่งใหม่ / โอนเอง / ตีกลับคืนเงิน)</li>
                </ol>
                <p class="tr-help">พร้อมเพย์: SCB API รับเฉพาะเลขบัตรประชาชน · พร้อมเพย์เบอร์มือถือต้องโอนเอง</p>
            </x-royal.card>
        </div>
    </div>

    <x-royal.card title="รายการโอนล่าสุด" icon="fa-clock-rotate-left" flush>
        <div class="tr-table-wrap mt-3">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>เวลา</th><th>คำขอ</th><th class="num">ยอด</th><th>ปลายทาง</th><th>สถานะ</th><th>เลขอ้างอิง / เหตุผล</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recent as $p)
                        <tr>
                            <td data-label="เวลา" class="whitespace-nowrap">{{ $p->created_at->format('d/m H:i') }}</td>
                            <td data-label="คำขอ">
                                <span>
                                    @if($p->withdrawalRequest)
                                        <a href="{{ route('admin.withdrawals.show', $p->withdrawal_request_id) }}" class="tr-link">{{ $p->withdrawalRequest->request_id }}</a>
                                    @else
                                        <span class="text-tr-muted">#{{ $p->withdrawal_request_id }}</span>
                                    @endif
                                    <span class="sub">{{ $p->trigger === 'auto' ? 'อัตโนมัติ' : 'แอดมินกด' }} · {{ $p->environment }}</span>
                                </span>
                            </td>
                            <td data-label="ยอด" class="num"><b>฿{{ number_format((float) $p->amount, 2) }}</b></td>
                            <td data-label="ปลายทาง" class="whitespace-nowrap">
                                @if($p->payee_proxy_id)
                                    พร้อมเพย์ ••{{ substr($p->payee_proxy_id, -4) }}
                                @elseif($p->payee_account_no)
                                    {{ $p->payee_bank_code }} ••{{ substr($p->payee_account_no, -4) }}
                                @else
                                    -
                                @endif
                            </td>
                            <td data-label="สถานะ">
                                <x-royal.status :tone="$p->status === 'completed' ? 'success' : ($p->status === 'failed' ? 'danger' : 'warning')"
                                                :icon="$p->status === 'completed' ? 'fa-circle-check' : ($p->status === 'failed' ? 'fa-circle-xmark' : 'fa-clock')"
                                                :label="$p->status_label" />
                            </td>
                            <td data-label="เลขอ้างอิง / เหตุผล">
                                <span>
                                    <span class="tr-code">{{ $p->partner_transaction_id }}</span>
                                    @if($p->error_message)
                                        <span class="block text-xs text-tr-danger">{{ \Illuminate\Support\Str::limit($p->error_message, 120) }}</span>
                                    @endif
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ยังไม่มีการโอนผ่าน SCB" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection
