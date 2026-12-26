@extends('layouts.admin-royal')

@section('title', 'จัดการกระเป๋าคริปโต')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการกระเป๋าคริปโต" icon="fa-wallet" sub="จัดการและติดตามกระเป๋าเงินดิจิทัลของผู้ใช้ทั้งหมด" :back="route('admin.crypto.dashboard')" class="!mb-0" />

    <section class="tr-card">
        <form method="GET" action="{{ route('admin.crypto.wallets') }}" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_auto]">
            <div>
                <label class="tr-label" for="f-type">ประเภท</label>
                <select id="f-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="custodial" @selected(request('type') === 'custodial')>ระบบจัดการ (Custodial)</option>
                    <option value="external" @selected(request('type') === 'external')>ผู้ใช้จัดการเอง (External)</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') === 'active')>ใช้งาน</option>
                    <option value="locked" @selected(request('status') === 'locked')>ล็อก</option>
                    <option value="suspended" @selected(request('status') === 'suspended')>ระงับ</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-user">รหัสผู้ใช้ (User ID)</label>
                <input id="f-user" type="number" name="user_id" value="{{ request('user_id') }}" class="tr-input" placeholder="กรอก User ID">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                <a href="{{ route('admin.crypto.wallets') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="กระเป๋าเงิน" icon="fa-wallet" :hint="number_format($wallets->total()).' รายการ'" flush>
        @if($wallets->isEmpty())
            <x-royal.empty icon="fa-wallet" title="ไม่พบกระเป๋าเงิน" text="ลองปรับเปลี่ยนตัวกรองเพื่อค้นหา" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ID</th><th>ผู้ใช้</th><th>ประเภท</th><th>สถานะ</th><th>ที่อยู่กระเป๋า</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($wallets as $wallet)
                            <tr>
                                <td data-label="ID" class="tr-num">#{{ $wallet->id }}</td>
                                <td data-label="ผู้ใช้"><span>{{ $wallet->user->name ?? 'ไม่ระบุ' }}<span class="sub">ID: {{ $wallet->user_id }}</span></span></td>
                                <td data-label="ประเภท">
                                    @if($wallet->isCustodial())
                                        <x-royal.status tone="info" icon="fa-building-lock" label="ระบบจัดการ" />
                                    @else
                                        <x-royal.status tone="neutral" icon="fa-user-lock" label="ผู้ใช้จัดการเอง" />
                                    @endif
                                </td>
                                <td data-label="สถานะ"><x-royal.status :value="$wallet->status" /></td>
                                <td data-label="ที่อยู่กระเป๋า">
                                    <span>{{ number_format($wallet->cryptoAddresses->count()) }} ที่อยู่
                                        @if($wallet->cryptoAddresses->isNotEmpty())<span class="sub">{{ $wallet->cryptoAddresses->pluck('currency.code')->unique()->take(3)->implode(', ') }}</span>@endif</span>
                                </td>
                                <td data-label="สร้างเมื่อ" class="whitespace-nowrap">{{ $wallet->created_at->format('d/m/Y H:i') }}</td>
                                <td class="act">
                                    @if($wallet->user)
                                        <a href="{{ route('admin.users.show', $wallet->user_id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูผู้ใช้</a>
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
