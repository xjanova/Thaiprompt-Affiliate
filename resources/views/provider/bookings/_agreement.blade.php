{{-- ข้อตกลงราคาและเวลา (ฝั่งผู้รับงาน) — รับ $booking, $job --}}
@php
    $deal = $job['agreement'];
    $dealTone = match ($deal['status'] ?? null) { 'accepted' => '', default => 'is-warn' };
@endphp
<section class="nvm-card nvm-box" aria-labelledby="pv-deal-h" data-tour="provider.job.deal"
         x-data="{ edit: {{ $errors->hasAny(['price', 'scheduled_at', 'note']) || ! $deal ? 'true' : 'false' }}, busy: false }">
    <div class="nvm-sec-h"><div><small class="nvm-latin">Agreement</small><h2 id="pv-deal-h">ราคาและเวลาที่ตกลงกัน</h2></div></div>
    @if($deal)
        <div class="nvm-status {{ $dealTone }}">
            <svg class="nvm-ico"><use href="#nvm-i-{{ $deal['status'] === 'accepted' ? 'check' : 'clock' }}"/></svg>
            <span>
                @if($deal['status'] === 'accepted') ตกลงกันแล้ว
                @elseif($deal['status'] === 'declined') {{ $deal['mine'] ? 'ลูกค้าขอคุยเพิ่ม' : 'คุณขอคุยเพิ่ม' }}
                @else {{ $deal['mine'] ? 'รอลูกค้ายืนยัน' : 'ลูกค้าเสนอมา' }}
                @endif
                @if($deal['note'])<small>{{ $deal['note'] }}</small>@endif
            </span>
        </div>
        <dl class="nvm-kv nvm-gap-t">
            @if($deal['price'] !== null)<dt>ค่างาน</dt><dd class="nvm-num">{{ number_format((float) $deal['price'], 2) }} บาท</dd>@endif
            @if($deal['scheduled_at'])<dt>นัด</dt><dd class="nvm-num">{{ \App\Support\RiderWebUi::date($deal['scheduled_at']) }} น.</dd>@endif
        </dl>
        @if($deal['can_respond'])
            <div class="nvm-rd-acts nvm-gap-t">
                @foreach([[1, 'ตกลง', 'gold'], [0, 'ขอคุยเพิ่ม', 'line']] as [$val, $label, $cls])
                    <form method="POST" action="{{ route('provider.bookings.agreement.respond', $booking) }}" x-on:submit="busy ? $event.preventDefault() : busy = true">
                        @csrf<input type="hidden" name="accept" value="{{ $val }}"><input type="hidden" name="proposed_at" value="{{ $deal['proposed_at'] }}">
                        <button type="submit" :disabled="busy" class="nvm-btn nvm-btn--{{ $cls }}">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        @endif
    @endif
    @if($job['can_propose'])
        <button type="button" x-show="! edit" x-cloak x-on:click="edit = true" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-gap-t">แก้ราคาหรือเวลา</button>
        <form method="POST" action="{{ route('provider.bookings.agreement', $booking) }}" x-show="edit" class="nvm-form nvm-gap-t" x-on:submit="busy ? $event.preventDefault() : busy = true">
            @csrf
            <p class="nvm-desc">คุยกับลูกค้าให้ลงตัวก่อน แล้วใส่ราคาและเวลาให้ลูกค้ากดยืนยัน ราคาที่ยืนยันแล้วจะนับในหน้ารายได้</p>
            <div class="nvm-rd-grid">
                <div class="nvm-field"><label class="nvm-label" for="pv-price">ค่างาน (บาท)</label><input id="pv-price" class="nvm-input {{ $errors->has('price') ? 'is-bad' : '' }}" type="number" inputmode="decimal" name="price" min="0" step="any" value="{{ old('price', $deal['price'] ?? '') }}">@error('price')<span class="nvm-err">{{ $message }}</span>@enderror</div>
                <div class="nvm-field"><label class="nvm-label" for="pv-when">เวลานัด (ถ้าเปลี่ยน)</label><input id="pv-when" class="nvm-input {{ $errors->has('scheduled_at') ? 'is-bad' : '' }}" type="datetime-local" name="scheduled_at" value="{{ old('scheduled_at') }}">@error('scheduled_at')<span class="nvm-err">{{ $message }}</span>@enderror</div>
            </div>
            <div class="nvm-field"><label class="nvm-label" for="pv-note">รายละเอียด (ไม่บังคับ)</label><input id="pv-note" class="nvm-input" type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="เช่น รวมค่าอะไหล่แล้ว">@error('note')<span class="nvm-err">{{ $message }}</span>@enderror</div>
            <button type="submit" :disabled="busy" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>ส่งให้ลูกค้ายืนยัน</button>
        </form>
    @endif
</section>
