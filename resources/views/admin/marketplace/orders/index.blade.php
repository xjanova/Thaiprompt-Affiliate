@extends('layouts.admin-v3')

@section('title', 'ออเดอร์ Marketplace')

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background --}}
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 right-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface"></div>
            <div class="absolute bottom-0 left-0 w-96 h-96 rounded-full blur-3xl animate-pulse bg-tr-surface" style="animation-delay: 0.5s"></div>
        </div>

        {{-- Floating Icons --}}
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div class="absolute text-white/10 text-8xl top-10 right-20" style="animation: float 6s ease-in-out infinite">
                <i class="fas fa-shopping-cart"></i>
            </div>
            <div class="absolute text-white/10 text-6xl bottom-10 right-40" style="animation: float 6s ease-in-out infinite; animation-delay: 0.3s">
                <i class="fas fa-receipt"></i>
            </div>
        </div>

        {{-- Header Content --}}
        <div class="relative z-10">
            <div class="flex items-center gap-4 mb-3">
                <div class="p-4 tr-card">
                    <i class="fas fa-shopping-cart text-4xl text-tr-ink drop-shadow-lg"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-white drop-shadow-lg">ออเดอร์ Marketplace</h1>
                    <p class="text-white/85 text-lg mt-1">ออเดอร์ที่ Sync มาจาก Lazada, Shopee, TikTok Shop</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-shopping-cart text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['total_orders'] ?? 0) }}</p>
                <p class="text-sm opacity-90">ออเดอร์ทั้งหมด</p>
            </div>
        </div>

        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-clock text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['pending_orders'] ?? 0) }}</p>
                <p class="text-sm opacity-90">รอดำเนินการ</p>
            </div>
        </div>

        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-check-circle text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['completed_orders'] ?? 0) }}</p>
                <p class="text-sm opacity-90">สำเร็จ</p>
            </div>
        </div>

        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-money-bill-wave text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-2xl font-bold mb-1">฿{{ number_format($stats['total_sales'] ?? 0, 0) }}</p>
                <p class="text-sm opacity-90">ยอดขายรวม</p>
            </div>
        </div>

        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-calculator text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['pending_commissions'] ?? 0) }}</p>
                <p class="text-sm opacity-90">รอคำนวณคอมฯ</p>
            </div>
        </div>

        <div class="group relative overflow-hidden rounded-xl p-5 text-white transform transition-all duration-300 bg-tr-navy">
            <div class="absolute -right-6 -top-6 opacity-10">
                <i class="fas fa-coins text-7xl"></i>
            </div>
            <div class="relative z-10">
                <p class="text-3xl font-bold mb-1">{{ number_format($stats['paid_commissions'] ?? 0) }}</p>
                <p class="text-sm opacity-90">จ่ายคอมฯแล้ว</p>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="p-6 tr-card">
        <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
            <i class="fas fa-filter text-tr-info"></i>
            ตัวกรองข้อมูล
        </h3>

        <form method="GET" action="{{ route('admin.marketplace.orders.index') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div class="md:col-span-1">
                <div class="relative">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="ค้นหาเลขออเดอร์..."
                           class="w-full pl-12 pr-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <i class="fas fa-search text-tr-muted"></i>
                    </div>
                </div>
            </div>

            <div>
                <select name="platform" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทุก Platform</option>
                    @foreach($platforms ?? [] as $platform)
                        <option value="{{ $platform->id }}" {{ request('platform') == $platform->id ? 'selected' : '' }}>
                            {{ $platform->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <select name="order_status" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทุกสถานะ</option>
                    <option value="pending" {{ request('order_status') == 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                    <option value="processing" {{ request('order_status') == 'processing' ? 'selected' : '' }}>กำลังดำเนินการ</option>
                    <option value="shipped" {{ request('order_status') == 'shipped' ? 'selected' : '' }}>จัดส่งแล้ว</option>
                    <option value="completed" {{ request('order_status') == 'completed' ? 'selected' : '' }}>สำเร็จ</option>
                    <option value="cancelled" {{ request('order_status') == 'cancelled' ? 'selected' : '' }}>ยกเลิก</option>
                </select>
            </div>

            <div>
                <select name="commission_status" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">สถานะคอมมิชชั่น</option>
                    <option value="pending" {{ request('commission_status') == 'pending' ? 'selected' : '' }}>รอคำนวณ</option>
                    <option value="calculated" {{ request('commission_status') == 'calculated' ? 'selected' : '' }}>คำนวณแล้ว</option>
                    <option value="paid" {{ request('commission_status') == 'paid' ? 'selected' : '' }}>จ่ายแล้ว</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all transform flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search"></i>
                    ค้นหา
                </button>
                <a href="{{ route('admin.marketplace.orders.index') }}" class="px-4 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl transition-all bg-tr-sunken">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Orders Table --}}
    <div class="overflow-hidden tr-card">
        <div class="p-6 border-b border-tr-border bg-tr-raised">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-list text-tr-info"></i>
                    รายการออเดอร์
                </h3>
                <span class="px-4 py-2 text-tr-info rounded-xl text-sm font-semibold bg-tr-info-soft">
                    {{ number_format(($orders ?? collect())->total()) }} รายการ
                </span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-raised">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-receipt mr-1 text-tr-info"></i> ออเดอร์
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-store mr-1 text-tr-warning"></i> Platform
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-user mr-1 text-tr-info"></i> ลูกค้า
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-info-circle mr-1 text-tr-info"></i> สถานะ
                        </th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-money-bill mr-1 text-tr-success"></i> ยอดรวม
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-coins mr-1 text-tr-warning"></i> คอมมิชชั่น
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-calendar mr-1 text-tr-muted"></i> วันที่
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase">
                            <i class="fas fa-cogs mr-1 text-tr-gold-ink"></i> จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($orders ?? [] as $order)
                        <tr class="hover:to-transparent transition-all duration-200">
                            <td class="px-6 py-4">
                                <p class="font-semibold text-tr-ink">{{ $order->external_order_id }}</p>
                                <p class="text-sm text-tr-muted">{{ $order->order_number }}</p>
                            </td>
                            <td class="px-6 py-4">
                                @if($order->platform)
                                    @php
                                        $pColors = [
                                            'lazada' => 'text-tr-info bg-tr-info-soft',
                                            'shopee' => 'text-tr-warning bg-tr-warning-soft',
                                            'tiktok' => 'text-tr-gold-ink bg-tr-raised',
                                        ];
                                    @endphp
                                    <span class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $pColors[$order->platform->slug ?? ''] ?? 'text-tr-ink bg-tr-sunken' }}">
                                        {{ $order->platform->name }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4">
                                <p class="text-tr-ink">{{ $order->customer_name ?? '-' }}</p>
                                <p class="text-sm text-tr-muted">{{ $order->customer_email ?? $order->customer_phone ?? '-' }}</p>
                            </td>
                            <td class="px-6 py-4 text-center">
                                @php
                                    $statusConfig = [
                                        'pending' => ['gradient' => '', 'icon' => 'fa-clock', 'label' => 'รอดำเนินการ'],
                                        'processing' => ['gradient' => '', 'icon' => 'fa-spinner', 'label' => 'กำลังดำเนินการ'],
                                        'shipped' => ['gradient' => '', 'icon' => 'fa-truck', 'label' => 'จัดส่งแล้ว'],
                                        'delivered' => ['gradient' => '', 'icon' => 'fa-box', 'label' => 'ส่งถึงแล้ว'],
                                        'completed' => ['gradient' => '', 'icon' => 'fa-check-circle', 'label' => 'สำเร็จ'],
                                        'cancelled' => ['gradient' => '', 'icon' => 'fa-times-circle', 'label' => 'ยกเลิก'],
                                    ];
                                    $sConfig = $statusConfig[$order->order_status] ?? $statusConfig['pending'];
                                @endphp
                                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold {{ $sConfig['gradient'] }} text-tr-ink">
                                    <i class="fas {{ $sConfig['icon'] }}"></i>
                                    {{ $sConfig['label'] }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <span class="text-lg font-bold text-tr-ink">
                                    ฿{{ number_format($order->total_amount, 2) }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center">
                                @php
                                    $commColors = [
                                        'pending' => 'text-tr-ink bg-tr-sunken',
                                        'calculated' => 'text-tr-warning bg-tr-warning-soft',
                                        'approved' => 'text-tr-info bg-tr-info-soft',
                                        'paid' => 'text-tr-success bg-tr-success-soft',
                                    ];
                                @endphp
                                <span class="px-3 py-1.5 rounded-xl text-xs font-semibold {{ $commColors[$order->commission_status ?? 'pending'] }}">
                                    {{ $order->commission_status ?? 'pending' }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-center text-sm text-tr-muted">
                                {{ $order->ordered_at ? \Carbon\Carbon::parse($order->ordered_at)->format('d/m/Y') : '-' }}
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="{{ route('admin.marketplace.orders.show', $order) }}"
                                       class="w-10 h-10 rounded-xl text-tr-info flex items-center justify-center hover:bg-tr-info-soft transition-all bg-tr-info-soft"
                                       title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    @if($order->commission_status === 'pending' && $order->order_status === 'completed')
                                        <button type="button"
                                                onclick="calculateCommission({{ $order->id }})"
                                                class="w-10 h-10 rounded-xl text-tr-success flex items-center justify-center hover:bg-tr-success-soft transition-all bg-tr-success-soft"
                                                title="คำนวณคอมมิชชั่น">
                                            <i class="fas fa-calculator"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-20 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-24 h-24 rounded-full flex items-center justify-center mb-6 bg-tr-info-soft">
                                        <i class="fas fa-shopping-cart text-5xl text-tr-info"></i>
                                    </div>
                                    <h4 class="text-2xl font-bold text-tr-ink mb-3">ยังไม่มีออเดอร์ Marketplace</h4>
                                    <p class="text-tr-muted">รอ Sync ออเดอร์จากบัญชี Marketplace</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(($orders ?? collect())->hasPages())
            <div class="p-6 border-t border-tr-border">
                {{ $orders->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>

@push('styles')
<style>
    @keyframes float {
        0%, 100% { transform: translateY(0px) rotate(0deg); }
        50% { transform: translateY(-20px) rotate(5deg); }
    }
    .glass-card {
        background: rgba(255, 255, 255, 0.8);
        backdrop-filter: blur(20px);
    }
    .dark .glass-card {
        background: rgba(31, 41, 55, 0.8);
    }
</style>
@endpush

@push('scripts')
<script>
    function calculateCommission(orderId) {
        if (!confirm('ต้องการคำนวณคอมมิชชั่นสำหรับออเดอร์นี้?')) return;

        fetch(`{{ url('admin/marketplace/orders') }}/${orderId}/calculate-commission`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.success ? 'success' : 'error', data.message);
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('error', 'เกิดข้อผิดพลาด: ' + error.message));
    }

    function showToast(type, message) {
        const toast = document.createElement('div');
        const bgColor = type === 'success' ? '' : '';
        const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';

        toast.className = `fixed top-4 right-4 z-50 px-6 py-4 bg-gradient-to-r ${bgColor} text-white rounded-xl shadow-2xl transform transition-all duration-300 flex items-center gap-3`;
        toast.innerHTML = `<i class="fas ${icon} text-xl"></i><span>${message}</span>`;

        document.body.appendChild(toast);
        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
</script>
@endpush
@endsection
