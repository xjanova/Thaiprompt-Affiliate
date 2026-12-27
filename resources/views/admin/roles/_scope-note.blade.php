{{-- บอกให้ชัดว่าสิทธิ์ของบทบาทนี้มีผลแค่ไหน ($role = null ตอนสร้าง) --}}
@if($role?->name === 'super_admin')
    <x-royal.alert tone="warning" icon="fa-crown">Super Admin ทำได้ทุกอย่างอยู่แล้ว การติ๊กสิทธิ์ที่นี่ไม่เปลี่ยนอะไร</x-royal.alert>
@elseif($role?->opensBackOffice())
    <x-royal.alert tone="info">มีผลกับผู้ดูแลระบบที่เปิด "ใช้สิทธิ์ของบทบาท" ไว้ ตรวจรายคนได้ที่ <a href="{{ route('admin.users.staff') }}" class="tr-link">ทีมงานหลังบ้าน</a></x-royal.alert>
@else
    <x-royal.alert tone="warning">บทบาทนี้เข้าหลังบ้านไม่ได้ สิทธิ์ที่ติ๊กจึงยังไม่มีผล ถ้าต้องการให้ช่วยงานหลังบ้าน ให้ใช้บทบาทผู้ดูแลระบบ แล้วกำหนดสิทธิ์รายคน</x-royal.alert>
@endif
