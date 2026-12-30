{{-- ไฟล์บันทึกที่พักอยู่ในเบราว์เซอร์เครื่องนี้ (ต้องอยู่ใน x-data="meetingRoom") · $list = ชื่อรายการที่จะแสดง --}}
<div class="mt-files" x-show="{{ $list }}.length" x-cloak>
    <p class="font-semibold">ไฟล์บันทึกในเครื่องนี้</p>
    <template x-for="f in {{ $list }}" :key="f.id">
        <div class="mt-file">
            <div class="who"><b x-text="f.title"></b><span class="mt-sub" x-text="fileDate(f) + ' · ' + fileInfo(f)"></span><span class="mt-sub" x-text="fileState(f)"></span></div>
            <button type="button" class="mt-act small primary" @click="saveRec(f, true)" :disabled="!!saving" x-text="f.saved ? 'เซฟอีกครั้ง' : 'เซฟไฟล์'"></button>
            <button type="button" class="mt-act small" @click="dropRec(f)" :disabled="!!saving">ลบ</button>
        </div>
    </template>
</div>
