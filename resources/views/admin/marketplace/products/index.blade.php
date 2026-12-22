@extends('layouts.admin-royal')

@section('title', 'สินค้า Marketplace')

@section('content')
<div class="space-y-6">
    <x-royal.page-header title="สินค้า Marketplace" icon="fa-boxes-stacked" sub="สินค้าที่ Sync มาจาก Lazada, Shopee, TikTok Shop" />

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 2xl:grid-cols-6 gap-3 md:gap-4">
        <x-royal.kpi label="สินค้าทั้งหมด" :value="number_format($stats['total_products'] ?? 0)" icon="fa-boxes" tone="danger" />

        <x-royal.kpi label="ใช้งาน" :value="number_format($stats['active_products'] ?? 0)" icon="fa-check-circle" tone="success" />

        <x-royal.kpi label="มีสินค้า" :value="number_format($stats['available_products'] ?? 0)" icon="fa-warehouse" />

        <x-royal.kpi label="หมดสต็อก" :value="number_format($stats['out_of_stock'] ?? 0)" icon="fa-exclamation-triangle" tone="danger" />

        <x-royal.kpi label="คลิกทั้งหมด" :value="number_format($stats['total_clicks'] ?? 0)" icon="fa-mouse-pointer" tone="danger" />

        <x-royal.kpi label="ยอดขาย" :value="number_format($stats['total_sales'] ?? 0)" icon="fa-shopping-cart" />
    </div>

    {{-- Filters --}}
    <div class="p-6 tr-card">
        <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
            <i class="fas fa-filter text-tr-gold-ink"></i>
            ตัวกรองข้อมูล
        </h3>

        <form method="GET" action="{{ route('admin.marketplace.products.index') }}" class="grid grid-cols-1 md:grid-cols-5 gap-4">
            <div class="md:col-span-2">
                <div class="relative">
                    <input type="text" name="search" value="{{ request('search') }}"
                           placeholder="ค้นหาชื่อสินค้า, SKU..."
                           class="w-full pl-12 pr-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                        <i class="fas fa-search text-tr-muted"></i>
                    </div>
                </div>
            </div>

            <div>
                <select name="platform" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทุก Platform</option>
                    @foreach($platforms ?? [] as $platform)
                        <option value="{{ $platform->id }}" {{ request('platform') == $platform->id ? 'selected' : '' }}>
                            {{ $platform->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <select name="status" class="w-full px-4 py-3 border-2 border-tr-field rounded-xl focus:border-tr-gold-line focus:ring-4 focus:ring-tr-gold-line transition-all bg-tr-surface">
                    <option value="">ทุกสถานะ</option>
                    <option value="active" {{ request('status') == 'active' ? 'selected' : '' }}>ใช้งาน</option>
                    <option value="inactive" {{ request('status') == 'inactive' ? 'selected' : '' }}>ไม่ใช้งาน</option>
                    <option value="available" {{ request('status') == 'available' ? 'selected' : '' }}>มีสินค้า</option>
                    <option value="out_of_stock" {{ request('status') == 'out_of_stock' ? 'selected' : '' }}>หมดสต็อก</option>
                </select>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all transform flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-search"></i>
                    ค้นหา
                </button>
                <a href="{{ route('admin.marketplace.products.index') }}" class="px-4 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl transition-all bg-tr-sunken">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>

    {{-- Products Grid --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
        @forelse($products ?? [] as $product)
            <div class="overflow-hidden group transition-all duration-300 transform tr-card">
                {{-- Image --}}
                <div class="aspect-square relative overflow-hidden bg-tr-raised">
                    @if($product->main_image_url)
                        <img src="{{ $product->main_image_url }}" alt="{{ $product->name }}"
                             class="w-full h-full object-cover transition-transform duration-300">
                    @else
                        <div class="w-full h-full flex items-center justify-center text-tr-muted">
                            <i class="fas fa-image text-6xl"></i>
                        </div>
                    @endif

                    {{-- Platform Badge --}}
                    @if($product->platform)
                        @php
                            $platformColors = [
                                'lazada' => '',
                                'shopee' => '',
                                'tiktok' => '',
                            ];
                            $pGradient = $platformColors[$product->platform->slug ?? ''] ?? '';
                        @endphp
                        <span class="absolute top-3 left-3 px-3 py-1.5 rounded-xl text-xs font-semibold {{ $pGradient }} text-tr-ink">
                            {{ $product->platform->name }}
                        </span>
                    @endif

                    {{-- Status Badge --}}
                    <span class="absolute top-3 right-3 px-3 py-1.5 rounded-xl text-xs font-semibold {{ $product->is_active ? 'text-white bg-tr-success-fill' : 'text-white bg-tr-navy' }}">
                        {{ $product->is_active ? 'ใช้งาน' : 'ปิด' }}
                    </span>

                    {{-- Overlay on Hover --}}
                    <div class="absolute inset-0 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 bg-tr-navy"></div>
                </div>

                {{-- Info --}}
                <div class="p-5 space-y-3">
                    <h3 class="font-semibold text-tr-ink line-clamp-2 min-h-[48px]" title="{{ $product->name }}">
                        {{ $product->name }}
                    </h3>

                    <div class="flex items-center justify-between">
                        <p class="text-2xl font-bold text-tr-ink">
                            ฿{{ number_format($product->price, 2) }}
                        </p>
                        @if($product->original_price && $product->original_price > $product->price)
                            <p class="text-sm text-tr-muted line-through">฿{{ number_format($product->original_price, 2) }}</p>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-sm">
                        <span class="px-2 py-1 text-tr-gold-ink rounded-lg bg-tr-raised">
                            <i class="fas fa-warehouse mr-1"></i>{{ number_format($product->stock_quantity ?? 0) }}
                        </span>
                        <span class="px-2 py-1 text-tr-success rounded-lg bg-tr-success-soft">
                            <i class="fas fa-percentage mr-1"></i>{{ number_format($product->commission_rate ?? 0, 1) }}%
                        </span>
                    </div>

                    <div class="flex items-center justify-between text-xs text-tr-muted pt-2 border-t border-tr-border">
                        <span class="flex items-center gap-1">
                            <i class="fas fa-eye"></i>{{ number_format($product->view_count ?? 0) }}
                        </span>
                        <span class="flex items-center gap-1">
                            <i class="fas fa-mouse-pointer"></i>{{ number_format($product->click_count ?? 0) }}
                        </span>
                        <span class="flex items-center gap-1">
                            <i class="fas fa-shopping-cart"></i>{{ number_format($product->sales_count ?? 0) }}
                        </span>
                    </div>

                    {{-- Actions --}}
                    <div class="flex items-center gap-2 pt-3">
                        <a href="{{ route('admin.marketplace.products.show', $product) }}"
                           class="flex-1 px-4 py-2.5 text-center rounded-xl text-sm font-semibold transition-all transform bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-eye mr-1"></i>ดูรายละเอียด
                        </a>
                        <form action="{{ route('admin.marketplace.products.destroy', $product) }}" method="POST"
                              data-confirm="ต้องการลบสินค้านี้?" data-confirm-tone="danger">
                            @csrf
                            @method('DELETE')
                            <button type="submit"
                                    class="px-4 py-2.5 text-tr-danger rounded-xl text-sm font-semibold hover:bg-tr-danger-soft transition-all bg-tr-danger-soft">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full">
                <div class="p-16 text-center tr-card">
                    <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-raised">
                        <i class="fas fa-box text-5xl text-tr-gold-ink"></i>
                    </div>
                    <h4 class="text-2xl font-bold text-tr-ink mb-3">ยังไม่มีสินค้า Marketplace</h4>
                    <p class="text-tr-muted mb-6 max-w-md mx-auto">เริ่มต้น Sync สินค้าจาก Lazada, Shopee หรือ TikTok Shop เพื่อแสดงสินค้าในระบบ</p>
                    <a href="{{ route('admin.marketplace.accounts.index') }}"
                       class="inline-flex items-center gap-2 px-6 py-3 rounded-xl font-semibold transform transition-all bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-sync"></i>
                        ไป Sync สินค้าจากบัญชี Marketplace
                    </a>
                </div>
            </div>
        @endforelse
    </div>

    {{-- Pagination --}}
    @if(($products ?? collect())->hasPages())
        <div class="flex justify-center">
            {{ $products->links('components.royal.pagination') }}
        </div>
    @endif
</div>

@endsection
