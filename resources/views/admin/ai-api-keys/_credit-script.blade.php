{{-- ใช้คู่กับ _credit: ...aiKeyCredits({ id: credit }) ใน x-data ของหน้า --}}
@push('scripts')
<script>
function aiKeyCredits(initial) {
    return {
        credits: initial,
        creditBusy: {},

        // เปิดหน้าแล้วเช็คเฉพาะยอดที่เก่าเกิน 5 นาที ทีละคีย์ (หน้าไม่ต้องรอค่าย)
        async init() {
            for (const id of Object.keys(this.credits)) {
                if (this.credits[id].stale) await this.checkCredit(id);
            }
        },

        async checkCredit(id, announce = false) {
            if (this.creditBusy[id]) return;
            this.creditBusy[id] = true;
            try {
                const response = await fetch(`/admin/ai-api-keys/${id}/credits`, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
                });
                const body = await response.json();
                if (!body.data) throw new Error(body.message);
                this.credits[id] = body.data;
                if (announce) window.dispatchEvent(new CustomEvent('notify', { detail: { type: body.success ? 'success' : 'error', message: body.message } }));
            } catch (e) {
                if (announce) window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เช็คเครดิตไม่สำเร็จ ลองใหม่อีกครั้ง' } }));
            } finally {
                this.creditBusy[id] = false;
            }
        },
    };
}
</script>
@endpush
