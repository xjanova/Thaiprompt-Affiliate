{{-- รายละเอียดผลทำนายฝัน — โครง "รายละเอียด" --}}
@extends('layouts.admin-royal')

@section('title', 'ผลทำนายฝัน #'.$reading->id)

@section('content')
<x-royal.page-header :title="'ผลทำนายฝัน #'.$reading->id" icon="fa-cloud-moon" sub="เรื่องที่เล่า ผลจาก AI และสัญลักษณ์ที่ตรงกัน"
    :back="route('admin.fortune.horoscope-public.dream.readings')">
    <a href="{{ route('horoscope.dream.result', $reading->id) }}" target="_blank" rel="noopener" class="tr-btn"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> หน้าเว็บ</a>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="เรื่องฝันที่เล่า" icon="fa-comment-dots">
            <p class="whitespace-pre-line">{{ $reading->dream_description }}</p>
        </x-royal.card>

        @if($reading->ai_interpretation)
            <x-royal.card title="ผลทำนาย AI" icon="fa-robot">
                <p class="whitespace-pre-line">{{ $reading->ai_interpretation }}</p>
            </x-royal.card>
        @endif

        @if($matchedSymbols->isNotEmpty())
            <x-royal.card title="สัญลักษณ์ที่ตรงกัน" icon="fa-key">
                <div class="grid md:grid-cols-2 2xl:grid-cols-3 gap-3">
                    @foreach($matchedSymbols as $symbol)
                        <div class="rounded-xl border border-tr-border p-3">
                            <div class="flex items-center gap-2 font-semibold">
                                <span aria-hidden="true">{{ $symbol->category?->icon }}</span>
                                <span class="flex-1 min-w-0">{{ $symbol->keyword_th }}</span>
                                <x-royal.status :tone="$symbol->is_good_omen ? 'success' : 'warning'" :icon="$symbol->is_good_omen ? 'fa-circle-check' : 'fa-triangle-exclamation'" :label="$symbol->is_good_omen ? 'ดี' : 'ระวัง'" />
                            </div>
                            <p class="tr-help">{{ $symbol->meaning_th }}</p>
                            @if(! empty($symbol->lucky_numbers))<p class="tr-num mt-2">{{ implode(' · ', $symbol->lucky_numbers) }}</p>@endif
                        </div>
                    @endforeach
                </div>
            </x-royal.card>
        @endif
    </div>

    <div class="space-y-4 md:space-y-5 min-w-0">
        @if(! empty($reading->lucky_numbers))
            <x-royal.card title="เลขเด็ด" icon="fa-bullseye">
                <div class="tr-total"><b>{{ implode(' · ', $reading->lucky_numbers) }}</b></div>
            </x-royal.card>
        @endif

        <x-royal.card title="ข้อมูล" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ผู้ใช้</dt><dd>{{ $reading->user?->name ?? 'ผู้เยี่ยมชม' }}</dd></div>
                <div><dt>Session</dt><dd class="tr-code">{{ Str::limit($reading->session_id, 15) }}</dd></div>
                <div><dt>AI Provider</dt><dd>{{ $reading->ai_provider_used ?? '—' }}</dd></div>
                <div><dt>ฟรี/เครดิต</dt><dd>{{ $reading->is_free ? 'ฟรี' : 'เครดิต' }}</dd></div>
                <div><dt>เข้าชม</dt><dd class="tr-num">{{ number_format($reading->view_count) }}</dd></div>
                <div><dt>IP</dt><dd>{{ $reading->ip_address ?? '—' }}</dd></div>
                <div><dt>สร้างเมื่อ</dt><dd>{{ $reading->created_at->format('d/m/Y H:i') }} น.</dd></div>
            </dl>
            <form action="{{ route('admin.fortune.horoscope-public.dream.readings.destroy', $reading) }}" method="POST" class="mt-4"
                  data-confirm="ลบผลทำนาย #{{ $reading->id }}?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                @csrf
                @method('DELETE')
                <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบผลทำนาย</button>
            </form>
        </x-royal.card>
    </div>
</div>
@endsection
