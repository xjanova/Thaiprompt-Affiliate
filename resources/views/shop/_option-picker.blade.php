{{--
 | ปุ่มเลือกตัวเลือกสินค้า (สี/ขนาด) — ใช้ใน shop._product-detail เท่านั้น
 | อยู่ใน x-data เดียวกับปุ่มซื้อ: vg (กลุ่ม), vv (แบบทั้งหมด), pick, choose(), can(), thumb(), variant, vWarn
 --}}
<div class="sf-stack" style="gap:12px;" data-tour="order.product.options">
    <template x-for="(group, gi) in vg" :key="gi">
        <div>
            <div style="font-weight:700; color:var(--ink); margin-bottom:8px;">
                <span x-text="group.name"></span>
                <span class="tp-muted" style="font-weight:600; font-size:12.5px;" x-show="pick[gi]" x-text="': ' + (pick[gi] || '')"></span>
            </div>
            <div style="display:flex; flex-wrap:wrap; gap:8px;" role="group" :aria-label="group.name">
                <template x-for="value in group.values" :key="value">
                    <button type="button" class="tp-pill" @click="choose(gi, value)"
                            :aria-pressed="pick[gi] === value ? 'true' : 'false'"
                            :style="(pick[gi] === value
                                ? 'color:var(--on-accent, #fff); background:linear-gradient(135deg, var(--accent1), var(--accent2));'
                                : 'color:var(--ink); background:var(--surf); box-shadow:var(--raise);')
                                + 'padding:9px 14px; border:0; cursor:pointer; font-weight:700;'
                                + (can(gi, value) ? '' : 'opacity:.45; text-decoration:line-through;')">
                        <template x-if="thumb(gi, value)"><img :src="thumb(gi, value)" alt="" loading="lazy" style="width:36px; height:36px; object-fit:cover; border-radius:9px; margin-right:6px;"></template>
                        <span x-text="value"></span>
                    </button>
                </template>
            </div>
        </div>
    </template>
    <div class="sf-note" x-show="vWarn" x-cloak style="font-weight:700;"><i class="fas fa-hand-pointer"></i> กรุณาเลือก <span x-text="vg.filter((g, i) => !pick[i]).map((g) => g.name).join(' และ ')"></span> ก่อน</div>
    <div class="tp-muted" style="font-size:12.5px;" x-show="variant && !variant.buyable" x-cloak x-text="variant ? (variant.reason || 'ตัวเลือกนี้สั่งซื้อไม่ได้ในขณะนี้') : ''"></div>
</div>
