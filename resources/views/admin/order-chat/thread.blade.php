{{--
    แอดมิน: ห้องแชทของออเดอร์ (อ่านอย่างเดียว · รวมข้อความที่ถูกซ่อน + บันทึกการโทร)
    ตัวแปร: type, orderId, orderNumber, orderUrl, conversation|null, context|null, messages (paginator|null),
            names (user_id => name), calls, mediaUrl (closure), roleLabel (closure)
--}}
@extends('layouts.admin-v3')

@section('title', 'แชทออเดอร์ '.$orderNumber)

@section('content')
@php
    $roleTone = [
        'buyer' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
        'store' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
        'rider' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
    ];
    $callStatus = \App\Services\OrderChat\OrderCallService::STATUS_TEXT;
@endphp
<div class="container mx-auto max-w-5xl px-4 py-8">
    <div class="mb-6 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">💬 แชทออเดอร์ {{ $orderNumber }}</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                {{ $type === 'shop' ? 'ออเดอร์ร้านค้า' : 'ออเดอร์ตลาดสด' }} ·
                {{ $conversation ? number_format((int) $conversation->message_count).' ข้อความ' : 'ยังไม่มีใครเปิดแชท' }}
                @if($context)
                    · {{ $context->writable() ? 'ห้องเปิดอยู่' : 'ห้องปิดแล้ว (อ่านอย่างเดียว)' }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ $orderUrl }}" class="rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-800 transition hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600">← กลับหน้าออเดอร์</a>
            <a href="{{ route('admin.order-chat.settings') }}" class="rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-800 transition hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600">⚙️ ตั้งค่า</a>
        </div>
    </div>

    {{-- ผู้ร่วมห้องตอนนี้ --}}
    @if($context)
        <div class="mb-6 flex flex-wrap gap-2">
            @foreach($context->participants as $p)
                <span class="rounded-full px-3 py-1 text-xs font-medium {{ $roleTone[$p['role']] ?? 'bg-gray-100 text-gray-700' }}">
                    {{ $roleLabel($p['role']) }} · {{ $p['name'] }} (#{{ $p['user_id'] }})
                </span>
            @endforeach
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- ข้อความ (ใหม่ → เก่า) --}}
        <div class="space-y-3 lg:col-span-2">
            @forelse($messages ?? [] as $m)
                @php
                    $isCall = $m->type === 'call';
                    $isSystem = $m->type === 'system';
                    $senderName = $m->sender_user_id ? ($names[$m->sender_user_id] ?? 'ผู้ใช้ #'.$m->sender_user_id) : 'ระบบ';
                @endphp
                <div class="rounded-xl bg-white p-4 shadow ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10 {{ $m->hidden_at ? 'opacity-60' : '' }}">
                    <div class="mb-2 flex flex-wrap items-center gap-2 text-xs">
                        <span class="rounded-full px-2 py-0.5 font-medium {{ $roleTone[$m->sender_role] ?? 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200' }}">{{ $roleLabel($m->sender_role) }}</span>
                        <span class="font-semibold text-gray-900 dark:text-white">{{ $senderName }}</span>
                        <span class="text-gray-500 dark:text-gray-400">#{{ $m->id }} · {{ $m->created_at?->format('d/m/Y H:i:s') }}</span>
                        @if($m->hidden_at)<span class="rounded bg-rose-100 px-2 py-0.5 text-rose-700 dark:bg-rose-900/40 dark:text-rose-200">ซ่อนแล้ว</span>@endif
                    </div>

                    @switch($m->type)
                        @case('image')
                            @php $url = $mediaUrl($m); @endphp
                            @if($url)
                                <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"><img src="{{ $url }}" alt="รูปในแชท" loading="lazy" class="max-h-64 rounded-lg"></a>
                            @else
                                <p class="text-sm italic text-gray-500 dark:text-gray-400">📷 รูปถูกลบตามระยะเวลาเก็บไฟล์แล้ว</p>
                            @endif
                            @if($m->body)<p class="mt-2 whitespace-pre-line text-sm text-gray-800 dark:text-gray-100">{{ $m->body }}</p>@endif
                            @break
                        @case('voice')
                            @php $url = $mediaUrl($m); @endphp
                            <p class="mb-1 text-xs text-gray-500 dark:text-gray-400">🎤 ข้อความเสียง {{ round(((int) $m->media_duration_ms) / 1000) }} วินาที</p>
                            @if($url)
                                <audio controls preload="none" src="{{ $url }}" class="w-full max-w-sm"></audio>
                            @else
                                <p class="text-sm italic text-gray-500 dark:text-gray-400">ไฟล์เสียงถูกลบตามระยะเวลาเก็บไฟล์แล้ว</p>
                            @endif
                            @break
                        @case('location')
                            <a href="https://www.google.com/maps/search/?api=1&query={{ $m->latitude }},{{ $m->longitude }}" target="_blank" rel="noopener noreferrer"
                               class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400">📍 {{ $m->latitude }}, {{ $m->longitude }}</a>
                            @if($m->body)<p class="mt-1 text-sm text-gray-800 dark:text-gray-100">{{ $m->body }}</p>@endif
                            @break
                        @default
                            <p class="whitespace-pre-line text-sm {{ $isCall || $isSystem ? 'italic text-gray-600 dark:text-gray-300' : 'text-gray-800 dark:text-gray-100' }}">{{ $isCall ? '📞 ' : '' }}{{ $m->body }}</p>
                    @endswitch
                </div>
            @empty
                <div class="rounded-xl bg-white p-10 text-center text-gray-500 shadow dark:bg-gray-800 dark:text-gray-400">ยังไม่มีข้อความในห้องนี้</div>
            @endforelse

            @if($messages)
                <div>{{ $messages->links() }}</div>
            @endif
        </div>

        {{-- บันทึกการโทร --}}
        <div>
            <div class="rounded-xl bg-white p-4 shadow ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
                <h2 class="mb-3 font-semibold text-gray-900 dark:text-white">📞 สายโทร (ล่าสุด 50 สาย)</h2>
                <div class="space-y-3">
                    @forelse($calls as $call)
                        <div class="border-b border-gray-100 pb-2 text-sm last:border-0 dark:border-gray-700">
                            <p class="text-gray-900 dark:text-white">{{ $roleLabel($call->caller_role) }} → {{ $roleLabel($call->callee_role) }}</p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                {{ $callStatus[$call->status] ?? $call->status }}
                                @if($call->duration_seconds > 0) · {{ intdiv($call->duration_seconds, 60) }}:{{ str_pad((string) ($call->duration_seconds % 60), 2, '0', STR_PAD_LEFT) }} นาที @endif
                                · {{ $call->created_at?->format('d/m H:i') }}
                                @if($call->end_reason) · {{ $call->end_reason }} @endif
                            </p>
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">ยังไม่มีการโทร</p>
                    @endforelse
                </div>
                <p class="mt-3 text-xs text-gray-400 dark:text-gray-500">ระบบไม่บันทึกเสียงสนทนา</p>
            </div>
        </div>
    </div>
</div>
@endsection
