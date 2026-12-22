{{--
    ช่องกรอก PV สินค้า (ใช้ร่วม create/edit) — อยู่ใน <form> ของหน้าแม่ และใน x-data="mldPvForm(...)"
    ช่องติ๊กมี hidden 0 นำหน้า: ติ๊กออกแล้วบันทึกเป็น false จริง (เดิมค่าเก่าค้าง)
    @param \App\Models\MlmProductPv|null $pv
    @param float $globalRate คอมต่อ PV กลาง
--}}
<div class="grid gap-3.5 items-end grid-cols-[repeat(auto-fit,minmax(min(100%,220px),1fr))]">
    <label class="flex flex-col gap-1.5 min-w-0">
        <span class="tr-label">PV ต่อชิ้น</span>
        <input type="number" name="pv_value" class="tr-input" x-model="pv" min="0" step="0.01" inputmode="decimal" required>
        <span class="tr-help" x-show="price > 0" x-text="'≈ ' + pctOfPrice() + '% ของราคา ฿' + money(price)"></span>
        @error('pv_value')<span class="tr-error">{{ $message }}</span>@enderror
    </label>

    <div class="flex flex-col gap-1.5 min-w-0">
        <span class="tr-label">คอมต่อ PV</span>
        <input type="hidden" name="use_global_rate" value="0">
        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
            <input type="checkbox" name="use_global_rate" value="1" x-model="useGlobal">
            <span>ใช้อัตรากลาง ฿{{ rtrim(rtrim(number_format((float) $globalRate, 2), '0'), '.') ?: '0' }} / PV</span>
        </label>
    </div>

    <label class="flex flex-col gap-1.5 min-w-0" x-show="!useGlobal" x-cloak>
        <span class="tr-label">คอมต่อ PV ของสินค้านี้ (บาท)</span>
        <input type="number" name="custom_commission_per_pv" class="tr-input" x-model="custom" min="0" step="0.01" inputmode="decimal" :required="!useGlobal" :disabled="useGlobal">
        @error('custom_commission_per_pv')<span class="tr-error">{{ $message }}</span>@enderror
    </label>
</div>

<div class="flex flex-wrap items-center gap-x-3.5 gap-y-1.5 my-3 p-3 rounded-lg border border-tr-border bg-tr-raised [&>i]:text-tr-gold-ink [&_.y]:text-tr-success [&_.y]:font-semibold [&_.n]:text-tr-danger [&_.n]:font-semibold">
    <i class="fas fa-calculator"></i>
    <span>ขาย 1 ชิ้น = <b x-text="num(pv)"></b> PV · กองคอม PV ต่อชิ้น <b x-text="'฿' + money(poolPerPiece())"></b></span>
    <span class="text-tr-muted">กองนี้แบ่งให้ผังผู้บริโภคตามอัตราต่อชั้น</span>
</div>

<div class="grid gap-4 lg:grid-cols-2 items-start">
    <div class="flex flex-col gap-1.5 min-w-0">
        <span class="tr-label">การแสดงผลที่หน้าสินค้า</span>
        <input type="hidden" name="show_pv_on_product_page" value="0">
        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
            <input type="checkbox" name="show_pv_on_product_page" value="1" @checked(old('show_pv_on_product_page', $pv?->show_pv_on_product_page ?? true))>
            <span>แสดง PV ให้ลูกค้าเห็น</span>
        </label>
        <input type="hidden" name="show_commission_preview" value="0">
        <label class="flex items-center gap-2.5 min-h-[40px] cursor-pointer [&>input]:w-[18px] [&>input]:h-[18px]">
            <input type="checkbox" name="show_commission_preview" value="1" @checked(old('show_commission_preview', $pv?->show_commission_preview ?? true))>
            <span>แสดงตัวอย่างค่าคอม</span>
        </label>
    </div>
    <div class="flex flex-col gap-1.5 min-w-0">
        <label class="flex flex-col gap-1.5 min-w-0">
            <span class="tr-label">คำอธิบาย PV (ภาษาไทย)</span>
            <textarea name="pv_description_th" rows="2" maxlength="2000" class="tr-textarea">{{ old('pv_description_th', $pv?->pv_description_th) }}</textarea>
        </label>
        <label class="flex flex-col gap-1.5 min-w-0">
            <span class="tr-label">คำอธิบาย PV (อังกฤษ · ไม่บังคับ)</span>
            <textarea name="pv_description" rows="2" maxlength="2000" class="tr-textarea">{{ old('pv_description', $pv?->pv_description) }}</textarea>
        </label>
    </div>
</div>

@once
    @push('scripts')
    <script>
        /**
         * ฟอร์ม PV สินค้า — คำนวณตัวอย่างคอมต่อชิ้น + กันกดบันทึกซ้ำ
         */
        function mldPvForm(cfg) {
            return {
                pv: cfg.pv,
                useGlobal: !!cfg.useGlobal,
                custom: cfg.custom,
                price: parseFloat(cfg.price) || 0,
                globalRate: parseFloat(cfg.globalRate) || 0,
                busy: false,
                rate() { return this.useGlobal ? this.globalRate : (parseFloat(this.custom) || 0); },
                poolPerPiece() { return (parseFloat(this.pv) || 0) * this.rate(); },
                pctOfPrice() { return this.price > 0 ? (((parseFloat(this.pv) || 0) / this.price) * 100).toLocaleString('th-TH', { maximumFractionDigits: 1 }) : '0'; },
                num(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { maximumFractionDigits: 2 }); },
                money(n) { return (parseFloat(n) || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            };
        }
    </script>
    @endpush
@endonce
