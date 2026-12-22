@extends('layouts.admin-royal')

@section('title', 'จัดการ TPIX Token')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการ TPIX Token" icon="fa-cubes" sub="เหรียญที่สมาชิกสร้างบนเครือข่าย TPIX" class="!mb-0">
        <a href="{{ route('admin.tokens.import-cmc') }}" class="tr-btn tr-btn-primary"><i class="fas fa-file-import" aria-hidden="true"></i> นำเข้าจาก CMC</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Token ทั้งหมด" :value="number_format($stats['total_tokens'])" icon="fa-cubes" />
        <x-royal.kpi label="Deploy แล้ว / ใช้งาน" :value="number_format($stats['deployed_tokens'])" icon="fa-rocket" tone="success" />
        <x-royal.kpi label="ตรวจสอบแล้ว" :value="number_format($stats['verified_tokens'])" icon="fa-shield-halved" tone="info" :note="'ลิสต์แล้ว '.number_format($stats['listed_tokens'])" />
        <x-royal.kpi label="ผู้ถือรวม" :value="number_format($stats['total_holders'])" icon="fa-users" :note="'การโอนรวม '.number_format($stats['total_transfers'])" />
    </div>

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-[1.6fr_1fr_1fr_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" class="tr-input" placeholder="ชื่อ สัญลักษณ์ หรือ Contract Address">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    @foreach(['draft' => 'ฉบับร่าง', 'deploying' => 'กำลัง Deploy', 'deployed' => 'Deploy แล้ว', 'verified' => 'ตรวจสอบแล้ว', 'active' => 'ใช้งาน', 'paused' => 'พักไว้', 'suspended' => 'ระงับ', 'failed' => 'ไม่สำเร็จ'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-verified">การตรวจสอบ</label>
                <select id="f-verified" name="verified" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="1" @selected(request('verified') === '1')>ตรวจสอบแล้ว</option>
                    <option value="0" @selected(request('verified') === '0')>ยังไม่ตรวจสอบ</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-filter" aria-hidden="true"></i> กรอง</button>
                <a href="{{ route('admin.tokens.index') }}" class="tr-btn">ล้าง</a>
            </div>
        </form>
    </section>

    <x-royal.card title="รายการ Token" icon="fa-list" :hint="number_format($tokens->total()).' รายการ'" flush>
        @if($tokens->isEmpty())
            <x-royal.empty icon="fa-cubes" title="ไม่พบ Token" text="ลองปรับคำค้นหรือตัวกรอง" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>Token</th><th>ผู้สร้าง</th><th>สถานะ</th><th class="num">มูลค่าตลาด (TPIX)</th><th class="num">ผู้ถือ</th><th class="num">ปริมาณ 24 ชม.</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($tokens as $token)
                            <tr>
                                <td data-label="Token">
                                    <span class="flex items-center gap-3">
                                        @if($token->logo)
                                            <img src="{{ \Illuminate\Support\Str::startsWith($token->logo, 'http') ? $token->logo : asset('storage/'.$token->logo) }}" alt="" class="w-9 h-9 rounded-full">
                                        @else
                                            <span class="w-9 h-9 flex-none grid place-items-center rounded-full border border-tr-gold-line text-tr-gold-ink font-bold">{{ mb_substr($token->symbol, 0, 1) }}</span>
                                        @endif
                                        <span><b class="block">{{ $token->name }}</b><span class="sub">{{ $token->symbol }}</span></span>
                                    </span>
                                </td>
                                <td data-label="ผู้สร้าง"><span>{{ $token->creator->name ?? 'ไม่ระบุผู้สร้าง' }}<span class="sub">{{ $token->creator->email ?? '' }}</span></span></td>
                                <td data-label="สถานะ">
                                    <span>@include('admin.tokens._status')
                                        @if($token->is_verified)<i class="fas fa-shield-halved text-tr-success" title="ตรวจสอบแล้ว" aria-label="ตรวจสอบแล้ว"></i>@endif</span>
                                </td>
                                <td data-label="มูลค่าตลาด (TPIX)" class="num">{{ number_format($token->market_cap_tpix ?? 0, 2) }}</td>
                                <td data-label="ผู้ถือ" class="num">{{ number_format($token->holders_count ?? 0) }}</td>
                                <td data-label="ปริมาณ 24 ชม." class="num">{{ number_format($token->volume_24h_tpix ?? 0, 2) }}</td>
                                <td class="act">
                                    <a href="{{ route('admin.tokens.show', $token->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    @if($token->status == 'pending')
                                        <form action="{{ route('admin.tokens.approve', $token->id) }}" method="POST" class="inline-block" data-confirm="อนุมัติ Token {{ $token->name }} ใช่ไหม" data-confirm-ok="อนุมัติ">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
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

    {{ $tokens->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection
