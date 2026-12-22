@extends('layouts.admin-royal')

@section('title', 'รายละเอียดอุปกรณ์ - ' . ($device->device_name ?? $device->device_id))

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$device->device_name ?? $device->device_id" icon="fa-mobile-screen" sub="รายละเอียดและสถิติของอุปกรณ์ SMS Checker" :back="route('admin.smschecker.devices')" class="!mb-0">
        @include('admin.smschecker._device-status', ['d' => $device])
        <a href="{{ route('admin.smschecker.device-qr', $device) }}" class="tr-btn tr-btn-primary"><i class="fas fa-qrcode" aria-hidden="true"></i> QR Code ตั้งค่า</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="SMS ทั้งหมด" :value="number_format($stats['total_notifications'])" icon="fa-envelope" />
        <x-royal.kpi label="จับคู่สำเร็จ" :value="number_format($stats['matched'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="รอจับคู่" :value="number_format($stats['pending'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="วันนี้" :value="number_format($stats['today'])" icon="fa-calendar" tone="info" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลอุปกรณ์" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>Device ID</dt><dd><span class="tr-code">{{ $device->device_id }}</span></dd></div>
                <div><dt>ชื่ออุปกรณ์</dt><dd>{{ $device->device_name ?? '-' }}</dd></div>
                <div><dt>แพลตฟอร์ม</dt><dd>{{ $device->platform ?? 'android' }}</dd></div>
                <div><dt>เวอร์ชันแอป</dt><dd>{{ $device->app_version ?? '-' }}</dd></div>
                <div><dt>เจ้าของ</dt><dd>{{ $device->user ? ($device->user->name ?? 'User #'.$device->user_id) : '-' }}</dd></div>
                <div><dt>IP ล่าสุด</dt><dd><span class="tr-code">{{ $device->ip_address ?? '-' }}</span></dd></div>
                <div><dt>ใช้งานล่าสุด</dt><dd>{{ $device->last_active_at ? $device->last_active_at->format('d/m/Y H:i:s') : 'ไม่เคย' }}</dd></div>
                <div><dt>สร้างเมื่อ</dt><dd>{{ $device->created_at->format('d/m/Y H:i:s') }}</dd></div>
                <div><dt>FCM Push</dt><dd>
                    @if($device->fcm_token)<x-royal.status tone="success" icon="fa-bell" label="พร้อม" />@else<x-royal.status tone="danger" icon="fa-bell-slash" label="ไม่มี token" />@endif
                </dd></div>
                @if($device->fcm_token)
                    <div><dt>FCM Token</dt><dd><span class="tr-code">{{ Str::limit($device->fcm_token, 30) }}</span></dd></div>
                @endif
                @if($device->fcm_token_updated_at)
                    <div><dt>Token อัปเดต</dt><dd>{{ $device->fcm_token_updated_at->format('d/m/Y H:i:s') }}</dd></div>
                @endif
            </dl>
            @if($device->fcm_token)
                <form action="{{ route('admin.smschecker.device-clear-fcm', $device) }}" method="POST" class="mt-3"
                      data-confirm="ลบ FCM Token? แอพจะลงทะเบียน token ใหม่เมื่อเปิดใช้งาน" data-confirm-ok="ลบ Token" data-confirm-tone="danger">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบ FCM Token (Reset)</button>
                </form>
            @endif
        </x-royal.card>

        <x-royal.card title="API Keys" icon="fa-key">
            <div class="space-y-4" x-data="{ showKeys: false }">
                <div>
                    <label class="tr-label" for="api_key">API Key</label>
                    <input id="api_key" :type="showKeys ? 'text' : 'password'" type="password" value="{{ $device->api_key }}" readonly autocomplete="off" class="tr-input tr-code">
                </div>
                <div>
                    <label class="tr-label" for="secret_key">Secret Key</label>
                    <input id="secret_key" :type="showKeys ? 'text' : 'password'" type="password" value="{{ $device->secret_key }}" readonly autocomplete="off" class="tr-input tr-code">
                </div>
                <button type="button" class="tr-btn tr-btn-sm" @click="showKeys = !showKeys"><i class="fas" :class="showKeys ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i> <span x-text="showKeys ? 'ซ่อนคีย์' : 'แสดงคีย์'">แสดงคีย์</span></button>
                <x-royal.alert tone="warning">นำ API Key และ Secret Key ไปตั้งค่าในแอป Android SMS Checker ห้ามเปิดเผย Secret Key ให้บุคคลอื่น</x-royal.alert>
                <form method="POST" action="{{ route('admin.smschecker.device-regenerate', $device) }}"
                      data-confirm="ต้องการสร้าง API Key ใหม่หรือไม่? Key เก่าจะใช้งานไม่ได้อีก" data-confirm-ok="สร้าง Key ใหม่" data-confirm-tone="danger">
                    @csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate" aria-hidden="true"></i> สร้าง Key ใหม่</button>
                </form>
            </div>
        </x-royal.card>

        <x-royal.card title="จัดการอุปกรณ์" icon="fa-gear">
            <div class="space-y-3">
                @foreach([['active', 'เปิดใช้งาน', 'fa-circle-check', 'tr-btn-success'], ['inactive', 'ปิดใช้งาน', 'fa-circle-pause', ''], ['blocked', 'บล็อก', 'fa-ban', 'tr-btn-danger']] as [$to, $text, $icon, $style])
                    @if($device->status !== $to)
                        <form method="POST" action="{{ route('admin.smschecker.device-toggle', $device) }}"
                              @if($to !== 'active') data-confirm="{{ $text }}อุปกรณ์นี้ใช่ไหม อุปกรณ์จะส่ง SMS เข้าระบบไม่ได้จนกว่าจะเปิดใช้งานอีกครั้ง" data-confirm-ok="{{ $text }}" data-confirm-tone="danger" @else data-once @endif>
                            @csrf
                            <input type="hidden" name="status" value="{{ $to }}">
                            <button type="submit" class="tr-btn tr-btn-block {{ $style }}"><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $text }}</button>
                        </form>
                    @endif
                @endforeach
                <form method="POST" action="{{ route('admin.smschecker.device-destroy', $device) }}"
                      data-confirm="ต้องการลบอุปกรณ์นี้หรือไม่? การกระทำนี้ไม่สามารถย้อนกลับได้" data-confirm-ok="ลบอุปกรณ์" data-confirm-tone="danger">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบอุปกรณ์</button>
                </form>
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="ประวัติ SMS ของอุปกรณ์นี้" icon="fa-envelope" flush>
        @if($notifications->isEmpty())
            <x-royal.empty icon="fa-envelope-open" title="ยังไม่มี SMS จากอุปกรณ์นี้" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>เวลา</th><th>ธนาคาร</th><th>ประเภท</th><th class="num">จำนวนเงิน</th><th>ผู้ส่ง/ผู้รับ</th><th>Reference</th><th>สถานะ</th></tr></thead>
                <tbody>
                    @foreach($notifications as $notification)
                        <tr>
                            <td data-label="เวลา">{{ $notification->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="ธนาคาร"><span><i class="fas fa-building-columns text-tr-gold-ink" aria-hidden="true"></i> {{ $notification->bank }}</span></td>
                            <td data-label="ประเภท">@include('admin.smschecker._sms-type', ['n' => $notification])</td>
                            <td data-label="จำนวนเงิน" class="num {{ $notification->type === 'credit' ? 'text-tr-success' : 'text-tr-danger' }}">{{ $notification->type === 'credit' ? '+' : '-' }}{{ number_format($notification->amount, 2) }}</td>
                            <td data-label="ผู้ส่ง/ผู้รับ">{{ $notification->sender_or_receiver ?: '-' }}</td>
                            <td data-label="Reference"><span class="tr-code">{{ $notification->reference_number ?: '-' }}</span></td>
                            <td data-label="สถานะ">@include('admin.smschecker._sms-status', ['n' => $notification])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>

    {{ $notifications->links('components.royal.pagination') }}
</div>
@endsection
