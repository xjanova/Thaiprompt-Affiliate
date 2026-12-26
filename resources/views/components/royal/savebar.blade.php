{{-- แถบบันทึกติดล่างจอของหน้าตั้งค่า (วางท้ายฟอร์ม ในแท็ก form) · hint = ข้อความซ้าย · slot = ปุ่มเสริมก่อนปุ่มบันทึก --}}
@props(['label' => 'บันทึกการตั้งค่า', 'hint' => null, 'cancel' => null])
<div {{ $attributes->merge(['class' => 'tr-savebar']) }}>
    <span class="tr-hint flex-1 min-w-0">{{ $hint }}</span>
    {{ $slot }}
    @if($cancel)<a href="{{ $cancel }}" class="tr-btn">ยกเลิก</a>@endif
    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> {{ $label }}</button>
</div>
