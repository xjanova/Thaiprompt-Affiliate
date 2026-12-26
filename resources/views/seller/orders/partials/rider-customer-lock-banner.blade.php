{{--
 | 💛 ป้าย "ลูกค้าเลือกไรเดอร์ไว้แล้ว" ฝั่งร้าน (2026-12-20) — ร้านค้า + ตลาดไทยพร้อม
 |   $lock = CustomerRiderLockService::presentFor($order, 'store') (null = ลูกค้าไม่ได้ล็อก → ไม่แสดง)
 |
 | pick_disabled = true  → ไรเดอร์ที่ลูกค้าล็อกว่างอยู่ ร้านเปลี่ยนเองไม่ได้ (เซิร์ฟเวอร์ปฏิเสธด้วย)
 | pending แต่ไม่ว่าง     → แจ้งว่ากดเรียกแล้วระบบจะหาไรเดอร์คนอื่น + แจ้งลูกค้าเอง
 | อื่นๆ                  → แสดงสถานะล็อก (ส่งงานให้แล้ว / รับงานแล้ว / เปลี่ยนเป็นคนอื่นเพราะ…)
 --}}
@if(! empty($lock))
    <div class="rounded-xl border p-3 text-sm {{ $lock['pick_disabled'] ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-100' : 'border-gray-200 bg-gray-50 text-gray-700 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-200' }}"
         style="margin-bottom:8px;">
        <div class="flex items-center gap-3">
            @if(! empty($lock['rider']['photo_url']))
                <img src="{{ $lock['rider']['photo_url'] }}" alt="" class="h-10 w-10 flex-none rounded-full object-cover" loading="lazy">
            @else
                <span class="grid h-10 w-10 flex-none place-items-center rounded-full bg-white text-lg dark:bg-gray-700">🛵</span>
            @endif
            <div class="min-w-0 flex-1">
                <div class="font-bold">💛 ลูกค้าเลือกไรเดอร์ไว้แล้ว: {{ $lock['rider']['display_name'] }}</div>
                <div class="text-xs opacity-80">{{ $lock['status_label'] }}</div>
            </div>
        </div>
        @if($lock['pick_disabled'])
            <div class="mt-2 text-xs leading-relaxed">
                กดเรียกไรเดอร์แล้วระบบจะส่งงานให้ไรเดอร์คนนี้รับก่อน {{ $lock['lock_seconds'] }} วินาที — ร้านเปลี่ยนไรเดอร์เองไม่ได้
                ถ้าไม่รับ/ไม่ว่าง ระบบจะหาไรเดอร์ว่างใกล้ร้านต่อให้อัตโนมัติ
            </div>
        @elseif($lock['pending'])
            <div class="mt-2 text-xs leading-relaxed">
                ไรเดอร์คนนี้ตอนนี้: {{ $lock['availability']['status_label'] ?? 'รับงานไม่ได้ในขณะนี้' }} —ร้านเลือกวิธีเรียกไรเดอร์ได้ตามปกติ ระบบจะแจ้งลูกค้าให้เอง
            </div>
        @endif
    </div>
@endif
