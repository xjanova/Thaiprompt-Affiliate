@extends('layouts.admin-royal')

@section('title', 'Payment Gateways Management')

@section('content')
<x-royal.page-header title="ช่องทางชำระเงิน" icon="fa-credit-card" sub="จัดการช่องทางการชำระเงินทั้งหมดของระบบ" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => $stats['total'], 'icon' => 'fa-credit-card'],
        ['label' => 'กำลังใช้งาน', 'value' => $stats['active'], 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ตั้งค่าแล้ว', 'value' => $stats['configured'], 'icon' => 'fa-sliders', 'tone' => 'info'],
        ['label' => 'เร็วๆ นี้', 'value' => $stats['coming_soon'], 'icon' => 'fa-clock', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        @include('admin.payment-gateways._tabs')
        @foreach($gateways as $category => $categoryGateways)
            @php($categoryIcon = $category === 'bank' ? 'fa-building-columns' : ($category === 'e-wallet' ? 'fa-wallet' : ($category === 'crypto' ? 'fa-coins' : ($category === 'international' ? 'fa-globe' : 'fa-credit-card'))))
            <x-royal.section :title="$categoryGateways->first()->category_label" :icon="$categoryIcon" :hint="$categoryGateways->count().' ช่องทาง'">
                <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-3 md:gap-4">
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
            </x-royal.section>
        @endforeach

        @if($gateways->isEmpty())
            <x-royal.card>
                <x-royal.empty icon="fa-credit-card" title="ยังไม่มี Payment Gateway" text="กรุณารัน Seeder เพื่อเพิ่ม Payment Gateways เริ่มต้น">
                    <code class="tr-code">php artisan db:seed --class=PaymentGatewaySeeder</code>
                </x-royal.empty>
            </x-royal.card>
        @endif
    </section>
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
