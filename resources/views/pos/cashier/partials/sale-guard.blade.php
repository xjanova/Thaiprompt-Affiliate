{{-- กันบิลซ้ำจากหน้าต่างชำระเงิน — ใช้ร่วมกันทั้งหน้าขายหน้าร้านและหน้าแคชเชียร์ --}}
<script>
    /**
     * เลขประจำบิล (client_sale_id): รายการเดิมส่งซ้ำได้เลขเดิม เซิร์ฟเวอร์คืนบิลเดิมไม่ขายซ้ำ
     * unknown = คำขอล่าสุดไม่รู้ผล (เน็ตหลุด) — ถ้ารายการเปลี่ยนไปแล้วต้องถามก่อนขายเป็นบิลใหม่
     */
    function posSaleGuard() {
        const newKey = () => window.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);

        return {
            id: null, signature: null, unknown: false,

            keyFor(signature) {
                if (this.id && this.signature === signature) return this.id;
                if (this.unknown && !confirm('บิลก่อนหน้าส่งไปแล้วแต่เน็ตหลุด อาจบันทึกสำเร็จแล้ว กรุณาดูที่ "บิลกะนี้" ก่อน\n\nต้องการบันทึกรายการนี้เป็นบิลใหม่ใช่ไหม')) return null;
                this.id = newKey();
                this.signature = signature;
                this.unknown = false;
                return this.id;
            },
            /** ตอบว่าไม่สำเร็จพร้อมรหัส/ข้อมูลผิด = ไม่ได้บันทึกแน่ · เซิร์ฟเวอร์ล่มหรือตอบอ่านไม่ออก = ยังไม่รู้ผล */
            settle(res, data) { this.unknown = !data.success && (res.ok || (res.status >= 500 && !data.code)); },
            done() { this.id = null; this.signature = null; this.unknown = false; },
            /** ตะกร้าถูกล้าง = จบบิลนี้ รายการที่เหมือนกันทุกอย่างของลูกค้าคนถัดไปต้องได้เลขใหม่ · true = บิลที่ทิ้งยังไม่รู้ผล */
            abandon() {
                const unsure = this.unknown;
                this.done();
                return unsure;
            },
        };
    }

    const POS_UNSURE_BILL = 'บิลก่อนหน้ายังไม่รู้ว่าบันทึกสำเร็จไหม กรุณาดูบิลล่าสุดที่ "บิลกะนี้ / คืนเงิน" ก่อนขายรายการเดิมอีกครั้ง';

    /** ข้อความผิดพลาดที่คนขายอ่านเข้าใจ (ไม่แสดงข้อความระบบภาษาอังกฤษ) */
    function posErrorText(res, data) {
        if (res.status === 401 || res.status === 419) return 'หมดเวลาเข้าสู่ระบบ กรุณาโหลดหน้านี้ใหม่';
        if (res.status === 429) return 'ส่งคำขอถี่เกินไป รอสักครู่แล้วลองใหม่';
        if (data.errors) return Object.values(data.errors)[0]?.[0] || 'ข้อมูลไม่ถูกต้อง';
        return (data.code || res.status < 500) && data.message ? data.message : 'บันทึกการขายไม่สำเร็จ กรุณาลองใหม่';
    }

    /** คิดยอดเป็นสตางค์ ปัดแบบเดียวกับ PosSaleService::percent() ฝั่งเซิร์ฟเวอร์ */
    const posSatang = (baht) => Math.round((Number(baht) || 0) * 100);
    const posPercent = (satang, percent) => Math.floor(satang * (Number(percent) || 0) / 100 + 0.5);
</script>
