{{-- งานที่ได้รับ — Leadership\ZoneOfficeController::tasks --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'zone'])
@section('title', 'งานที่ได้รับ')

@section('content')
<div class="nvm-stack">
    @include('leadership.partials.viewing')
    <section class="ld-top"><div class="ld-top__head"><div><h1>งานที่ได้รับ</h1><p>งานจาก CEO เรียงงานด่วนและใกล้ครบกำหนดก่อน</p></div></div></section>
    <nav class="nvm-tabs ld-tabs" aria-label="สถานะงาน" data-tour="network.zone-tasks.tabs">
        @foreach($tabs as $t => $label)<a class="{{ $t === $tab ? 'is-on' : '' }}" @if($t === $tab) aria-current="true" @endif href="{{ route('user.zone-office.tasks', ['tab' => $t]) }}">{{ $label }} <span class="nvm-chip">{{ number_format($counts[$t]) }}</span></a>@endforeach
    </nav>
    <div class="nvm-stack" data-tour="network.zone-tasks.list">
    @error('report')<p class="nvm-err">{{ $message }}</p>@enderror
    @forelse($tasks as $task)
        <article class="nvm-card ld-task" id="task-{{ $task->id }}" x-data="{ report: false, busy: false }">
            <h3>{{ $task->title }}</h3>
            <div class="ld-task__m">@include('leadership.partials.task-meta')<span>จาก {{ $task->creator?->name ?? 'ผู้บริหาร' }}</span></div>
            @if($task->details)<p class="ld-text">{{ $task->details }}</p>@endif
            @if($task->report)<div class="ld-report"><b>{{ $task->isOpen() ? 'ผลที่เคยรายงาน' : 'รายงานผล' }}</b><br>{{ $task->report }}</div>@endif
            @if($task->isOpen() && ! $viewing)
                <div class="ld-acts" x-show="!report">
                    @if($task->status === 'todo')<form method="POST" action="{{ route('user.zone-office.tasks.update', $task) }}" @submit="busy = true">@csrf<input type="hidden" name="status" value="doing"><button class="nvm-btn nvm-btn--line" :disabled="busy">เริ่มงาน</button></form>@endif
                    <button type="button" class="nvm-btn nvm-btn--gold" @click="report = true; $nextTick(() => $refs.text.focus())">รายงานว่าเสร็จ</button>
                </div>
                <form class="nvm-form nvm-gap-t" method="POST" action="{{ route('user.zone-office.tasks.update', $task) }}" x-show="report" x-cloak @submit="busy = true">
                    @csrf<input type="hidden" name="status" value="done">
                    <div class="nvm-field"><label class="nvm-label" for="r-{{ $task->id }}">ผลที่ได้ (ไม่บังคับ)</label><textarea x-ref="text" id="r-{{ $task->id }}" class="nvm-input nvm-textarea" name="report" maxlength="3000">{{ $task->report }}</textarea></div>
                    <div class="ld-acts"><button class="nvm-btn nvm-btn--gold" :disabled="busy">ส่งผลงาน</button><button type="button" class="nvm-btn nvm-btn--line" @click="report = false">ยังไม่ส่ง</button></div>
                </form>
            @endif
        </article>
    @empty<div class="nvm-card nvm-empty"><b>{{ $tab === 'done' ? 'ยังไม่มีงานที่ทำเสร็จ' : 'ไม่มีงานค้าง' }}</b></div>@endforelse
    </div>
    {{ $tasks->links() }}
</div>
@endsection
