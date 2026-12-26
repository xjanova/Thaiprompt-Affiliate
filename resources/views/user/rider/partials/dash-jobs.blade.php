{{--
    งานบนแดชบอร์ด: กำลังส่งอยู่ = การ์ดงานปัจจุบัน · ว่างอยู่ = งานใกล้คุณ — ถูกส่งใหม่จาก user.rider.live
    ตัวแปร: $rider, $activeJobData, $availableJobs, $availableReason, $canAcceptJobs, $blockReason
--}}
@if($activeJobData)
    @include('user.rider.partials.current-job', ['jobData' => $activeJobData])
@else
    <section class="nvm-stack" aria-labelledby="nvm-rd-near-h" data-tour="rider.dashboard.near">
        <div class="nvm-sec-h">
            <div><small class="nvm-latin">Near you</small><h2 id="nvm-rd-near-h">งานใกล้คุณ</h2></div>
            <a href="{{ route('user.rider.jobs') }}">ดูงานทั้งหมด<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg></a>
        </div>
        @include('user.rider.partials.available-jobs')
    </section>
@endif
