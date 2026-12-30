{{--
    ภาพหน้าจอจริง 1 ภาพ + คำอธิบายตามหมายเลข (ใช้ในหน้าคู่มือและท้ายบทเรียน)
    ตัวแปร: step (ClassroomGuideCatalog — chapters[].steps[]) · label คำนำหน้าเลข (ค่าเริ่มต้น "ขั้นที่")
    ภาพแนวนอน (จอคอมพิวเตอร์) = ภาพเต็มความกว้างด้านบน คำอธิบายอยู่ด้านล่าง
    ต้องโหลด theme-nova/member/classroom-guide.css ในหน้าแม่
--}}
<article class="nvm-card nvm-cg-step {{ $step['image_width'] > $step['image_height'] ? 'nvm-cg-step--wide' : '' }}" id="cg-step-{{ $step['id'] }}" x-data="{ active: null }" aria-labelledby="cg-step-{{ $step['id'] }}-h">
    @if($step['image_url'])
        <figure class="nvm-cg-shot">
            <a href="{{ $step['image_url'] }}" target="_blank" rel="noopener" class="nvm-cg-shot__frame" aria-label="ดูภาพหน้าจอขนาดเต็ม: {{ $step['title'] }}">
                <img src="{{ $step['image_url'] }}" alt="ภาพหน้าจอจริง: {{ $step['title'] }}" width="{{ $step['image_width'] ?: 585 }}" height="{{ $step['image_height'] ?: 1266 }}" loading="lazy" decoding="async">
                @foreach($step['marks'] as $mark)
                    @if($mark['box'])
                        <span class="nvm-cg-mark" :class="{ 'is-on': active === {{ $mark['n'] }} }"
                              style="--x: {{ $mark['box']['x'] }}%; --y: {{ $mark['box']['y'] }}%; --w: {{ $mark['box']['w'] }}%; --h: {{ $mark['box']['h'] }}%;"
                              aria-hidden="true"><b>{{ $mark['n'] }}</b></span>
                    @endif
                @endforeach
            </a>
            <figcaption class="nvm-cv-muted nvm-cv-small">แตะภาพเพื่อดูขนาดเต็ม</figcaption>
        </figure>
    @endif

    <div class="nvm-cg-step__txt" data-tour="learn.guide.step">
        <div class="nvm-cv-row">
            <span class="nvm-chip nvm-chip--gold">{{ ($label ?? 'ขั้นที่').' '.$step['number'] }}</span>
        </div>
        <h3 id="cg-step-{{ $step['id'] }}-h">{{ $step['title'] }}</h3>
        @if($step['body'] !== '')
            <p class="nvm-cv-lead">{{ $step['body'] }}</p>
        @endif

        @if(! empty($step['marks']))
            <ol class="nvm-cg-legend" aria-label="ปุ่มและช่องในภาพ">
                @foreach($step['marks'] as $mark)
                    <li @mouseenter="active = {{ $mark['n'] }}" @mouseleave="active = null"
                        @click="active = active === {{ $mark['n'] }} ? null : {{ $mark['n'] }}"
                        :class="{ 'is-on': active === {{ $mark['n'] }} }">
                        <b class="nvm-cg-legend__n" aria-hidden="true">{{ $mark['n'] }}</b>
                        <span><span class="nvm-sr">หมายเลข {{ $mark['n'] }}: </span>@if($mark['title'] !== '')<b class="nvm-cg-legend__t">{{ $mark['title'] }}</b>@endif<span class="nvm-cg-legend__d">{{ $mark['text'] }}</span></span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if($step['tip'])
            <div class="nvm-cg-note nvm-cg-note--tip"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span><b>เคล็ดลับ</b> {{ $step['tip'] }}</span></div>
        @endif
        @if($step['warn'])
            <div class="nvm-cg-note nvm-cg-note--warn" role="note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg><span><b>ระวัง</b> {{ $step['warn'] }}</span></div>
        @endif

        @if($step['open_url'])
            <a href="{{ $step['open_url'] }}" class="nvm-btn nvm-btn--line nvm-btn--sm nvm-cg-open" target="_blank" rel="noopener">
                เปิดหน้านี้จริง<svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
            </a>
        @endif
    </div>
</article>
