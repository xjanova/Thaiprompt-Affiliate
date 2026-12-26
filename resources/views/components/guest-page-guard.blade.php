{{--
 | 🔒 กันหน้าสำหรับคนยังไม่ล็อกอิน (เข้าสู่ระบบ/สมัคร/ลิงก์ชวน) โผล่ซ้ำตอนกดย้อนกลับ
 |
 | เจ้าของสั่ง 2026-12-18: เครื่องที่ล็อกอินอยู่แล้วต้องไม่เห็นหน้าสมัครจนกว่าจะออกจากระบบ — ไปแดชบอร์ดเสมอ
 | ฝั่ง server มี middleware guest อยู่แล้ว แต่ปุ่มย้อนกลับของเบราว์เซอร์ดึงหน้าจาก back/forward cache
 | (ไม่ถาม server) → หน้าสมัครเก่าโผล่ทั้งที่ล็อกอินแล้ว · สคริปต์นี้สั่งโหลดใหม่ → middleware guest พาไปแดชบอร์ด
 --}}
<script>
    // persisted = หน้ามาจาก back/forward cache (ไม่ได้ถาม server) — โหลดใหม่ครั้งเดียวพอ (reload ไม่ persisted ซ้ำ)
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) { window.location.reload(); }
    });
</script>
