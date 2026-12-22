@extends('layouts.admin-royal')

@section('title', 'จัดการอุปกรณ์ SMS Checker')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการอุปกรณ์ SMS Checker" icon="fa-mobile-screen" sub="อุปกรณ์ Android ที่ลงทะเบียนในระบบ" :back="route('admin.smschecker.index')" class="!mb-0">
        <a href="{{ route('admin.smschecker.device-create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มอุปกรณ์ใหม่</a>
    </x-royal.page-header>

    <section class="tr-card">
        <form method="GET" action="{{ route('admin.smschecker.devices') }}" class="tr-filter grid-cols-1 md:grid-cols-[2fr_1fr_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" class="tr-input" placeholder="ชื่ออุปกรณ์ หรือ Device ID">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') === 'active')>ใช้งาน</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>ปิดใช้งาน</option>
                    <option value="blocked" @selected(request('status') === 'blocked')>บล็อก</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <a href="{{ route('admin.smschecker.devices') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="อุปกรณ์" icon="fa-list" :hint="number_format($devices->total()).' เครื่อง'" flush>
        @if($devices->isEmpty())
            <x-royal.empty icon="fa-mobile-screen" title="ไม่พบอุปกรณ์" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>อุปกรณ์</th><th>Device ID</th><th>เจ้าของ</th><th>สถานะ</th><th class="num">SMS</th><th>ใช้งานล่าสุด</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($devices as $device)
                        <tr>
                            <td data-label="อุปกรณ์"><span><b>{{ $device->device_name ?? 'ไม่มีชื่อ' }}</b><span class="sub">{{ $device->platform }} {{ $device->app_version ? "v{$device->app_version}" : '' }}</span></span></td>
                            <td data-label="Device ID"><span class="tr-code">{{ $device->device_id }}</span></td>
                            <td data-label="เจ้าของ">{{ $device->user ? ($device->user->name ?? 'User #'.$device->user_id) : '-' }}</td>
                            <td data-label="สถานะ">@include('admin.smschecker._device-status', ['d' => $device])</td>
                            <td data-label="SMS" class="num">{{ number_format($device->notifications_count) }}</td>
                            <td data-label="ใช้งานล่าสุด">{{ $device->last_active_at ? $device->last_active_at->diffForHumans() : 'ไม่เคย' }}</td>
                            <td class="act"><a href="{{ route('admin.smschecker.device-show', $device) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูรายละเอียด</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>

    {{ $devices->links('components.royal.pagination') }}
</div>
@endsection
