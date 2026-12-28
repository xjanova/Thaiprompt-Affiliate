{{-- สรุปข้อผิดพลาดบนฟอร์ม — $bag (ไม่ส่ง = ถุงหลัก) --}}
@php $pvBag = $errors->getBag($bag ?? 'default'); @endphp
@if($pvBag->any())
    <section class="nvm-card nvm-alert nvm-alert--bad" role="alert">
        <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
        <div class="nvm-alert__txt"><b>กรุณาตรวจข้อมูลอีกครั้ง</b>@foreach(array_unique($pvBag->all()) as $message)<p>{{ $message }}</p>@endforeach</div>
    </section>
@endif
