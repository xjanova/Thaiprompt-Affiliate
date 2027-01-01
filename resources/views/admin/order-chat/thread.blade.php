{{--
    แอดมิน: ห้องแชทของออเดอร์ (อ่านอย่างเดียว · รวมข้อความที่ถูกซ่อน + บันทึกการโทร)
    ตัวแปร: type, orderId, orderNumber, orderUrl, conversation|null, context|null, messages (paginator|null),
            names (user_id => name), calls, mediaUrl (closure), roleLabel (closure)
--}}
@extends('layouts.admin-royal')

@section('title', 'แชทออเดอร์ '.$orderNumber)

@section('content')
@php
    $roleTone = [
        'buyer' => 'text-tr-info bg-tr-info-soft',
        'store' => 'text-tr-warning bg-tr-warning-soft',
        'rider' => 'text-tr-success bg-tr-success-soft',
    ];
    $callStatus = \App\Services\OrderChat\OrderCallService::STATUS_TEXT;
@endphp
<x-royal.page-header :title="'แชทออเดอร์ '.$orderNumber" icon="fa-comments" :back="$orderUrl"
    :sub="(['shop' => 'ออเดอร์ร้านค้า', 'service' => 'งานบริการ'][$type] ?? 'ออเดอร์ตลาดไทยพร้อม').' · '.($conversation ? number_format((int) $conversation->message_count).' ข้อความ' : 'ยังไม่มีใครเปิดแชท').($context ? ' · '.($context->writable() ? 'ห้องเปิดอยู่' : 'ห้องปิดแล้ว (อ่านอย่างเดียว)') : '')">
    <a href="{{ route('admin.order-chat.settings') }}" class="tr-btn"><i class="fas fa-gear" aria-hidden="true"></i> ตั้งค่า</a>
</x-royal.page-header>

<div>
    {{-- ผู้ร่วมห้องตอนนี้ --}}
    @if($context)
        <div class="mb-6 flex flex-wrap gap-2">
            @foreach($context->participants as $p)
                <span class="rounded-full px-3 py-1 text-xs font-medium {{ $roleTone[$p['role']] ?? 'text-tr-ink bg-tr-sunken' }}">
                    {{ $roleLabel($p['role']) }} · {{ $p['name'] }} (#{{ $p['user_id'] }})
                </span>
            @endforeach
        </div>
    @endif

    <div class="grid gap-4 md:gap-5 lg:grid-cols-3 items-start">
        {{-- ข้อความ (ใหม่ → เก่า) --}}
        <div class="space-y-3 lg:col-span-2">
            @forelse($messages ?? [] as $m)
                @php
                    $isCall = $m->type === 'call';
                    $isSystem = $m->type === 'system';
                    $senderName = $m->sender_user_id ? ($names[$m->sender_user_id] ?? 'ผู้ใช้ #'.$m->sender_user_id) : 'ระบบ';
                @endphp
                <div class="tr-card p-4 {{ $m->hidden_at ? 'opacity-60' : '' }}">
                    <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded-full px-2 py-0.5 font-medium {{ $roleTone[$m->sender_role] ?? 'text-tr-ink bg-tr-sunken' }}">{{ $roleLabel($m->sender_role) }}</span>
                        <span class="font-semibold text-tr-ink">{{ $senderName }}</span>
                        <span class="text-tr-muted">#{{ $m->id }} · {{ $m->created_at?->format('d/m/Y H:i:s') }}</span>
                        @if($m->hidden_at)<span class="tr-pill is-danger"><i class="fas fa-eye-slash" aria-hidden="true"></i>ซ่อนแล้ว</span>@endif
                    </div>

                    @switch($m->type)
                        @case('image')
                            @php $url = $mediaUrl($m); @endphp
                            @if($url)
                                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"><img src="{{ $url }}" alt="รูปในแชท" loading="lazy" class="max-h-64 rounded-lg"></a>
                            @else
                                <p class="text-sm italic text-tr-muted"><i class="fas fa-image" aria-hidden="true"></i> รูปถูกลบตามระยะเวลาเก็บไฟล์แล้ว</p>
                            @endif
                            @if($m->body)<p class="mt-2 whitespace-pre-line text-sm text-tr-ink">{{ $m->body }}</p>@endif
                            @break
                        @case('voice')
                            @php $url = $mediaUrl($m); @endphp
                            <p class="mb-1 text-xs text-tr-muted"><i class="fas fa-microphone" aria-hidden="true"></i> ข้อความเสียง {{ round(((int) $m->media_duration_ms) / 1000) }} วินาที</p>
                            @if($url)
                                <audio controls preload="none" src="{{ $url }}" class="w-full max-w-sm"></audio>
                            @else
                                <p class="text-sm italic text-tr-muted">ไฟล์เสียงถูกลบตามระยะเวลาเก็บไฟล์แล้ว</p>
                            @endif
                            @break
                        @case('location')
                            <a href="https://www.google.com/maps/search/?api=1&query={{ $m->latitude }},{{ $m->longitude }}" target="_blank" rel="noopener noreferrer"
                               class="tr-link text-sm"><i class="fas fa-location-dot" aria-hidden="true"></i> {{ $m->latitude }}, {{ $m->longitude }}</a>
                            @if($m->body)<p class="mt-1 text-sm text-tr-ink">{{ $m->body }}</p>@endif
                            @break
                        @default
                            <p class="whitespace-pre-line text-sm {{ $isCall || $isSystem ? 'italic text-tr-muted' : 'text-tr-ink' }}">@if($isCall)<i class="fas fa-phone" aria-hidden="true"></i> @endif{{ $m->body }}</p>
                    @endswitch
                </div>
            @empty
                <section class="tr-card"><x-royal.empty icon="fa-comments" title="ยังไม่มีข้อความในห้องนี้" /></section>
            @endforelse

            @if($messages)
                <div>{{ $messages->links('components.royal.pagination') }}</div>
            @endif
        </div>

        {{-- บันทึกการโทร --}}
        <div>
            <x-royal.card title="สายโทร (ล่าสุด 50 สาย)" icon="fa-phone">
                <div class="space-y-3">
                    @forelse($calls as $call)
                        <div class="border-b border-tr-border pb-2 text-sm last:border-0">
                            <p class="text-tr-ink">{{ $roleLabel($call->caller_role) }} → {{ $roleLabel($call->callee_role) }}</p>
                            <p class="text-xs text-tr-muted">
                                {{ $callStatus[$call->status] ?? $call->status }}
                                @if($call->duration_seconds > 0) · {{ intdiv($call->duration_seconds, 60) }}:{{ str_pad((string) ($call->duration_seconds % 60), 2, '0', STR_PAD_LEFT) }} นาที @endif
                                · {{ $call->created_at?->format('d/m H:i') }}
                                @if($call->end_reason) · {{ \App\Services\Analytics\CallStats::REASON_LABELS[$call->end_reason] ?? $call->end_reason }} @endif
                            </p>
                            @include('admin.order-chat._call-audio', ['call' => $call])
                        </div>
                    @empty
                        <p class="text-sm text-tr-muted">ยังไม่มีการโทร</p>
                    @endforelse
                </div>
                <p class="tr-hint mt-3"><i class="fas fa-circle-info" aria-hidden="true"></i> เสียงสายเก็บไม่เกิน 7 วัน ทุกครั้งที่เปิดฟังระบบจดชื่อคนฟังไว้</p>
            </x-royal.card>
        </div>
    </div>
</div>
@endsection
