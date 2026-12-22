@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'จัดการผู้ให้บริการ')

@section('content')
<x-royal.page-header :title="$pageTitle ?? 'จัดการผู้ให้บริการ'" icon="fa-helmet-safety" sub="อนุมัติ เปิด/ปิด และดูผลงานของช่างในระบบจองบริการ">
    <a href="{{ route('admin.service-providers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผู้ให้บริการ</a>
</x-royal.page-header>

<div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3 md:gap-4 mb-5">
    <x-royal.kpi label="ทั้งหมด" :value="number_format($stats['total'] ?? 0)" icon="fa-users" />
    <x-royal.kpi label="รอตรวจสอบ" :value="number_format($stats['pending'] ?? 0)" icon="fa-clock" tone="warning" />
    <x-royal.kpi label="อนุมัติแล้ว" :value="number_format($stats['approved'] ?? 0)" icon="fa-circle-check" tone="success" />
    <x-royal.kpi label="ปฏิเสธ" :value="number_format($stats['rejected'] ?? 0)" icon="fa-circle-xmark" tone="danger" />
    <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active'] ?? 0)" icon="fa-toggle-on" tone="info" />
    <x-royal.kpi label="ปิดใช้งาน" :value="number_format($stats['inactive'] ?? 0)" icon="fa-toggle-off" />
</div>

<div class="tr-card mb-5">
    <form method="GET" class="tr-filter md:grid-cols-[minmax(0,1fr)_200px_200px_auto]">
        <div>
            <label class="tr-label" for="sp-search">ค้นหา</label>
            <input type="text" id="sp-search" name="search" value="{{ request('search') }}" placeholder="ชื่อ, เบอร์โทร, อีเมล..." class="tr-input">
        </div>
        <div>
            <label class="tr-label" for="sp-status">สถานะการอนุมัติ</label>
            <select id="sp-status" name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="pending" {{ request('status') == 'pending' ? 'selected' : '' }}>รอตรวจสอบ</option>
                <option value="approved" {{ request('status') == 'approved' ? 'selected' : '' }}>อนุมัติแล้ว</option>
                <option value="rejected" {{ request('status') == 'rejected' ? 'selected' : '' }}>ปฏิเสธ</option>
            </select>
        </div>
        <div>
            <label class="tr-label" for="sp-active">สถานะใช้งาน</label>
            <select id="sp-active" name="is_active" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="1" {{ request('is_active') == '1' ? 'selected' : '' }}>เปิดใช้งาน</option>
                <option value="0" {{ request('is_active') === '0' ? 'selected' : '' }}>ปิดใช้งาน</option>
            </select>
        </div>
        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>
</div>

<x-royal.card flush class="overflow-hidden">
    @if($providers->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ผู้ให้บริการ</th>
                        <th>ติดต่อ</th>
                        <th class="num">คะแนน</th>
                        <th class="num">งานทั้งหมด</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($providers as $provider)
                        <tr>
                            <td data-label="ผู้ให้บริการ">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 flex-none rounded-full flex items-center justify-center text-tr-gold-ink font-bold bg-tr-raised border border-tr-gold-line" aria-hidden="true">{{ mb_substr($provider->name ?? $provider->display_name ?? 'P', 0, 1) }}</span>
                                    <span>
                                        <b class="block">{{ $provider->name ?? $provider->display_name }}</b>
                                        <span class="sub">{{ $provider->user->name ?? 'ไม่พบบัญชีผู้ใช้' }}</span>
                                    </span>
                                </div>
                            </td>
                            <td data-label="ติดต่อ">
                                <span>{{ $provider->phone }}<span class="sub">{{ $provider->email ?? $provider->user->email ?? '-' }}</span></span>
                            </td>
                            <td class="num" data-label="คะแนน"><span><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> {{ number_format($provider->rating ?? 0, 1) }} <span class="text-tr-muted">({{ $provider->total_reviews ?? 0 }})</span></span></td>
                            <td class="num" data-label="งานทั้งหมด">{{ number_format($provider->total_bookings ?? 0) }}</td>
                            <td data-label="สถานะ">
                                @if($provider->verification_status == 'pending')
                                    <x-royal.status value="pending" label="รอตรวจสอบ" />
                                @elseif($provider->verification_status == 'approved')
                                    <x-royal.status :value="$provider->is_active ? 'active' : 'inactive'" :label="$provider->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                                @else
                                    <x-royal.status value="rejected" />
                                @endif
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.service-providers.show', $provider) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                <a href="{{ route('admin.service-providers.edit', $provider) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                @if($provider->verification_status == 'pending')
                                    <form action="{{ route('admin.service-providers.verify', $provider) }}" method="POST" class="inline" data-confirm="อนุมัติผู้ให้บริการนี้?">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-success" title="อนุมัติ" aria-label="อนุมัติ"><i class="fas fa-circle-check" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                                <form action="{{ route('admin.service-providers.toggle-active', $provider) }}" method="POST" class="inline" data-once>
                                    @csrf
                                    @if($provider->is_active)
                                        <button type="submit" class="tr-btn tr-btn-sm" title="ปิดใช้งาน" aria-label="ปิดใช้งาน"><i class="fas fa-toggle-on text-tr-success" aria-hidden="true"></i></button>
                                    @else
                                        <button type="submit" class="tr-btn tr-btn-sm" title="เปิดใช้งาน" aria-label="เปิดใช้งาน"><i class="fas fa-toggle-off text-tr-muted" aria-hidden="true"></i></button>
                                    @endif
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่พบผู้ให้บริการ" icon="fa-helmet-safety" text="ลองเปลี่ยนคำค้น หรือเพิ่มผู้ให้บริการใหม่" />
    @endif
</x-royal.card>

@if($providers->hasPages())
    <div class="mt-5">{{ $providers->links('components.royal.pagination') }}</div>
@endif
@endsection
