{{-- การ์ดกระเป๋าทุกใบของสมาชิก กดเพื่อสลับใบ · $wallets = AdminWalletDirectory::walletsOf() · $activeId = ใบที่เปิดอยู่ (ไม่ใส่ = ไม่มี) --}}
@php($cardIcons = ['personal' => 'fa-wallet', 'market' => 'fa-basket-shopping', 'shop' => 'fa-store', 'rider' => 'fa-motorcycle'])
<div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3">
    @foreach($wallets as $card)
        @php($isOpen = $card->id === ($activeId ?? null))
        <a href="{{ route('admin.wallet.show', $card->id) }}" @if($isOpen) aria-current="page" @endif
           class="tr-card block p-4 no-underline text-tr-ink hover:bg-tr-raised {{ $isOpen ? 'ring-2 ring-tr-gold-line' : '' }}">
            <span class="flex items-center gap-2 text-sm text-tr-muted"><i class="fas {{ $cardIcons[$card->type] ?? 'fa-wallet' }} text-tr-gold-ink" aria-hidden="true"></i> {{ $card->type_label }}</span>
            <b class="block mt-1 text-xl tr-num {{ $card->balance < 0 ? 'text-tr-danger' : '' }}">฿{{ number_format((float) $card->balance, 2) }}</b>
            <span class="flex flex-wrap items-center gap-2 mt-2">
                @include('admin.wallet._wallet-status', ['wallet' => $card])
                @if($card->pending_withdrawal > 0)<span class="tr-hint">รอถอน ฿{{ number_format((float) $card->pending_withdrawal, 2) }}</span>@endif
            </span>
        </a>
    @endforeach
</div>
