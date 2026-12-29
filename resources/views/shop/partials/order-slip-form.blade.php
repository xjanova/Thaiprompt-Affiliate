{{--
 | ฟอร์มแนบสลิปของออเดอร์ (ธีม V4) — ใช้ในหน้ารอการชำระเงิน และหน้าแนบสลิป
 | ตัวแปร: $order · $slipBills (บิลที่เลือกได้ ใหม่สุดก่อน) · $slipMore (true = แนบเพิ่มในบิลที่รอตรวจอยู่)
 --}}
@php $slipMore = $slipMore ?? false; @endphp
<form method="POST" action="{{ route('checkout.slip.store', $order->id) }}" enctype="multipart/form-data" class="sf-stack" style="gap:12px;"
      x-data="{ sending: false, name: '' }" @submit="if (sending) { $event.preventDefault(); return; } sending = true" @pageshow.window="sending = false">
    @csrf
    @if($slipBills->count() > 1)
        <fieldset style="border:0; margin:0; padding:0; display:flex; flex-direction:column; gap:8px;">
            <legend style="padding:0; margin-bottom:8px; font-weight:700; color:var(--ink); font-size:14px;">โอนยอดไหน (ดูยอดในสลิป)</legend>
            @foreach($slipBills as $slipBillOption)
                <label class="sf-opt" style="align-items:center;">
                    <input type="radio" name="bill" value="{{ $slipBillOption->transaction_id }}" @checked(old('bill', $slipBills->first()->transaction_id) === $slipBillOption->transaction_id) style="width:20px; height:20px; accent-color:var(--accent1);">
                    <span style="flex:1;"><strong class="tp-num">฿{{ number_format((float) $slipBillOption->amount, 2) }}</strong>
                        <span class="tp-muted" style="font-size:12.5px;">· ออกยอดเมื่อ {{ $slipBillOption->created_at->timezone('Asia/Bangkok')->format('d/m H:i') }} น.</span></span>
                </label>
            @endforeach
        </fieldset>
    @elseif($slipBills->isNotEmpty())
        <input type="hidden" name="bill" value="{{ $slipBills->first()->transaction_id }}">
    @endif

    <label class="sf-opt" style="align-items:center;">
        <span class="tp-tile" style="width:44px; height:44px; font-size:18px;"><i class="fas" :class="name ? 'fa-check' : 'fa-image'"></i></span>
        <span style="flex:1; min-width:0;">
            <strong style="display:block; overflow-wrap:anywhere;" x-text="name || @js($slipMore ? 'เลือกสลิปใบใหม่' : 'เลือกรูปสลิป')">{{ $slipMore ? 'เลือกสลิปใบใหม่' : 'เลือกรูปสลิป' }}</strong>
            <span class="tp-muted" style="font-size:12.5px;">JPG หรือ PNG ไม่เกิน 5MB · ให้เห็นยอด เวลาโอน และ QR ในสลิป</span>
        </span>
        <input type="file" name="slip" accept="image/jpeg,image/png" required style="position:absolute; width:1px; height:1px; opacity:0;" @change="name = $event.target.files[0]?.name || ''">
    </label>
    @error('slip')<div class="sf-note sf-note-err" role="alert">{{ $message }}</div>@enderror

    <button type="submit" class="sf-btn3d is-block" style="min-height:52px;" :disabled="sending || !name"><i class="fas" :class="sending ? 'fa-spinner fa-spin' : 'fa-paper-plane'"></i> <span x-text="sending ? 'กำลังส่ง…' : 'ส่งสลิปให้ตรวจ'">ส่งสลิปให้ตรวจ</span></button>
</form>
