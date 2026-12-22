{{--
    PV สินค้า — ธีม V4 (2026-12-18 ยกจาก v3)
    ระบบใช้แผนคอมมิชชันเดียว จึงเอาตัวกรอง/คอลัมน์ "แผน MLM" ออก · สถิตินับทั้งตาราง ไม่ใช่เฉพาะหน้านี้
    สินค้าที่ไม่มีแถวนี้ จะใช้ PV จากข้อมูลสินค้า (products.pv_value)
--}}
@extends('layouts.admin-royal')

@section('title', 'PV สินค้า')

@push('styles')
    @include('admin.mlm.partials.styles')
@endpush

@php
    $fmt = fn ($n, $d = 2) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';
@endphp

@section('content')
<div class="mld">
    <x-royal.page-header title="PV สินค้า" icon="fa-tags" class="!mb-0" :sub="'PV คือคะแนนของสินค้าที่ใช้คิดคอม PV ให้ผังผู้บริโภค — สินค้าที่ไม่ได้กำหนดที่นี่จะใช้ค่า PV ในข้อมูลสินค้าแทน · คอมต่อ PV กลางตอนนี้ ฿'.$fmt($globalRate)">
        <a href="{{ route('admin.mlm.product-pv.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> กำหนด PV สินค้า</a>
    </x-royal.page-header>

    <x-royal.stats :items="collect([
        ['สินค้าที่กำหนด PV', number_format($stats['total']), 'fa-box', 'mld-tree-pv'],
        ['PV เฉลี่ยต่อชิ้น', $fmt($stats['avg_pv']), 'fa-gem', 'mld-tc-info'],
        ['ใช้คอมต่อ PV กลาง', number_format($stats['global']), 'fa-globe', 'mld-tc-warn'],
        ['ตั้งคอมต่อ PV เอง', number_format($stats['custom']), 'fa-star', 'mld-tree-mg'],
    ])->map(fn ($r) => ['label' => $r[0], 'value' => $r[1], 'icon' => $r[2]])->all()" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.mlm.product-pv.index')" search="search" placeholder="ชื่อสินค้า หรือ SKU" />
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr><th>สินค้า</th><th class="num">PV ต่อชิ้น</th><th>คอมต่อ PV</th><th>แสดงที่หน้าสินค้า</th><th class="act">จัดการ</th></tr>
                </thead>
                <tbody>
                    @forelse($productPvs as $row)
                        @php
                            $product = $row->product;
                            $price = (float) ($product?->price ?? 0);
                            $img = $product?->images?->first()?->image_path;
                        @endphp
                        <tr>
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($img)
                                        <img src="{{ $img }}" alt="" class="w-10 h-10 rounded-lg object-cover shrink-0" loading="lazy">
                                    @else
                                        <span class="tr-page-ic shrink-0" style="width:40px;height:40px;font-size:16px;" aria-hidden="true"><i class="fas fa-box"></i></span>
                                    @endif
                                    <div class="min-w-0">
                                        <b>{{ $product?->name ?? 'สินค้าถูกลบแล้ว (#'.$row->product_id.')' }}</b>
                                        <span class="sub">{{ $product?->sku ? 'SKU '.$product->sku.' · ' : '' }}ราคา ฿{{ number_format($price, 2) }}</span>
                                    </div>
                                </div>
                            </td>
                            <td data-label="PV ต่อชิ้น" class="num">
                                <b>{{ $fmt($row->pv_value) }} PV</b>
                                <span class="sub">{{ $price > 0 ? $fmt(((float) $row->pv_value / $price) * 100, 1).'% ของราคา' : '—' }}</span>
                            </td>
                            <td data-label="คอมต่อ PV">
                                @if($row->use_global_rate)
                                    <x-royal.status tone="neutral" icon="fa-globe" label="อัตรากลาง" />
                                    <span class="sub">฿{{ $fmt($globalRate) }} / PV</span>
                                @else
                                    <x-royal.status tone="warning" icon="fa-star" label="ตั้งเอง" />
                                    <span class="sub">฿{{ $fmt($row->custom_commission_per_pv) }} / PV</span>
                                @endif
                            </td>
                            <td data-label="แสดงที่หน้าสินค้า">
                                <span class="tr-pill {{ $row->show_pv_on_product_page ? 'is-success' : 'is-neutral' }}">{{ $row->show_pv_on_product_page ? 'แสดง PV' : 'ไม่แสดง PV' }}</span>
                                @if($row->show_commission_preview)
                                    <span class="tr-pill is-info">แสดงค่าคอม</span>
                                @endif
                            </td>
                            <td class="act">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admin.mlm.product-pv.edit', $row) }}" class="tr-btn tr-btn-sm" title="แก้ไข"><i class="fas fa-pen"></i> แก้ไข</a>
                                    <form method="POST" action="{{ route('admin.mlm.product-pv.destroy', $row) }}"
                                          x-data="{ busy: false }"
                                          data-confirm="{{ 'ลบการกำหนด PV ของ '.($product?->name ?? 'สินค้านี้').' ? สินค้าจะกลับไปใช้ PV ในข้อมูลสินค้า' }}" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm" :disabled="busy" title="ลบ"><i class="fas fa-trash"></i> ลบ</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="full">
                                @if(request()->filled('search'))
                                    <x-royal.empty icon="fa-box" :title="'ไม่พบสินค้าที่ตรงกับ “'.request('search').'”'" />
                                @else
                                    <x-royal.empty icon="fa-box" title="ยังไม่มีการกำหนด PV สินค้า">
                                        <a class="tr-btn tr-btn-primary" href="{{ route('admin.mlm.product-pv.create') }}"><i class="fas fa-plus" aria-hidden="true"></i> กำหนดชิ้นแรก</a>
                                    </x-royal.empty>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $productPvs->links('components.royal.pagination') }}
</div>
@endsection
