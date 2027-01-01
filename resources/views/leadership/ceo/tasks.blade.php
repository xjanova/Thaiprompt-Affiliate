{{-- มอบหมายงานให้ผู้จัดการเขต — Leadership\CeoController::tasks --}}
@extends('layouts.leadership-nova', ['nvmArea' => 'ceo'])
@section('title', 'มอบหมายงาน')

@section('content')
@php $old = array_values(array_intersect(array_map('intval', (array) old('to', $picked)), array_keys($names))); @endphp
<div class="nvm-stack">
    <section class="ld-top"><div class="ld-top__head"><div><h1>มอบหมายงาน</h1><p>ผู้รับงานได้แจ้งเตือนทันที และรายงานผลกลับมาที่นี่</p></div><div class="ld-acts"><a class="nvm-btn nvm-btn--gold" href="#new-task">งานใหม่</a></div></div></section>

    <div class="ld-cols">
        <div class="ld-col">
            <nav class="nvm-tabs ld-tabs" aria-label="สถานะงาน" data-tour="network.ceo-tasks.tabs">
                @foreach($tabs as $t => $label)<a class="{{ $t === $tab ? 'is-on' : '' }}" @if($t === $tab) aria-current="true" @endif href="{{ route('user.ceo.tasks', ['tab' => $t]) }}">{{ $label }} <span class="nvm-chip">{{ number_format($counts[$t]) }}</span></a>@endforeach
            </nav>
            @forelse($tasks as $task)
                <article class="nvm-card ld-task" id="task-{{ $task->id }}">
                    <h3>{{ $task->title }}</h3>
                    <div class="ld-task__m"><b>{{ $names[$task->assigned_to] ?? $task->assignee?->name ?? 'สมาชิก' }}</b>@include('leadership.partials.task-meta')</div>
                    @if($task->details)<p class="ld-text">{{ $task->details }}</p>@endif
                    @if($task->report)<div class="ld-report"><b>รายงานผล</b><br>{{ $task->report }}</div>@endif
                    @if($task->isOpen() || $task->status === 'done')
                        @php $cancel = $task->isOpen(); @endphp
                        <form class="ld-acts" method="POST" action="{{ route('user.ceo.tasks.update', $task) }}" x-data="{ busy: false }" @submit="if (! confirm('{{ $cancel ? 'ยกเลิกงานนี้ใช่ไหม ผู้รับงานจะได้รับแจ้ง' : 'ส่งงานนี้กลับให้ทำต่อใช่ไหม' }}')) { $event.preventDefault(); return } busy = true">
                            @csrf<input type="hidden" name="action" value="{{ $cancel ? 'cancel' : 'reopen' }}">
                            <button class="nvm-btn nvm-btn--line" :disabled="busy">{{ $cancel ? 'ยกเลิกงาน' : 'ส่งกลับให้ทำต่อ' }}</button>
                        </form>
                    @endif
                </article>
            @empty
                <div class="nvm-card nvm-empty"><b>ไม่มีงานในกลุ่มนี้</b></div>
            @endforelse
            {{ $tasks->links() }}
        </div>

        <section class="nvm-card ld-box" id="new-task" x-data @if($errors->any()) x-init="$nextTick(() => $el.scrollIntoView())" @endif data-tour="network.ceo-tasks.form">
            <div class="nvm-sec-h"><h2>งานใหม่</h2></div>
            @if($names === [])
                <p class="ld-none">ยังไม่มีผู้จัดการเขตในทีม</p>
            @else
            <form class="nvm-form" method="POST" action="{{ route('user.ceo.tasks.store') }}"
                  x-data="{ busy: false, q: '', names: {{ \Illuminate\Support\Js::from(collect($names)->map(fn ($v, $k) => ['id' => $k, 'name' => $v])->values()) }}, to: {{ \Illuminate\Support\Js::from($old) }}.map(String), get all() { return this.to.length === this.names.length } }" @submit="busy = true">
                @csrf<input type="hidden" name="batch" value="{{ \Illuminate\Support\Str::uuid() }}">
                <div class="nvm-field"><label class="nvm-label" for="t-title">ชื่องาน <em>*</em></label><input id="t-title" class="nvm-input" name="title" maxlength="150" required value="{{ old('title') }}">@error('title')<p class="nvm-err">{{ $message }}</p>@enderror</div>
                <div class="nvm-field"><label class="nvm-label" for="t-details">รายละเอียด</label><textarea id="t-details" class="nvm-input nvm-textarea" name="details" maxlength="3000">{{ old('details') }}</textarea></div>
                <div class="nvm-field"><label class="nvm-label" for="t-due">กำหนดส่ง</label><input id="t-due" class="nvm-input" type="date" name="due_date" min="{{ today()->toDateString() }}" value="{{ old('due_date') }}">@error('due_date')<p class="nvm-err">{{ $message }}</p>@enderror</div>
                <label class="ld-check"><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))>งานด่วน</label>
                <fieldset class="nvm-field" style="border:0;padding:0;margin:0">
                    <legend class="nvm-label">ผู้รับงาน <em>*</em> <span x-text="'เลือกแล้ว ' + to.length + ' คน'"></span></legend>
                    <label class="ld-check"><input type="checkbox" :checked="all" @change="to = $event.target.checked ? names.map(n => String(n.id)) : []">เลือกทุกคน</label>
                    <input class="nvm-input" type="search" x-model="q" placeholder="ค้นหาชื่อ" aria-label="ค้นหาผู้รับงาน" @keydown.enter.prevent>
                    <div class="ld-pick">
                        <template x-for="n in names" :key="n.id"><label x-show="n.name.toLowerCase().includes(q.trim().toLowerCase())"><input type="checkbox" name="to[]" :value="String(n.id)" x-model="to"><span x-text="n.name"></span></label></template>
                    </div>
                    @foreach(array_unique(array_merge($errors->get('to'), ...array_values($errors->get('to.*')))) as $message)<p class="nvm-err">{{ $message }}</p>@endforeach
                </fieldset>
                <button class="nvm-btn nvm-btn--gold" :disabled="busy || to.length === 0"><svg class="nvm-ico"><use href="#nvm-i-send"/></svg>มอบงาน</button>
            </form>
            @endif
        </section>
    </div>
</div>
@endsection
