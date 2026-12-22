{{-- ดูรูปหลักฐานเต็มจอของหน้าโต๊ะอนุมัติ — เรียกด้วย $dispatch('desk-zoom', url)
     ใช้ <dialog> เพื่อให้ Esc ปิดเฉพาะรูป ไม่ปิดแผงรายละเอียดไปด้วย --}}
<dialog class="tr-dialog" aria-label="ภาพเต็ม" x-data="{ src: '' }" style="width:auto; max-width:calc(100vw - 32px);"
        @desk-zoom.window="src = $event.detail; $el.showModal()" @click="$el.close()">
    <img :src="src || null" alt="ภาพเต็ม" style="display:block; max-width:calc(100vw - 34px); max-height:calc(100vh - 50px);">
</dialog>
