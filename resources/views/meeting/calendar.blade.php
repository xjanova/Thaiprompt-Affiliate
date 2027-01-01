@extends('layouts.user-nova')
@section('title', 'ปฏิทินห้องประชุม')
@section('content')
@php
    $url = fn ($date) => route('meeting.calendar', ['day' => $date->toDateString()]);
    $remaining = max(0, $daily - $agenda->count());
    $past = $day->isBefore(today());
@endphp
<div class="mtg">
    @include('meeting._top', ['title' => 'ปฏิทินห้องประชุม', 'lead' => 'ทุกทีมใช้ร่วมกัน วันละ '.$daily.' ห้อง ตามเวลาไทย', 'tab' => 'calendar'])

    <div class="mtg-cal" id="mtg-cal" aria-live="polite">
        <section class="nvm-card mtg-card" data-tour="network.meeting-calendar.month">
            <div class="mtg-row mtg-row--ends">
                <h2>{{ $first->locale('th')->translatedFormat('F') }} {{ $first->year + 543 }}</h2>
                <nav class="mtg-row" aria-label="เลือกเดือน">
                    @if ($first->year > 2020 || $first->month > 1)
                        <a class="mtg-act" aria-label="เดือนก่อน" href="{{ $url($first->subMonth()) }}">@include('meeting._icon', ['name' => 'left'])</a>
                    @endif
                    <a class="mtg-act" href="{{ route('meeting.calendar') }}">วันนี้</a>
                    @if ($first->year < 2037 || $first->month < 12)
                        <a class="mtg-act" aria-label="เดือนถัดไป" href="{{ $url($first->addMonth()) }}">@include('meeting._icon', ['name' => 'right'])</a>
                    @endif
                </nav>
            </div>
            <div class="mtg-grid mtg-num">
                @foreach (['อา','จ','อ','พ','พฤ','ศ','ส'] as $weekday)<span>{{ $weekday }}</span>@endforeach
                @for ($i = 0; $i < $first->dayOfWeek; $i++)<span></span>@endfor
                @for ($i = 0; $i < $first->daysInMonth; $i++)
                    @php
                        $date = $first->addDays($i);
                        $used = $counts->get($date->toDateString(), 0);
                        $gone = $date->isBefore(today());
                        $full = ! $gone && $used >= $daily;
                        // ไม่เกิน 10 ห้องต่อวัน หนึ่งขีดคือหนึ่งห้อง มากกว่านั้นย่อเป็นสัดส่วน
                        $pips = min(10, $daily);
                        $on = $used ? max(1, (int) floor(min(1, $used / $daily) * $pips)) : 0;
                    @endphp
                    <a href="{{ $url($date) }}#agenda" aria-label="{{ $date->locale('th')->translatedFormat('j F') }} ใช้ {{ $used }} จาก {{ $daily }} ห้อง"
                       @if ($date->isSameDay($day)) aria-current="date" @endif
                       @class(['mtg-day', 'is-past' => $gone, 'is-today' => $date->isToday(), 'is-full' => $full])>
                        <b>{{ $date->day }}</b>
                        <span class="mtg-pips" aria-hidden="true">@for ($p = 0; $p < $pips; $p++)<i @class(['on' => $p < $on])></i>@endfor</span>
                        <small>{{ $gone ? ($used ? $used.' ห้อง' : '–') : ($full ? 'เต็ม' : ($used ? 'เหลือ '.($daily - $used) : 'ว่าง')) }}</small>
                    </a>
                @endfor
            </div>
        </section>

        <section id="agenda" class="mtg-agenda" data-tour="network.meeting-calendar.day">
            <h2>{{ $day->locale('th')->translatedFormat('lที่ j F') }}</h2>
            <p>{{ $agenda->isEmpty() ? 'ยังไม่มีนัด' : 'มี '.$agenda->count().' นัด' }}{{ $past ? '' : ($remaining ? ' จองได้อีก '.$remaining.' ห้อง' : ' เต็มแล้ว') }}</p>
            @if ($canHost && $remaining && ! $past)
                <a class="nvm-btn nvm-btn--gold" href="{{ route('meeting.index', ['day' => $day->toDateString()]) }}#book">จองห้องวันที่ {{ $day->locale('th')->translatedFormat('j M') }}</a>
            @elseif (! $canHost)
                <p class="mtg-sub" style="color:inherit">อยากจองห้อง แจ้งผู้จัดการเขตของคุณ ส่วนการเข้าประชุมใช้ลิงก์จากผู้จัด</p>
            @endif
            @if ($agenda->isNotEmpty())
                <div class="mtg-hours mtg-num" aria-hidden="true"><span>0</span><span>6</span><span>12</span><span>18</span><span>24</span></div>
                <ol>
                    @foreach ($agenda as $item)
                        <li>
                            <p><time class="mtg-num">{{ $item['time'] }}</time><span>{{ $item['status'] }}</span></p>
                            <b>{{ $item['host'] }}{{ $item['mine'] ? ' (ห้องของคุณ)' : '' }}</b>
                            <div class="mtg-ruler" aria-hidden="true"><i class="{{ $item['state'] }}" style="left:{{ $item['left'] }}%;width:{{ $item['width'] }}%"></i>@if ($day->isToday())<em style="left:{{ round((now()->hour * 60 + now()->minute) / 14.4, 2) }}%"></em>@endif</div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    </div>
</div>

<script>
// แตะวันหรือเปลี่ยนเดือนแล้วสลับเฉพาะปฏิทิน ไม่โหลดทั้งหน้า (โหลดไม่ได้ = เปิดลิงก์ตามปกติ)
(() => {
    let turn = 0;
    const box = document.getElementById('mtg-cal');
    async function go(url, push) {
        const mine = ++turn;
        box.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(url);
            const fresh = res.ok && new DOMParser().parseFromString(await res.text(), 'text/html').getElementById('mtg-cal');
            if (mine !== turn) return;
            if (!fresh) throw new Error();
            box.innerHTML = fresh.innerHTML;
            if (push) history.pushState({ mtg: 1 }, '', url);
            box.querySelector('[aria-current=date]')?.focus({ preventScroll: true });
            if (push && url.includes('#agenda') && innerWidth <= 1000) document.getElementById('agenda').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        } catch { if (mine === turn) location.assign(url); }
        finally { if (mine === turn) box.removeAttribute('aria-busy'); }
    }
    box.addEventListener('click', (e) => {
        const link = e.target.closest('.mtg-day, nav a');
        if (!link || e.ctrlKey || e.metaKey || e.shiftKey || e.button) return;
        e.preventDefault();
        go(link.href, true);
    });
    history.replaceState({ mtg: 1 }, '');
    addEventListener('popstate', (e) => e.state?.mtg && go(location.href, false));
})();
</script>
@endsection
