{{--
    แอดมิน: เสียงสายที่บันทึกไว้เป็นหลักฐาน (admin.order-chat.recordings)
    ตัวแปร: calls (paginator ของ OrderCall + recordings), names (user_id => name), listens (call_id => แถวคนฟัง), q, days, recordingOn
--}}
@extends('layouts.admin-royal')

@section('title', 'เสียงสายที่บันทึก')

@section('content')
@php $roleLabel = fn (?string $role) => $role && \App\Services\Moderation\PartyCatalog::isRole($role) ? \App\Services\Moderation\PartyCatalog::roleLabel($role) : 'ระบบ'; @endphp
<x-royal.page-header title="เสียงสายที่บันทึก" icon="fa-headphones" :back="route('admin.order-chat.settings')"
    :sub="'ใช้ตรวจสอบเมื่อมีข้อพิพาท เก็บไว้ '.$days.' วันแล้วลบอัตโนมัติ ทุกครั้งที่เปิดฟังระบบจดชื่อคนฟังไว้'" />

<div class="space-y-4">
    @unless($recordingOn)
        <x-royal.alert tone="warning" title="ตอนนี้ไม่ได้บันทึกเสียงสายใหม่">
            <span class="tr-hint">ดูสวิตช์และสถานะ R2 ได้ที่หน้าตั้งค่าแชท &amp; โทร</span>
        </x-royal.alert>
    @endunless

    <form method="GET" class="flex flex-col gap-2 sm:flex-row">
        <label for="q" class="sr-only">ค้นหาสาย</label>
        <input id="q" type="search" name="q" value="{{ $q }}" placeholder="ชื่อคู่สาย หรือเลขสาย" class="tr-input sm:max-w-sm">
        <button type="submit" class="tr-btn"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
    </form>

    @forelse($calls as $call)
        <section class="tr-card p-4">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <p class="font-semibold text-tr-ink">
                    {{ $names[$call->caller_user_id] ?? '#'.$call->caller_user_id }} ({{ $roleLabel($call->caller_role) }})
                    → {{ $names[$call->callee_user_id] ?? '#'.$call->callee_user_id }} ({{ $roleLabel($call->callee_role) }})
                </p>
                <p class="text-xs text-tr-muted">สาย #{{ $call->id }} · {{ $call->created_at?->format('d/m/Y H:i') }} · {{ intdiv($call->duration_seconds, 60) }}:{{ str_pad((string) ($call->duration_seconds % 60), 2, '0', STR_PAD_LEFT) }} นาที</p>
            </div>
            @if($call->conversation && in_array($call->conversation->order_type, ['shop', 'fresh-market', 'service'], true))
                <a href="{{ route('admin.order-chat.thread', [$call->conversation->order_type, $call->conversation->order_id]) }}" class="tr-link text-sm">เปิดแชทของออเดอร์นี้</a>
            @else
                <p class="text-sm text-tr-muted">โทรสอบถามร้าน ยังไม่มีออเดอร์</p>
            @endif
            @include('admin.order-chat._call-audio', ['call' => $call])
            @if($listens->has($call->id))
                <p class="mt-3 text-xs text-tr-muted">เคยเปิดฟัง: {{ $listens[$call->id]->take(5)->map(fn ($l) => ($l->name ?? 'บัญชีที่ลบแล้ว').' '.\Illuminate\Support\Carbon::parse($l->listened_at)->format('d/m H:i'))->implode(' · ') }}</p>
            @endif
        </section>
    @empty
        <x-royal.empty icon="fa-headphones" :title="$q !== '' ? 'ไม่พบสายที่ค้นหา' : 'ยังไม่มีเสียงสายที่บันทึก'" />
    @endforelse

    {{ $calls->links('components.royal.pagination') }}
</div>
@endsection
