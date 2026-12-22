@extends('layouts.admin-royal')

@section('title', 'จัดการบัญชี Marketplace API')

@section('content')
<div class="space-y-6">
    <x-royal.page-header title="Marketplace Affiliate" icon="fa-store" sub="จัดการบัญชี API สำหรับ Lazada, Shopee, TikTok Shop">
        <a href="{{ route('admin.marketplace.accounts.create') }}" class="tr-btn tr-btn-primary"> <i class="fas fa-plus transition-transform duration-300"></i> เพิ่มบัญชีใหม่ </a>
    </x-royal.page-header>

    {{-- Statistics Cards --}}
    <div>

        <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 md:gap-4">
            {{-- Total Accounts --}}
            <x-royal.kpi label="บัญชีทั้งหมด" :value="number_format($stats['total_accounts'] ?? 0)" icon="fa-key" tone="danger" />

            {{-- Active Accounts --}}
            <x-royal.kpi label="บัญชี Active" :value="number_format($stats['active_accounts'] ?? 0)" icon="fa-check-circle" tone="success" />

            {{-- Total Products --}}
            <x-royal.kpi label="สินค้าทั้งหมด" :value="number_format($stats['total_products'] ?? 0)" icon="fa-boxes" tone="danger" />

            {{-- Total Orders --}}
            <x-royal.kpi label="ออเดอร์ทั้งหมด" :value="number_format($stats['total_orders'] ?? 0)" icon="fa-shopping-cart" tone="danger" />

            {{-- Total Commission --}}
            <x-royal.kpi label="คอมมิชชั่นรวม" :value="'฿'.number_format($stats['total_commission'] ?? 0, 2)" icon="fa-coins" />
        </div>
    </div>

    {{-- Filters Section --}}
    <div class="p-6 tr-card">
        <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
            <i class="fas fa-filter text-tr-warning"></i>
            ตัวกรองข้อมูล
        </h3>

        <form method="GET" action="{{ route('admin.marketplace.accounts.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            {{-- Search --}}
            <div class="md:col-span-2">
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    <i class="fas fa-search mr-1 text-tr-info"></i>
                    ค้นหา
                </label>
                <div class="relative">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="ค้นหาชื่อบัญชี, ร้านค้า, Shop ID..."
                           class="w-full pl-12 pr-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all placeholder:text-tr-muted bg-tr-surface">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <i class="fas fa-search text-tr-muted"></i>
                    </div>
                </div>
            </div>

            {{-- Platform Filter --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    <i class="fas fa-store mr-1 text-tr-warning"></i>
                    แพลตฟอร์ม
                </label>
                <select name="platform" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทั้งหมด</option>
                    @foreach($platforms ?? [] as $platform)
                        <option value="{{ $platform->id }}" {{ request('platform') == $platform->id ? 'selected' : '' }}>
                            {{ $platform->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            {{-- Status Filter --}}
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">
                    <i class="fas fa-toggle-on mr-1 text-tr-success"></i>
                    สถานะ
                </label>
                <select name="status" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>เปิดใช้งาน</option>
                    <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>ปิดใช้งาน</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>รอตรวจสอบ</option>
                    <option value="suspended" {{ request('status') == 'suspended' ? 'selected' : '' }}>ระงับ</option>
                </select>
            </div>

            {{-- Filter Buttons --}}
            <div class="md:col-span-4 flex justify-end gap-3">
                <a href="{{ route('admin.marketplace.accounts.index') }}" class="px-6 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl transition-all flex items-center gap-2 bg-tr-sunken">
                    <i class="fas fa-redo"></i>
                    รีเซ็ต
                </a>
                <button type="submit" class="px-8 py-3 text-white rounded-xl font-semibold transition-all duration-300 transform flex items-center gap-2 bg-tr-warning-fill">
                    <i class="fas fa-search"></i>
                    ค้นหา
                </button>
            </div>
        </form>
    </div>

    {{-- Accounts Table --}}
    <div class="overflow-hidden tr-card">
        <div class="p-6 border-b border-tr-border bg-tr-raised">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-bold text-tr-ink flex items-center gap-2">
                    <i class="fas fa-list text-tr-warning"></i>
                    รายการบัญชี Marketplace
                </h3>
                <span class="px-4 py-2 text-tr-warning rounded-xl text-sm font-semibold bg-tr-warning-soft">
                    {{ number_format($accounts->total()) }} บัญชี
                </span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-raised">
                    <tr>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-store mr-1 text-tr-warning"></i> บัญชี
                        </th>
                        <th class="px-6 py-4 text-left text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-tag mr-1 text-tr-info"></i> Platform
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-toggle-on mr-1 text-tr-success"></i> สถานะ
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-boxes mr-1 text-tr-gold-ink"></i> สินค้า
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-shopping-cart mr-1 text-tr-gold-ink"></i> ออเดอร์
                        </th>
                        <th class="px-6 py-4 text-right text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-coins mr-1 text-tr-warning"></i> คอมมิชชั่น
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-clock mr-1 text-tr-muted"></i> Sync ล่าสุด
                        </th>
                        <th class="px-6 py-4 text-center text-xs font-bold text-tr-muted uppercase tracking-wider">
                            <i class="fas fa-cogs mr-1 text-tr-info"></i> จัดการ
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($accounts as $account)
                        <tr class="hover:to-transparent transition-all duration-200">
                            {{-- Account Info --}}
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-4">
                                    @php
                                        $platformColors = [
                                            'lazada' => '',
                                            'shopee' => '',
                                            'tiktok' => '',
                                        ];
                                        $platformSlug = $account->platform->slug ?? ($account->platform ?? 'default');
                                        $gradient = $platformColors[$platformSlug] ?? '';
                                    @endphp
                                    <div class="w-12 h-12 rounded-xl {{ $gradient }} flex items-center justify-center text-tr-ink font-bold transform transition-transform">
                                        {{ mb_strtoupper(mb_substr($account->account_name, 0, 2)) }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-tr-ink">{{ $account->account_name }}</p>
                                        <p class="text-sm text-tr-muted">
                                            <i class="fas fa-id-badge mr-1"></i>
                                            {{ $account->shop_name ?? $account->shop_id ?? 'N/A' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            {{-- Platform --}}
                            <td class="px-6 py-4">
                                @php
                                    $platformConfig = [
                                        'lazada' => ['bg' => 'bg-tr-info-soft', 'text' => 'text-tr-info', 'icon' => 'fas fa-shopping-bag', 'name' => 'Lazada'],
                                        'shopee' => ['bg' => 'bg-tr-warning-soft', 'text' => 'text-tr-warning', 'icon' => 'fas fa-store', 'name' => 'Shopee'],
                                        'tiktok' => ['bg' => 'bg-tr-sunken', 'text' => 'text-tr-ink', 'icon' => 'fab fa-tiktok', 'name' => 'TikTok Shop'],
                                    ];
                                    $pSlug = $account->platform->slug ?? ($account->platform ?? 'default');
                                    $pConfig = $platformConfig[$pSlug] ?? ['bg' => 'bg-tr-sunken', 'text' => 'text-tr-ink', 'icon' => 'fas fa-store', 'name' => $account->platform->name ?? 'Unknown'];
                                @endphp
                                <span class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-sm font-semibold {{ $pConfig['bg'] }} {{ $pConfig['text'] }}">
                                    <i class="{{ $pConfig['icon'] }}"></i>
                                    {{ $pConfig['name'] }}
                                </span>
                            </td>

                            {{-- Status --}}
                            <td class="px-6 py-4 text-center">
                                @php($st = ['active' => ['success', 'fa-circle-check', 'ใช้งาน'], 'pending' => ['warning', 'fa-clock', 'รอตรวจสอบ'], 'suspended' => ['danger', 'fa-ban', 'ระงับ']][$account->status] ?? ['neutral', 'fa-circle-pause', 'ไม่ใช้งาน'])
                                <x-royal.status :tone="$st[0]" :icon="$st[1]" :label="$st[2]" />
                            </td>

                            {{-- Products Count --}}
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-sm font-bold text-tr-gold-ink bg-tr-raised">
                                    <i class="fas fa-boxes"></i>
                                    {{ number_format($account->total_products_synced ?? 0) }}
                                </span>
                            </td>

                            {{-- Orders Count --}}
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-sm font-bold text-tr-gold-ink bg-tr-raised">
                                    <i class="fas fa-shopping-cart"></i>
                                    {{ number_format($account->total_orders_synced ?? 0) }}
                                </span>
                            </td>

                            {{-- Commission --}}
                            <td class="px-6 py-4 text-right">
                                <span class="text-lg font-bold text-tr-success">
                                    ฿{{ number_format($account->total_commission ?? 0, 2) }}
                                </span>
                            </td>

                            {{-- Last Sync --}}
                            <td class="px-6 py-4 text-center">
                                @if($account->last_sync_at)
                                    <div class="text-sm text-tr-ink font-medium">
                                        {{ $account->last_sync_at->diffForHumans() }}
                                    </div>
                                    <div class="text-xs text-tr-muted">
                                        {{ $account->last_sync_at->format('d/m/Y H:i') }}
                                    </div>
                                @else
                                    <span class="text-tr-muted text-sm italic">ยังไม่เคย Sync</span>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    {{-- View --}}
                                    <a href="{{ route('admin.marketplace.accounts.show', $account) }}"
                                       class="w-10 h-10 rounded-xl text-tr-info flex items-center justify-center hover:bg-tr-info-soft transition-all shadow-sm bg-tr-info-soft"
                                       title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </a>

                                    {{-- Edit --}}
                                    <a href="{{ route('admin.marketplace.accounts.edit', $account) }}"
                                       class="w-10 h-10 rounded-xl text-tr-warning flex items-center justify-center hover:bg-tr-warning-soft transition-all shadow-sm bg-tr-warning-soft"
                                       title="แก้ไข">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    {{-- Sync --}}
                                    <button type="button"
                                            onclick="syncAll({{ $account->id }})"
                                            class="w-10 h-10 rounded-xl text-tr-success flex items-center justify-center hover:bg-tr-success-soft transition-all shadow-sm bg-tr-success-soft"
                                            title="Sync ข้อมูล">
                                        <i class="fas fa-sync-alt"></i>
                                    </button>

                                    {{-- Delete --}}
                                    <form method="POST" action="{{ route('admin.marketplace.accounts.destroy', $account) }}" class="inline"
                                          data-confirm="ลบบัญชี {{ $account->account_name }}? สินค้า ออเดอร์ และประวัติ Sync ของบัญชีนี้จะถูกลบด้วย ย้อนกลับไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบบัญชี">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-outline-danger" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-20 text-center">
                                <div class="flex flex-col items-center justify-center">
                                    <div class="w-32 h-32 rounded-full flex items-center justify-center mb-6 bg-tr-warning-soft">
                                        <i class="fas fa-store text-5xl text-tr-warning"></i>
                                    </div>
                                    <h4 class="text-2xl font-bold text-tr-ink mb-3">ไม่พบบัญชี Marketplace</h4>
                                    <p class="text-tr-muted mb-6 max-w-md">เริ่มต้นเชื่อมต่อบัญชี Lazada, Shopee หรือ TikTok Shop เพื่อรับค่า Affiliate Commission</p>
                                    <a href="{{ route('admin.marketplace.accounts.create') }}"
                                       class="px-8 py-4 text-white rounded-xl font-semibold transform transition-all duration-300 flex items-center gap-2 bg-tr-warning-fill">
                                        <i class="fas fa-plus"></i>
                                        เพิ่มบัญชีแรกของคุณ
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($accounts->hasPages())
            <div class="p-6 border-t border-tr-border bg-tr-raised">
                {{ $accounts->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    // Sync All Products & Orders
    function syncAll(accountId) {
        const btn = event.target.closest('button');
        const originalHtml = btn.innerHTML;

        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';

        fetch(`{{ url('admin/marketplace/accounts') }}/${accountId}/sync-all`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Content-Type': 'application/json',
            }
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Show success toast
                showToast('success', data.message || 'Sync สำเร็จ!');
                setTimeout(() => location.reload(), 1500);
            } else {
                showToast('error', 'เกิดข้อผิดพลาด: ' + (data.message || 'Unknown error'));
            }
        })
        .catch(error => {
            showToast('error', 'เกิดข้อผิดพลาด: ' + error.message);
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        });
    }

    // แจ้งผลผ่าน toast กลางของ layout
    function showToast(type, message) {
        window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    }
</script>
@endpush
@endsection
