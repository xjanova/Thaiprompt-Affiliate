@extends('layouts.admin-royal')

@section('title', 'จัดการบัญชี Marketplace API')

@section('content')
@php
    $accountStates = [
        'active' => ['เปิดใช้งาน', 'fa-circle-check', 'success'],
        'inactive' => ['ปิดใช้งาน', 'fa-circle-pause', 'neutral'],
        'pending' => ['รอตรวจสอบ', 'fa-clock', 'warning'],
        'suspended' => ['ระงับ', 'fa-ban', 'danger'],
    ];
    $platformIcons = ['lazada' => 'fas fa-bag-shopping', 'shopee' => 'fas fa-store', 'tiktok' => 'fab fa-tiktok'];
    $tabQuery = array_filter(request()->except(['status', 'page']), 'is_scalar');
    $current = request('status');
    $tabs = [['label' => 'ทั้งหมด', 'href' => route('admin.marketplace.accounts.index', $tabQuery), 'active' => ! $current, 'count' => $stats['total_accounts'] ?? 0]];
    foreach ($accountStates as $key => [$label, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => route('admin.marketplace.accounts.index', $tabQuery + ['status' => $key]), 'active' => $current === $key, 'count' => $statusCounts[$key] ?? 0];
    }
@endphp

<x-royal.page-header title="Marketplace Affiliate" icon="fa-store" sub="จัดการบัญชี API สำหรับ Lazada, Shopee, TikTok Shop">
    <a href="{{ route('admin.marketplace.accounts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชีใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'บัญชีใช้งาน', 'value' => number_format($stats['active_accounts'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success', 'note' => 'จาก '.number_format($stats['total_accounts'] ?? 0).' บัญชี'],
        ['label' => 'สินค้าทั้งหมด', 'value' => number_format($stats['total_products'] ?? 0), 'icon' => 'fa-boxes-stacked'],
        ['label' => 'ออเดอร์ทั้งหมด', 'value' => number_format($stats['total_orders'] ?? 0), 'icon' => 'fa-cart-shopping'],
        ['label' => 'คอมมิชชั่นรวม', 'value' => '฿'.number_format($stats['total_commission'] ?? 0, 2), 'icon' => 'fa-coins'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="สถานะบัญชี" :items="$tabs" />
        <x-royal.toolbar :action="route('admin.marketplace.accounts.index')" search="search" placeholder="ค้นหาชื่อบัญชี ร้านค้า Shop ID" :keep="['status']">
            <select name="platform" class="tr-select" aria-label="แพลตฟอร์ม">
                <option value="">ทุกแพลตฟอร์ม</option>
                @foreach($platforms ?? [] as $platform)
                    <option value="{{ $platform->id }}" @selected(request('platform') == $platform->id)>{{ $platform->name }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>บัญชี</th><th>Platform</th><th>สถานะ</th><th class="num">สินค้า</th><th class="num">ออเดอร์</th><th class="num">คอมมิชชั่น</th><th>Sync ล่าสุด</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($accounts as $account)
                        @php
                            $slug = $account->platform->slug ?? '';
                            $st = $accountStates[$account->status] ?? ['ไม่ใช้งาน', 'fa-circle-pause', 'neutral'];
                        @endphp
                        <tr>
                            <td data-label="บัญชี"><a href="{{ route('admin.marketplace.accounts.show', $account) }}" class="tr-rowlink">{{ $account->account_name }}</a><span class="sub">{{ $account->shop_name ?? $account->shop_id ?? 'N/A' }}</span></td>
                            <td data-label="Platform"><i class="{{ $platformIcons[$slug] ?? 'fas fa-store' }} text-tr-gold-ink mr-1" aria-hidden="true"></i>{{ $account->platform->name ?? 'ไม่ทราบ' }}</td>
                            <td data-label="สถานะ"><x-royal.status :tone="$st[2]" :icon="$st[1]" :label="$st[0]" /></td>
                            <td data-label="สินค้า" class="num">{{ number_format($account->total_products_synced ?? 0) }}</td>
                            <td data-label="ออเดอร์" class="num">{{ number_format($account->total_orders_synced ?? 0) }}</td>
                            <td data-label="คอมมิชชั่น" class="num">฿{{ number_format($account->total_commission ?? 0, 2) }}</td>
                            <td data-label="Sync ล่าสุด">
                                @if($account->last_sync_at)
                                    {{ $account->last_sync_at->format('d/m/Y') }}<span class="sub">{{ $account->last_sync_at->format('H:i') }} น.</span>
                                @else
                                    <span class="text-tr-muted">ยังไม่เคย Sync</span>
                                @endif
                            </td>
                            <td class="act">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                <a href="{{ route('admin.marketplace.accounts.edit', $account) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                @component('admin.users._row-menu')
                                <button type="button" onclick="syncAll({{ $account->id }}, this)" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-rotate" aria-hidden="true"></i> Sync ข้อมูล</button>
                                <form method="POST" action="{{ route('admin.marketplace.accounts.destroy', $account) }}" class="inline"
                                data-confirm="ลบบัญชี {{ $account->account_name }}? สินค้า ออเดอร์ และประวัติ Sync ของบัญชีนี้จะถูกลบด้วย ย้อนกลับไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบบัญชี">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                                @endcomponent
                                </div>
                                </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full">
                            <x-royal.empty icon="fa-store" title="ไม่พบบัญชี Marketplace" text="เชื่อมต่อบัญชี Lazada, Shopee หรือ TikTok Shop เพื่อรับค่า Affiliate Commission">
                                <a href="{{ route('admin.marketplace.accounts.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบัญชี</a>
                            </x-royal.empty>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $accounts->links('components.royal.pagination') }}
</div>
@endsection

@push('scripts')
<script>
    // Sync All Products & Orders
    function syncAll(accountId, btn) {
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
