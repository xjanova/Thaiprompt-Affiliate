{{-- ตัวช่วยของแผงผู้รับงาน: นับเวลาที่เหลือให้ตอบ (pvCountdown) --}}
<script>
window.pvCountdown = function (deadline) {
    return {
        text: '', late: false, timer: null,
        init() { this.tick(); this.timer = setInterval(() => this.tick(), 1000); },
        destroy() { clearInterval(this.timer); },
        tick() {
            var s = Math.floor((new Date(deadline) - Date.now()) / 1000);
            this.late = s < 120;
            if (s <= 0) { this.text = 'หมดเวลาตอบแล้ว ระบบกำลังหาคนอื่น'; clearInterval(this.timer); return; }
            var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60);
            this.text = 'ตอบภายใน ' + (h ? h + ' ชม. ' + m + ' นาที' : (m ? m + ' นาที ' : '') + (s % 60) + ' วินาที');
        }
    };
};
</script>
