{{-- ผู้ดูแลระบบสูงสุดเลือกดูแผงของผู้จัดการเขตคนไหนก็ได้ (ดูอย่างเดียว) — $picker = null เมื่อเป็นผู้จัดการเขตทั่วไป --}}
@if($picker !== null)
    <section class="nvm-card ld-box">
        @if($picker)
            <form class="ld-filter" method="GET" action="{{ url()->current() }}">
                <label class="nvm-label" for="ld-manager">ดูแผงของ</label>
                <select class="nvm-input" id="ld-manager" name="manager" onchange="this.form.submit()">
                    @foreach($picker as $id => $label)<option value="{{ $id }}" @selected($id === $subjectId)>{{ $label }}</option>@endforeach
                </select>
                <noscript><button class="nvm-btn nvm-btn--line">เปิดดู</button></noscript>
            </form>
            @if($viewing)<p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>คุณกำลังดูในฐานะผู้ดูแลระบบสูงสุด ดูได้อย่างเดียว งานและประกาศของคนนี้ไม่ถูกเปลี่ยน</p>@endif
        @else
            <p class="ld-none">ยังไม่มีผู้จัดการเขตในระบบ เมื่อมีแล้วเลือกดูแผงของแต่ละคนได้ที่นี่</p>
        @endif
    </section>
@endif
