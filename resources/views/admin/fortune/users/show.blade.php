@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- ผู้ใช้ดูดวง — รายละเอียด: ประวัติการดูดวง (ซ้าย) · สรุป เครดิต ส่งข้อความ (ขวา) --}}
@php
    $tpPf = [
        'line' => 'LINE',
        'telegram' => 'Telegram',
    ][$userInfo['platform']] ?? 'Facebook';
@endphp
<x-royal.page-header :title="$userInfo['facebook_user_name']" icon="fa-user" :back="route('admin.fortune.users.index')" :sub="$tpPf.' · '.$userInfo['facebook_user_id']">
    {{-- ฟอร์มเพิ่ม 5 เครดิตฟรี — คง action/field เดิม --}}
    <form action="{{ route('admin.fortune.users.quick-add-credits') }}" method="POST" data-once>
        @csrf
        <input type="hidden" name="facebook_user_id" value="{{ $userInfo['facebook_user_id'] }}">
        <input type="hidden" name="platform" value="{{ $userInfo['platform'] }}">
        <input type="hidden" name="facebook_user_name" value="{{ $userInfo['facebook_user_name'] }}">
        <input type="hidden" name="amount" value="5">
        <button type="submit" class="tr-btn"><i class="fas fa-gift" aria-hidden="true"></i> +5 เครดิต</button>
    </form>
    <a href="#send-message" class="tr-btn tr-btn-primary" onclick="setTimeout(() => document.getElementById('send-text').focus(), 50)"><i class="fas fa-comment-dots" aria-hidden="true"></i> ส่งข้อความ</a>
</x-royal.page-header>

<div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 min-w-0">
        <section class="tr-card">
            <div class="tr-card-h pb-3"><i class="fas fa-scroll" aria-hidden="true"></i><h2>ประวัติการดูดวง <span class="tr-hint" style="font-weight:400;">{{ number_format($readings->total()) }} รายการ</span></h2></div>
            @forelse($readings as $reading)
                @php
                    // 🔲 (2026-09-13) ป้าย+สีสถานะ = ขั้นกรวยชุดเดียวกับ Warroom (App\Support\FortuneFunnelStage)
                    //    เดิม completed = เขียวทุกใบ ⇒ บิลยกเลิก (completed + ไม่จ่าย) ก็ขึ้นเขียวเหมือนสำเร็จ
                    $stageMeta = \App\Support\FortuneFunnelStage::meta(\App\Support\FortuneFunnelStage::of($reading));
                @endphp
                <article class="px-4 md:px-5 py-4 border-t border-tr-border space-y-2">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <b><i class="fas {{ $reading->reading_type === 'deep' ? 'fa-gem' : 'fa-wand-magic-sparkles' }} text-tr-gold-ink" aria-hidden="true"></i> {{ $reading->reading_type === 'deep' ? 'ดูดวงละเอียด' : 'ดูดวงพื้นฐาน' }}</b>
                            @if($reading->is_paid)<span class="tr-pill is-success ml-2">฿{{ number_format($reading->amount_paid, 2) }}</span>@endif
                            <span class="block tr-hint">{{ $reading->created_at->format('d/m/Y H:i') }} น. · {{ $reading->created_at->diffForHumans() }}@if($reading->ai_provider) · {{ $reading->ai_provider }}@endif</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($reading->conversation_status)
                                <span class="tr-pill" title="{{ $reading->conversation_status }}"><i class="fas fa-circle" style="color:{{ $stageMeta['color'] }};" aria-hidden="true"></i>{{ $stageMeta['label'] }}</span>
                            @endif
                            <a href="{{ route('admin.fortune.readings.show', $reading) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดูเพิ่มเติม</a>
                        </div>
                    </div>
                    @if($reading->questions && is_array($reading->questions))
                        <div>
                            <span class="tr-hint">คำถาม</span>
                            <ul class="list-disc pl-5">
                                @foreach($reading->questions as $q)
                                    <li class="break-words">{{ is_string($q) ? $q : json_encode($q, JSON_UNESCAPED_UNICODE) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if($reading->ai_response)
                        <div>
                            <span class="tr-hint">คำทำนาย</span>
                            <p class="break-words">{{ Str::limit(strip_tags($reading->ai_response), 300) }}</p>
                        </div>
                    @endif
                </article>
            @empty
                <x-royal.empty title="ยังไม่มีประวัติการดูดวง" text="เมื่อผู้ใช้เริ่มดูดวง รายการจะแสดงที่นี่" />
            @endforelse
        </section>
        {{ $readings->links('components.royal.pagination') }}
    </div>

    <div class="space-y-4 min-w-0">
        <section class="tr-card">
            <div class="tr-card-h"><i class="fas fa-chart-simple" aria-hidden="true"></i><h2>สรุป</h2></div>
            <div class="tr-card-body">
                <dl class="tr-dl">
                    <div><dt>ช่องทาง</dt><dd>{{ $tpPf }}</dd></div>
                    <div><dt>ดูดวงทั้งหมด</dt><dd class="tr-num">{{ number_format($userInfo['total_readings']) }}</dd></div>
                    <div><dt>ดูดวงละเอียด</dt><dd class="tr-num">{{ number_format($userInfo['deep_readings']) }}</dd></div>
                    <div><dt>จ่ายรวม</dt><dd class="tr-num">฿{{ number_format($userInfo['total_spent'], 2) }}</dd></div>
                    <div><dt>ดูครั้งแรก</dt><dd>{{ $userInfo['first_reading'] ? \Carbon\Carbon::parse($userInfo['first_reading'])->format('d/m/Y') : '—' }}</dd></div>
                    <div><dt>ดูล่าสุด</dt><dd>{{ $userInfo['last_reading'] ? \Carbon\Carbon::parse($userInfo['last_reading'])->diffForHumans() : '—' }}</dd></div>
                </dl>
            </div>
        </section>

        @if($credit)
            <section class="tr-card">
                <div class="tr-card-h"><i class="fas fa-gift" aria-hidden="true"></i><h2>เครดิตพิเศษ</h2></div>
                <div class="tr-card-body space-y-3">
                    @if($credit->isCurrentlyUnlimited())
                        <b>ดูฟรีไม่จำกัด</b>
                    @else
                        <div><b class="tr-num">เหลือ {{ $credit->getRemainingCredits() }} ครั้ง</b><span class="block tr-hint">ใช้ไป {{ $credit->credits_used }} / {{ $credit->bonus_credits }}</span></div>
                    @endif
                    <a href="{{ route('admin.fortune.credits.index', ['search' => $userInfo['facebook_user_id']]) }}" class="tr-btn tr-btn-sm"><i class="fas fa-gear" aria-hidden="true"></i> จัดการเครดิต</a>
                </div>
            </section>
        @endif

        <section class="tr-card" id="send-message">
            <div class="tr-card-h"><i class="fas fa-comment-dots" aria-hidden="true"></i><h2>ส่งข้อความ</h2></div>
            <form action="{{ route('admin.fortune.users.send-message') }}" method="POST" class="tr-card-body space-y-3" data-once>
                @csrf
                <input type="hidden" name="platform" value="{{ $userInfo['platform'] }}">
                <input type="hidden" name="facebook_user_id" value="{{ $userInfo['facebook_user_id'] }}">
                <textarea id="send-text" name="message" rows="4" required maxlength="2000" class="tr-textarea" aria-label="ข้อความถึง {{ $userInfo['facebook_user_name'] }}" placeholder="พิมพ์ข้อความที่ต้องการส่ง...">{{ old('message') }}</textarea>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งข้อความ</button>
            </form>
        </section>
    </div>
</div>
@endsection
