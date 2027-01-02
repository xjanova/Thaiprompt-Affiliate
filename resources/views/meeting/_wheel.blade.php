{{-- วงล้อสุ่มชื่อ: ทุกคนเห็นพร้อมกัน ปิดดูเฉพาะจอตัวเองได้ --}}
<div class="mt-wheelveil" x-show="wheelOn && phase === 'room'" x-cloak x-transition.opacity role="dialog" aria-label="วงล้อสุ่มชื่อ" @keydown.escape.window="wheelOn = false">
    <div class="mt-wheelbox">
        <h2 class="mt-title !whitespace-normal" x-text="state.draw?.topic || 'วงล้อสุ่มชื่อ'"></h2>
        <div class="mt-wheel"><canvas data-part="wheel" width="720" height="720"></canvas><i aria-hidden="true"></i></div>
        <p class="mt-winner" role="status"><span x-show="!wheelDone" x-text="'สุ่มจาก ' + (state.draw?.total || 0) + ' คน' + ((state.draw?.total || 0) > (state.draw?.names.length || 0) ? ' บนวงแสดงบางชื่อ' : '')"></span><b x-show="wheelDone" x-text="state.draw?.name"></b></p>
        <p class="mt-sub" x-show="wheelDone && state.won?.length > 1" x-text="'ได้ไปแล้ว: ' + (state.won || []).join(', ')"></p>
        <div class="flex flex-wrap justify-center gap-2" x-show="wheelDone">
            <template x-if="moderator">
                <div class="flex flex-wrap justify-center gap-2">
                    <button type="button" class="mt-act primary" :disabled="actBusy" @click="act('draw', { topic: state.draw?.topic })">สุ่มคนต่อไป</button>
                    <button type="button" class="mt-act" :disabled="actBusy" @click="act('draw_clear')">ปิดวงล้อทุกจอ</button>
                </div>
            </template>
            <button type="button" class="mt-act" x-show="!moderator" @click="wheelOn = false">ปิด</button>
        </div>
    </div>
</div>
