@extends('layouts.seller-v4')

@section('title', 'รายได้จากการขาย / ค่าแนะนำ')

@push('styles')
    @include('seller.partials.v4-styles')
@endpush

@php
    use App\Support\Seller\SellerUi;

    $summary = $earningsSummary ?? ['pending_amount' => 0, 'pending_count' => 0, 'waiting_delivery_count' => 0, 'next_release_at' => null, 'paid_amount' => 0, 'paid_count' => 0, 'holding_days' => 0];
    $referral = $referralSummary ?? ['pending_amount' => 0, 'paid_amount' => 0, 'count' => 0];
    $tabs = ['sale' => '🛒 รายได้จากการขาย', 'referral' => '🤝 ค่าแนะนำ', 'all' => 'ทั้งหมด'];
    $currentType = $type ?? 'sale';
@endphp

@section('content')
<div class="sv4-page">

    <x-seller-v4.header title="รายได้จากการขาย / ค่าแนะนำ" subtitle="ทุกบาทที่ร้านได้รับ แยกค่า GP, VAT และค่าแนะนำให้เห็นชัด" icon="💵">
        <a href="{{ route('seller.wallet.index') }}" class="tp-btn tp-btn-sm">👛 กระเป๋าเงิน</a>
        <a href="{{ route('seller.wallet.withdraw') }}" class="tp-btn tp-btn-sm tp-btn-primary" data-tour="shop.commissions.withdraw">💸 ถอนเงิน</a>
    </x-seller-v4.header>

    <div class="sv4-stats" data-tour="shop.commissions.stats">
        <x-seller-v4.stat label="รายได้รอโอน" :value="'฿' . number_format((float) $summary['pending_amount'], 2)" icon="⏳" :color="SellerUi::WARN"
                          :hint="number_format((int) $summary['pending_count']) . ' รายการ' . ((int) $summary['waiting_delivery_count'] > 0 ? ' · รอส่งถึง ' . (int) $summary['waiting_delivery_count'] : '')" />
        <x-seller-v4.stat label="โอนเข้ากระเป๋าแล้ว" :value="'฿' . number_format((float) $summary['paid_amount'], 2)" icon="✅" :color="SellerUi::OK"
                          :hint="number_format((int) $summary['paid_count']) . ' รายการ'" />
        @if((int) ($summary['awaiting_handover_count'] ?? 0) > 0)
            <x-seller-v4.stat label="รอส่งมอบ (ประมาณการ)" :value="'฿' . number_format((float) $summary['awaiting_handover_amount'], 2)" icon="🛵" :color="SellerUi::INFO"
                              :hint="number_format((int) $summary['awaiting_handover_count']) . ' ออเดอร์ไรเดอร์ที่ลูกค้าจ่ายแล้ว'" />
        @endif
        <x-seller-v4.stat label="ค่าแนะนำรอโอน" :value="'฿' . number_format((float) $referral['pending_amount'], 2)" icon="🤝" :color="SellerUi::INFO" />
        <x-seller-v4.stat label="ค่าแนะนำที่ได้รับแล้ว" :value="'฿' . number_format((float) $referral['paid_amount'], 2)" icon="🎁" :color="SellerUi::VIOLET" />
    </div>

    <div class="sv4-note" style="--c:var(--accent1);" data-tour="shop.commissions.note">
        💡 ส่งพัสดุ: เข้ากระเป๋าหลังลูกค้าได้รับสินค้า + พักเงิน {{ (int) $summary['holding_days'] }} วัน · รับที่ร้าน: เข้าทันทีเมื่อส่งมอบ · ส่งของด่วน: เข้าเมื่อผู้ซื้อยืนยันว่าได้ของ หรือครบ {{ app(\App\Services\SellerPayoutService::class)->expressConfirmHours() }} ชั่วโมงหลังส่งถึง
        @if(! empty($summary['next_release_at']))
            · รอบถัดไปประมาณ <b>{{ \Illuminate\Support\Carbon::parse($summary['next_release_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</b>
        @endif
    </div>

    <nav class="sv4-tabs" aria-label="ประเภทรายได้" data-tour="shop.commissions.tabs">
        @foreach($tabs as $key => $label)
            <a href="{{ route('seller.commissions', ['type' => $key]) }}" class="sv4-tab {{ $currentType === $key ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <div class="tp-card" style="padding:0; overflow:hidden;" data-tour="shop.commissions.table">
        @if($earnings->count() > 0)
            <div class="sv4-table-wrap">
                <table class="sv4-table">
                    <thead>
                        <tr>
                            <th>รายการ</th>
                            <th style="text-align:right;">ยอดขาย</th>
                            <th class="sv4-hide-sm" style="text-align:right;">ค่า GP</th>
                            <th class="sv4-hide-sm" style="text-align:right;">VAT</th>
                            <th class="sv4-hide-sm" style="text-align:right;">ค่าแนะนำ</th>
                            <th class="sv4-hide-sm" style="text-align:right;" title="โบนัสไรเดอร์ ค่าส่งที่ร้านออก คูปองร้าน และหนี้ที่หัก">อื่น ๆ</th>
                            <th style="text-align:right;">ร้านได้สุทธิ</th>
                            <th style="text-align:center;">สถานะ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($earnings as $row)
                            @php
                                $isSale = $row->earning_type === \App\Models\EarningsLedger::TYPE_SELLER_SALE;
                                $statusColor = SellerUi::earningStatusColor($row->status);
                                $deductions = SellerUi::earningDeductions($row);
                            @endphp
                            <tr>
                                <td>
                                    <div style="font-weight:700; overflow-wrap:anywhere;">{{ $row->description ?: ($isSale ? 'รายได้จากการขาย' : 'ค่าแนะนำ') }}</div>
                                    <div style="font-size:11px; color:var(--ink2);">
                                        <span class="sv4-pill" style="{{ SellerUi::pill($isSale ? SellerUi::GOLD : SellerUi::INFO) }} padding:3px 8px;">{{ $isSale ? 'ขายสินค้า' : 'ค่าแนะนำ' }}</span>
                                        <span class="tp-num">{{ $row->created_at?->format('d/m/Y H:i') }}</span>
                                    </div>
                                </td>
                                <td class="tp-num" style="text-align:right; white-space:nowrap;">฿{{ number_format((float) $row->gross_amount, 2) }}</td>
                                <td class="sv4-hide-sm tp-num" style="text-align:right; white-space:nowrap; color:{{ (float) $row->platform_fee > 0 ? SellerUi::BAD : 'var(--ink2)' }};">
                                    {{ (float) $row->platform_fee > 0 ? '−฿' . number_format((float) $row->platform_fee, 2) : '—' }}
                                </td>
                                <td class="sv4-hide-sm tp-num" style="text-align:right; white-space:nowrap; color:{{ (float) $row->vat_amount > 0 ? SellerUi::BAD : 'var(--ink2)' }};">
                                    {{ (float) $row->vat_amount > 0 ? '−฿' . number_format((float) $row->vat_amount, 2) : '—' }}
                                </td>
                                <td class="sv4-hide-sm tp-num" style="text-align:right; white-space:nowrap; color:{{ (float) $row->mlm_commission > 0 ? SellerUi::BAD : 'var(--ink2)' }};">
                                    {{ (float) $row->mlm_commission > 0 ? '−฿' . number_format((float) $row->mlm_commission, 2) : '—' }}
                                </td>
                                <td class="sv4-hide-sm tp-num" style="text-align:right; white-space:nowrap; color:{{ $deductions['other'] > 0 ? SellerUi::BAD : 'var(--ink2)' }};">
                                    {{ $deductions['other'] > 0 ? '−฿' . number_format($deductions['other'], 2) : '—' }}
                                    @if($deductions['other_label'] !== '')
                                        <div style="font-size:10.5px; color:var(--ink2); white-space:normal;">{{ $deductions['other_label'] }}</div>
                                    @endif
                                </td>
                                <td class="tp-num" style="text-align:right; white-space:nowrap; font-weight:800; color:{{ SellerUi::OK }};">฿{{ number_format((float) $row->net_amount, 2) }}
                                    {{-- จอมือถือซ่อนคอลัมน์หักแยก → รวมให้เห็นบรรทัดเดียว --}}
                                    @if($deductions['total'] > 0)
                                        <div class="md:hidden" style="font-size:10.5px; font-weight:600; color:var(--ink2);">หัก ฿{{ number_format($deductions['total'], 2) }}</div>
                                    @endif
                                </td>
                                <td style="text-align:center;">
                                    <span class="sv4-pill" style="{{ SellerUi::pill($statusColor) }}">{{ $row->status_label }}</span>
                                    @if($row->status === 'pending' && $row->available_at)
                                        <div style="font-size:10.5px; color:var(--ink2); margin-top:3px;">โอน {{ $row->available_at->format('d/m') }}</div>
                                    @elseif($row->paid_at)
                                        <div style="font-size:10.5px; color:var(--ink2); margin-top:3px;">{{ $row->paid_at->format('d/m/Y') }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div style="padding:14px 18px; border-top:1px solid color-mix(in srgb, var(--ink2) 13%, transparent);">
                {{ $earnings->links('vendor.pagination.tp-v4') }}
            </div>
        @else
            <x-seller-v4.empty icon="💵" :title="$currentType === 'referral' ? 'ยังไม่มีค่าแนะนำ' : 'ยังไม่มีรายได้'"
                               :text="$currentType === 'referral' ? 'เมื่อมีคนซื้อสินค้าผ่านการแนะนำของคุณ ค่าแนะนำจะแสดงที่นี่' : 'เมื่อมีออเดอร์ที่ชำระเงินแล้ว รายได้แต่ละออเดอร์จะแสดงที่นี่ พร้อมรายละเอียดค่าธรรมเนียม'">
                <a href="{{ route('seller.products.index') }}" class="tp-btn tp-btn-sm">📦 จัดการสินค้า</a>
            </x-seller-v4.empty>
        @endif
    </div>
</div>
@endsection
