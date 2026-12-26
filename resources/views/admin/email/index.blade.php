@extends('layouts.admin-royal')

@section('title', 'ระบบส่งอีเมล')

@section('content')
<x-royal.page-header title="ระบบส่งอีเมล" icon="fa-envelope" sub="ส่งอีเมลหลายผู้ให้บริการ · สถิติ 30 วันล่าสุด">
    <a href="{{ route('admin.email.providers') }}" class="tr-btn"><i class="fas fa-plug" aria-hidden="true"></i> ผู้ให้บริการ</a>
    <a href="{{ route('admin.email.templates.index') }}" class="tr-btn"><i class="fas fa-file-lines" aria-hidden="true"></i> เทมเพลต</a>
</x-royal.page-header>

@php $successRate = $stats['total'] > 0 ? ($stats['sent'] / $stats['total']) * 100 : 0; @endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ส่งทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-envelope'],
        ['label' => 'ส่งสำเร็จ', 'value' => number_format($stats['sent']), 'icon' => 'fa-circle-check', 'note' => number_format($successRate, 1).'%', 'tone' => 'success'],
        ['label' => 'ล้มเหลว', 'value' => number_format($stats['failed']), 'icon' => 'fa-circle-xmark', 'tone' => 'danger'],
        ['label' => 'รอส่ง', 'value' => number_format($stats['pending']), 'icon' => 'fa-hourglass-half', 'tone' => 'warning'],
    ]" />

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ผู้ให้บริการอีเมล" icon="fa-server" class="xl:col-span-2" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ชื่อ</th><th>ประเภท</th><th>สถานะ</th><th class="num">ส่งวันนี้</th><th class="num">จัดการ</th></tr></thead>
                    <tbody>
                        @forelse($providers as $provider)
                            <tr>
                                <td data-label="ชื่อ"><strong>{{ $provider->display_name }}</strong></td>
                                <td data-label="ประเภท">{{ $provider->type === 'api' ? 'API' : 'SMTP' }} · ลำดับ {{ $provider->priority }}</td>
                                <td data-label="สถานะ"><x-royal.status :value="$provider->is_active ? 'active' : 'inactive'" /></td>
                                <td data-label="ส่งวันนี้" class="num">{{ $provider->daily_limit ? $provider->sent_today.' / '.$provider->daily_limit : $provider->sent_today }}</td>
                                <td data-label="จัดการ" class="num">@can('manage-login-security')<a href="{{ route('admin.email.providers.edit', $provider) }}" class="tr-btn tr-btn-sm">แก้ไข</a>@else<span class="tr-hint" title="{{ \App\Policies\SystemSecurityPolicy::LOGIN_SECURITY_DENIED_MESSAGE }}"><i class="fas fa-lock" aria-hidden="true"></i> เฉพาะ Super Admin</span>@endcan</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="full">
                                    <x-royal.empty title="ยังไม่มีผู้ให้บริการอีเมล">
                                        @can('manage-login-security')
                                            <a href="{{ route('admin.email.providers.create') }}" class="tr-btn tr-btn-primary">เพิ่มผู้ให้บริการแรก</a>
                                        @endcan
                                    </x-royal.empty>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-royal.card>

        <x-royal.card title="ส่งอีเมลทดสอบ" icon="fa-paper-plane">
            <form x-data="testMail()" @submit.prevent="send()" class="space-y-3">
                <label class="tr-label" for="test-to">อีเมลปลายทาง</label>
                <input id="test-to" type="email" class="tr-input w-full" x-model="to" required>
                <button type="submit" class="tr-btn tr-btn-primary w-full" :disabled="busy">
                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-paper-plane'" aria-hidden="true"></i> ส่งอีเมลทดสอบ
                </button>
            </form>
        </x-royal.card>
    </div>

    <x-royal.card title="ประวัติการส่งล่าสุด" icon="fa-clock-rotate-left" flush>
        <x-slot:actions>
            <a href="{{ route('admin.email.logs') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a>
        </x-slot:actions>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ถึง</th><th>เรื่อง</th><th>ผู้ให้บริการ</th><th>สถานะ</th><th>เวลา</th></tr></thead>
                <tbody>
                    @forelse($recentLogs as $log)
                        <tr>
                            <td data-label="ถึง"><a href="{{ route('admin.email.logs.show', $log) }}" class="break-all underline">{{ $log->to_email }}</a></td>
                            <td data-label="เรื่อง">{{ Str::limit($log->subject, 50) }}</td>
                            <td data-label="ผู้ให้บริการ">{{ $log->provider }}</td>
                            <td data-label="สถานะ">@include('admin.email._log-status', ['status' => $log->status])</td>
                            <td data-label="เวลา">{{ $log->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ยังไม่มีประวัติการส่งอีเมล" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
function testMail() {
    return {
        to: '', busy: false,
        async send() {
            if (this.busy || !this.to) return;
            this.busy = true;
            const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
            try {
                const res = await fetch(@js(route('admin.email.test')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ to: this.to }),
                });
                const data = await res.json();
                if (data.success) say('success', 'ส่งอีเมลทดสอบสำเร็จ');
                else say('error', 'ส่งไม่สำเร็จ: ' + (data.error || data.message || 'ไม่ทราบสาเหตุ'));
            } catch (e) {
                say('error', 'ส่งไม่สำเร็จ กรุณาลองใหม่');
            } finally {
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
