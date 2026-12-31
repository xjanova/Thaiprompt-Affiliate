<div class="mt-3" x-data="{
    open: false, q: '', rows: [], selected: {}, page: 1, more: false, busy: false, sending: false, problem: '', seq: 0,
    async load(page) {
        const seq = ++this.seq
        this.problem = ''
        this.busy = true
        try {
            const res = await fetch({{ Js::from(route('meeting.team', $room, false)) }} + '?' + new URLSearchParams({ q: this.q, page }), {headers: {Accept:'application/json'}})
            if (!res.ok) throw new Error()
            const data = await res.json()
            if (seq === this.seq) { this.rows = data.rows; this.more = data.more; this.page = page }
        } catch {
            if (seq === this.seq) this.problem = 'โหลดรายชื่อไม่ได้ ลองค้นหาอีกครั้ง'
        } finally { if (seq === this.seq) this.busy = false }
    },
}">
    <button type="button" class="{{ $ghost }}" :aria-expanded="open" @click="open = !open; if(open) load(1)">เลือกทีมเพื่อส่งลิงก์</button>
    <form x-cloak x-show="open" method="POST" action="{{ route('meeting.invite', $room) }}" class="mt-3 space-y-3 text-gray-900 dark:text-gray-100" @submit="sending = true">
        @csrf
        <input type="search" class="{{ $input }}" maxlength="60" x-model="q" @input.debounce.350ms="load(1)" @keydown.enter.prevent="load(1)" placeholder="ค้นหาชื่อหรือรหัสในทีมของฉัน" aria-label="ค้นหาสมาชิกในทีม">
        <p role="status" x-show="busy || problem || !rows.length" x-text="busy ? 'กำลังค้นหา…' : (problem || 'ไม่พบสมาชิกในทีม')"></p>
        <div class="max-h-56 overflow-y-auto grid sm:grid-cols-2 gap-2" x-show="!busy && !problem">
            <template x-for="m in rows" :key="m.id">
                <label class="flex gap-2 p-2 items-center rounded-lg bg-slate-100 dark:bg-slate-900">
                    <input type="checkbox" :checked="!!selected[m.id]" :disabled="!selected[m.id] && Object.keys(selected).length >= 100"
                        @change="if ($event.target.checked) selected[m.id] = m; else delete selected[m.id]">
                    <span class="truncate" x-text="m.name"></span><small class="opacity-75" x-text="m.code"></small>
                </label>
            </template>
        </div>
        <div class="flex gap-3" x-show="page > 1 || more">
            <button type="button" :disabled="busy || page <= 1" @click="load(page - 1)">ก่อนหน้า</button>
            <span x-text="page"></span>
            <button type="button" :disabled="busy || !more" @click="load(page + 1)">ถัดไป</button>
        </div>
        <div class="flex flex-wrap gap-2">
            <template x-for="person in Object.values(selected)" :key="person.id">
                <label class="bg-amber-100 text-slate-950 rounded-lg px-2 py-1">
                    <input type="hidden" name="members[]" :value="person.id">
                    <button type="button" @click="delete selected[person.id]" x-text="person.name + ' ×'"></button>
                </label>
            </template>
        </div>
        <button type="submit" class="{{ $gold }}" :disabled="sending || !Object.keys(selected).length" x-text="sending ? 'กำลังส่ง…' : 'ส่งแจ้งเตือนให้ ' + Object.keys(selected).length + ' คน'"></button>
        <p class="text-xs opacity-75">ส่งเฉพาะคนที่เลือก ครั้งละไม่เกิน 100 คน</p>
    </form>
</div>
