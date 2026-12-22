@extends('layouts.admin-royal')

@section('title', 'Payment Gateways Management')

@section('content')
<x-royal.page-header title="ช่องทางชำระเงิน" icon="fa-credit-card" sub="จัดการช่องทางการชำระเงินทั้งหมดของระบบ" />

<div class="space-y-4 md:space-y-5" x-data="{ activeTab: 'gateways' }">
    {{-- แท็บ --}}
    <div class="tr-tabs" role="tablist">
        <button type="button" role="tab" class="tr-tab" :aria-selected="activeTab === 'gateways'" @click="activeTab = 'gateways'">
            <i class="fas fa-credit-card" aria-hidden="true"></i> ช่องทางชำระเงิน <span class="tr-pill">{{ $stats['total'] }}</span>
        </button>
        <button type="button" role="tab" class="tr-tab" :aria-selected="activeTab === 'bank-accounts'" @click="activeTab = 'bank-accounts'">
            <i class="fas fa-building-columns" aria-hidden="true"></i> บัญชีธนาคาร &amp; SMS Checker <span class="tr-pill">{{ $bankStats['total'] }}</span>
        </button>
    </div>

    {{-- ==================== แท็บ 1: Payment Gateways ==================== --}}
    <div x-show="activeTab === 'gateways'" role="tabpanel" class="space-y-4 md:space-y-5">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="ทั้งหมด" :value="$stats['total']" icon="fa-credit-card" />
            <x-royal.kpi label="กำลังใช้งาน" :value="$stats['active']" icon="fa-circle-check" tone="success" />
            <x-royal.kpi label="ตั้งค่าแล้ว" :value="$stats['configured']" icon="fa-sliders" tone="info" />
            <x-royal.kpi label="เร็วๆ นี้" :value="$stats['coming_soon']" icon="fa-clock" tone="warning" />
        </div>

        @foreach($gateways as $category => $categoryGateways)
            @php($categoryIcon = $category === 'bank' ? 'fa-building-columns' : ($category === 'e-wallet' ? 'fa-wallet' : ($category === 'crypto' ? 'fa-coins' : ($category === 'international' ? 'fa-globe' : 'fa-credit-card'))))
            <x-royal.card :title="$categoryGateways->first()->category_label" :icon="$categoryIcon" :hint="$categoryGateways->count().' ช่องทาง'">
                <div class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-3 md:gap-4">
                    @foreach($categoryGateways as $gateway)
                        @php($badge = [
                            'green' => ['success', 'fa-circle-check'],
                            'yellow' => ['warning', 'fa-triangle-exclamation'],
                            'red' => ['danger', 'fa-circle-xmark'],
                        ][$gateway->status_badge] ?? ['neutral', 'fa-circle-minus'])
                        @php($statusThai = [
                            'Coming Soon' => 'เร็วๆ นี้',
                            'Unavailable' => 'ไม่พร้อมใช้',
                            'Active' => 'ใช้งาน',
                            'Incomplete' => 'ตั้งค่าไม่ครบ',
                            'Inactive' => 'ปิดใช้งาน',
                        ][$gateway->status_text] ?? $gateway->status_text)
                        <article class="flex flex-col gap-3 p-4 rounded-xl border border-tr-border {{ $gateway->is_coming_soon ? 'opacity-75' : '' }}">
                            <div class="flex items-center gap-3">
                                @if($gateway->logo_url)
                                    <img src="{{ $gateway->logo_url }}" alt="{{ $gateway->name }}" class="w-12 h-12 flex-none object-contain rounded-lg p-1 border border-tr-border">
                                @else
                                    <span class="w-12 h-12 flex-none grid place-items-center rounded-lg border border-tr-border text-xl text-tr-gold-ink" aria-hidden="true"><i class="fas {{ $categoryIcon }}"></i></span>
                                @endif
                                <div class="flex-1 min-w-0">
                                    <h3 class="m-0 text-base font-semibold break-words">{{ $gateway->name }}</h3>
                                    <p class="m-0 tr-code text-tr-muted">{{ $gateway->code }}</p>
                                </div>
                                @if(! $gateway->is_coming_soon)
                                    <input type="checkbox" class="tr-switch gateway-toggle disabled:opacity-50 disabled:cursor-not-allowed"
                                           aria-label="เปิด/ปิดใช้งาน {{ $gateway->name }}"
                                           data-id="{{ $gateway->id }}"
                                           {{ $gateway->is_active ? 'checked' : '' }}
                                           {{ !$gateway->isConfigured() ? 'disabled' : '' }}>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-royal.status :tone="$badge[0]" :icon="$badge[1]" :label="$statusThai" />
                                @if($gateway->test_mode)
                                    <x-royal.status tone="warning" icon="fa-flask" label="โหมดทดสอบ" />
                                @endif
                                @if($gateway->supports_deposit)
                                    <x-royal.status tone="neutral" icon="fa-arrow-down" label="ฝาก" />
                                @endif
                                @if($gateway->supports_withdrawal)
                                    <x-royal.status tone="neutral" icon="fa-arrow-up" label="ถอน" />
                                @endif
                            </div>

                            <p class="m-0 text-tr-muted line-clamp-2">{{ $gateway->description ?? 'ไม่มีคำอธิบาย' }}</p>

                            <div class="flex gap-2 mt-auto">
                                @if(!$gateway->is_coming_soon)
                                    <a href="{{ route('admin.payment-gateways.edit', $gateway) }}" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
                                    @if($gateway->isConfigured())
                                        <button type="button" onclick="testGateway({{ $gateway->id }})" class="tr-btn" title="ทดสอบการเชื่อมต่อ" aria-label="ทดสอบการเชื่อมต่อ {{ $gateway->name }}">
                                            <i class="fas fa-vial" aria-hidden="true"></i>
                                        </button>
                                    @endif
                                @else
                                    <span class="tr-btn flex-1" aria-disabled="true"><i class="fas fa-clock" aria-hidden="true"></i> เร็วๆ นี้</span>
                                @endif
                            </div>

                            @if($gateway->last_tested_at)
                                <p class="m-0 pt-2 border-t border-tr-border tr-hint">
                                    <i class="fas fa-circle-check text-tr-success" aria-hidden="true"></i>
                                    ทดสอบล่าสุด: {{ $gateway->last_tested_at->diffForHumans() }}
                                </p>
                            @endif
                        </article>
                    @endforeach
                </div>
            </x-royal.card>
        @endforeach

        @if($gateways->isEmpty())
            <x-royal.card>
                <x-royal.empty icon="fa-credit-card" title="ยังไม่มี Payment Gateway" text="กรุณารัน Seeder เพื่อเพิ่ม Payment Gateways เริ่มต้น">
                    <code class="tr-code">php artisan db:seed --class=PaymentGatewaySeeder</code>
                </x-royal.empty>
            </x-royal.card>
        @endif
    </div>

    {{-- ==================== แท็บ 2: บัญชีธนาคาร & SMS Checker ==================== --}}
    <div x-show="activeTab === 'bank-accounts'" role="tabpanel" class="space-y-4 md:space-y-5" x-cloak>
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
            <x-royal.kpi label="บัญชีทั้งหมด" :value="$bankStats['total']" icon="fa-building-columns" />
            <x-royal.kpi label="เปิดใช้งาน" :value="$bankStats['active']" icon="fa-circle-check" tone="success" />
            <x-royal.kpi label="SMS Checker" :value="$bankStats['sms_enabled']" icon="fa-mobile-screen" tone="info" />
            <x-royal.kpi label="PromptPay" :value="$bankStats['promptpay']" icon="fa-qrcode" />
        </div>

        @if($smsDevices->isNotEmpty())
            <x-royal.card title="อุปกรณ์ SMS Checker" icon="fa-mobile-screen">
                <x-slot:actions>
                    <a href="{{ route('admin.smschecker.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-gear" aria-hidden="true"></i> จัดการอุปกรณ์</a>
                </x-slot:actions>
                <p class="tr-help mt-0 mb-3">อุปกรณ์ที่กำลังตรวจสอบ SMS ชำระเงินอัตโนมัติ</p>
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                    @foreach($smsDevices as $device)
                        <div class="p-4 rounded-xl border border-tr-border">
                            <div class="flex items-center gap-3">
                                <i class="fas fa-mobile-screen text-xl text-tr-gold-ink" aria-hidden="true"></i>
                                <div class="flex-1 min-w-0">
                                    <h4 class="m-0 font-semibold truncate">{{ $device->device_name ?? $device->device_id }}</h4>
                                    <p class="m-0 tr-code text-tr-muted truncate">{{ $device->device_id }}</p>
                                </div>
                                @if($device->status === 'active')
                                    <x-royal.status tone="success" icon="fa-circle-check" label="ออนไลน์" />
                                @else
                                    <x-royal.status tone="neutral" icon="fa-circle-minus" label="ออฟไลน์" />
                                @endif
                            </div>
                            @if($device->last_active_at)
                                <p class="mb-0 mt-2 tr-hint"><i class="fas fa-clock" aria-hidden="true"></i> ใช้งานล่าสุด: {{ $device->last_active_at->diffForHumans() }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-royal.card>
        @endif

        <x-royal.card title="บัญชีธนาคาร" icon="fa-building-columns" flush>
            <x-slot:actions>
                <a href="{{ route('admin.payment-bank-accounts.create') }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชี</a>
            </x-slot:actions>
            <p class="tr-help mt-0 px-4 md:px-[22px]">จัดการบัญชีรับชำระเงิน, PromptPay และ SMS Checker</p>

            @if($bankAccounts->isNotEmpty())
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr>
                                <th>ธนาคาร</th>
                                <th>เลขบัญชี</th>
                                <th>ชื่อบัญชี</th>
                                <th>PromptPay</th>
                                <th>SMS Checker</th>
                                <th>สถานะ</th>
                                <th class="act">จัดการ</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($bankAccounts as $account)
                                <tr>
                                    <td data-label="ธนาคาร">
                                        <span>
                                            <b>{{ $account->bank_name }}</b>
                                            @if($account->is_default)
                                                <x-royal.status tone="warning" icon="fa-star" label="หลัก" />
                                            @endif
                                            <span class="sub">{{ $account->bank_code }}</span>
                                        </span>
                                    </td>
                                    <td data-label="เลขบัญชี">
                                        <span><span class="tr-num">{{ $account->masked_account_number }}</span>
                                        @if($account->branch)<span class="sub">สาขา: {{ $account->branch }}</span>@endif</span>
                                    </td>
                                    <td data-label="ชื่อบัญชี">{{ $account->account_name }}</td>
                                    <td data-label="PromptPay">
                                        @if($account->hasPromptpay())
                                            <span><i class="fas fa-qrcode text-tr-gold-ink" aria-hidden="true"></i> <span class="tr-num">{{ $account->masked_promptpay_id }}</span>
                                            <span class="sub">{{ $account->promptpay_type }}</span></span>
                                        @else
                                            <span class="text-tr-muted">-</span>
                                        @endif
                                    </td>
                                    <td data-label="SMS Checker">
                                        @if($account->isSmsCheckerEnabled())
                                            <x-royal.status tone="success" icon="fa-circle-check" label="เปิด" />
                                        @else
                                            <x-royal.status tone="neutral" icon="fa-circle-xmark" label="ปิด" />
                                        @endif
                                    </td>
                                    <td data-label="สถานะ">
                                        @if($account->is_active)
                                            <x-royal.status tone="success" icon="fa-circle-check" label="เปิดใช้งาน" />
                                        @else
                                            <x-royal.status tone="danger" icon="fa-circle-xmark" label="ปิดใช้งาน" />
                                        @endif
                                    </td>
                                    <td class="act">
                                        @if(!$account->is_default)
                                            <form action="{{ route('admin.payment-bank-accounts.set-default', $account) }}" method="POST" class="inline-block">
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm" title="ตั้งเป็นบัญชีหลัก"><i class="fas fa-star" aria-hidden="true"></i> <span class="md:sr-only">ตั้งเป็นบัญชีหลัก</span></button>
                                            </form>
                                        @endif
                                        <form action="{{ route('admin.payment-bank-accounts.toggle', $account) }}" method="POST" class="inline-block">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm {{ $account->is_active ? 'tr-btn-danger-outline' : '' }}" title="{{ $account->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}">
                                                <i class="fas fa-{{ $account->is_active ? 'toggle-on' : 'toggle-off' }}" aria-hidden="true"></i> <span class="md:sr-only">{{ $account->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}</span>
                                            </button>
                                        </form>
                                        <a href="{{ route('admin.payment-bank-accounts.edit', $account) }}" class="tr-btn tr-btn-sm" title="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i> <span class="md:sr-only">แก้ไข</span></a>
                                        <form action="{{ route('admin.payment-bank-accounts.destroy', $account) }}" method="POST" class="inline-block"
                                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบบัญชีนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ"><i class="fas fa-trash" aria-hidden="true"></i> <span class="md:sr-only">ลบ</span></button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <x-royal.empty icon="fa-building-columns" title="ยังไม่มีบัญชีธนาคาร" text="เพิ่มบัญชีธนาคารเพื่อรับชำระเงินผ่านการโอนเงินและ PromptPay">
                    <a href="{{ route('admin.payment-bank-accounts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชีธนาคาร</a>
                </x-royal.empty>
            @endif
        </x-royal.card>

        <x-royal.card title="ระบบ SMS Checker ทำงานอย่างไร?" icon="fa-circle-info">
            <ol class="list-decimal pl-5 m-0 grid grid-cols-1 md:grid-cols-3 gap-4 md:gap-8">
                <li><b class="block">ลูกค้าโอนเงิน</b><span class="text-tr-muted">โอนเงินผ่านธนาคาร/PromptPay ด้วยยอดที่ระบบสร้างให้ (มีทศนิยม)</span></li>
                <li><b class="block">แอพ SMS Checker ตรวจจับ</b><span class="text-tr-muted">แอพ Android อ่าน SMS จากธนาคาร แล้วส่งข้อมูลมาที่ระบบ</span></li>
                <li><b class="block">จับคู่อัตโนมัติ</b><span class="text-tr-muted">ระบบจับคู่ยอดเงินที่โอนกับคำสั่งซื้อ แล้วยืนยันอัตโนมัติ</span></li>
            </ol>
        </x-royal.card>
    </div>
</div>

<script>
// สลับเปิด/ปิดเกตเวย์
document.querySelectorAll('.gateway-toggle').forEach(toggle => {
    toggle.addEventListener('change', async function() {
        const gatewayId = this.dataset.id;
        const isActive = this.checked;

        try {
            const response = await fetch(`/admin/payment-gateways/${gatewayId}/toggle`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                }
            });

            const data = await response.json();

            if (data.success) {
                showNotification('success', data.message || (isActive ? 'เปิดใช้งานแล้ว' : 'ปิดใช้งานแล้ว'));
            } else {
                // คืนค่าสวิตช์
                this.checked = !isActive;
                showNotification('error', data.error || 'เกิดข้อผิดพลาด');
            }
        } catch (error) {
            this.checked = !isActive;
            showNotification('error', 'เกิดข้อผิดพลาดในการเชื่อมต่อ');
        }
    });
});

// ทดสอบการเชื่อมต่อเกตเวย์
async function testGateway(gatewayId) {
    showNotification('info', 'กำลังทดสอบการเชื่อมต่อ...');

    try {
        const response = await fetch(`/admin/payment-gateways/${gatewayId}/test`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            }
        });

        const data = await response.json();

        if (data.success) {
            showNotification('success', data.message || 'ทดสอบการเชื่อมต่อสำเร็จ');
        } else {
            showNotification('error', data.message || 'ทดสอบการเชื่อมต่อล้มเหลว');
        }
    } catch (error) {
        showNotification('error', 'เกิดข้อผิดพลาดในการทดสอบ');
    }
}

// แจ้งผลผ่าน toast ของ layout
function showNotification(type, message) {
    window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
}
</script>
@endsection
