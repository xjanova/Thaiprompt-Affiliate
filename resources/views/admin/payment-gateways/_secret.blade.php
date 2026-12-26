{{--
 | ช่องกรอกคีย์ลับของช่องทางชำระเงิน — คีย์จริงต้องไม่ออกไปถึงเบราว์เซอร์ บอกได้แค่ว่าตั้งไว้แล้วหรือยัง
 |
 | @include('admin.payment-gateways._secret', ['key' => 'secret_key', 'label' => 'Secret Key', 'required' => true, 'placeholder' => 'sk_live_...', 'help' => '...'])
 | group: credentials (ค่าเริ่มต้น) หรือ test_credentials
 |
 | ห้ามใส่ value/old() ในช่องนี้ · เว้นว่าง = ใช้คีย์เดิม (ตัดสินใน PaymentGatewayController::keepSecrets)
 | ปุ่มลบส่งไปที่ฟอร์ม #clear-secret ท้ายหน้า edit
--}}
@php
    $group = $group ?? 'credentials';
    $isSet = $paymentGateway->hasSecret($group, $key);
    $inputId = ($group === 'credentials' ? 'cred_' : 'test_credentials_').$key;
@endphp
<div>
    <div class="flex flex-wrap items-center gap-2 mb-1.5">
        <label class="tr-label !mb-0" for="{{ $inputId }}">{{ $label }} @if($required ?? false)<span class="req">*</span>@endif</label>
        @if($isSet)
            <x-royal.status tone="success" icon="fa-circle-check" label="ตั้งค่าแล้ว" />
        @else
            <x-royal.status tone="warning" icon="fa-circle-minus" label="ยังไม่ตั้งค่า" />
        @endif
    </div>
    <div class="flex gap-2">
        {{-- autocomplete="new-password" กันเบราว์เซอร์เติมรหัสผ่านของแอดมินลงมาทับคีย์ --}}
        <input type="password" id="{{ $inputId }}" name="{{ $group }}[{{ $key }}]"
               class="tr-input tr-code flex-1 min-w-0" autocomplete="new-password" spellcheck="false" data-1p-ignore data-lpignore="true"
               placeholder="{{ $isSet ? 'เว้นว่างไว้ = ใช้คีย์เดิม' : ($placeholder ?? '') }}"
               @required(($required ?? false) && ! $isSet)>
        @if($isSet)
            <button type="submit" form="clear-secret" name="field" value="{{ $group }}.{{ $key }}" class="tr-btn text-tr-danger shrink-0"
                    aria-label="ลบ {{ $label }}"
                    data-confirm="ลบ {{ $label }} ของ {{ $paymentGateway->name }} ออกจากระบบ ช่องทางนี้อาจรับเงินไม่ได้จนกว่าจะกรอกคีย์ใหม่ และค่าอื่นในหน้านี้ที่ยังไม่ได้บันทึกจะหายไป"
                    data-confirm-title="ลบคีย์นี้?" data-confirm-ok="ลบคีย์" data-confirm-tone="danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
        @endif
    </div>
    @if($help ?? null)<p class="tr-help">{{ $help }}</p>@endif
</div>
