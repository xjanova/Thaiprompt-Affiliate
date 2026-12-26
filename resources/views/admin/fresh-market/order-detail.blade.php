{{--
 | รายละเอียดออเดอร์ตลาดไทยพร้อม (admin.fresh-market.orders.show) — ธีม V4
 | ตัวแปรจาก Admin\FreshMarketController@showOrder:
 |   $order (with buyer, seller.user, listing, riderJob.rider), $allowedActions (role admin จาก FreshMarketOrder::ACTIONS), $canRedispatch,
 |   $walletTransactions, $platformTransactions, $gpDebt (WalletDebt|null), $history (status_history)
 | การกระทำ (ทุกปุ่มมีโมดัลยืนยัน):
 |   POST orders.cancel {reason* ≥3} — คืนเงินเฉพาะยอดที่เก็บเข้าระบบจริง · POST orders.complete {reason?} — ปล่อยเงินให้ร้าน
 |   POST orders.redispatch — สร้างงานไรเดอร์ใหม่ (ออเดอร์พร้อมส่ง/ส่งไม่สำเร็จ)
--}}
@extends('layouts.admin-royal')

@section('title', 'ออเดอร์ #'.$order->order_number.' · ตลาดไทยพร้อม')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $paidIntoSystem = $order->payment_status === 'paid';
    $refundPreview = $paidIntoSystem ? max(0, round((float) $order->total_amount + (float) $order->delivery_fee - (float) $order->refunded_amount, 2)) : 0;
    $refTypeLabels = [
        \App\Services\FreshMarketService::REF_PAYMENT => 'ผู้ซื้อชำระเงิน',
        \App\Services\FreshMarketService::REF_REFUND => 'คืนเงินผู้ซื้อ',
        \App\Services\FreshMarketService::REF_PAYOUT => 'โอนเงินให้ร้าน',
        \App\Services\FreshMarketService::REF_CASHBACK => 'แคชแบ็คผู้ซื้อ',
        \App\Services\FreshMarketService::REF_COD_GP => 'หักค่า GP (COD)',
    ];
    $platformLabels = [
        \App\Services\FreshMarketService::PLATFORM_GP => 'ค่า GP',
        \App\Services\FreshMarketService::PLATFORM_GP_DEBT => 'ค่า GP (เก็บจากหนี้ค้าง)',
        \App\Services\FreshMarketService::PLATFORM_CASHBACK => 'จ่ายแคชแบ็ค',
        \App\Services\FreshMarketService::PLATFORM_REFERRAL => 'ค่าแนะนำ',
    ];
    $actorLabels = ['buyer' => 'ผู้ซื้อ', 'seller' => 'ร้านค้า', 'admin' => 'แอดมิน', 'system' => 'ระบบ', 'rider' => 'ไรเดอร์'];
    $txUserIds = $walletTransactions->pluck('user_id')->filter()->unique()->values()->all();
    $txUsers = $txUserIds !== [] ? \App\Models\User::withTrashed()->whereIn('id', $txUserIds)->pluck('name', 'id') : collect();
    $riderJob = $order->riderJob;
    // รายการสินค้าทั้งหมด (ออเดอร์หลายรายการ) — ออเดอร์เก่าที่ไม่มีแถว items โมเดลสร้างรายการเสมือนจากคอลัมน์เดิมให้
    $lineItems = $order->lineItems();
    // ปุ่มเรียกไรเดอร์ใหม่แสดงเฉพาะเมื่อไม่มีงานไรเดอร์ที่ยังวิ่งอยู่ (service ตรวจซ้ำอีกชั้น — RIDER_JOB_ACTIVE)
    $showRedispatch = $canRedispatch && (! $riderJob || $riderJob->isTerminal());
    $timeMarks = [
        ['created_at', 'สั่งซื้อ'], ['paid_at', 'ชำระเงิน'], ['accepted_at', 'ร้านรับออเดอร์'], ['preparing_at', 'เริ่มเตรียมของ'],
        ['ready_at', 'พร้อมส่ง/พร้อมรับ'], ['delivered_at', 'ส่งถึงผู้ซื้อ'], ['completed_at', 'เสร็จสิ้น'], ['cancelled_at', 'ยกเลิก'],
    ];
@endphp
<x-royal.page-header :title="'#'.$order->order_number" icon="fa-receipt" :sub="'สั่งเมื่อ '.($order->created_at?->thaidate('j M Y H:i')).' · '.$order->payment_method_label" :back="route('admin.fresh-market.orders')">
        @include('admin.order-chat._order-link', ['chatType' => 'fresh-market', 'chatOrderId' => $order->id])
    </x-royal.page-header>

    <div class="flex flex-wrap items-center gap-2 mb-4">
                    @include('admin.riders.partials.status', ['statusKind' => 'fm_order', 'statusValue' => $order->order_status, 'statusLabel' => $order->status_label])
                    @include('admin.riders.partials.status', ['statusKind' => 'payment', 'statusValue' => $order->payment_status, 'statusLabel' => $order->payment_status_label])
    </div>

<div x-data="{}" class="space-y-4 md:space-y-5">

    {{-- ⚖️ ร้านปฏิเสธ/ไม่กดรับออเดอร์ที่จ่ายแล้ว (2026-12-23) --}}
    @include('admin.shop-order-cases._order-link', ['socSource' => \App\Models\ShopOrderCase::SOURCE_FRESH, 'socOrderId' => $order->id])

    @if ($order->cancel_reason)
        <div class="tr-card ![padding:14px_18px] ![border-left:4px_solid_var(--w-bad)]">
            <div class="font-bold text-[13.5px]"><i class="fas fa-ban [color:var(--w-bad)]"></i> ยกเลิกโดย{{ $actorLabels[$order->cancelled_by] ?? ($order->cancelled_by ?: 'ไม่ทราบ') }}</div>
            <div class="text-[13px] mt-[4px]">{{ $order->cancel_reason }}</div>
        </div>
    @endif

    <div class="flex flex-wrap gap-[16px] items-start">

        {{-- ================= คอลัมน์หลัก ================= --}}
        <div class="[flex:3_1_560px] min-w-0 flex flex-col gap-[16px]">

            {{-- สินค้า + ยอดเงิน --}}
            <div class="tr-card !p-[20px]">
                <div class="text-base font-semibold mb-[12px]"><i class="fas fa-basket-shopping"></i> สินค้าและยอดเงิน</div>
                <div class="flex flex-col gap-[10px]">
                    @foreach ($lineItems as $item)
                        <div class="flex gap-[12px] items-center">
                            @if ($item->image_url)
                                <img class="w-[56px] h-[56px] rounded-[14px] object-cover [box-shadow:var(--raise)] flex-none" src="{{ $item->image_url }}" alt="" loading="lazy">
                            @else
                                <span class="rounded-lg border border-tr-border bg-tr-sunken w-[56px] h-[56px] rounded-[14px] grid place-items-center text-tr-muted flex-none"><i class="fas fa-carrot"></i></span>
                            @endif
                            <div class="flex-1 min-w-0">
                                @if ($item->listing_id)
                                    <a href="{{ route('admin.fresh-market.listings.show', $item->listing_id) }}" class="w1-link text-tr-ink text-[14px]">{{ $item->title }}</a>
                                @else
                                    <span class="font-bold">{{ $item->title }}</span>
                                @endif
                                @if ($item->optionsLabel() !== '')
                                    <div class="text-[12px] text-tr-muted"><i class="fas fa-list-check"></i> {{ $item->optionsLabel() }}</div>
                                @endif
                                @if ($item->note)
                                    <div class="text-[12px] text-tr-muted"><i class="fas fa-note-sticky"></i> {{ $item->note }}</div>
                                @endif
                                <div class="text-[12.5px] text-tr-muted">{{ number_format((int) $item->quantity) }} × ฿{{ number_format((float) $item->unit_price, 2) }}{{ $item->unit ? ' / '.$item->unit : '' }}</div>
                            </div>
                            <b class="tr-num text-[15px]">฿{{ number_format((float) $item->line_total, 2) }}</b>
                        </div>
                    @endforeach
                </div>

                <div class="h-px bg-tr-line [margin:14px_0]"></div>
                <div class="grid [grid-template-columns:1fr_auto] [gap:7px_12px] text-[13px]">
                    <span class="text-tr-muted">ค่าสินค้า</span><span class="tr-num">฿{{ number_format((float) $order->total_amount, 2) }}</span>
                    <span class="text-tr-muted">ค่าส่ง{{ $order->delivery_type === 'rider' ? ' (ไรเดอร์)' : '' }}</span><span class="tr-num">฿{{ number_format((float) $order->delivery_fee, 2) }}</span>
                    <span class="font-bold">ผู้ซื้อจ่ายรวม</span><b class="tr-num text-[16px]">฿{{ number_format($order->grand_total, 2) }}</b>
                </div>
                <div class="rounded-lg border border-tr-border bg-tr-sunken [padding:12px_14px] mt-[12px] grid [grid-template-columns:1fr_auto] [gap:6px_12px] text-[12.5px]">
                    <span class="text-tr-muted">ค่า GP แพลตฟอร์ม ({{ $order->gp_rate !== null ? rtrim(rtrim(number_format((float) $order->gp_rate, 2), '0'), '.') : '-' }}%)</span><span class="tr-num">฿{{ number_format((float) $order->platform_fee, 2) }}</span>
                    <span class="text-tr-muted">ร้านได้รับสุทธิ</span><b class="tr-num">฿{{ number_format((float) $order->seller_earning, 2) }}</b>
                    @if ((float) $order->cashback_amount > 0)
                        <span class="text-tr-muted">แคชแบ็คผู้ซื้อ {{ $order->cashback_processed ? '(จ่ายแล้ว)' : '(รอจ่ายเมื่อออเดอร์เสร็จ)' }}</span><span class="tr-num">฿{{ number_format((float) $order->cashback_amount, 2) }}</span>
                    @endif
                    @if ((float) $order->refunded_amount > 0)
                        <span class="text-tr-muted">คืนเงินผู้ซื้อแล้ว</span><b class="tr-num [color:color-mix(in_srgb,var(--w-violet)_74%,var(--ink))]">฿{{ number_format((float) $order->refunded_amount, 2) }}</b>
                    @endif
                    <span class="text-tr-muted">สถานะเงินพัก (escrow)</span><span>{{ ['held' => 'ระบบถือเงินไว้', 'released' => 'ปล่อยให้ร้านแล้ว', 'refunded' => 'คืนผู้ซื้อแล้ว'][$order->escrow_status] ?? ($order->escrow_status ?: 'ไม่มี (เก็บเงินปลายทาง)') }}</span>
                </div>
            </div>

            {{-- 💸 คืนเงินบางรายการ / หลังออเดอร์เสร็จ (2026-10-10) --}}
            @include('admin.refunds.partials.order-panel', ['refundOrder' => $order])

            {{-- การจัดส่ง --}}
            <div class="tr-card !p-[20px]">
                <div class="text-base font-semibold mb-[12px]"><i class="fas {{ $order->delivery_type === 'rider' ? 'fa-motorcycle' : 'fa-person-walking' }}"></i> การจัดส่ง · {{ $order->delivery_type === 'rider' ? 'ไรเดอร์ส่ง' : 'ลูกค้ามารับเอง' }}</div>
                @if ($order->delivery_type === 'rider')
                    <div class="grid [grid-template-columns:minmax(90px,auto)_1fr] [gap:7px_12px] text-[13px]">
                        <span class="text-tr-muted">ที่อยู่ส่ง</span><span>{{ $order->delivery_address ?: '-' }}</span>
                        <span class="text-tr-muted">พิกัด</span>
                        <span class="tr-num">
                            @if ($order->buyer_latitude && $order->buyer_longitude)
                                <a href="https://www.openstreetmap.org/?mlat={{ (float) $order->buyer_latitude }}&mlon={{ (float) $order->buyer_longitude }}#map=17/{{ (float) $order->buyer_latitude }}/{{ (float) $order->buyer_longitude }}" target="_blank" rel="noopener" class="w1-link">{{ number_format((float) $order->buyer_latitude, 5) }}, {{ number_format((float) $order->buyer_longitude, 5) }}</a>
                            @else
                                -
                            @endif
                        </span>
                        <span class="text-tr-muted">ระยะทาง</span><span class="tr-num">{{ $order->delivery_distance_km ? number_format((float) $order->delivery_distance_km, 2).' กม.' : '-' }}</span>
                        @if ($order->delivery_notes)
                            <span class="text-tr-muted">หมายเหตุ</span><span>{{ $order->delivery_notes }}</span>
                        @endif
                    </div>
                    @if ($riderJob)
                        <a href="{{ route('admin.rider-jobs.show', $riderJob) }}" class="tr-card hover:border-tr-gold-line !mt-[14px] !p-[14px] flex !items-center !gap-[12px] !no-underline !text-tr-ink ![border-left:4px_solid_var(--w-violet)]">
                            <span class="grid shrink-0 place-items-center rounded-xl border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-[40px] h-[40px] [background:var(--tr-primary)] [color:var(--tr-on-primary)]"><i class="fas fa-motorcycle"></i></span>
                            <span class="flex-1 min-w-0">
                                <b class="tr-num">งานไรเดอร์ #{{ $riderJob->job_number }}</b>
                                <span class="block text-[12px] text-tr-muted">{{ $riderJob->rider?->full_name ?? 'ยังไม่มีไรเดอร์รับงาน' }}{{ $riderJob->rider?->phone ? ' · '.$riderJob->rider->phone : '' }}</span>
                            </span>
                            @include('admin.riders.partials.status', ['statusKind' => 'job', 'statusValue' => $riderJob->status, 'statusLabel' => $riderJob->status_text])
                        </a>
                    @else
                        <p class="text-[12.5px] text-tr-muted [margin:12px_0_0]">ยังไม่มีงานไรเดอร์ — ระบบสร้างงานเมื่อร้านกด "พร้อมส่ง"</p>
                    @endif
                    {{-- (2026-12-20) ลูกค้าล็อกไรเดอร์คนโปรด: ใคร/เมื่อไร/สถานะล่าสุด --}}
                    @include('admin.partials.customer-rider-lock', ['order' => $order, 'crlStyle' => 'margin-top:14px;'])
                @else
                    <p class="text-[13px] text-tr-muted m-0">ผู้ซื้อมารับที่ร้านเอง — ร้านกด "ส่งมอบสินค้าแล้ว" เมื่อผู้ซื้อรับของ</p>
                @endif
            </div>

            {{-- รายการเงิน --}}
            <div class="tr-card !p-0 !overflow-hidden">
                <div class="text-base font-semibold [padding:14px_18px]"><i class="fas fa-money-bill-transfer"></i> รายการเงินของออเดอร์นี้</div>
                @if ($walletTransactions->isEmpty() && $platformTransactions->isEmpty())
                    <p class="[padding:0_18px_18px] m-0 text-[13px] text-tr-muted">ยังไม่มีรายการเงิน{{ $order->payment_method === 'cod' ? ' (เก็บเงินปลายทาง — เงินไม่ผ่านระบบจนกว่าจะปิดออเดอร์)' : '' }}</p>
                @else
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead>
                                <tr>
                                    <th>รายการ</th>
                                    <th>บัญชี</th>
                                    <th class="num">จำนวน</th>
                                    <th>เวลา</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($walletTransactions as $tx)
                                    <tr class="[box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                        <td data-label="รายการ">{{ $refTypeLabels[$tx->reference_type] ?? $tx->reference_type }} <span class="text-xs text-tr-muted">({{ $tx->type }})</span></td>
                                        <td data-label="บัญชี">วอลเลต {{ $txUsers[$tx->user_id] ?? '#'.$tx->user_id }}</td>
                                        <td data-label="จำนวน" class="num">฿{{ number_format((float) $tx->amount, 2) }}</td>
                                        <td class="text-tr-muted whitespace-nowrap" data-label="เวลา">{{ $tx->created_at?->thaidate('j M H:i') }}</td>
                                    </tr>
                                @endforeach
                                @foreach ($platformTransactions as $tx)
                                    <tr class="[box-shadow:inset_0_1px_0_color-mix(in_srgb,var(--ink2)_14%,transparent)]">
                                        <td data-label="รายการ">{{ $platformLabels[$tx->sub_type] ?? $tx->sub_type }} <span class="text-xs text-tr-muted">({{ $tx->type }})</span></td>
                                        <td data-label="บัญชี">กระเป๋าแพลตฟอร์ม</td>
                                        <td data-label="จำนวน" class="num">฿{{ number_format((float) $tx->amount, 2) }}</td>
                                        <td class="text-tr-muted whitespace-nowrap" data-label="เวลา">{{ $tx->created_at?->thaidate('j M H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($gpDebt)
                    <div class="rounded-lg border border-tr-border bg-tr-sunken [margin:0_18px_18px] [padding:10px_12px] text-[12.5px] [border-left:3px_solid_var(--w-warn)]">
                        <i class="fas fa-file-invoice-dollar [color:var(--w-warn)]"></i>
                        ค่า GP ค้างจากออเดอร์นี้ ฿{{ number_format((float) $gpDebt->original_amount, 2) }} · คงค้าง <b class="tr-num">฿{{ number_format((float) $gpDebt->remaining_amount, 2) }}</b> · {{ $gpDebt->status_label }}
                    </div>
                @endif
            </div>

            {{-- ประวัติสถานะ --}}
            <div class="tr-card !p-[20px]">
                <div class="text-base font-semibold mb-[12px]"><i class="fas fa-clock-rotate-left"></i> ประวัติการเปลี่ยนสถานะ</div>
                @forelse (array_reverse($history) as $entry)
                    <div class="flex gap-[12px] [padding:9px_0] [box-shadow:inset_0_-1px_0_color-mix(in_srgb,var(--ink2)_12%,transparent)]">
                        <span class="tr-num text-xs text-tr-muted w-[92px] flex-none">{{ isset($entry['at']) ? \Illuminate\Support\Carbon::parse($entry['at'])->timezone(config('app.timezone'))->format('d/m H:i:s') : '-' }}</span>
                        <div class="min-w-0 text-[13px]">
                            <b>{{ \App\Models\FreshMarketOrder::actionLabel((string) ($entry['action'] ?? '-')) }}</b>
                            @if (! empty($entry['to']))
                                <span class="text-tr-muted">→ {{ \App\Models\FreshMarketOrder::statusLabel($entry['to']) }}</span>
                            @endif
                            <span class="text-tr-muted">โดย{{ $actorLabels[$entry['by'] ?? ''] ?? ($entry['by'] ?? '-') }}</span>
                            @if (! empty($entry['reason']))
                                <div class="text-[12px] text-tr-muted">“{{ $entry['reason'] }}”</div>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="text-[13px] text-tr-muted m-0">ยังไม่มีประวัติ</p>
                @endforelse
            </div>
        </div>

        {{-- ================= คอลัมน์ข้าง ================= --}}
        <div class="[flex:1_1_300px] min-w-0 flex flex-col gap-[16px]">

            {{-- การจัดการ --}}
            <div class="tr-card !p-[18px]">
                <div class="text-base font-semibold mb-[12px]"><i class="fas fa-screwdriver-wrench"></i> จัดการออเดอร์</div>
                <div class="flex flex-col gap-[9px]">
                    @if (in_array('complete', $allowedActions, true))
                        <button type="button" class="tr-btn !w-full !text-white ![background:var(--tr-success-fill)]"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.orders.complete', $order), 'title' => 'ปิดออเดอร์แทนผู้ซื้อ', 'message' => 'ระบบจะปล่อยเงินให้ร้าน ฿'.number_format((float) $order->seller_earning, 2).' (ค่าสินค้าส่วนของร้าน) และจ่ายแคชแบ็ค/ค่าแนะนำตามเงื่อนไข — ทำซ้ำไม่ได้', 'reason' => 'optional', 'reasonLabel' => 'หมายเหตุ (บันทึกในประวัติ)', 'reasonValue' => 'แอดมินปิดออเดอร์แทนผู้ซื้อ', 'confirm' => 'ปิดออเดอร์', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                            <i class="fas fa-circle-check"></i> ปิดออเดอร์ (ปล่อยเงินให้ร้าน)
                        </button>
                    @endif
                    @if ($showRedispatch)
                        <button type="button" class="tr-btn tr-btn-primary !w-full"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.orders.redispatch', $order), 'title' => 'เรียกไรเดอร์ใหม่', 'message' => 'ระบบจะสร้างงานไรเดอร์ใหม่ให้ออเดอร์นี้และแจ้งไรเดอร์ใกล้ร้าน', 'reason' => 'none', 'confirm' => 'เรียกไรเดอร์ใหม่', 'tone' => 'gold', 'icon' => 'fa-motorcycle']))">
                            <i class="fas fa-motorcycle"></i> เรียกไรเดอร์ใหม่
                        </button>
                    @endif
                    @if (in_array('cancel', $allowedActions, true))
                        <button type="button" class="tr-btn !w-full ![color:var(--w-bad)]"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.fresh-market.orders.cancel', $order), 'title' => 'ยกเลิกออเดอร์ #'.$order->order_number, 'message' => $paidIntoSystem ? 'ระบบจะคืนเงินประมาณ ฿'.number_format($refundPreview, 2).' เข้า Wallet ผู้ซื้อ คืนสต็อกสินค้า และยกเลิกงานไรเดอร์ที่ยังไม่รับของ' : 'ออเดอร์นี้ยังไม่ได้เก็บเงินเข้าระบบ (เก็บเงินปลายทาง) จึงไม่มีการคืนเงิน — ระบบจะคืนสต็อกและยกเลิกงานไรเดอร์ที่ยังไม่รับของ', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ยกเลิก (ผู้ซื้อและร้านจะเห็น)', 'confirm' => $paidIntoSystem ? 'ยกเลิกและคืนเงิน' : 'ยกเลิกออเดอร์', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                            <i class="fas fa-ban"></i> {{ $paidIntoSystem ? 'ยกเลิก + คืนเงิน' : 'ยกเลิกออเดอร์' }}
                        </button>
                    @endif
                    @if (! in_array('complete', $allowedActions, true) && ! in_array('cancel', $allowedActions, true) && ! $showRedispatch)
                        <p class="text-[13px] text-tr-muted m-0">ออเดอร์สถานะ "{{ $order->status_label }}" ไม่มีการกระทำที่แอดมินทำได้</p>
                    @endif
                </div>
                @if ($riderJob && in_array($riderJob->status, ['picked_up', 'delivering'], true))
                    <p class="text-xs [color:var(--w-warn)] [margin:12px_0_0]"><i class="fas fa-triangle-exclamation"></i> ไรเดอร์ถือของอยู่ — ถ้าต้องเปลี่ยนไรเดอร์ให้ทำที่หน้างานไรเดอร์</p>
                @endif
            </div>

            {{-- คู่ค้า --}}
            <div class="tr-card !p-[18px]">
                <div class="text-base font-semibold mb-[10px]"><i class="fas fa-user"></i> ผู้ซื้อ</div>
                <div class="font-bold">{{ $order->buyer?->name ?? 'ผู้ใช้ที่ลบบัญชี' }} <span class="font-medium text-tr-muted text-[12px]">#{{ $order->buyer_id }}</span></div>
                @if ($order->buyer?->phone)<a href="tel:{{ $order->buyer->phone }}" class="w1-link text-[12.5px]">{{ $order->buyer->phone }}</a>@endif
                <div class="text-[12px] text-tr-muted">{{ $order->buyer?->email }}</div>
                @if ($order->buyer_rating)
                    <div class="text-[12.5px] mt-[8px]"><i class="fas fa-star [color:var(--accent1)]"></i> ให้คะแนนร้าน {{ $order->buyer_rating }}/5 @if ($order->buyer_review)— “{{ $order->buyer_review }}”@endif</div>
                @endif

                <div class="h-px bg-tr-line [margin:14px_0]"></div>
                <div class="text-base font-semibold mb-[10px]"><i class="fas fa-store"></i> ร้าน</div>
                @if ($order->seller)
                    <a href="{{ route('admin.fresh-market.sellers.show', $order->seller_id) }}" class="w1-link text-tr-ink">{{ $order->seller->shop_name }}</a>
                    <div class="text-[12px] text-tr-muted">เจ้าของ {{ $order->seller->user?->name ?? '-' }}</div>
                    @if ($order->seller->phone)<a href="tel:{{ $order->seller->phone }}" class="w1-link text-[12.5px]">{{ $order->seller->phone }}</a>@endif
                @else
                    <span class="text-tr-muted">-</span>
                @endif
            </div>

            {{-- เวลาสำคัญ --}}
            <div class="tr-card !p-[18px]">
                <div class="text-base font-semibold mb-[10px]"><i class="fas fa-clock"></i> เวลาสำคัญ</div>
                <div class="grid [grid-template-columns:auto_1fr] [gap:6px_12px] text-[12.5px]">
                    @foreach ($timeMarks as [$markColumn, $markLabel])
                        @continue(! $order->{$markColumn})
                        <span class="text-tr-muted">{{ $markLabel }}</span>
                        <span class="tr-num">{{ $order->{$markColumn}->thaidate('j M Y H:i') }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
