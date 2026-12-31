<section x-show="can.share && supportsFiles" class="mt-tray" @drop.prevent="addFiles($event.dataTransfer)" @dragover.prevent>
    <div class="flex items-center justify-between gap-2">
        <h3 class="font-semibold">ไฟล์พร้อมนำเสนอ <small x-text="tray.length + '/12'"></small></h3>
        <label class="mt-act primary small">
            + เตรียมไฟล์
            <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif,image/avif,video/*,.pptx" multiple @change="addFiles($event.target)">
        </label>
    </div>
    <p class="mt-sub mt-2">ลากภาพ วิดีโอ หรือ PowerPoint (.pptx) มาวางที่นี่ เลือกได้หลายไฟล์</p>
    <p class="mt-sub" x-show="!tray.length">ไฟล์อยู่ในเครื่องนี้จนออกจากห้อง กดภาพตัวอย่างเพื่อขึ้นจอทันที</p>
    <ul class="mt-filelist" aria-live="polite">
        <template x-for="f in tray" :key="f.id">
            <li :class="presenting?.id === f.id && 'live'">
                <button class="mt-filepick" type="button" :disabled="!f.thumb || fileBusy || publishing" @click="presentFile(f.id)">
                    <span class="mt-thumb"><template x-if="f.thumb"><img :src="f.thumb" alt=""></template></span>
                    <span class="min-w-0">
                        <strong class="block truncate" x-text="f.name"></strong>
                        <small class="block" x-text="f.error || (!f.thumb ? 'กำลังเตรียม…' : f.kind + (f.pages ? ' · ' + f.pages + ' หน้า' : ''))"></small>
                    </span>
                    <b x-show="f.thumb" x-text="presenting?.id === f.id ? 'ขึ้นจออยู่' : 'ขึ้นจอ'"></b>
                </button>
                <button class="mt-filedrop" type="button" :aria-label="'เอา ' + f.name + ' ออกจากรายการ'" :disabled="fileBusy || presenting?.id === f.id" @click="removeFile(f.id)">×</button>
            </li>
        </template>
    </ul>
    <button type="button" class="mt-act danger w-full mt-2" x-show="presenting" :disabled="fileBusy" @click="stopShare(); modal = ''">หยุดนำเสนอ</button>
</section>
