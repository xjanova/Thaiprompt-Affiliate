@extends('layouts.admin-royal')

@section('title', 'จัดการแผนผ่อนชำระ')

@php
    // สถานะแผน → โทนสีป้าย
    $tones = ['pending' => 'warning', 'active' => 'info', 'completed' => 'success', 'overdue' => 'danger', 'defaulted' => 'danger', 'cancelled' => 'neutral'];
    $icons = ['pending' => 'fa-clock', 'active' => 'fa-spinner', 'completed' => 'fa-circle-check', 'overdue' => 'fa-triangle-exclamation', 'defaulted' => 'fa-triangle-exclamation', 'cancelled' => 'fa-ban'];
    $hasFilter = request()->filled('search') || request()->filled('status');
@endphp

@section('content')
<x-royal.page-header title="จัดการแผนผ่อนชำระ" icon="fa-calendar-days" sub="ติดตามและจัดการแผนผ่อนชำระของลูกค้าทั้งหมดในระบบ" />

<div class="space-y-5">
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="แผนทั้งหมด" :value="number_format($stats['total'])" icon="fa-clipboard-list" />
        <x-royal.kpi label="กำลังดำเนินการ" :value="number_format($stats['active'])" icon="fa-spinner" tone="info" :href="route('admin.installment-plans.index', ['status' => 'active'])" />
        <x-royal.kpi label="ค้างชำระ" :value="number_format($stats['overdue'])" icon="fa-triangle-exclamation" tone="danger" :href="route('admin.installment-plans.index', ['status' => 'overdue'])" />
        <x-royal.kpi label="ชำระครบ" :value="number_format($stats['completed'])" icon="fa-circle-check" tone="success" :href="route('admin.installment-plans.index', ['status' => 'completed'])" />
    </div>

    <div class="tr-card">
        <form method="GET" action="{{ route('admin.installment-plans.index') }}" class="tr-filter md:grid-cols-[1fr_16rem_auto]">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="text" name="search" value="{{ request('search') }}" placeholder="เลขแผน, ชื่อลูกค้า, อีเมล..." class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" onchange="this.form.submit()" class="tr-select">
                    <option value="">ทุกสถานะ</option>
                    <option value="pending" @selected(request('status') === 'pending')>รอชำระเงินดาวน์</option>
                    <option value="active" @selected(request('status') === 'active')>กำลังผ่อนชำระ</option>
                    <option value="overdue" @selected(request('status') === 'overdue')>ค้างชำระ</option>
                    <option value="completed" @selected(request('status') === 'completed')>ชำระครบแล้ว</option>
                    <option value="cancelled" @selected(request('status') === 'cancelled')>ยกเลิก</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                @if($hasFilter)
                    <a href="{{ route('admin.installment-plans.index') }}" class="tr-btn">ล้าง</a>
                @endif
            </div>
        </form>
    </div>

    <x-royal.card title="รายการแผน" icon="fa-list" flush>
        @if($plans->count() > 0)
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr>
                            <th>เลขแผน</th>
                            <th>ลูกค้า</th>
                            <th>สถานะ</th>
                            <th class="num">ยอดรวม</th>
                            <th class="num">งวด</th>
                            <th>ความคืบหน้า</th>
                            <th>ชำระถัดไป</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($plans as $plan)
                            <tr>
                                <td data-label="เลขแผน"><div>
                                    <a href="{{ route('admin.installment-plans.show', $plan->id) }}" class="tr-link">{{ $plan->plan_number }}</a>
                                    <span class="sub">{{ $plan->created_at->format('d/m/Y') }}</span>
                                </div></td>
                                <td data-label="ลูกค้า"><div>
                                    {{ $plan->user?->name ?? 'ไม่พบผู้ใช้' }}
                                    <span class="sub">{{ $plan->user?->email }}</span>
                                </div></td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tones[$plan->status] ?? 'neutral'" :icon="$icons[$plan->status] ?? 'fa-circle'" :label="$plan->status_label" /></td>
                                <td data-label="ยอดรวม" class="num"><div>
                                    ฿{{ number_format($plan->total_amount, 2) }}
                                    <span class="sub">ชำระแล้ว ฿{{ number_format($plan->total_paid, 2) }}</span>
                                </div></td>
                                <td data-label="งวด" class="num">{{ $plan->paid_installments }}/{{ $plan->total_installments }}</td>
                                <td data-label="ความคืบหน้า">
                                    <div class="flex items-center gap-2" style="min-width:120px;">
                                        <div class="flex-1 h-2 rounded-full overflow-hidden bg-tr-sunken"><div class="h-full bg-tr-gold" style="width: {{ min($plan->progress_percentage, 100) }}%"></div></div>
                                        <span class="tr-num tr-hint">{{ number_format($plan->progress_percentage, 0) }}%</span>
                                    </div>
                                </td>
                                <td data-label="ชำระถัดไป"><div>
                                    @if($plan->next_payment_date && $plan->status !== 'completed')
                                        {{ $plan->next_payment_date->format('d/m/Y') }}
                                        @if($plan->next_payment_date->isPast())
                                            <span class="sub text-tr-danger">เลยกำหนด</span>
                                        @else
                                            <span class="sub">{{ $plan->next_payment_date->diffForHumans() }}</span>
                                        @endif
                                    @else
                                        -
                                    @endif
                                </div></td>
                                <td data-label="จัดการ" class="act">
                                    <a href="{{ route('admin.installment-plans.show', $plan->id) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    @if($plan->order)
                                        <a href="{{ route('admin.ecommerce.orders.show', $plan->order->id) }}" class="tr-btn tr-btn-sm" title="ดูคำสั่งซื้อ" aria-label="ดูคำสั่งซื้อ"><i class="fas fa-cart-shopping" aria-hidden="true"></i></a>
                                    @endif
                                    @if($plan->status !== 'cancelled' && $plan->status !== 'completed')
                                        <form action="{{ route('admin.installment-plans.cancel', $plan->id) }}" method="POST" class="inline"
                                              data-confirm="คุณแน่ใจหรือไม่ว่าต้องการยกเลิกแผนนี้?" data-confirm-title="ยกเลิกแผนผ่อนชำระ" data-confirm-ok="ยกเลิกแผน" data-confirm-tone="danger">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ยกเลิกแผน" aria-label="ยกเลิกแผน"><i class="fas fa-ban" aria-hidden="true"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty title="ไม่พบแผนผ่อนชำระ" icon="fa-file-lines" :text="$hasFilter ? 'ไม่มีแผนที่ตรงกับเงื่อนไข ลองเปลี่ยนคำค้นหรือสถานะ' : 'ยังไม่มีแผนผ่อนชำระในระบบ'">
                @if($hasFilter)
                    <a href="{{ route('admin.installment-plans.index') }}" class="tr-btn">ล้างตัวกรอง</a>
                @endif
            </x-royal.empty>
        @endif
    </x-royal.card>

    {{ $plans->appends(request()->query())->links('components.royal.pagination') }}
</div>
@endsection
