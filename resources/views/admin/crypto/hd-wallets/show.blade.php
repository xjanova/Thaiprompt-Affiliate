@extends('layouts.admin-royal')

@section('title', 'รายละเอียด Wallet: ' . $wallet->name)

@section('content')
@php
    $coin = fn ($v) => str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
    // ค่าสถิติจาก service (กระเป๋าหลัก/ย่อยให้คนละชุดคีย์)
    $statMeta = [
        'total_child_wallets' => ['กระเป๋าย่อย', 'fa-sitemap'], 'total_balance_thb' => ['ยอดคงเหลือ (บาท)', 'fa-coins'],
        'total_transactions' => ['รายการทั้งหมด', 'fa-right-left'], 'total_addresses' => ['ที่อยู่ทั้งหมด', 'fa-link'],
        'addresses_count' => ['ที่อยู่ทั้งหมด', 'fa-link'], 'active_addresses' => ['ที่อยู่ที่ใช้งาน', 'fa-circle-check'],
        'deposit_count' => ['จำนวนครั้งที่ฝาก', 'fa-circle-down'], 'withdrawal_count' => ['จำนวนครั้งที่ถอน', 'fa-circle-up'],
        'exchange_count' => ['จำนวนครั้งที่แลก', 'fa-arrow-right-arrow-left'],
    ];
@endphp
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$wallet->name ?: 'กระเป๋า #'.$wallet->id" :icon="$wallet->is_master_wallet ? 'fa-crown' : 'fa-wallet'"
                         :sub="$wallet->is_master_wallet ? 'กระเป๋าหลักที่ใช้สำหรับสร้างกระเป๋าย่อย' : 'กระเป๋าย่อยที่สร้างจากกระเป๋าหลัก'"
                         :back="route('admin.crypto.hd-wallets.index')" class="!mb-0">
        <x-royal.status :value="$wallet->status" />
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        @foreach($statistics as $key => $value)
            @if(isset($statMeta[$key]))
                <x-royal.kpi :label="$statMeta[$key][0]" :icon="$statMeta[$key][1]"
                             :value="$key === 'total_balance_thb' ? '฿'.number_format($value, 2) : number_format((float) $value)" />
            @endif
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
            @if($wallet->cryptoAddresses->isNotEmpty())
                <x-royal.card title="ที่อยู่กระเป๋า" icon="fa-link" :hint="$wallet->cryptoAddresses->count().' ที่อยู่'">
                    <div class="divide-y divide-tr-line">
                        @foreach($wallet->cryptoAddresses as $address)
                            <div class="flex flex-wrap items-center gap-3 py-3">
                                <div class="flex-1 min-w-[220px]">
                                    <b class="block">{{ $address->currency->name ?? '-' }} <span class="tr-hint">{{ $address->currency->symbol ?? '' }}</span></b>
                                    <span class="tr-code">{{ $address->address }}</span>
                                </div>
                                <button type="button" class="tr-btn tr-btn-sm" x-data
                                        @click="navigator.clipboard.writeText(@js($address->address)).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอก Address สำเร็จ' }))">
                                    <i class="fas fa-copy" aria-hidden="true"></i> คัดลอก
                                </button>
                            </div>
                        @endforeach
                    </div>
                </x-royal.card>
            @endif

            @if($wallet->is_master_wallet && $wallet->derivedWallets->isNotEmpty())
                <x-royal.card title="กระเป๋าย่อย" icon="fa-sitemap" :hint="$wallet->derivedWallets->count().' กระเป๋า'">
                    <x-slot:actions><a href="{{ route('admin.crypto.hd-wallets.master.children', $wallet->id) }}" class="tr-btn tr-btn-sm">ดูแบบตาราง <i class="fas fa-arrow-right" aria-hidden="true"></i></a></x-slot:actions>
                    <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-3">
                        @foreach($wallet->derivedWallets as $childWallet)
                            <a href="{{ route('admin.crypto.hd-wallets.show', $childWallet->id) }}" class="tr-option !block no-underline text-tr-ink">
                                <b class="block truncate">{{ $childWallet->name }}</b>
                                <span class="flex items-center justify-between gap-2 mt-2"><span class="tr-hint">ลำดับ {{ $childWallet->derivation_index }}</span><x-royal.status :value="$childWallet->status" /></span>
                            </a>
                        @endforeach
                    </div>
                </x-royal.card>
            @endif

            <x-royal.card title="ประวัติธุรกรรมล่าสุด" icon="fa-clock-rotate-left" flush>
                @if($wallet->cryptoTransactions->isEmpty())
                    <x-royal.empty title="ยังไม่มีธุรกรรม" />
                @else
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead><tr><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th><th>วันที่</th></tr></thead>
                            <tbody>
                                @foreach($wallet->cryptoTransactions->sortByDesc('created_at')->take(10) as $transaction)
                                    <tr>
                                        <td data-label="ประเภท"><span><i class="fas {{ $transaction->is_incoming ? 'fa-circle-down text-tr-success' : 'fa-circle-up text-tr-warning' }}" aria-hidden="true"></i> {{ $transaction->typeLabel() }}</span></td>
                                        <td data-label="จำนวน" class="num"><b>{{ $coin($transaction->amount) }} {{ $transaction->currency->code ?? '' }}</b></td>
                                        <td data-label="สถานะ">
                                            @php($st = ['confirmed' => ['success', 'ยืนยันแล้ว'], 'broadcasted' => ['info', 'ส่งเข้าเครือข่ายแล้ว'], 'confirming' => ['info', 'รอการยืนยัน']][$transaction->status] ?? null)
                                            <x-royal.status :value="$transaction->status" :tone="$st[0] ?? null" :label="$st[1] ?? null" />
                                        </td>
                                        <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-royal.card>
        </div>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="ข้อมูลกระเป๋า" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div><dt>เจ้าของ</dt><dd>{{ $wallet->user->name ?? 'ไม่ระบุ' }}</dd></div>
                    <div><dt>อีเมล</dt><dd>{{ $wallet->user->email ?? '-' }}</dd></div>
                    <div><dt>ลำดับ (Index)</dt><dd class="tr-num">{{ $wallet->derivation_index ?? '-' }}</dd></div>
                    @if($wallet->derivation_path)<div><dt>Path</dt><dd class="tr-code">{{ $wallet->derivation_path }}</dd></div>@endif
                    @if($wallet->is_master_wallet)
                        <div><dt>สร้างกระเป๋าย่อยแล้ว</dt><dd class="tr-num">{{ number_format($wallet->total_derived_wallets) }}</dd></div>
                    @elseif($wallet->masterWallet)
                        <div><dt>กระเป๋าหลัก</dt><dd><a class="tr-link" href="{{ route('admin.crypto.hd-wallets.show', $wallet->masterWallet->id) }}">{{ $wallet->masterWallet->name ?: '#'.$wallet->masterWallet->id }}</a></dd></div>
                    @endif
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $wallet->created_at->format('d/m/Y H:i') }}</dd></div>
                </dl>
            </x-royal.card>

            <x-royal.card title="การจัดการ" icon="fa-screwdriver-wrench">
                <div class="space-y-3">
                    @if($wallet->status === 'active')
                        <form action="{{ route('admin.crypto.hd-wallets.lock', $wallet) }}" method="POST"
                              data-confirm="คุณต้องการล็อกกระเป๋านี้ 30 นาทีหรือไม่?" data-confirm-ok="ล็อก" data-confirm-tone="danger">
                            @csrf
                            <input type="hidden" name="minutes" value="30">
                            <input type="hidden" name="reason" value="Locked by admin">
                            <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-lock" aria-hidden="true"></i> ล็อกกระเป๋า</button>
                        </form>
                    @else
                        <form action="{{ route('admin.crypto.hd-wallets.unlock', $wallet) }}" method="POST" data-confirm="คุณต้องการปลดล็อกกระเป๋านี้หรือไม่?" data-confirm-ok="ปลดล็อก">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-unlock" aria-hidden="true"></i> ปลดล็อก</button>
                        </form>
                    @endif

                    @if($wallet->status !== 'suspended')
                        <form action="{{ route('admin.crypto.hd-wallets.suspend', $wallet) }}" method="POST" class="space-y-2"
                              data-confirm="คุณต้องการระงับกระเป๋านี้หรือไม่?" data-confirm-ok="ระงับ" data-confirm-tone="danger">
                            @csrf
                            <label class="tr-label" for="reason">เหตุผลในการระงับ <span class="req">*</span></label>
                            <input id="reason" type="text" name="reason" required maxlength="255" class="tr-input">
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> ระงับกระเป๋า</button>
                        </form>
                    @else
                        <form action="{{ route('admin.crypto.hd-wallets.reactivate', $wallet) }}" method="POST" data-confirm="คุณต้องการเปิดใช้งานกระเป๋านี้หรือไม่?" data-confirm-ok="เปิดใช้งาน">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success tr-btn-block"><i class="fas fa-circle-check" aria-hidden="true"></i> เปิดใช้งาน</button>
                        </form>
                    @endif
                </div>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
