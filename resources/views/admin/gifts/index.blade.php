{{--
    หน้าแอดมิน "ทิป & สติ๊กเกอร์ของขวัญ" (ธีม V4 นวลทองคำ — ตามหน้า admin/live)

    ตัวแปรจาก Admin\GiftAdminController::index():
      $values   ค่าตั้งทุกคีย์ของ GiftSettings::DEFAULTS [คีย์ => ค่า]
      $labels   ป้ายภาษาไทยของแต่ละคีย์
      $items    แคตตาล็อกสติ๊กเกอร์ (พร้อม sends_count)
      $ledger   สมุดบัญชีการส่ง (paginate)
      $stats    count_all / gross_all / fee_all / gross_30d / fee_30d / by_role
--}}
@extends('layouts.admin-v4')

@section('own-errors', '1')

@section('title', $pageTitle ?? 'ทิป & สติ๊กเกอร์ของขวัญ')

@php
    $v = fn (string $field, string $key) => old($field, $values[$key]);
    $roleLabels = \App\Models\GiftSend::ROLE_LABELS;
    $contextLabels = \App\Models\GiftSend::CONTEXT_LABELS;
    $tierLabels = \App\Models\GiftItem::TIER_LABELS;
    $fields = [
        ['platform_fee_percent', 'gifts.platform_fee_percent', 'number', '0', '50', '0.01', 'สติ๊กเกอร์ทุกชนิด และทุกอย่างที่ส่งในไลฟ์สด'],
        ['tip_fee_percent', 'gifts.tip_fee_percent', 'number', '0', '50', '0.01', '0 = ไรเดอร์/ร้านได้ทิปเต็มจำนวน'],
        ['tip_min', 'gifts.tip_min', 'number', '10', '100000', '1', 'ขั้นต่ำ ฿10 ตามกฎเงินของระบบ'],
        ['max_per_send', 'gifts.max_per_send', 'number', '10', '1000000', '1', 'รวมจำนวนชิ้น × ราคา'],
        ['max_per_day', 'gifts.max_per_day', 'number', '10', '5000000', '1', 'ยอดส่งรวมต่อผู้ใช้ต่อวัน'],
        ['max_quantity', 'gifts.max_quantity', 'number', '1', '999', '1', 'ต่อการส่ง 1 ครั้ง'],
        ['tip_window_days', 'gifts.tip_window_days', 'number', '1', '90', '1', 'หลังส่งสำเร็จแล้วยังทิปได้กี่วัน'],
        ['rate_per_minute', 'gifts.rate_per_minute', 'number', '1', '120', '1', 'กันกดรัว / สคริปต์'],
        ['cosmetic_recipient_percent', 'gifts.cosmetic_recipient_percent', 'number', '0', '100', '0.01', 'ของแต่งเกียรติยศ: 0 = แพลตฟอร์มเก็บทั้งหมด (ผู้รับได้ของ ไม่ได้เงิน)'],
        ['max_badges', 'gifts.max_badges', 'number', '1', '5', '1', 'ป้ายข้างชื่อที่สวมพร้อมกันได้'],
        ['pin_min_amount', 'gifts.pin_min_amount', 'number', '0', '1000000', '1', 'ต้องใส่ PIN เมื่อยอดเกินค่านี้ · 0 = ทุกการส่ง'],
    ];
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">หลังบ้าน · ร้านค้าออนไลน์ · ทิป & ของขวัญ</div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">ทิป & สติ๊กเกอร์ของขวัญ 🎁</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:760px;">
            ลูกค้ากดสติ๊กเกอร์หรือทิปเงินให้ไรเดอร์/ร้านจากหน้าออเดอร์ และส่งของขวัญให้ผู้ไลฟ์สด · เงินตัดจากกระเป๋าผู้ส่ง เข้ากระเป๋าผู้รับทันที
            ค่าธรรมเนียมเข้ากระเป๋า "ค่าธรรมเนียม Platform" (gift_platform_fee) · ไม่มีการส่งข้อความ LINE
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

    {{-- ยอดรวม --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px;">
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ส่งทั้งหมด (ครั้ง)</div>
            <div style="font-size:22px; font-weight:800;">{{ number_format($stats['count_all']) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ยอดส่งรวมทั้งหมด</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['gross_all'], 2) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ยอดส่ง 30 วัน</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['gross_30d'], 2) }}</div>
        </div>
        <div class="tp-card" style="padding:16px;">
            <div style="font-size:12px; color:var(--ink2);">ค่าธรรมเนียม 30 วัน / ทั้งหมด</div>
            <div style="font-size:22px; font-weight:800;">฿{{ number_format($stats['fee_30d'], 2) }}</div>
            <div style="font-size:11.5px; color:var(--ink2);">รวม ฿{{ number_format($stats['fee_all'], 2) }}</div>
        </div>
        @foreach($roleLabels as $roleKey => $roleLabel)
            <div class="tp-card" style="padding:16px;">
                <div style="font-size:12px; color:var(--ink2);">{{ $roleLabel }}ได้รับ</div>
                <div style="font-size:20px; font-weight:800;">฿{{ number_format((float) ($stats['by_role'][$roleKey]->received ?? 0), 2) }}</div>
                <div style="font-size:11.5px; color:var(--ink2);">{{ number_format((int) ($stats['by_role'][$roleKey]->c ?? 0)) }} ครั้ง</div>
            </div>
        @endforeach
    </div>

    {{-- ค่าตั้ง --}}
    <form method="POST" action="{{ route('admin.gifts.settings.update') }}" class="tp-card" style="padding:20px;" autocomplete="off">
        @csrf
        <div class="tp-section-h" style="margin-bottom:14px;"><i class="fas fa-sliders" style="color:var(--accent2);"></i> ค่าตั้ง</div>

        <label style="display:flex; align-items:center; gap:10px; min-height:44px; cursor:pointer;">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" name="enabled" value="1" @checked($v('enabled', 'gifts.enabled'))>
            <span style="font-weight:700;">เปิดระบบทิป & สติ๊กเกอร์</span>
        </label>
        <div style="font-size:11.5px; color:var(--ink2); margin:0 0 12px 28px;">ปิด = ปุ่มทิป/ของขวัญหายจากหน้าออเดอร์และไลฟ์ทันที · ประวัติและเงินที่ส่งไปแล้วไม่เปลี่ยน</div>

        <label style="display:flex; align-items:center; gap:10px; min-height:44px; cursor:pointer;">
            <input type="hidden" name="pin_required" value="0">
            <input type="checkbox" name="pin_required" value="1" @checked($v('pin_required', 'gifts.pin_required'))>
            <span style="font-weight:700;">🔐 ต้องใส่ PIN กระเป๋าเงินก่อนส่ง</span>
        </label>
        <div style="font-size:11.5px; color:var(--ink2); margin:0 0 12px 28px;">กันกดส่งพลาด · กรอกผิด 5 ครั้งกระเป๋าล็อก 30 นาที (ตัวนับเดียวกับถอน/โอน) · ผู้ที่ยังไม่มี PIN จะถูกพาไปตั้งก่อน</div>

        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:14px;">
            @foreach($fields as [$name, $key, $type, $min, $max, $step, $hint])
                <div>
                    <label for="gf-{{ $name }}" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">{{ $labels[$key] }}</label>
                    <input id="gf-{{ $name }}" type="{{ $type }}" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" required
                           class="tp-input" style="width:100%; min-height:44px;" value="{{ $v($name, $key) }}">
                    <div style="font-size:11.5px; color:var(--ink2); margin-top:4px;">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        <div style="margin-top:16px;">
            <button type="submit" class="tp-btn tp-btn-primary" style="min-height:44px; padding:0 22px;"><i class="fas fa-save"></i> บันทึกค่าตั้ง</button>
        </div>
    </form>

    {{-- แคตตาล็อก --}}
    <div class="tp-card" style="padding:20px;" x-data="{ adding: false }">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
            <div class="tp-section-h"><i class="fas fa-icons" style="color:var(--accent2);"></i> แคตตาล็อกสติ๊กเกอร์
                <a href="{{ route('admin.gifts.cosmetics.index') }}" style="font-size:12px; font-weight:700; margin-left:10px; color:var(--accent2);">🏅 จัดการของแต่งเกียรติยศ →</a></div>
            <button type="button" class="tp-btn tp-btn-primary" style="min-height:44px; padding:0 18px;" @click="adding = !adding">
                <i class="fas fa-plus"></i> เพิ่มสติ๊กเกอร์
            </button>
        </div>

        <form x-show="adding" x-cloak method="POST" action="{{ route('admin.gifts.items.store') }}"
              style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:10px; padding:12px; border:1px dashed var(--line, #d8c9a3); border-radius:12px; margin-bottom:14px;">
            @csrf
            @include('admin.gifts._item-fields', ['item' => null])
            <div style="display:flex; align-items:flex-end;">
                <button type="submit" class="tp-btn tp-btn-primary" style="min-height:44px; width:100%;">บันทึก</button>
            </div>
        </form>

        <div style="overflow-x:auto;">
            <table class="tp-table" cellpadding="8" style="width:100%; min-width:900px; font-size:13px;">
                <thead>
                    <tr>
                        <th style="text-align:left;">สติ๊กเกอร์</th>
                        <th style="text-align:left;" colspan="2">แก้ไข</th>
                        <th style="text-align:right;">ส่งแล้ว</th>
                        <th style="text-align:right;">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr style="{{ $item->is_active ? '' : 'opacity:.55;' }}">
                            <td style="white-space:nowrap; vertical-align:top; padding-top:14px;">
                                <span style="font-size:26px;">{{ $item->emoji }}</span>
                                <strong>{{ $item->name_th }}</strong>
                                <div style="font-size:11.5px; color:var(--ink2);">{{ $item->code }} · {{ $tierLabels[$item->tier] ?? $item->tier }} · ฿{{ number_format((float) $item->price_thb, 2) }}</div>
                            </td>
                            <td colspan="2">
                                <form id="gift-item-{{ $item->id }}" method="POST" action="{{ route('admin.gifts.items.update', $item) }}"
                                      style="display:grid; grid-template-columns:repeat(auto-fit, minmax(110px, 1fr)); gap:8px;">
                                    @csrf
                                    @method('PUT')
                                    @include('admin.gifts._item-fields', ['item' => $item])
                                </form>
                            </td>
                            <td style="text-align:right; vertical-align:top; padding-top:14px;">{{ number_format($item->sends_count) }}</td>
                            <td style="text-align:right; vertical-align:top; white-space:nowrap;">
                                <button type="submit" form="gift-item-{{ $item->id }}" class="tp-btn tp-btn-primary" style="min-height:40px; padding:0 14px;">บันทึก</button>
                                <form method="POST" action="{{ route('admin.gifts.items.destroy', $item) }}" style="display:inline;"
                                      @submit="if (!confirm(@js($item->sends_count > 0 ? 'สติ๊กเกอร์นี้มีประวัติการส่ง ระบบจะปิดขายแทนการลบ ยืนยันไหม?' : 'ลบสติ๊กเกอร์ '.$item->name_th.' ยืนยันไหม?'))) { $event.preventDefault(); }">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn" style="min-height:40px; padding:0 14px; color:var(--tp-bad, #d9534f);">
                                        {{ $item->sends_count > 0 ? 'ปิดขาย' : 'ลบ' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center; padding:24px; color:var(--ink2);">ยังไม่มีสติ๊กเกอร์ — กด "เพิ่มสติ๊กเกอร์"</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- สมุดบัญชี --}}
    <div class="tp-card" style="padding:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:12px;">
            <div class="tp-section-h"><i class="fas fa-book" style="color:var(--accent2);"></i> ประวัติการส่ง</div>
            <form method="GET" action="{{ route('admin.gifts.index') }}" style="display:flex; gap:8px; flex-wrap:wrap;">
                <select name="role" class="tp-input" style="min-height:40px;">
                    <option value="">ผู้รับทุกประเภท</option>
                    @foreach($roleLabels as $roleKey => $roleLabel)
                        <option value="{{ $roleKey }}" @selected($role === $roleKey)>{{ $roleLabel }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $search }}" placeholder="ชื่อผู้ส่ง/ผู้รับ หรือเลขรายการ" class="tp-input" style="min-height:40px; min-width:200px;">
                <button type="submit" class="tp-btn" style="min-height:40px; padding:0 14px;"><i class="fas fa-search"></i> ค้นหา</button>
            </form>
        </div>

        <div style="overflow-x:auto;">
            <table class="tp-table" cellpadding="8" style="width:100%; min-width:900px; font-size:13px;">
                <thead>
                    <tr>
                        <th style="text-align:left;">#</th>
                        <th style="text-align:left;">เวลา</th>
                        <th style="text-align:left;">ผู้ส่ง → ผู้รับ</th>
                        <th style="text-align:left;">ของขวัญ</th>
                        <th style="text-align:left;">บริบท</th>
                        <th style="text-align:right;">ยอดส่ง</th>
                        <th style="text-align:right;">ค่าธรรมเนียม</th>
                        <th style="text-align:right;">ผู้รับได้</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ledger as $row)
                        <tr>
                            <td>{{ $row->id }}</td>
                            <td style="white-space:nowrap;">{{ $row->created_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                {{ $row->sender?->name ?? '—' }} <span style="color:var(--ink2);">→</span>
                                {{ $row->recipient?->name ?? '—' }}
                                <span class="tp-pill tp-pill-soft" style="padding:2px 8px; font-size:11px;">{{ $roleLabels[$row->recipient_role] ?? $row->recipient_role }}</span>
                            </td>
                            <td>
                                @if($row->gift_snapshot)
                                    {{ $row->gift_snapshot['emoji'] ?? '' }} {{ $row->gift_snapshot['name_th'] ?? '' }} x{{ $row->quantity }}
                                @else
                                    💸 ทิป
                                @endif
                                @if($row->message)
                                    <div style="font-size:11.5px; color:var(--ink2); max-width:260px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">“{{ $row->message }}”</div>
                                @endif
                            </td>
                            <td style="white-space:nowrap;">{{ $contextLabels[$row->context_type] ?? $row->context_type }} #{{ $row->context_id }}</td>
                            <td style="text-align:right;">฿{{ number_format((float) $row->amount_total, 2) }}</td>
                            <td style="text-align:right;">฿{{ number_format((float) $row->platform_fee, 2) }} <span style="color:var(--ink2); font-size:11px;">({{ rtrim(rtrim(number_format((float) $row->fee_percent, 2), '0'), '.') }}%)</span></td>
                            <td style="text-align:right; font-weight:700;">฿{{ number_format((float) $row->recipient_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="text-align:center; padding:24px; color:var(--ink2);">ยังไม่มีการส่งทิปหรือของขวัญ</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px;">{{ $ledger->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
