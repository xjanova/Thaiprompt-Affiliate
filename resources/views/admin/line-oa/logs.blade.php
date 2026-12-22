@extends('layouts.admin-royal')

@section('title', 'ประวัติการใช้งาน LINE')

@section('content')
@php
    $actions = [
        'login' => ['Login', 'info', 'fa-right-to-bracket'],
        'register' => ['สมัครสมาชิก', 'success', 'fa-user-plus'],
        'register_initiated' => ['เริ่มสมัคร', 'warning', 'fa-clock'],
        'link' => ['เชื่อมบัญชี', 'success', 'fa-link'],
        'unlink' => ['ยกเลิกการเชื่อม', 'danger', 'fa-link-slash'],
    ];
@endphp
<div class="space-y-4 md:space-y-5" x-data="{ meta: null }" @keydown.escape.window="meta = null">
    <x-royal.page-header title="ประวัติการใช้งาน LINE" icon="fa-clock-rotate-left" sub="การล็อกอิน สมัคร และเชื่อมต่อบัญชี LINE" :back="route('admin.line-oa.index')" />

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ล็อกอินทั้งหมด" :value="number_format(\App\Models\LineLoginLog::where('action', 'login')->count())" icon="fa-right-to-bracket" tone="info" />
        <x-royal.kpi label="สมัครทั้งหมด" :value="number_format(\App\Models\LineLoginLog::where('action', 'register')->count())" icon="fa-user-plus" tone="success" />
        <x-royal.kpi label="บัญชีที่เชื่อม LINE" :value="number_format(\App\Models\User::whereNotNull('line_user_id')->count())" icon="fa-link" />
        <x-royal.kpi label="วันนี้" :value="number_format(\App\Models\LineLoginLog::whereDate('created_at', today())->count())" icon="fa-calendar-day" tone="warning" />
    </div>

    <form method="GET" action="{{ route('admin.line-oa.logs') }}" class="tr-card p-4 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[14rem]">
            <label for="search" class="tr-label">ค้นหา</label>
            <input type="search" name="search" id="search" value="{{ request('search') }}" class="tr-input" placeholder="ชื่อ, อีเมล, LINE User ID">
        </div>
        <div class="w-full sm:w-56">
            <label for="action" class="tr-label">ประเภทการกระทำ</label>
            <select name="action" id="action" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach($actions as $value => [$label])
                    <option value="{{ $value }}" @selected(request('action') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
        <a href="{{ route('admin.line-oa.logs') }}" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> ล้าง</a>
    </form>

    <section class="tr-card">
        @if($logs->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>เวลา</th><th>ผู้ใช้</th><th>LINE User ID</th><th>การกระทำ</th><th>IP Address</th><th class="act">รายละเอียด</th></tr></thead>
                    <tbody>
                        @foreach($logs as $log)
                            @php([$label, $tone, $icon] = $actions[$log->action] ?? [$log->action, 'muted', 'fa-circle'])
                            <tr>
                                <td data-label="เวลา">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                                <td data-label="ผู้ใช้">@if($log->user)<span><b>{{ $log->user->name }}</b><span class="sub break-all">{{ $log->user->email }}</span></span>@else — @endif</td>
                                <td data-label="LINE ID"><span class="tr-code break-all">{{ $log->line_user_id }}</span></td>
                                <td data-label="การกระทำ"><x-royal.status :tone="$tone" :icon="$icon" :label="$label" /></td>
                                <td data-label="IP">{{ $log->ip_address ?? '—' }}</td>
                                <td class="act">
                                    @if($log->metadata)
                                        <button type="button" class="tr-btn tr-btn-sm" @click="meta = @js($log->metadata)"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</button>
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-clock-rotate-left" title="ไม่พบข้อมูล" text="ยังไม่มีประวัติการใช้งาน LINE" />
        @endif
    </section>

    {{ $logs->links('components.royal.pagination') }}

    <div class="tr-modal" x-show="meta" x-cloak x-transition.opacity @click.self="meta = null">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="meta-title">
            <div class="tr-modal-h"><i class="fas fa-circle-info" aria-hidden="true"></i><h2 id="meta-title">รายละเอียดเพิ่มเติม</h2></div>
            <div class="tr-modal-b"><pre class="tr-code bg-tr-sunken rounded-xl p-3 overflow-auto max-h-96 whitespace-pre-wrap break-all m-0" x-text="JSON.stringify(meta, null, 2)"></pre></div>
            <div class="tr-modal-f"><button type="button" class="tr-btn" @click="meta = null">ปิด</button></div>
        </div>
    </div>
</div>
@endsection
