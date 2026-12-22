@extends('layouts.admin-v3')

@section('title', 'Crypto Withdrawals Management')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="rounded-xl p-8 text-white relative overflow-hidden bg-tr-navy">
        <div class="absolute top-0 right-0 -mt-4 -mr-4 w-40 h-40 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="absolute bottom-0 left-0 -mb-4 -ml-4 w-32 h-32 opacity-10 rounded-full bg-tr-surface"></div>
        <div class="relative z-10 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold mb-2">📤 Crypto Withdrawals Management</h1>
                <p class="text-white/85">จัดการคำขอถอนเงินสกุลเงินดิจิทัล</p>
            </div>
            <a href="{{ route('admin.crypto.dashboard') }}" class="bg-opacity-20 hover:bg-opacity-30 px-6 py-3 rounded-xl transition font-semibold bg-tr-surface">
                ← กลับ Dashboard
            </a>
        </div>
    </div>

    <!-- Statistics -->
    @if(isset($stats) && is_array($stats))
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="text-3xl mb-2">⏳</div>
            <p class="text-white text-opacity-80 text-sm mb-1">รอดำเนินการ</p>
            <p class="text-4xl font-bold">{{ $stats['pending'] ?? 0 }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="text-3xl mb-2">🔍</div>
            <p class="text-white text-opacity-80 text-sm mb-1">กำลังตรวจสอบ</p>
            <p class="text-4xl font-bold">{{ $stats['reviewing'] ?? 0 }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="text-3xl mb-2">✅</div>
            <p class="text-white text-opacity-80 text-sm mb-1">อนุมัติแล้ว</p>
            <p class="text-4xl font-bold">{{ $stats['approved'] ?? 0 }}</p>
        </div>

        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="text-3xl mb-2">❌</div>
            <p class="text-white text-opacity-80 text-sm mb-1">ปฏิเสธ</p>
            <p class="text-4xl font-bold">{{ $stats['rejected'] ?? 0 }}</p>
        </div>
    </div>
    @endif

    <!-- Filters -->
    <div class="rounded-xl p-6 bg-tr-surface">
        <h3 class="text-lg font-bold text-tr-ink mb-4">🔍 ตัวกรอง</h3>
        <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>⏳ รอดำเนินการ</option>
                    <option value="reviewing" {{ request('status') == 'reviewing' ? 'selected' : '' }}>🔍 กำลังตรวจสอบ</option>
                    <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>✅ อนุมัติแล้ว</option>
                    <option value="processing" {{ request('status') == 'processing' ? 'selected' : '' }}>⚙️ กำลังดำเนินการ</option>
                    <option value="completed" {{ request('status') == 'completed' ? 'selected' : '' }}>✔️ เสร็จสิ้น</option>
                    <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>❌ ปฏิเสธ</option>
                    <option value="failed" {{ request('status') == 'failed' ? 'selected' : '' }}>⚠️ ล้มเหลว</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สกุลเงิน</label>
                <select name="currency" class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    @foreach($currencies as $currency)
                        <option value="{{ $currency->code }}" {{ request('currency') == $currency->code ? 'selected' : '' }}>
                            {{ $currency->code }} - {{ $currency->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">User ID</label>
                <input type="text" name="user_id" value="{{ request('user_id') }}"
                    placeholder="ค้นหา User ID"
                    class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
            </div>

            <div class="flex items-end">
                <div class="w-full flex gap-2">
                    <button type="submit" class="flex-1 px-6 py-2 text-white rounded-lg transition font-semibold bg-tr-warning-fill">
                        🔍 ค้นหา
                    </button>
                    <a href="{{ route('admin.crypto.withdrawals') }}" class="px-6 py-2 hover:bg-tr-sunken text-tr-ink rounded-lg transition font-semibold bg-tr-sunken">
                        ล้าง
                    </a>
                </div>
            </div>
        </form>
    </div>

    <!-- Withdrawals Table -->
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="px-6 py-4 border-b border-tr-border">
            <h3 class="text-lg font-bold text-tr-ink">
                📊 คำขอถอนเงิน ({{ $withdrawals->total() }} รายการ)
            </h3>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ผู้ใช้</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">จำนวน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">มูลค่า (THB)</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ที่อยู่ปลายทาง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">วันที่</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">การกระทำ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line bg-tr-surface">
                    @forelse($withdrawals as $withdrawal)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="flex items-center">
                                <div>
                                    <div class="text-sm font-medium text-tr-ink">
                                        {{ $withdrawal->user->name ?? 'ไม่ระบุ' }}
                                    </div>
                                    <div class="text-xs text-tr-muted">
                                        ID: {{ $withdrawal->user_id }}
                                    </div>
                                    @if($withdrawal->user && $withdrawal->user->email)
                                        <div class="text-xs text-tr-muted">
                                            {{ $withdrawal->user->email }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-bold text-tr-warning">
                                {{ $withdrawal->amount }} {{ $withdrawal->currency->code ?? '' }}
                            </div>
                            @if($withdrawal->fee)
                                <div class="text-xs text-tr-muted">
                                    ค่าธรรมเนียม: {{ $withdrawal->fee }} {{ $withdrawal->currency->code ?? '' }}
                                </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm font-semibold text-tr-ink">
                                ฿{{ number_format($withdrawal->amount_thb ?? 0, 2) }}
                            </div>
                        </td>
                        <td class="px-6 py-4">
                            <div class="text-xs font-mono text-tr-muted max-w-xs">
                                <div class="truncate" title="{{ $withdrawal->to_address }}">
                                    {{ $withdrawal->to_address ?? '-' }}
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="px-3 py-1 inline-flex text-xs leading-5 font-semibold rounded-full {{ $withdrawal->status === 'pending' ? 'text-tr-warning bg-tr-warning-soft' : '' }}
                                {{ $withdrawal->status === 'reviewing' ? 'text-tr-info bg-tr-info-soft' : '' }}
                                {{ $withdrawal->status === 'approved' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                {{ $withdrawal->status === 'processing' ? 'text-tr-info bg-tr-info-soft' : '' }}
                                {{ $withdrawal->status === 'completed' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                {{ $withdrawal->status === 'rejected' ? 'text-tr-danger bg-tr-danger-soft' : '' }}
                                {{ $withdrawal->status === 'failed' ? 'text-tr-danger bg-tr-danger-soft' : '' }}">
                                {{ ucfirst($withdrawal->status) }}
                            </span>
                            @if($withdrawal->rejection_reason)
                                <div class="text-xs text-tr-danger mt-1">
                                    {{ $withdrawal->rejection_reason }}
                                </div>
                            @endif
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <div class="text-sm text-tr-ink">
                                {{ $withdrawal->created_at->format('d/m/Y') }}
                            </div>
                            <div class="text-xs text-tr-muted">
                                {{ $withdrawal->created_at->format('H:i:s') }}
                            </div>
                            <div class="text-xs text-tr-muted">
                                {{ $withdrawal->created_at->diffForHumans() }}
                            </div>
                        </td>
                        <td class="px-6 py-4 whitespace-nowrap text-sm">
                            @if(in_array($withdrawal->status, ['pending', 'reviewing']))
                                <div class="flex flex-col gap-2">
                                    <form action="{{ route('admin.crypto.withdrawals.approve', $withdrawal->id) }}" method="POST" class="inline-block">
                                        @csrf
                                        <button type="submit"
                                            onclick="return confirm('คุณต้องการอนุมัติคำขอถอนเงินนี้หรือไม่?')"
                                            class="w-full px-3 py-1 hover:opacity-90 text-white rounded-lg transition font-semibold text-xs bg-tr-success-fill">
                                            ✅ อนุมัติ
                                        </button>
                                    </form>
                                    <button type="button"
                                        onclick="openRejectModal({{ $withdrawal->id }}, '{{ $withdrawal->user->name ?? 'ไม่ระบุ' }}')"
                                        class="w-full px-3 py-1 hover:opacity-90 text-white rounded-lg transition font-semibold text-xs bg-tr-danger-fill">
                                        ❌ ปฏิเสธ
                                    </button>
                                </div>
                            @else
                                <div class="flex flex-col gap-2">
                                    <a href="{{ route('admin.crypto.wallets', ['user_id' => $withdrawal->user_id]) }}"
                                       class="text-tr-info hover:text-tr-info font-medium text-xs">
                                        ดูกระเป๋า
                                    </a>
                                    @if($withdrawal->tx_hash)
                                        <span class="text-xs text-tr-muted font-mono truncate" title="{{ $withdrawal->tx_hash }}">
                                            TX: {{ substr($withdrawal->tx_hash, 0, 8) }}...
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center">
                            <div class="text-tr-muted">
                                <span class="text-4xl block mb-2">📭</span>
                                <p class="text-sm">ไม่พบคำขอถอนเงิน</p>
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($withdrawals->hasPages())
        <div class="px-6 py-4 bg-tr-sunken">
            {{ $withdrawals->appends(request()->query())->links('components.royal.pagination') }}
        </div>
        @endif
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" class="hidden fixed inset-0 bg-opacity-50 overflow-y-auto h-full w-full z-50 bg-tr-surface">
    <div class="relative top-20 mx-auto p-5 border w-96 rounded-xl bg-tr-surface">
        <div class="mt-3">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-bold text-tr-ink">❌ ปฏิเสธคำขอถอนเงิน</h3>
                <button type="button" onclick="closeRejectModal()" class="text-tr-muted hover:text-tr-ink">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
            </div>
            <form id="rejectForm" method="POST">
                @csrf
                <div class="mb-4">
                    <label class="block text-sm font-medium text-tr-ink mb-2">
                        ผู้ใช้: <span id="rejectUserName" class="font-bold"></span>
                    </label>
                </div>
                <div class="mb-4">
                    <label for="reason" class="block text-sm font-medium text-tr-ink mb-2">
                        เหตุผลในการปฏิเสธ <span class="text-tr-danger">*</span>
                    </label>
                    <textarea
                        name="reason"
                        id="reason"
                        rows="4"
                        required
                        maxlength="500"
                        placeholder="กรุณาระบุเหตุผลที่ปฏิเสธคำขอถอนเงิน..."
                        class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line"></textarea>
                    <p class="text-xs text-tr-muted mt-1">สูงสุด 500 ตัวอักษร</p>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="flex-1 px-4 py-2 hover:opacity-90 text-white rounded-lg transition font-semibold bg-tr-danger-fill">
                        ยืนยันปฏิเสธ
                    </button>
                    <button type="button" onclick="closeRejectModal()" class="flex-1 px-4 py-2 hover:bg-tr-sunken text-tr-ink rounded-lg transition font-semibold bg-tr-sunken">
                        ยกเลิก
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
function openRejectModal(withdrawalId, userName) {
    document.getElementById('rejectModal').classList.remove('hidden');
    document.getElementById('rejectForm').action = '{{ route("admin.crypto.withdrawals.reject", ":id") }}'.replace(':id', withdrawalId);
    document.getElementById('rejectUserName').textContent = userName;
    document.getElementById('reason').value = '';
    document.getElementById('reason').focus();
}

function closeRejectModal() {
    document.getElementById('rejectModal').classList.add('hidden');
    document.getElementById('rejectForm').reset();
}

// Close modal on ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeRejectModal();
    }
});

// Close modal on background click
document.getElementById('rejectModal').addEventListener('click', function(event) {
    if (event.target === this) {
        closeRejectModal();
    }
});
</script>
@endpush
