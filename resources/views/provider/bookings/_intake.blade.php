{{--
    สิ่งที่ลูกค้าแจ้งตอนเรียก (ฝั่งผู้รับงาน) — รับ $job (BookingIntakePresenter::present แบบ provider)
    ก่อนรับงาน: ข้อมูลส่วนตัวถูกซ่อนมาจาก presenter แล้ว หน้านี้บอกแค่ว่ามีข้อมูลที่จะเปิดให้ดูหลังรับงาน
--}}
<div class="nvm-pv-stack">
    @if($job['urgent'] || $job['online'] || $job['topics'] !== [])
        <div class="nvm-rd-meta">
            @if($job['urgent'])<span class="nvm-chip nvm-chip--bad">ต้องการตอนนี้</span>@endif
            @if($job['online'])<span class="nvm-chip nvm-chip--info">ออนไลน์</span>@endif
            @foreach($job['topics'] as $topic)<span class="nvm-chip nvm-chip--gold">{{ $topic['label'] }}</span>@endforeach
        </div>
    @endif

    @if($job['answers'] !== [])
        <dl class="nvm-pv-facts">
            @foreach($job['answers'] as $a)<div><dt>{{ $a['label'] }}</dt><dd>{{ $a['text'] }}</dd></div>@endforeach
        </dl>
    @endif

    @if($job['destination'])
        <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-pin"/></svg><span>{{ $job['destination']['label'] }}: <b>{{ $job['destination']['address'] ?: 'ดูได้หลังรับงาน' }}</b></span></p>
    @endif
    @if($job['notes'])
        <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span class="nvm-rd-pre">{{ $job['notes'] }}</span></p>
    @endif
    @if($job['photos'] !== [])
        <div class="nvm-pv-photos">
            @foreach($job['photos'] as $url)
                <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="รูปจากลูกค้า {{ $loop->iteration }}" loading="lazy"></a>
            @endforeach
        </div>
    @endif
    @if($job['hidden_answers'] > 0 || $job['has_hidden_notes'])
        <p class="nvm-pv-line"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg><span>ลูกค้าแจ้งข้อมูลเพิ่มไว้ เปิดให้ดูหลังรับงาน</span></p>
    @endif
</div>
