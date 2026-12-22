@extends('layouts.admin-royal')

@section('title', 'กระเป๋าเงิน')

@php
    $typeIcons = [
        'deposit' => 'fa-money-bill-wave', 'withdrawal' => 'fa-money-bill-transfer', 'transfer_in' => 'fa-arrow-down', 'transfer_out' => 'fa-arrow-up',
        'commission' => 'fa-coins', 'refund' => 'fa-rotate-left', 'fee' => 'fa-credit-card', 'bonus' => 'fa-gift', 'cashback' => 'fa-percent',
    ];
@endphp

@section('content')
<x-royal.page-header title="กระเป๋าเงินของฉัน" icon="fa-wallet">
    <span class="tr-code text-tr-muted">{{ $wallet->wallet_address }}</span>
    <span class="tr-hint">สถานะ:</span>
    @if($wallet->isActive())
        <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งานได้" />
    @elseif($wallet->isLocked())
        <x-royal.status tone="danger" icon="fa-lock" label="ถูกล็อก" />
    @else
        <x-royal.status tone="warning" icon="fa-pause" label="ระงับ" />
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 lg:grid-cols-3 gap-3 md:gap-4">
        <x-royal.kpi label="ยอดคงเหลือ" :value="'฿'.number_format($wallet->balance, 2)" :note="$wallet->currency" icon="fa-wallet" class="col-span-2 lg:col-span-1" />
        <x-royal.kpi label="รายรับทั้งหมด" :value="'฿'.number_format($statistics['total_income'], 2)" :note="'30 วันล่าสุด: ฿'.number_format($statistics['last_30_days_income'], 2)" icon="fa-arrow-trend-up" tone="success" />
        <x-royal.kpi label="รายจ่ายทั้งหมด" :value="'฿'.number_format($statistics['total_expense'], 2)" :note="'30 วันล่าสุด: ฿'.number_format($statistics['last_30_days_expense'], 2)" icon="fa-arrow-trend-down" tone="danger" />
    </div>

    <div class="grid md:grid-cols-2 gap-4 md:gap-5 items-start">
        {{-- ฝากเงิน (แอดมินระดับสูง) --}}
        @if(auth()->user()->isSuperAdmin())
            <x-royal.card title="ฝากเงิน (Admin)" icon="fa-money-bill-wave">
                {{-- 🛡️ (2026-11-06) ฟอร์มเดิมส่ง user_id ของตัวเอง = super admin เติมเงินเข้ากระเป๋าตัวเองโดยไม่มีเหตุผล/บันทึก
                     ตอนนี้แอดมินทุกคน (รวม super admin) แตะกระเป๋าตัวเองไม่ได้ → เติมเงินให้ผู้ใช้ที่หน้ากระเป๋าของผู้ใช้คนนั้นแทน --}}
                <p class="mt-0 text-tr-muted">เติมเงินให้ผู้ใช้ทำที่หน้ากระเป๋าของผู้ใช้คนนั้น — ต้องระบุเหตุผล ผ่านหน้าต่างยืนยัน และถูกบันทึกชื่อแอดมินทุกครั้ง (เติมเข้ากระเป๋าตัวเองไม่ได้)</p>
                <a href="{{ route('admin.wallet.all') }}" class="tr-btn tr-btn-primary tr-btn-block">เลือกกระเป๋าผู้ใช้ <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            </x-royal.card>
        @endif

        {{-- การ์ดถอนเงินของแอดมินถูกถอดออก: ถอนออกจากระบบได้ทางคำขอถอนเงินปกติเท่านั้น (มีตรวจสอบ/อนุมัติ) --}}

        <x-royal.card title="โอนเงิน" icon="fa-right-left" x-data="{ open: false }">
            <button type="button" @click="open = !open" :aria-expanded="open" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-paper-plane" aria-hidden="true"></i> โอนเงิน</button>

            <div x-show="open" x-cloak x-transition class="mt-4">
                <form action="{{ route('admin.wallet.transfer') }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="t_address" class="tr-label">ที่อยู่กระเป๋าเงินปลายทาง</label>
                        <input id="t_address" type="text" name="wallet_address" required placeholder="TPW..." class="tr-input">
                    </div>
                    <div>
                        <label for="t_amount" class="tr-label">จำนวนเงิน</label>
                        <div class="tr-affix">
                            <span>฿</span>
                            <input id="t_amount" type="number" name="amount" step="0.01" min="0.01" max="{{ $wallet->balance }}" required class="tr-input tr-num">
                        </div>
                    </div>
                    <div>
                        <label for="t_pin" class="tr-label">PIN <span class="req">*</span></label>
                        <input id="t_pin" type="password" name="pin" required class="tr-input">
                    </div>
                    <div>
                        <label for="t_desc" class="tr-label">หมายเหตุ</label>
                        <input id="t_desc" type="text" name="description" class="tr-input">
                    </div>
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block">ยืนยันการโอน</button>
                </form>
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="ธุรกรรมล่าสุด" icon="fa-clock-rotate-left" flush>
        <x-slot:actions><a class="tr-link" href="{{ route('admin.wallet.transactions') }}">ดูทั้งหมด</a></x-slot:actions>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ประเภท</th><th class="num">จำนวน</th><th>รายละเอียด</th><th>สถานะ</th><th>วันที่</th></tr></thead>
                <tbody>
                    @forelse($recentTransactions as $transaction)
                        <tr>
                            <td data-label="ประเภท" class="whitespace-nowrap">
                                <span><i class="fas {{ $typeIcons[$transaction->type] ?? 'fa-receipt' }} w-5 text-center text-tr-gold-ink" aria-hidden="true"></i> {{ $transaction->type_label }}</span>
                            </td>
                            <td data-label="จำนวน" class="num"><b class="{{ in_array($transaction->type, ['deposit', 'transfer_in', 'commission', 'bonus', 'refund', 'cashback']) ? 'text-tr-success' : 'text-tr-danger' }}">{{ $transaction->formatted_amount }}</b></td>
                            <td data-label="รายละเอียด">{{ $transaction->description }}</td>
                            <td data-label="สถานะ"><x-royal.status :value="$transaction->status" :label="$transaction->status_label" /></td>
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $transaction->created_at->format('d/m/Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty icon="fa-receipt" title="ไม่มีธุรกรรม" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>

    <div class="grid md:grid-cols-2 gap-3 md:gap-4">
        <a href="{{ route('admin.wallet.settings') }}" class="tr-option" style="text-decoration:none; color:inherit; align-items:center;">
            <i class="fas fa-gear text-tr-gold-ink text-xl w-7 text-center" aria-hidden="true"></i>
            <span><b class="block">การตั้งค่า</b><span class="tr-hint">จัดการ PIN, 2FA และความปลอดภัย</span></span>
        </a>
        <a href="{{ route('admin.wallet.logs') }}" class="tr-option" style="text-decoration:none; color:inherit; align-items:center;">
            <i class="fas fa-shield-halved text-tr-gold-ink text-xl w-7 text-center" aria-hidden="true"></i>
            <span><b class="block">ประวัติความปลอดภัย</b><span class="tr-hint">ดูกิจกรรมและการแจ้งเตือน</span></span>
        </a>
    </div>
</div>
@endsection
