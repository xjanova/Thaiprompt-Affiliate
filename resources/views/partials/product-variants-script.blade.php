{{-- ตัวแก้ไขสี/ขนาดของสินค้า ใช้ร่วมกันระหว่างฟอร์มผู้ขายและฟอร์มสินค้า Official Shop · ราคาเริ่มต้นอ่านจาก price ของ x-data ชั้นนอก --}}
<script>
/**
 * ตัวแก้ไขตัวเลือกสินค้า (ไม่เกิน 2 กลุ่ม · ไม่เกิน 100 แบบ) — ส่งทั้งหมดเป็น JSON ในช่อง variants_json
 */
function productVariantsV4(cfg) {
    cfg = cfg || {};
    const keyOf = (values) => JSON.stringify(values.map((v) => String(v).trim().toLowerCase()));
    const known = {};
    (cfg.rows || []).forEach((r) => { if (Array.isArray(r.values)) known[keyOf(r.values)] = r; });

    return {
        enabled: !!cfg.enabled,
        options: (cfg.options || []).map((g) => ({ name: g.name || '', values: Array.isArray(g.values) ? g.values.slice() : [] })),
        drafts: [],
        rows: [],
        known: known,
        tooMany: false,

        init() {
            if (this.enabled && this.options.length === 0) this.options.push({ name: '', values: [] });
            this.rebuild();
            this.$nextTick(() => this.emit());
        },

        toggle() {
            if (this.enabled && this.options.length === 0) this.options.push({ name: '', values: [] });
            this.changed();
        },

        get json() {
            if (!this.enabled) return JSON.stringify({ enabled: false });
            return JSON.stringify({
                enabled: true,
                options: this.options,
                rows: this.rows.map((r) => ({ values: r.values, price: r.price, stock: r.stock, orig_stock: r.orig_stock, sku: r.sku, active: r.active })),
            });
        },

        defaultPrice() {
            const p = parseFloat(this.price);
            return isFinite(p) && p > 0 ? String(p) : '';
        },

        /** ปุ่มลัด "+ สี" / "+ ขนาด": ใช้กลุ่มที่ยังว่างอยู่ก่อน ค่อยเพิ่มกลุ่มใหม่ */
        addGroup(name) {
            const blank = name ? this.options.find((g) => !String(g.name).trim() && g.values.length === 0) : null;
            if (blank) blank.name = name;
            else if (this.options.length < 2) this.options.push({ name: name || '', values: [] });
            this.changed();
        },
        hasGroup(name) {
            return this.options.some((g) => String(g.name).trim() === name);
        },
        /** คำที่ใช้บ่อยของกลุ่มนี้ที่ยังไม่ได้ใส่ */
        suggest(gi) {
            const group = this.options[gi];
            const name = String((group && group.name) || '').trim();
            const words = /สี|colou?r/i.test(name) ? ['ดำ', 'ขาว', 'เทา', 'แดง', 'ชมพู', 'ฟ้า', 'น้ำเงิน', 'เขียว', 'เหลือง', 'น้ำตาล']
                : (/ขนาด|ไซซ์|ไซส์|size/i.test(name) ? ['S', 'M', 'L', 'XL', 'XXL'] : []);
            return words.filter((w) => !group.values.some((v) => v.toLowerCase() === w.toLowerCase()));
        },
        pick(gi, word) {
            this.options[gi].values.push(word);
            this.changed();
        },
        removeGroup(gi) {
            this.options.splice(gi, 1);
            this.drafts.splice(gi, 1);
            this.changed();
        },
        addValue(gi) {
            const raw = String(this.drafts[gi] || '').trim();
            if (!raw) return;
            const group = this.options[gi];
            raw.split(',').map((v) => v.trim()).filter(Boolean).forEach((v) => {
                if (group.values.length >= 100) return;
                if (!group.values.some((x) => x.toLowerCase() === v.toLowerCase())) group.values.push(v.slice(0, 80));
            });
            this.drafts[gi] = '';
            this.changed();
        },
        removeValue(gi, vi) {
            this.options[gi].values.splice(vi, 1);
            this.changed();
        },
        fillPrice() {
            const p = this.defaultPrice();
            if (!p) return;
            this.rows.forEach((r) => { r.price = p; });
            this.emit();
        },

        /** สร้างตารางทุกแบบใหม่ คงค่าที่กรอกไว้ของแบบเดิม */
        rebuild() {
            this.rows.forEach((r) => { this.known[r.key] = r; });
            const groups = this.options.filter((g) => g.values.length > 0);
            let combos = groups.length ? [[]] : [];
            groups.forEach((g) => {
                const next = [];
                combos.forEach((prefix) => g.values.forEach((v) => next.push(prefix.concat([v]))));
                combos = next;
            });
            this.tooMany = combos.length > 100;
            this.rows = combos.slice(0, 100).map((values) => {
                const key = keyOf(values);
                const old = this.known[key] || {};
                return {
                    key: key,
                    values: values,
                    price: old.price !== undefined && old.price !== '' ? String(old.price) : this.defaultPrice(),
                    stock: old.stock !== undefined ? old.stock : 0,
                    orig_stock: old.orig_stock !== undefined ? old.orig_stock : null,
                    sku: old.sku || '',
                    active: old.active !== undefined ? !!old.active : true,
                };
            });
        },

        changed() {
            this.rebuild();
            this.emit();
        },

        /** แจ้งช่องสต็อกรวมของสินค้า */
        emit() {
            const total = this.rows.filter((r) => r.active).reduce((sum, r) => sum + Math.max(0, parseInt(r.stock, 10) || 0), 0);
            window.dispatchEvent(new CustomEvent('variants-changed', { detail: { enabled: this.enabled, total: total } }));
        },
    };
}
</script>
