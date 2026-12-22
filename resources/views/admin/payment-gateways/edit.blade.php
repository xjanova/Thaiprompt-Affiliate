@extends('layouts.admin-royal')

@section('title', 'ตั้งค่า ' . $paymentGateway->name)

@section('content')
<x-royal.page-header :title="$paymentGateway->name" icon="fa-credit-card" :sub="$paymentGateway->category_label" :back="route('admin.payment-gateways.index')">
    @if($paymentGateway->logo_url)
        <img src="{{ $paymentGateway->logo_url }}" alt="{{ $paymentGateway->name }}" class="w-12 h-12 object-contain rounded-lg p-1 border border-tr-border">
    @endif
</x-royal.page-header>

<div x-data="{
    testMode: {{ old('test_mode', $paymentGateway->test_mode) ? 'true' : 'false' }},
    isActive: {{ old('is_active', $paymentGateway->is_active) ? 'true' : 'false' }},
    supportsDeposit: {{ old('supports_deposit', $paymentGateway->supports_deposit) ? 'true' : 'false' }},
    supportsWithdrawal: {{ old('supports_withdrawal', $paymentGateway->supports_withdrawal) ? 'true' : 'false' }}
}">
    <form method="POST" action="{{ route('admin.payment-gateways.update', $paymentGateway) }}">
        @csrf
        @method('PUT')

        <section class="tr-card">
                <x-royal.section title="สถานะ" icon="fa-chart-simple" hint="ข้อมูลปัจจุบัน">
                    <dl class="tr-dl">
                        <div><dt>รหัสช่องทาง</dt><dd class="tr-code">{{ $paymentGateway->code }}</dd></div>
                        <div><dt>สถานะ</dt><dd>
                            @if($paymentGateway->is_active)
                                <x-royal.status tone="success" icon="fa-circle-check" label="เปิดใช้งาน" />
                            @else
                                <x-royal.status tone="danger" icon="fa-circle-xmark" label="ปิดใช้งาน" />
                            @endif
                        </dd></div>
                        <div><dt>การตั้งค่า</dt><dd>
                            @if($paymentGateway->isConfigured())
                                <x-royal.status tone="success" icon="fa-circle-check" label="ครบถ้วน" />
                            @else
                                <x-royal.status tone="warning" icon="fa-triangle-exclamation" label="ไม่ครบ" />
                            @endif
                        </dd></div>
                        @if($paymentGateway->last_tested_at)
                            <div><dt>ทดสอบล่าสุด</dt><dd>{{ $paymentGateway->last_tested_at->diffForHumans() }}</dd></div>
                        @endif
                    </dl>
                    <button type="button" onclick="testConnection()" class="tr-btn"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบการเชื่อมต่อ</button>
                </x-royal.section>

                <x-royal.section title="การควบคุมระบบ" icon="fa-power-off">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between gap-4">
                            <label for="is_active" class="flex-1">
                                <b class="block">เปิดใช้งาน Payment Gateway</b>
                                <span class="tr-help">อนุญาตให้ผู้ใช้ชำระเงินผ่านช่องทางนี้</span>
                            </label>
                            <input type="checkbox" id="is_active" name="is_active" value="1" class="tr-switch"
                                   {{ old('is_active', $paymentGateway->is_active) ? 'checked' : '' }} x-model="isActive">
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <label for="test_mode" class="flex-1">
                                <b class="block">โหมดทดสอบ</b>
                                <span class="tr-help">ใช้ข้อมูลทดสอบสำหรับการพัฒนา</span>
                            </label>
                            <input type="checkbox" id="test_mode" name="test_mode" value="1" class="tr-switch"
                                   {{ old('test_mode', $paymentGateway->test_mode) ? 'checked' : '' }} x-model="testMode">
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <label class="tr-option" for="supports_deposit">
                                <input type="checkbox" id="supports_deposit" name="supports_deposit" value="1" class="tr-check"
                                       {{ old('supports_deposit', $paymentGateway->supports_deposit) ? 'checked' : '' }} x-model="supportsDeposit">
                                <span>รองรับการฝากเงิน</span>
                            </label>
                            <label class="tr-option" for="supports_withdrawal">
                                <input type="checkbox" id="supports_withdrawal" name="supports_withdrawal" value="1" class="tr-check"
                                       {{ old('supports_withdrawal', $paymentGateway->supports_withdrawal) ? 'checked' : '' }} x-model="supportsWithdrawal">
                                <span>รองรับการถอนเงิน</span>
                            </label>
                        </div>
                    </div>
                </x-royal.section>

                {{-- ฟอร์มเฉพาะของแต่ละเกตเวย์ --}}
                @if(view()->exists('admin.payment-gateways.partials.' . $paymentGateway->code))
                    @include('admin.payment-gateways.partials.' . $paymentGateway->code)
                @else
                    @include('admin.payment-gateways.partials.default')
                @endif

                <x-royal.section title="ค่าธรรมเนียม" icon="fa-percent">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="tr-label" for="deposit_fee_type">ค่าธรรมเนียมการฝาก</label>
                            <div class="flex gap-2">
                                <select id="deposit_fee_type" name="fees[deposit_fee_type]" class="tr-select flex-1 min-w-0">
                                    <option value="percentage" {{ old('fees.deposit_fee_type', $paymentGateway->fees['deposit_fee_type'] ?? 'percentage') === 'percentage' ? 'selected' : '' }}>เปอร์เซ็นต์</option>
                                    <option value="fixed" {{ old('fees.deposit_fee_type', $paymentGateway->fees['deposit_fee_type'] ?? 'percentage') === 'fixed' ? 'selected' : '' }}>คงที่</option>
                                </select>
                                <input type="number" name="fees[deposit_fee_amount]" step="0.01" aria-label="จำนวนค่าธรรมเนียมการฝาก"
                                       value="{{ old('fees.deposit_fee_amount', $paymentGateway->fees['deposit_fee_amount'] ?? 0) }}"
                                       class="tr-input tr-num text-right !w-32" placeholder="0.00">
                            </div>
                        </div>
                        <div>
                            <label class="tr-label" for="withdrawal_fee_type">ค่าธรรมเนียมการถอน</label>
                            <div class="flex gap-2">
                                <select id="withdrawal_fee_type" name="fees[withdrawal_fee_type]" class="tr-select flex-1 min-w-0">
                                    <option value="percentage" {{ old('fees.withdrawal_fee_type', $paymentGateway->fees['withdrawal_fee_type'] ?? 'percentage') === 'percentage' ? 'selected' : '' }}>เปอร์เซ็นต์</option>
                                    <option value="fixed" {{ old('fees.withdrawal_fee_type', $paymentGateway->fees['withdrawal_fee_type'] ?? 'percentage') === 'fixed' ? 'selected' : '' }}>คงที่</option>
                                </select>
                                <input type="number" name="fees[withdrawal_fee_amount]" step="0.01" aria-label="จำนวนค่าธรรมเนียมการถอน"
                                       value="{{ old('fees.withdrawal_fee_amount', $paymentGateway->fees['withdrawal_fee_amount'] ?? 0) }}"
                                       class="tr-input tr-num text-right !w-32" placeholder="0.00">
                            </div>
                        </div>
                    </div>
                </x-royal.section>

                <x-royal.section title="ขีดจำกัด" icon="fa-gauge-high">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach([
                            'min_deposit' => ['ฝากขั้นต่ำ (บาท)', 1],
                            'max_deposit' => ['ฝากสูงสุด (บาท)', 1000000],
                            'min_withdrawal' => ['ถอนขั้นต่ำ (บาท)', 100],
                            'max_withdrawal' => ['ถอนสูงสุด (บาท)', 100000],
                        ] as $limitKey => [$limitLabel, $limitDefault])
                            <div>
                                <label class="tr-label" for="{{ $limitKey }}">{{ $limitLabel }}</label>
                                <input type="number" id="{{ $limitKey }}" name="limits[{{ $limitKey }}]" step="0.01"
                                       value="{{ old('limits.'.$limitKey, $paymentGateway->limits[$limitKey] ?? $limitDefault) }}"
                                       class="tr-input tr-num text-right">
                            </div>
                        @endforeach
                    </div>
                </x-royal.section>

                @if($paymentGateway->instructions)
                    <x-royal.section title="คู่มือการตั้งค่า" icon="fa-book">
                        <div class="break-words">{!! nl2br(e($paymentGateway->instructions)) !!}</div>
                    </x-royal.section>
                @endif

                @if($paymentGateway->help_url)
                    <x-royal.section title="ความช่วยเหลือ" icon="fa-circle-question">
                        <a href="{{ $paymentGateway->help_url }}" target="_blank" class="tr-btn"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> เอกสารประกอบ</a>
                    </x-royal.section>
                @endif
        </section>

        <x-royal.savebar hint="ตรวจสอบให้แน่ใจว่าข้อมูลถูกต้องก่อนบันทึก" :cancel="route('admin.payment-gateways.index')" />
    </form>

    {{-- ลบคีย์ทีละช่อง — ปุ่มอยู่ใน _secret ชี้มาที่ฟอร์มนี้ (ฟอร์มซ้อนฟอร์มไม่ได้) --}}
    <form id="clear-secret" method="POST" action="{{ route('admin.payment-gateways.secret.destroy', $paymentGateway) }}" hidden>
        @csrf
        @method('DELETE')
    </form>
</div>

<script>
async function testConnection() {
    const btn = event.target.closest('button');
    const originalText = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> กำลังทดสอบ...';
    btn.disabled = true;

    const notify = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));

    try {
        const response = await fetch('{{ route('admin.payment-gateways.test', $paymentGateway) }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });

        const data = await response.json();

        if (data.success) {
            notify('success', data.message || 'ทดสอบการเชื่อมต่อสำเร็จ');
        } else {
            notify('error', data.message || 'ทดสอบการเชื่อมต่อล้มเหลว');
        }
    } catch (error) {
        notify('error', 'เกิดข้อผิดพลาด: ' + error.message);
    } finally {
        btn.innerHTML = originalText;
        btn.disabled = false;
    }
}
</script>
@endsection
