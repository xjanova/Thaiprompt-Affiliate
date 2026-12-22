@extends('layouts.admin-royal')

@section('title', 'SMS Payment Checker')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="SMS Payment Checker" icon="fa-comment-sms" sub="ระบบตรวจสอบการชำระเงินผ่าน SMS อัตโนมัติ" class="!mb-0">
        <a href="{{ route('admin.smschecker.pending-orders') }}" class="tr-btn"><i class="fas fa-clock" aria-hidden="true"></i> รอตรวจสอบ</a>
        <a href="{{ route('admin.smschecker.settings') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
        <a href="{{ route('admin.smschecker.device-create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มอุปกรณ์ใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="อุปกรณ์ทั้งหมด" :value="number_format($deviceStats['total'])" icon="fa-mobile-screen" :href="route('admin.smschecker.devices')"
                     :note="'ใช้งาน '.$deviceStats['active'].' · ปิด '.$deviceStats['inactive'].' · บล็อก '.$deviceStats['blocked']" />
        <x-royal.kpi label="SMS วันนี้" :value="number_format($notificationStats['today'])" icon="fa-envelope" tone="info" :href="route('admin.smschecker.notifications')"
                     :note="'ทั้งหมด '.number_format($notificationStats['total']).' รายการ'" />
        <x-royal.kpi label="จับคู่สำเร็จ" :value="number_format($notificationStats['matched'])" icon="fa-circle-check" tone="success"
                     :note="'รอจับคู่ '.number_format($notificationStats['pending']).' รายการ'" />
        <x-royal.kpi label="ยอดเฉพาะที่จองอยู่" :value="number_format($amountStats['active'])" icon="fa-coins"
                     :note="'ใช้แล้ว '.number_format($amountStats['used']).' · หมดอายุ '.number_format($amountStats['expired'])" />
    </div>

    <x-royal.card title="อุปกรณ์ที่ใช้งานล่าสุด" icon="fa-mobile-screen" flush>
        <x-slot:actions><a href="{{ route('admin.smschecker.devices') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a></x-slot:actions>
        @if($recentDevices->isEmpty())
            <x-royal.empty icon="fa-mobile-screen" title="ยังไม่มีอุปกรณ์ที่ใช้งาน" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>อุปกรณ์</th><th>Device ID</th><th>สถานะ</th><th>ใช้งานล่าสุด</th></tr></thead>
                <tbody>
                    @foreach($recentDevices as $device)
                        <tr>
                            <td data-label="อุปกรณ์"><a href="{{ route('admin.smschecker.device-show', $device) }}" class="tr-link">{{ $device->device_name ?? 'ไม่มีชื่อ' }}</a></td>
                            <td data-label="Device ID"><span class="tr-code">{{ $device->device_id }}</span></td>
                            <td data-label="สถานะ">@include('admin.smschecker._device-status', ['d' => $device])</td>
                            <td data-label="ใช้งานล่าสุด">{{ $device->last_active_at ? $device->last_active_at->diffForHumans() : 'ไม่เคย' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>

    <x-royal.card title="SMS ล่าสุด" icon="fa-envelope" flush>
        <x-slot:actions><a href="{{ route('admin.smschecker.notifications') }}" class="tr-btn tr-btn-sm">ดูทั้งหมด</a></x-slot:actions>
        @if($recentNotifications->isEmpty())
            <x-royal.empty icon="fa-envelope-open" title="ยังไม่มี SMS" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>เวลา</th><th>ธนาคาร</th><th>ประเภท</th><th class="num">จำนวนเงิน (บาท)</th><th>สถานะ</th></tr></thead>
                <tbody>
                    @foreach($recentNotifications as $notification)
                        <tr>
                            <td data-label="เวลา">{{ $notification->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="ธนาคาร"><span><i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i> {{ $notification->bank }}</span></td>
                            <td data-label="ประเภท">@include('admin.smschecker._sms-type', ['n' => $notification])</td>
                            <td data-label="จำนวนเงิน (บาท)" class="num {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">{{ $notification->type === 'credit' ? '+' : '-' }}{{ number_format($notification->amount, 2) }}</td>
                            <td data-label="สถานะ">@include('admin.smschecker._sms-status', ['n' => $notification])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>
</div>
@endsection
