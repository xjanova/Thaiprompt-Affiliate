{{-- แถวค้นหา/กรองผู้ให้บริการ --}}
<x-royal.toolbar :action="route('admin.service-providers.index')" search="search" placeholder="ชื่อ เบอร์โทร อีเมล" :keep="['status']">
    <select name="is_active" class="tr-select" aria-label="สถานะใช้งาน">
        <option value="">ทุกสถานะใช้งาน</option>
        <option value="1" @selected(request('is_active') === '1')>เปิดใช้งาน</option>
        <option value="0" @selected(request('is_active') === '0')>ปิดใช้งาน</option>
    </select>
</x-royal.toolbar>
