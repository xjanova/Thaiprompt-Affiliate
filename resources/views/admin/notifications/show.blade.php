@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการแจ้งเตือน')

@section('content')
<x-royal.page-header title="รายละเอียดการแจ้งเตือน" icon="fa-bell" :sub="'ข้อมูลการแจ้งเตือน #'.$notification->id" :back="route('admin.notifications.index')">
    {{-- ใช้ bulk-delete: DELETE /notifications/{id} ถูก route ของกระดิ่งส่วนตัวรับไปก่อน (ลบของคนอื่นไม่ได้) --}}
    <form action="{{ route('admin.notifications.bulk-delete') }}" method="POST"
          data-confirm="ต้องการลบการแจ้งเตือนนี้?" data-confirm-tone="danger">
        @csrf
        <input type="hidden" name="notification_ids[]" value="{{ $notification->id }}">
        <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-trash-can" aria-hidden="true"></i> ลบการแจ้งเตือน</button>
    </form>
</x-royal.page-header>

@php $toEveryone = $notification->is_broadcast && empty($notification->data['targeted']); @endphp

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        <x-royal.card title="ข้อความที่สมาชิกเห็น" icon="fa-message">
            <div class="flex items-start gap-4">
                <div class="text-3xl" aria-hidden="true">{{ preg_match('/^[\x20-\x7E]*$/', (string) $notification->icon) ? '' : $notification->icon }}</div>
                <div class="min-w-0 flex-1 space-y-3">
                    <h2 class="text-xl font-bold text-tr-ink">{{ $notification->title }}</h2>
                    <p class="text-tr-ink whitespace-pre-wrap">{{ $notification->message }}</p>
                    @if($notification->action_url && $notification->action_text)
                        <a href="{{ $notification->action_url }}" target="_blank" rel="noopener" class="tr-btn tr-btn-primary">
                            {{ $notification->action_text }} <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        </a>
                    @endif
                </div>
            </div>
        </x-royal.card>

        @if($notification->data && count($notification->data) > 0)
            <x-royal.card title="ข้อมูลเพิ่มเติม" icon="fa-code">
                <pre class="text-sm text-tr-ink bg-tr-sunken rounded-lg p-4 whitespace-pre-wrap break-all">{{ json_encode($notification->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            </x-royal.card>
        @endif
    </div>

    <div class="space-y-4 md:space-y-5">
        <x-royal.card title="รายละเอียด" icon="fa-circle-info">
            <div class="flex flex-wrap gap-2 mb-3">
                <span class="tr-pill is-info">{{ $notification->type_label }}</span>
                @include('admin.notifications._priority', ['priority' => $notification->priority, 'label' => $notification->priority_label])
                @if($toEveryone)<span class="tr-pill">ประกาศทั่วไป</span>@endif
                @if($notification->is_important)<span class="tr-pill is-warning">สำคัญ</span>@endif
                @if($notification->show_immediately)<span class="tr-pill is-warning">แสดงทันที</span>@endif
            </div>
            <dl class="tr-dl">
                <div><dt>ผู้รับ</dt><dd>{{ $notification->user->name ?? '—' }}</dd></div>
                @if($notification->user?->email)<div><dt>อีเมล</dt><dd class="break-all">{{ $notification->user->email }}</dd></div>@endif
                <div><dt>สถานะการอ่าน</dt><dd>{{ $notification->is_read ? 'อ่านแล้ว' : 'ยังไม่อ่าน' }}</dd></div>
                @if($notification->is_read && $notification->read_at)<div><dt>อ่านเมื่อ</dt><dd>{{ $notification->read_at->format('d/m/Y H:i') }}</dd></div>@endif
                <div><dt>วันที่สร้าง</dt><dd>{{ $notification->created_at->format('d/m/Y H:i') }}</dd></div>
                @if($notification->is_scheduled && $notification->scheduled_at)<div><dt>กำหนดส่ง</dt><dd>{{ $notification->scheduled_at->format('d/m/Y H:i') }}</dd></div>@endif
                @if($notification->shown_at)<div><dt>แสดงเมื่อ</dt><dd>{{ $notification->shown_at->format('d/m/Y H:i') }}</dd></div>@endif
                @if($notification->expires_at)<div><dt>หมดอายุเมื่อ</dt><dd>{{ $notification->expires_at->format('d/m/Y H:i') }}</dd></div>@endif
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection
