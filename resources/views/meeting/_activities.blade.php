{{-- กิจกรรมในห้อง (หัวห้องและผู้ช่วย): โพล วงล้อสุ่มชื่อ จับเวลาพูด · ตัวทำงาน: resources/js/meeting/activities.js --}}
<div x-show="modal === 'activities'" class="space-y-3">
    <h2 class="mt-title">กิจกรรมในห้อง</h2>
    <div class="mt-clip-tabs">
        @foreach (['poll' => 'โพล', 'draw' => 'วงล้อสุ่มชื่อ', 'timer' => 'จับเวลาพูด'] as $key => $label)
            <button type="button" class="mt-act small" :class="actTab === '{{ $key }}' && 'primary'" :aria-pressed="actTab === '{{ $key }}'" @click="actTab = '{{ $key }}'; actError = ''">{{ $label }}</button>
        @endforeach
    </div>
    <p class="mt-acterr" role="alert" x-show="actError" x-text="actError"></p>

    <div x-show="actTab === 'poll'">
        <template x-if="state.poll?.open">
            <div class="space-y-3">
                <p>มีโพลเปิดอยู่ ปิดโหวตก่อนค่อยเริ่มโพลใหม่</p>
                <button type="button" class="mt-act primary w-full" @click="modal = ''; panel !== 'poll' && openPanel('poll')">ไปที่โพล</button>
            </div>
        </template>
        <template x-if="!state.poll?.open">
            <form class="space-y-3" @submit.prevent="startPoll()">
                <textarea class="mt-input" rows="2" maxlength="200" x-model="pollQuestion" placeholder="คำถาม เช่น ประชุมครั้งหน้าวันไหนดี" aria-label="คำถามของโพล"></textarea>
                <template x-for="(o, i) in pollOptions" :key="i">
                    <div class="flex gap-2">
                        <input type="text" class="mt-input" maxlength="80" x-model="pollOptions[i]" :placeholder="'คำตอบที่ ' + (i + 1)" :aria-label="'คำตอบที่ ' + (i + 1)">
                        <button type="button" class="mt-act px-3" x-show="pollOptions.length > 2" @click="pollOptions.splice(i, 1)" :aria-label="'ลบคำตอบที่ ' + (i + 1)"><span class="w-5 h-5">@include('meeting._icon', ['name' => 'close'])</span></button>
                    </div>
                </template>
                <button type="button" class="mt-act w-full" x-show="pollOptions.length < 6" @click="pollOptions.push('')">เพิ่มคำตอบ</button>
                <p class="mt-sub" x-show="state.poll">เริ่มโพลใหม่แล้ว ผลของโพลก่อนหน้าจะหายไป</p>
                <button type="submit" class="mt-act primary w-full min-h-[48px]" :disabled="actBusy">เริ่มโพล</button>
            </form>
        </template>
    </div>

    <form x-show="actTab === 'draw'" class="space-y-3" @submit.prevent="spin()">
        <p>สุ่มหนึ่งชื่อจากสมาชิกที่อยู่ในห้องตอนนี้ ไม่รวมหัวห้อง ผู้ช่วย และคนที่ได้ไปแล้ว</p>
        <input type="text" class="mt-input" maxlength="80" x-model="drawTopic" placeholder="รางวัลหรือหัวข้อ (ไม่ใส่ก็ได้)" aria-label="รางวัลหรือหัวข้อ">
        <label class="mt-switch"><span>ให้คนที่ได้ไปแล้วลุ้นใหม่</span><input type="checkbox" x-model="drawAgain"></label>
        <button type="submit" class="mt-act primary w-full min-h-[48px]" :disabled="actBusy">หมุนวงล้อ</button>
    </form>

    <div x-show="actTab === 'timer'" class="space-y-3">
        <template x-if="state.timer">
            <div class="space-y-3">
                <p class="mt-timebig" :class="timerLevel" x-text="timerText"></p>
                <p class="text-center" x-show="state.timer?.who" x-text="state.timer?.who"></p>
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" class="mt-act" :disabled="actBusy" @click="act(state.timer?.left === null ? 'timer_pause' : 'timer_resume')" x-text="state.timer?.left === null ? 'พัก' : 'เดินต่อ'"></button>
                    <button type="button" class="mt-act" :disabled="actBusy" @click="act('timer_add')">เพิ่ม 1 นาที</button>
                    <button type="button" class="mt-act danger" :disabled="actBusy" @click="act('timer_stop')">เลิกจับเวลา</button>
                </div>
            </div>
        </template>
        <label class="block"><span class="mt-sub">จับเวลาของใคร</span>
            <select class="mt-input" x-model="timerWho">
                <option value="">ทั้งห้อง</option>
                <template x-for="p in people" :key="p.pid"><option :value="p.pid" x-text="p.name" :selected="String(p.pid) === timerWho"></option></template>
            </select>
        </label>
        <div class="grid grid-cols-5 gap-2">
            @foreach ([1, 3, 5, 10, 15] as $minutes)
                <button type="button" class="mt-act primary !px-1 min-h-[48px]" :disabled="actBusy" @click="startTimer({{ $minutes }})">{{ $minutes }} นาที</button>
            @endforeach
        </div>
        <form class="flex items-center gap-2" @submit.prevent="startTimer(timerMinutes)">
            <span class="whitespace-nowrap">กำหนดเอง</span>
            <input type="number" class="mt-input" min="1" max="180" step="1" x-model="timerMinutes" aria-label="กำหนดเอง กี่นาที">
            <span>นาที</span>
            <button type="submit" class="mt-act" :disabled="actBusy">เริ่ม</button>
        </form>
    </div>
    <p class="mt-sub" x-show="rec">ไฟล์บันทึกการประชุมจะไม่มีภาพของโพล วงล้อ และนาฬิกา</p>
</div>
