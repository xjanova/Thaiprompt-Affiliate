{{--
    หน้าแอดมิน "ของแต่งเกียรติยศ" (ธีม V4 นวลทองคำ — ตามหน้า admin/gifts)

    ตัวแปรจาก Admin\GiftAdminController::cosmetics():
      $items   แคตตาล็อกของแต่ง (พร้อม sends_count)
      $owned   ของที่ผู้ใช้ได้รับ (paginate) พร้อมผู้รับ/ผู้ให้
      $stats   owned_all / active / equipped / sales
      $search, $kind  ตัวกรอง
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'ของแต่งเกียรติยศ')

@php
    $kindLabels = \App\Models\GiftItem::KIND_LABELS;
    $effectLabels = \App\Services\Gifts\CosmeticStyles::EFFECT_LABELS;
@endphp

@section('content')
<x-gifts.cosmetic-assets />
<div style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">หลังบ้าน · ร้านค้าออนไลน์ · <a href="{{ route('admin.gifts.index') }}" style="color:inherit; text-decoration:underline;">ทิป & ของขวัญ</a> · ของแต่ง</div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">ของแต่งเกียรติยศ 🏅</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:780px;">
            สีชื่อ · ป้ายวิบวับข้างชื่อ · กรอบรูป — ลูกค้าซื้อมอบให้ไรเดอร์/ร้าน/ผู้ไลฟ์ได้เท่านั้น (ซื้อให้ตัวเองไม่ได้) · ผู้รับเลือกสวมที่ "ตู้ของแต่ง"
            · เงินแบ่งตามค่าตั้ง "ส่วนแบ่งให้ผู้รับจากราคาของแต่ง" ที่หน้า <a href="{{ route('admin.gifts.index') }}" style="text-decoration:underline;">ทิป & ของขวัญ</a>
            · แก้แคตตาล็อกไม่กระทบของที่ผู้ใช้ได้ไปแล้ว
        </div>
    </div>

    @if(session('success'))
        <div class="tp-card" role="status" style="padding:12px 16px; color:var(--tp-good, #2e9d5b);"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="tp-card" role="alert" style="padding:12px 16px; color:var(--tp-bad, #d9534f);">
            @foreach($errors->all() as $message)
                <div><i class="fas fa-triangle-exclamation"></i> {{ $message }}</div>
            @endforeach
        </div>
    @endif

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px;">
        <div class="tp-card" style="padding:16px;"><div style="font-size:12px; color:var(--ink2);">มอบไปแล้ว (ชิ้น)</div><div style="font-size:22px; font-weight:800;">{{ number_format($stats['owned_all']) }}</div></div>
        <div class="tp-card" style="padding:16px;"><div style="font-size:12px; color:var(--ink2);">ยังใช้งานได้</div><div style="font-size:22px; font-weight:800;">{{ number_format($stats['active']) }}</div></div>
        <div class="tp-card" style="padding:16px;"><div style="font-size:12px; color:var(--ink2);">กำลังสวมอยู่</div><div style="font-size:22px; font-weight:800;">{{ number_format($stats['equipped']) }}</div></div>
        <div class="tp-card" style="padding:16px;"><div style="font-size:12px; color:var(--ink2);">ยอดขายของแต่งรวม</div><div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['sales'], 2) }}</div></div>
    </div>

    {{-- แคตตาล็อก --}}
    <div class="tp-card" style="padding:20px;" x-data="{ adding: false }">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
            <div class="tp-section-h"><i class="fas fa-crown" style="color:var(--accent2);"></i> แคตตาล็อกของแต่ง</div>
            <button type="button" class="tp-btn tp-btn-primary" style="min-height:44px; padding:0 18px;" @click="adding = !adding">
                <i class="fas fa-plus"></i> เพิ่มของแต่ง
            </button>
        </div>

        <form x-show="adding" x-cloak method="POST" action="{{ route('admin.gifts.cosmetics.store') }}"
              style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:10px; padding:12px; border:1px dashed var(--line, #d8c9a3); border-radius:12px; margin-bottom:14px;">
            @csrf
            @include('admin.gifts._cosmetic-fields', ['item' => null])
            <div style="display:flex; align-items:flex-end;">
                <button type="submit" class="tp-btn tp-btn-primary" style="min-height:44px; width:100%;">บันทึก</button>
            </div>
        </form>

        <div style="overflow-x:auto;">
            <table class="tp-table" cellpadding="8" style="width:100%; min-width:980px; font-size:13px;">
                <thead>
                    <tr>
                        <th style="text-align:left;">ตัวอย่าง</th>
                        <th style="text-align:left;">แก้ไข</th>
                        <th style="text-align:right;">มอบแล้ว</th>
                        <th style="text-align:right;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $preview = ['id' => $item->id, 'name_th' => $item->name_th, 'emoji' => $item->emoji, 'given_by' => 'ตัวอย่าง', 'expires_at' => null] + \App\Services\Gifts\CosmeticStyles::sanitize((string) $item->kind, (array) ($item->style ?? []));
                            $cos = ['name_color' => $item->kind === 'name_color' ? $preview : null, 'badges' => $item->kind === 'badge' ? [$preview] : [], 'frame' => $item->kind === 'frame' ? $preview : null];
                        @endphp
                        <tr style="{{ $item->is_active ? '' : 'opacity:.55;' }}">
                            <td style="white-space:nowrap; vertical-align:top; padding-top:14px; min-width:190px;">
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <x-gifts.avatar-frame :cosmetics="$cos"><span style="display:inline-grid; place-items:center; width:34px; height:34px; border-radius:9999px; background:var(--surf, #fff); font-size:18px;">{{ $item->emoji }}</span></x-gifts.avatar-frame>
                                    <span style="font-weight:800;"><x-gifts.decorated-name name="ชื่อผู้รับ" :cosmetics="$cos" /></span>
                                </div>
                                <div style="font-size:11.5px; color:var(--ink2); margin-top:4px;">
                                    {{ $item->code }} · {{ $kindLabels[$item->kind] ?? $item->kind }} · ฿{{ number_format((float) $item->price_thb, 2) }}
                                    · {{ $item->duration_days ? $item->duration_days.' วัน' : 'ถาวร' }}
                                </div>
                            </td>
                            <td>
                                <form id="cosmetic-item-{{ $item->id }}" method="POST" action="{{ route('admin.gifts.cosmetics.update', $item) }}"
                                      style="display:grid; grid-template-columns:repeat(auto-fit, minmax(110px, 1fr)); gap:8px;">
                                    @csrf
                                    @method('PUT')
                                    @include('admin.gifts._cosmetic-fields', ['item' => $item])
                                </form>
                            </td>
                            <td style="text-align:right; vertical-align:top; padding-top:14px;">{{ number_format($item->sends_count) }}</td>
                            <td style="text-align:right; vertical-align:top; white-space:nowrap;">
                                <button type="submit" form="cosmetic-item-{{ $item->id }}" class="tp-btn tp-btn-primary" style="min-height:40px; padding:0 14px;">บันทึก</button>
                                <form method="POST" action="{{ route('admin.gifts.items.destroy', $item) }}" style="display:inline;"
                                      @submit="if (!confirm(@js($item->sends_count > 0 ? 'ของแต่งนี้มีคนได้รับแล้ว ระบบจะปิดขายแทนการลบ (ของที่ได้ไปแล้วยังอยู่) ยืนยันไหม?' : 'ลบของแต่ง '.$item->name_th.' ยืนยันไหม?'))) { $event.preventDefault(); }">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn" style="min-height:40px; padding:0 14px; color:var(--tp-bad, #d9534f);">{{ $item->sends_count > 0 ? 'ปิดขาย' : 'ลบ' }}</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="text-align:center; padding:24px; color:var(--ink2);">ยังไม่มีของแต่ง — กด "เพิ่มของแต่ง"</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ใครมีอะไร --}}
    <div class="tp-card" style="padding:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
            <div class="tp-section-h"><i class="fas fa-users" style="color:var(--accent2);"></i> ของแต่งที่ผู้ใช้ได้รับ</div>
            <form method="GET" action="{{ route('admin.gifts.cosmetics.index') }}" style="display:flex; gap:8px; flex-wrap:wrap;">
                <select name="kind" class="tp-input" style="min-height:40px;">
                    <option value="">ทุกชนิด</option>
                    @foreach(\App\Models\GiftItem::COSMETIC_KINDS as $k)
                        <option value="{{ $k }}" @selected($kind === $k)>{{ $kindLabels[$k] }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $search }}" placeholder="ชื่อ/อีเมลผู้รับ, ชื่อผู้ให้ หรือ user id" class="tp-input" style="min-height:40px; min-width:220px;">
                <button type="submit" class="tp-btn" style="min-height:40px; padding:0 14px;"><i class="fas fa-search"></i> ค้นหา</button>
            </form>
        </div>

        <div style="overflow-x:auto;">
            <table class="tp-table" cellpadding="8" style="width:100%; min-width:900px; font-size:13px;">
                <thead>
                    <tr>
                        <th style="text-align:left;">#</th>
                        <th style="text-align:left;">ผู้รับ</th>
                        <th style="text-align:left;">ของแต่ง</th>
                        <th style="text-align:left;">ได้รับจาก</th>
                        <th style="text-align:left;">หมดอายุ</th>
                        <th style="text-align:left;">สถานะ</th>
                        <th style="text-align:right;">เพิกถอน</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($owned as $row)
                        <tr style="{{ $row->isUsable() ? '' : 'opacity:.6;' }}">
                            <td>{{ $row->id }}</td>
                            <td>{{ $row->user?->name ?? '—' }} <div style="font-size:11px; color:var(--ink2);">#{{ $row->user_id }} {{ $row->user?->email }}</div></td>
                            <td>{{ $row->snapshot['emoji'] ?? '' }} {{ $row->snapshot['name_th'] ?? '' }} <div style="font-size:11px; color:var(--ink2);">{{ $kindLabels[$row->kind] ?? $row->kind }}</div></td>
                            <td>{{ $row->giver?->name ?? '—' }} <div style="font-size:11px; color:var(--ink2);">{{ $row->created_at?->format('d/m/Y H:i') }}</div></td>
                            <td style="white-space:nowrap;">{{ $row->expires_at ? $row->expires_at->format('d/m/Y H:i') : 'ถาวร' }}</td>
                            <td style="white-space:nowrap;">
                                @if($row->isRevoked())
                                    <span style="color:var(--tp-bad, #d9534f);">เพิกถอนแล้ว</span>
                                    @if($row->revoke_reason)<div style="font-size:11px; color:var(--ink2); max-width:200px; overflow:hidden; text-overflow:ellipsis;">{{ $row->revoke_reason }}</div>@endif
                                @elseif($row->isExpired())
                                    หมดอายุ
                                @else
                                    {{ $row->is_equipped ? '✅ สวมอยู่' : 'ในตู้' }}
                                @endif
                            </td>
                            <td style="text-align:right;">
                                @unless($row->isRevoked())
                                    <form method="POST" action="{{ route('admin.gifts.cosmetics.revoke', $row) }}" style="display:inline-flex; gap:6px;"
                                          @submit="if (!confirm('เพิกถอนของแต่งชิ้นนี้? ผู้ใช้จะไม่เห็นอีก และเงินที่จ่ายไปแล้วจะไม่คืนอัตโนมัติ')) { $event.preventDefault(); }">
                                        @csrf
                                        <input type="text" name="reason" maxlength="255" placeholder="เหตุผล (ไม่บังคับ)" class="tp-input" style="min-height:36px; width:150px;">
                                        <button type="submit" class="tp-btn" style="min-height:36px; padding:0 12px; color:var(--tp-bad, #d9534f);">เพิกถอน</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" style="text-align:center; padding:24px; color:var(--ink2);">ยังไม่มีใครได้รับของแต่ง</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px;">{{ $owned->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
