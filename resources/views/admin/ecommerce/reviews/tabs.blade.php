{{-- แท็บหน้ารีวิวของแอดมิน · ตัวแปร: $active = product | store --}}
<nav class="flex flex-wrap gap-2" aria-label="ชนิดรีวิว">
    <a href="{{ route('admin.ecommerce.reviews.index') }}" class="tr-btn {{ $active === 'product' ? 'tr-btn-primary' : '' }}" @if($active === 'product') aria-current="page" @endif><i class="fas fa-box"></i> รีวิวสินค้า</a>
    <a href="{{ route('admin.ecommerce.reviews.index', ['type' => 'store']) }}" class="tr-btn {{ $active === 'store' ? 'tr-btn-primary' : '' }}" @if($active === 'store') aria-current="page" @endif><i class="fas fa-store"></i> รีวิวร้าน</a>
</nav>
