@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'บันทึกการคลิก Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — บันทึกการคลิก (ธีม V4 "นวลทองคำ")
     ตารางดิบของ marketplace_link_clicks + ฟิลเตอร์ ช่วงวันที่ / สมาชิก / เฉพาะที่แปลงแล้ว

     🔒 ความเป็นส่วนตัว: IP ถูกปิดบังชุดท้ายเสมอ (ดูพอให้แยกเครื่องได้ แต่ไม่ระบุตัวบุคคล)
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="บันทึกการคลิก" icon="fa-arrow-pointer" sub="หลักฐานว่า “ใครกดลิงก์ไหน เมื่อไหร่” — เป็นตัวเดียวที่ใช้ระบุผู้แนะนำได้ เพราะลาซาด้าไม่รองรับ subId">
        <a href="{{ route('admin.lazada-hub.analytics.index') }}" class="tr-btn">
            <i class="fas fa-chart-line" aria-hidden="true"></i> <span>กลับหน้าอนาไลติก</span>
        </a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ── ไม่มีแพลตฟอร์ม lazada ── --}}
    @if(! $platform)
        <div class="tr-card ![border-left:4px_solid_var(--tr-danger)] !text-[.85rem] !text-tr-ink p-5">
            <i class="fas fa-triangle-exclamation [color:var(--tr-danger)]"></i>
            ยังไม่มีแพลตฟอร์ม "lazada" ในฐานข้อมูล — ตารางด้านล่างจึงว่างเสมอ
        </div>
    @endif

    {{-- ── ฟิลเตอร์ ── --}}
    <div class="tr-card p-5">
        <form class="flex flex-wrap gap-[10px] items-end" method="GET">
            <div>
                <label class="text-tr-muted block text-xs mb-[4px]">ตั้งแต่วันที่</label>
                <input type="date" name="from" value="{{ $filters['from'] }}" class="tr-input tr-num ![width:auto] ![padding:8px_12px] !text-[.82rem]">
            </div>
            <div>
                <label class="text-tr-muted block text-xs mb-[4px]">ถึงวันที่</label>
                <input type="date" name="to" value="{{ $filters['to'] }}" class="tr-input tr-num ![width:auto] ![padding:8px_12px] !text-[.82rem]">
            </div>
            <div>
                <label class="text-tr-muted block text-xs mb-[4px]">สมาชิก</label>
                <select name="user_id" class="tr-select ![width:auto] !min-w-[170px] ![padding:8px_12px] !text-[.82rem]">
                    <option value="0">ทุกคน</option>
                    @foreach($members as $member)
                        <option value="{{ $member->id }}" @selected($filters['user_id'] === (int) $member->id)>
                            {{ $member->name ?: 'สมาชิก #'.$member->id }}
                        </option>
                    @endforeach
                </select>
            </div>
            <label class="flex items-center gap-[8px] text-[.84rem] text-tr-ink cursor-pointer pb-[9px]">
                <input class="w-[17px] h-[17px] [accent-color:var(--accent1)]" type="checkbox" name="converted" value="1" @checked($filters['converted'])>
                เฉพาะที่แปลงเป็นออเดอร์แล้ว
            </label>
            <button class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-filter"></i> <span>กรอง</span></button>
            <a href="{{ route('admin.lazada-hub.analytics.clicks') }}" class="tr-btn tr-btn-sm"><i class="fas fa-rotate-left"></i> <span>ล้าง</span></a>
        </form>

        @if(count($members) >= 200)
            <div class="text-tr-muted text-xs mt-[8px]">
                * รายชื่อสมาชิกในตัวเลือกแสดงได้สูงสุด 200 คน (เรียงตามชื่อ)
            </div>
        @endif
    </div>

    {{-- ── ตาราง ── --}}
    @if($clicks->total() === 0)
        <div class="tr-card !text-center ![padding:40px_20px] !text-tr-muted">
            <i class="fas fa-hand-pointer text-[2rem] [opacity:.35]"></i>
            <p class="[margin:12px_0_0] text-[.95rem]">ยังไม่มีบันทึกการคลิกตามเงื่อนไขที่เลือก</p>
            <p class="text-tr-muted [margin:8px_0_0] text-[.82rem] [line-height:1.7]">
                ระบบจะบันทึกทุกครั้งที่ลูกค้ากดลิงก์ <code>/go/{short_code}</code> ของสมาชิกแล้วถูกส่งต่อไปลาซาด้า
                <br>ถ้ายังไม่มีเลย แปลว่ายังไม่มีใครกดลิงก์ หรือช่วงวันที่ที่เลือกแคบเกินไป
            </p>
        </div>
    @else
        <div class="tr-card flex !flex-wrap !items-center !gap-[14px] p-5">
            <span class="text-[.85rem] text-tr-muted">
                พบทั้งหมด <b class="tr-num text-tr-ink">{{ number_format($clicks->total()) }}</b> คลิก
            </span>
            <span class="text-tr-muted text-[.78rem]">
                หน้า {{ number_format($clicks->currentPage()) }} / {{ number_format($clicks->lastPage()) }}
            </span>
        </div>

        <div class="tr-card !p-0 !overflow-hidden">
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>เวลา</th>
                            <th>สมาชิก</th>
                            <th>สินค้า</th>
                            <th class="text-center">ไม่ซ้ำ?</th>
                            <th class="text-center">แปลงเป็นออเดอร์?</th>
                            <th>ออเดอร์</th>
                            <th>IP</th>
                            <th>อ้างอิงจาก</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($clicks as $click)
                            @php
                                // ── ปิดบัง IP ชุดท้าย (นโยบายความเป็นส่วนตัว) ──
                                $rawIp = trim((string) ($click->ip_address ?? ''));

                                if ($rawIp === '') {
                                    $shownIp = '—';
                                } elseif (str_contains($rawIp, ':')) {
                                    // IPv6: ตัด 2 กลุ่มท้ายทิ้ง
                                    $parts = explode(':', $rawIp);
                                    $parts = array_slice($parts, 0, max(1, count($parts) - 2));
                                    $shownIp = implode(':', $parts).':xxxx';
                                } else {
                                    $parts = explode('.', $rawIp);
                                    if (count($parts) === 4) {
                                        $parts[3] = 'xxx';
                                        $shownIp = implode('.', $parts);
                                    } else {
                                        $shownIp = 'ซ่อนไว้';
                                    }
                                }

                                // ── แหล่งอ้างอิง: โชว์แค่ชื่อโดเมน (สั้นและไม่หลุด query string) ──
                                $referer = trim((string) ($click->referer_url ?? ''));
                                $refererHost = $referer !== '' ? (parse_url($referer, PHP_URL_HOST) ?: null) : null;

                                $link = $click->affiliateLink;
                                $memberName = $link?->user?->name;
                                $productName = $link?->product?->name;
                            @endphp
                            <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                {{-- เวลา --}}
                                <td class="text-tr-ink whitespace-nowrap" data-label="เวลา">
                                    {{ $click->clicked_at ? $click->clicked_at->format('d/m/Y H:i:s') : '—' }}
                                </td>

                                {{-- สมาชิก --}}
                                <td class="text-tr-ink" data-label="สมาชิก">
                                    @if($link)
                                        <div class="max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">
                                            {{ $memberName ?: 'สมาชิก #'.$link->user_id }}
                                        </div>
                                        <div class="text-tr-muted tr-num !text-xs">
                                            #{{ $link->user_id }} · {{ $link->short_code }}
                                        </div>
                                    @else
                                        <span class="text-tr-muted">ลิงก์ถูกลบแล้ว</span>
                                    @endif
                                </td>

                                {{-- สินค้า --}}
                                <td class="text-tr-ink" data-label="สินค้า">
                                    <div class="max-w-[250px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">
                                        @if($productName)
                                            {{ $productName }}
                                        @elseif($link)
                                            <span class="text-tr-muted">สินค้า #{{ $link->product_id }} (ไม่พบในแคตตาล็อก)</span>
                                        @else
                                            <span class="text-tr-muted">—</span>
                                        @endif
                                    </div>
                                </td>

                                {{-- ไม่ซ้ำ? --}}
                                <td class="text-center" data-label="ไม่ซ้ำ?">
                                    @if($click->is_unique_click)
                                        <span class="tr-pill ![background:var(--accent1)] !text-white !text-xs">ไม่ซ้ำ</span>
                                    @else
                                        <span class="tr-pill ![background:var(--surf)] !text-tr-muted !text-xs">ซ้ำ</span>
                                    @endif
                                </td>

                                {{-- แปลงเป็นออเดอร์? --}}
                                <td class="text-center" data-label="แปลงเป็นออเดอร์?">
                                    @if($click->converted)
                                        <span class="tr-pill ![background:var(--tr-success-fill)] !text-white !text-xs">แปลงแล้ว</span>
                                    @else
                                        <span class="tr-pill ![background:var(--surf)] !text-tr-muted !text-xs">ยัง</span>
                                    @endif
                                </td>

                                {{-- ออเดอร์ --}}
                                <td data-label="ออเดอร์">
                                    @if($click->order_id)
                                        <a href="{{ route('admin.marketplace.orders.show', $click->order_id) }}"
                                           class="tr-num [color:var(--deep1)] no-underline">
                                            #{{ $click->order_id }}
                                        </a>
                                    @else
                                        <span class="text-tr-muted">—</span>
                                    @endif
                                </td>

                                {{-- IP (ปิดบังชุดท้าย) --}}
                                <td class="text-tr-muted whitespace-nowrap" data-label="IP">{{ $shownIp }}</td>

                                {{-- อ้างอิงจาก --}}
                                <td class="text-tr-muted" data-label="อ้างอิงจาก">
                                    <div class="max-w-[170px] overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">
                                        {{ $refererHost ?: 'เข้าตรง' }}
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $clicks->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
