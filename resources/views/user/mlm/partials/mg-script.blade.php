<script>
/**
 * ผังผู้บริหาร — พีระมิด/รายชั้นเปิดชั้นเดียวกัน · รายชื่อโหลดทีละหน้า (20 คน)
 * ใช้ร่วม: หน้าสมาชิก (route ของผู้ใช้ที่ล็อกอิน) + หน้าแอดมิน (route ที่ผูกกับสมาชิกที่เลือก)
 * คำขอที่ตอบช้ากว่าคำขอใหม่ถูกทิ้ง (seq) — กดสลับชั้นเร็ว ๆ แล้วรายชื่อไม่สลับผิดชั้น
 * treeUrl (แอดมิน) = หน้าผังของสมาชิกที่กด — rowUrl() ต่อ ?code= ให้
 */
function nvtManagement(levelUrl, searchUrl, firstLevel, treeUrl = null) {
    return {
        open: null, page: null, loading: false, err: '', seq: 0,
        q: '', hits: [], searching: false, sseq: 0,

        init() { if (firstLevel) { this.toggle(firstLevel); } },

        toggle(lv, scroll = false) {
            if (this.open === lv && ! scroll) { this.open = null; return; }
            this.open = lv;
            this.q = '';
            this.fetchLevel(lv, 1);
            if (scroll) {
                this.$nextTick(() => document.getElementById('nvt-lv-' + lv)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
            }
        },

        async fetchLevel(lv, p) {
            const my = ++this.seq;
            this.loading = true; this.err = '';
            try {
                const sep = levelUrl.includes('?') ? '&' : '?';
                const res = await fetch(levelUrl + sep + 'level=' + lv + '&page=' + p, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my !== this.seq) { return; }
                if (! res.ok || ! json.success) { throw new Error(json.message || 'โหลดรายชื่อไม่สำเร็จ ลองใหม่อีกครั้ง'); }
                this.page = json.data;
            } catch (e) {
                if (my === this.seq) { this.err = e.message; this.page = null; }
            } finally {
                if (my === this.seq) { this.loading = false; }
            }
        },

        async search() {
            const q = this.q.trim();
            const my = ++this.sseq;
            if (q.length < 2) { this.hits = []; this.searching = false; return; }
            this.searching = true;
            try {
                const sep = searchUrl.includes('?') ? '&' : '?';
                const res = await fetch(searchUrl + sep + 'q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const json = await res.json().catch(() => ({}));
                if (my === this.sseq) { this.hits = (res.ok && json.success) ? json.data : []; }
            } catch (e) {
                if (my === this.sseq) { this.hits = []; }
            } finally {
                if (my === this.sseq) { this.searching = false; }
            }
        },

        rowUrl(code) {
            if (! treeUrl || ! code) { return '#'; }
            return treeUrl + (treeUrl.includes('?') ? '&' : '?') + 'code=' + encodeURIComponent(code);
        },

        date(iso) {
            if (! iso) { return '-'; }
            const d = new Date(iso);
            return isNaN(d) ? '-' : d.toLocaleDateString('th-TH', { day: 'numeric', month: 'short', year: '2-digit' });
        },
    };
}
</script>
