{{--
 | ป้ายสถานะ V4 (โทนสีจากตัวแปรธีม — ใช้ได้ทั้งโหมดสว่าง/มืด)
 | ตัวแปร (ตั้งชื่อขึ้นต้น pill กันชนกับตัวแปรของหน้าแม่ที่ @include ส่งต่อมา):
 |   $pillTone ok|warn|bad|info|violet|gold|mute, $pillText, $pillIcon (ไม่บังคับ เช่น fa-check), $pillTitle (ไม่บังคับ)
--}}
@php
    $pillClass = ['ok' => 'is-success', 'warn' => 'is-warning', 'bad' => 'is-danger', 'info' => 'is-info', 'violet' => 'is-info'][$pillTone ?? 'mute'] ?? '';
@endphp
<span class="tr-pill {{ $pillClass }} whitespace-nowrap" @if(! empty($pillTitle)) title="{{ $pillTitle }}" @endif>@if(! empty($pillIcon))<i class="fas {{ $pillIcon }}" aria-hidden="true"></i>@endif{{ $pillText ?? '' }}</span>
