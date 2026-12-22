{{-- Bank Transfer Configuration --}}
<x-royal.section title="การตั้งค่าโอนผ่านธนาคาร" icon="fa-building-columns">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> กำหนดบัญชีธนาคารที่ใช้รับเงินจากลูกค้า ลูกค้าจะโอนเงินและอัพโหลดสลิปเพื่อยืนยัน
        </x-royal.alert>

        <div>
            <label class="tr-label" for="cred_bank_name">ชื่อธนาคาร <span class="req">*</span></label>
            <select id="cred_bank_name" name="credentials[bank_name]"
                    class="tr-select"
                    required>
                <option value="">เลือกธนาคาร</option>
                <option value="ธนาคารกรุงเทพ" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารกรุงเทพ' ? 'selected' : '' }}>ธนาคารกรุงเทพ (BBL)</option>
                <option value="ธนาคารกสิกรไทย" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารกสิกรไทย' ? 'selected' : '' }}>ธนาคารกสิกรไทย (KBANK)</option>
                <option value="ธนาคารกรุงไทย" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารกรุงไทย' ? 'selected' : '' }}>ธนาคารกรุงไทย (KTB)</option>
                <option value="ธนาคารทหารไทยธนชาต" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารทหารไทยธนชาต' ? 'selected' : '' }}>ธนาคารทหารไทยธนชาต (TTB)</option>
                <option value="ธนาคารไทยพาณิชย์" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารไทยพาณิชย์' ? 'selected' : '' }}>ธนาคารไทยพาณิชย์ (SCB)</option>
                <option value="ธนาคารกรุงศรีอยุธยา" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารกรุงศรีอยุธยา' ? 'selected' : '' }}>ธนาคารกรุงศรีอยุธยา (BAY)</option>
                <option value="ธนาคารเกียรตินาคินภัทร" {{ old('credentials.bank_name', data_get($paymentGateway->credentials, 'bank_name')) === 'ธนาคารเกียรตินาคินภัทร' ? 'selected' : '' }}>ธนาคารเกียรตินาคินภัทร (KKP)</option>
            </select>
        </div>

        <div>
            <label class="tr-label" for="cred_account_number">เลขที่บัญชี <span class="req">*</span></label>
            <input type="text" id="cred_account_number" name="credentials[account_number]"
                   value="{{ old('credentials.account_number', data_get($paymentGateway->credentials, 'account_number')) }}"
                   class="tr-input"
                   placeholder="123-4-56789-0"
                   required>
            <p class="tr-help">ตัวอย่าง: 123-4-56789-0</p>
        </div>

        <div>
            <label class="tr-label" for="cred_account_name">ชื่อบัญชี <span class="req">*</span></label>
            <input type="text" id="cred_account_name" name="credentials[account_name]"
                   value="{{ old('credentials.account_name', data_get($paymentGateway->credentials, 'account_name')) }}"
                   class="tr-input"
                   placeholder="นายสมชาย ใจดี"
                   required>
        </div>

        <div>
            <label class="tr-label" for="cred_branch">สาขา</label>
            <input type="text" id="cred_branch" name="credentials[branch]"
                   value="{{ old('credentials.branch', data_get($paymentGateway->credentials, 'branch')) }}"
                   class="tr-input"
                   placeholder="สาขาสยามสแควร์">
        </div>

        <div class="tr-total">
            <p class="mt-0 mb-2 font-semibold"><i class="fas fa-lightbulb text-tr-gold-ink" aria-hidden="true"></i> วิธีการใช้งาน</p>
            <ol class="list-decimal pl-5 m-0 space-y-1">
                <li>กรอกข้อมูลบัญชีธนาคารของคุณ</li>
                <li>ลูกค้าจะเห็นข้อมูลบัญชีและโอนเงิน</li>
                <li>ลูกค้าอัพโหลดสลิปการโอนเงิน</li>
                <li>แอดมินตรวจสอบและอนุมัติการฝากเงิน</li>
            </ol>
        </div>
    </div>
</x-royal.section>
