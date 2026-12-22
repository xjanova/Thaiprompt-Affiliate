@extends('layouts.admin-royal')

@section('title', 'ตั้งค่าการจ่ายเงิน')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ตั้งค่าการจ่ายเงิน" icon="fa-gear" sub="Payout Settings: ตั้งค่าการจ่ายเงินสำหรับแต่ละประเภทรายได้" :back="route('admin.platform-revenue.index')" />

    @if($settings->isEmpty())
        <section class="tr-card"><x-royal.empty title="ยังไม่มีการตั้งค่าการจ่ายเงิน" icon="fa-gear" /></section>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 2xl:grid-cols-3 gap-4">
        @foreach($settings as $setting)
            @php($trName = $setting->name ?: (['seller' => 'ผู้ขาย', 'mlm' => 'คอมมิชชันสายงาน', 'service' => 'ผู้ให้บริการ'][$setting->payout_type] ?? $setting->payout_type))
            <x-royal.card :title="$trName" :icon="['seller' => 'fa-store', 'mlm' => 'fa-sitemap', 'service' => 'fa-bell-concierge'][$setting->payout_type] ?? 'fa-money-bill-transfer'">
                <form method="POST" action="{{ route('admin.platform-revenue.payouts.settings.update', $setting) }}" data-once>
                    @csrf
                    @method('PUT')
                    <label class="tr-option mb-4">
                        {{-- ส่ง 0 ไปด้วย ไม่งั้นติ๊กออกแล้วค่าเดิมยังเป็นเปิด --}}
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" @checked($setting->is_active) class="tr-switch">
                        <span>เปิดใช้งาน</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="tr-label" for="mode-{{ $setting->id }}">โหมดการจ่าย</label>
                            <select id="mode-{{ $setting->id }}" name="payout_mode" class="tr-select">
                                <option value="manual" @selected($setting->payout_mode === 'manual')>Manual (รออนุมัติ)</option>
                                <option value="auto_schedule" @selected($setting->payout_mode === 'auto_schedule')>Auto Schedule</option>
                                <option value="realtime" @selected($setting->payout_mode === 'realtime')>Realtime</option>
                                <option value="hybrid" @selected($setting->payout_mode === 'hybrid')>Hybrid</option>
                            </select>
                        </div>
                        <div>
                            <label class="tr-label" for="approve-{{ $setting->id }}">ต้องอนุมัติ</label>
                            <select id="approve-{{ $setting->id }}" name="requires_approval" class="tr-select">
                                <option value="1" @selected($setting->requires_approval)>ใช่</option>
                                <option value="0" @selected(! $setting->requires_approval)>ไม่</option>
                            </select>
                        </div>
                        <div>
                            <label class="tr-label" for="min-{{ $setting->id }}">ยอดขั้นต่ำ (บาท)</label>
                            <input id="min-{{ $setting->id }}" type="number" name="min_payout" value="{{ $setting->min_payout }}" step="0.01" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="max-{{ $setting->id }}">ยอดสูงสุด (บาท)</label>
                            <input id="max-{{ $setting->id }}" type="number" name="max_payout" value="{{ $setting->max_payout }}" step="0.01" class="tr-input" placeholder="ไม่จำกัด">
                        </div>
                        <div>
                            <label class="tr-label" for="ffix-{{ $setting->id }}">ค่าธรรมเนียมคงที่ (บาท)</label>
                            <input id="ffix-{{ $setting->id }}" type="number" name="fee_fixed" value="{{ $setting->fee_fixed }}" step="0.01" class="tr-input">
                        </div>
                        <div>
                            <label class="tr-label" for="fpct-{{ $setting->id }}">ค่าธรรมเนียม (%)</label>
                            <input id="fpct-{{ $setting->id }}" type="number" name="fee_percentage" value="{{ $setting->fee_percentage }}" step="0.01" max="100" class="tr-input">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="tr-label" for="hold-{{ $setting->id }}">ระยะพักเงิน (วัน)</label>
                            <input id="hold-{{ $setting->id }}" type="number" name="holding_days" value="{{ $setting->holding_days }}" min="0" class="tr-input">
                            <p class="tr-help">จำนวนวันที่ต้องรอก่อนถอนได้</p>
                        </div>
                    </div>
                    <div class="mt-4 flex justify-end">
                        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i>บันทึก</button>
                    </div>
                </form>
            </x-royal.card>
        @endforeach
    </div>
</div>
@endsection
