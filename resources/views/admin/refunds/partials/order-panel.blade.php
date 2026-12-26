{{--
 | 💸 กล่องคืนเงิน (บางรายการ / ส่วนที่เหลือ / หลังออเดอร์เสร็จ) — แทรกในหน้ารายละเอียดออเดอร์ตลาดไทยพร้อม + ร้านค้า (ธีม V4)
 | ใช้: @include('admin.refunds.partials.order-panel', ['refundOrder' => $order])
 | ข้อมูล: App\Services\Refunds\RefundPanelPresenter (อ่านอย่างเดียว) · ส่งฟอร์ม: admin.refunds.* (Admin\OrderRefundController)
 | idempotency_key สร้างตอนเรนเดอร์ → กดส่งซ้ำ/รีเฟรชส่งซ้ำ = คืนเงินครั้งเดียว
--}}
@php
    $refundPanel = app(\App\Services\Refunds\RefundPanelPresenter::class)->forOrder($refundOrder);
    $rp = $refundPanel['preview'];
    $rpKey = 'web-'.\Illuminate\Support\Str::uuid()->toString();
    $rpPayout = ['completed' => 'คืนเข้ากระเป๋าแล้ว', 'pending_manual' => 'รอแอดมินโอนเอง', 'manual_paid' => 'โอนคืนแล้ว'];
    $rpReqLabels = ['pending' => 'รอตรวจ', 'escalated' => 'รอแอดมินอนุมัติ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ไม่อนุมัติ', 'cancelled' => 'ยกเลิก'];
@endphp
<div class="tp-card" style="padding:20px; border-left:4px solid var(--w-violet);" x-data="{ busy: false }">
    <div class="tp-section-h" style="margin-bottom:12px;"><i class="fas fa-rotate-left" style="color:var(--w-violet);"></i> คืนเงินบางรายการ / คืนส่วนที่เหลือ</div>

    @if ($rp)
        <div class="tp-well" style="padding:12px 14px; display:grid; grid-template-columns:1fr auto; gap:6px 12px; font-size:12.5px; margin-bottom:12px;">
            <span style="color:var(--ink2);">ค่าสินค้าที่ผู้ซื้อจ่าย</span><span class="tp-num">฿{{ number_format((float) $rp['goods_paid'], 2) }}</span>
            <span style="color:var(--ink2);">คืนค่าสินค้าไปแล้ว</span><span class="tp-num">฿{{ number_format((float) $rp['goods_refunded'], 2) }}</span>
            <span style="color:var(--ink2);">คืนได้อีก</span><b class="tp-num">฿{{ number_format((float) $rp['goods_remaining'], 2) }}</b>
            @if (! empty($rp['phase_label']))
                <span style="color:var(--ink2);">ช่วงเงิน</span><span>{{ $rp['phase_label'] }}</span>
            @endif
            @if (($rp['refund_method'] ?? 'wallet') === 'manual')
                <span style="color:var(--w-warn);">วิธีคืน</span><span style="color:var(--w-warn);">ชำระด้วยเหรียญ — แอดมินต้องโอนคืนเอง</span>
            @endif
        </div>

        @if (! $rp['refundable'])
            <p style="font-size:13px; color:var(--ink2); margin:0 0 12px;"><i class="fas fa-circle-info"></i> {{ $rp['blocked_reason'] }}</p>
        @else
            <form method="POST" action="{{ route('admin.refunds.store', [$refundPanel['channel'], $refundPanel['order_id']]) }}"
                  @submit="if (busy || ! confirm('ยืนยันคืนเงินตามรายการที่เลือก? ระบบจะคืนเงินผู้ซื้อ ย้อน GP และส่วนแบ่ง หักรายได้ร้านตามสัดส่วนทันที')) { $event.preventDefault(); } else { busy = true; }">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ $rpKey }}">

                <div style="overflow-x:auto;">
                    <table style="width:100%; min-width:460px; border-collapse:collapse; font-size:13px;">
                        <thead>
                            <tr style="text-align:left; font-size:11px; color:var(--ink2);">
                                <th style="padding:6px 8px;">รายการ</th>
                                <th style="padding:6px 8px; text-align:right;">ยอดบรรทัด</th>
                                <th style="padding:6px 8px; text-align:right;">คืนแล้ว</th>
                                <th style="padding:6px 8px; text-align:right;">จำนวนที่คืน</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rp['lines'] as $line)
                                <tr style="box-shadow:inset 0 1px 0 color-mix(in srgb, var(--ink2) 14%, transparent);">
                                    <td style="padding:8px;">{{ $line['title'] }} <span style="color:var(--ink2); font-size:11.5px;">× {{ $line['quantity'] }}</span></td>
                                    <td style="padding:8px; text-align:right;" class="tp-num">฿{{ number_format((float) $line['line_total'], 2) }}</td>
                                    <td style="padding:8px; text-align:right;" class="tp-num">{{ $line['refunded_quantity'] }} (฿{{ number_format((float) $line['refunded_amount'], 2) }})</td>
                                    <td style="padding:8px; text-align:right;">
                                        @if ($line['remaining_quantity'] > 0)
                                            <input type="number" name="qty[{{ $line['item_id'] }}]" value="{{ old('qty.'.$line['item_id'], 0) }}" min="0" max="{{ $line['remaining_quantity'] }}"
                                                   class="tp-input" style="width:84px; text-align:right;" aria-label="จำนวนที่คืนของ {{ $line['title'] }}">
                                        @else
                                            <span style="color:var(--ink2); font-size:12px;">คืนครบแล้ว</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:12px; font-size:13px;">
                    <label style="display:flex; gap:6px; align-items:center;"><input type="checkbox" name="all_remaining" value="1"> คืนทุกรายการที่เหลือ</label>
                    <label style="display:flex; gap:6px; align-items:center;"><input type="checkbox" name="restock" value="1" @checked(old('restock'))> คืนสต็อก (ได้ของกลับมาและขายต่อได้)</label>
                    @if ($rp['delivery']['refundable'] ?? false)
                        <label style="display:flex; gap:6px; align-items:center;"><input type="checkbox" name="refund_delivery" value="1">
                            คืนค่าส่ง ฿{{ number_format((float) $rp['delivery']['remaining'], 2) }} (แพลตฟอร์มรับภาระ ไม่เรียกจากไรเดอร์)</label>
                    @endif
                </div>

                <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:12px;">
                    <label style="flex:1 1 160px; font-size:12.5px; color:var(--ink2);">เงินชดเชยเพิ่ม (แอดมินให้ = แพลตฟอร์มออกเงิน — ไม่บังคับ)
                        <input type="number" step="0.01" min="0" name="extra_amount" value="{{ old('extra_amount') }}" class="tp-input" style="width:100%; margin-top:4px;">
                    </label>
                    <label style="flex:2 1 260px; font-size:12.5px; color:var(--ink2);">เหตุผล (ผู้ซื้อและร้านจะเห็น) *
                        <input type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason') }}" class="tp-input" style="width:100%; margin-top:4px;">
                    </label>
                </div>

                <button type="submit" class="tp-btn" :disabled="busy" style="margin-top:12px; width:100%; color:var(--w-on); background:linear-gradient(135deg, var(--w-violet), color-mix(in srgb, var(--w-violet) 70%, var(--ink)));">
                    <i class="fas fa-rotate-left"></i> <span x-text="busy ? 'กำลังคืนเงิน…' : 'คืนเงินตามรายการที่เลือก'">คืนเงินตามรายการที่เลือก</span>
                </button>
            </form>
        @endif
    @endif

    {{-- ประวัติการคืนเงิน --}}
    @if ($refundPanel['refunds']->isNotEmpty())
        <div class="tp-divider" style="margin:16px 0 10px;"></div>
        <div style="font-weight:700; font-size:13px; margin-bottom:6px;">ประวัติการคืนเงิน</div>
        @foreach ($refundPanel['refunds'] as $refund)
            <div style="padding:8px 0; box-shadow:inset 0 -1px 0 color-mix(in srgb, var(--ink2) 12%, transparent); font-size:12.5px;">
                <div style="display:flex; justify-content:space-between; gap:8px;">
                    <span>#{{ $refund->id }} · {{ $refund->phase_label }}{{ $refund->is_full ? ' · คืนครบ' : '' }}</span>
                    <b class="tp-num">฿{{ number_format((float) $refund->total_amount, 2) }}</b>
                </div>
                <div style="color:var(--ink2);">
                    {{ $refund->created_at?->thaidate('j M Y H:i') }} · {{ $rpPayout[$refund->payout_status] ?? $refund->payout_status }}
                    · GP คืน ฿{{ number_format((float) $refund->gp_reversed, 2) }} · หักร้าน ฿{{ number_format((float) $refund->seller_held_reduced + (float) $refund->seller_wallet_clawback + (float) $refund->seller_debt, 2) }}
                    @if ((float) $refund->share_clawback > 0) · เรียกส่วนแบ่งคืน ฿{{ number_format((float) $refund->share_clawback, 2) }} @endif
                    @if ((float) $refund->extra_amount > 0) · ชดเชย ฿{{ number_format((float) $refund->extra_amount, 2) }} ({{ $refund->extra_funded_by === 'platform' ? 'แพลตฟอร์มออก' : 'ร้านออก' }}) @endif
                    @if ($refund->restocked) · คืนสต็อกแล้ว @endif
                    @if ((float) $refund->delivery_amount > 0) · ค่าส่ง ฿{{ number_format((float) $refund->delivery_amount, 2) }} @endif
                    @if ((float) $refund->cashback_clawback > 0) · เรียกแคชแบ็คคืน ฿{{ number_format((float) $refund->cashback_clawback, 2) }} @endif
                </div>
                @if ($refund->reason)
                    <div style="color:var(--ink2);">“{{ $refund->reason }}”</div>
                @endif
                @if ($refund->payout_status === 'pending_manual')
                    <form method="POST" action="{{ route('admin.refunds.mark-paid', $refund->id) }}" style="display:flex; gap:8px; margin-top:6px;">
                        @csrf
                        <input type="text" name="reference" required minlength="3" maxlength="255" placeholder="เลขอ้างอิงการโอนคืน" class="tp-input" style="flex:1;">
                        <button type="submit" class="tp-btn tp-btn-primary">บันทึกว่าโอนแล้ว</button>
                    </form>
                @endif
            </div>
        @endforeach
    @endif

    {{-- คำขอคืนเงิน --}}
    @if ($refundPanel['requests']->isNotEmpty())
        <div class="tp-divider" style="margin:16px 0 10px;"></div>
        <div style="font-weight:700; font-size:13px; margin-bottom:6px;">คำขอคืนเงิน</div>
        @foreach ($refundPanel['requests'] as $req)
            <div style="padding:8px 0; box-shadow:inset 0 -1px 0 color-mix(in srgb, var(--ink2) 12%, transparent); font-size:12.5px;">
                <div style="display:flex; justify-content:space-between; gap:8px;">
                    <span>#{{ $req->id }} · {{ $req->requested_role === 'seller' ? 'ร้านขอ' : 'ผู้ซื้อขอ' }} · {{ $rpReqLabels[$req->status] ?? $req->status }}</span>
                    <span style="color:var(--ink2);">{{ $req->created_at?->thaidate('j M H:i') }}</span>
                </div>
                <div>“{{ $req->reason }}”</div>
                @if ($req->requested_amount !== null)
                    <div style="color:var(--ink2);">{{ $req->requested_role === 'seller' ? 'เงินชดเชยที่ร้านยื่น (ร้านออกเงิน)' : 'ยอดที่ขอ (อนุมัติโดยแอดมินแบบไม่เลือกรายการ = แพลตฟอร์มออกเงิน)' }} ฿{{ number_format((float) $req->requested_amount, 2) }}</div>
                @endif
                @if ($req->photo_path)
                    <a href="{{ route('admin.refunds.requests.photo', $req->id) }}" target="_blank" rel="noopener" class="w1-link"><i class="fas fa-image"></i> ดูรูปประกอบ</a>
                @endif
                @if ($req->review_note)
                    <div style="color:var(--ink2);">หมายเหตุผู้ตรวจ: {{ $req->review_note }}</div>
                @endif
                @if ($req->isOpen())
                    <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:6px;">
                        <form method="POST" action="{{ route('admin.refunds.requests.approve', $req->id) }}" style="display:flex; gap:6px; flex:1 1 200px;"
                              onsubmit="return confirm('อนุมัติคำขอนี้และคืนเงินตามที่ขอ (ไม่ระบุรายการ = คืนทุกรายการที่เหลือ)?');">
                            @csrf
                            <input type="text" name="note" maxlength="1000" placeholder="หมายเหตุ (ไม่บังคับ)" class="tp-input" style="flex:1;">
                            <label style="display:flex; gap:4px; align-items:center;"><input type="checkbox" name="restock" value="1"> คืนสต็อก</label>
                            <button type="submit" class="tp-btn" style="color:var(--w-on); background:linear-gradient(135deg, var(--w-ok), color-mix(in srgb, var(--w-ok) 72%, var(--ink)));">อนุมัติ</button>
                        </form>
                        <form method="POST" action="{{ route('admin.refunds.requests.reject', $req->id) }}" style="display:flex; gap:6px; flex:1 1 200px;">
                            @csrf
                            <input type="text" name="note" required minlength="3" maxlength="1000" placeholder="เหตุผลที่ไม่อนุมัติ *" class="tp-input" style="flex:1;">
                            <button type="submit" class="tp-btn" style="color:var(--w-bad);">ไม่อนุมัติ</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    @endif
</div>
