@extends('layouts.admin-v3')

@section('title', 'Email Logs')

@section('content')
<div class="space-y-6">
    <!-- Header with Filters -->
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink">📝 ประวัติการส่งอีเมล</h1>
            <p class="mt-1 text-sm text-tr-muted">ตรวจสอบและติดตามสถานะการส่งอีเมล</p>
        </div>
    </div>

    <!-- Filters -->
    <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form method="GET" action="{{ route('admin.email.logs') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4">
            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">สถานะ</label>
                <select name="status" class="w-full rounded-md border-tr-field">
                    <option value="">ทั้งหมด</option>
                    <option value="sent" {{ request('status') === 'sent' ? 'selected' : '' }}>ส่งแล้ว</option>
                    <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>ล้มเหลว</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>รอส่ง</option>
                    <option value="bounced" {{ request('status') === 'bounced' ? 'selected' : '' }}>Bounced</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">Provider</label>
                <select name="provider" class="w-full rounded-md border-tr-field">
                    <option value="">ทั้งหมด</option>
                    <option value="gmail_api" {{ request('provider') === 'gmail_api' ? 'selected' : '' }}>Gmail API</option>
                    <option value="gmail_smtp" {{ request('provider') === 'gmail_smtp' ? 'selected' : '' }}>Gmail SMTP</option>
                    <option value="smtp" {{ request('provider') === 'smtp' ? 'selected' : '' }}>SMTP</option>
                </select>
            </div>

            <div>
                <label class="block text-sm font-medium text-tr-ink mb-2">ค้นหา</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="อีเมล, เรื่อง..." class="w-full rounded-md border-tr-field">
            </div>

            <div class="flex items-end">
                <button type="submit" class="w-full px-4 py-2 rounded-md hover:bg-tr-primary-hover bg-tr-primary text-tr-on-primary">
                    กรอง
                </button>
            </div>
        </form>
    </div>

    <!-- Logs Table -->
    <div class="overflow-hidden tr-card" border border-white/20 dark:border-white/10>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="dark:bg-gray-800/50/50 bg-tr-sunken">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ถึง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เรื่อง</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Provider</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">สถานะ</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">ความพยายาม</th>
                        <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">เวลา</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line tr-card">
                    @forelse($logs as $log)
                        <tr class="hover:bg-tr-sunken dark:bg-gray-800/50/50">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                                {{ $log->to_email }}
                                @if($log->user)
                                    <br><span class="text-xs text-tr-muted">{{ $log->user->name }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 text-sm text-tr-ink">
                                {{ Str::limit($log->subject, 50) }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                {{ $log->provider }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if($log->status === 'sent')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-success bg-tr-success-soft">✅ ส่งแล้ว</span>
                                @elseif($log->status === 'failed')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-danger bg-tr-danger-soft">❌ ล้มเหลว</span>
                                @elseif($log->status === 'bounced')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-warning bg-tr-warning-soft">📭 Bounced</span>
                                @elseif($log->status === 'opened')
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-info bg-tr-info-soft">👁️ เปิดแล้ว</span>
                                @else
                                    <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full text-tr-warning bg-tr-warning-soft">⏳ {{ $log->status }}</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                {{ $log->retry_count }} / 3
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                {{ $log->created_at->format('d/m/Y H:i') }}
                                <br><span class="text-xs">{{ $log->created_at->diffForHumans() }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-sm text-tr-muted">
                                ไม่พบประวัติการส่งอีเมล
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        @if($logs->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $logs->links('components.royal.pagination') }}
            </div>
        @endif
    </div>
</div>
@endsection
