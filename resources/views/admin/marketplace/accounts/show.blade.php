@extends('layouts.admin-royal')

@section('title', 'รายละเอียดบัญชี - ' . $account->account_name)

@section('content')
<div class="space-y-6">
    <x-royal.page-header :title="$account->account_name" icon="fa-store" :sub="$account->shop_name ?? $account->shop_id ?? 'ไม่ระบุร้านค้า'" :back="route('admin.marketplace.accounts.index')">
        @php
                            $statusColors = [
                                'active' => 'bg-tr-success-fill',
                                'inactive' => 'bg-tr-navy',
                                'pending' => 'bg-tr-warning-fill',
                                'suspended' => 'bg-tr-danger-fill',
                            ];
                            $statusLabels = [
                                'active' => 'ใช้งาน',
                                'inactive' => 'ไม่ใช้งาน',
                                'pending' => 'รอตรวจสอบ',
                                'suspended' => 'ระงับ',
                            ];
                        @endphp
                        <span class="px-3 py-1 {{ $statusColors[$account->status] ?? 'bg-tr-navy' }} text-white rounded-full text-sm font-medium">
                            {{ $statusLabels[$account->status] ?? $account->status }}
                        </span>

                        @if($account->platform)
                            <span class="px-3 py-1 text-white rounded-full text-sm font-medium bg-tr-navy">
                                {{ $account->platform->name }}
                            </span>
                        @endif

                        @if($account->last_error)
                            <span class="px-3 py-1 text-white rounded-full text-sm font-medium bg-tr-danger-fill">
                                <i class="fas fa-exclamation-triangle mr-1"></i>มีข้อผิดพลาด
                            </span>
                        @endif
        <button type="button" onclick="testConnection()" class="tr-btn"> <i class="fas fa-plug"></i> <span>ทดสอบ API</span> </button>
        <button type="button" onclick="syncAll()" class="tr-btn tr-btn-primary"> <i class="fas fa-sync"></i> <span>Sync ทั้งหมด</span> </button>
        <a href="{{ route('admin.marketplace.accounts.edit', $account) }}" class="tr-btn"> <i class="fas fa-edit"></i> <span>แก้ไข</span> </a>
    </x-royal.page-header>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-box text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_products']) }}</p>
            <p class="text-sm text-tr-muted mt-1">สินค้าทั้งหมด</p>
        </div>

        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-check-circle text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-success">{{ number_format($stats['active_products']) }}</p>
            <p class="text-sm text-tr-muted mt-1">สินค้าใช้งาน</p>
        </div>

        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-shopping-cart text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_orders']) }}</p>
            <p class="text-sm text-tr-muted mt-1">ออเดอร์ทั้งหมด</p>
        </div>

        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-clock text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-warning">{{ number_format($stats['pending_orders']) }}</p>
            <p class="text-sm text-tr-muted mt-1">รอดำเนินการ</p>
        </div>

        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-chart-line text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-info">฿{{ number_format($stats['total_sales'], 0) }}</p>
            <p class="text-sm text-tr-muted mt-1">ยอดขายรวม</p>
        </div>

        <div class="p-5 text-center group transition-transform duration-300 tr-card">
            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-coins text-tr-gold-ink text-lg"></i>
            </div>
            <p class="text-3xl font-bold text-tr-success">฿{{ number_format($stats['total_commission'], 0) }}</p>
            <p class="text-sm text-tr-muted mt-1">คอมมิชชั่นรวม</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Account Info Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-info-circle text-tr-info"></i>
                        ข้อมูลบัญชี
                    </h3>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 gap-6">
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Shop ID</p>
                            <p class="font-semibold text-tr-ink font-mono">{{ $account->shop_id ?? '-' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">ชื่อร้านค้า</p>
                            <p class="font-semibold text-tr-ink">{{ $account->shop_name ?? '-' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">เจ้าของบัญชี</p>
                            <p class="font-semibold text-tr-ink">{{ $account->user->name ?? 'Admin' }}</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">อัตราคอมมิชชั่น</p>
                            <p class="font-semibold text-tr-info">{{ number_format($account->commission_rate ?? 0, 2) }}%</p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Sync สินค้าอัตโนมัติ</p>
                            <p class="font-semibold {{ $account->auto_sync_products ? 'text-tr-success' : 'text-tr-muted' }}">
                                <i class="fas {{ $account->auto_sync_products ? 'fa-check-circle' : 'fa-times-circle' }} mr-1"></i>
                                {{ $account->auto_sync_products ? 'เปิดใช้งาน' : 'ปิด' }}
                            </p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Sync ออเดอร์อัตโนมัติ</p>
                            <p class="font-semibold {{ $account->auto_sync_orders ? 'text-tr-success' : 'text-tr-muted' }}">
                                <i class="fas {{ $account->auto_sync_orders ? 'fa-check-circle' : 'fa-times-circle' }} mr-1"></i>
                                {{ $account->auto_sync_orders ? 'เปิดใช้งาน' : 'ปิด' }}
                            </p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Sync ล่าสุด</p>
                            <p class="font-semibold text-tr-ink">
                                {{ $account->last_sync_at ? $account->last_sync_at->format('d/m/Y H:i') : '-' }}
                            </p>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <p class="text-sm text-tr-muted mb-1">Token หมดอายุ</p>
                            <p class="font-semibold {{ $account->isTokenExpired() ? 'text-tr-danger' : 'text-tr-ink' }}">
                                {{ $account->token_expires_at ? $account->token_expires_at->format('d/m/Y H:i') : '-' }}
                                @if($account->isTokenExpired())
                                    <span class="text-tr-danger text-sm ml-1">(หมดอายุ!)</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    @if($account->last_error)
                        <div class="mt-6 p-4 rounded-xl border border-tr-danger bg-tr-danger-soft">
                            <div class="flex items-start gap-3">
                                <i class="fas fa-exclamation-triangle text-tr-danger mt-0.5"></i>
                                <div>
                                    <p class="text-sm font-medium text-tr-danger">ข้อผิดพลาดล่าสุด</p>
                                    <p class="text-sm text-tr-danger mt-1">{{ $account->last_error }}</p>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Sync Logs Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-history text-tr-gold-ink"></i>
                        ประวัติ Sync (10 รายการล่าสุด)
                    </h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-tr-muted uppercase">ประเภท</th>
                                <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">สถานะ</th>
                                <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">รายการ</th>
                                <th class="px-6 py-3 text-center text-xs font-semibold text-tr-muted uppercase">ระยะเวลา</th>
                                <th class="px-6 py-3 text-right text-xs font-semibold text-tr-muted uppercase">เวลา</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line">
                            @forelse($account->syncLogs as $log)
                                <tr class="hover:bg-tr-sunken transition">
                                    <td class="px-6 py-4 text-sm">
                                        <span class="flex items-center gap-2">
                                            <i class="fas {{ $log->sync_type == 'products' ? 'fa-box text-tr-info' : 'fa-shopping-cart text-tr-gold-ink' }}"></i>
                                            <span class="text-tr-ink">{{ $log->sync_type == 'products' ? 'สินค้า' : 'ออเดอร์' }}</span>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        @if($log->sync_status == 'completed')
                                            <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">สำเร็จ</span>
                                        @elseif($log->sync_status == 'failed')
                                            <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">ล้มเหลว</span>
                                        @elseif($log->sync_status == 'partial')
                                            <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">บางส่วน</span>
                                        @else
                                            <span class="px-3 py-1 text-white rounded-full text-xs font-medium bg-tr-navy">กำลังทำงาน</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-center text-sm text-tr-muted">
                                        <span class="text-tr-success">+{{ $log->items_created ?? 0 }}</span>
                                        /
                                        <span class="text-tr-info">{{ $log->items_updated ?? 0 }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-center text-sm text-tr-muted">
                                        {{ $log->duration_seconds ?? 0 }}s
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm text-tr-muted">
                                        {{ $log->started_at?->diffForHumans() ?? '-' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="w-16 h-16 rounded-full flex items-center justify-center mb-4 bg-tr-sunken">
                                                <i class="fas fa-history text-tr-muted text-2xl"></i>
                                            </div>
                                            <p class="text-tr-muted">ยังไม่มีประวัติ Sync</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Sync Actions Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-sync text-tr-info"></i>
                        Sync ข้อมูล
                    </h3>
                </div>
                <div class="p-6 space-y-3">
                    <button type="button" onclick="syncProducts()"
                            class="w-full px-4 py-3 rounded-xl transition-all flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-box"></i>
                        <span>Sync สินค้า</span>
                    </button>

                    <button type="button" onclick="syncOrders()"
                            class="w-full px-4 py-3 text-white rounded-xl transition-all flex items-center justify-center gap-2 bg-tr-warning-fill">
                        <i class="fas fa-shopping-cart"></i>
                        <span>Sync ออเดอร์</span>
                    </button>

                    <button type="button" onclick="syncAll()"
                            class="w-full px-4 py-3 rounded-xl transition-all flex items-center justify-center gap-2 font-medium bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-sync"></i>
                        <span>Sync ทั้งหมด</span>
                    </button>
                </div>
            </div>

            {{-- Quick Links Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-success-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-link text-tr-success"></i>
                        ลิงก์ด่วน
                    </h3>
                </div>
                <div class="p-6 space-y-3">
                    <a href="{{ route('admin.marketplace.products.index', ['account' => $account->id]) }}"
                       class="flex items-center justify-between p-4 rounded-xl hover:bg-tr-sunken transition group bg-tr-sunken">
                        <span class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center transition-transform bg-tr-info-soft">
                                <i class="fas fa-box text-tr-info"></i>
                            </div>
                            <span class="text-tr-ink">สินค้าทั้งหมด</span>
                        </span>
                        <span class="px-3 py-1 text-tr-info rounded-full text-sm font-medium bg-tr-info-soft">
                            {{ $stats['total_products'] }}
                        </span>
                    </a>

                    <a href="{{ route('admin.marketplace.orders.index', ['account' => $account->id]) }}"
                       class="flex items-center justify-between p-4 rounded-xl hover:bg-tr-sunken transition group bg-tr-sunken">
                        <span class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-lg flex items-center justify-center transition-transform bg-tr-raised">
                                <i class="fas fa-shopping-cart text-tr-gold-ink"></i>
                            </div>
                            <span class="text-tr-ink">ออเดอร์ทั้งหมด</span>
                        </span>
                        <span class="px-3 py-1 text-tr-gold-ink rounded-full text-sm font-medium bg-tr-raised">
                            {{ $stats['total_orders'] }}
                        </span>
                    </a>
                </div>
            </div>

            {{-- Danger Zone Card --}}
            <div class="overflow-hidden border-2 border-tr-danger tr-card">
                <div class="px-6 py-4 border-b border-tr-danger bg-tr-danger-soft">
                    <h3 class="text-lg font-semibold text-tr-danger flex items-center gap-2">
                        <i class="fas fa-exclamation-triangle"></i>
                        Danger Zone
                    </h3>
                </div>
                <div class="p-6">
                    <p class="text-sm text-tr-muted mb-4">
                        การลบบัญชีจะลบข้อมูลสินค้าและออเดอร์ทั้งหมดที่เกี่ยวข้อง
                    </p>
                    <form action="{{ route('admin.marketplace.accounts.destroy', $account) }}" method="POST"
                          data-confirm="คุณแน่ใจหรือไม่?&#10;&#10;การลบบัญชีนี้จะลบข้อมูลสินค้าและออเดอร์ทั้งหมดอย่างถาวร!" data-confirm-tone="danger">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="w-full px-4 py-3 text-white rounded-xl transition-all bg-tr-danger-fill">
                            <i class="fas fa-trash mr-2"></i>ลบบัญชี
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Toast Notification --}}
<div id="toast" class="fixed bottom-6 right-6 z-50 hidden">
    <div class="flex items-center gap-3 px-6 py-4 rounded-xl" id="toast-content">
        <i id="toast-icon" class="fas"></i>
        <span id="toast-message"></span>
    </div>
</div>

@push('scripts')
<script>
    const accountId = {{ $account->id }};

    function showToast(message, type = 'success') {
        const toast = document.getElementById('toast');
        const content = document.getElementById('toast-content');
        const icon = document.getElementById('toast-icon');
        const msg = document.getElementById('toast-message');

        content.className = 'flex items-center gap-3 px-6 py-4 rounded-xl shadow-lg ';
        icon.className = 'fas ';

        if (type === 'success') {
            content.className += 'text-white bg-tr-success-fill';
            icon.className += 'fa-check-circle';
        } else if (type === 'error') {
            content.className += 'text-white bg-tr-danger-fill';
            icon.className += 'fa-exclamation-circle';
        } else {
            content.className += 'text-white bg-tr-info-fill';
            icon.className += 'fa-info-circle';
        }

        msg.textContent = message;
        toast.classList.remove('hidden');
        setTimeout(() => toast.classList.add('hidden'), 4000);
    }

    function testConnection() {
        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>กำลังทดสอบ...</span>';

        fetch(`{{ route('admin.marketplace.accounts.test-connection', $account) }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('เกิดข้อผิดพลาด: ' + error.message, 'error'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }

    function syncProducts() {
        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>กำลัง Sync...</span>';

        fetch(`{{ route('admin.marketplace.accounts.sync-products', $account) }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('เกิดข้อผิดพลาด: ' + error.message, 'error'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }

    function syncOrders() {
        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>กำลัง Sync...</span>';

        fetch(`{{ route('admin.marketplace.accounts.sync-orders', $account) }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('เกิดข้อผิดพลาด: ' + error.message, 'error'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }

    function syncAll() {
        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> <span>กำลัง Sync...</span>';

        fetch(`{{ route('admin.marketplace.accounts.sync-all', $account) }}`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            showToast(data.message, data.success ? 'success' : 'error');
            if (data.success) setTimeout(() => location.reload(), 1500);
        })
        .catch(error => showToast('เกิดข้อผิดพลาด: ' + error.message, 'error'))
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }
</script>
@endpush
@endsection
