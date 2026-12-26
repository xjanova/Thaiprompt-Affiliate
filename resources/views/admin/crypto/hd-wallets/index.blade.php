@extends('layouts.admin-royal')

@section('title', 'จัดการ HD Wallets')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการ HD Wallets" icon="fa-sitemap" sub="ระบบจัดการกระเป๋าเงินดิจิทัลแบบ Hierarchical Deterministic" class="!mb-0">
        <a href="{{ route('admin.crypto.hd-wallets.master') }}" class="tr-btn"><i class="fas fa-crown" aria-hidden="true"></i> กระเป๋าหลัก</a>
        <a href="{{ request()->fullUrl() }}" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> รีเฟรช</a>
        <a href="{{ route('admin.crypto.hd-wallets.export') }}" class="tr-btn tr-btn-primary"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออกข้อมูล</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="กระเป๋าหลัก (Master)" :value="number_format($stats['total_master_wallets'])" icon="fa-crown" :href="route('admin.crypto.hd-wallets.master')" />
        <x-royal.kpi label="กระเป๋าย่อย (Child)" :value="number_format($stats['total_child_wallets'])" icon="fa-sitemap" tone="info" />
        <x-royal.kpi label="ผู้ใช้ที่มีกระเป๋า" :value="number_format($stats['total_users_with_wallets'])" icon="fa-users" />
        <x-royal.kpi label="มูลค่ารวมในระบบ" :value="'฿'.number_format($stats['total_balance_thb'], 2)" icon="fa-coins" />
        <x-royal.kpi label="ใช้งานอยู่" :value="number_format($stats['active_wallets'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ถูกล็อก" :value="number_format($stats['locked_wallets'])" icon="fa-lock" tone="warning" />
        <x-royal.kpi label="ถูกระงับ" :value="number_format($stats['suspended_wallets'])" icon="fa-ban" tone="danger" class="col-span-2 xl:col-span-1" />
    </div>

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1.6fr_auto]">
            @if(request('user_id'))<input type="hidden" name="user_id" value="{{ request('user_id') }}">@endif
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="master" @selected(request('type') === 'master')>กระเป๋าหลัก (Master)</option>
                    <option value="child" @selected(request('type') === 'child')>กระเป๋าย่อย (Child)</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') === 'active')>ใช้งานอยู่</option>
                    <option value="locked" @selected(request('status') === 'locked')>ล็อกอยู่</option>
                    <option value="suspended" @selected(request('status') === 'suspended')>ระงับ</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" placeholder="ชื่อกระเป๋า ชื่อผู้ใช้ อีเมล..." class="tr-input">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <a href="{{ route('admin.crypto.hd-wallets.index') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="กระเป๋าทั้งหมด" icon="fa-wallet" :hint="number_format($wallets->total()).' รายการ'" flush>
        @if($wallets->isEmpty())
            <x-royal.empty icon="fa-wallet" title="ไม่พบข้อมูลกระเป๋าเงิน" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>ประเภท</th><th>ชื่อกระเป๋า</th><th class="num">กระเป๋าย่อย</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($wallets as $wallet)
                            <tr>
                                <td data-label="ผู้ใช้"><span>{{ $wallet->user->name ?? 'ไม่ระบุ' }}<span class="sub">{{ $wallet->user->email ?? '' }}</span></span></td>
                                <td data-label="ประเภท">
                                    @if($wallet->is_master_wallet)
                                        <x-royal.status tone="success" icon="fa-crown" label="Master" />
                                    @else
                                        <x-royal.status tone="info" icon="fa-sitemap" label="Child" />
                                    @endif
                                </td>
                                <td data-label="ชื่อกระเป๋า"><span>{{ $wallet->name ?? '-' }}@if($wallet->derivation_index !== null)<span class="sub">ลำดับ {{ $wallet->derivation_index }}</span>@endif</span></td>
                                <td data-label="กระเป๋าย่อย" class="num">{{ $wallet->is_master_wallet ? number_format($wallet->derived_wallets_count) : '-' }}</td>
                                <td data-label="สถานะ"><x-royal.status :value="$wallet->status" /></td>
                                <td data-label="สร้างเมื่อ" class="whitespace-nowrap">{{ $wallet->created_at->format('d/m/Y H:i') }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.crypto.hd-wallets.show', $wallet->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    @if($wallet->status === 'active')
                                        <form action="{{ route('admin.crypto.hd-wallets.lock', $wallet->id) }}" method="POST" class="inline-block"
                                              data-confirm="คุณต้องการล็อกกระเป๋านี้ 30 นาทีหรือไม่?" data-confirm-ok="ล็อก" data-confirm-tone="danger">
                                            @csrf
                                            <input type="hidden" name="minutes" value="30">
                                            <input type="hidden" name="reason" value="Locked by admin">
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-lock" aria-hidden="true"></i> ล็อก</button>
                                        </form>
                                    @else
                                        <form action="{{ route('admin.crypto.hd-wallets.unlock', $wallet->id) }}" method="POST" class="inline-block"
                                              data-confirm="คุณต้องการปลดล็อกกระเป๋านี้หรือไม่?" data-confirm-ok="ปลดล็อก">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-unlock" aria-hidden="true"></i> ปลดล็อก</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-royal.card>

    {{ $wallets->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection
