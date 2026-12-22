@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการทำนาย')

@section('content')
<div class="">
    <h1 class="text-2xl font-bold mb-6">รายละเอียดการทำนาย #{{ $reading->id }}</h1>

    <div class="grid grid-cols-3 gap-6 mb-6">
        <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-tr-muted text-sm mb-2">ผู้ใช้</h3>
            <p class="text-xl font-bold">{{ $reading->user->name ?? 'Guest' }}</p>
        </div>
        <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-tr-muted text-sm mb-2">หมวดหมู่</h3>
            <p class="text-xl font-bold">{{ $reading->category->name_th }}</p>
        </div>
        <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-tr-muted text-sm mb-2">รูปแบบ</h3>
            <p class="text-xl font-bold">{{ $reading->spreadType->name_th }}</p>
        </div>
    </div>

    @if($reading->question)
    <div class="shadow p-6 mb-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h3 class="font-bold text-lg mb-2">คำถาม</h3>
        <p class="text-tr-ink">{{ $reading->question }}</p>
    </div>
    @endif

    <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <h3 class="font-bold text-lg mb-4">ไพ่ที่ถูกเลือก</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            @foreach($reading->cards as $readingCard)
            <div class="border rounded-xl p-4">
                <img src="{{ $readingCard->card->image_url }}" alt="{{ $readingCard->card->getName() }}" class="w-full h-48 object-contain mb-3 {{ $readingCard->is_reversed ? 'transform rotate-180' : '' }}">
                <h4 class="font-bold">{{ $readingCard->card->getName() }}</h4>
                <p class="text-sm text-tr-muted">{{ $readingCard->position_name }}</p>
                @if($readingCard->is_reversed)
                    <span class="text-xs text-tr-danger">(กลับหัว)</span>
                @endif
            </div>
            @endforeach
        </div>
    </div>
</div>
@endsection
