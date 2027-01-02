{{-- แผงโพล: ทุกคนเห็น · ผลขึ้นเมื่อโหวตแล้วหรือปิดโหวต --}}
<div class="mt-scroll mt-poll" x-show="panel === 'poll'">
    <template x-if="state.poll">
        <div>
            <h3 x-text="state.poll?.question"></h3>
            <div class="mt-pollopts" role="group" :aria-label="state.poll?.question">
                <template x-for="(o, i) in state.poll?.options" :key="state.poll?.id + '-' + i">
                    <button type="button" :class="voted() === i && 'mine'" :disabled="!state.poll?.open || actBusy" :aria-pressed="voted() === i" @click="vote(i)">
                        <i :style="{ width: (showVotes() ? votePercent(i) : 0) + '%' }"></i>
                        <span x-text="o"></span>
                        <b x-show="showVotes()" x-text="state.poll?.votes[i] + ' คน · ' + votePercent(i) + '%'"></b>
                    </button>
                </template>
            </div>
            <p class="mt-sub" role="status" x-text="!state.poll?.open ? 'ปิดโหวตแล้ว โหวตทั้งหมด ' + voteTotal() + ' คน' : voted() !== null ? 'โหวตแล้ว ' + voteTotal() + ' คน เปลี่ยนคำตอบได้จนกว่าจะปิดโหวต' : moderator ? 'โหวตแล้ว ' + voteTotal() + ' คน' : 'แตะคำตอบที่เลือก คนในห้องเห็นเฉพาะจำนวน ไม่เห็นว่าใครเลือกอะไร'"></p>
            <div class="grid grid-cols-2 gap-2 mt-4" x-show="moderator">
                <button type="button" class="mt-act primary" x-show="state.poll?.open" :disabled="actBusy" @click="act('poll_close')">ปิดโหวต</button>
                <button type="button" class="mt-act primary" x-show="!state.poll?.open" @click="openActivities('poll')">เริ่มโพลใหม่</button>
                <button type="button" class="mt-act" :disabled="actBusy" @click="clearPoll()">เอาโพลออก</button>
            </div>
        </div>
    </template>
</div>
