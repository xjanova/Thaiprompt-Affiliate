{{-- ข้อความแจ้งผล (สำเร็จ / ผิดพลาด / ตรวจข้อมูลไม่ผ่าน) ของหน้าเสียงพากย์ตัวละคร --}}
@if(session('success'))
    <div class="mb-4 p-4 rounded-lg border border-tr-success text-tr-success text-sm bg-tr-success-soft">
        {{ session('success') }}
    </div>
@endif
@if(session('error'))
    <div class="mb-4 p-4 rounded-lg border border-tr-danger text-tr-danger text-sm bg-tr-danger-soft">
        {{ session('error') }}
    </div>
@endif
@if($errors->any())
    <div class="mb-4 p-4 rounded-lg border border-tr-danger text-tr-danger text-sm bg-tr-danger-soft">
        <ul class="list-disc list-inside">
            @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
        </ul>
    </div>
@endif
