{{--
    หน้าแอดมิน "ทิป & สติ๊กเกอร์ของขวัญ" (ธีม V4 นวลทองคำ — ตามหน้า admin/live)

    ตัวแปรจาก Admin\GiftAdminController::index():
      $values   ค่าตั้งทุกคีย์ของ GiftSettings::DEFAULTS [คีย์ => ค่า]
      $labels   ป้ายภาษาไทยของแต่ละคีย์
      $items    แคตตาล็อกสติ๊กเกอร์ (พร้อม sends_count)
      $ledger   สมุดบัญชีการส่ง (paginate)
      $stats    count_all / gross_all / fee_all / gross_30d / fee_30d / by_role
--}}
@extends('layouts.admin-royal')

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
<x-royal.page-header title="ทิป & สติ๊กเกอร์ของขวัญ" icon="fa-gift" sub="ทิปและสติ๊กเกอร์จากหน้าออเดอร์และไลฟ์สด · เงินตัดจากกระเป๋าผู้ส่งเข้ากระเป๋าผู้รับทันที · ค่าธรรมเนียมเข้ากระเป๋า Platform (gift_platform_fee) · ไม่ส่งข้อความ LINE" />

<div class="space-y-4 md:space-y-5">

    {{-- ยอดรวม --}}
    @php
        $trStats = [
            ['label' => 'ส่งทั้งหมด (ครั้ง)', 'value' => number_format($stats['count_all']), 'icon' => 'fa-gift'],
            ['label' => 'ยอดส่งรวมทั้งหมด', 'value' => '฿'.number_format($stats['gross_all'], 2), 'icon' => 'fa-coins', 'note' => '30 วัน ฿'.number_format($stats['gross_30d'], 2)],
            ['label' => 'ค่าธรรมเนียม 30 วัน', 'value' => '฿'.number_format($stats['fee_30d'], 2), 'icon' => 'fa-percent', 'note' => 'รวม ฿'.number_format($stats['fee_all'], 2)],
        ];
        foreach ($roleLabels as $roleKey => $roleLabel) {
            $trStats[] = ['label' => $roleLabel.'ได้รับ', 'value' => '฿'.number_format((float) ($stats['by_role'][$roleKey]->received ?? 0), 2), 'icon' => 'fa-hand-holding-dollar', 'note' => number_format((int) ($stats['by_role'][$roleKey]->c ?? 0)).' ครั้ง'];
        }
    @endphp
    <x-royal.stats :items="$trStats" />

    {{-- ค่าตั้ง --}}
    <form method="POST" action="{{ route('admin.gifts.settings.update') }}" class="tr-card" autocomplete="off">
        @csrf
        <x-royal.section title="ค่าตั้ง" icon="fa-sliders">

        <label class="flex items-center gap-[10px] min-h-[44px] cursor-pointer">
            <input type="hidden" name="enabled" value="0">
            <input type="checkbox" name="enabled" value="1" @checked($v('enabled', 'gifts.enabled'))>
            <span class="font-bold">เปิดระบบทิป & สติ๊กเกอร์</span>
        </label>
        <div class="text-[11.5px] text-tr-muted [margin:0_0_12px_28px]">ปิด = ปุ่มทิป/ของขวัญหายจากหน้าออเดอร์และไลฟ์ทันที · ประวัติและเงินที่ส่งไปแล้วไม่เปลี่ยน</div>

        <label class="flex items-center gap-[10px] min-h-[44px] cursor-pointer">
            <input type="hidden" name="pin_required" value="0">
            <input type="checkbox" name="pin_required" value="1" @checked($v('pin_required', 'gifts.pin_required'))>
            <span class="font-bold"><i class="fas fa-lock" aria-hidden="true"></i> ต้องใส่ PIN กระเป๋าเงินก่อนส่ง</span>
        </label>
        <div class="text-[11.5px] text-tr-muted [margin:0_0_12px_28px]">กันกดส่งพลาด · กรอกผิด 5 ครั้งกระเป๋าล็อก 30 นาที (ตัวนับเดียวกับถอน/โอน) · ผู้ที่ยังไม่มี PIN จะถูกพาไปตั้งก่อน</div>

        <div class="grid [grid-template-columns:repeat(auto-fit,minmax(220px,1fr))] gap-[14px]">
            @foreach($fields as [$name, $key, $type, $min, $max, $step, $hint])
                <div>
                    <label class="block text-[12.5px] font-bold mb-[6px]" for="gf-{{ $name }}">{{ $labels[$key] }}</label>
                    <input id="gf-{{ $name }}" type="{{ $type }}" name="{{ $name }}" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" required
                           class="tr-input" value="{{ $v($name, $key) }}">
                    <div class="text-[11.5px] text-tr-muted mt-[4px]">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        </x-royal.section>
        <x-royal.savebar label="บันทึกค่าตั้ง" />
    </form>

    {{-- แคตตาล็อก --}}
    <div class="tp-card !p-[20px]" x-data="{ adding: false }">
        <div class="flex justify-between items-center gap-[10px] flex-wrap mb-[12px]">
            <div class="tp-section-h"><i class="fas fa-icons [color:var(--deep1)]"></i> แคตตาล็อกสติ๊กเกอร์
                <a class="text-[12px] font-bold ml-[10px] [color:var(--deep1)]" href="{{ route('admin.gifts.cosmetics.index') }}"><i class="fas fa-medal" aria-hidden="true"></i> จัดการของแต่งเกียรติยศ →</a></div>
            <button type="button" class="tp-btn tp-btn-primary !min-h-[44px] ![padding:0_18px]" @click="adding = !adding">
                <i class="fas fa-plus"></i> เพิ่มสติ๊กเกอร์
            </button>
        </div>

        <form class="grid [grid-template-columns:repeat(auto-fit,minmax(140px,1fr))] gap-[10px] p-[12px] [border:1px_dashed_var(--line,#d8c9a3)] rounded-[12px] mb-[14px]" x-show="adding" x-cloak method="POST" action="{{ route('admin.gifts.items.store') }}"
>
            @csrf
            @include('admin.gifts._item-fields', ['item' => null])
            <div class="flex items-end">
                <button type="submit" class="tp-btn tp-btn-primary !min-h-[44px] !w-full">บันทึก</button>
            </div>
        </form>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>สติ๊กเกอร์</th>
                        <th colspan="2">แก้ไข</th>
                        <th class="num">ส่งแล้ว</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr style="{{ $item->is_active ? '' : 'opacity:.55;' }}">
                            <td class="whitespace-nowrap pt-[14px]" data-label="สติ๊กเกอร์">
                                <span class="text-[26px]">{{ $item->emoji }}</span>
                                <strong>{{ $item->name_th }}</strong>
                                <div class="text-[11.5px] text-tr-muted">{{ $item->code }} · {{ $tierLabels[$item->tier] ?? $item->tier }} · ฿{{ number_format((float) $item->price_thb, 2) }}</div>
                            </td>
                            <td colspan="2">
                                <form class="grid [grid-template-columns:repeat(auto-fit,minmax(110px,1fr))] gap-[8px]" id="gift-item-{{ $item->id }}" method="POST" action="{{ route('admin.gifts.items.update', $item) }}"
>
                                    @csrf
                                    @method('PUT')
                                    @include('admin.gifts._item-fields', ['item' => $item])
                                </form>
                            </td>
                            <td data-label="แก้ไข" class="num pt-[14px]">{{ number_format($item->sends_count) }}</td>
                            <td data-label="ส่งแล้ว" class="num whitespace-nowrap">
                                <button type="submit" form="gift-item-{{ $item->id }}" class="tp-btn tp-btn-primary !min-h-[40px] ![padding:0_14px]">บันทึก</button>
                                <form class="inline" method="POST" action="{{ route('admin.gifts.items.destroy', $item) }}"
                                      data-confirm="{{ $item->sends_count > 0 ? 'สติ๊กเกอร์นี้มีประวัติการส่ง ระบบจะปิดขายแทนการลบ ยืนยันไหม?' : 'ลบสติ๊กเกอร์ '.$item->name_th.' ยืนยันไหม?' }}" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tp-btn !min-h-[40px] ![padding:0_14px] ![color:var(--tp-bad,var(--tr-danger))]">
                                        {{ $item->sends_count > 0 ? 'ปิดขาย' : 'ลบ' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty title="ยังไม่มีสติ๊กเกอร์ — กด &quot;เพิ่มสติ๊กเกอร์&quot;" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- สมุดบัญชี --}}
    <div class="tp-card !p-[20px]">
        <div class="flex justify-between items-center gap-[10px] flex-wrap mb-[12px]">
            <div class="tp-section-h"><i class="fas fa-book [color:var(--deep1)]"></i> ประวัติการส่ง</div>
            <x-royal.toolbar :action="route('admin.gifts.index')" search="q" placeholder="ชื่อผู้ส่ง/ผู้รับ หรือเลขรายการ">
            <select name="role" class="tr-select">
                    <option value="">ผู้รับทุกประเภท</option>
                    @foreach($roleLabels as $roleKey => $roleLabel)
                        <option value="{{ $roleKey }}" @selected($role === $roleKey)>{{ $roleLabel }}</option>
                    @endforeach
                </select>
        </x-royal.toolbar>
        </div>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>เวลา</th>
                        <th>ผู้ส่ง → ผู้รับ</th>
                        <th>ของขวัญ</th>
                        <th>บริบท</th>
                        <th class="num">ยอดส่ง</th>
                        <th class="num">ค่าธรรมเนียม</th>
                        <th class="num">ผู้รับได้</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ledger as $row)
                        <tr>
                            <td data-label="#">{{ $row->id }}</td>
                            <td class="whitespace-nowrap" data-label="เวลา">{{ $row->created_at?->format('d/m/Y H:i') }}</td>
                            <td data-label="ผู้ส่ง → ผู้รับ">
                                {{ $row->sender?->name ?? '—' }} <span class="text-tr-muted">→</span>
                                {{ $row->recipient?->name ?? '—' }}
                                <span class="tp-pill tp-pill-soft ![padding:2px_8px] !text-[11px]">{{ $roleLabels[$row->recipient_role] ?? $row->recipient_role }}</span>
                            </td>
                            <td data-label="ของขวัญ">
                                @if($row->gift_snapshot)
                                    {{ $row->gift_snapshot['emoji'] ?? '' }} {{ $row->gift_snapshot['name_th'] ?? '' }} x{{ $row->quantity }}
                                @else
                                    <i class="fas fa-coins" aria-hidden="true"></i> ทิป
                                @endif
                                @if($row->message)
                                    <div class="text-[11.5px] text-tr-muted max-w-[260px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">“{{ $row->message }}”</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap" data-label="บริบท">{{ $contextLabels[$row->context_type] ?? $row->context_type }} #{{ $row->context_id }}</td>
                            <td data-label="ยอดส่ง" class="num">฿{{ number_format((float) $row->amount_total, 2) }}</td>
                            <td data-label="ค่าธรรมเนียม" class="num">฿{{ number_format((float) $row->platform_fee, 2) }} <span class="text-tr-muted text-[11px]">({{ rtrim(rtrim(number_format((float) $row->fee_percent, 2), '0'), '.') }}%)</span></td>
                            <td data-label="ผู้รับได้" class="num font-bold">฿{{ number_format((float) $row->recipient_amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="full"><x-royal.empty title="ยังไม่มีการส่งทิปหรือของขวัญ" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-[12px]">{{ $ledger->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
