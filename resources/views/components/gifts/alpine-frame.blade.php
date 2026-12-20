{{--
    🏅 กรอบรูปเกียรติยศ — ฝั่ง Alpine (ห่อรูปใน x-for)

    ใช้: <x-gifts.alpine-frame cosmetics="r.cosmetics"><img :src="r.photo_url" class="h-11 w-11 rounded-full" alt=""></x-gifts.alpine-frame>
    ไม่มีกรอบ = วงแหวนไม่แสดง ระยะห่างเป็น 0 (รูปขนาดเดิม)
    ⚠️ ต้องมี <x-gifts.cosmetic-assets /> ในหน้า "นอก" <template> (ก่อนรายการ) — ข้างใน template สคริปต์ไม่ถูกรัน
--}}
@props(['cosmetics'])

<span {{ $attributes->merge(['class' => 'relative inline-flex flex-none rounded-full']) }}
      :class="tpCosmetic.frame({{ $cosmetics }}) ? 'tp-cos-frame' : ''"
      :title="tpCosmetic.frame({{ $cosmetics }}) ? tpCosmetic.frame({{ $cosmetics }}).name_th + ' · ได้รับจาก ' + tpCosmetic.frame({{ $cosmetics }}).given_by : null">
    <template x-if="tpCosmetic.frame({{ $cosmetics }})">
        <span :class="tpCosmetic.ringClass(tpCosmetic.frame({{ $cosmetics }}))" :style="tpCosmetic.ringStyle(tpCosmetic.frame({{ $cosmetics }}))" aria-hidden="true"></span>
    </template>
    <span class="tp-cos-frame-inner inline-flex rounded-full">{{ $slot }}</span>
</span>
