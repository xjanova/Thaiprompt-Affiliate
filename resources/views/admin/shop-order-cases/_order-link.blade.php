{{--
 | แถบในหน้าออเดอร์ของแอดมิน: ออเดอร์นี้มีเรื่องร้านปฏิเสธ/ไม่กดรับ → สถานะ + ลิงก์ไปพิจารณา (ไม่มีเรื่อง = ไม่แสดง)
 | ตัวแปร: $socSource (order | fresh_market_order), $socOrderId
 --}}
@foreach(app(\App\Services\Shop\ShopOrderCaseService::class)->casesForOrder($socSource, (int) $socOrderId) as $socCase)
    <div class="tr-card p-4 flex flex-wrap items-center gap-3">
        @include('admin.shop-order-cases._status', ['case' => $socCase])
        <span class="text-sm text-tr-ink">{{ $socCase->kindLabel() }} · {{ \Illuminate\Support\Str::limit($socCase->reasonLabel(), 120) }}</span>
        <a href="{{ route('admin.shop-order-cases.show', $socCase) }}" class="tr-btn tr-btn-sm"><i class="fas fa-gavel" aria-hidden="true"></i> {{ $socCase->status === 'open' ? 'ตรวจและตัดสิน' : 'ดูผลพิจารณา' }}</a>
    </div>
@endforeach
