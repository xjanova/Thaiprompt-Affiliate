<div class="mt-present">
    <video autoplay playsinline muted x-effect="bind($el, sharer?.id, 'share', presenting?.id)"></video>
    <div class="mt-present-controls">
        <div class="mt-present-line">
            <b class="truncate" x-text="presenting?.name"></b>
            <button type="button" class="mt-act small" @click="modal = 'share'">เปลี่ยนไฟล์</button>
            <button type="button" class="mt-act small danger" :disabled="fileBusy" @click="stopShare()">หยุดแชร์</button>
        </div>
        <div class="mt-present-line" x-show="presenting?.pages">
            <button type="button" class="mt-act small" :disabled="slideBusy || presenting?.page <= 1" @click="turnFile(-1)">‹ ย้อนกลับ</button>
            <span x-text="presenting?.page + ' / ' + presenting?.pages"></span>
            <button type="button" class="mt-act small primary" :disabled="slideBusy || presenting?.page >= presenting?.pages" @click="turnFile(1)">ถัดไป ›</button>
        </div>
        <div class="mt-present-line" x-show="presenting?.video">
            <button type="button" class="mt-act small primary" @click="playFile()" x-text="presenting?.paused ? 'เล่น' : 'พัก'"></button>
            <input type="range" aria-label="เลื่อนวิดีโอ" class="flex-1 min-w-0" min="0" step=".1" :max="presenting?.duration || 1" :value="presenting?.time || 0" @input="playFile($event.target.value)">
            <small x-text="Math.floor(presenting?.time || 0) + ' / ' + Math.ceil(presenting?.duration || 0) + ' วิ'"></small>
        </div>
    </div>
</div>
