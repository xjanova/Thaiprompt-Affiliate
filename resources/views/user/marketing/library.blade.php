{{--
    คลังเอกสารและคลิป (เมนูเครื่องมือการตลาด) — User\MarketingLibraryController::index
    ตัวแปร: $files, $clips (เฉพาะรายการที่บัญชีนี้มีสิทธิ์) · $fileCategories, $clipCategories · $audienceLabels · $isAdmin · $channel · $library
    ไฟล์โหลดผ่าน user.marketing.library.file ซึ่งตรวจสิทธิ์ซ้ำทุกครั้ง · คลิปทุกอันอยู่ในช่อง YouTube ของไทยพร้อม
--}}
@extends('layouts.user-nova')

@section('title', 'คลังเอกสารและคลิป')

@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/marketing-library.css') }}?v={{ filemtime(public_path('theme-nova/member/marketing-library.css')) }}">@endpush

@section('content')
<div class="nvm-stack">

<section class="nvm-ph" aria-labelledby="nvm-mk-h">
    <div class="nvm-ph__in">
        <div class="nvm-ph__txt">
            <div class="nvm-eyebrow nvm-latin">Marketing library</div>
            <h1 id="nvm-mk-h">คลังเอกสารและคลิป</h1>
            <p class="nvm-ph__lead">โหลดแผ่นพับ รูป สไลด์ และแชร์คลิปไปแนะนำไทยพร้อม</p>
            <div class="nvm-mk-rights" data-tour="marketing.library.rights">
                <span>สิทธิ์ของคุณ</span>
                @if($isAdmin)
                    <span class="nvm-chip nvm-chip--gold">ผู้ดูแลระบบ เห็นทุกรายการ</span>
                @else
                    @foreach($audienceLabels as $label)<span class="nvm-chip nvm-chip--gold">{{ $label }}</span>@endforeach
                @endif
            </div>
        </div>
        <img class="nvm-ph__art" src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="200" height="200">
    </div>
</section>

<div class="nvm-alert nvm-alert--info" data-tour="marketing.library.rule">
    <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
    <div class="nvm-alert__txt">
        <b>ก่อนนำไปใช้</b>
        <p>ใช้ข้อความตามเอกสาร อย่ารับปากว่าจะได้เงินเท่าไร รายได้ขึ้นกับยอดขายจริงของแต่ละคน</p>
    </div>
</div>

{{-- ── เอกสารและรูป ── --}}
<section x-data="{ cat: '' }" aria-labelledby="nvm-mk-f">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Documents</small><h2 id="nvm-mk-f">เอกสารและรูปให้โหลด</h2></div>
    </div>
    @if($files->isEmpty())
        <div class="nvm-card nvm-box nvm-empty">
            <img src="{{ asset('images/nova/deco/scroll.webp') }}" alt="" width="86" height="86" loading="lazy">
            <b>ยังไม่มีเอกสารสำหรับสิทธิ์ของคุณ</b>
            เมื่อทีมงานเพิ่มเอกสาร จะขึ้นที่นี่
        </div>
    @else
        @if(count($fileCategories) > 1)
            <div class="nvm-tabs nvm-mk-tabs" role="group" aria-label="กรองเอกสารตามหมวด" data-tour="marketing.library.category">
                <button type="button" :class="cat === '' && 'is-on'" :aria-pressed="(cat === '').toString()" @click="cat = ''">ทั้งหมด</button>
                @foreach($fileCategories as $key => $label)
                    <button type="button" :class="cat === '{{ $key }}' && 'is-on'" :aria-pressed="(cat === '{{ $key }}').toString()" @click="cat = '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        <div class="nvm-mk-grid">
            @foreach($files as $item)
                <article class="nvm-card nvm-mk-doc" x-show="cat === '' || cat === '{{ $item->category }}'">
                    <div class="nvm-mk-doc__pic">
                        @if($item->cover_path)
                            <img src="{{ route('user.marketing.library.cover', $item) }}?v={{ $item->updated_at?->timestamp }}" alt="" loading="lazy" decoding="async">
                        @else
                            <svg class="nvm-ico"><use href="#nvm-i-card"/></svg>
                        @endif
                    </div>
                    <div class="nvm-mk-doc__body">
                        <div class="nvm-mk-doc__tags">
                            <span class="nvm-chip">{{ config('marketing_library.file_categories.'.$item->category) }}</span>
                            @unless(in_array('member', $library->allowedAudiences($item), true))
                                <span class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>เฉพาะ{{ implode(' · ', $library->audienceLabels($library->allowedAudiences($item))) }}</span>
                            @endunless
                        </div>
                        <h3>{{ $item->title }}</h3>
                        @if($item->description)<p>{{ $item->description }}</p>@endif
                        <ul class="nvm-mk-files" data-tour="marketing.library.files">
                            @foreach($item->files ?? [] as $file)
                                @php $ext = strtolower(pathinfo($file['path'], PATHINFO_EXTENSION)); @endphp
                                <li>
                                    <a class="nvm-mk-file" href="{{ route('user.marketing.library.file', [$item, $file['key']]) }}" aria-label="โหลด {{ $item->title }} {{ $file['label'] }}">
                                        <svg class="nvm-ico"><use href="#nvm-i-down"/></svg>
                                        <span><b>{{ $file['label'] }}</b><small class="nvm-num">{{ strtoupper($ext) }} · {{ $library::sizeLabel((int) $file['size']) }}</small></span>
                                    </a>
                                    @if($ext !== 'pptx')
                                        <a class="nvm-mk-peek" href="{{ route('user.marketing.library.file', [$item, $file['key']]) }}?view=1" target="_blank" rel="noopener" aria-label="เปิดดู {{ $item->title }} {{ $file['label'] }}">เปิดดู</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

{{-- ── คลิป ── --}}
<section x-data="{ cat: '' }" aria-labelledby="nvm-mk-c">
    <div class="nvm-sec-h">
        <div><small class="nvm-latin">Videos</small><h2 id="nvm-mk-c">คลิปจากช่องไทยพร้อม</h2></div>
        <a href="{{ $channel['url'] }}" target="_blank" rel="noopener">เปิดช่อง<svg class="nvm-ico"><use href="#nvm-i-arrow"/></svg></a>
    </div>

    <div class="nvm-card nvm-mk-channel" data-tour="marketing.library.channel">
        <span class="nvm-mk-play" aria-hidden="true"></span>
        <div><b>{{ $channel['title'] }}</b><small>youtube.com/{{ $channel['handle'] }}</small></div>
        <a class="nvm-btn nvm-btn--gold nvm-btn--sm" href="{{ $channel['url'] }}?sub_confirmation=1" target="_blank" rel="noopener">ติดตามช่อง</a>
        <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="nvmCopy(@js($channel['url']), 'คัดลอกลิงก์ช่องแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกลิงก์ช่อง</button>
    </div>

    @if($clips->isEmpty())
        <div class="nvm-card nvm-box nvm-empty"><b>ยังไม่มีคลิปในคลัง</b>ดูคลิปทั้งหมดได้ที่ช่องไทยพร้อม</div>
    @else
        @if(count($clipCategories) > 1)
            <div class="nvm-tabs nvm-mk-tabs" role="group" aria-label="กรองคลิปตามหมวด">
                <button type="button" :class="cat === '' && 'is-on'" :aria-pressed="(cat === '').toString()" @click="cat = ''">ทั้งหมด</button>
                @foreach($clipCategories as $key => $label)
                    <button type="button" :class="cat === '{{ $key }}' && 'is-on'" :aria-pressed="(cat === '{{ $key }}').toString()" @click="cat = '{{ $key }}'">{{ $label }}</button>
                @endforeach
            </div>
        @endif
        <div class="nvm-mk-clips">
            @foreach($clips as $clip)
                @php $isPublic = in_array('member', $library->allowedAudiences($clip), true); @endphp
                <article class="nvm-card nvm-mk-clip" x-show="cat === '' || cat === '{{ $clip->category }}'">
                    <a class="nvm-mk-clip__pic" href="{{ $clip->youtubeUrl() }}" target="_blank" rel="noopener" aria-label="ดูคลิป {{ $clip->title }} บน YouTube">
                        <img src="{{ $clip->thumbnailUrl() }}" alt="" width="480" height="360" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                        <span class="nvm-mk-play" aria-hidden="true"></span>
                        @if($clip->durationLabel())<span class="nvm-mk-clip__time nvm-num">{{ $clip->durationLabel() }}</span>@endif
                        @if($clip->is_short)<span class="nvm-mk-clip__short">แนวตั้ง</span>@endif
                    </a>
                    <div class="nvm-mk-clip__body">
                        <h3>{{ $clip->title }}</h3>
                        @if($isPublic)
                            <div class="nvm-mk-clip__acts" data-tour="marketing.library.clip">
                                <button type="button" class="nvm-btn nvm-btn--line nvm-btn--sm" @click="nvmCopy(@js($clip->youtubeUrl()), 'คัดลอกลิงก์คลิปแล้ว')"><svg class="nvm-ico"><use href="#nvm-i-copy"/></svg>คัดลอกลิงก์</button>
                                <a class="nvm-btn nvm-btn--line nvm-btn--sm" href="https://line.me/R/msg/text/?{{ rawurlencode($clip->title."\n".$clip->youtubeUrl()) }}" target="_blank" rel="noopener"><svg class="nvm-ico"><use href="#nvm-i-line"/></svg>ส่ง LINE</a>
                            </div>
                        @else
                            {{-- คลิปภายใน: ไม่ให้ปุ่มแชร์ --}}
                            <span class="nvm-chip nvm-chip--warn"><svg class="nvm-ico"><use href="#nvm-i-lock"/></svg>ดูภายในทีมเท่านั้น ห้ามส่งต่อ</span>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

</div>
@endsection
