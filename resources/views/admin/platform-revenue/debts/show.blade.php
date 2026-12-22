@extends('layouts.admin-v3')

@section('title', "Debt #{$debt->id}")

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8">
            <a href="{{ route('admin.platform-revenue.debts.index') }}" class="text-tr-gold hover:text-white/85 mb-4 inline-block">
                <i class="fas fa-arrow-left mr-2"></i>กลับรายการหนี้
            </a>
            <h1 class="text-2xl font-bold text-white flex items-center gap-3">
                <i class="fas fa-file-invoice-dollar text-tr-gold"></i>
                Debt #{{ $debt->id }}
            </h1>
        </div>

        {{-- Status Banner --}}
        <div class="rounded-xl p-6 border bg-white/15 border-{{ $debt->status_color }}-500/30 mb-6">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-4">
                    <div class="w-16 h-16 rounded-full flex items-center justify-center bg-{{ $debt->status_color }}-500/20 ">
                        <i class="fas text-3xl text-{{ $debt->status_color }}-400  {{ $debt->status === 'active' ? 'fa-exclamation-circle' : '' }}
                            {{ $debt->status === 'paid' ? 'fa-check-circle' : '' }}
                            {{ $debt->status === 'waived' ? 'fa-hand-holding-usd' : '' }}
                            {{ $debt->status === 'cancelled' ? 'fa-times-circle' : '' }}
                        "></i>
                    </div>
                    <div>
                        <div class="text-2xl font-bold text-white">{{ $debt->status_label }}</div>
                        <div class="text-white/60">{{ $debt->reason }}</div>
                    </div>
                </div>

                @if($debt->status === 'active')
                <div class="flex gap-3">
                    <button onclick="showWaiveModal()" class="px-6 py-3 rounded-xl text-white hover:opacity-90 transition bg-tr-warning-fill">
                        <i class="fas fa-hand-holding-usd mr-2"></i>ยกเว้น
                    </button>
                    <form method="POST" action="{{ route('admin.platform-revenue.debts.cancel', $debt) }}" onsubmit="return confirm('ยืนยันยกเลิกหนี้?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-6 py-3 rounded-xl text-white hover:opacity-90 transition bg-tr-danger-fill">
                            <i class="fas fa-times mr-2"></i>ยกเลิก
                        </button>
                    </form>
                </div>
                @endif
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            {{-- User Info --}}
            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <h2 class="text-xl font-bold text-white mb-4">ข้อมูลผู้ใช้</h2>
                <div class="flex items-center gap-4 mb-4">
                    <div class="w-16 h-16 rounded-full flex items-center justify-center text-tr-gold-ink text-2xl font-bold bg-tr-raised border border-tr-gold-line">
                        {{ substr($debt->user->name ?? '?', 0, 1) }}
                    </div>
                    <div>
                        <div class="text-xl font-bold text-white">{{ $debt->user->name ?? 'User #'.$debt->user_id }}</div>
                        <div class="text-white/60">{{ $debt->user->email ?? '' }}</div>
                    </div>
                </div>
            </div>

            {{-- Amount Details --}}
            <div class="rounded-xl p-6 border border-white/20 bg-white/15">
                <h2 class="text-xl font-bold text-white mb-4">รายละเอียดหนี้</h2>
                <div class="space-y-3">
                    <div class="flex justify-between items-center p-3 rounded-xl bg-white/15">
                        <span class="text-white/60">ยอดหนี้เดิม</span>
                        <span class="text-tr-gold font-bold">฿{{ number_format($debt->original_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between items-center p-3 rounded-xl bg-white/15">
                        <span class="text-white/60">หักชำระแล้ว</span>
                        <span class="text-tr-gold font-bold">฿{{ number_format($debt->deducted_amount, 2) }}</span>
                    </div>
                    <div class="flex justify-between items-center p-4 bg-{{ $debt->remaining_amount > 0 ? 'red' : 'green' }}-500/20 rounded-xl border border-{{ $debt->remaining_amount > 0 ? 'red' : 'green' }}-500/30 ">
                        <span class=" text-{{ $debt->remaining_amount > 0 ? 'red' : 'green' }}-400 font-bold">คงเหลือ</span>
                        <span class=" text-{{ $debt->remaining_amount > 0 ? 'red' : 'green' }}-400 font-bold text-2xl">฿{{ number_format($debt->remaining_amount, 2) }}</span>
                    </div>

                    {{-- Progress Bar --}}
                    <div class="mt-4">
                        <div class="flex justify-between text-sm mb-1">
                            <span class="text-white/60">ความคืบหน้า</span>
                            <span class="text-white">{{ number_format($debt->paid_percentage, 1) }}%</span>
                        </div>
                        <div class="h-3 rounded-full overflow-hidden bg-white/15">
                            <div class="h-full transition-all bg-tr-navy" style="width: {{ min($debt->paid_percentage, 100) }}%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Deduction History --}}
        @if(count($deductionHistory) > 0)
        <div class="rounded-xl p-6 border border-white/20 bg-white/15">
            <h2 class="text-xl font-bold text-white mb-4">ประวัติการหัก</h2>
            <div class="space-y-3">
                @foreach($deductionHistory as $history)
                <div class="flex items-center justify-between p-3 rounded-xl bg-white/15">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-full flex items-center justify-center bg-tr-success-soft">
                            <i class="fas fa-minus text-tr-success"></i>
                        </div>
                        <div>
                            <div class="text-white font-medium">หัก ฿{{ number_format($history['amount'], 2) }}</div>
                            <div class="text-white/40 text-sm">{{ \Carbon\Carbon::parse($history['date'])->format('d/m/Y H:i') }}</div>
                        </div>
                    </div>
                    @if($history['from_earning_id'])
                    <span class="text-white/40 text-sm">จาก Earning #{{ $history['from_earning_id'] }}</span>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endif
    </div>
</div>

{{-- Waive Modal --}}
<div id="waiveModal" class="bg-black/50 fixed inset-0 backdrop-blur-sm hidden items-center justify-center z-50">
    <div class="rounded-xl p-6 max-w-md w-full mx-4 bg-tr-surface">
        <h3 class="text-xl font-bold text-tr-ink mb-4">ยกเว้นหนี้</h3>
        <form method="POST" action="{{ route('admin.platform-revenue.debts.waive', $debt) }}">
            @csrf
            <div class="mb-4">
                <label class="text-tr-muted text-sm block mb-2">เหตุผล *</label>
                <textarea name="reason" rows="3" required class="w-full px-4 py-3 border border-tr-border rounded-xl text-tr-ink bg-tr-sunken"></textarea>
            </div>
            <div class="flex gap-3 justify-end">
                <button type="button" onclick="hideWaiveModal()" class="px-4 py-2 rounded-xl text-tr-ink bg-tr-sunken">ยกเลิก</button>
                <button type="submit" class="px-4 py-2 rounded-xl text-white bg-tr-warning-fill">ยืนยัน</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function showWaiveModal() {
    document.getElementById('waiveModal').classList.remove('hidden');
    document.getElementById('waiveModal').classList.add('flex');
}
function hideWaiveModal() {
    document.getElementById('waiveModal').classList.add('hidden');
    document.getElementById('waiveModal').classList.remove('flex');
}
</script>
@endpush
