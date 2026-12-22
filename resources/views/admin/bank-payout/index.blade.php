@extends('layouts.admin-v3')

@section('title', 'โอนเงินถอนผ่าน SCB')

@section('content')
@php
    $input = 'w-full px-4 py-2.5 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500';
    $label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1.5';
    $hint = 'text-xs text-gray-500 dark:text-gray-400 mt-1';
    $statusColor = [
        'completed' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
        'failed' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    ];
@endphp
<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h2 class="text-3xl font-bold text-gray-900 dark:text-white">🏦 โอนเงินถอนผ่าน SCB</h2>
            <p class="text-gray-600 dark:text-gray-400 mt-1">โอนเงินจากบัญชีบริษัทเข้าบัญชีผู้ถอน (ไรเดอร์ ร้านค้า สมาชิก) ด้วย SCB API Credit Transfer</p>
        </div>
        <a href="{{ route('admin.withdrawals.pending') }}" class="text-indigo-600 dark:text-indigo-400 hover:underline font-semibold">คำขอถอนเงิน →</a>
    </div>

    @if(session('success'))
        <div class="rounded-xl border-l-4 border-green-500 bg-green-50 dark:bg-green-900/30 p-4 text-green-800 dark:text-green-200">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="rounded-xl border-l-4 border-red-500 bg-red-50 dark:bg-red-900/30 p-4 text-red-800 dark:text-red-200">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border-l-4 border-red-500 bg-red-50 dark:bg-red-900/30 p-4 text-red-800 dark:text-red-200">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        </div>
    @endif

    {{-- สถานะรวม --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="glass-fusion rounded-xl p-4 border border-white/20 dark:border-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">สถานะระบบ</p>
            <p class="text-lg font-bold {{ $settings->isReady() ? 'text-green-600 dark:text-green-400' : 'text-gray-700 dark:text-gray-300' }}">
                {{ $settings->isReady() ? '🟢 เปิดใช้งาน' : ($settings->is_enabled ? '🟡 ข้อมูลไม่ครบ' : '⚪ ปิดอยู่') }}
            </p>
            <p class="{{ $hint }}">{{ $settings->isSandbox() ? 'Sandbox (ทดสอบ ไม่มีเงินจริง)' : 'Production (เงินจริง)' }}</p>
        </div>
        <div class="glass-fusion rounded-xl p-4 border border-white/20 dark:border-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">รอผลจากธนาคาร</p>
            <p class="text-2xl font-bold text-amber-600 dark:text-amber-400">{{ number_format($stats['open']) }}</p>
        </div>
        <div class="glass-fusion rounded-xl p-4 border border-white/20 dark:border-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">โอนสำเร็จวันนี้</p>
            <p class="text-2xl font-bold text-green-600 dark:text-green-400">{{ number_format($stats['completed_today']) }}</p>
            <p class="{{ $hint }}">{{ number_format($stats['completed_amount_today'], 2) }} บาท</p>
        </div>
        <div class="glass-fusion rounded-xl p-4 border border-white/20 dark:border-white/10">
            <p class="text-sm text-gray-500 dark:text-gray-400">โอนไม่สำเร็จวันนี้</p>
            <p class="text-2xl font-bold text-red-600 dark:text-red-400">{{ number_format($stats['failed_today']) }}</p>
        </div>
    </div>

    @if($missing !== [])
        <div class="rounded-xl border-l-4 border-amber-500 bg-amber-50 dark:bg-amber-900/30 p-4 text-amber-800 dark:text-amber-200">
            <p class="font-semibold">ยังกรอกไม่ครบ: {{ implode(' · ', $missing) }}</p>
            <p class="text-sm mt-1">ได้ข้อมูลจาก SCB หลังสมัครบริการ API Credit Transfer (บัญชีบริษัทต้องเป็นบัญชีนิติบุคคลของ SCB)</p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- ฟอร์มตั้งค่า --}}
        <form action="{{ route('admin.bank-payout.update') }}" method="POST" enctype="multipart/form-data"
              x-data="{ env: @js(old('environment', $settings->environment ?: 'sandbox')), enabled: @js((bool) old('is_enabled', $settings->is_enabled)), auto: @js((bool) old('auto_payout_on_approve', $settings->auto_payout_on_approve)) }"
              class="lg:col-span-2 glass-fusion rounded-xl shadow-lg p-6 border border-white/20 dark:border-white/10 space-y-6">
            @csrf

            <section class="space-y-4">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">1. ข้อมูลจาก SCB</h3>
                <div>
                    <span class="{{ $label }}">สภาพแวดล้อม</span>
                    <div class="flex flex-wrap gap-3">
                        <label class="flex items-center gap-2 px-4 py-2 rounded-xl border cursor-pointer" :class="env === 'sandbox' ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-900/30' : 'border-gray-300 dark:border-gray-600'">
                            <input type="radio" name="environment" value="sandbox" x-model="env" class="text-indigo-600">
                            <span class="text-gray-900 dark:text-gray-100">Sandbox (ทดสอบ ไม่ปิดคำขอจริง)</span>
                        </label>
                        <label class="flex items-center gap-2 px-4 py-2 rounded-xl border cursor-pointer" :class="env === 'production' ? 'border-red-500 bg-red-50 dark:bg-red-900/30' : 'border-gray-300 dark:border-gray-600'">
                            <input type="radio" name="environment" value="production" x-model="env" class="text-red-600">
                            <span class="text-gray-900 dark:text-gray-100">Production (เงินจริง)</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="api_key" class="{{ $label }}">API Key (Application Key)</label>
                        <input id="api_key" name="api_key" type="password" autocomplete="off" class="{{ $input }}"
                               placeholder="{{ $settings->api_key ? '•••••••• (บันทึกแล้ว เว้นว่างเพื่อคงค่าเดิม)' : 'วางคีย์จาก developer.scb' }}">
                    </div>
                    <div>
                        <label for="api_secret" class="{{ $label }}">API Secret (Application Secret)</label>
                        <input id="api_secret" name="api_secret" type="password" autocomplete="off" class="{{ $input }}"
                               placeholder="{{ $settings->api_secret ? '•••••••• (บันทึกแล้ว เว้นว่างเพื่อคงค่าเดิม)' : 'วาง Secret จาก developer.scb' }}">
                    </div>
                    <div>
                        <label for="corporate_id" class="{{ $label }}">Corporate ID</label>
                        <input id="corporate_id" name="corporate_id" type="text" maxlength="35" class="{{ $input }}" value="{{ old('corporate_id', $settings->corporate_id) }}">
                        <p class="{{ $hint }}">SCB ให้มาตอนเปิดบริการ</p>
                    </div>
                    <div>
                        <label for="base_url" class="{{ $label }}">API URL (ไม่บังคับ)</label>
                        <input id="base_url" name="base_url" type="url" class="{{ $input }}" value="{{ old('base_url', $settings->base_url) }}" placeholder="{{ $defaultBaseUrl }}">
                        <p class="{{ $hint }}">เว้นว่าง = ใช้ค่ามาตรฐาน · กรอกเมื่อ SCB ให้ URL อื่น</p>
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">2. บัญชีบริษัทที่ใช้จ่ายเงิน</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="payer_account_no" class="{{ $label }}">เลขบัญชี SCB ของบริษัท (10 หลัก)</label>
                        <input id="payer_account_no" name="payer_account_no" type="text" inputmode="numeric" maxlength="10" class="{{ $input }}" value="{{ old('payer_account_no', $settings->payer_account_no) }}">
                    </div>
                    <div>
                        <label for="payer_tax_id" class="{{ $label }}">เลขผู้เสียภาษีบริษัท (ไม่บังคับ)</label>
                        <input id="payer_tax_id" name="payer_tax_id" type="text" inputmode="numeric" maxlength="13" class="{{ $input }}" value="{{ old('payer_tax_id', $settings->payer_tax_id) }}" placeholder="0675563000120">
                    </div>
                </div>
            </section>

            <section class="space-y-4">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">3. ใบรับรอง SSL <span class="text-sm font-normal text-gray-500 dark:text-gray-400">(production บังคับ · sandbox ไม่ต้อง)</span></h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="cert_file" class="{{ $label }}">ใบรับรอง (.pem / .crt)</label>
                        <input id="cert_file" name="cert_file" type="file" accept=".pem,.crt,.cer" class="{{ $input }}">
                        <p class="{{ $hint }}">{{ $settings->cert_path ? '✅ มีไฟล์แล้ว (อัปโหลดใหม่เพื่อแทนที่)' : 'ยังไม่มีไฟล์' }}</p>
                    </div>
                    <div>
                        <label for="key_file" class="{{ $label }}">กุญแจ (.pem / .key)</label>
                        <input id="key_file" name="key_file" type="file" accept=".pem,.key" class="{{ $input }}">
                        <p class="{{ $hint }}">{{ $settings->key_path ? '✅ มีไฟล์แล้ว (อัปโหลดใหม่เพื่อแทนที่)' : 'ยังไม่มีไฟล์' }}</p>
                    </div>
                    <div>
                        <label for="cert_password" class="{{ $label }}">รหัสผ่านกุญแจ (ถ้ามี)</label>
                        <input id="cert_password" name="cert_password" type="password" autocomplete="off" class="{{ $input }}"
                               placeholder="{{ $settings->cert_password ? '•••••••• (บันทึกแล้ว)' : '' }}">
                    </div>
                    @if($settings->cert_path || $settings->key_path)
                        <label class="flex items-center gap-2 self-end pb-3 text-sm text-gray-700 dark:text-gray-300">
                            <input type="checkbox" name="clear_cert" value="1" class="rounded text-red-600">
                            ลบใบรับรองและกุญแจที่บันทึกไว้
                        </label>
                    @endif
                </div>
            </section>

            <section class="space-y-4">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">4. การใช้งาน</h3>
                <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 dark:border-gray-700 cursor-pointer">
                    <input type="hidden" name="is_enabled" value="0">
                    <input type="checkbox" name="is_enabled" value="1" x-model="enabled" class="mt-1 rounded text-indigo-600">
                    <span>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">เปิดใช้การโอนผ่าน SCB</span>
                        <span class="block {{ $hint }}">เปิดแล้วหน้าคำขอถอนที่อนุมัติแล้วจะมีปุ่ม "โอนผ่าน SCB" · ปิด = แอดมินโอนเองแนบสลิปเหมือนเดิม</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 p-4 rounded-xl border border-gray-200 dark:border-gray-700 cursor-pointer" :class="enabled ? '' : 'opacity-50'">
                    <input type="hidden" name="auto_payout_on_approve" value="0">
                    <input type="checkbox" name="auto_payout_on_approve" value="1" x-model="auto" :disabled="!enabled" class="mt-1 rounded text-indigo-600">
                    <span>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">โอนอัตโนมัติทันทีที่อนุมัติ</span>
                        <span class="block {{ $hint }}">รวมคำขอที่ระบบอนุมัติเองตามเกณฑ์ในหน้าตั้งค่ากระเป๋าเงิน · เงินออกจากบัญชีบริษัทโดยไม่มีคนกดซ้ำ</span>
                    </span>
                </label>
                <div x-show="enabled && auto" x-cloak class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="max_auto_amount" class="{{ $label }}">เพดานต่อรายการ (บาท) <span class="text-red-500">*</span></label>
                        <input id="max_auto_amount" name="max_auto_amount" type="number" step="0.01" min="1" max="2000000" class="{{ $input }}" value="{{ old('max_auto_amount', $settings->max_auto_amount) }}" placeholder="เช่น 5000" :required="enabled && auto">
                    </div>
                    <div>
                        <label for="max_auto_daily_amount" class="{{ $label }}">เพดานรวมต่อวัน (บาท) <span class="text-red-500">*</span></label>
                        <input id="max_auto_daily_amount" name="max_auto_daily_amount" type="number" step="0.01" min="1" max="50000000" class="{{ $input }}" value="{{ old('max_auto_daily_amount', $settings->max_auto_daily_amount) }}" placeholder="เช่น 50000" :required="enabled && auto">
                        <p class="{{ $hint }}">วันนี้โอนอัตโนมัติไปแล้ว {{ number_format($stats['auto_today'], 2) }} บาท</p>
                    </div>
                    <p class="{{ $hint }} md:col-span-2">ต้องตั้งทั้งสองช่อง · ยอดเกินเพดานใดเพดานหนึ่ง = รอแอดมินกดปุ่ม "โอนผ่าน SCB" เอง</p>
                </div>
                <p x-show="enabled && env === 'production'" x-cloak class="text-sm text-red-600 dark:text-red-400 font-semibold">⚠️ Production = เงินจริงออกจากบัญชีบริษัท ต้องกดทดสอบการเชื่อมต่อให้ผ่านก่อน ระบบจึงยอมให้เปิด</p>
            </section>

            <div class="flex flex-col sm:flex-row gap-3 pt-2">
                <button type="submit" class="w-full sm:w-auto px-6 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-semibold transition">💾 บันทึก</button>
            </div>
        </form>

        {{-- ทดสอบ + วิธีใช้ --}}
        <div class="space-y-6">
            <div class="glass-fusion rounded-xl shadow-lg p-6 border border-white/20 dark:border-white/10 space-y-3">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white">ทดสอบการเชื่อมต่อ</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400">ขอ token จาก SCB ด้วยค่าที่บันทึกไว้ ไม่มีการโอนเงิน</p>
                <form action="{{ route('admin.bank-payout.test') }}" method="POST" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <button type="submit" :disabled="busy" class="w-full px-4 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white font-semibold transition">
                        <span x-show="!busy">🔌 ทดสอบ</span><span x-show="busy" x-cloak>กำลังทดสอบ…</span>
                    </button>
                </form>
                @if($settings->last_test_at)
                    <p class="text-sm {{ $settings->last_test_ok ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                        {{ $settings->last_test_ok ? '✅' : '❌' }} {{ $settings->last_test_message }}
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $settings->last_test_at->format('d/m/Y H:i') }}</span>
                    </p>
                @endif
            </div>

            <div class="glass-fusion rounded-xl shadow-lg p-6 border border-white/20 dark:border-white/10">
                <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-3">ระบบทำงานอย่างไร</h3>
                <ol class="list-decimal pl-5 space-y-2 text-sm text-gray-700 dark:text-gray-300">
                    <li>ผู้ใช้ถอนได้เฉพาะเข้าบัญชีที่ยืนยันแล้ว เงินถูกกันจากกระเป๋าตอนยื่นคำขอ</li>
                    <li>อนุมัติแล้ว ระบบสั่ง SCB โอนยอดสุทธิเข้าบัญชีนั้น (อัตโนมัติ หรือกดปุ่ม)</li>
                    <li>SCB ตอบสำเร็จ → คำขอเปลี่ยนเป็น "โอนแล้ว" และแจ้งผู้ใช้</li>
                    <li>ธนาคารตอบไม่ชัด → ระบบไม่โอนซ้ำ แต่ถามสถานะทุก 5 นาทีจนได้ผล</li>
                    <li>ธนาคารแจ้งว่าไม่สำเร็จ → รอครบ 45 นาทีให้ผลเป็นที่สิ้นสุดก่อน (กันจ่ายซ้ำ) · รหัสที่ไม่ชัดเจนต้องให้แอดมินตรวจรายการเดินบัญชี</li>
                    <li>โอนไม่สำเร็จแน่นอน → คำขอยังรอโอน แอดมินได้แจ้งเตือน (สั่งใหม่ / โอนเอง / ตีกลับคืนเงิน)</li>
                </ol>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-3">พร้อมเพย์: SCB API รับเฉพาะเลขบัตรประชาชน · พร้อมเพย์เบอร์มือถือต้องโอนเอง</p>
            </div>
        </div>
    </div>

    {{-- รายการโอนล่าสุด --}}
    <div class="glass-fusion rounded-xl shadow-lg border border-white/20 dark:border-white/10 overflow-hidden">
        <div class="p-6 pb-3">
            <h3 class="text-lg font-bold text-gray-900 dark:text-white">รายการโอนล่าสุด</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700 text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800/60">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">เวลา</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">คำขอ</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-500 dark:text-gray-300">ยอด</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">ปลายทาง</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">สถานะ</th>
                        <th class="px-4 py-3 text-left font-medium text-gray-500 dark:text-gray-300">เลขอ้างอิง / เหตุผล</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($recent as $p)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/40">
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700 dark:text-gray-300">{{ $p->created_at->format('d/m H:i') }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if($p->withdrawalRequest)
                                    <a href="{{ route('admin.withdrawals.show', $p->withdrawal_request_id) }}" class="text-indigo-600 dark:text-indigo-400 hover:underline">{{ $p->withdrawalRequest->request_id }}</a>
                                @else
                                    <span class="text-gray-400">#{{ $p->withdrawal_request_id }}</span>
                                @endif
                                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ $p->trigger === 'auto' ? 'อัตโนมัติ' : 'แอดมินกด' }} · {{ $p->environment }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-gray-100 whitespace-nowrap">{{ number_format((float) $p->amount, 2) }}</td>
                            <td class="px-4 py-3 whitespace-nowrap text-gray-700 dark:text-gray-300">
                                @if($p->payee_proxy_id)
                                    พร้อมเพย์ ••{{ substr($p->payee_proxy_id, -4) }}
                                @elseif($p->payee_account_no)
                                    {{ $p->payee_bank_code }} ••{{ substr($p->payee_account_no, -4) }}
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $statusColor[$p->status] ?? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300' }}">{{ $p->status_label }}</span>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-400">
                                <span class="font-mono text-xs">{{ $p->partner_transaction_id }}</span>
                                @if($p->error_message)
                                    <span class="block text-xs text-red-600 dark:text-red-400">{{ \Illuminate\Support\Str::limit($p->error_message, 120) }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">ยังไม่มีการโอนผ่าน SCB</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
