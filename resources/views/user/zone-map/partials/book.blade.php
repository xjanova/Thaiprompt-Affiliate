{{--
  ปุ่มจองเขตที่เลือกอยู่ (ใช้ทั้งแผงขวาและการ์ดลอยบนแผนที่จอเล็ก) — เฉพาะคนที่จองได้
  คนที่ยังไม่เคยลงชื่อ: มีช่องชื่อให้ตรวจก่อน แล้วกดจองครั้งเดียว (บันทึกชื่อให้ก่อนจอง)
--}}
<template x-if="!selectedInfo.owner">
    <div class="space-y-2">
        <label x-show="!me.profile" class="block">
            <span class="text-xs font-semibold text-indigo-100/85">ชื่อที่จะแสดงบนแผนที่</span>
            <input type="text" maxlength="80" x-model="profileForm.display_name" @keydown.enter.prevent="claimSelected()" class="mt-1 {{ $input }} min-h-[44px] px-3 !text-base sm:!text-sm">
        </label>
        <button type="button" @click="claimSelected()" :disabled="busy" class="min-h-[50px] w-full rounded-xl {{ $goldBtn }} disabled:opacity-60"><span x-text="busy ? 'กำลังจอง…' : '📅 จองพื้นที่นี้'">📅 จองพื้นที่นี้</span></button>
    </div>
</template>
