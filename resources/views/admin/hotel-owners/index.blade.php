@extends('layouts.admin-royal')

@section('title', 'จัดการเจ้าของโรงแรม')

@section('content')
<x-royal.page-header title="จัดการเจ้าของโรงแรม" icon="fa-user-tie" sub="ระบบจัดการเจ้าของและผู้ดูแลโรงแรม">
    <a href="{{ route('admin.hotel-owners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเจ้าของโรงแรมใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

<x-royal.stats :items="[
    ['label' => 'เจ้าของโรงแรมทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-users'],
    ['label' => 'ใช้งานปกติ', 'value' => number_format($stats['active']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ['label' => 'ถูกบล็อก', 'value' => number_format($stats['blocked']), 'icon' => 'fa-ban', 'tone' => 'danger'],
    ['label' => 'มีโรงแรมดูแล', 'value' => number_format($stats['with_hotel']), 'icon' => 'fa-hotel', 'tone' => 'info'],
]" />

<section class="tr-card">
    <x-royal.tabs label="สถานะเจ้าของโรงแรม" :items="[
        ['label' => 'ทั้งหมด', 'href' => route('admin.hotel-owners.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'], 'icon' => 'fa-list'],
        ['label' => 'ใช้งานปกติ', 'href' => route('admin.hotel-owners.index', ['status' => 'active']), 'active' => request('status') === 'active', 'count' => $stats['active'], 'icon' => 'fa-circle-check'],
        ['label' => 'ถูกบล็อก', 'href' => route('admin.hotel-owners.index', ['status' => 'blocked']), 'active' => request('status') === 'blocked', 'count' => $stats['blocked'], 'icon' => 'fa-ban'],
        ['label' => 'ยืนยันอีเมลแล้ว', 'href' => route('admin.hotel-owners.index', ['status' => 'verified']), 'active' => request('status') === 'verified', 'icon' => 'fa-envelope-circle-check'],
        ['label' => 'ยังไม่ยืนยันอีเมล', 'href' => route('admin.hotel-owners.index', ['status' => 'unverified']), 'active' => request('status') === 'unverified', 'icon' => 'fa-envelope'],
    ]" />
    <x-royal.toolbar :action="route('admin.hotel-owners.index')" search="search" placeholder="ค้นหาชื่อ อีเมล เบอร์โทร" :keep="['status']" />
    @if($hotelOwners->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>เจ้าของโรงแรม</th><th>ติดต่อ</th><th>โรงแรมที่ดูแล</th><th>สถิติ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($hotelOwners as $owner)
                        <tr>
                            <td data-label="เจ้าของโรงแรม">
                                <div class="flex items-center gap-3">
                                    <span class="flex-none w-10 h-10 rounded-full flex items-center justify-center font-bold text-tr-gold-ink bg-tr-raised border border-tr-gold-line" aria-hidden="true">{{ mb_strtoupper(mb_substr($owner->name, 0, 1)) }}</span>
                                    <span><b class="block">{{ $owner->name }}</b><span class="sub">ID: {{ $owner->id }}</span></span>
                                </div>
                            </td>
                            <td data-label="ติดต่อ"><span>{{ $owner->email }}@if($owner->phone)<span class="sub">{{ $owner->phone }}</span>@endif</span></td>
                            <td data-label="โรงแรมที่ดูแล">
                                @if($owner->managedHotel)
                                    <span><b>{{ $owner->managedHotel->name }}</b><span class="sub">{{ $owner->managedHotel->city }}</span></span>
                                @else
                                    <span class="text-tr-muted">ยังไม่มีโรงแรม</span>
                                @endif
                            </td>
                            <td data-label="สถิติ">
                                @if($owner->statistics)
                                    <span>
                                        <span class="sub">การจอง: {{ number_format($owner->statistics['total_bookings']) }}</span>
                                        <span class="sub">รายได้: ฿{{ number_format($owner->statistics['total_revenue'], 2) }}</span>
                                        <span class="sub">คะแนน: <i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> {{ $owner->statistics['average_rating'] }}</span>
                                    </span>
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td data-label="สถานะ">
                                <x-royal.status :value="$owner->blocked_at ? 'suspended' : 'active'" :label="$owner->blocked_at ? 'ถูกบล็อก' : 'ใช้งานปกติ'" />
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.hotel-owners.show', $owner->id) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                @can('update', $owner)
                                    <a href="{{ route('admin.hotel-owners.edit', $owner->id) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                @else
                                    <span class="tr-hint" title="{{ \App\Policies\UserPolicy::STAFF_DENIED_MESSAGE }}"><i class="fas fa-lock" aria-hidden="true"></i> เฉพาะ Super Admin</span>
                                @endcan
                                @if(! $owner->managedHotel && ! $owner->is_super_admin && Gate::allows('delete', $owner))
                                    <form method="POST" action="{{ route('admin.hotel-owners.destroy', $owner->id) }}" class="inline"
                                          data-confirm="ลบเจ้าของโรงแรมนี้? ข้อมูลส่วนบุคคลจะถูกปกปิดและย้อนกลับไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่พบข้อมูลเจ้าของโรงแรม" text="ลองค้นหาด้วยคำค้นอื่น หรือเพิ่มเจ้าของโรงแรมใหม่" icon="fa-user-tie">
            <a href="{{ route('admin.hotel-owners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเจ้าของโรงแรมใหม่</a>
        </x-royal.empty>
    @endif
</section>

{{ $hotelOwners->links('components.royal.pagination') }}
</div>
@endsection
