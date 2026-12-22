@extends('layouts.admin-royal')

@section('title', 'คำขอถอนเงิน')

@section('content')
<x-royal.page-header title="คำขอถอนเงินทั้งหมด" icon="fa-building-columns" sub="จัดการและอนุมัติคำขอถอนเงินจากผู้ใช้" />

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="รอดำเนินการ" :value="number_format($stats['pending_count'])" unit="รายการ" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ยอดรอถอน" :value="'฿'.number_format($stats['pending_amount'], 2)" icon="fa-coins" />
        <x-royal.kpi label="อนุมัติวันนี้" :value="number_format($stats['approved_today'])" unit="รายการ" icon="fa-circle-check" tone="info" />
        <x-royal.kpi label="โอนวันนี้" :value="number_format($stats['completed_today'])" unit="รายการ" icon="fa-money-bill-transfer" tone="success" />
    </div>

    {{-- ทางลัดตามสถานะ --}}
    <nav class="tr-tabs" aria-label="ทางลัดตามสถานะ">
        <a href="{{ route('admin.withdrawals.pending') }}" class="tr-tab">
            <i class="fas fa-clock" aria-hidden="true"></i> รอดำเนินการ ({{ $stats['pending_count'] }})
        </a>
        <a href="{{ route('admin.withdrawals.index', ['status' => 'approved']) }}" class="tr-tab" @if($filters['status'] == 'approved') aria-current="page" @endif>
            <i class="fas fa-circle-check" aria-hidden="true"></i> อนุมัติแล้ว
        </a>
        <a href="{{ route('admin.withdrawals.index', ['status' => 'completed']) }}" class="tr-tab" @if($filters['status'] == 'completed') aria-current="page" @endif>
            <i class="fas fa-money-bill-transfer" aria-hidden="true"></i> โอนเรียบร้อย
        </a>
    </nav>

    <x-royal.card title="กรองข้อมูล" icon="fa-filter" flush>
        <form method="GET" action="{{ route('admin.withdrawals.index') }}" class="tr-filter sm:grid-cols-2 xl:grid-cols-5">
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ $filters['status'] == 'pending' ? 'selected' : '' }}>รอดำเนินการ</option>
                    <option value="processing" {{ $filters['status'] == 'processing' ? 'selected' : '' }}>กำลังดำเนินการ</option>
                    <option value="approved" {{ $filters['status'] == 'approved' ? 'selected' : '' }}>อนุมัติแล้ว</option>
                    <option value="completed" {{ $filters['status'] == 'completed' ? 'selected' : '' }}>โอนเรียบร้อย</option>
                    <option value="rejected" {{ $filters['status'] == 'rejected' ? 'selected' : '' }}>ปฏิเสธ</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-date-from">วันที่เริ่มต้น</label>
                <input id="f-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-date-to">วันที่สิ้นสุด</label>
                <input id="f-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-type">ช่องทางรับเงิน</label>
                <select id="f-type" name="payment_type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="promptpay" {{ $filters['payment_type'] == 'promptpay' ? 'selected' : '' }}>PromptPay</option>
                    <option value="bank_transfer" {{ $filters['payment_type'] == 'bank_transfer' ? 'selected' : '' }}>โอนธนาคาร</option>
                    <option value="stripe" {{ $filters['payment_type'] == 'stripe' ? 'selected' : '' }}>Stripe</option>
                    <option value="paypal" {{ $filters['payment_type'] == 'paypal' ? 'selected' : '' }}>PayPal</option>
                </select>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </x-royal.card>

    <section class="tr-card">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>รหัสคำขอ</th><th>ผู้ขอถอน</th><th class="num">จำนวน</th><th>ช่องทาง</th><th>สถานะ</th><th>วันที่</th><th class="act">การจัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($withdrawals as $withdrawal)
                        <tr>
                            <td data-label="รหัสคำขอ"><b class="tr-code">{{ $withdrawal->request_id }}</b></td>
                            <td data-label="ผู้ขอถอน"><span>{{ $withdrawal->user->name }}<span class="sub">{{ $withdrawal->user->email }}</span></span></td>
                            <td data-label="จำนวน" class="num">
                                <span><b>฿{{ number_format($withdrawal->amount, 2) }}</b><span class="sub">สุทธิ: ฿{{ number_format($withdrawal->net_amount, 2) }}</span></span>
                            </td>
                            <td data-label="ช่องทาง">
                                @if($withdrawal->paymentMethod)
                                    {{ $withdrawal->paymentMethod->type_label }}
                                @else
                                    -
                                @endif
                            </td>
                            <td data-label="สถานะ"><x-royal.status :value="$withdrawal->status" :label="$withdrawal->status_label" /></td>
                            <td data-label="วันที่" class="whitespace-nowrap">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</td>
                            <td class="act">
                                <a href="{{ route('admin.withdrawals.show', $withdrawal->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ไม่มีคำขอถอนเงิน" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $withdrawals->links('components.royal.pagination') }}
</div>
@endsection
