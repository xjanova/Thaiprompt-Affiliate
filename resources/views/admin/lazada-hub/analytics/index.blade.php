@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'อนาไลติก Lazada')

@section('content')
{{-- ════════════════════════════════════════════════════════════
     หน้า: Lazada Hub — อนาไลติกสายเงิน affiliate (ธีม V4 "นวลทองคำ")
     กรวยการแปลง · KPI · สาเหตุที่ยังไม่อนุมัติ · สุขภาพการ sync · ตารางท็อป

     🚨 กฎบนหน้าจอนี้: เงิน "ยืนยันแล้ว" กับ "รอยืนยัน" ต้องแยกกันเสมอ
        ห้ามเอามารวมเป็นตัวเลขเดียว เพราะ "ค่าคอมตามรายงาน" ≠ "เงินที่ได้รับจริง"
     ════════════════════════════════════════════════════════════ --}}
<x-royal.page-header title="อนาไลติกสายเงิน Affiliate" icon="fa-chart-line" sub="คลิก → ออเดอร์ → ลาซาด้าเคลียร์เงิน → จ่ายให้สมาชิก · ดูได้ว่าเงินติดอยู่ตรงไหน">
        <a href="{{ route('admin.lazada-hub.analytics.clicks') }}" class="tr-btn">
            <i class="fas fa-hand-pointer" aria-hidden="true"></i> <span>บันทึกการคลิก</span>
        </a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">

    {{-- ── ไม่มีแพลตฟอร์ม lazada ในระบบ ── --}}
    @if(! $platform)
        <div class="tr-card ![border-left:4px_solid_var(--tr-danger)] p-5">
            <div class="font-bold text-tr-ink mb-[4px]">
                <i class="fas fa-triangle-exclamation [color:var(--tr-danger)]"></i> ยังไม่มีแพลตฟอร์ม "lazada" ในฐานข้อมูล
            </div>
            <p class="text-tr-muted m-0 text-[.85rem] [line-height:1.7]">
                ตัวเลขทั้งหมดด้านล่างจึงเป็นศูนย์ — ต้องมีแถวแพลตฟอร์ม slug = <b>lazada</b> ก่อน ระบบถึงจะผูกลิงก์/ออเดอร์เข้าด้วยกันได้
            </p>
        </div>
    @endif

    {{-- ── ตัวกรองช่วงวันที่ ── --}}
    @php
        // ปุ่มลัดช่วงเวลา — คำนวณวันที่ล่วงหน้าใน @php กัน logic ซ้อนใน directive
        $today = \Carbon\Carbon::today();
        $presets = [
            ['label' => '7 วัน', 'days' => 7],
            ['label' => '30 วัน', 'days' => 30],
            ['label' => '90 วัน', 'days' => 90],
            ['label' => '1 ปี', 'days' => 365],
        ];
    @endphp
    <div class="tr-card flex !flex-wrap !items-center !gap-[12px] p-5">
        <div class="flex items-center gap-[8px] text-[.85rem] text-tr-ink">
            <i class="fas fa-calendar-days [color:var(--deep1)]"></i>
            <span>ช่วงข้อมูล</span>
            <b class="tr-num">{{ $filters['from'] }}</b>
            <span class="text-tr-muted">ถึง</span>
            <b class="tr-num">{{ $filters['to'] }}</b>
            <span class="tr-pill ![background:var(--surf)] !text-tr-muted !text-xs">{{ number_format($filters['days']) }} วัน</span>
        </div>

        <div class="flex gap-[6px] flex-wrap">
            @foreach($presets as $preset)
                @php
                    $presetFrom = $today->copy()->subDays($preset['days'] - 1)->toDateString();
                    $isActive = ($filters['from'] === $presetFrom && $filters['to'] === $today->toDateString());
                @endphp
                <a href="{{ route('admin.lazada-hub.analytics.index', ['from' => $presetFrom, 'to' => $today->toDateString()]) }}"
                   class="tr-btn tr-btn-sm"
                   style="{{ $isActive ? 'box-shadow:inset 0 0 0 2px var(--accent1);' : '' }}">
                    {{ $preset['label'] }}
                </a>
            @endforeach
        </div>

        <form class="[margin-left:auto] flex gap-[8px] flex-wrap items-center" method="GET">
            <input type="date" name="from" value="{{ $filters['from'] }}" class="tr-input tr-num ![width:auto] ![padding:8px_12px] !text-[.82rem]">
            <span class="text-tr-muted text-[.8rem]">ถึง</span>
            <input type="date" name="to" value="{{ $filters['to'] }}" class="tr-input tr-num ![width:auto] ![padding:8px_12px] !text-[.82rem]">
            <button class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-filter"></i> <span>กรอง</span></button>
        </form>
    </div>

    {{-- ══════════════════════════════════════════════════
         สุขภาพการ sync + ธงยืนยันชื่อฟิลด์ (สำคัญที่สุด)
         ══════════════════════════════════════════════════ --}}
    @php
        $mv = $syncHealth['mapping_verified'];
        $mvColor = $mv ? 'var(--tr-success)' : 'var(--tr-warning)';
    @endphp
    <div class="tr-card flex !flex-col !gap-[14px] p-5" style="border-left:5px solid {{ $mvColor }};">
        <div class="flex items-start gap-[12px] flex-wrap">
            <i class="fas {{ $mv ? 'fa-shield-halved' : 'fa-triangle-exclamation' }} text-[1.6rem] mt-[2px]" style="color:{{ $mvColor }};"></i>
            <div class="flex-1 min-w-[240px]">
                @if($mv)
                    <div class="font-extrabold text-tr-ink text-[1.05rem]">ยืนยันชื่อฟิลด์แล้ว — ระบบอนุมัติอัตโนมัติได้เมื่อผ่านด่านครบ</div>
                    <p class="text-tr-muted [margin:6px_0_0] text-[.85rem] [line-height:1.7]">
                        ออเดอร์ที่ลาซาด้าเคลียร์เงินให้เราแล้ว และผ่านด่านตรวจครบทุกข้อ จะถูกตั้งเป็น "อนุมัติ" ให้อัตโนมัติ
                        ส่วนการจ่ายเงินเข้าวอลเลตสมาชิกยังต้องมีคนกดเองอยู่
                    </p>
                @else
                    <div class="font-extrabold text-tr-ink text-[1.05rem]">โหมดปลอดภัย: ยังไม่ยืนยันชื่อฟิลด์จากลาซาด้า — ระบบจะไม่อนุมัติจ่ายอัตโนมัติ</div>
                    <p class="text-tr-muted [margin:6px_0_0] text-[.85rem] [line-height:1.7]">
                        ตอนนี้เรายัง "อ่านรายงานลาซาด้าไม่เป็น" (ชื่อฟิลด์ทุกตัวยังเป็นการเดา) ทุกออเดอร์จึงถูกค้างไว้ที่ <b>รออนุมัติ</b> เสมอ
                        เป็นค่าเริ่มต้นที่ตั้งใจให้เป็นแบบนี้ — จ่ายค่าคอมออกไปก่อนที่ลาซาด้าจะจ่ายให้เรา = บริษัทเสียเงินจริง
                    </p>
                @endif
                <div class="text-tr-muted mt-[8px] text-xs">
                    ธง: <code class="text-tr-ink">{{ $syncHealth['mapping_key'] }}</code>
                    = <b style="color:{{ $mvColor }};">{{ $mv ? 'เปิด' : 'ปิด' }}</b>
                    <span class="[opacity:.7]">(ตั้งค่าที่ตาราง mlm_global_settings)</span>
                </div>
            </div>
        </div>

        <hr class="h-px bg-tr-line">

        {{-- ตัวเลขการ sync --}}
        <div class="grid [grid-template-columns:repeat(auto-fill,minmax(180px,1fr))] gap-[12px]">
            <div>
                <div class="text-tr-muted text-xs">sync ล่าสุดเมื่อ</div>
                <div class="tr-num font-bold text-tr-ink text-[.95rem]">
                    {{ $syncHealth['last_synced_at'] ? $syncHealth['last_synced_at']->format('d/m/Y H:i') : 'ยังไม่เคย sync' }}
                </div>
            </div>
            <div>
                <div class="text-tr-muted text-xs">ออเดอร์ที่ sync มาแล้ว</div>
                <div class="tr-num font-bold text-tr-ink text-[.95rem]">
                    {{ number_format($syncHealth['synced_total']) }} / {{ number_format($syncHealth['orders_total']) }}
                </div>
            </div>
            <div>
                <div class="text-tr-muted text-xs">สถานะที่ถือว่า "เคลียร์เงินแล้ว"</div>
                <div class="font-bold text-tr-ink text-[.8rem]">
                    {{ implode(' · ', $syncHealth['settled_statuses']) }}
                </div>
            </div>
        </div>

        {{-- ชื่อฟิลด์จริงที่ลาซาด้าส่งมา (กุญแจปลดล็อกการล็อก mapping) --}}
        <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] rounded-[12px]">
            <div class="font-bold text-tr-ink text-[.85rem] mb-[8px]">
                <i class="fas fa-key [color:var(--deep1)]"></i> ชื่อฟิลด์จริงที่ลาซาด้าส่งมา
            </div>
            @if(empty($syncHealth['discovered_keys']))
                <p class="text-tr-muted m-0 text-[.82rem] [line-height:1.7]">
                    ยังไม่เคยเห็นแถวจริงสักแถว (รายงาน conversion คืนข้อมูล 0 แถวมาตลอด)
                    <br>
                    เมื่อมีแถวแรกเข้ามา ระบบจะเก็บแถวดิบไว้ใน <code>order_data.lazada_raw</code> แล้วชื่อฟิลด์จะขึ้นมาแสดงตรงนี้เอง
                    — เอาไปล็อก mapping แล้วค่อยเปิดธงยืนยัน
                </p>
            @else
                <p class="text-tr-muted [margin:0_0_8px] text-[.78rem]">
                    จากออเดอร์ล่าสุด <b class="tr-num text-tr-ink">{{ $syncHealth['discovered_from'] }}</b>
                    · พบ {{ number_format(count($syncHealth['discovered_keys'])) }} ฟิลด์
                </p>
                <div class="flex flex-wrap gap-[6px]">
                    @foreach($syncHealth['discovered_keys'] as $key)
                        <span class="tr-pill tr-num ![background:var(--surf)] !text-tr-ink !text-xs">{{ $key }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════
         กรวยการแปลง (หัวใจของหน้านี้)
         ══════════════════════════════════════════════════ --}}
    <div class="tr-card flex !flex-col !gap-[14px] p-5">
        <div class="flex items-center justify-between gap-[12px] flex-wrap">
            <div class="text-base font-semibold"><i class="fas fa-filter-circle-dollar [color:var(--deep1)]"></i> กรวยการแปลง</div>
            <span class="text-tr-muted text-xs">ขั้น 1–2 นับเป็น "คลิก" · ขั้น 3–4 นับเป็น "ออเดอร์"</span>
        </div>

        {{-- ⚠️ ซ่อนกรวยได้ก็ต่อเมื่อ "ไม่มีอะไรเลย" จริงๆ
             เดิมเช็คแค่จำนวนคลิก → ถ้ามีออเดอร์เข้ามาแล้วแต่ยังจับคู่คลิกไม่ได้
             (ซึ่งเป็นสภาพที่เป็นไปได้มากที่สุดตอนนี้) กรวยจะหายทั้งอัน
             ทั้งที่ขั้น 3-4 นับจาก "ออเดอร์" ซึ่งไม่ได้ขึ้นกับ click log เลย --}}
        @php $funnelAllZero = collect($funnel)->every(fn ($s) => ($s['count'] ?? 0) === 0); @endphp
        @if($funnelAllZero)
            <div class="text-center [padding:28px_16px] text-tr-muted">
                <i class="fas fa-hand-pointer text-[2rem] [opacity:.35]"></i>
                <p class="[margin:12px_0_0] text-[.9rem]">ยังไม่มีคลิกในช่วงวันที่ที่เลือก</p>
                <p class="text-tr-muted [margin:6px_0_0] text-[.8rem]">
                    คลิกจะถูกบันทึกเมื่อลูกค้ากดลิงก์ <code>/go/{short_code}</code> ของสมาชิก — ลองขยายช่วงวันที่ดู
                </p>
            </div>
        @else
            <div class="flex flex-col gap-[12px]">
                @foreach($funnel as $i => $step)
                    <div>
                        <div class="flex [align-items:baseline] justify-between gap-[10px] flex-wrap mb-[5px]">
                            <div class="flex items-center gap-[8px] min-w-0">
                                <span class="tr-pill tr-num ![color:var(--tr-surface)] !text-xs" style="background:{{ $step['color'] }};">{{ $i + 1 }}</span>
                                <i class="fas {{ $step['icon'] }} text-[.85rem]" style="color:{{ $step['color'] }};"></i>
                                <span class="font-bold text-tr-ink text-[.9rem]">{{ $step['label'] }}</span>
                            </div>
                            <div class="flex [align-items:baseline] gap-[10px]">
                                <span class="tr-num font-extrabold text-tr-ink text-[1.05rem]">{{ number_format($step['count']) }}</span>
                                <span class="text-tr-muted text-xs">{{ $step['unit'] }}</span>
                                @if($step['pct_prev'] !== null)
                                    <span class="tr-pill tr-num ![background:var(--surf)] !text-tr-muted !text-xs">
                                        {{ number_format($step['pct_prev'], 2) }}% จากขั้นก่อน
                                    </span>
                                @endif
                            </div>
                        </div>
                        <div class="rounded-lg border border-tr-border bg-tr-sunken h-[14px] rounded-[9px] overflow-hidden [background:var(--surf)]">
                            <div class="h-full rounded-[9px] [transition:width_.4s_ease]" style="width:{{ $step['width'] }}%; background:{{ $step['color'] }};"></div>
                        </div>
                        <div class="text-tr-muted text-xs mt-[4px]">{{ $step['hint'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- 🚨 ตัวเลขที่ต้องเห็น: ลาซาด้าบอกเคลียร์แล้ว แต่ด่านอื่นยังไม่ผ่าน --}}
        @if($orderStates['settled_but_blocked'] > 0)
            <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:11px_14px] rounded-[12px] [border-left:3px_solid_var(--tr-warning)]">
                <span class="text-tr-ink text-[.85rem]">
                    <i class="fas fa-circle-exclamation [color:var(--tr-warning)]"></i>
                    ลาซาด้าบอกว่าเคลียร์เงินแล้ว แต่ยังไม่อนุมัติเพราะติดด่านอื่น:
                    <b class="tr-num">{{ number_format($orderStates['settled_but_blocked']) }}</b> ออเดอร์
                </span>
                <div class="text-tr-muted text-xs mt-[4px]">ดูสาเหตุรายข้อได้ที่หัวข้อ "ทำไมยังไม่อนุมัติ" ด้านล่าง</div>
            </div>
        @endif
    </div>

    {{-- ══════════════════════════════════════════════════
         KPI
         ══════════════════════════════════════════════════ --}}
    <div>
        <div class="text-tr-muted text-xs font-bold [text-transform:uppercase] [letter-spacing:.06em] mb-[10px]">
            ตัวชี้วัดหลัก · ตัวเลขเงินระบุกำกับเสมอว่า "ยืนยันแล้ว" หรือ "รอยืนยัน"
        </div>
        <div class="tr-card tr-stats">
            @foreach($kpis as $kpi)
                <div class="tr-stat">
                    <i class="fas {{ $kpi['icon'] }}" aria-hidden="true"></i>
                    <span class="tr-stat-t">
                        <span class="tr-stat-l">{{ $kpi['label'] }}</span>
                        <span class="tr-stat-v">
                            <b>{{ $kpi['value'] }}</b>
                            @if($kpi['badge'])<span class="tr-pill {{ $kpi['badge'] === 'ยืนยันแล้ว' ? 'is-success' : 'is-warning' }}">{{ $kpi['badge'] }}</span>@endif
                        </span>
                        <span class="tr-hint">{{ $kpi['hint'] }}</span>
                    </span>
                </div>
            @endforeach
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════
         ทำไมยังไม่อนุมัติ
         ══════════════════════════════════════════════════ --}}
    <div class="tr-card flex !flex-col !gap-[12px] p-5">
        <div class="flex items-center justify-between gap-[12px] flex-wrap">
            <div class="text-base font-semibold"><i class="fas fa-circle-question [color:var(--tr-warning)]"></i> ทำไมยังไม่อนุมัติ</div>
            <span class="tr-pill ![background:var(--surf)] !text-tr-muted !text-xs">
                ออเดอร์รออนุมัติ <b class="tr-num text-tr-ink">{{ number_format($gateBreakdown['pending_total']) }}</b>
            </span>
        </div>

        @if($gateBreakdown['is_fallback'])
            <div class="text-tr-muted text-xs">
                <i class="fas fa-circle-info"></i>
                ฐานข้อมูลนี้อ่านฟิลด์ JSON ด้วยคำสั่ง SQL ไม่ได้ — ตัวเลขด้านล่างนับจากออเดอร์ล่าสุดไม่เกิน
                {{ number_format($gateBreakdown['scan_limit']) }} รายการ
            </div>
        @endif

        @if($gateBreakdown['pending_total'] === 0)
            <div class="text-center [padding:24px_16px] text-tr-muted">
                <i class="fas fa-circle-check text-[1.8rem] [opacity:.35]"></i>
                <p class="[margin:10px_0_0] text-[.9rem]">ไม่มีออเดอร์ค้างรออนุมัติในช่วงนี้</p>
            </div>
        @elseif(empty($gateBreakdown['reasons']))
            <div class="text-tr-muted text-[.85rem] [line-height:1.7]">
                มีออเดอร์ค้างอยู่ แต่อ่านสาเหตุจากด่านตรวจไม่ได้ — ตรวจข้อมูลดิบที่
                <a class="[color:var(--deep1)]" href="{{ route('admin.marketplace.orders.index') }}">หน้าออเดอร์</a> โดยตรง
            </div>
        @else
            <div class="flex flex-col gap-[9px]">
                @foreach($gateBreakdown['reasons'] as $reason)
                    <div>
                        <div class="flex [align-items:baseline] justify-between gap-[10px] flex-wrap">
                            <span class="text-tr-ink text-[.86rem]">
                                <i class="fas fa-xmark [color:var(--tr-danger)]"></i> {{ $reason['label'] }}
                            </span>
                            <span class="whitespace-nowrap">
                                <b class="tr-num text-tr-ink">{{ number_format($reason['count']) }}</b>
                                <span class="text-tr-muted text-[.76rem]">ออเดอร์ ({{ number_format($reason['pct'], 1) }}%)</span>
                            </span>
                        </div>
                        <div class="rounded-lg border border-tr-border bg-tr-sunken h-[8px] rounded-[6px] overflow-hidden [background:var(--surf)] mt-[4px]">
                            <div class="h-full [background:var(--tr-warning-fill)] rounded-[6px]" style="width:{{ min(100, $reason['pct']) }}%;"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <p class="text-tr-muted m-0 text-xs [line-height:1.7]">
                * ออเดอร์หนึ่งใบตกได้หลายด่านพร้อมกัน ผลรวมจึงมากกว่าจำนวนออเดอร์ค้างได้
                · เงินที่ยังไม่ยืนยันรวม <b class="tr-num [color:var(--tr-warning)]">฿{{ number_format($orderStates['commission_unconfirmed'], 2) }}</b>
            </p>
        @endif
    </div>

    {{-- ══════════════════════════════════════════════════
         ตารางท็อป
         ══════════════════════════════════════════════════ --}}
    <div class="grid [grid-template-columns:repeat(auto-fit,minmax(320px,1fr))] gap-[14px]">

        {{-- สินค้าที่ทำเงินได้ดีที่สุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_16px] flex items-center justify-between gap-[8px]">
                <div class="text-base font-semibold"><i class="fas fa-trophy [color:var(--deep1)]"></i> สินค้าที่ทำเงินได้ดีที่สุด</div>
                <span class="tr-pill ![background:var(--tr-success-fill)] !text-white !text-xs">ยืนยันแล้ว</span>
            </div>
            @if($topProducts->isEmpty())
                <div class="text-center [padding:30px_16px] text-tr-muted">
                    <i class="fas fa-box-open text-[1.6rem] [opacity:.35]"></i>
                    <p class="[margin:10px_0_0] text-[.86rem]">ยังไม่มีสินค้าที่ค่าคอมถูกยืนยันในช่วงนี้</p>
                </div>
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr>
                                <th>สินค้า</th>
                                <th class="num">ออเดอร์</th>
                                <th class="num">ยอดขาย</th>
                                <th class="num">ค่าคอม</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($topProducts as $row)
                                <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                    <td class="text-tr-ink max-w-[230px]" data-label="สินค้า">
                                        <div class="overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">
                                            {{ $row->product_name ?: 'สินค้า #'.$row->product_id.' (ไม่พบในแคตตาล็อก)' }}
                                        </div>
                                    </td>
                                    <td data-label="ออเดอร์" class="num text-tr-muted">{{ number_format((int) $row->orders_count) }}</td>
                                    <td data-label="ยอดขาย" class="num text-tr-muted">฿{{ number_format((float) $row->sales_sum, 2) }}</td>
                                    <td data-label="ค่าคอม" class="num font-bold [color:var(--tr-success)]">฿{{ number_format((float) $row->commission_sum, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- สมาชิกที่แนะนำได้ดีที่สุด --}}
        <div class="tr-card !p-0 !overflow-hidden">
            <div class="[padding:14px_16px] flex items-center justify-between gap-[8px]">
                <div class="text-base font-semibold"><i class="fas fa-user-group [color:var(--deep1)]"></i> สมาชิกที่แนะนำได้ดีที่สุด</div>
                <span class="tr-pill ![background:var(--tr-success-fill)] !text-white !text-xs">ยืนยันแล้ว</span>
            </div>
            @if($topAffiliates->isEmpty())
                <div class="text-center [padding:30px_16px] text-tr-muted">
                    <i class="fas fa-user-slash text-[1.6rem] [opacity:.35]"></i>
                    <p class="[margin:10px_0_0] text-[.86rem]">ยังไม่มีสมาชิกที่ค่าคอมถูกยืนยันในช่วงนี้</p>
                </div>
            @else
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead>
                            <tr>
                                <th>สมาชิก</th>
                                <th class="num">ออเดอร์</th>
                                <th class="num">ยอดขาย</th>
                                <th class="num">ค่าคอม</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($topAffiliates as $row)
                                <tr class="[border-top:1px_solid_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                    <td class="text-tr-ink max-w-[230px]" data-label="สมาชิก">
                                        <div class="overflow-hidden [text-overflow:ellipsis] whitespace-nowrap">
                                            {{ $row->user_name ?: 'สมาชิก #'.$row->user_id }}
                                            <span class="text-tr-muted tr-num !text-xs">#{{ $row->user_id }}</span>
                                        </div>
                                    </td>
                                    <td data-label="ออเดอร์" class="num text-tr-muted">{{ number_format((int) $row->orders_count) }}</td>
                                    <td data-label="ยอดขาย" class="num text-tr-muted">฿{{ number_format((float) $row->sales_sum, 2) }}</td>
                                    <td data-label="ค่าคอม" class="num font-bold [color:var(--tr-success)]">฿{{ number_format((float) $row->commission_sum, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- ── สรุปสถานะออเดอร์ + ทางลัด ── --}}
    <div class="tr-card flex !flex-wrap !items-center !gap-[14px] p-5">
        <span class="text-[.84rem] text-tr-muted">ออเดอร์ในช่วงนี้ <b class="tr-num text-tr-ink">{{ number_format($orderStates['total']) }}</b></span>
        <span class="text-[.84rem] text-tr-muted">ยืนยันแล้ว <b class="tr-num [color:var(--tr-success)]">{{ number_format($orderStates['settled']) }}</b></span>
        <span class="text-[.84rem] text-tr-muted">รออนุมัติ <b class="tr-num [color:var(--tr-warning)]">{{ number_format($orderStates['pending']) }}</b></span>
        <span class="text-[.84rem] text-tr-muted">ยกเลิก <b class="tr-num [color:var(--tr-danger)]">{{ number_format($orderStates['cancelled']) }}</b></span>
        <div class="[margin-left:auto] flex gap-[8px] flex-wrap">
            <a href="{{ route('admin.marketplace.orders.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-receipt"></i> <span>ออเดอร์ทั้งหมด</span></a>
            <a href="{{ route('admin.marketplace.commissions.index') }}" class="tr-btn tr-btn-sm"><i class="fas fa-coins"></i> <span>ค่าคอมมิชชั่น</span></a>
        </div>
    </div>
</div>
@endsection
