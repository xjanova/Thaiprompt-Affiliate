{{--
    หน้าต่าง "เงินเข้า-ออกลิ้นชัก" ใช้ร่วมกันทั้งหน้าขายหน้าร้านและหน้าแคชเชียร์
    เปิดด้วย: window.dispatchEvent(new CustomEvent('pos-cash-open')) — ส่ง detail.confirm มาด้วยถ้าคนใช้เครื่องเปลี่ยนไปแล้ว
    ต้องมี: $session (กะที่เปิดอยู่) · $confirm (ไม่มีใครลงเวลา: { pin, note } จาก PosCurrentStaffService::ownerConfirm · null = ใช้ได้เลย)
--}}
<style>[x-cloak] { display: none !important; }</style>
<div x-data="posCashDrawer(@js(route('pos.session.cash', $session)), @js($confirm ?? null))" @pos-cash-open.window="show($event.detail)" @keydown.escape.window="close()">
    <div x-show="open" x-cloak class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-black/60"
         role="dialog" aria-modal="true" aria-labelledby="pos-cash-title" @click.self="close()">
        <form @submit.prevent="save()" class="w-full max-w-md max-h-[92vh] overflow-y-auto rounded-2xl p-6 bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 shadow-2xl">
            <h2 id="pos-cash-title" class="text-lg font-bold">เงินเข้า-ออกลิ้นชัก</h2>
            <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">บันทึกเงินที่ไม่ได้มาจากการขาย ยอดปิดกะจะได้ตรง</p>

            <div class="mt-4 grid grid-cols-2 gap-2" role="radiogroup" aria-label="ประเภท">
                <button type="button" role="radio" :aria-checked="type === 'out'" @click="type = 'out'" class="min-h-[44px] rounded-xl font-medium border"
                        :class="type === 'out' ? 'bg-red-600 text-white border-red-600' : 'border-gray-300 dark:border-gray-600'">หยิบเงินออก</button>
                <button type="button" role="radio" :aria-checked="type === 'in'" @click="type = 'in'" class="min-h-[44px] rounded-xl font-medium border"
                        :class="type === 'in' ? 'bg-green-600 text-white border-green-600' : 'border-gray-300 dark:border-gray-600'">ใส่เงินเข้า</button>
            </div>

            <label for="pos-cash-amount" class="block mt-4 text-sm font-medium">จำนวนเงิน (บาท)</label>
            <input id="pos-cash-amount" x-ref="amount" type="number" inputmode="decimal" min="0.01" step="0.01" required x-model="amount"
                   class="mt-1 w-full min-h-[44px] px-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-lg font-bold">

            <label for="pos-cash-reason" class="block mt-4 text-sm font-medium">เหตุผล</label>
            <input id="pos-cash-reason" type="text" maxlength="255" required x-model="reason" placeholder="เช่น จ่ายค่าน้ำแข็ง แลกเงินทอน"
                   class="mt-1 w-full min-h-[44px] px-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700">

            {{-- ไม่มีพนักงานลงเวลา: ให้คนที่มีสิทธิ์ลงเวลา หรือเจ้าของร้านใส่ PIN กระเป๋าเงิน --}}
            <p x-show="confirm" x-text="confirm?.note" class="mt-4 text-sm text-amber-700 dark:text-amber-400"></p>
            <template x-if="confirm?.pin">
                <div>
                    <label for="pos-cash-pin" class="block mt-2 text-sm font-medium">PIN กระเป๋าเงินของเจ้าของร้าน</label>
                    <input id="pos-cash-pin" type="password" inputmode="numeric" autocomplete="off" maxlength="20" required x-model="pin"
                           class="mt-1 w-full min-h-[44px] px-4 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700">
                </div>
            </template>

            <p x-show="error" x-text="error" role="alert" class="mt-3 text-sm text-red-600 dark:text-red-400"></p>
            <p x-show="done" x-text="done" role="status" class="mt-3 text-sm text-green-700 dark:text-green-400"></p>

            <div class="mt-5 grid grid-cols-2 gap-2">
                <button type="button" @click="close()" :disabled="busy" class="min-h-[44px] rounded-xl font-medium bg-gray-200 dark:bg-gray-600">ปิด</button>
                <button type="submit" :disabled="busy || (confirm && !confirm.pin)" class="min-h-[44px] rounded-xl font-bold bg-blue-600 hover:bg-blue-700 text-white disabled:opacity-50">
                    <span x-text="busy ? 'กำลังบันทึก…' : 'บันทึก'"></span>
                </button>
            </div>
        </form>
    </div>
</div>
<script>
    function posCashDrawer(endpoint, confirm = null) {
        const newRef = () => window.crypto?.randomUUID?.() || Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);

        return {
            open: false, busy: false, type: 'out', amount: '', reason: '', error: '', done: '', ref: newRef(),
            confirm, pin: '',

            show(detail) {
                if (detail && detail.confirm !== undefined) this.confirm = detail.confirm;
                this.open = true; this.error = ''; this.done = ''; this.pin = '';
                this.$nextTick(() => this.$refs.amount.focus());
            },
            close() { if (!this.busy) { this.open = false; this.pin = ''; } },

            async save() {
                if (this.busy) return;
                this.busy = true; this.error = ''; this.done = '';
                try {
                    const res = await fetch(endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        // ref เดิมจนกว่าจะบันทึกสำเร็จ — เน็ตหลุดแล้วกดใหม่ต้องไม่เกิดรายการซ้ำ
                        body: JSON.stringify({ type: this.type, amount: this.amount, reason: this.reason, client_ref: this.ref, pin: this.confirm?.pin ? this.pin : null }),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.success) {
                        this.done = data.message;
                        this.amount = ''; this.reason = ''; this.pin = ''; this.ref = newRef();
                    } else if (data.code === 'OWNER_PIN_REQUIRED' && !this.confirm) {
                        // พนักงานออกงานไปแล้วหลังเปิดหน้านี้ → ขอ PIN เจ้าของร้านในหน้าต่างเดิม
                        this.confirm = { pin: true, note: data.message };
                    } else {
                        this.pin = '';
                        this.error = Object.values(data.errors || {})[0]?.[0] || data.message || 'บันทึกไม่สำเร็จ กรุณาลองใหม่';
                    }
                } catch (e) {
                    this.error = 'เชื่อมต่อไม่ได้ กรุณาตรวจอินเทอร์เน็ตแล้วกดบันทึกอีกครั้ง';
                } finally {
                    this.busy = false;
                }
            },
        };
    }
</script>
