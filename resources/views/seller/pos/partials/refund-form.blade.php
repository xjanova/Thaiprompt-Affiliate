{{--
    ฟอร์มคืนเงินทั้งบิลของการขายหน้าร้าน (ใช้ในหน้ารายละเอียดรายการขาย)
    ต้องมี: $transaction, $canRefund, $refundSessions (กะที่เปิดอยู่ เรียงตามความเหมาะสม)
            $staff (พนักงานที่ลงเวลาอยู่), $refundConfirm (ไม่มีใครลงเวลา: ใช้ PIN เจ้าของร้านได้ไหม + ข้อความ)
--}}
@if($transaction->canBeRefunded())
    @php
        $refundCash = $transaction->payment_method === 'cash';
        $needsShift = $refundCash && $refundSessions->isEmpty();
    @endphp
    <div data-tour="shop.pos-bill.refund" class="tp-card" style="display:flex; flex-direction:column; gap:12px;" x-data="{ open: {{ $errors->has('reason') ? 'true' : 'false' }}, busy: false }" data-testid="pos-refund">
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
            <div style="min-width:0;">
                <div class="tp-section-h">↩️ คืนเงินทั้งบิล</div>
                <div style="font-size:12.5px; color:var(--ink2); margin-top:3px; line-height:1.6;">
                    @if(! $canRefund && $refundConfirm)
                        {{ $refundConfirm['note'] }}
                    @elseif(! $canRefund)
                        {{ $staff?->staff_name_th }} ไม่มีสิทธิ์คืนเงิน ให้เจ้าของร้านหรือพนักงานที่มีสิทธิ์ทำรายการ
                    @elseif($needsShift)
                        บิลนี้จ่ายด้วยเงินสด ต้องเปิดกะก่อน เพื่อให้เงินที่คืนลงยอดในลิ้นชัก
                    @elseif($refundCash)
                        หยิบเงินสดคืนลูกค้าจากลิ้นชัก ระบบหักยอดในลิ้นชักและคืนสต็อกให้
                    @else
                        คืนเงินลูกค้าทาง{{ \App\Models\PosTransaction::paymentLabel($transaction->payment_method) }}เอง ระบบยกเลิกบิลและคืนสต็อกให้
                    @endif
                </div>
            </div>
            @if($needsShift && $canRefund)
                <a href="{{ route('seller.pos.terminal') }}" class="tp-btn tp-btn-sm" style="min-height:44px;">เปิดกะ</a>
            @elseif($canRefund)
                <button type="button" class="tp-btn tp-btn-sm" style="min-height:44px;" x-show="!open" @click="open = true; $nextTick(() => $refs.reason.focus())">คืนเงิน</button>
            @endif
        </div>

        @if($canRefund && ! $needsShift)
            <form method="POST" action="{{ route('pos.transactions.refund', $transaction) }}" x-show="open" x-cloak
                  @submit="busy ? $event.preventDefault() : busy = true" style="display:flex; flex-direction:column; gap:10px; max-width:520px;">
                @csrf
                <label for="refund-reason" style="font-size:12.5px; font-weight:700; color:var(--ink2);">เหตุผล</label>
                <input id="refund-reason" x-ref="reason" name="reason" type="text" class="tp-input" required minlength="3" maxlength="255" value="{{ old('reason') }}" placeholder="เช่น คีย์ราคาผิด ลูกค้าคืนของ">
                @error('reason')<div role="alert" style="font-size:12px; color:var(--tp-bad, #d9534f);">{{ $message }}</div>@enderror
                @if($refundCash && $refundSessions->count() > 1)
                    <label for="refund-session" style="font-size:12.5px; font-weight:700; color:var(--ink2);">หยิบเงินจากลิ้นชักของกะ</label>
                    <select id="refund-session" name="session_id" class="tp-input">
                        @foreach($refundSessions as $open)
                            <option value="{{ $open->id }}">{{ $open->posDevice?->device_name ?? 'เครื่อง POS' }} เปิดเมื่อ {{ $open->opened_at?->format('d/m H:i') }} น.</option>
                        @endforeach
                    </select>
                @elseif($refundSessions->isNotEmpty())
                    <input type="hidden" name="session_id" value="{{ $refundSessions->first()->id }}">
                @endif
                @if($refundConfirm['pin'] ?? false)
                    <label for="refund-pin" style="font-size:12.5px; font-weight:700; color:var(--ink2);">PIN กระเป๋าเงินของเจ้าของร้าน</label>
                    <input id="refund-pin" name="pin" type="password" inputmode="numeric" autocomplete="off" class="tp-input" required maxlength="20" aria-describedby="refund-pin-note">
                    <div id="refund-pin-note" style="font-size:12px; color:var(--ink2);">{{ $refundConfirm['note'] }}</div>
                @endif
                <div style="font-size:12px; color:var(--ink2);">คืนแล้วยกเลิกไม่ได้</div>
                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                    <button type="submit" class="tp-btn tp-btn-primary" style="min-height:44px;" :disabled="busy">ยืนยันคืนเงิน ฿{{ number_format((float) $transaction->total_amount, 2) }}</button>
                    <button type="button" class="tp-btn" style="min-height:44px;" @click="open = false" :disabled="busy">ไม่คืน</button>
                </div>
            </form>
        @endif
    </div>
@elseif($transaction->refunded_at)
    <div class="tp-card" style="border-left:4px solid var(--tp-bad, #d9534f); font-size:13px; line-height:1.7;" data-testid="pos-refunded">
        <div class="tp-section-h">↩️ คืนเงินแล้ว ฿{{ number_format((float) $transaction->total_amount, 2) }}</div>
        <div>{{ $transaction->refunded_at->format('d/m/Y H:i') }} น. โดย {{ $transaction->refundStaff?->staff_name_th ?? $transaction->approvedBy?->name ?? '-' }}</div>
        <div>เหตุผล: {{ $transaction->refund_reason ?: '-' }}</div>
        @if($transaction->payment_method === 'cash' && $transaction->refundSession)
            <div>หักจากลิ้นชักของกะ <a href="{{ route('seller.pos.sessions.show', $transaction->refundSession) }}" style="font-weight:700; color:var(--deep1);">{{ $transaction->refundSession->session_code ?: '#'.$transaction->refundSession->id }}</a></div>
        @endif
    </div>
@endif
