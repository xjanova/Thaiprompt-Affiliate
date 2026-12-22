{{--
    PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3)
    ระบบใช้แผนคอมมิชชันเดียว จึงเอาตัวกรอง/คอลัมน์ "แผน MLM" ออก · สถิตินับทั้งตาราง ไม่ใช่เฉพาะหน้านี้
    สินค้าที่ไม่มีแถวนี้ จะใช้ PV จากข้อมูลสินค้า (products.pv_value)
--}}
@extends('layouts.admin-v4')

@section('title', 'PV สินค้า')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $fmt = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';
@endphp

@section('content')
<div class="mld">
    <div class="mld-head">
        <div>
            <div class="mld-crumb">หลังบ้าน · ระบบสายงาน · PV สินค้า</div>
            <h1 class="mld-title">PV สินค้า 💎</h1>
            <p class="mld-sub">PV คือคะแนนของสินค้าที่ใช้คิดคอม PV ให้ผังผู้บริโภค — สินค้าที่ไม่ได้กำหนดที่นี่จะใช้ค่า PV ในข้อมูลสินค้าแทน · คอมต่อ PV กลางตอนนี้ ฿{{ $fmt($globalRate) }}</p>
        </div>
        <div class="mld-actions">
            <a href="{{ route('admin.mlm.product-pv.create') }}" class="tp-btn tp-btn-primary"><i class="fas fa-plus"></i> กำหนด PV สินค้า</a>
        </div>
    </div>

    @foreach(['success' => 'ok', 'error' => 'bad'] as $key => $tone)
        @if(session($key))
            <div class="mld-alert mld-alert--{{ $tone }}"><i class="fas {{ $tone === 'ok' ? 'fa-circle-check' : 'fa-circle-exclamation' }}"></i><div>{{ session($key) }}</div></div>
        @endif
    @endforeach

    <div class="mld-kpis">
        @foreach([
            ['สินค้าที่กำหนด PV', number_format($stats['total']), 'fa-box', 'mld-tree-pv'],
            ['PV เฉลี่ยต่อชิ้น', $fmt($stats['avg_pv']), 'fa-gem', 'mld-tc-info'],
            ['ใช้คอมต่อ PV กลาง', number_format($stats['global']), 'fa-globe', 'mld-tc-warn'],
            ['ตั้งคอมต่อ PV เอง', number_format($stats['custom']), 'fa-star', 'mld-tree-mg'],
        ] as [$label, $val, $icon, $tone])
            <div class="tp-card mld-kpi {{ $tone }}">
                <div class="mld-kpi__ic"><i class="fas {{ $icon }}"></i></div>
                <div><div class="mld-kpi__lbl">{{ $label }}</div><div class="mld-kpi__val">{{ $val }}</div></div>
            </div>
        @endforeach
    </div>

    <div class="tp-card mld-card">
        <form method="GET" action="{{ route('admin.mlm.product-pv.index') }}" class="mld-form">
            <label class="mld-field">
                <span class="mld-label">ค้นหาสินค้า</span>
                <input type="search" name="search" value="{{ request('search') }}" class="mld-input" placeholder="ชื่อสินค้า หรือ SKU">
            </label>
            <div class="mld-actions">
                <button type="submit" class="tp-btn tp-btn-primary"><i class="fas fa-magnifying-glass"></i> ค้นหา</button>
                @if(request()->filled('search'))
                    <a href="{{ route('admin.mlm.product-pv.index') }}" class="tp-btn">ล้าง</a>
                @endif
            </div>
        </form>
    </div>

    <div class="tp-card mld-card">
        <div class="mld-scroll">
            <table class="mld-table">
                <thead>
                    <tr><th>สินค้า</th><th class="r">PV ต่อชิ้น</th><th>คอมต่อ PV</th><th>แสดงที่หน้าสินค้า</th><th class="r">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($productPvs as $row)
                        @php
                            $product = $row->product;
                            $price = (float) ($product?->price ?? 0);
                            $img = $product?->images?->first()?->image_path;
                        @endphp
                        <tr>
                            <td>
                                <div class="mld-person mld-person--flat">
                                    @if($img)
                                        <img src="{{ $img }}" alt="" class="mld-av mld-av--img" loading="lazy">
                                    @else
                                        <div class="mld-av mld-av--pv"><i class="fas fa-box"></i></div>
                                    @endif
                                    <div class="mld-person__txt">
                                        <b>{{ $product?->name ?? 'สินค้าถูกลบแล้ว (#'.$row->product_id.')' }}</b>
                                        <small>{{ $product?->sku ? 'SKU '.$product->sku.' · ' : '' }}ราคา ฿{{ number_format($price, 2) }}</small>
                                    </div>
                                </div>
                            </td>
                            <td class="r">
                                <b>{{ $fmt($row->pv_value) }} PV</b>
                                <small>{{ $price > 0 ? $fmt(((float) $row->pv_value / $price) * 100, 1).'% ของราคา' : '—' }}</small>
                            </td>
                            <td>
                                @if($row->use_global_rate)
                                    <span class="mld-tag mld-tag--off"><i class="fas fa-globe"></i> อัตรากลาง</span>
                                    <small>฿{{ $fmt($globalRate) }} / PV</small>
                                @else
                                    <span class="mld-tag mld-tag--mg"><i class="fas fa-star"></i> ตั้งเอง</span>
                                    <small>฿{{ $fmt($row->custom_commission_per_pv) }} / PV</small>
                                @endif
                            </td>
                            <td>
                                <span class="mld-tag {{ $row->show_pv_on_product_page ? 'mld-tag--ok' : 'mld-tag--off' }}">{{ $row->show_pv_on_product_page ? 'แสดง PV' : 'ไม่แสดง PV' }}</span>
                                @if($row->show_commission_preview)
                                    <span class="mld-tag mld-tag--pv">แสดงค่าคอม</span>
                                @endif
                            </td>
                            <td class="r">
                                <div class="mld-actions mld-actions--end">
                                    <a href="{{ route('admin.mlm.product-pv.edit', $row) }}" class="tp-btn tp-btn-sm" title="แก้ไข"><i class="fas fa-pen"></i> แก้ไข</a>
                                    <form method="POST" action="{{ route('admin.mlm.product-pv.destroy', $row) }}"
                                          x-data="{ busy: false }"
                                          @submit="if (busy || !confirm(@js('ลบการกำหนด PV ของ '.($product?->name ?? 'สินค้านี้').' ? สินค้าจะกลับไปใช้ PV ในข้อมูลสินค้า'))) { $event.preventDefault(); return; } busy = true">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tp-btn tp-btn-sm" :disabled="busy" title="ลบ"><i class="fas fa-trash"></i> ลบ</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <p class="mld-empty">
                                    @if(request()->filled('search'))
                                        ไม่พบสินค้าที่ตรงกับ “{{ request('search') }}”
                                    @else
                                        ยังไม่มีการกำหนด PV สินค้า — <a class="mld-link" href="{{ route('admin.mlm.product-pv.create') }}">กำหนดชิ้นแรก</a>
                                    @endif
                                </p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($productPvs->hasPages())
            <div class="mld-gap-t">{{ $productPvs->links('components.royal.pagination') }}</div>
        @endif
    </div>
</div>
@endsection
