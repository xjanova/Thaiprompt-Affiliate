{{-- เนื้อหาที่ AI สร้าง (แยกตามวันเกิด) — โครง "รายละเอียด" --}}
@extends('layouts.admin-royal')

@section('title', 'เนื้อหาดวง - '.$campaign->name)

@section('content')
@php
    $genStatusMeta = [
        'generated' => ['success', 'fa-circle-check', 'สำเร็จ'],
        'generating' => ['info', 'fa-spinner', 'กำลังสร้าง'],
        'pending' => ['warning', 'fa-clock', 'รอ'],
        'failed' => ['danger', 'fa-circle-xmark', 'ล้มเหลว'],
    ];
@endphp

<x-royal.page-header title="เนื้อหาที่ AI สร้าง" icon="fa-robot" :sub="'แคมเปญ: '.$campaign->name" :back="route('admin.fortune.horoscope.index')">
    <a href="{{ route('admin.fortune.horoscope.post-history', $campaign) }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติโพส</a>
    @if($contents->isNotEmpty())
        <form action="{{ route('admin.fortune.horoscope.generate-now', $campaign) }}" method="POST" data-once data-confirm="สร้างเนื้อหาใหม่จะเขียนทับเนื้อหาที่มีอยู่ ต้องการดำเนินการ?">
            @csrf
            <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">
            <button type="submit" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> สร้างเนื้อหาใหม่</button>
        </form>
        <form action="{{ route('admin.fortune.horoscope.publish-now', $campaign) }}" method="POST" data-once data-confirm="ต้องการโพสเนื้อหาทันทีหรือไม่?">
            @csrf
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> โพสทันที</button>
        </form>
    @endif
</x-royal.page-header>

<section class="tr-card">
    <div class="tr-card-h pb-3">
        <i class="fas fa-calendar-day" aria-hidden="true"></i>
        <h2>วันที่ {{ $selectedDate->format('d/m/') }}{{ $selectedDate->year + 543 }} <span class="tr-hint">· พบ {{ $contents->count() }} รายการ</span></h2>
        <form method="GET" action="{{ route('admin.fortune.horoscope.content-history', $campaign) }}" class="tr-card-act">
            <label class="tr-label" for="f-date" style="margin:0;">วันที่</label>
            <input id="f-date" type="date" name="date" value="{{ $selectedDate->format('Y-m-d') }}" onchange="this.form.submit()" class="tr-input" style="width:auto;">
        </form>
    </div>

    @if($contents->isEmpty())
        <x-royal.empty title="ยังไม่มีเนื้อหาสำหรับวันนี้" text="กดปุ่มด้านล่างเพื่อให้ AI สร้างคำทำนายทันที" icon="fa-wand-magic-sparkles">
            <form action="{{ route('admin.fortune.horoscope.generate-now', $campaign) }}" method="POST" data-once data-confirm="ต้องการสร้างเนื้อหา AI ทันทีหรือไม่? อาจใช้เวลา 2-5 นาที">
                @csrf
                <input type="hidden" name="date" value="{{ $selectedDate->format('Y-m-d') }}">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-bolt" aria-hidden="true"></i> สร้างเนื้อหา AI ทันที</button>
            </form>
        </x-royal.empty>
    @else
        <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-4 p-4">
            @foreach($contents as $content)
                @php [$tone, $icon, $label] = $genStatusMeta[$content->status] ?? ['neutral', 'fa-circle-info', $content->status]; @endphp
                <article class="rounded-xl border border-tr-border p-4 space-y-3 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <b>วัน{{ $content->birth_day_name }}</b>
                        <x-royal.status :tone="$tone" :icon="$icon" :label="$label" />
                    </div>
                    @if($content->image_url)
                        <img src="{{ $content->image_url }}" alt="ดวงวัน{{ $content->birth_day_name }}" loading="lazy" class="w-full rounded-lg" onerror="this.remove()">
                    @endif
                    @if($content->ai_prediction)
                        <p class="whitespace-pre-line">{{ $content->ai_prediction }}</p>
                    @else
                        <p class="tr-hint">ยังไม่มีคำทำนาย</p>
                    @endif
                    @if($content->lucky_color || $content->lucky_number || $content->lucky_direction)
                        <div class="flex flex-wrap gap-1.5">
                            @if($content->lucky_color)<span class="tr-pill">สีมงคล {{ $content->lucky_color }}</span>@endif
                            @if($content->lucky_number)<span class="tr-pill">เลขมงคล {{ $content->lucky_number }}</span>@endif
                            @if($content->lucky_direction)<span class="tr-pill">ทิศมงคล {{ $content->lucky_direction }}</span>@endif
                        </div>
                    @endif
                    @if($content->error_message)
                        <div class="tr-alert is-danger"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>{{ \Illuminate\Support\Str::limit($content->error_message, 100) }}</div></div>
                    @endif
                    @if($content->chaochana_data)
                        @php $chaochana = $content->chaochana_data; @endphp
                        <p class="tr-hint">
                            @if(isset($chaochana['main_planet'])) ดาว: {{ $chaochana['main_planet'] }} @endif
                            @if(isset($chaochana['element'])) · ธาตุ: {{ $chaochana['element'] }} @endif
                        </p>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
@endsection
