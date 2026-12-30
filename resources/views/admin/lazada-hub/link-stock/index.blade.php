@extends('layouts.admin-royal')

@section('own-errors', '1')
@section('title', $pageTitle)

@php
    use App\Models\MarketplaceProduct as M;
    use App\Support\OutsideStockSettings as S;
    $url = fn (array $q) => route('admin.lazada-hub.link-stock.index', array_filter($q + ['where' => $shopOnly ? null : 'all']));
    $states = [
        M::STOCK_IN => ['success', 'fa-circle-check', 'มีของ'],
        M::STOCK_OUT => ['danger', 'fa-circle-xmark', 'หมด'],
        M::STOCK_UNKNOWN => ['warning', 'fa-circle-question', 'ไม่ทราบ'],
    ];
    $when = fn ($time) => $time?->timezone('Asia/Bangkok')->format('d/m/Y H:i');
@endphp

@section('content')
<x-royal.page-header :title="$pageTitle" icon="fa-boxes-stacked" :back="route('admin.lazada-hub.dashboard')" sub="ถาม Lazada วันละครั้งว่าสินค้าลิงก์แต่ละชิ้นยังมีของไหม และราคาเท่าไร" />

<div class="space-y-4">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif
    @if($lastRun && $lastRun['error'])
        <x-royal.alert tone="warning">รอบล่าสุดถาม Lazada ได้ไม่ครบ: {{ $lastRun['error'] }} ระบบจะถามใหม่ในรอบถัดไป</x-royal.alert>
    @elseif($lastRun && $lastRun['odd'])
        <x-royal.alert tone="warning">รอบล่าสุด Lazada ตอบน้อยผิดปกติ จึงไม่นับว่าสินค้าหาย และจะถามใหม่ในรอบถัดไป</x-royal.alert>
    @endif

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        <x-royal.kpi label="มีของ" :value="number_format($summary['in_stock'])" unit="ชิ้น" icon="fa-circle-check" tone="success" :note="'จากทั้งหมด '.number_format($summary['total']).' ชิ้น'" />
        <x-royal.kpi label="ไม่ทราบ" :value="number_format($summary['unknown'])" unit="ชิ้น" icon="fa-circle-question" tone="warning" :note="$summary['unasked'] ? 'ยังไม่ได้ถามอีก '.number_format($summary['unasked']) : 'Lazada ไม่ตอบถึงชิ้นเหล่านี้'" />
        <x-royal.kpi label="หมด" :value="number_format($summary['sold_out'])" unit="ชิ้น" icon="fa-circle-xmark" tone="danger" note="Lazada ตอบว่าหมด" />
        <x-royal.kpi label="ซ่อนอยู่" :value="number_format($summary['hidden'])" unit="ชิ้น" icon="fa-eye-slash" :note="$hiding ? 'เปิดซ่อนอัตโนมัติ' : 'ปิดซ่อนอัตโนมัติ'" />
    </div>

    <x-royal.card title="การซ่อนและราคา" icon="fa-sliders">
        <form method="POST" action="{{ route('admin.lazada-hub.link-stock.update') }}" class="flex flex-wrap items-end gap-3"
              data-confirm="{{ "เลือกซ่อน: สินค้าที่ครบกำหนดจะหายจากหน้าร้าน แอป และแชททันที\nเลือกแสดงต่อ: สินค้าที่ระบบซ่อนไว้จะกลับมาทุกชิ้น\nเลือกปรับราคาตาม Lazada: ราคาบนหน้าร้าน แอป และแชทจะทยอยเปลี่ยนจนครบในหนึ่งวัน ราคาเดิมไม่ถูกเก็บไว้" }}"
              data-confirm-title="บันทึกการซ่อนและราคา" data-confirm-ok="บันทึก">
            @csrf @method('PUT')
            <label class="flex-1 min-w-[220px]"><span class="tr-label">สินค้าที่ซื้อที่ Lazada ไม่ได้แล้ว</span>
                <select name="hiding" class="tr-select w-full">
                    <option value="0" @selected(! $hiding)>แสดงต่อ นับจำนวนอย่างเดียว</option>
                    <option value="1" @selected($hiding)>ซ่อน และแสดงเองเมื่อมีของ</option>
                </select>
            </label>
            <label class="w-[190px]"><span class="tr-label">ไม่ทราบติดกันกี่วันจึงซ่อน</span>
                <input name="days" type="number" min="{{ S::MIN_DAYS }}" max="{{ S::MAX_DAYS }}" step="1" required class="tr-input tr-num w-full" value="{{ old('days', $days) }}">
            </label>
            <label class="flex-1 min-w-[220px]"><span class="tr-label">ราคาที่ไม่ตรงกับ Lazada</span>
                <select name="prices" class="tr-select w-full">
                    <option value="0" @selected(! $followPrices)>คงราคาเดิม นับจำนวนอย่างเดียว</option>
                    <option value="1" @selected($followPrices)>ปรับตาม Lazada ทุกวัน</option>
                </select>
            </label>
            <button class="tr-btn tr-btn-primary">บันทึก</button>
        </form>
        <p class="tr-hint mt-3">
            ชิ้นที่ Lazada ตอบว่าหมดซ่อนทันที ชิ้นที่ไม่ทราบรอจนครบวัน
            @if($lastRun) · ถามล่าสุด {{ $when(\Illuminate\Support\Carbon::parse($lastRun['at'])) }} น. {{ number_format($lastRun['asked']) }} ชิ้น ได้คำตอบ {{ number_format($lastRun['seen']) }} ราคาไม่ตรง {{ number_format($lastRun['repriced'] ?? 0) }}@if($followPrices) (ปรับแล้ว)@endif @else · ยังไม่เคยถาม @endif
        </p>
    </x-royal.card>

    <x-royal.card flush>
        <x-royal.tabs label="สถานะสินค้า" :items="collect($tabs)->map(fn ($t, $key) => ['label' => $t[0], 'count' => $t[1], 'href' => $url(['tab' => $key]), 'active' => $tab === $key])->values()->all()" />
        <x-royal.toolbar :action="route('admin.lazada-hub.link-stock.index')" search="q" placeholder="ชื่อสินค้า หรือเลขสินค้า Lazada" :keep="['tab']">
            <select name="where" class="tr-select" aria-label="สินค้าที่นับ">
                <option value="">ที่อยู่หน้าร้าน</option>
                <option value="all" @selected(! $shopOnly)>รวมที่ใช้ส่งในแชท</option>
            </select>
        </x-royal.toolbar>
        @if($rows->isEmpty())
            <x-royal.empty title="ไม่มีสินค้าในสถานะนี้" icon="fa-box-open" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>สินค้า</th><th class="num">ราคา</th><th>สถานะ</th><th>ถามล่าสุด</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                    @foreach($rows as $row)
                        @php
                            $shop = $shopRows->get($row->external_product_id);
                            $state = $states[$row->stock_state] ?? ['neutral', 'fa-clock', 'ยังไม่ได้ถาม'];
                            $kept = $row->stock_keep_until?->isFuture();
                        @endphp
                        <tr>
                            <td data-label="สินค้า">
                                <div class="flex items-center gap-3 min-w-0">
                                    @if($row->main_image_url)<img src="{{ $row->main_image_url }}" alt="" width="44" height="44" loading="lazy" class="w-11 h-11 rounded-lg object-cover flex-none">@endif
                                    <div class="min-w-0">
                                        <div class="font-semibold">{{ \Illuminate\Support\Str::limit($row->name, 90) }}</div>
                                        <div class="tr-hint">
                                            @if($shop)<a class="tr-link" href="{{ route('shop.show', $shop->slug ?: $shop->id) }}" target="_blank" rel="noopener">หน้าร้านเรา</a> · @endif
                                            <a class="tr-link" href="{{ "https://www.lazada.co.th/products/pdp-i{$row->external_product_id}.html" }}" target="_blank" rel="noopener noreferrer">ดูที่ Lazada</a>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="ราคา" class="num">{{ number_format((float) $row->price, 2) }}</td>
                            <td data-label="สถานะ">
                                <x-royal.status :tone="$state[0]" :icon="$state[1]" :label="$state[2]" />
                                @if($row->stock_hidden_at)<x-royal.status tone="neutral" icon="fa-eye-slash" label="ซ่อนอยู่" />@endif
                                <div class="tr-hint">
                                    @if($row->stock_state === M::STOCK_UNKNOWN)
                                        ไม่ตอบมา {{ number_format($row->stock_missed_days) }} วัน ตั้งแต่ {{ $when($row->stock_missing_since) }}
                                    @elseif($row->stock_state === M::STOCK_IN)
                                        เหลือ {{ number_format($row->stock_quantity) }} ชิ้น
                                    @endif
                                    @if($kept)<span class="block">แสดงต่อถึง {{ $when($row->stock_keep_until) }}</span>@endif
                                </div>
                            </td>
                            <td data-label="ถามล่าสุด" class="text-tr-muted">{{ $when($row->stock_asked_at) ?? 'ยังไม่ได้ถาม' }}</td>
                            <td class="act">
                                @if($kept || $row->stock_state !== M::STOCK_IN)
                                    <form method="POST" action="{{ route('admin.lazada-hub.link-stock.keep', $row) }}" data-once>
                                        @csrf
                                        <input type="hidden" name="keep" value="{{ $kept ? 0 : 1 }}">
                                        <button class="tr-btn tr-btn-sm">{{ $kept ? 'เลิกแสดงต่อ' : 'แสดงต่อ '.$keepDays.' วัน' }}</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())<div class="p-4">{{ $rows->links('components.royal.pagination') }}</div>@endif
        @endif
    </x-royal.card>
</div>
@endsection
