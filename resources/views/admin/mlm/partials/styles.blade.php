{{--
    สไตล์กลางของหน้าระบบสายงาน (MLM) ฝั่งแอดมิน — คลาส mld-* ใน public/theme-v4/admin-mlm.css
    ใส่ใน @push('styles') ของหน้าที่ใช้ · @once กันโหลดซ้ำเมื่อ partial อื่น include ซ้อน
--}}
@once
    <link rel="stylesheet" href="{{ asset('theme-v4/admin-mlm.css') }}?v={{ @filemtime(public_path('theme-v4/admin-mlm.css')) ?: '1' }}">
@endonce
