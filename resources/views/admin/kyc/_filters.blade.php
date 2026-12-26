{{-- ตัวกรองแถวเดียวเหนือตาราง KYC (สถานะ/ช่องทาง AI เลือกจากแท็บ) --}}
<x-royal.toolbar :action="route('admin.kyc.index')" search="search" placeholder="ชื่อ หรือ อีเมลสมาชิก" :keep="['status', 'ai']">
    <select name="method" class="tr-select" aria-label="วิธียืนยัน">
        <option value="">ทุกวิธียืนยัน</option>
        <option value="ekyc" @selected(request('method') === 'ekyc')>AI eKYC (บัตร + ใบหน้า)</option>
        <option value="manual" @selected(request('method') === 'manual')>แบบเดิม (อัปโหลดรูป)</option>
    </select>
    <select name="per_page" class="tr-select" aria-label="ต่อหน้า">
        @foreach([15, 25, 50, 100] as $pp)
            <option value="{{ $pp }}" @selected(request('per_page') == $pp)>{{ $pp }} ต่อหน้า</option>
        @endforeach
    </select>
</x-royal.toolbar>
