@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'จัดการผู้ให้บริการ')

@section('content')
<x-royal.page-header :title="$pageTitle ?? 'จัดการผู้ให้บริการ'" icon="fa-helmet-safety" sub="อนุมัติ เปิด/ปิด และดูผลงานของช่างในระบบจองบริการ">
    <a href="{{ route('admin.service-providers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผู้ให้บริการ</a>
</x-royal.page-header>

@php
    // แท็บ "รอตรวจสอบ" เป็นโต๊ะทำงาน: เลือกใบสมัครแล้วตัดสินในแผงขวา
    $trDesk = request('status') === 'pending' && $providers->count();
    $trTabs = [
        ['label' => 'ทั้งหมด', 'href' => route('admin.service-providers.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'] ?? 0, 'icon' => 'fa-list'],
        ['label' => 'รอตรวจสอบ', 'href' => route('admin.service-providers.index', ['status' => 'pending']), 'active' => request('status') === 'pending', 'count' => $stats['pending'] ?? 0, 'icon' => 'fa-clock', 'hot' => true],
        ['label' => 'อนุมัติแล้ว', 'href' => route('admin.service-providers.index', ['status' => 'approved']), 'active' => request('status') === 'approved', 'count' => $stats['approved'] ?? 0, 'icon' => 'fa-circle-check'],
        ['label' => 'ปฏิเสธ', 'href' => route('admin.service-providers.index', ['status' => 'rejected']), 'active' => request('status') === 'rejected', 'count' => $stats['rejected'] ?? 0, 'icon' => 'fa-circle-xmark'],
    ];
@endphp

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'ผู้ให้บริการทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'icon' => 'fa-users'],
        ['label' => 'รอตรวจสอบ', 'value' => number_format($stats['pending'] ?? 0), 'icon' => 'fa-clock', 'tone' => 'warning', 'href' => route('admin.service-providers.index', ['status' => 'pending'])],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active'] ?? 0), 'icon' => 'fa-toggle-on', 'tone' => 'success'],
        ['label' => 'ปิดใช้งาน', 'value' => number_format($stats['inactive'] ?? 0), 'icon' => 'fa-toggle-off'],
    ]" />

    @if($trDesk)
    <x-royal.desk :ids="$providers->pluck('id')" :open="old('provider_id')" title="ใบสมัครผู้ให้บริการ" icon="fa-helmet-safety">
        <section class="tr-card">
            <x-royal.tabs label="สถานะการอนุมัติ" :items="$trTabs" />
            @include('admin.service-providers._filters')
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้สมัคร</th><th>ติดต่อ</th><th>สมัครเมื่อ</th></tr></thead>
                    <tbody>
                        @foreach($providers as $provider)
                            <tr data-row="{{ $provider->id }}">
                                <td data-label="ผู้สมัคร"><span><button type="button" class="tr-rowlink" data-open="{{ $provider->id }}">{{ $provider->name ?? $provider->display_name ?? '-' }}</button><span class="sub">{{ $provider->user->name ?? 'ไม่พบบัญชีผู้ใช้' }}</span></span></td>
                                <td data-label="ติดต่อ"><span>{{ $provider->phone }}<span class="sub">{{ $provider->email ?? $provider->user->email ?? '-' }}</span></span></td>
                                <td data-label="สมัครเมื่อ"><span>{{ $provider->created_at->format('d/m/Y') }}<span class="sub">{{ $provider->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <x-slot:panel>
            @foreach($providers as $provider)
                <div data-detail="{{ $provider->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <b class="min-w-0 truncate">{{ $provider->name ?? $provider->display_name ?? '-' }}</b>
                            <x-royal.status value="pending" label="รอตรวจสอบ" />
                        </div>
                        @if(! $provider->user)
                            <x-royal.alert tone="danger">ไม่พบบัญชีผู้ใช้ของใบสมัครนี้</x-royal.alert>
                        @endif
                        <dl class="tr-dl">
                            <div><dt>เบอร์โทร</dt><dd>{{ $provider->phone ?: '-' }}</dd></div>
                            <div><dt>อีเมล</dt><dd>{{ $provider->email ?? $provider->user->email ?? '-' }}</dd></div>
                            <div><dt>เลขบัตรประชาชน</dt><dd class="tr-num">{{ $provider->id_card_number ? \Illuminate\Support\Str::mask($provider->id_card_number, '*', 3, -4) : '-' }}</dd></div>
                            <div><dt>หมวดงานที่รับ</dt><dd>{{ $provider->categories->pluck('name')->filter()->implode(', ') ?: '-' }}</dd></div>
                            <div><dt>ธนาคาร</dt><dd>{{ $provider->bank_name ?: '-' }}</dd></div>
                            <div><dt>เลขบัญชี</dt><dd class="tr-num">{{ $provider->bank_account_number ?: '-' }}</dd></div>
                            <div><dt>ชื่อบัญชี</dt><dd>{{ $provider->bank_account_name ?: '-' }}</dd></div>
                        </dl>
                        <a href="{{ route('admin.service-providers.show', $provider) }}" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้ารายละเอียดเต็ม</a>
                        <form id="reject-{{ $provider->id }}" action="{{ route('admin.service-providers.reject', $provider) }}" method="POST" data-once>
                            @csrf
                            <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                            <label class="tr-label" for="reason-{{ $provider->id }}">เหตุผลที่ปฏิเสธ <span class="req">*</span></label>
                            <textarea id="reason-{{ $provider->id }}" name="reason" rows="2" maxlength="500" class="tr-textarea" required>{{ old('provider_id') == $provider->id ? old('reason') : '' }}</textarea>
                        </form>
                    </div>
                    <div class="tr-desk-f">
                        <button type="submit" form="reject-{{ $provider->id }}" class="tr-btn tr-btn-danger-outline"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                        <form action="{{ route('admin.service-providers.verify', $provider) }}" method="POST" data-confirm="อนุมัติผู้ให้บริการนี้?" data-once>
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @else
    <section class="tr-card">
        <x-royal.tabs label="สถานะการอนุมัติ" :items="$trTabs" />
        @include('admin.service-providers._filters')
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
            <x-royal.empty title="ไม่พบผู้ให้บริการ" icon="fa-helmet-safety" text="ลองเปลี่ยนคำค้น หรือเพิ่มผู้ให้บริการใหม่">
                <a href="{{ route('admin.service-providers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผู้ให้บริการ</a>
            </x-royal.empty>
        @endif
    </section>
    @endif

    {{ $providers->links('components.royal.pagination') }}
</div>
@endsection
