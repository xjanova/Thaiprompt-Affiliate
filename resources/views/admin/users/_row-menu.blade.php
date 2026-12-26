{{--
    เมนู ⋯ รวมปุ่มรองของแถว/หัวหน้า (แถวเหลือปุ่มหลักกับเมนูนี้ ไม่เกิน 2)
    ใช้: @component('admin.users._row-menu') ลิงก์/ฟอร์ม (คลาส tr-btn tr-btn-sm tr-btn-ghost) @endcomponent
    เปิดแบบ position:fixed เพราะกล่องตาราง (overflow-x) จะตัดเมนูที่วางแบบ absolute
--}}
<div class="inline-block text-left" x-data="{ rowMenu: false, rowMenuPos: '' }" @keydown.escape="rowMenu = false" @click.outside="rowMenu = false" @scroll.window.capture="rowMenu = false" @resize.window="rowMenu = false">
    <button type="button" class="tr-btn {{ ($small ?? true) ? 'tr-btn-sm' : '' }}" aria-label="เมนูเพิ่มเติม" title="เมนูเพิ่มเติม" :aria-expanded="rowMenu.toString()"
            @click="const r = $el.getBoundingClientRect(); rowMenuPos = 'right:' + Math.max(8, window.innerWidth - r.right) + 'px;' + (window.innerHeight - r.bottom < 260 ? 'bottom:' + (window.innerHeight - r.top + 4) + 'px' : 'top:' + (r.bottom + 4) + 'px'); rowMenu = !rowMenu">
        <i class="fas fa-ellipsis" aria-hidden="true"></i>
    </button>
    {{-- ย้ายไปต่อท้าย body: เซลล์จัดการแบบ sticky ของแถวถัดไปจะทับเมนูถ้าวางไว้ในแถว (ตัวแปรของ Alpine ยังใช้ได้) --}}
    <template x-teleport="body">
        <div x-show="rowMenu" x-cloak :style="rowMenuPos" @click="if ($event.target.closest('a, button')) rowMenu = false" class="tr-card !fixed z-50 flex flex-col gap-1 p-2 min-w-[190px] shadow-lg [&_form]:contents [&_.tr-btn]:!justify-start [&_.tr-btn]:w-full">
            {{ $slot }}
        </div>
    </template>
</div>
