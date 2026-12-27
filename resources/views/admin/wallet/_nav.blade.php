{{-- แถบไปมาระหว่างหน้าเรื่องกระเป๋าเงินทั้งหมด · $current = คีย์ของหน้าที่เปิดอยู่ · จำนวน = งานค้าง (ชุดเดียวกับ sidebar) --}}
@php
    $walletQueue = app(\App\Services\AdminWorkQueueService::class)->badgeCounts();
    $walletPages = [
        'members' => ['กระเป๋าสมาชิก', 'fa-users', route('admin.wallet.all')],
        'transactions' => ['ธุรกรรม', 'fa-list', route('admin.wallet.all-transactions')],
        'adjustments' => ['ปรับยอดโดยแอดมิน', 'fa-user-shield', route('admin.wallet.adjustments')],
        'logs' => ['ความปลอดภัย', 'fa-shield-halved', route('admin.wallet.all-logs')],
        'withdrawals' => ['คำขอถอน', 'fa-money-bill-transfer', route('admin.withdrawals.pending'), 'withdrawals'],
    ];
    if (auth()->user()->hasPermission('approve_withdrawals')) {
        $walletPages['slips'] = ['สลิปเติมเงิน', 'fa-receipt', route('admin.wallet-topup-slips.index'), 'topup_slips'];
        $walletPages['accounts'] = ['บัญชีรับเงิน', 'fa-building-columns', route('admin.payout-accounts.index'), 'payout_accounts'];
    }
    $walletPages['debts'] = ['หนี้ค้าง', 'fa-file-invoice-dollar', route('admin.platform-revenue.debts.index', ['status' => 'active'])];
@endphp
<div class="tr-card mb-4 md:mb-5">
    <x-royal.tabs label="หน้าเรื่องกระเป๋าเงิน" :items="collect($walletPages)->map(fn ($page, $key) => [
        'label' => $page[0], 'icon' => $page[1], 'href' => $page[2], 'active' => $key === ($current ?? null),
        'count' => isset($page[3]) ? ($walletQueue[$page[3]] ?? null) : null, 'hot' => true,
    ])->values()->all()" />
</div>
