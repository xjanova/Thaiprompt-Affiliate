@extends('layouts.admin-v3')

@section('title', 'ประวัติ SMS Notifications')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                📨 ประวัติ SMS Notifications
            </h1>
            <p class="text-tr-muted mt-1">
                ดูรายการ SMS ที่ได้รับจากอุปกรณ์ทั้งหมด
            </p>
        </div>
        <a href="{{ route('admin.smschecker.index') }}"
           class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
            ← กลับ
        </a>
    </div>

    {{-- ตัวกรอง --}}
    <div class="rounded-xl p-6 bg-tr-surface">
        <form method="GET" action="{{ route('admin.smschecker.notifications') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Ref, ผู้ส่ง, Device ID..."
                       class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">สถานะ</label>
                <select name="status"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>⏳ รอจับคู่</option>
                    <option value="matched" {{ request('status') === 'matched' ? 'selected' : '' }}>🔗 จับคู่แล้ว</option>
                    <option value="confirmed" {{ request('status') === 'confirmed' ? 'selected' : '' }}>✅ ยืนยัน</option>
                    <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>❌ ปฏิเสธ</option>
                    <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>⏰ หมดอายุ</option>
                    <option value="external" {{ request('status') === 'external' ? 'selected' : '' }}>ของ จันทรา.online</option>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ธนาคาร</label>
                <select name="bank"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    @foreach($banks as $code => $name)
                        <option value="{{ $code }}" {{ request('bank') === $code ? 'selected' : '' }}>{{ $name }} ({{ $code }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-1">ประเภท</label>
                <select name="type"
                        class="w-full px-4 py-2 border border-tr-field rounded-lg focus:ring-2 focus:ring-tr-gold-line">
                    <option value="">ทั้งหมด</option>
                    <option value="credit" {{ request('type') === 'credit' ? 'selected' : '' }}>💰 เงินเข้า</option>
                    <option value="debit" {{ request('type') === 'debit' ? 'selected' : '' }}>💸 เงินออก</option>
                </select>
            </div>
            <div class="flex items-end space-x-2">
                <button type="submit"
                        class="px-6 py-2 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                    🔍 ค้นหา
                </button>
                <a href="{{ route('admin.smschecker.notifications') }}"
                   class="px-6 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
                    รีเซ็ต
                </a>
            </div>
        </form>
    </div>

    {{-- ตาราง --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ID</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">เวลา</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ธนาคาร</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ประเภท</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จำนวนเงิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ส่ง/ผู้รับ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Reference</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">อุปกรณ์</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Transaction</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($notifications as $notification)
                    <tr class="hover:bg-tr-sunken transition">
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            #{{ $notification->id }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ $notification->created_at->format('d/m/Y H:i') }}
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-tr-ink">
                            {{ $notification->bank }}
                        </td>
                        <td class="px-6 py-4">
                            @if($notification->type === 'credit')
                                <span class="px-2 py-1 text-xs font-medium text-tr-success rounded-full bg-tr-success-soft">💰 เงินเข้า</span>
                            @else
                                <span class="px-2 py-1 text-xs font-medium text-tr-warning rounded-full bg-tr-warning-soft">💸 เงินออก</span>
                            @endif
                        </td>
                        <td class="px-6 py-4 text-sm font-medium text-right {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">
                            {{ $notification->type === 'credit' ? '+' : '-' }}{{ number_format($notification->amount, 2) }}
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            {{ Str::limit($notification->sender_or_receiver, 20) ?? '-' }}
                        </td>
                        <td class="px-6 py-4 text-sm font-mono text-tr-muted">
                            {{ $notification->reference_number ?? '-' }}
                        </td>
                        <td class="px-6 py-4 text-sm font-mono text-tr-muted">
                            {{ Str::limit($notification->device_id, 15) }}
                        </td>
                        <td class="px-6 py-4">
                            @switch($notification->status)
                                @case('pending')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-warning rounded-full bg-tr-warning-soft">⏳ รอจับคู่</span>
                                    @break
                                @case('matched')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-info rounded-full bg-tr-info-soft">🔗 จับคู่แล้ว</span>
                                    @break
                                @case('confirmed')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-success rounded-full bg-tr-success-soft">✅ ยืนยัน</span>
                                    @break
                                @case('rejected')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-danger rounded-full bg-tr-danger-soft">❌ ปฏิเสธ</span>
                                    @break
                                @case('expired')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-ink rounded-full bg-tr-sunken">⏰ หมดอายุ</span>
                                    @break
                                @case('external')
                                    <span class="px-2 py-1 text-xs font-medium text-tr-gold-ink rounded-full bg-tr-raised">ของ จันทรา.online</span>
                                    @break
                            @endswitch
                        </td>
                        <td class="px-6 py-4 text-sm text-tr-muted">
                            @if($notification->matched_transaction_id)
                                <span class="text-tr-info font-mono">#{{ $notification->matched_transaction_id }}</span>
                            @else
                                <span class="text-tr-muted">-</span>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="10" class="px-6 py-12 text-center text-tr-muted">
                            📭 ยังไม่มี SMS notifications
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div class="mt-6">
        {{ $notifications->links('components.royal.pagination') }}
    </div>
</div>
@endsection
