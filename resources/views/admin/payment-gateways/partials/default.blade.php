{{-- Default Gateway Configuration --}}
<x-royal.section :title="'การตั้งค่า '.$paymentGateway->name" icon="fa-gear">
    <div class="space-y-4">
        <x-royal.alert tone="info">
            <strong>คำแนะนำ:</strong> กำหนดค่าสำหรับ {{ $paymentGateway->name }}
        </x-royal.alert>

        <div>
            <label class="tr-label" for="name">ชื่อที่แสดง</label>
            <input type="text" id="name" name="name"
                   value="{{ old('name', $paymentGateway->name) }}"
                   class="tr-input">
        </div>

        <div>
            <label class="tr-label" for="description">คำอธิบาย</label>
            <textarea id="description" name="description" rows="3"
                      class="tr-textarea">{{ old('description', $paymentGateway->description) }}</textarea>
        </div>

        <div>
            <label class="tr-label" for="instructions">คำแนะนำการตั้งค่า</label>
            <textarea id="instructions" name="instructions" rows="5"
                      class="tr-textarea">{{ old('instructions', $paymentGateway->instructions) }}</textarea>
        </div>

        <div>
            <label class="tr-label" for="help_url">ลิงก์เอกสารช่วยเหลือ</label>
            <input type="url" id="help_url" name="help_url"
                   value="{{ old('help_url', $paymentGateway->help_url) }}"
                   class="tr-input"
                   placeholder="https://...">
        </div>
    </div>
</x-royal.section>
