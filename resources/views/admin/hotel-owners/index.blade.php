@extends('layouts.admin-royal')

@section('title', 'จัดการเจ้าของโรงแรม')

@section('content')
<x-royal.page-header title="จัดการเจ้าของโรงแรม" icon="fa-user-tie" sub="ระบบจัดการเจ้าของและผู้ดูแลโรงแรม">
    <a href="{{ route('admin.hotel-owners.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเจ้าของโรงแรมใหม่</a>
</x-royal.page-header>

<div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="เจ้าของโรงแรมทั้งหมด" :value="number_format($stats['total'])" icon="fa-users" />
    <x-royal.kpi label="ใช้งานปกติ" :value="number_format($stats['active'])" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="ถูกบล็อก" :value="number_format($stats['blocked'])" icon="fa-ban" tone="danger" />
    <x-royal.kpi label="มีโรงแรมดูแล" :value="number_format($stats['with_hotel'])" icon="fa-hotel" tone="info" />
</div>

<div class="tr-card mb-5">
    <form method="GET" action="{{ route('admin.hotel-owners.index') }}" class="tr-filter md:grid-cols-[minmax(0,1fr)_240px_auto]">
        <div>
            <label class="tr-label" for="ho-search">ค้นหา</label>
            <input type="text" id="ho-search" name="search" value="{{ request('search') }}" placeholder="ค้นหาชื่อ, อีเมล, เบอร์โทร..." class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="ho-status">สถานะ</label>
            <select id="ho-status" name="status" class="tr-select">
                <option value="">สถานะทั้งหมด</option>
                <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>ใช้งานปกติ</option>
                <option value="blocked" {{ request('status') == 'blocked' ? 'selected' : '' }}>ถูกบล็อก</option>
                <option value="verified" {{ request('status') == 'verified' ? 'selected' : '' }}>ยืนยันอีเมลแล้ว</option>
                <option value="unverified" {{ request('status') == 'unverified' ? 'selected' : '' }}>ยังไม่ยืนยันอีเมล</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            @if(request()->hasAny(['search', 'status']))
                <a href="{{ route('admin.hotel-owners.index') }}" class="tr-btn">ล้าง</a>
            @endif
        </div>
    </form>
</div>

<x-royal.card flush class="overflow-hidden">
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
                                <a href="{{ route('admin.hotel-owners.edit', $owner->id) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                @if(!$owner->managedHotel)
                                    <form method="POST" action="{{ route('admin.hotel-owners.destroy', $owner->id) }}" class="inline"
                                          data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบเจ้าของโรงแรมนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
        <x-royal.empty title="ไม่พบข้อมูลเจ้าของโรงแรม" text="ลองค้นหาด้วยคำค้นอื่น หรือเพิ่มเจ้าของโรงแรมใหม่" icon="fa-user-tie" />
    @endif
</x-royal.card>

@if($hotelOwners->hasPages())
    <div class="mt-5">{{ $hotelOwners->links('components.royal.pagination') }}</div>
@endif
@endsection
