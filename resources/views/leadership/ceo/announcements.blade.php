{{-- ประกาศถึงผู้จัดการเขต — Leadership\CeoController::announcements --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', 'ประกาศถึงทีม')

@section('content')
<div class="nvm-stack">
    <section class="ld-top"><div class="ld-top__head"><div><h1>ประกาศถึงทีม</h1><p>ส่งเข้ากล่องแจ้งเตือนและแสดงบนแผงของผู้จัดการเขต</p></div><div class="ld-acts"><a class="nvm-btn nvm-btn--gold" href="#new-news">ประกาศใหม่</a></div></div></section>
    <div class="ld-cols">
        <div class="ld-col" data-tour="network.ceo-news.list">
            @forelse($items as $a)
                <article class="nvm-card ld-task">
                    <h3>{{ $a->title }}</h3>
                    <div class="ld-task__m">@if($a->pinned)<span class="nvm-chip nvm-chip--gold">ปักหมุด</span>@endif<span>{{ \App\Services\ZoneReportService::thaiDate($a->created_at) }}</span><span>ถึง{{ $audiences[$a->audience] }}</span><span>อ่านแล้ว {{ number_format($a->readers_count) }} คน</span></div>
                    <p class="ld-text">{{ $a->body }}</p>
                    <form class="ld-acts" method="POST" action="{{ route('user.ceo.announcements.destroy', $a) }}" onsubmit="return confirm('ลบประกาศนี้ใช่ไหม ทีมจะไม่เห็นอีก')">@csrf @method('DELETE')<button class="nvm-btn nvm-btn--line">ลบประกาศ</button></form>
                </article>
            @empty<div class="nvm-card nvm-empty"><b>ยังไม่เคยส่งประกาศ</b></div>@endforelse
            {{ $items->links() }}
        </div>
        <section class="nvm-card ld-box" id="new-news" x-data @if($errors->any()) x-init="$nextTick(() => $el.scrollIntoView())" @endif data-tour="network.ceo-news.form">
            <div class="nvm-sec-h"><h2>ประกาศใหม่</h2></div>
            <form class="nvm-form" method="POST" action="{{ route('user.ceo.announcements.store') }}" x-data="{ busy: false }" @submit="busy = true">
                @csrf<input type="hidden" name="batch" value="{{ \Illuminate\Support\Str::uuid() }}">
                <div class="nvm-field"><label class="nvm-label" for="a-title">หัวข้อ <em>*</em></label><input id="a-title" class="nvm-input" name="title" maxlength="150" required value="{{ old('title') }}">@error('title')<p class="nvm-err">{{ $message }}</p>@enderror</div>
                <div class="nvm-field"><label class="nvm-label" for="a-body">เนื้อหา <em>*</em></label><textarea id="a-body" class="nvm-input nvm-textarea" name="body" maxlength="5000" rows="7" required>{{ old('body') }}</textarea>@error('body')<p class="nvm-err">{{ $message }}</p>@enderror</div>
                <div class="nvm-field"><label class="nvm-label" for="a-to">ส่งถึง</label><select id="a-to" class="nvm-input" name="audience">@foreach($audiences as $k => $l)<option value="{{ $k }}" @selected(old('audience') === $k)>{{ $l }} ({{ number_format($sizes[$k]) }} คน)</option>@endforeach</select></div>
                <label class="ld-check"><input type="checkbox" name="pinned" value="1" @checked(old('pinned'))>ปักหมุดไว้บนสุด</label>
                <button class="nvm-btn nvm-btn--gold" :disabled="busy"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>ส่งประกาศ</button>
            </form>
        </section>
    </div>
</div>
@endsection
