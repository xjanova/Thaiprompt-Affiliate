@extends('layouts.admin-royal')

@section('title', 'จัดการบัตร NFC')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="{ block: { open: false, url: '', number: '' } }">
    <x-royal.page-header title="จัดการบัตร NFC" icon="fa-credit-card" sub="ระบบจัดการและออกบัตร NFC สำหรับผู้ใช้งาน" class="!mb-0">
        <a href="{{ route('admin.nfc-cards.export', request()->all()) }}" class="tr-btn"><i class="fas fa-file-export" aria-hidden="true"></i> ส่งออก CSV</a>
        <a href="{{ route('admin.nfc-cards.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> ออกบัตรใหม่</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'บัตรทั้งหมด', 'value' => number_format($statistics['total_cards']), 'icon' => 'fa-credit-card'],
        ['label' => 'บัตรใช้งานอยู่', 'value' => number_format($statistics['active_cards']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'บัตรที่จับคู่แล้ว', 'value' => number_format($statistics['paired_cards']), 'icon' => 'fa-link'],
        ['label' => 'บัตรที่ถูกบล็อก', 'value' => number_format($statistics['blocked_cards']), 'icon' => 'fa-ban', 'tone' => 'danger'],
        ['label' => 'ยอดเงินรวม', 'value' => '฿'.number_format($statistics['total_balance'], 2), 'icon' => 'fa-wallet'],
    ]" />

    <form method="GET" action="{{ route('admin.nfc-cards.index') }}" class="tr-card p-4 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-3 items-end">
        <label class="block"><span class="tr-label"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</span>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="เลขบัตร, ชื่อบัตร, ชื่อผู้ใช้..." class="tr-input"></label>
        <label class="block"><span class="tr-label"><i class="fas fa-circle-info" aria-hidden="true"></i> สถานะ</span>
            <select name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach(['active' => 'ใช้งานอยู่', 'inactive' => 'ไม่ใช้งาน', 'pending' => 'รอเปิดใช้งาน', 'blocked' => 'บล็อก', 'suspended' => 'พักการใช้งาน', 'expired' => 'หมดอายุ'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-layer-group" aria-hidden="true"></i> ประเภทบัตร</span>
            <select name="card_type" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach(['standard' => 'มาตรฐาน', 'premium' => 'พรีเมียม', 'vip' => 'วีไอพี'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('card_type') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-link" aria-hidden="true"></i> สถานะการจับคู่</span>
            <select name="is_paired" class="tr-select">
                <option value="">ทั้งหมด</option>
                <option value="1" @selected(request('is_paired') === '1')>จับคู่แล้ว</option>
                <option value="0" @selected(request('is_paired') === '0')>ยังไม่ได้จับคู่</option>
            </select></label>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-filter" aria-hidden="true"></i> กรองข้อมูล</button>
            <a href="{{ route('admin.nfc-cards.index') }}" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต</a>
        </div>
    </form>

    <x-royal.card :title="'บัตร NFC ('.number_format($cards->total()).')'" icon="fa-list" flush>
        @if($cards->isEmpty())
            <x-royal.empty icon="fa-credit-card" title="ไม่พบข้อมูลบัตร NFC" text="ยังไม่มีบัตรในระบบหรือไม่พบผลลัพธ์ที่ค้นหา">
                <a href="{{ route('admin.nfc-cards.create') }}" class="tr-btn"><i class="fas fa-plus" aria-hidden="true"></i> ออกบัตรใหม่เลย</a>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>บัตร</th><th>ประเภท</th><th>ผู้ใช้</th><th class="num">ยอดเงิน</th><th>สถานะ</th><th>ใช้งานล่าสุด</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($cards as $card)
                        @php
                            $cardType = ['standard' => ['neutral', 'fa-star', 'มาตรฐาน'], 'premium' => ['info', 'fa-gem', 'พรีเมียม'], 'vip' => ['warning', 'fa-crown', 'วีไอพี']][$card->card_type] ?? ['neutral', 'fa-credit-card', $card->card_type];
                            $cardState = ['active' => ['success', 'fa-circle-check', 'ใช้งานอยู่'], 'inactive' => ['neutral', 'fa-circle-xmark', 'ไม่ใช้งาน'], 'blocked' => ['danger', 'fa-ban', 'บล็อก'], 'suspended' => ['warning', 'fa-circle-pause', 'พักการใช้งาน'], 'expired' => ['warning', 'fa-clock', 'หมดอายุ'], 'pending' => ['warning', 'fa-clock', 'รอเปิดใช้งาน']][$card->status] ?? ['neutral', 'fa-circle', $card->status];
                        @endphp
                        <tr>
                            <td data-label="บัตร"><span class="tr-code">{{ $card->card_number }}</span><span class="sub">{{ $card->card_name ?? '-' }}</span></td>
                            <td data-label="ประเภท"><x-royal.status :tone="$cardType[0]" :icon="$cardType[1]" :label="$cardType[2]" /></td>
                            <td data-label="ผู้ใช้">@if($card->user){{ $card->user->name }}<span class="sub">{{ $card->user->email }}</span>@else<span class="text-tr-muted">ยังไม่ได้จับคู่</span>@endif</td>
                            <td data-label="ยอดเงิน" class="num"><b>฿{{ number_format($card->balance, 2) }}</b>@if($card->credit_limit > 0)<span class="sub">วงเงิน ฿{{ number_format($card->credit_limit, 2) }}</span>@endif</td>
                            <td data-label="สถานะ"><x-royal.status :tone="$cardState[0]" :icon="$cardState[1]" :label="$cardState[2]" />@if($card->is_paired)<span class="sub"><i class="fas fa-link" aria-hidden="true"></i> จับคู่แล้ว</span>@endif</td>
                            <td data-label="ใช้งานล่าสุด">@if($card->last_used_at){{ $card->last_used_at->format('d/m/Y H:i') }}<span class="sub">{{ $card->last_used_at->diffForHumans() }}</span>@else<span class="text-tr-muted">ยังไม่เคยใช้งาน</span>@endif</td>
                            <td class="act">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <a href="{{ route('admin.nfc-cards.show', $card) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.nfc-cards.edit', $card) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.nfc-cards.topup-form', $card) }}" class="tr-btn tr-btn-sm" title="เติมเงิน" aria-label="เติมเงิน"><i class="fas fa-money-bill-wave" aria-hidden="true"></i></a>
                                    @if(!$card->is_paired)
                                        <a href="{{ route('admin.nfc-cards.pair-form', $card) }}" class="tr-btn tr-btn-sm" title="จับคู่กับผู้ใช้" aria-label="จับคู่กับผู้ใช้"><i class="fas fa-link" aria-hidden="true"></i></a>
                                    @else
                                        <form action="{{ route('admin.nfc-cards.unpair', $card) }}" method="POST" class="inline" data-confirm="ยืนยันการยกเลิกการจับคู่? บัตร {{ $card->card_number }}">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="ยกเลิกการจับคู่" aria-label="ยกเลิกการจับคู่"><i class="fas fa-link-slash" aria-hidden="true"></i></button></form>
                                    @endif
                                    @if($card->status === 'active')
                                        <form action="{{ route('admin.nfc-cards.deactivate', $card) }}" method="POST" class="inline">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="ปิดการใช้งาน" aria-label="ปิดการใช้งาน"><i class="fas fa-circle-stop" aria-hidden="true"></i></button></form>
                                    @else
                                        <form action="{{ route('admin.nfc-cards.activate', $card) }}" method="POST" class="inline">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="เปิดการใช้งาน" aria-label="เปิดการใช้งาน"><i class="fas fa-circle-play" aria-hidden="true"></i></button></form>
                                    @endif
                                    @if($card->status !== 'blocked')
                                        <button type="button" class="tr-btn tr-btn-sm" title="บล็อกบัตร" aria-label="บล็อกบัตร"
                                                @click="block = { open: true, url: @js(route('admin.nfc-cards.block', $card)), number: @js($card->card_number) }"><i class="fas fa-ban" aria-hidden="true"></i></button>
                                    @else
                                        <form action="{{ route('admin.nfc-cards.unblock', $card) }}" method="POST" class="inline">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="ปลดบล็อก" aria-label="ปลดบล็อก"><i class="fas fa-lock-open" aria-hidden="true"></i></button></form>
                                    @endif
                                    <form action="{{ route('admin.nfc-cards.destroy', $card) }}" method="POST" class="inline"
                                          data-confirm="คุณแน่ใจที่จะลบบัตร {{ $card->card_number }}? การลบจะไม่สามารถกู้คืนได้" data-confirm-ok="ลบบัตร" data-confirm-tone="danger">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm" title="ลบบัตร" aria-label="ลบบัตร"><i class="fas fa-trash text-tr-danger" aria-hidden="true"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if($cards->hasPages())
                <div class="p-4">{{ $cards->appends(request()->except('page'))->links('components.royal.pagination') }}</div>
            @endif
        @endif
    </x-royal.card>

    {{-- หน้าต่างบล็อกบัตร (ของเดิมส่ง event แต่ไม่มีหน้าต่างรับ ปุ่มจึงกดไม่ได้) --}}
    <div class="tr-modal" x-show="block.open" x-cloak @keydown.escape.window="block.open = false">
        <div class="tr-modal-box" @click.outside="block.open = false">
            <div class="tr-modal-h is-danger"><i class="fas fa-ban" aria-hidden="true"></i> บล็อกบัตร <span x-text="block.number"></span></div>
            <form method="POST" :action="block.url">
                @csrf
                <div class="tr-modal-b space-y-3">
                    <label class="block"><span class="tr-label">เหตุผล <span class="text-tr-danger">*</span></span>
                        <input type="text" name="reason" required maxlength="255" class="tr-input"></label>
                    <label class="block"><span class="tr-label">ระยะเวลา (นาที)</span>
                        <input type="number" name="duration_minutes" min="1" class="tr-input" placeholder="ว่างไว้ = ไม่กำหนดเวลา"></label>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="block.open = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-danger"><i class="fas fa-ban" aria-hidden="true"></i> บล็อกบัตร</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
