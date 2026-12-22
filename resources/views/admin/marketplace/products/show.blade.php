@extends('layouts.admin-v3')

@section('title', 'รายละเอียดสินค้า - ' . $product->name)

@push('styles')
<style>
    @keyframes float {
        0%, 100% { transform: translateY(0px) rotate(0deg); }
        50% { transform: translateY(-20px) rotate(5deg); }
    }
    .float-animation {
        animation: float 6s ease-in-out infinite;
    }
    @keyframes pulse-slow {
        0%, 100% { opacity: 0.4; }
        50% { opacity: 0.8; }
    }
    .pulse-slow {
        animation: pulse-slow 4s ease-in-out infinite;
    }
</style>
@endpush

@section('content')
<div class="space-y-6">
    {{-- Premium Hero Header --}}
    <div class="relative overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Orbs --}}
        <div class="absolute top-0 right-0 w-64 h-64 rounded-full blur-3xl pulse-slow bg-white/15"></div>
        <div class="absolute bottom-0 left-0 w-48 h-48 rounded-full blur-3xl pulse-slow bg-tr-raised" style="animation-delay: 2s;"></div>

        {{-- Floating Icon --}}
        <div class="absolute right-8 top-1/2 -translate-y-1/2 hidden lg:block">
            <div class="w-32 h-32 rounded-xl flex items-center justify-center float-animation bg-white/15">
                <i class="fas fa-box-open text-5xl text-white/80"></i>
            </div>
        </div>

        <div class="relative">
            {{-- Back Button --}}
            <a href="{{ route('admin.marketplace.products.index') }}"
               class="inline-flex items-center gap-2 text-white/80 hover:text-white transition mb-4">
                <i class="fas fa-arrow-left"></i>
                <span>กลับไปรายการ</span>
            </a>

            <h1 class="text-2xl font-bold text-white mb-2">รายละเอียดสินค้า</h1>
            <p class="text-white/80 font-mono">{{ $product->external_product_id }}</p>

            {{-- Status Badges --}}
            <div class="flex flex-wrap items-center gap-2 mt-4">
                @if($product->platform)
                    <span class="px-3 py-1.5 rounded-full text-sm font-medium @if($product->platform->slug == 'lazada') text-white bg-tr-warning-fill @elseif($product->platform->slug == 'shopee') text-white bg-tr-danger-fill @elseif($product->platform->slug == 'tiktok') text-white bg-tr-navy @else text-white bg-white/15 @endif">
                        {{ $product->platform->name }}
                    </span>
                @endif

                <span class="px-3 py-1.5 rounded-full text-sm font-medium {{ $product->is_active ? 'text-white bg-tr-success-fill' : 'text-white bg-white/15' }}">
                    <i class="fas {{ $product->is_active ? 'fa-check-circle' : 'fa-pause-circle' }} mr-1"></i>
                    {{ $product->is_active ? 'ใช้งาน' : 'ปิดใช้งาน' }}
                </span>

                <span class="px-3 py-1.5 rounded-full text-sm font-medium {{ $product->is_available ? 'text-white bg-tr-info-fill' : 'text-white bg-tr-danger-fill' }}">
                    <i class="fas {{ $product->is_available ? 'fa-box' : 'fa-box-open' }} mr-1"></i>
                    {{ $product->is_available ? 'มีสินค้า' : 'หมดสต็อก' }}
                </span>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Main Content --}}
        <div class="lg:col-span-2 space-y-6">
            {{-- Product Info Card --}}
            <div class="overflow-hidden tr-card">
                <div class="p-6">
                    <div class="flex flex-col md:flex-row gap-6">
                        {{-- Product Image --}}
                        <div class="w-full md:w-72 flex-shrink-0">
                            <div class="aspect-square rounded-xl overflow-hidden bg-tr-raised">
                                @if($product->main_image_url)
                                    <img src="{{ $product->main_image_url }}" alt="{{ $product->name }}"
                                         class="w-full h-full object-cover transition-transform duration-500">
                                @else
                                    <div class="w-full h-full flex items-center justify-center text-tr-muted">
                                        <i class="fas fa-image text-6xl"></i>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Product Details --}}
                        <div class="flex-1 space-y-4">
                            <h2 class="text-2xl font-bold text-tr-ink">{{ $product->name }}</h2>

                            {{-- Price Display --}}
                            <div class="flex items-baseline gap-4">
                                <p class="text-4xl font-bold text-tr-ink">
                                    ฿{{ number_format($product->price, 2) }}
                                </p>
                                @if($product->original_price && $product->original_price > $product->price)
                                    <p class="text-xl text-tr-muted line-through">฿{{ number_format($product->original_price, 2) }}</p>
                                    <span class="px-2 py-1 text-tr-danger rounded-lg text-sm font-medium bg-tr-danger-soft">
                                        -{{ round((($product->original_price - $product->price) / $product->original_price) * 100) }}%
                                    </span>
                                @endif
                            </div>

                            {{-- Product Attributes --}}
                            <div class="grid grid-cols-2 gap-4 pt-4">
                                <div class="p-4 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">SKU</p>
                                    <p class="font-semibold text-tr-ink font-mono">{{ $product->external_sku ?? '-' }}</p>
                                </div>
                                <div class="p-4 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">หมวดหมู่</p>
                                    <p class="font-semibold text-tr-ink">{{ $product->category ?? '-' }}</p>
                                </div>
                                <div class="p-4 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">แบรนด์</p>
                                    <p class="font-semibold text-tr-ink">{{ $product->brand ?? '-' }}</p>
                                </div>
                                <div class="p-4 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">สต็อก</p>
                                    <p class="font-semibold {{ $product->stock_quantity > 10 ? 'text-tr-success' : ($product->stock_quantity > 0 ? 'text-tr-warning' : 'text-tr-danger') }}">
                                        {{ number_format($product->stock_quantity) }} ชิ้น
                                    </p>
                                </div>
                                <div class="p-4 rounded-xl bg-tr-info-soft">
                                    <p class="text-sm text-tr-muted mb-1">อัตราคอมมิชชั่น</p>
                                    <p class="font-bold text-tr-info text-lg">{{ number_format($product->commission_rate ?? 0, 2) }}%</p>
                                </div>
                                <div class="p-4 rounded-xl bg-tr-sunken">
                                    <p class="text-sm text-tr-muted mb-1">บัญชี</p>
                                    <p class="font-semibold text-tr-ink">{{ $product->account->account_name ?? '-' }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($product->description)
                        <div class="mt-6 pt-6 border-t border-tr-border">
                            <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                                <i class="fas fa-align-left text-tr-muted"></i>
                                รายละเอียดสินค้า
                            </h3>
                            <p class="text-tr-muted whitespace-pre-wrap leading-relaxed">{{ $product->description }}</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Stats Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-info-soft">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-chart-bar text-tr-info"></i>
                        สถิติสินค้า
                    </h3>
                </div>
                <div class="p-6">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                        <div class="text-center p-5 rounded-xl group transition-transform bg-tr-info-soft">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                <i class="fas fa-eye text-tr-gold-ink"></i>
                            </div>
                            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_views']) }}</p>
                            <p class="text-sm text-tr-muted mt-1">การเข้าชม</p>
                        </div>
                        <div class="text-center p-5 rounded-xl group transition-transform bg-tr-raised">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                <i class="fas fa-mouse-pointer text-tr-gold-ink"></i>
                            </div>
                            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_clicks']) }}</p>
                            <p class="text-sm text-tr-muted mt-1">คลิก</p>
                        </div>
                        <div class="text-center p-5 rounded-xl group transition-transform bg-tr-info-soft">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                <i class="fas fa-share-alt text-tr-gold-ink"></i>
                            </div>
                            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_shares']) }}</p>
                            <p class="text-sm text-tr-muted mt-1">แชร์</p>
                        </div>
                        <div class="text-center p-5 rounded-xl group transition-transform bg-tr-success-soft">
                            <div class="w-12 h-12 mx-auto mb-3 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                <i class="fas fa-shopping-cart text-tr-gold-ink"></i>
                            </div>
                            <p class="text-3xl font-bold text-tr-ink">{{ number_format($stats['total_orders']) }}</p>
                            <p class="text-sm text-tr-muted mt-1">ออเดอร์</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sidebar --}}
        <div class="space-y-6">
            {{-- Management Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-cog text-tr-gold-ink"></i>
                        การจัดการ
                    </h3>
                </div>
                <div class="p-6">
                    <form action="{{ route('admin.marketplace.products.update', $product) }}" method="POST" class="space-y-4">
                        @csrf
                        @method('PUT')

                        <label class="flex items-center gap-4 p-4 rounded-xl cursor-pointer hover:bg-tr-sunken transition bg-tr-sunken">
                            <div class="relative">
                                <input type="checkbox" name="is_active" value="1" id="is_active"
                                       {{ $product->is_active ? 'checked' : '' }}
                                       class="peer sr-only">
                                <div class="w-12 h-7 rounded-full peer-checked:bg-tr-success-fill transition-colors bg-tr-border"></div>
                                <div class="absolute left-1 top-1 w-5 h-5 rounded-full shadow-xl peer-checked:translate-x-5 transition-transform bg-tr-surface"></div>
                            </div>
                            <span class="font-medium text-tr-ink">เปิดใช้งานสินค้า</span>
                        </label>

                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-2">
                                อัตราคอมมิชชั่น (%)
                            </label>
                            <div class="relative">
                                <input type="number" name="commission_rate" value="{{ $product->commission_rate }}"
                                       min="0" max="100" step="0.01"
                                       class="w-full px-4 py-3 rounded-xl border border-tr-field text-tr-ink focus:ring-2 focus:ring-tr-gold-line focus:border-transparent transition bg-tr-surface">
                                <div class="absolute right-3 top-1/2 -translate-y-1/2">
                                    <span class="text-tr-muted">%</span>
                                </div>
                            </div>
                        </div>

                        <button type="submit"
                                class="w-full px-4 py-3 rounded-xl transition-all font-medium bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-save mr-2"></i>บันทึก
                        </button>
                    </form>

                    @if($product->affiliate_url)
                        <a href="{{ $product->affiliate_url }}" target="_blank"
                           class="flex items-center justify-center gap-2 w-full px-4 py-3 mt-4 text-white rounded-xl transition-all bg-tr-success-fill">
                            <i class="fas fa-external-link-alt"></i>
                            <span>ดูสินค้าบน Platform</span>
                        </a>
                    @endif

                    <form action="{{ route('admin.marketplace.products.destroy', $product) }}" method="POST" class="mt-4"
                          onsubmit="return confirm('⚠️ ต้องการลบสินค้านี้?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="w-full px-4 py-3 text-white rounded-xl transition-all bg-tr-danger-fill">
                            <i class="fas fa-trash mr-2"></i>ลบสินค้า
                        </button>
                    </form>
                </div>
            </div>

            {{-- System Info Card --}}
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 border-b border-tr-border bg-tr-raised">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-server text-tr-muted"></i>
                        ข้อมูลระบบ
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">Product ID</p>
                        <p class="font-mono text-tr-ink text-sm break-all">{{ $product->external_product_id }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">Sync ล่าสุด</p>
                        <p class="font-medium text-tr-ink">{{ $product->last_synced_at ? $product->last_synced_at->format('d/m/Y H:i') : '-' }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-tr-sunken">
                        <p class="text-sm text-tr-muted mb-1">สร้างเมื่อ</p>
                        <p class="font-medium text-tr-ink">{{ $product->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
