{{--
    หน้าแอดมิน "ประวัติส่วนแบ่ง GP" (ธีม V4) — admin.pricing.gp-split.payouts

    ตัวแปรจาก Admin\GpSplitSettingsController::payouts():
      $filters       {source, order, user, role, status, from, to} (สตริง · ว่าง = ไม่กรอง)
      $payouts       GpSplitPayout จาก GpPayoutLedger (ทุกแหล่ง · paginate 50 · withQueryString) โหลด order / foodOrder + user (รวมที่ถูกลบ)
      $sourceLabels  [source => ชื่อไทย] (shop = ร้านค้า, food = อาหาร, trip = ค่าเที่ยวไรเดอร์, errand = ค่าหิ้ว)
      $sum           ยอดรวมตามตัวกรอง (ไม่รวมแถวที่ดึงคืนแล้ว)
      $roleLabels    [role => ชื่อไทย]
      $statusLabels  [status => ชื่อไทย]
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'ประวัติส่วนแบ่ง GP')

@php
    $orderRoute = \Illuminate\Support\Facades\Route::has('admin.ecommerce.orders.show');
    $memberRoute = \Illuminate\Support\Facades\Route::has('admin.mlm.members.show');
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== '')->isNotEmpty();
@endphp

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ประวัติส่วนแบ่ง GP" icon="fa-list" sub="ทุกก้อนที่ระบบแบ่งจาก GP ค่าเที่ยวไรเดอร์ และค่าหิ้วของงานที่ส่งสำเร็จ — แพลตฟอร์ม / CEO / คีย์แมน / ค่าบริหารสายงาน / กระเป๋ากลาง" :back="route('admin.pricing.gp-split')">
        <a href="{{ route('admin.pricing.gp-split.payouts', array_merge(array_filter($filters, fn ($v) => $v !== ''), ['export' => 'csv'])) }}" class="tr-btn">
            <i class="fas fa-file-csv" aria-hidden="true"></i> ส่งออก CSV (ตามตัวกรอง)
        </a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => $hasFilter ? 'รายการตามตัวกรอง' : 'รายการทั้งหมด', 'value' => number_format($payouts->total()), 'unit' => 'รายการ', 'icon' => 'fa-list'],
        ['label' => 'ยอดรวม (ไม่รวมที่ดึงคืน)', 'value' => '฿'.number_format($sum, 2), 'icon' => 'fa-sack-dollar', 'tone' => 'success'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.pricing.gp-split.payouts')" search="user" placeholder="ผู้รับ (ไอดี/ชื่อ/อีเมล/เบอร์)">
            <input type="text" name="order" maxlength="64" value="{{ $filters['order'] }}" class="tr-input" placeholder="ออเดอร์ (ไอดี/เลข)" aria-label="ออเดอร์ (ไอดี/เลขออเดอร์)">
            <select name="source" class="tr-select" aria-label="ที่มา">
                <option value="">ทุกที่มา</option>
                @foreach($sourceLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['source'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="role" class="tr-select" aria-label="ส่วน">
                <option value="">ทุกส่วน</option>
                @foreach($roleLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['role'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <input type="date" name="from" value="{{ $filters['from'] }}" class="tr-input" aria-label="ตั้งแต่วันที่" title="ตั้งแต่วันที่">
            <input type="date" name="to" value="{{ $filters['to'] }}" class="tr-input" aria-label="ถึงวันที่" title="ถึงวันที่">
        </x-royal.toolbar>

        @if($payouts->isEmpty())
            <x-royal.empty :title="$hasFilter ? 'ไม่พบรายการตามตัวกรอง' : 'ยังไม่มีรายการที่แบ่ง'" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>วันที่</th><th>ออเดอร์</th><th>ส่วน</th><th>ผู้รับ</th><th class="num">ยอดที่นำมาแบ่ง</th><th class="num">จำนวนเงิน</th><th>สถานะ</th><th>หมายเหตุ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($payouts as $row)
                            <tr>
                                <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $row->created_at?->format('d/m/Y') }}<span class="sub">{{ $row->created_at?->format('H:i') }} น.</span></span></td>
                                <td data-label="ออเดอร์">
                                    @if($row->order_id && $row->order && $orderRoute)
                                        <a href="{{ route('admin.ecommerce.orders.show', $row->order_id) }}" class="tr-link">#{{ $row->order->order_number ?? $row->order_id }}</a>
                                    @elseif($row->displayOrderNumber())
                                        #{{ $row->displayOrderNumber() }}
                                    @else
                                        <span class="tr-hint">ออเดอร์ถูกลบ</span>
                                    @endif
                                    <span class="sub">{{ $sourceLabels[$row->source] ?? $row->source }}</span>
                                </td>
                                <td data-label="ส่วน">{{ $row->roleLabel() }}</td>
                                <td data-label="ผู้รับ">
                                    @if($row->user_id)
                                        @if($row->mlm_member_id && $memberRoute)
                                            <a href="{{ route('admin.mlm.members.show', $row->mlm_member_id) }}" class="tr-link">#{{ $row->user_id }} {{ $row->user?->name }}</a>
                                        @else
                                            #{{ $row->user_id }} {{ $row->user?->name }}
                                        @endif
                                        @if($row->user?->trashed()) <span class="text-tr-danger">(ถูกลบ)</span> @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="ยอดที่นำมาแบ่ง" class="num">฿{{ number_format((float) $row->gp_amount, 2) }}</td>
                                <td data-label="จำนวนเงิน" class="num"><b>฿{{ number_format((float) $row->amount, 2) }}</b></td>
                                <td data-label="สถานะ">{{ $statusLabels[$row->status] ?? $row->status }}</td>
                                <td data-label="หมายเหตุ" class="tr-hint max-w-[280px]" style="overflow-wrap:anywhere">{{ $row->note }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{ $payouts->links('components.royal.pagination') }}
</div>
@endsection
