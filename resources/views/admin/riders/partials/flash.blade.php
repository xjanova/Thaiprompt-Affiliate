{{--
 | การ์ดแจ้งผลการทำรายการ (session success/error/warning) + ข้อผิดพลาดของฟอร์ม
 | layout admin-v4 แสดง toast อยู่แล้ว — การ์ดนี้ค้างไว้ให้อ่านได้นานกว่า (สำคัญกับข้อความยาวเรื่องเงิน/งาน)
--}}
@foreach (['success' => ['--w-ok', 'fa-circle-check'], 'error' => ['--w-bad', 'fa-circle-exclamation'], 'warning' => ['--w-warn', 'fa-triangle-exclamation']] as $flashKey => [$flashVar, $flashIcon])
    @if (session($flashKey))
        <div class="tr-card py-3.5 px-4" role="alert" style="border-left:4px solid var({{ $flashVar }})">
            <div class="flex items-start gap-2.5 text-sm text-tr-ink leading-relaxed">
                <i class="fas {{ $flashIcon }} mt-0.5" style="color:var({{ $flashVar }})"></i>
                <span>{{ session($flashKey) }}</span>
            </div>
        </div>
    @endif
@endforeach

@if ($errors->any())
    <div class="border-l-4 border-l-tr-danger tr-card py-3.5 px-4" role="alert">
        <div class="text-sm font-bold text-tr-ink mb-1.5">
            <i class="text-tr-danger fas fa-triangle-exclamation"></i> บันทึกไม่สำเร็จ กรุณาตรวจสอบข้อมูล
        </div>
        <ul class="m-0 pl-5 text-sm text-tr-muted leading-relaxed">
            @foreach ($errors->all() as $flashError)
                <li>{{ $flashError }}</li>
            @endforeach
        </ul>
    </div>
@endif
