{{-- เลือกคนในทีมเพื่อส่งลิงก์ ($room) เปิดจากปุ่ม "เชิญทีม" ใน x-data="mtgRoom" --}}
<template x-if="team">
    <form method="POST" action="{{ route('meeting.invite', $room) }}" class="mtg-team" x-data="mtgTeam({{ Js::from(route('meeting.team', $room, false)) }})">
        @csrf
        <input type="search" class="nvm-input" maxlength="60" x-model="q" @input.debounce.350ms="load(1)" @keydown.enter.prevent="load(1)" placeholder="ค้นหาชื่อหรือรหัสในทีมของฉัน" aria-label="ค้นหาสมาชิกในทีม">
        <p role="status" class="mtg-sub" x-show="busy || problem || !rows.length" x-text="busy ? 'กำลังค้นหา…' : (problem || 'ไม่พบสมาชิกในทีม')"></p>
        <div class="mtg-people" x-show="!problem && rows.length">
            <template x-for="m in rows" :key="m.id">
                <label>
                    <input type="checkbox" :checked="!!selected[m.id]" :disabled="!selected[m.id] && count >= 100" @change="if ($event.target.checked) selected[m.id] = m; else delete selected[m.id]">
                    <i aria-hidden="true" x-text="[...m.name.replace(/^[เแโใไ]/, '')][0]"></i><span x-text="m.name"></span><small x-text="m.code"></small>
                </label>
            </template>
        </div>
        <div class="mtg-row" x-show="page > 1 || more">
            <button type="button" class="mtg-act" :disabled="busy || page <= 1" @click="load(page - 1)">ก่อนหน้า</button>
            <span class="mtg-sub" x-text="'หน้า ' + page"></span>
            <button type="button" class="mtg-act" :disabled="busy || !more" @click="load(page + 1)">ถัดไป</button>
        </div>
        <div class="mtg-picked" x-show="count">
            <template x-for="person in Object.values(selected)" :key="person.id">
                <span><input type="hidden" name="members[]" :value="person.id"><button type="button" @click="delete selected[person.id]" :aria-label="'เอา ' + person.name + ' ออก'" x-text="person.name + ' ×'"></button></span>
            </template>
        </div>
        <button type="submit" class="nvm-btn nvm-btn--gold" :disabled="!count" x-text="count ? 'ส่งลิงก์ให้ ' + count + ' คน' : 'เลือกคนที่จะเชิญ'"></button>
        <p class="nvm-help">ลิงก์จะเข้ากล่องแจ้งเตือนของคนที่เลือก ครั้งละไม่เกิน 100 คน</p>
    </form>
</template>
