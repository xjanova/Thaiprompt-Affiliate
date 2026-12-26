@extends('layouts.admin-royal')

@section('title', 'รายละเอียดการทำนาย')

@section('content')
<x-royal.page-header :title="'การทำนาย #'.$reading->id" icon="fa-eye" :sub="$reading->created_at->format('d/m/Y H:i')" :back="route('admin.tarot.readings.index')" />

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5">
        @if($reading->question)
            <x-royal.card title="คำถาม" icon="fa-circle-question">
                <p class="text-tr-ink whitespace-pre-line">{{ $reading->question }}</p>
            </x-royal.card>
        @endif

        <x-royal.card title="ไพ่ที่ถูกเลือก" icon="fa-clone">
            <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-4 gap-4">
                @forelse($reading->cards as $readingCard)
                    <div class="border border-tr-border rounded-xl p-3 text-center">
                        @if($readingCard->card)
                            <img src="{{ $readingCard->card->image_url }}" alt="{{ $readingCard->card->getName() }}" class="w-full h-48 object-contain mb-3 {{ $readingCard->is_reversed ? 'rotate-180' : '' }}">
                        @endif
                        <h3 class="font-semibold text-tr-ink">{{ $readingCard->card?->getName() ?? 'ไพ่ที่ถูกลบ' }}</h3>
                        <p class="tr-hint mb-1">{{ $readingCard->position_name }}</p>
                        @if($readingCard->is_reversed)
                            <x-royal.status tone="danger" icon="fa-rotate" label="กลับหัว" />
                        @endif
                    </div>
                @empty
                    <div class="col-span-full"><x-royal.empty title="ไม่มีข้อมูลไพ่" /></div>
                @endforelse
            </div>
        </x-royal.card>
    </div>

    <x-royal.card title="สรุป" icon="fa-circle-info">
        <dl class="tr-dl">
            <div><dt>ผู้ใช้</dt><dd>{{ $reading->user->name ?? 'ผู้เยี่ยมชม' }}</dd></div>
            <div><dt>หมวดหมู่</dt><dd>{{ $reading->category->name_th ?? '-' }}</dd></div>
            <div><dt>รูปแบบ</dt><dd>{{ $reading->spreadType->name_th ?? '-' }}</dd></div>
            <div><dt>ค่าบริการ</dt><dd class="tr-num">{{ $reading->is_free ? 'ฟรี' : '฿'.number_format($reading->amount_paid, 2) }}</dd></div>
        </dl>
        <form action="{{ route('admin.tarot.readings.destroy', $reading->id) }}" method="POST" class="mt-4"
              data-confirm="ลบประวัติการทำนาย #{{ $reading->id }}? ลบแล้วกู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
            @csrf
            @method('DELETE')
            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบประวัตินี้</button>
        </form>
    </x-royal.card>
</div>
</div>
@endsection
