{{--
    หน้าแอดมิน "ของแต่งเกียรติยศ" (ธีม V4 นวลทองคำ — ตามหน้า admin/gifts)

    ตัวแปรจาก Admin\GiftAdminController::cosmetics():
      $items   แคตตาล็อกของแต่ง (พร้อม sends_count)
      $owned   ของที่ผู้ใช้ได้รับ (paginate) พร้อมผู้รับ/ผู้ให้
      $stats   owned_all / active / equipped / sales
      $search, $kind  ตัวกรอง
--}}
@extends('layouts.admin-royal')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'ของแต่งเกียรติยศ')

@php
    $kindLabels = \App\Models\GiftItem::KIND_LABELS;
    $effectLabels = \App\Services\Gifts\CosmeticStyles::EFFECT_LABELS;
@endphp

@section('content')
<x-gifts.cosmetic-assets />
<x-royal.page-header title="ของแต่งเกียรติยศ" icon="fa-shirt" sub="สีชื่อ · ป้ายวิบวับข้างชื่อ · กรอบรูป สำหรับไรเดอร์ ร้าน และผู้ไลฟ์" />
    <div class="tr-alert is-info"><i class="fas fa-circle-info" aria-hidden="true"></i><div>ลูกค้าซื้อมอบให้ไรเดอร์/ร้าน/ผู้ไลฟ์ได้เท่านั้น (ซื้อให้ตัวเองไม่ได้) · ผู้รับเลือกสวมที่ “ตู้ของแต่ง” · เงินแบ่งตามค่าตั้ง “ส่วนแบ่งให้ผู้รับจากราคาของแต่ง” ที่หน้า <a class="tr-link" href="{{ route('admin.gifts.index') }}">ทิป & ของขวัญ</a> · แก้แคตตาล็อกไม่กระทบของที่ผู้ใช้ได้ไปแล้ว</div></div>

<div class="space-y-4 md:space-y-5">

    @if($errors->any())
        <div class="tr-card ![padding:12px_16px] ![color:var(--tp-bad,var(--tr-danger))]" role="alert">
            @foreach($errors->all() as $message)
                <div><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @endforeach
        </div>
    @endif

    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(170px,1fr))] gap-[12px]">
        <div class="tr-card !p-[16px]"><div class="text-[12px] text-tr-muted">มอบไปแล้ว (ชิ้น)</div><div class="text-[22px] font-extrabold">{{ number_format($stats['owned_all']) }}</div></div>
        <div class="tr-card !p-[16px]"><div class="text-[12px] text-tr-muted">ยังใช้งานได้</div><div class="text-[22px] font-extrabold">{{ number_format($stats['active']) }}</div></div>
        <div class="tr-card !p-[16px]"><div class="text-[12px] text-tr-muted">กำลังสวมอยู่</div><div class="text-[22px] font-extrabold">{{ number_format($stats['equipped']) }}</div></div>
        <div class="tr-card !p-[16px]"><div class="text-[12px] text-tr-muted">ยอดขายของแต่งรวม</div><div class="text-[22px] font-extrabold">฿{{ number_format($stats['sales'], 2) }}</div></div>
    </div>

    {{-- แคตตาล็อก --}}
    <div class="tr-card !p-[20px]" x-data="{ adding: false }">
        <div class="flex justify-between items-center gap-[10px] flex-wrap mb-[12px]">
            <div class="text-base font-semibold"><i class="fas fa-crown [color:var(--deep1)]"></i> แคตตาล็อกของแต่ง</div>
            <button type="button" class="tr-btn tr-btn-primary !min-h-[44px] ![padding:0_18px]" @click="adding = !adding">
                <i class="fas fa-plus"></i> เพิ่มของแต่ง
            </button>
        </div>

        <form class="grid [grid-template-columns:repeat(auto-fit,minmax(140px,1fr))] gap-[10px] p-[12px] [border:1px_dashed_var(--line,#d8c9a3)] rounded-[12px] mb-[14px]" x-show="adding" x-cloak method="POST" action="{{ route('admin.gifts.cosmetics.store') }}"
>
            @csrf
            @include('admin.gifts._cosmetic-fields', ['item' => null])
            <div class="flex items-end">
                <button type="submit" class="tr-btn tr-btn-primary !min-h-[44px] !w-full">บันทึก</button>
            </div>
        </form>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ตัวอย่าง</th>
                        <th>แก้ไข</th>
                        <th class="num">มอบแล้ว</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $preview = ['id' => $item->id, 'name_th' => $item->name_th, 'emoji' => $item->emoji, 'given_by' => 'ตัวอย่าง', 'expires_at' => null] + \App\Services\Gifts\CosmeticStyles::sanitize((string) $item->kind, (array) ($item->style ?? []));
                            $cos = ['name_color' => $item->kind === 'name_color' ? $preview : null, 'badges' => $item->kind === 'badge' ? [$preview] : [], 'frame' => $item->kind === 'frame' ? $preview : null];
                        @endphp
                        <tr style="{{ $item->is_active ? '' : 'opacity:.55;' }}">
                            <td class="pt-[14px] min-w-[190px] flex-wrap" data-label="ตัวอย่าง">
                                <div class="flex items-center gap-[8px]">
                                    <x-gifts.avatar-frame :cosmetics="$cos"><span class="inline-grid place-items-center w-[34px] h-[34px] rounded-[9999px] [background:var(--surf,#fff)] text-[18px]">{{ $item->emoji }}</span></x-gifts.avatar-frame>
                                    <span class="font-extrabold"><x-gifts.decorated-name name="ชื่อผู้รับ" :cosmetics="$cos" /></span>
                                </div>
                                <div class="text-xs text-tr-muted mt-[4px]">
                                    {{ $item->code }} · {{ $kindLabels[$item->kind] ?? $item->kind }} · ฿{{ number_format((float) $item->price_thb, 2) }}
                                    · {{ $item->duration_days ? $item->duration_days.' วัน' : 'ถาวร' }}
                                </div>
                            </td>
                            <td data-label="แก้ไข">
                                <form class="grid [grid-template-columns:repeat(auto-fit,minmax(110px,1fr))] gap-[8px]" id="cosmetic-item-{{ $item->id }}" method="POST" action="{{ route('admin.gifts.cosmetics.update', $item) }}"
>
                                    @csrf
                                    @method('PUT')
                                    @include('admin.gifts._cosmetic-fields', ['item' => $item])
                                </form>
                            </td>
                            <td data-label="มอบแล้ว" class="num pt-[14px]">{{ number_format($item->sends_count) }}</td>
                            <td class="act whitespace-nowrap">
                                <button type="submit" form="cosmetic-item-{{ $item->id }}" class="tr-btn tr-btn-primary !min-h-[40px] ![padding:0_14px]">บันทึก</button>
                                <form class="inline" method="POST" action="{{ route('admin.gifts.items.destroy', $item) }}"
                                      data-confirm="{{ $item->sends_count > 0 ? 'ของแต่งนี้มีคนได้รับแล้ว ระบบจะปิดขายแทนการลบ (ของที่ได้ไปแล้วยังอยู่) ยืนยันไหม?' : 'ลบของแต่ง '.$item->name_th.' ยืนยันไหม?' }}" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn !min-h-[40px] ![padding:0_14px] ![color:var(--tp-bad,var(--tr-danger))]">{{ $item->sends_count > 0 ? 'ปิดขาย' : 'ลบ' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีของแต่ง — กด &quot;เพิ่มของแต่ง&quot;" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ใครมีอะไร --}}
    <div class="tr-card !p-[20px]">
        <div class="flex justify-between items-center gap-[10px] flex-wrap mb-[12px]">
            <div class="text-base font-semibold"><i class="fas fa-users [color:var(--deep1)]"></i> ของแต่งที่ผู้ใช้ได้รับ</div>
            <x-royal.toolbar :action="route('admin.gifts.cosmetics.index')" search="q" placeholder="ชื่อ/อีเมลผู้รับ, ชื่อผู้ให้ หรือ user id">
            <select name="kind" class="tr-select">
                    <option value="">ทุกชนิด</option>
                    @foreach(\App\Models\GiftItem::COSMETIC_KINDS as $k)
                        <option value="{{ $k }}" @selected($kind === $k)>{{ $kindLabels[$k] }}</option>
                    @endforeach
                </select>
        </x-royal.toolbar>
        </div>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>ผู้รับ</th>
                        <th>ของแต่ง</th>
                        <th>ได้รับจาก</th>
                        <th>หมดอายุ</th>
                        <th>สถานะ</th>
                        <th class="num">เพิกถอน</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($owned as $row)
                        <tr style="{{ $row->isUsable() ? '' : 'opacity:.6;' }}">
                            <td data-label="#">{{ $row->id }}</td>
                            <td data-label="ผู้รับ">{{ $row->user?->name ?? '—' }} <div class="text-xs text-tr-muted">#{{ $row->user_id }} {{ $row->user?->email }}</div></td>
                            <td data-label="ของแต่ง">{{ $row->snapshot['emoji'] ?? '' }} {{ $row->snapshot['name_th'] ?? '' }} <div class="text-xs text-tr-muted">{{ $kindLabels[$row->kind] ?? $row->kind }}</div></td>
                            <td data-label="ได้รับจาก">{{ $row->giver?->name ?? '—' }} <div class="text-xs text-tr-muted">{{ $row->created_at?->format('d/m/Y H:i') }}</div></td>
                            <td class="whitespace-nowrap" data-label="หมดอายุ">{{ $row->expires_at ? $row->expires_at->format('d/m/Y H:i') : 'ถาวร' }}</td>
                            <td class="whitespace-nowrap" data-label="สถานะ">
                                @if($row->isRevoked())
                                    <span class="[color:var(--tp-bad,var(--tr-danger))]">เพิกถอนแล้ว</span>
                                    @if($row->revoke_reason)<div class="text-xs text-tr-muted max-w-[200px] overflow-hidden [text-overflow:ellipsis]">{{ $row->revoke_reason }}</div>@endif
                                @elseif($row->isExpired())
                                    หมดอายุ
                                @else
                                    @if($row->is_equipped)<i class="fas fa-circle-check [color:var(--tr-success)]" aria-hidden="true"></i> สวมอยู่@else ในตู้ @endif
                                @endif
                            </td>
                            <td data-label="เพิกถอน" class="num">
                                @unless($row->isRevoked())
                                    <form class="inline-flex gap-[6px]" method="POST" action="{{ route('admin.gifts.cosmetics.revoke', $row) }}"
                                          data-confirm="เพิกถอนของแต่งชิ้นนี้? ผู้ใช้จะไม่เห็นอีก และเงินที่จ่ายไปแล้วจะไม่คืนอัตโนมัติ" data-confirm-tone="danger">
                                        @csrf
                                        <input type="text" name="reason" maxlength="255" placeholder="เหตุผล (ไม่บังคับ)" class="tr-input !min-h-[36px] !w-[150px]">
                                        <button type="submit" class="tr-btn !min-h-[36px] ![padding:0_12px] ![color:var(--tp-bad,var(--tr-danger))]">เพิกถอน</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full"><x-royal.empty title="ยังไม่มีใครได้รับของแต่ง" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-[12px]">{{ $owned->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
