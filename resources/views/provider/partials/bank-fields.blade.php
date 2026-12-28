{{-- บัญชีธนาคาร — ตัวแปร: $provider (null ได้), $banks, $bag ('default'|'bank') --}}
@php
    $bankErr = $errors->getBag($bag ?? 'default');
    $bankNow = (string) old('bank_name', $provider?->bank_name);
    // ค่าเดิมจากฟอร์มรุ่นก่อน (เช่น "กสิกรไทย") ต้องไม่หายตอนเปิดแก้
    $bankList = $bankNow !== '' && ! in_array($bankNow, $banks, true) ? [$bankNow, ...$banks] : $banks;
@endphp
<div class="nvm-rd-grid nvm-rd-grid--3">
    <div class="nvm-field">
        <label class="nvm-label" for="bank_name">ธนาคาร <em>*</em></label>
        <select id="bank_name" class="nvm-input {{ $bankErr->has('bank_name') ? 'is-bad' : '' }}" name="bank_name" required>
            <option value="">เลือกธนาคาร</option>
            @foreach($bankList as $bank)<option value="{{ $bank }}" @selected($bankNow === $bank)>{{ $bank }}</option>@endforeach
        </select>
        @if($bankErr->has('bank_name'))<span class="nvm-err">{{ $bankErr->first('bank_name') }}</span>@endif
    </div>
    <div class="nvm-field">
        <label class="nvm-label" for="bank_account_number">เลขบัญชี <em>*</em></label>
        <input id="bank_account_number" class="nvm-input nvm-num {{ $bankErr->has('bank_account_number') ? 'is-bad' : '' }}" type="text" inputmode="numeric" autocomplete="off" name="bank_account_number" required maxlength="20" value="{{ old('bank_account_number', $provider?->bank_account_number) }}">
        @if($bankErr->has('bank_account_number'))<span class="nvm-err">{{ $bankErr->first('bank_account_number') }}</span>@endif
    </div>
    <div class="nvm-field">
        <label class="nvm-label" for="bank_account_name">ชื่อบัญชี <em>*</em></label>
        <input id="bank_account_name" class="nvm-input {{ $bankErr->has('bank_account_name') ? 'is-bad' : '' }}" type="text" name="bank_account_name" required maxlength="255" value="{{ old('bank_account_name', $provider?->bank_account_name) }}">
        @if($bankErr->has('bank_account_name'))<span class="nvm-err">{{ $bankErr->first('bank_account_name') }}</span>@endif
    </div>
</div>
