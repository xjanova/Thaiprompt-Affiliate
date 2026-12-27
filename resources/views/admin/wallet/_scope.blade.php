{{-- บอกว่ากำลังดูเฉพาะสมาชิก/กระเป๋าใบไหน พร้อมทางกลับและปุ่มเลิกจำกัด · ต้องมี $filters (wallet_id / user_id) --}}
@php
    $scopeWallet = empty($filters['wallet_id']) ? null : \App\Models\Wallet::with(['user' => fn ($q) => $q->withTrashed()])->find((int) $filters['wallet_id']);
    $scopeUser = $scopeWallet?->user ?? (empty($filters['user_id']) ? null : \App\Models\User::withTrashed()->find((int) $filters['user_id']));
@endphp
@if($scopeUser)
    <div class="tr-card p-3 md:px-5 flex flex-wrap items-center gap-2">
        <i class="fas fa-filter text-tr-gold-ink" aria-hidden="true"></i>
        <span class="mr-auto">กำลังดูเฉพาะ <b>{{ $scopeUser->name }}</b>@if($scopeWallet) · {{ $scopeWallet->type_label }}@endif</span>
        @if($scopeWallet)<a href="{{ route('admin.wallet.show', $scopeWallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-wallet" aria-hidden="true"></i> กระเป๋าใบนี้</a>@endif
        <a href="{{ route('admin.wallet.member', $scopeUser->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-user" aria-hidden="true"></i> การเงินของสมาชิก</a>
        <a href="{{ request()->fullUrlWithQuery(['wallet_id' => null, 'user_id' => null, 'page' => null]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-xmark" aria-hidden="true"></i> ดูทุกคน</a>
    </div>
@endif
