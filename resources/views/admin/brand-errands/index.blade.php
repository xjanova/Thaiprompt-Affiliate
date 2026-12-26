{{--
 | ฝากซื้อร้านแบรนด์ (admin.brand-errands.index)
 | ตัวแปรจาก Admin\BrandErrandController@index: $errands, $enabled, $brands, $status, $q, $pageTitle
 | เปิด/ปิดและตั้งราคาอยู่ที่ admin.riders.settings กลุ่ม "ฝากซื้อจากสาขาแบรนด์"
 --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
@php
    $E = \App\Models\BrandErrand::class;
    // ข้อความในโมเดลเขียนถึงผู้ซื้อ หน้าแอดมินจึงเปลี่ยนคำเรียก
    $adminText = fn (string $text) => str_replace('คุณ', 'ลูกค้า', $text);
    $tones = [
        $E::STATUS_SEARCHING => ['warning', 'fa-magnifying-glass'],
        $E::STATUS_ACCEPTED => ['info', 'fa-motorcycle'],
        $E::STATUS_PRICED => ['warning', 'fa-tag'],
        $E::STATUS_BUYING => ['info', 'fa-bag-shopping'],
        $E::STATUS_DELIVERING => ['info', 'fa-truck-fast'],
        $E::STATUS_REVIEW => ['danger', 'fa-scale-balanced'],
        $E::STATUS_COMPLETED => ['success', 'fa-circle-check'],
        $E::STATUS_CANCELLED => ['neutral', 'fa-ban'],
    ];
    $hasFilter = $status !== null || $q !== '';
@endphp
<x-royal.page-header :title="$pageTitle" icon="fa-bag-shopping" sub="รายการฝากซื้อ และตัดสินงานที่ส่งไม่สำเร็จ">
    <a href="{{ route('admin.riders.settings') }}" class="tr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> เปิดปิดและตั้งราคา</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.alert :tone="$enabled ? 'success' : 'warning'">{{ $enabled ? 'บริการเปิดอยู่ ลูกค้าสั่งฝากซื้อได้' : 'บริการปิดอยู่ ลูกค้าเห็นแค่ตำแหน่งสาขา' }}</x-royal.alert>

    <section class="tr-card p-4 space-y-3" aria-labelledby="be-brands">
        <div>
            <h2 id="be-brands" class="font-semibold">แบรนด์ที่แสดง</h2>
            <p class="text-xs text-tr-muted mt-1">เจ้าของแบรนด์ขอให้เอาออก กดเอาออกได้ทันที</p>
        </div>
        <div class="divide-y divide-tr-line">
            @foreach($brands as $brand)
                <div class="py-3 space-y-2">
                <form method="POST" action="{{ route('admin.brand-errands.brand', $brand) }}" class="flex items-center justify-between gap-2"
                      @if($brand->is_active) data-confirm="ลูกค้าจะไม่เห็นแบรนด์นี้และสั่งใหม่ไม่ได้ งานที่สั่งไปแล้วทำต่อจนจบ" data-confirm-title="เอา {{ $brand->name }} ออก" data-confirm-ok="เอาออก" data-confirm-tone="danger" @endif>
                    @csrf
                    <input type="hidden" name="is_active" value="{{ $brand->is_active ? 0 : 1 }}">
                    <span class="text-sm {{ $brand->is_active ? '' : 'text-tr-muted' }}"><i class="fas {{ $brand->icon }}" aria-hidden="true"></i> {{ $brand->name }} <span class="text-xs text-tr-muted">{{ $brand->is_active ? number_format($brand->branches_count).' สาขา' : 'เอาออกแล้ว' }}</span></span>
                    <button class="tr-btn tr-btn-sm">{{ $brand->is_active ? 'เอาออก' : 'เปิดแสดง' }}</button>
                </form>
                @php $editing = (int) old('brand_id') === $brand->id; @endphp
                <details @if($editing) open @endif>
                    <summary class="cursor-pointer text-sm py-2">เมนูหลัก {{ count($brand->menu_items ?? []) }} รายการ</summary>
                    <form method="POST" action="{{ route('admin.brand-errands.brand-menu', $brand) }}" class="space-y-3 pt-2">
                        @csrf
                        <input type="hidden" name="brand_id" value="{{ $brand->id }}">
                        <label class="block text-sm">เมนูที่ลูกค้ากดเลือก
                            <textarea name="menu" rows="8" class="tr-input w-full mt-1" placeholder="ไก่ทอด 1 ชิ้น | 45">{{ $editing ? old('menu') : $brand->menuText() }}</textarea>
                        </label>
                        <p class="text-xs text-tr-muted">บรรทัดละเมนู ใส่ราคาประมาณหลังเครื่องหมาย | ได้ ใช้ชื่ออาหารทั่วไป ห้ามคัดลอกคำโปรโมตหรือรูปจากเว็บแบรนด์</p>
                        <label class="block text-sm">เว็บของแบรนด์ (ลูกค้ากดไปดูโปรวันนี้)
                            <input type="url" name="official_url" maxlength="255" class="tr-input w-full mt-1" value="{{ $editing ? old('official_url') : $brand->official_url }}" placeholder="https://">
                        </label>
                        @if($editing && $errors->any())<p class="text-sm text-red-600" role="alert">{{ $errors->first() }}</p>@endif
                        <button class="tr-btn tr-btn-sm tr-btn-primary">บันทึกเมนู</button>
                    </form>
                </details>
                </div>
            @endforeach
        </div>
    </section>

    <section class="tr-card !p-0">
        <x-royal.toolbar :action="route('admin.brand-errands.index')" search="q" placeholder="เลขรายการ">
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                @foreach($E::STATUS_TEXT as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $adminText($label) }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
    </section>

    @forelse($errands as $errand)
        @php [$tone, $icon] = $tones[$errand->status] ?? ['neutral', 'fa-circle']; @endphp
        <article class="tr-card p-4 space-y-3 {{ $errand->status === $E::STATUS_REVIEW ? 'border-l-4 border-l-tr-danger' : '' }}">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <b class="tr-num">#{{ $errand->order_number }}</b> · {{ $errand->branchName() }}
                    <div class="text-xs text-tr-muted mt-1">{{ $errand->created_at?->timezone('Asia/Bangkok')->format('d/m/Y H:i') }} · ผู้ซื้อ {{ $errand->buyer?->name ?? '-' }} · ไรเดอร์ {{ $errand->rider?->full_name ?? '-' }}</div>
                </div>
                <x-royal.status :value="$errand->status" :tone="$tone" :icon="$icon" :label="$adminText($errand->status_text)" />
            </div>

            <div class="text-sm">{{ $errand->itemsText() }}</div>

            <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-tr-muted">
                <span>จ่ายไว้ <b class="tr-num text-tr-ink">฿{{ number_format($errand->paid_amount, 2) }}</b></span>
                <span>งบ <b class="tr-num text-tr-ink">฿{{ number_format($errand->budget_amount, 2) }}</b></span>
                <span>ราคาหน้าร้าน <b class="tr-num text-tr-ink">{{ $errand->item_price === null ? '-' : '฿'.number_format($errand->item_price, 2) }}</b></span>
                <span>ค่าหิ้ว <b class="tr-num text-tr-ink">฿{{ number_format($errand->service_fee, 2) }}</b>@if($errand->service_fee_platform > 0) (ระบบได้ ฿{{ number_format($errand->service_fee_platform, 2) }})@endif</span>
                <span>ค่าส่ง <b class="tr-num text-tr-ink">฿{{ number_format($errand->delivery_fee, 2) }}</b></span>
                <span>ทิป <b class="tr-num text-tr-ink">฿{{ number_format($errand->rider_bonus_amount, 2) }}</b></span>
                <span>คืนแล้ว <b class="tr-num text-tr-ink">฿{{ number_format($errand->refunded_amount, 2) }}</b></span>
            </div>

            @if($errand->cancel_reason)<div class="text-xs text-tr-muted">{{ $errand->cancel_reason }}</div>@endif

            @if($errand->rider_job_id || $errand->evidence_image)
                <div class="flex flex-wrap gap-2">
                    @if($errand->rider_job_id)<a class="tr-btn tr-btn-sm" href="{{ route('admin.rider-jobs.show', $errand->rider_job_id) }}"><i class="fas fa-receipt" aria-hidden="true"></i> งานไรเดอร์ / รูปใบเสร็จ</a>@endif
                    @if($errand->evidence_image)<a class="tr-btn tr-btn-sm" target="_blank" rel="noopener" href="{{ route('admin.brand-errands.evidence', $errand) }}"><i class="fas fa-image" aria-hidden="true"></i> รูปที่แจ้งซื้อไม่ได้</a>@endif
                </div>
            @endif

            @if($errand->status === $E::STATUS_REVIEW)
                <form method="POST" action="{{ route('admin.brand-errands.resolve', $errand) }}" class="flex flex-wrap items-center gap-2"
                      data-confirm="เงินจะเข้ากระเป๋าทันทีและแก้ไม่ได้" data-confirm-title="ยืนยันผลการตัดสิน #{{ $errand->order_number }}">
                    @csrf
                    <input type="text" name="note" class="tr-input flex-1 min-w-[180px]" maxlength="300" placeholder="หมายเหตุ" aria-label="หมายเหตุ">
                    <button class="tr-btn tr-btn-primary" name="decision" value="pay_rider" data-confirm-ok="จ่ายไรเดอร์">จ่ายค่าสินค้าและค่าหิ้วให้ไรเดอร์ คืนที่เหลือ</button>
                    <button class="tr-btn" name="decision" value="refund" data-confirm-ok="คืนผู้ซื้อ" data-confirm-tone="danger">คืนผู้ซื้อ ไม่จ่ายไรเดอร์</button>
                </form>
            @elseif(in_array($errand->status, $E::BEFORE_PICKUP_STATUSES, true))
                <form method="POST" action="{{ route('admin.brand-errands.cancel', $errand) }}" class="flex flex-wrap items-center gap-2"
                      data-confirm="ยกเลิกและคืนเงินผู้ซื้อเต็มจำนวน ถ้าไรเดอร์ซื้อของไปแล้วจะไม่ได้ค่าสินค้าคืน" data-confirm-title="ยกเลิกรายการ #{{ $errand->order_number }}" data-confirm-ok="ยกเลิกรายการ" data-confirm-tone="danger">
                    @csrf
                    <input type="text" name="reason" class="tr-input flex-1 min-w-[180px]" maxlength="300" required placeholder="เหตุผลที่ยกเลิก" aria-label="เหตุผลที่ยกเลิก">
                    <button class="tr-btn tr-btn-danger">ยกเลิก คืนเงินเต็ม</button>
                </form>
            @endif
        </article>
    @empty
        <section class="tr-card"><x-royal.empty :title="$hasFilter ? 'ไม่พบรายการตามเงื่อนไขที่เลือก' : 'ยังไม่มีรายการฝากซื้อ'" icon="fa-bag-shopping" /></section>
    @endforelse

    {{ $errands->links('components.royal.pagination') }}
</div>
@endsection
