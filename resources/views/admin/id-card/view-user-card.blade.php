{{--
    บัตรจริงของผู้ใช้ (admin.id-card.view-user, ?type=rider = บัตรไรเดอร์) — ดู ดาวน์โหลด พิมพ์ และออก QR ใหม่
    ตัวแปร: $user, $rider|null, $type, $usable, $level, $card (ชุดข้อมูลของตัววาด), $fontsUrl
--}}
@extends('layouts.admin-royal')

@section('title', 'บัตรของ '.$card['data']['name'])

@php($isRider = $type === 'rider')

@section('content')
@include('admin.id-card.partials.assets')
<div class="space-y-4 md:space-y-5" x-data="tpIdCard({{ \Illuminate\Support\Js::from(['card' => $card, 'file' => 'thaiprompt-'.$type.'-card-'.$user->id]) }})">
    <x-royal.page-header :title="$card['spec']['label'].'ของ '.$card['data']['name']" icon="fa-id-card" :sub="$card['data']['code']" :back="$isRider ? route('admin.riders.show', $rider) : route('admin.users.show', $user)" class="!mb-0">
        @if($rider)
            <a href="{{ route('admin.id-card.view-user', ['user' => $user, 'type' => $isRider ? 'member' : 'rider']) }}" class="tr-btn"><i class="fas fa-right-left" aria-hidden="true"></i> ดู{{ $isRider ? 'บัตรสมาชิก' : 'บัตรไรเดอร์' }}</a>
        @endif
        <a href="{{ route('admin.id-card.designer', ['type' => $type, 'rank_level' => $isRider ? 0 : $level]) }}" class="tr-btn"><i class="fas fa-pen-ruler" aria-hidden="true"></i> ปรับแบบ</a>
    </x-royal.page-header>

    @unless($usable)
        <div class="tr-alert is-warning" role="status"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>บัตรนี้ใช้ไม่ได้อยู่ คนที่สแกน QR จะเห็นว่าบัตรไม่ผ่านการตรวจสอบ {{ $isRider ? '(ไรเดอร์ยังไม่อนุมัติหรือบัญชีถูกระงับ)' : '(บัญชีถูกระงับ)' }}</div></div>
    @endunless

    <section class="tr-card p-4 md:p-5">
        <div class="idc-user {{ $isRider ? 'is-tall' : '' }}">
            <canvas x-ref="front" role="img" aria-label="ด้านหน้าบัตร"></canvas>
            <canvas x-ref="back" role="img" aria-label="ด้านหลังบัตร"></canvas>
        </div>
        <p class="tr-hint text-center" x-show="drawError" x-cloak role="alert">แสดงบัตรไม่สำเร็จ รีเฟรชหน้าแล้วลองใหม่</p>
        <div class="flex flex-wrap justify-center gap-2 mt-5">
            @foreach([['front', 'exportImage', 'รูปหน้าบัตร', 'fa-image'], ['back', 'exportImage', 'รูปหลังบัตร', 'fa-image'], ['fold', 'exportPdf', 'พิมพ์เอง A4 พับครึ่ง', 'fa-print'], ['single', 'exportPdf', 'ไฟล์ส่งร้านพิมพ์บัตร', 'fa-file-pdf']] as [$key, $fn, $label, $icon])
                <button type="button" class="tr-btn" @click="{{ $fn }}('{{ $key }}')" :disabled="busy !== ''"><i class="fas" :class="busy === '{{ $key }}' ? 'fa-spinner fa-spin' : '{{ $icon }}'" aria-hidden="true"></i> {{ $label }}</button>
            @endforeach
        </div>
    </section>

    <x-royal.card title="บัตรหายหรือถูกนำไปใช้ผิด" icon="fa-rotate">
        <p class="mt-0">ออก QR ใหม่แล้ว บัตรที่พิมพ์หรือบันทึกไว้ก่อนหน้านี้จะสแกนไม่ผ่านทันที เจ้าของบัตรต้องดาวน์โหลดหรือพิมพ์ใบใหม่</p>
        <form method="POST" action="{{ route('admin.id-card.reissue', $user) }}" data-confirm="บัตรใบเดิมของ {{ $card['data']['name'] }} จะใช้ไม่ได้ทันที และย้อนกลับไม่ได้" data-confirm-title="ออก QR ใหม่" data-confirm-ok="ออก QR ใหม่" data-confirm-tone="danger">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-rotate" aria-hidden="true"></i> ออก QR ใหม่</button>
        </form>
    </x-royal.card>

    {{-- มือถือ/แท็บเล็ต: ไฟล์เสร็จแล้วต้องแตะอีกครั้งเพื่อบันทึกหรือแชร์ --}}
    <div class="fixed inset-0 z-50 grid place-items-center p-4 bg-black/60" x-show="ready" x-cloak role="dialog" aria-modal="true" aria-label="ไฟล์พร้อมแล้ว" @click.self="ready = null" @keydown.escape.window="ready = null">
        <div class="tr-card p-5 w-full max-w-md space-y-3">
            <b x-text="ready ? ready.label + ' พร้อมแล้ว' : ''"></b>
            <img x-show="ready && ready.image" :src="ready ? ready.src : ''" alt="รูปบัตรที่สร้างเสร็จแล้ว" class="w-full rounded-lg">
            <div class="flex flex-wrap gap-2">
                <button type="button" class="tr-btn tr-btn-primary" x-show="ready && ready.canShare" @click="readyShare()">แชร์หรือบันทึก</button>
                <button type="button" class="tr-btn" @click="readySave()">ดาวน์โหลด</button>
                <button type="button" class="tr-btn" @click="ready = null">ปิด</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
    <script src="{{ asset('theme-nova/member/id-card-page.js') }}?v={{ filemtime(public_path('theme-nova/member/id-card-page.js')) }}"></script>
@endpush
