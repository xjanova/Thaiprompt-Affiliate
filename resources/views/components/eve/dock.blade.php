{{--
  น้อง Eve — ไอคอนบนแถบเมนูด้านบน (โผล่เมื่อผู้ใช้ปิดปุ่มลอย กดแล้วเปิดแชททันที)

  วางในแถบบนได้ทุกตัว แล้วส่งคลาสปุ่มไอคอนของแถบนั้นมา เช่น <x-eve.dock class="nv-ibtn" />
  - ซ่อนไว้เสมอเป็นค่าเริ่มต้น วิดเจ็ต (x-eve.widget) เป็นคนเปิดให้เห็นและใส่รูปน้อง Eve ให้เอง
    หน้าที่ไม่มีวิดเจ็ตจึงไม่มีไอคอนที่กดแล้วไม่เกิดอะไร และไม่ต้องโหลดรูป
  - ใช้ onclick ธรรมดา ไม่ผูกกับ x-data ของแถบ เพราะแต่ละแถบใช้ Alpine คนละขอบเขต
--}}
@php $eveDockName = (string) \App\Services\Eve\EveConfig::get('assistant_name'); @endphp
<button type="button" data-eve-dock style="display:none" onclick="window.dispatchEvent(new CustomEvent('eve-open'))"
        {{ $attributes->class('eve-dock') }} title="{{ $eveDockName }} ถามวิธีใช้งาน" aria-label="เปิดแชต {{ $eveDockName }}"></button>
