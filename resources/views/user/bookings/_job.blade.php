{{--
    สรุปงานที่เรียก + ข้อตกลงราคา/เวลา (ฝั่งลูกค้า) — รับ $bk, $job (BookingIntakePresenter::present แบบ customer)
--}}
@php
    $deal = $job['agreement'];
    $dealWhen = fn ($iso) => $iso ? \Carbon\Carbon::parse($iso)->timezone('Asia/Bangkok')->format('d/m/Y H:i').' น.' : null;
    $dealPrice = fn ($p) => number_format((float) $p, fmod((float) $p, 1.0) == 0.0 ? 0 : 2).' บาท';
    $jobWho = $job['provider_word'];
@endphp

@if($job['can_propose'] || $deal)
    <section class="nvm-card nvm-box" aria-labelledby="nvm-sn-deal-h" x-data="{ edit: {{ $errors->hasAny(['price', 'scheduled_at', 'note']) ? 'true' : 'false' }}, busy: false }">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Agreement</small><h2 id="nvm-sn-deal-h">ราคาและเวลาที่ตกลงกัน</h2></div></div>
        @if($deal)
            <div class="nvm-sn-deal {{ $deal['status'] === 'accepted' ? 'is-ok' : '' }}">
                <b>
                    @if($deal['status'] === 'accepted') ตกลงกันแล้ว
                    @elseif($deal['status'] === 'declined') {{ $deal['mine'] ? $jobWho.'ขอคุยเพิ่ม' : 'คุณขอคุยเพิ่ม' }}
                    @else {{ $deal['mine'] ? 'รอ'.$jobWho.'ยืนยัน' : $jobWho.'เสนอมา' }}
                    @endif
                </b>
                @if($deal['price'] !== null)<strong class="nvm-num">{{ $dealPrice($deal['price']) }}</strong>@endif
                @if($deal['scheduled_at'])<p class="nvm-num">นัด {{ $dealWhen($deal['scheduled_at']) }}</p>@endif
                @if($deal['note'])<p>{{ $deal['note'] }}</p>@endif
                @if($deal['can_respond'])
                    <div class="nvm-sn-deal__acts">
                        <form method="POST" action="{{ route('user.bookings.agreement.respond', $bk) }}" @submit="busy ? $event.preventDefault() : busy = true">
                            @csrf<input type="hidden" name="accept" value="1"><input type="hidden" name="proposed_at" value="{{ $deal['proposed_at'] }}">
                            <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-check"/></svg>ตกลง</button>
                        </form>
                        <form method="POST" action="{{ route('user.bookings.agreement.respond', $bk) }}" @submit="busy ? $event.preventDefault() : busy = true">
                            @csrf<input type="hidden" name="accept" value="0"><input type="hidden" name="proposed_at" value="{{ $deal['proposed_at'] }}">
                            <button type="submit" class="nvm-btn nvm-btn--line" :disabled="busy">ขอคุยเพิ่ม</button>
                        </form>
                    </div>
                @endif
            </div>
        @else
            <p class="nvm-desc">โทรหรือแชตกับ{{ $jobWho }}ให้ลงตัวก่อน แล้วสรุปราคาและเวลาไว้ตรงนี้ จะได้จำตรงกันทั้งสองฝ่าย</p>
        @endif
        @if($job['can_propose'])
            <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-gap-t" x-show="! edit" @click="edit = true">{{ $deal ? 'แก้ราคาหรือเวลา' : 'สรุปราคาและเวลา' }}</button>
            <form class="nvm-form nvm-gap-t" method="POST" action="{{ route('user.bookings.agreement', $bk) }}" x-show="edit" x-cloak @submit="busy ? $event.preventDefault() : busy = true">
                @csrf
                <div class="nvm-sn-2col">
                    <div class="nvm-field"><label class="nvm-label" for="nvm-sn-dp">ค่างาน (บาท)</label><input id="nvm-sn-dp" class="nvm-input nvm-num" type="number" inputmode="decimal" name="price" min="0" step="any" value="{{ old('price', $deal['price'] ?? '') }}">@error('price')<span class="nvm-err">{{ $message }}</span>@enderror</div>
                    <div class="nvm-field"><label class="nvm-label" for="nvm-sn-dt">เวลานัด <small class="nvm-sn-prv">ถ้าเปลี่ยน</small></label><input id="nvm-sn-dt" class="nvm-input nvm-num" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}">@error('scheduled_at')<span class="nvm-err">{{ $message }}</span>@enderror</div>
                </div>
                <div class="nvm-field"><label class="nvm-label" for="nvm-sn-dn">รายละเอียด <small class="nvm-sn-prv">ไม่บังคับ</small></label><input id="nvm-sn-dn" class="nvm-input" type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="เช่น รวมค่าอะไหล่แล้ว"></div>
                <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>ส่งให้{{ $jobWho }}ยืนยัน</button>
            </form>
        @endif
    </section>
@endif

@if($job['payment'])
    @include('user.bookings._payment', ['bk' => $bk, 'job' => $job, 'pay' => $job['payment']])
@endif

<section class="nvm-card nvm-box" aria-labelledby="nvm-sn-job-h">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Request</small><h2 id="nvm-sn-job-h">สิ่งที่แจ้ง{{ $jobWho }}</h2></div></div>
    <dl class="nvm-sn-qa">
        <div><dt>เรื่อง</dt><dd>{{ $job['headline'] }}</dd></div>
        <div><dt>เวลา</dt><dd class="nvm-num">{{ $job['when_text'] }}</dd></div>
        @if($job['online'])<div><dt>รูปแบบ</dt><dd>ออนไลน์</dd></div>@endif
        @foreach($job['answers'] as $a)
            <div><dt>{{ $a['label'] }}</dt><dd>{{ $a['text'] }}</dd></div>
        @endforeach
        @if($job['destination'])
            <div><dt>{{ $job['destination']['label'] }}</dt><dd>{{ $job['destination']['address'] }}</dd></div>
        @endif
        @if($job['notes'])<div><dt>ข้อความ</dt><dd>{{ $job['notes'] }}</dd></div>@endif
    </dl>
    @if($job['photos'] !== [])
        <div class="nvm-sn-photos nvm-gap-t">
            @foreach($job['photos'] as $url)<a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="รูปที่แนบ {{ $loop->iteration }}" loading="lazy"></a>@endforeach
        </div>
    @endif
</section>

@if($job['checklist'] !== [] && ! in_array($bk->status, ['completed', 'cancelled', 'provider_rejected'], true))
    <section class="nvm-card nvm-box" aria-labelledby="nvm-sn-rd-h">
        <div class="nvm-sec-h"><div><small class="nvm-latin">Prepare</small><h2 id="nvm-sn-rd-h">ระหว่างรอ{{ $jobWho }}</h2></div></div>
        <ul class="nvm-sn-checks">
            @foreach($job['checklist'] as $line)<li><svg class="nvm-ico"><use href="#nvm-i-check"/></svg><span>{{ $line }}</span></li>@endforeach
        </ul>
        @if($job['safety'])<p class="nvm-sn-safe nvm-gap-t"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span>{{ $job['safety'] }}</span></p>@endif
    </section>
@endif
