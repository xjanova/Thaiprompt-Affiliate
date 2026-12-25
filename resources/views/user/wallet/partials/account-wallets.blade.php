{{-- บัญชีนี้รับเงินจากกระเป๋าไหน · ตัวแปร: $picked (array|null, null = ทุกใบ) --}}
@php $useAll = empty($picked); @endphp
<fieldset class="nvm-field m-0 min-w-0 border-0 p-0" x-data="{ all: @js($useAll) }">
    <legend class="nvm-label">รับเงินจากกระเป๋าไหน</legend>
    <input type="hidden" name="wallet_all" value="0">
    <label class="nvm-check">
        <input type="checkbox" name="wallet_all" value="1" x-model="all" @checked($useAll)>
        <span>ใช้บัญชีเดียวกันทั้งหมด</span>
    </label>
    <div class="nvm-stack" x-show="! all" @if($useAll) x-cloak @endif>
        @foreach(\App\Models\Wallet::TYPES as $type)
            <label class="nvm-check">
                <input type="checkbox" name="wallet_types[]" value="{{ $type }}" :disabled="all" @checked(! $useAll && in_array($type, $picked, true))>
                <span>{{ \App\Models\Wallet::typeLabel($type) }}</span>
            </label>
        @endforeach
        <span class="nvm-help">เลือกได้หลายใบ บัญชีนี้จะใช้ถอนได้เฉพาะกระเป๋าที่ติ๊ก</span>
    </div>
</fieldset>
