{{--
 | 📊 กราฟอัตรานำส่งสำเร็จของไรเดอร์ (2026-12-27) — ร้านและลูกค้าเห็น · ข้อมูลจาก App\Services\Rider\RiderDeliveryStats
 |
 | expr = นิพจน์ Alpine ที่ชี้ไปยัง delivery_stats (เช่น "r.delivery_stats") ต้องอยู่ใน x-data แล้ว
 | full = true → แสดงชื่อเดือน + จำนวนงาน + คำอธิบายการนับ
 | ใช้ <span> ทั้งหมด (บางจุดอยู่ใน <button>) และไม่อิงสีของธีมใดธีมหนึ่ง (ใช้ร่วมกัน 4 หน้าต่างธีม)
 --}}
@props(['expr', 'full' => false])
<template x-if="{{ $expr }}">
    <span style="display:block; margin-top:6px;" data-rider-delivery-stats>
        <span style="display:flex; align-items:flex-end; gap:10px; flex-wrap:wrap;">
            <span style="display:block; font-size:{{ $full ? '13px' : '11.5px' }};">
                <b x-show="{{ $expr }}.rate !== null" x-text="'ส่งสำเร็จ ' + {{ $expr }}.rate + '%'"></b>
                <span x-show="{{ $expr }}.rate === null"
                      x-text="({{ $expr }}.success + {{ $expr }}.failed) > 0 ? ('ส่งสำเร็จ ' + {{ $expr }}.success + ' จาก ' + ({{ $expr }}.success + {{ $expr }}.failed) + ' งาน') : 'ยังไม่มีประวัติส่งใน 6 เดือนนี้'"></span>
            </span>
            <span style="display:flex; align-items:flex-end; gap:4px;" role="img"
                  x-show="({{ $expr }}.success + {{ $expr }}.failed) > 0"
                  :aria-label="'อัตราส่งสำเร็จรายเดือน: ' + {{ $expr }}.months.map(m => m.label + ' ' + (m.rate === null ? 'ไม่มีงาน' : m.rate + '%')).join(', ')">
                <template x-for="m in {{ $expr }}.months" :key="m.label">
                    <span style="display:flex; flex-direction:column; align-items:center; gap:2px;"
                          :title="m.label + ': ' + (m.rate === null ? 'ไม่มีงาน' : ('สำเร็จ ' + m.success + ' จาก ' + (m.success + m.failed) + ' งาน (' + m.rate + '%)'))">
                        <span style="display:flex; align-items:flex-end; width:{{ $full ? '22px' : '9px' }}; height:{{ $full ? '56px' : '20px' }}; border-radius:3px; overflow:hidden; background:rgba(128,128,128,.22);">
                            <span style="display:block; width:100%; background:#059669;" :style="{ height: (m.rate ?? 0) + '%' }"></span>
                        </span>
                        @if ($full)
                            <span style="font-size:10.5px; opacity:.75;" x-text="m.label"></span>
                        @endif
                    </span>
                </template>
            </span>
        </span>
        @if ($full)
            <span style="display:block; margin-top:6px; font-size:11.5px; opacity:.8;">
                <span x-text="'6 เดือนล่าสุด: สำเร็จ ' + {{ $expr }}.success + ' งาน · ไม่สำเร็จ ' + {{ $expr }}.failed + ' งาน'"></span><span
                      x-show="{{ $expr }}.pending > 0" x-text="' · รอตรวจ ' + {{ $expr }}.pending + ' งาน'"></span>
                <span style="display:block;">ไม่นับงานที่ทีมงานตรวจแล้วว่าไม่ใช่ความผิดของไรเดอร์</span>
            </span>
        @endif
    </span>
</template>
