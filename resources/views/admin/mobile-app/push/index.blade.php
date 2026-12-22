@extends('layouts.admin-royal')

@section('title', 'Push Notifications')

@section('content')
<x-royal.page-header title="Push Notifications" icon="fa-bullhorn" sub="ส่งข้อความถึงผู้ใช้แอปมือถือ" :back="route('admin.mobile-app.index')">
    <a href="{{ route('admin.mobile-app.push.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> ส่ง Push ใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ทั้งหมด" :value="number_format($stats['total'])" icon="fa-bell" />
        <x-royal.kpi label="ส่งแล้ว" :value="number_format($stats['sent'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="รอส่ง / ตั้งเวลาไว้" :value="number_format($stats['pending'])" icon="fa-clock" tone="warning" />
        <x-royal.kpi label="ล้มเหลว" :value="number_format($stats['failed'])" icon="fa-circle-xmark" tone="danger" />
    </div>

    <x-royal.card title="รายการที่ส่ง" icon="fa-list" flush>
        @if($notifications->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ข้อความ</th><th>ส่งถึง</th><th>สถานะ</th><th>ผลลัพธ์</th><th>วันที่</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($notifications as $notification)
                            <tr>
                                <td data-label="ข้อความ"><span><b>{{ $notification->title }}</b><span class="sub">{{ Str::limit($notification->body, 80) }}</span></span></td>
                                <td data-label="ส่งถึง">
                                    <span class="tr-pill"><i class="{{ ['ios' => 'fab fa-apple', 'android' => 'fab fa-android'][$notification->target_platform] ?? 'fas fa-mobile-screen' }}" aria-hidden="true"></i>{{ $notification->target_platform === 'all' ? 'ทุกเครื่อง' : strtoupper($notification->target_platform) }}</span>
                                </td>
                                <td data-label="สถานะ">
                                    <x-royal.status :value="$notification->status"
                                        :tone="['sent' => 'success', 'failed' => 'danger', 'scheduled' => 'info', 'pending' => 'warning'][$notification->status] ?? 'neutral'"
                                        :icon="['sent' => 'fa-circle-check', 'failed' => 'fa-circle-xmark', 'scheduled' => 'fa-calendar', 'pending' => 'fa-clock'][$notification->status] ?? null"
                                        :label="$notification->status_text" />
                                </td>
                                <td data-label="ผลลัพธ์">
                                    @if($notification->status === 'sent')
                                        <span>
                                            <span class="text-tr-success"><i class="fas fa-check" aria-hidden="true"></i> สำเร็จ {{ number_format($notification->success_count) }}</span>
                                            @if($notification->failure_count > 0)
                                                <span class="text-tr-danger ml-2"><i class="fas fa-xmark" aria-hidden="true"></i> พลาด {{ number_format($notification->failure_count) }}</span>
                                            @endif
                                        </span>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td data-label="วันที่">{{ ($notification->sent_at ?? $notification->scheduled_at ?? $notification->created_at)->format('d/m/Y H:i') }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.mobile-app.push.show', $notification->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($notifications->hasPages())
                <div class="p-4 border-t border-tr-border">{{ $notifications->links('components.royal.pagination') }}</div>
            @endif
        @else
            <x-royal.empty icon="fa-bell" title="ยังไม่มี Push Notification" />
        @endif
    </x-royal.card>
</div>
@endsection
