@extends('layouts.admin-v3')

@section('title', 'รายละเอียดอุปกรณ์ - ' . ($device->device_name ?? $device->device_id))

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">
                📱 {{ $device->device_name ?? $device->device_id }}
            </h1>
            <p class="text-tr-muted mt-1">
                รายละเอียดและสถิติของอุปกรณ์ SMS Checker
            </p>
        </div>
        <a href="{{ route('admin.smschecker.devices') }}"
           class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition bg-tr-sunken">
            ← กลับ
        </a>
    </div>

    {{-- Flash Message --}}
    @if(session('success'))
    <div class="border border-tr-success text-tr-success px-4 py-3 rounded-lg bg-tr-success-soft">
        ✅ {{ session('success') }}
    </div>
    @endif

    {{-- สถิติ --}}
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div class="rounded-xl shadow p-4 bg-tr-surface">
            <p class="text-sm text-tr-muted">SMS ทั้งหมด</p>
            <p class="text-2xl font-bold text-tr-ink">{{ number_format($stats['total_notifications']) }}</p>
        </div>
        <div class="rounded-xl shadow p-4 bg-tr-surface">
            <p class="text-sm text-tr-muted">จับคู่สำเร็จ</p>
            <p class="text-2xl font-bold text-tr-success">{{ number_format($stats['matched']) }}</p>
        </div>
        <div class="rounded-xl shadow p-4 bg-tr-surface">
            <p class="text-sm text-tr-muted">รอจับคู่</p>
            <p class="text-2xl font-bold text-tr-warning">{{ number_format($stats['pending']) }}</p>
        </div>
        <div class="rounded-xl shadow p-4 bg-tr-surface">
            <p class="text-sm text-tr-muted">วันนี้</p>
            <p class="text-2xl font-bold text-tr-info">{{ number_format($stats['today']) }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- ข้อมูลอุปกรณ์ --}}
        <div class="rounded-xl p-6 bg-tr-surface">
            <h2 class="text-lg font-semibold text-tr-ink mb-4">ข้อมูลอุปกรณ์</h2>
            <dl class="space-y-3">
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">Device ID</dt>
                    <dd class="text-sm font-mono text-tr-ink">{{ $device->device_id }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">ชื่ออุปกรณ์</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->device_name ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">แพลตฟอร์ม</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->platform ?? 'android' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">เวอร์ชั่นแอพ</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->app_version ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">สถานะ</dt>
                    <dd>
                        @if($device->status === 'active')
                            <span class="px-2 py-1 text-xs font-medium text-tr-success rounded-full bg-tr-success-soft">🟢 Active</span>
                        @elseif($device->status === 'inactive')
                            <span class="px-2 py-1 text-xs font-medium text-tr-ink rounded-full bg-tr-sunken">⚪ Inactive</span>
                        @else
                            <span class="px-2 py-1 text-xs font-medium text-tr-danger rounded-full bg-tr-danger-soft">🔴 Blocked</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">เจ้าของ</dt>
                    <dd class="text-sm text-tr-ink">
                        @if($device->user)
                            {{ $device->user->name ?? 'User #' . $device->user_id }}
                        @else
                            <span class="text-tr-muted">-</span>
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">IP ล่าสุด</dt>
                    <dd class="text-sm font-mono text-tr-ink">{{ $device->ip_address ?? '-' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">Active ล่าสุด</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->last_active_at ? $device->last_active_at->format('d/m/Y H:i:s') : 'ไม่เคย' }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">สร้างเมื่อ</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->created_at->format('d/m/Y H:i:s') }}</dd>
                </div>

                {{-- FCM Token Status --}}
                <div class="pt-3 mt-3 border-t border-tr-border">
                    <div class="flex justify-between items-center">
                        <dt class="text-sm text-tr-muted">🔔 FCM Push</dt>
                        <dd>
                            @if($device->fcm_token)
                                <span class="px-2 py-1 text-xs font-medium text-tr-success rounded-full bg-tr-success-soft">✅ พร้อม</span>
                            @else
                                <span class="px-2 py-1 text-xs font-medium text-tr-danger rounded-full bg-tr-danger-soft">❌ ไม่มี token</span>
                            @endif
                        </dd>
                    </div>
                </div>
                @if($device->fcm_token)
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">FCM Token</dt>
                    <dd class="text-xs font-mono text-tr-muted max-w-[200px] truncate" title="{{ $device->fcm_token }}">
                        {{ Str::limit($device->fcm_token, 30) }}
                    </dd>
                </div>
                @endif
                @if($device->fcm_token_updated_at)
                <div class="flex justify-between">
                    <dt class="text-sm text-tr-muted">Token อัพเดท</dt>
                    <dd class="text-sm text-tr-ink">{{ $device->fcm_token_updated_at->format('d/m/Y H:i:s') }}</dd>
                </div>
                @endif
                @if($device->fcm_token)
                <div class="pt-2 mt-2 border-t border-tr-border">
                    <form action="{{ route('admin.smschecker.device-clear-fcm', $device) }}" method="POST"
                          onsubmit="return confirm('ลบ FCM Token? แอพจะลงทะเบียน token ใหม่เมื่อเปิดใช้งาน')">
                        @csrf
                        <button type="submit"
                                class="w-full px-3 py-1.5 text-xs hover:bg-tr-danger-soft text-tr-danger rounded-lg transition bg-tr-danger-soft">
                            🗑️ ลบ FCM Token (Reset)
                        </button>
                    </form>
                </div>
                @endif
            </dl>
        </div>

        {{-- API Keys (แสดงเฉพาะ admin) --}}
        <div class="rounded-xl p-6 bg-tr-surface">
            <h2 class="text-lg font-semibold text-tr-ink mb-4">🔑 API Keys</h2>
            <div class="space-y-4">
                <div>
                    <label class="block text-sm font-medium text-tr-muted mb-1">API Key</label>
                    <div class="flex items-center space-x-2">
                        <input type="text" value="{{ $device->api_key }}" readonly
                               class="flex-1 px-3 py-2 border border-tr-field rounded-lg text-sm font-mono text-tr-ink bg-tr-sunken">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-tr-muted mb-1">Secret Key</label>
                    <div class="flex items-center space-x-2">
                        <input type="text" value="{{ $device->secret_key }}" readonly
                               class="flex-1 px-3 py-2 border border-tr-field rounded-lg text-sm font-mono text-tr-ink bg-tr-sunken">
                    </div>
                </div>

                <div class="rounded-lg p-3 bg-tr-warning-soft">
                    <p class="text-xs text-tr-warning">
                        ⚠️ นำ API Key และ Secret Key ไปตั้งค่าในแอพ Android SMS Checker
                        <br>ห้ามเปิดเผย Secret Key ให้บุคคลอื่น
                    </p>
                </div>

                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('admin.smschecker.device-qr', $device) }}"
                       class="px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition text-sm inline-block bg-tr-primary text-tr-on-primary">
                        📲 QR Code ตั้งค่า
                    </a>

                    <form method="POST" action="{{ route('admin.smschecker.device-regenerate', $device) }}"
                          onsubmit="return confirm('ต้องการสร้าง API Key ใหม่หรือไม่? Key เก่าจะใช้งานไม่ได้อีก')">
                        @csrf
                        <button type="submit"
                                class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm bg-tr-warning-fill">
                            🔄 สร้าง Key ใหม่
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- การจัดการ --}}
    <div class="rounded-xl p-6 bg-tr-surface">
        <h2 class="text-lg font-semibold text-tr-ink mb-4">⚙️ จัดการอุปกรณ์</h2>
        <div class="flex flex-wrap gap-3">
            @if($device->status !== 'active')
            <form method="POST" action="{{ route('admin.smschecker.device-toggle', $device) }}">
                @csrf
                <input type="hidden" name="status" value="active">
                <button type="submit" class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm bg-tr-success-fill">
                    🟢 เปิดใช้งาน
                </button>
            </form>
            @endif

            @if($device->status !== 'inactive')
            <form method="POST" action="{{ route('admin.smschecker.device-toggle', $device) }}">
                @csrf
                <input type="hidden" name="status" value="inactive">
                <button type="submit" class="px-4 py-2 rounded-lg hover:bg-tr-sunken transition text-sm bg-tr-surface border border-tr-border text-tr-ink">
                    ⚪ ปิดใช้งาน
                </button>
            </form>
            @endif

            @if($device->status !== 'blocked')
            <form method="POST" action="{{ route('admin.smschecker.device-toggle', $device) }}">
                @csrf
                <input type="hidden" name="status" value="blocked">
                <button type="submit" class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm bg-tr-danger-fill">
                    🔴 บล็อก
                </button>
            </form>
            @endif

            <form method="POST" action="{{ route('admin.smschecker.device-destroy', $device) }}"
                  onsubmit="return confirm('ต้องการลบอุปกรณ์นี้หรือไม่? การกระทำนี้ไม่สามารถย้อนกลับได้')">
                @csrf
                @method('DELETE')
                <button type="submit" class="px-4 py-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition text-sm bg-tr-danger-soft">
                    🗑️ ลบอุปกรณ์
                </button>
            </form>
        </div>
    </div>

    {{-- ประวัติ SMS --}}
    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <div class="px-6 py-4 border-b border-tr-border">
            <h2 class="text-lg font-semibold text-tr-ink">📨 ประวัติ SMS Notifications</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">เวลา</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ธนาคาร</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ประเภท</th>
                        <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จำนวนเงิน</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ผู้ส่ง/ผู้รับ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Reference</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($notifications as $notification)
                    <tr class="hover:bg-tr-sunken transition">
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
                            {{ $notification->sender_or_receiver ?? '-' }}
                        </td>
                        <td class="px-6 py-4 text-sm font-mono text-tr-muted">
                            {{ $notification->reference_number ?? '-' }}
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
                            @endswitch
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-tr-muted">
                            📭 ยังไม่มี SMS notifications จากอุปกรณ์นี้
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
