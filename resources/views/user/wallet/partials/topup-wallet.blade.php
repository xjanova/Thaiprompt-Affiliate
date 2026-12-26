{{-- เลือกกระเป๋าที่จะเติม · ตัวแปร: $walletOptions (ชนิด => ชื่อ), $wallet (ใบที่เลือกอยู่), $fieldId --}}
@if(count($walletOptions) > 1)
    <div class="nvm-field">
        <label class="nvm-label" for="{{ $fieldId }}">เติมเข้ากระเป๋า <em>*</em></label>
        <select id="{{ $fieldId }}" name="wallet" class="nvm-input" required>
            @foreach($walletOptions as $type => $label)
                <option value="{{ $type }}" @selected(old('wallet', $wallet->type) === $type)>{{ $label }}</option>
            @endforeach
        </select>
        <span class="nvm-help">เลือกให้ถูกใบ เพราะเงินย้ายข้ามกระเป๋าภายหลังไม่ได้</span>
    </div>
@endif
