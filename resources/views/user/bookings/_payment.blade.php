{{--
    จ่ายค่างาน (ฝั่งลูกค้า) — รับ $bk, $job, $pay (JobPayments::present แบบ customer)
    จ่ายกันเองกับจ่ายผ่านแพลตฟอร์มวางคู่กัน ให้ลูกค้าเลือกเอง · จ่ายแล้วส่วนนี้เปลี่ยนเป็นสถานะเงินที่พักไว้
--}}
@php
    $payWho = $job['provider_word'];
    $baht = fn ($n) => \App\Services\ServiceTrades\JobPayments::baht($n);
    $gpText = rtrim(rtrim(number_format((float) $pay['gp_percent'], 2), '0'), '.').'%';
    $dueText = $pay['release_due_at'] ? \Carbon\Carbon::parse($pay['release_due_at'])->timezone('Asia/Bangkok')->format('d/m/Y H:i').' น.' : null;
    $short = $pay['can_pay'] && (float) $pay['wallet_available'] < (float) $pay['amount'];
@endphp

<section class="nvm-card nvm-box" id="job-pay" aria-labelledby="nvm-sn-pay-h" data-tour="service.booking.pay"
         x-data="{ ask: false, report: {{ $errors->hasAny(['type', 'description']) ? 'true' : 'false' }}, busy: false }">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Job payment</small><h2 id="nvm-sn-pay-h">จ่ายค่างาน</h2></div></div>

    @if($pay['can_pay'])
        @if($pay['state'] === 'refunded')<p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>คืนค่างานก้อนก่อนให้คุณแล้ว เลือกวิธีจ่ายใหม่ได้</p>@endif
        <p class="nvm-desc">ราคาที่ตกลงกัน <b class="nvm-num">{{ $baht($pay['amount']) }}</b> เลือกจ่ายแบบไหนก็ได้ ยอดที่คุณจ่ายเท่ากัน</p>
        <div class="nvm-sn-ways nvm-gap-t">
            <div class="nvm-sn-way">
                <b><svg class="nvm-ico"><use href="#nvm-i-cash"/></svg>จ่ายกันเอง</b>
                <ul>
                    <li>จ่ายให้{{ $payWho }}ตรง ๆ ตามที่ตกลงกัน</li>
                    <li>{{ $payWho }}ได้เต็ม {{ $baht($pay['amount']) }}</li>
                    <li>แพลตฟอร์มไม่ได้ถือเงินก้อนนี้ ถ้ามีปัญหาต้องตกลงคืนกันเอง</li>
                </ul>
                <small>เหมาะเมื่อมั่นใจกันแล้ว ไม่ต้องกดอะไรในหน้านี้</small>
            </div>
            <div class="nvm-sn-way">
                <b><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>จ่ายผ่านแพลตฟอร์ม</b>
                <ul>
                    <li>ระบบพักเงินไว้ก่อน {{ $payWho }}ยังไม่ได้เงิน</li>
                    <li>งานเรียบร้อยแล้วคุณกดยืนยัน เงินถึงจ่ายออก</li>
                    <li>มีปัญหา แจ้งทีมงานได้ก่อนเงินออก</li>
                    <li>{{ $payWho }}ได้ {{ $baht($pay['provider_amount']) }} หลังหักค่าบริการแพลตฟอร์ม {{ $gpText }}</li>
                </ul>
                @if($short)
                    <small>ยอดใช้ได้ในกระเป๋า <span class="nvm-num">{{ $baht($pay['wallet_available']) }}</span> ยังไม่พอ</small>
                    <a class="nvm-btn nvm-btn--line nvm-btn--block" href="{{ route('user.wallet.topup') }}"><svg class="nvm-ico"><use href="#nvm-i-wallet"/></svg>เติมเงิน</a>
                @else
                    <button type="button" class="nvm-btn nvm-btn--gold nvm-btn--block" x-show="! ask" @click="ask = true">จ่ายผ่านแพลตฟอร์ม</button>
                    <form class="nvm-sn-sure" method="POST" action="{{ route('user.bookings.payment', $bk) }}" x-show="ask" x-cloak @submit="busy ? $event.preventDefault() : busy = true">
                        @csrf
                        <input type="hidden" name="amount" value="{{ $pay['amount'] }}">
                        <p>ตัด {{ $baht($pay['amount']) }} จากกระเป๋าเงินมาพักไว้ จนคุณยืนยันว่างานเรียบร้อย หรือครบ {{ $pay['release_hours'] }} ชั่วโมงหลังจบงานโดยไม่มีการแจ้งปัญหา ยกเลิกก่อนเริ่มงานได้คืนเต็มจำนวน</p>
                        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">จ่าย {{ $baht($pay['amount']) }}</button>
                        <button type="button" class="nvm-btn nvm-btn--line" @click="ask = false">ยังก่อน</button>
                    </form>
                @endif
            </div>
        </div>
    @else
        <div class="nvm-sn-deal {{ $pay['state'] === 'released' ? 'is-ok' : '' }}">
            <b>{{ ['held' => 'ระบบพักเงินไว้', 'disputed' => 'ทีมงานกำลังตรวจ เงินยังพักอยู่', 'released' => 'จ่ายค่างานแล้ว', 'refunded' => 'คืนค่างานให้คุณแล้ว'][$pay['state']] ?? '' }}</b>
            <strong class="nvm-num">{{ $baht($pay['state'] === 'refunded' ? $pay['refunded_amount'] : $pay['amount']) }}</strong>
            @if($pay['state'] === 'held')
                <p>{{ match (true) {
                    $dueText !== null => $payWho.'แจ้งว่างานเสร็จแล้ว ตรวจงานแล้วกดยืนยัน ถ้าไม่กดอะไร ระบบจ่ายให้เองวันที่ '.$dueText,
                    $pay['can_confirm'] => 'งานเรียบร้อยแล้วกดยืนยันได้เลย มีปัญหาให้แจ้งก่อน เงินจะยังไม่ออก',
                    default => $payWho.'ยังไม่ได้เงินก้อนนี้ ยกเลิกก่อนเริ่มงานได้คืนเต็มจำนวน',
                } }}</p>
            @elseif($pay['state'] === 'disputed')
                <p>ทีมงานจะดูแชต ข้อตกลง และสิ่งที่ทั้งสองฝ่ายแจ้ง แล้วตัดสินว่าคืนเท่าไร</p>
            @elseif($pay['state'] === 'released' && $pay['refunded_amount'] > 0)
                <p>คืนให้คุณ <span class="nvm-num">{{ $baht($pay['refunded_amount']) }}</span> ตามผลที่ทีมงานตัดสิน</p>
            @endif
            @if($pay['can_confirm'] || $pay['can_report'])
                <div class="nvm-sn-deal__acts" x-show="! ask">
                    @if($pay['can_confirm'])<button type="button" class="nvm-btn nvm-btn--gold" @click="ask = true; report = false"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>งานเรียบร้อย จ่ายเลย</button>@endif
                    @if($pay['can_report'])<button type="button" class="nvm-btn nvm-btn--line" @click="report = ! report">แจ้งปัญหา</button>@endif
                </div>
                @if($pay['can_confirm'])
                    <form class="nvm-sn-sure" method="POST" action="{{ route('user.bookings.payment.confirm', $bk) }}" x-show="ask" x-cloak @submit="busy ? $event.preventDefault() : busy = true">
                        @csrf
                        <p>ยืนยันแล้วค่างานเข้ากระเป๋า{{ $payWho }}ทันที เรียกคืนไม่ได้</p>
                        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy">ยืนยัน จ่ายเลย</button>
                        <button type="button" class="nvm-btn nvm-btn--line" @click="ask = false">ขอตรวจก่อน</button>
                    </form>
                @endif
            @endif
        </div>
        @if($pay['can_report'])
            <form class="nvm-form nvm-gap-t" method="POST" action="{{ route('user.bookings.payment.report', $bk) }}" x-show="report" x-cloak @submit="busy ? $event.preventDefault() : busy = true">
                @csrf
                <div class="nvm-field">
                    <label class="nvm-label" for="nvm-sn-rt">เรื่องอะไร</label>
                    <select id="nvm-sn-rt" name="type" class="nvm-input" required>
                        @foreach(\App\Services\ServiceTrades\JobPayments::REPORT_TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>@endforeach
                    </select>
                    @error('type')<span class="nvm-err">{{ $message }}</span>@enderror
                </div>
                <div class="nvm-field">
                    <label class="nvm-label" for="nvm-sn-rd">เกิดอะไรขึ้น</label>
                    <textarea id="nvm-sn-rd" name="description" rows="3" maxlength="2000" required class="nvm-input" placeholder="เล่าให้ทีมงานเข้าใจ และบอกว่าอยากให้ช่วยอย่างไร">{{ old('description') }}</textarea>
                    @error('description')<span class="nvm-err">{{ $message }}</span>@enderror
                </div>
                <button type="submit" class="nvm-btn nvm-btn--bad" :disabled="busy">ส่งให้ทีมงาน และพักเงินไว้ก่อน</button>
            </form>
        @endif
    @endif

</section>
