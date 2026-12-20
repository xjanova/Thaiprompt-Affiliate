{{--
    กล่องแจ้งผลหลังจบบท (XP / ตรา / จบหลักสูตร / ใบประกาศ) — ใช้ภายใน x-data ที่มี reward {xp, badges[], courseCompleted, certificateUrl}
    XP ใช้จัดอันดับ/เลเวลเท่านั้น ไม่ใช่เงิน
--}}
<div x-show="reward.xp > 0 || reward.badges.length || reward.courseCompleted" x-cloak class="nvm-stack">
    <div class="nvm-cv-reward">
        <span x-show="reward.xp > 0" class="nvm-chip nvm-chip--gold"><svg class="nvm-ico"><use href="#nvm-i-award"/></svg><span>+<span class="nvm-num" x-text="reward.xp"></span> XP</span></span>
        <template x-for="b in reward.badges" :key="b.key">
            <span class="nvm-chip nvm-chip--ok"><span x-text="b.icon"></span><span x-text="'ได้ตรา ' + b.name"></span></span>
        </template>
    </div>
    <div x-show="reward.courseCompleted" class="nvm-status">
        <svg class="nvm-ico"><use href="#nvm-i-check"/></svg>
        <span>ยินดีด้วย! คุณเรียนจบหลักสูตรนี้แล้ว<small x-show="reward.certificateUrl">ใบประกาศพร้อมแล้ว เปิดดูและพิมพ์ได้เลย</small></span>
    </div>
    <div x-show="reward.certificateUrl"><a :href="reward.certificateUrl" class="nvm-btn nvm-btn--gold"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>เปิดใบประกาศ</a></div>
</div>
