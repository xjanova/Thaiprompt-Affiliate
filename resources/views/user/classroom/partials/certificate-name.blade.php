{{--
    ตั้งชื่อบนใบประกาศเอง — อยู่ในการ์ดแรกของหน้าห้องเรียน (พื้นเข้ม)
    ตัวแปร: summary (ClassroomRewardService::summary — certificate_name, certificates, certificates_other_name)
    บันทึกที่ User\ClassroomController@certificateName · สไตล์ .nvm-cr-name ใน theme-nova/member/classroom-home.css
--}}
@php
    $cnCount = (int) $summary['certificates'];
    $cnOther = (int) $summary['certificates_other_name'];
@endphp
<div class="nvm-cr-name" id="certificate-name" data-tour="learn.classroom.name" x-data="{ open: @js($errors->has('certificate_name')), busy: false }" x-on:pageshow.window="busy = false">
    <div class="nvm-cr-name__row" x-show="! open">
        <svg class="nvm-ico" aria-hidden="true"><use href="#nvm-i-id"/></svg>
        <p><small>ชื่อบนใบประกาศ</small><b>{{ $summary['certificate_name'] }}</b></p>
        <button type="button" class="nvm-btn nvm-btn--sm nvm-cr-ghost" aria-controls="certificate-name-form" :aria-expanded="open.toString()"
                x-on:click="open = true; $nextTick(() => $refs.name.focus())">แก้ไขชื่อ</button>
    </div>
    @if($cnOther > 0)
        <p class="nvm-cr-name__note" x-show="! open">ใบเดิม {{ $cnOther }} ใบยังเป็นชื่ออื่น กดแก้ไขชื่อแล้วบันทึก จะได้ชื่อเดียวกันทุกใบ</p>
    @endif
    <form method="POST" action="{{ route('user.classroom.certificate-name') }}" id="certificate-name-form" x-ref="form" x-show="open" @unless($errors->has('certificate_name')) x-cloak @endunless
          x-on:submit="if (busy) { $event.preventDefault(); } else { busy = true; }">
        @csrf
        <label for="cr-certificate-name">ชื่อที่จะพิมพ์บนใบประกาศ</label>
        <input id="cr-certificate-name" x-ref="name" type="text" name="certificate_name" required maxlength="{{ \App\Services\Classroom\CertificateName::MAX_LENGTH }}" autocomplete="name"
               class="nvm-input @error('certificate_name') is-bad @enderror" value="{{ is_string(old('certificate_name')) ? old('certificate_name') : $summary['certificate_name'] }}"
               aria-describedby="cr-certificate-name-help" @error('certificate_name') aria-invalid="true" @enderror>
        @error('certificate_name')<p class="nvm-cr-name__err" role="alert">{{ $message }}</p>@enderror
        <p class="nvm-cr-name__note" id="cr-certificate-name-help">
            ใส่ชื่อจริงและนามสกุล ตรวจตัวสะกดก่อนบันทึก
            @if($cnCount > 0)<br>ใบเดิม {{ $cnCount }} ใบจะเปลี่ยนเป็นชื่อนี้ด้วย ใบที่พิมพ์ไว้แล้วให้พิมพ์ใหม่@endif
        </p>
        <div class="nvm-cr-name__act">
            <button type="submit" class="nvm-btn nvm-btn--gold nvm-btn--sm" :disabled="busy"><span x-text="busy ? 'กำลังบันทึก' : 'บันทึกชื่อ'">บันทึกชื่อ</span></button>
            <button type="button" class="nvm-btn nvm-btn--sm nvm-cr-ghost" :disabled="busy" x-on:click="$refs.form.reset(); open = false">ยกเลิก</button>
        </div>
    </form>
</div>
