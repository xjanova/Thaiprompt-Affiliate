{{--
 | ไรเดอร์รอตรวจสอบ (admin.riders.pending) — โต๊ะอนุมัติ
 | ตัวแปรจาก Admin\RiderController@pending:
 |   $riders (paginator, เก่าสุดก่อน), $documentsByRider[rider_id]{documents[{type,label,uploaded,required,url}], missing[], complete}, $pendingCount, $waitingCount, $pageTitle
 | เอกสารเปิดผ่าน admin.riders.document เท่านั้น (private disk) โหลดรูปเฉพาะรายการที่เปิดดู · อนุมัติ/ปฏิเสธ = ฟอร์ม POST ผ่านโมดัลยืนยัน
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ไรเดอร์รอตรวจสอบ')

@section('content')
@include('admin.riders.partials.v4-kit')
@include('admin.riders.partials.doc-viewer')

<x-royal.page-header title="ใบสมัครรออนุมัติ" icon="fa-motorcycle" sub="ตรวจใบขับขี่ รูปรถหน้าและหลัง พ.ร.บ. และหน้าเล่มหรือป้ายภาษี ก่อนอนุมัติ (บัตรประชาชนดูจาก KYC) — เรียงจากสมัครก่อนไปหลัง" :back="route('admin.riders.index')" />

<div class="space-y-4 md:space-y-5" x-data="{}">
    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format($pendingCount), 'unit' => 'รายการ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'รอเกิน 2 วัน', 'value' => number_format($waitingCount), 'unit' => 'รายการ', 'icon' => 'fa-hourglass-end', 'tone' => $waitingCount ? 'danger' : 'success'],
    ]" />

    @if($riders->isEmpty())
        <section class="tr-card tr-card p-5">
            <x-royal.toolbar :action="route('admin.riders.pending')" search="search" placeholder="ค้นหาชื่อ หรือเบอร์โทร" />
            <x-royal.empty icon="fa-circle-check" :title="request('search') ? 'ไม่พบใบสมัครตามคำค้น' : 'ไม่มีใบสมัครรอตรวจ'" text="ใบสมัครทั้งหมดได้รับการตรวจเรียบร้อยแล้ว">
                <a href="{{ route('admin.riders.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายชื่อไรเดอร์</a>
            </x-royal.empty>
        </section>
    @else
    <x-royal.desk :ids="$riders->pluck('id')" title="ตรวจใบสมัคร" icon="fa-motorcycle">
        <section class="tr-card tr-card p-5">
            <x-royal.toolbar :action="route('admin.riders.pending')" search="search" placeholder="ค้นหาชื่อ หรือเบอร์โทร" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้สมัคร</th><th>ยานพาหนะ</th><th>เอกสาร</th><th>สมัครเมื่อ</th></tr></thead>
                    <tbody>
                        @foreach($riders as $rider)
                            @php
                                $docInfo = $documentsByRider[$rider->id] ?? ['documents' => [], 'missing' => [], 'complete' => false];
                                $waitingDays = $rider->created_at ? (int) $rider->created_at->diffInDays(now()) : 0;
                            @endphp
                            <tr data-row="{{ $rider->id }}">
                                <td data-label="ผู้สมัคร"><span><button type="button" class="tr-rowlink" data-open="{{ $rider->id }}">{{ $rider->full_name ?: 'ไม่ระบุชื่อ' }}</button><span class="sub tr-num">{{ $rider->phone }} · #{{ $rider->id }}</span></span></td>
                                <td data-label="ยานพาหนะ"><span>{{ $rider->vehicle_type_text }}<span class="sub">{{ $rider->vehicle_plate }}</span></span></td>
                                <td data-label="เอกสาร">
                                    @if($docInfo['complete'])<x-royal.status tone="success" icon="fa-circle-check" label="ครบ" />
                                    @else<x-royal.status tone="danger" icon="fa-triangle-exclamation" :label="'ขาด '.count($docInfo['missing'])" />@endif
                                </td>
                                <td data-label="สมัครเมื่อ" class="whitespace-nowrap">
                                    <span>{{ $rider->created_at?->format('d/m/Y') }}<span class="sub {{ $waitingDays >= 2 ? '!text-tr-danger' : '' }}">{{ $waitingDays >= 2 ? 'รอ '.$waitingDays.' วัน' : $rider->created_at?->format('H:i').' น.' }}</span></span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $riders->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($riders as $rider)
                @php
                    $docInfo = $documentsByRider[$rider->id] ?? ['documents' => [], 'missing' => [], 'complete' => false];
                    $viewerItems = collect($docInfo['documents'])
                        ->filter(fn ($d) => ! empty($d['url']))
                        ->map(fn ($d) => ['label' => $d['label'], 'url' => $d['url']])
                        ->values()
                        ->all();
                    $waitingDays = $rider->created_at ? (int) $rider->created_at->diffInDays(now()) : 0;
                @endphp
                <div data-detail="{{ $rider->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <b class="text-base">{{ $rider->full_name }}</b>
                                <div class="tr-hint"><a href="tel:{{ $rider->phone }}" class="tr-link">{{ $rider->phone }}</a> · #{{ $rider->id }}</div>
                            </div>
                            <x-royal.status value="pending" label="รออนุมัติ" />
                        </div>

                        @if($waitingDays >= 2)
                            <x-royal.alert tone="warning">รอตรวจมาแล้ว {{ $waitingDays }} วัน</x-royal.alert>
                        @endif
                        @if(! $docInfo['complete'])
                            <x-royal.alert tone="danger" :title="'ยังขาด '.count($docInfo['missing']).' รายการ'">ยังขาด: {{ app(\App\Services\RiderAccountService::class)->documentLabels($docInfo['missing']) }}</x-royal.alert>
                        @endif

                        {{-- เอกสาร: โหลดรูปเฉพาะรายการที่เปิดอยู่ (ข้อมูลอ่อนไหว) --}}
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <b><i class="fas fa-folder-open text-tr-gold-ink" aria-hidden="true"></i> เอกสาร</b>
                                @if($docInfo['complete'])<x-royal.status tone="success" icon="fa-circle-check" label="ครบตามที่ต้องใช้" />@endif
                            </div>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach($docInfo['documents'] as $doc)
                                    @if($doc['url'])
                                        @php $docIndex = (int) collect($viewerItems)->search(fn ($d) => $d['url'] === $doc['url']); @endphp
                                        <button type="button" title="{{ $doc['label'] }}" class="min-w-0 text-center cursor-zoom-in"
                                                @click="$dispatch('w1-doc', @js(['items' => $viewerItems, 'index' => $docIndex]))">
                                            <span class="block aspect-square overflow-hidden rounded-lg border border-tr-border bg-tr-sunken">
                                                <template x-if="open === '{{ $rider->id }}'"><img src="{{ $doc['url'] }}" alt="{{ $doc['label'] }}" class="w-full h-full object-cover"></template>
                                            </span>
                                            <span class="block tr-hint">{{ $doc['label'] }}</span>
                                        </button>
                                    @else
                                        <div title="{{ $doc['label'] }}" class="min-w-0 text-center">
                                            <span class="flex aspect-square items-center justify-center rounded-lg border border-dashed border-tr-border {{ $doc['required'] ? 'text-tr-danger' : 'text-tr-muted' }}"><i class="fas {{ $doc['required'] ? 'fa-circle-exclamation' : 'fa-minus' }}" aria-hidden="true"></i></span>
                                            <span class="block tr-hint">{{ $doc['label'] }}{{ $doc['required'] ? ' (บังคับ)' : '' }}</span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>

                        <dl class="tr-dl">
                            <div><dt>เลขบัตร</dt><dd class="tr-num">{{ app(\App\Services\RiderAccountService::class)->maskIdCard($rider->id_card_number) ?? '-' }}</dd></div>
                            <div><dt>ยานพาหนะ</dt><dd>{{ $rider->vehicle_type_text }}@if($rider->vehicle_plate) · {{ $rider->vehicle_plate }}@endif @if($engineText = \App\Services\Rider\VehicleSpec::engineText(\App\Services\Rider\VehicleSpec::fromRider($rider)))<br>{{ $engineText }}@endif</dd></div>
                            <div><dt>พื้นที่</dt><dd>{{ collect([$rider->district, $rider->province])->filter()->implode(', ') ?: '-' }}</dd></div>
                            <div><dt>สมัครเมื่อ</dt><dd>{{ $rider->created_at?->thaidate('j M Y H:i') }}</dd></div>
                        </dl>
                        <a href="{{ route('admin.riders.show', $rider) }}" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้ารายละเอียดเต็ม</a>
                    </div>
                    <div class="tr-desk-f">
                        <button type="button" class="tr-btn tr-btn-danger-outline"
                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.reject', $rider), 'title' => 'ปฏิเสธใบสมัคร '.$rider->full_name, 'message' => 'ไรเดอร์จะเห็นเหตุผลในแอป และแก้ไขแล้วส่งใหม่ได้', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ไม่อนุมัติ', 'placeholder' => 'เช่น รูปใบขับขี่ไม่ชัด กรุณาถ่ายใหม่ให้เห็นเลขครบ', 'confirm' => 'ปฏิเสธ', 'tone' => 'bad', 'icon' => 'fa-circle-xmark']))">
                            <i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ
                        </button>
                        <button type="button" class="tr-btn tr-btn-success" @if(! $docInfo['complete']) disabled title="ยังขาดเอกสารที่บังคับ" @endif
                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.approve', $rider), 'title' => 'อนุมัติ '.$rider->full_name, 'message' => 'ตรวจเอกสารครบแล้ว ไรเดอร์จะเริ่มรับงานได้หลังเปิดรับงานในแอป', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                            <i class="fas fa-check" aria-hidden="true"></i> อนุมัติ
                        </button>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
