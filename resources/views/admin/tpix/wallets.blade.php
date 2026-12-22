@extends('layouts.admin-royal')

@section('title', 'TPIX Wallets Management')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="{ copy(text) { navigator.clipboard.writeText(text).then(() => $dispatch('notify', { type: 'success', message: 'คัดลอกที่อยู่แล้ว' })).catch(() => $dispatch('notify', { type: 'error', message: 'คัดลอกไม่สำเร็จ' })) } }">
    <x-royal.page-header title="กระเป๋า TPIX" icon="fa-wallet" sub="กระเป๋าทั้งหมดในระบบ TPIX Blockchain" :back="route('admin.tpix.dashboard')" />

    <section class="tr-card">
        <form method="GET" action="{{ route('admin.tpix.wallets') }}" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="search" name="search" value="{{ request('search') }}" placeholder="ที่อยู่, ชื่อ, อีเมล..." class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" @selected(request('status') == 'active')>ใช้งาน</option>
                    <option value="inactive" @selected(request('status') == 'inactive')>ปิดใช้งาน</option>
                    <option value="suspended" @selected(request('status') == 'suspended')>ระงับ</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-sort">เรียงตาม</label>
                <select id="f-sort" name="sort" class="tr-select">
                    <option value="created_at" @selected(request('sort') == 'created_at')>วันที่สร้าง</option>
                    <option value="balance" @selected(request('sort') == 'balance')>ยอดคงเหลือ</option>
                    <option value="address" @selected(request('sort') == 'address')>ที่อยู่</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>ค้นหา</button>
                <a href="{{ route('admin.tpix.wallets') }}" class="tr-btn"><i class="fas fa-rotate-left" aria-hidden="true"></i>รีเซ็ต</a>
            </div>
        </form>
    </section>

    <x-royal.card :title="'รายการกระเป๋า ('.number_format($wallets->total()).' รายการ)'" icon="fa-list" :flush="true">
        @if($wallets->isEmpty())
            <x-royal.empty title="ไม่พบกระเป๋า" text="ลองปรับเกณฑ์การค้นหาใหม่" icon="fa-wallet" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ที่อยู่กระเป๋า</th><th>เจ้าของ</th><th class="num">ยอดคงเหลือ</th><th>สถานะ</th><th>สร้างเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($wallets as $wallet)
                            <tr>
                                <td data-label="ที่อยู่กระเป๋า">
                                    <span class="font-mono">{{ \Illuminate\Support\Str::limit($wallet->address, 20) }}</span>
                                    <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" x-on:click="copy(@js($wallet->address))" aria-label="คัดลอกที่อยู่" title="คัดลอกที่อยู่"><i class="fas fa-copy" aria-hidden="true"></i></button>
                                </td>
                                <td data-label="เจ้าของ"><span>{{ $wallet->user->name ?? '-' }}<span class="sub">{{ $wallet->user->email ?? '' }}</span></span></td>
                                <td data-label="ยอดคงเหลือ" class="num"><b>{{ number_format($wallet->balance, 4) }}</b> TPIX</td>
                                <td data-label="สถานะ"><x-royal.status :value="$wallet->status" /></td>
                                <td data-label="สร้างเมื่อ">{{ $wallet->created_at->format('d/m/Y H:i') }}</td>
                                <td data-label="จัดการ" class="act">
                                    <a href="{{ route('admin.tpix.transactions', ['search' => $wallet->address]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i>ดูธุรกรรม</a>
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
