@extends('layouts.admin-v3')

@section('title', $pageTitle ?? 'รายละเอียดผู้ให้บริการ')

@section('content')
<div class="">
    {{-- Header --}}
    <div class="mb-6 p-6 rounded-xl bg-tr-surface">
        <div class="flex justify-between items-start">
            <div class="flex items-center gap-4">
                <div class="w-20 h-20 rounded-full flex items-center justify-center text-tr-gold-ink text-3xl font-bold bg-tr-raised border border-tr-gold-line">
                    {{ substr($provider->name ?? $provider->display_name ?? 'P', 0, 1) }}
                </div>
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink">{{ $provider->name ?? $provider->display_name }}</h1>
                    <p class="text-tr-muted">{{ $provider->user->name ?? 'N/A' }} - {{ $provider->user->email ?? '-' }}</p>
                    <div class="flex items-center gap-4 mt-2">
                        <div class="flex items-center gap-1">
                            <i class="fas fa-star text-tr-warning"></i>
                            <span class="font-bold">{{ number_format($provider->average_rating ?? 0, 1) }}</span>
                            <span class="text-tr-muted">({{ $provider->total_reviews ?? 0 }} รีวิว)</span>
                        </div>
                        @if($provider->verification_status == 'pending')
                            <span class="px-3 py-1 text-sm rounded-full text-tr-warning bg-tr-warning-soft">รอตรวจสอบ</span>
                        @elseif($provider->verification_status == 'approved')
                            <span class="px-3 py-1 text-sm rounded-full text-tr-success bg-tr-success-soft">อนุมัติแล้ว</span>
                        @else
                            <span class="px-3 py-1 text-sm rounded-full text-tr-danger bg-tr-danger-soft">ปฏิเสธ</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('admin.service-providers.edit', $provider) }}" class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition bg-tr-warning-fill">
                    <i class="fas fa-edit mr-2"></i>แก้ไข
                </a>
                <a href="{{ route('admin.service-providers.index') }}" class="px-4 py-2 rounded-lg hover:bg-tr-sunken transition bg-tr-surface border border-tr-border text-tr-ink">
                    <i class="fas fa-arrow-left mr-2"></i>กลับ
                </a>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Info --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink"><i class="fas fa-info-circle mr-2 text-tr-info"></i>ข้อมูลติดต่อ</h2>
            <dl class="space-y-3">
                <div class="flex justify-between">
                    <dt class="text-tr-muted">เบอร์โทร</dt>
                    <dd class="font-semibold">{{ $provider->phone }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-tr-muted">อีเมล</dt>
                    <dd class="font-semibold">{{ $provider->email ?? $provider->user->email ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-tr-muted">เลขบัตรประชาชน</dt>
                    <dd class="font-semibold font-mono">{{ $provider->id_card_number ? Str::mask($provider->id_card_number, '*', 3, -4) : '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-tr-muted">วันที่สมัคร</dt>
                    <dd class="font-semibold">{{ $provider->created_at->format('d/m/Y H:i') }}</dd>
                </div>
            </dl>
        </div>

        {{-- Stats --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink"><i class="fas fa-chart-bar mr-2 text-tr-success"></i>สถิติ</h2>
            <div class="grid grid-cols-2 gap-4">
                <div class="p-4 rounded-xl bg-tr-info-soft">
                    <p class="text-sm text-tr-muted">งานทั้งหมด</p>
                    <p class="text-2xl font-bold text-tr-info">{{ $provider->total_bookings ?? 0 }}</p>
                </div>
                <div class="p-4 rounded-xl bg-tr-success-soft">
                    <p class="text-sm text-tr-muted">รายได้รวม</p>
                    <p class="text-2xl font-bold text-tr-success">฿{{ number_format($provider->total_earnings ?? 0, 0) }}</p>
                </div>
                <div class="p-4 rounded-xl bg-tr-raised">
                    <p class="text-sm text-tr-muted">อัตราการรับงาน</p>
                    <p class="text-2xl font-bold text-tr-gold-ink">{{ $provider->acceptance_rate ?? 0 }}%</p>
                </div>
                <div class="p-4 rounded-xl bg-tr-warning-soft">
                    <p class="text-sm text-tr-muted">อัตราสำเร็จ</p>
                    <p class="text-2xl font-bold text-tr-warning">{{ $provider->completion_rate ?? 0 }}%</p>
                </div>
            </div>
        </div>

        {{-- Bank Info --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink"><i class="fas fa-university mr-2 text-tr-gold-ink"></i>ข้อมูลบัญชีธนาคาร</h2>
            <dl class="space-y-3">
                <div class="flex justify-between">
                    <dt class="text-tr-muted">ธนาคาร</dt>
                    <dd class="font-semibold">{{ $provider->bank_name ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-tr-muted">เลขบัญชี</dt>
                    <dd class="font-semibold font-mono">{{ $provider->bank_account_number ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-tr-muted">ชื่อบัญชี</dt>
                    <dd class="font-semibold">{{ $provider->bank_account_name ?? '-' }}</dd>
                </div>
            </dl>
        </div>

        {{-- Actions --}}
        <div class="p-6 rounded-xl bg-tr-surface">
            <h2 class="text-xl font-bold mb-4 text-tr-ink"><i class="fas fa-cogs mr-2 text-tr-muted"></i>การดำเนินการ</h2>
            <div class="space-y-3">
                @if($provider->verification_status == 'pending')
                    <form action="{{ route('admin.service-providers.verify', $provider) }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full px-4 py-3 text-white rounded-lg hover:opacity-90 transition bg-tr-success-fill" onclick="return confirm('อนุมัติผู้ให้บริการนี้?')">
                            <i class="fas fa-check-circle mr-2"></i>อนุมัติผู้ให้บริการ
                        </button>
                    </form>
                    <button type="button" onclick="document.getElementById('rejectModal').classList.remove('hidden')" class="w-full px-4 py-3 text-white rounded-lg hover:opacity-90 transition bg-tr-danger-fill">
                        <i class="fas fa-times-circle mr-2"></i>ปฏิเสธ
                    </button>
                @endif
                <form action="{{ route('admin.service-providers.toggle-active', $provider) }}" method="POST">
                    @csrf
                    @if($provider->is_active)
                        <button type="submit" class="w-full px-4 py-3 rounded-lg hover:bg-tr-sunken transition bg-tr-surface border border-tr-border text-tr-ink">
                            <i class="fas fa-toggle-off mr-2"></i>ปิดใช้งาน
                        </button>
                    @else
                        <button type="submit" class="w-full px-4 py-3 rounded-lg hover:bg-tr-primary-hover transition bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-toggle-on mr-2"></i>เปิดใช้งาน
                        </button>
                    @endif
                </form>
                <form action="{{ route('admin.service-providers.destroy', $provider) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="w-full px-4 py-3 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition bg-tr-danger-soft" onclick="return confirm('ลบผู้ให้บริการนี้? การกระทำนี้ไม่สามารถย้อนกลับได้')">
                        <i class="fas fa-trash mr-2"></i>ลบผู้ให้บริการ
                    </button>
                </form>
            </div>
        </div>
    </div>

    {{-- Recent Bookings --}}
    @if(isset($provider->bookings) && $provider->bookings->count() > 0)
    <div class="mt-6 p-6 rounded-xl bg-tr-surface">
        <h2 class="text-xl font-bold mb-4 text-tr-ink"><i class="fas fa-history mr-2 text-tr-info"></i>งานล่าสุด</h2>
        <table class="min-w-full divide-y divide-tr-line">
            <thead>
                <tr>
                    <th class="px-4 py-2 text-left text-xs font-medium text-tr-muted uppercase">เลขที่</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-tr-muted uppercase">บริการ</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-tr-muted uppercase">ลูกค้า</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-tr-muted uppercase">วันที่</th>
                    <th class="px-4 py-2 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-tr-line">
                @foreach($provider->bookings as $booking)
                <tr class="hover:bg-tr-sunken">
                    <td class="px-4 py-2 text-sm font-mono">{{ $booking->booking_number }}</td>
                    <td class="px-4 py-2 text-sm">{{ $booking->service->name ?? '-' }}</td>
                    <td class="px-4 py-2 text-sm">{{ $booking->user->name ?? '-' }}</td>
                    <td class="px-4 py-2 text-sm">{{ $booking->created_at->format('d/m/Y') }}</td>
                    <td class="px-4 py-2">
                        <span class="px-2 py-1 text-xs rounded-full {{ $booking->status == 'completed' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-sunken' }}">
                            {{ $booking->status }}
                        </span>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

{{-- Reject Modal --}}
<div id="rejectModal" class="bg-black/50 hidden fixed inset-0 flex items-center justify-center z-50">
    <div class="rounded-xl p-6 w-full max-w-md bg-tr-surface">
        <h3 class="text-xl font-bold mb-4">ปฏิเสธผู้ให้บริการ</h3>
        <form action="{{ route('admin.service-providers.reject', $provider) }}" method="POST">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium mb-1">เหตุผลที่ปฏิเสธ</label>
                <textarea name="reason" rows="3" class="w-full px-4 py-2 rounded-lg border border-tr-field" required></textarea>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 text-white rounded-lg hover:opacity-90 bg-tr-danger-fill">ยืนยันปฏิเสธ</button>
                <button type="button" onclick="document.getElementById('rejectModal').classList.add('hidden')" class="flex-1 px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken bg-tr-sunken">ยกเลิก</button>
            </div>
        </form>
    </div>
</div>
@endsection
