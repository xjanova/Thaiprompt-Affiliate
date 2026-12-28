{{--
    คำขอเปลี่ยนรถที่รอแอดมินอนุมัติ / เพิ่งไม่ผ่าน (ตัวแปร: $vehicleRequest จาก VehicleRequestService::payload — null = ไม่แสดง)
--}}
@if($vehicleRequest)
    @php $vrPending = $vehicleRequest['status'] === 'pending'; @endphp
    <section class="nvm-card nvm-box" aria-labelledby="nvm-rd-vr-h" data-tour="rider.vehicle-request" x-data="{ ask: false }" @keydown.escape.window="ask = false">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Vehicle change</small><h2 id="nvm-rd-vr-h">{{ $vrPending ? 'คำขอเปลี่ยนรถ' : 'คำขอเปลี่ยนรถไม่ผ่าน' }}</h2></div>
            <span class="nvm-chip {{ $vrPending ? 'nvm-chip--warn' : 'nvm-chip--bad' }}">{{ $vehicleRequest['status_text'] }}</span>
        </div>
        @if($vrPending)
            <p class="nvm-desc">ระหว่างรออนุมัติ ใช้รถคันเดิมรับงานต่อได้ตามปกติ</p>
        @else
            <p class="nvm-desc">เหตุผล: {{ $vehicleRequest['reject_reason'] }} — ใช้รถคันเดิมรับงานต่อได้ และแก้ข้อมูลส่งคำขอใหม่ได้</p>
        @endif
        <dl class="nvm-kv">
            @foreach($vehicleRequest['comparison'] as $row)
                <dt>{{ $row['label'] }}</dt>
                <dd>@if($row['changed']){{ $row['from'] ?? 'ไม่มี' }} → <b>{{ $row['to'] ?? 'ไม่มี' }}</b>@else{{ $row['to'] }}@endif</dd>
            @endforeach
        </dl>
        @if($vrPending)
            @if($vehicleRequest['documents_missing'] !== [])
                <p class="nvm-note is-bad"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ต้องแนบ{{ $vehicleRequest['documents_missing_text'] }}ของรถคันใหม่ แอดมินจึงอนุมัติได้</p>
            @endif
            <div class="nvm-filter__btns nvm-gap-t">
                @if($vehicleRequest['documents_missing'] !== [] && ! request()->routeIs('user.rider.documents'))
                    <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ route('user.rider.documents') }}"><svg class="nvm-ico"><use href="#nvm-i-id"/></svg>แนบเอกสาร</a>
                @endif
                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="ask = true"><svg class="nvm-ico"><use href="#nvm-i-x"/></svg>ยกเลิกคำขอ</button>
            </div>
            <form method="POST" action="{{ route('user.rider.vehicle-request.cancel') }}" x-ref="cancelForm">@csrf</form>
            <div class="nvm-modal" x-show="ask" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-labelledby="nvm-rd-vrc-h" @click.self="ask = false">
                <div class="nvm-card nvm-modal__box">
                    <h2 id="nvm-rd-vrc-h">ยกเลิกคำขอเปลี่ยนรถ?</h2>
                    <p>รูปเอกสารของรถคันใหม่ที่แนบไว้จะถูกลบ และใช้รถคันเดิมต่อ</p>
                    <div class="nvm-filter__btns">
                        <button type="button" class="nvm-btn nvm-btn--line" @click="ask = false">ไม่ยกเลิก</button>
                        <button type="button" class="nvm-btn nvm-btn--bad" @click="ask = false; $refs.cancelForm.submit()">ยกเลิกคำขอ</button>
                    </div>
                </div>
            </div>
        @endif
    </section>
@endif
