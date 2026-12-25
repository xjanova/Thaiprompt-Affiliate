{{-- บอกว่าเขตนี้น้อง Eve เลือกให้ เพราะอะไร และขอเขตถัดไปได้ --}}
<template x-if="selectedHint && !selectedInfo.owner">
    <div class="flex items-center gap-2 rounded-xl bg-violet-500/20 px-3 py-2 text-sm ring-1 ring-violet-300/40">
        <div class="min-w-0 flex-1">
            <div class="font-semibold">น้อง Eve เลือกเขตนี้ให้</div>
            <div x-show="selectedHint.reason" class="text-xs text-indigo-100/80" x-text="selectedHint.reason"></div>
        </div>
        <button type="button" x-show="eveNext" @click="flyTo(eveNext.code)" class="min-h-[40px] shrink-0 rounded-lg bg-white/10 px-3 text-xs font-semibold ring-1 ring-white/20 transition hover:bg-white/15">เขตอื่น</button>
    </div>
</template>
