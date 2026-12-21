{{--
    🏅 ชื่อพร้อมของแต่งเกียรติยศ — ฝั่ง Alpine (ใช้ใน x-for ของรายการที่โหลดด้วย JSON เช่น คอมเมนต์ไลฟ์ / ไรเดอร์)

    ใช้ (ส่งเป็น "นิพจน์ JS" ไม่ใช่ค่า):
      <x-gifts.alpine-name name="c.name" cosmetics="c.cosmetics" class="font-bold text-rose-600" />

    ชื่อแสดงด้วย x-text เสมอ (ไม่มี HTML) · ไม่มีของแต่ง = ชื่อธรรมดาตาม class ที่ส่งมา
    ⚠️ ต้องมี <x-gifts.cosmetic-assets /> ในหน้า "นอก" <template> (ก่อนรายการ) — ข้างใน template สคริปต์ไม่ถูกรัน
--}}
@props([
    'name',
    'cosmetics',
])

<span class="inline-flex min-w-0 max-w-full items-center gap-1 align-middle">
    <span {{ $attributes->merge(['class' => 'truncate']) }}
          :class="tpCosmetic.nameClass({{ $cosmetics }})"
          :style="tpCosmetic.nameStyle({{ $cosmetics }})"
          :title="({{ $cosmetics }}) && ({{ $cosmetics }}).name_color ? ({{ $cosmetics }}).name_color.name_th + ' · ได้รับจาก ' + ({{ $cosmetics }}).name_color.given_by : null"
          x-text="{{ $name }}"></span>
    <template x-for="b in tpCosmetic.badges({{ $cosmetics }})" :key="b.id">
        <span :class="tpCosmetic.badgeClass(b)" :style="tpCosmetic.badgeStyle(b)" :title="tpCosmetic.badgeTitle(b)"
              role="img" :aria-label="tpCosmetic.badgeTitle(b)" x-text="b.emoji"></span>
    </template>
</span>
