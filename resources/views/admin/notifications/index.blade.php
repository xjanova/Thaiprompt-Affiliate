@extends('layouts.admin-royal')

@section('title', 'จัดการการแจ้งเตือน')

@section('content')
<x-royal.page-header title="จัดการการแจ้งเตือน" icon="fa-bell" sub="ส่งและจัดการการแจ้งเตือนให้กับสมาชิก">
    <a href="{{ route('admin.notification-templates.index') }}" class="tr-btn"><i class="fas fa-file-lines" aria-hidden="true"></i> เทมเพลต</a>
    <a href="{{ route('admin.notifications.statistics') }}" class="tr-btn"><i class="fas fa-chart-simple" aria-hidden="true"></i> ดูสถิติ</a>
    <a href="{{ route('admin.notifications.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> ส่งการแจ้งเตือนใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.card>
        <form method="GET" action="{{ route('admin.notifications.index') }}" class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select w-full">
                    <option value="">ทั้งหมด</option>
                    @foreach(['system' => 'ระบบ', 'announcement' => 'ประกาศ', 'alert' => 'แจ้งเตือน', 'wallet' => 'กระเป๋าเงิน', 'withdrawal' => 'ถอนเงิน', 'commission' => 'คอมมิชชั่น'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-priority">ระดับความสำคัญ</label>
                <select id="f-priority" name="priority" class="tr-select w-full">
                    <option value="">ทั้งหมด</option>
                    @foreach(['low' => 'ต่ำ', 'normal' => 'ปกติ', 'high' => 'สูง', 'urgent' => 'เร่งด่วน'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('priority') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-broadcast">ประเภทการส่ง</label>
                <select id="f-broadcast" name="is_broadcast" class="tr-select w-full">
                    <option value="">ทั้งหมด</option>
                    <option value="1" @selected(request('is_broadcast') === '1')>ประกาศทั่วไป</option>
                    <option value="0" @selected(request('is_broadcast') === '0')>รายบุคคล</option>
                </select>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </x-royal.card>

    <x-royal.card flush>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>หัวข้อ</th><th>ผู้รับ</th><th>ประเภท</th><th>ความสำคัญ</th><th>สถานะ</th><th>วันที่สร้าง</th><th class="num">จัดการ</th></tr></thead>
                <tbody>
                    @forelse($notifications as $notification)
                        @php
                            // การส่งแบบเลือกคนเองก็ตั้ง is_broadcast ไว้ด้วย — แยกด้วยธง targeted
                            $toEveryone = $notification->is_broadcast && empty($notification->data['targeted']);
                        @endphp
                        <tr>
                            <td data-label="หัวข้อ">
                                <span class="flex items-center gap-3">
                                    @include('admin.notifications._type-icon', ['type' => $notification->type])
                                    <span class="min-w-0"><strong class="block">{{ $notification->title }}</strong><span class="sub">{{ Str::limit($notification->message, 60) }}</span></span>
                                </span>
                            </td>
                            <td data-label="ผู้รับ">
                                <span class="block">{{ $notification->user->name ?? '—' }}@if($toEveryone)<span class="sub">ประกาศทั่วไป</span>@endif</span>
                            </td>
                            <td data-label="ประเภท">{{ $notification->type_label }}</td>
                            <td data-label="ความสำคัญ">@include('admin.notifications._priority', ['priority' => $notification->priority, 'label' => $notification->priority_label])</td>
                            <td data-label="สถานะ">
                                <span class="flex flex-wrap gap-1">
                                    @if($notification->is_scheduled && ! $notification->is_sent)
                                        <span class="tr-pill is-info"><i class="fas fa-clock" aria-hidden="true"></i>รอส่งตามเวลา</span>
                                    @elseif($notification->is_read)
                                        <span class="tr-pill is-success"><i class="fas fa-circle-check" aria-hidden="true"></i>อ่านแล้ว</span>
                                    @else
                                        <span class="tr-pill"><i class="fas fa-circle" aria-hidden="true"></i>ยังไม่อ่าน</span>
                                    @endif
                                    @if($notification->show_immediately)<span class="tr-pill is-warning"><i class="fas fa-bolt" aria-hidden="true"></i>แสดงทันที</span>@endif
                                </span>
                            </td>
                            <td data-label="วันที่สร้าง">{{ $notification->created_at->format('d/m/Y H:i') }}</td>
                            <td data-label="จัดการ" class="num">
                                <span class="inline-flex gap-2">
                                    <a href="{{ route('admin.notifications.show', $notification->id) }}" class="tr-btn tr-btn-sm">ดู</a>
                                    {{-- ใช้ bulk-delete: DELETE /notifications/{id} ถูก route ของกระดิ่งส่วนตัวรับไปก่อน (ลบของคนอื่นไม่ได้) --}}
                                    <form action="{{ route('admin.notifications.bulk-delete') }}" method="POST"
                                          data-confirm="ต้องการลบการแจ้งเตือนนี้?" data-confirm-tone="danger">
                                        @csrf
                                        <input type="hidden" name="notification_ids[]" value="{{ $notification->id }}">
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger">ลบ</button>
                                    </form>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ไม่มีการแจ้งเตือน" icon="fa-bell-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($notifications->hasPages())
            <div class="p-4">{{ $notifications->links('components.royal.pagination') }}</div>
        @endif
    </x-royal.card>
</div>
@endsection
