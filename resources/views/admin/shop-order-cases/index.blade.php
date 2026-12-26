{{--
    แอดมิน: ร้านปฏิเสธ/ไม่รับออเดอร์ที่จ่ายเงินแล้ว (admin.shop-order-cases.index) — โต๊ะอนุมัติ
    ตัวแปร: cases (paginator), filters, counts (status => จำนวน), recentCounts (seller_user_id:source_type => จำนวน 90 วัน)
    การตัดสินทำในหน้ารายละเอียด
--}}
@extends('layouts.admin-royal')

@section('title', 'ร้านปฏิเสธ/ไม่รับออเดอร์')

@php
    $socKeep = array_filter(['kind' => $filters['kind'], 'shop_type' => $filters['shop_type'], 'q' => $filters['search']]);
    $socIcons = ['open' => 'fa-clock', 'waiting_reason' => 'fa-hourglass-half', 'accepted_reason' => 'fa-circle-check', 'warned' => 'fa-triangle-exclamation', 'penalized' => 'fa-star-half-stroke', 'voided' => 'fa-rotate-left'];
    $tabs = [];
    foreach ($socIcons as $socStatus => $socIcon) {
        $tabs[] = [
            'label' => \App\Models\ShopOrderCase::STATUSES[$socStatus], 'icon' => $socIcon,
            'href' => route('admin.shop-order-cases.index', $socKeep + ['status' => $socStatus]),
            'active' => $filters['status'] === $socStatus, 'count' => $counts[$socStatus] ?? 0, 'hot' => $socStatus === 'open',
        ];
    }
    $tabs[] = ['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => route('admin.shop-order-cases.index', $socKeep + ['status' => 'all']), 'active' => ! $filters['status'], 'count' => array_sum($counts)];
@endphp

@section('content')
<x-royal.page-header title="ร้านปฏิเสธ/ไม่รับออเดอร์" icon="fa-store-slash" sub="เฉพาะออเดอร์ที่ลูกค้าจ่ายเงินแล้ว ตรวจเหตุผลของร้าน แล้วเลือกว่าสมควร ตักเตือน หรือลดดาวร้าน" />

<div class="space-y-4 md:space-y-5">
    @if($cases->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะเรื่อง" :items="$tabs" />
            @include('admin.shop-order-cases._filters')
            <x-royal.empty icon="fa-circle-check" title="ไม่มีเรื่องในหมวดนี้" />
        </section>
        {{ $cases->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$cases->pluck('id')" title="สรุปเรื่อง" icon="fa-store-slash">
        <section class="tr-card">
            <x-royal.tabs label="สถานะเรื่อง" :items="$tabs" />
            @include('admin.shop-order-cases._filters')
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ออเดอร์</th><th>ร้าน</th><th>เหตุผล</th><th class="num">ยอดที่จ่าย</th><th class="num">ลูกค้ารอ</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($cases as $case)
                            <tr data-row="{{ $case->id }}">
                                <td data-label="ออเดอร์"><span><button type="button" class="tr-rowlink" data-open="{{ $case->id }}">#{{ $case->order_no }}</button><span class="sub">{{ $case->kindLabel() }} · {{ $case->created_at?->format('d/m/Y H:i') }}</span></span></td>
                                <td data-label="ร้าน" class="xl:min-w-36"><span>{{ $case->shopName() }}<span class="sub">{{ $case->shopTypeLabel() }} · {{ $recentCounts[$case->seller_user_id.':'.$case->source_type] ?? 0 }} ครั้งใน 90 วัน</span></span></td>
                                <td data-label="เหตุผล" class="xl:min-w-40">{{ \Illuminate\Support\Str::limit($case->reasonLabel(), 60) }}</td>
                                <td data-label="ยอดที่จ่าย" class="num"><b>฿{{ number_format((float) $case->amount, 2) }}</b></td>
                                <td data-label="ลูกค้ารอ" class="num">{{ $case->waitedLabel() }}</td>
                                <td data-label="สถานะ">@include('admin.shop-order-cases._status', ['case' => $case])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $cases->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($cases as $case)
                <div data-detail="{{ $case->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <b class="tr-code">#{{ $case->order_no }}</b>
                            @include('admin.shop-order-cases._status', ['case' => $case])
                        </div>
                        <dl class="tr-dl">
                            <div><dt>ร้าน</dt><dd>{{ $case->shopName() }}<span class="block tr-hint">{{ $case->shopTypeLabel() }} · {{ $recentCounts[$case->seller_user_id.':'.$case->source_type] ?? 0 }} ครั้งใน 90 วัน</span></dd></div>
                            <div><dt>ลูกค้า</dt><dd>{{ $case->buyer?->name ?? '-' }}</dd></div>
                            <div><dt>เรื่อง</dt><dd>{{ $case->kindLabel() }}</dd></div>
                            <div><dt>ยอดที่จ่าย</dt><dd>฿{{ number_format((float) $case->amount, 2) }}</dd></div>
                            <div><dt>ลูกค้ารอ</dt><dd>{{ $case->waitedLabel() }}</dd></div>
                            @if($case->resolved_at)<div><dt>พิจารณาโดย</dt><dd>{{ $case->admin?->name ?? '-' }}<span class="block tr-hint">{{ $case->resolved_at->format('d/m/Y H:i') }}</span></dd></div>@endif
                        </dl>
                        <div class="rounded-lg bg-tr-sunken p-3">
                            <div class="tr-hint mb-1">เหตุผลของร้าน</div>
                            <p class="m-0 whitespace-pre-line break-words">{{ $case->reasonLabel() }}</p>
                        </div>
                    </div>
                    <div class="tr-desk-f">
                        <a href="{{ route('admin.shop-order-cases.show', $case) }}" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> {{ $case->status === 'open' ? 'ตรวจและตัดสิน' : 'ดูรายละเอียด' }}</a>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
