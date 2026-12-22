{{-- แท็บร่วมของหน้าช่องทางชำระเงินกับหน้าบัญชีธนาคาร (เดิมมีตารางบัญชีซ้ำกันสองที่) --}}
<x-royal.tabs label="ช่องทางรับเงิน" :items="[
    ['label' => 'ช่องทางชำระเงิน', 'icon' => 'fa-credit-card', 'href' => route('admin.payment-gateways.index'), 'active' => request()->routeIs('admin.payment-gateways.*')],
    ['label' => 'บัญชีธนาคาร & SMS Checker', 'icon' => 'fa-building-columns', 'href' => route('admin.payment-bank-accounts.index'), 'active' => request()->routeIs('admin.payment-bank-accounts.*')],
]" />
