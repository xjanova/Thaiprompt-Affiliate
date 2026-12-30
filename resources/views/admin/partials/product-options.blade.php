{{--
 | ตารางสี/ขนาดของสินค้าหลัก (หน้ารายละเอียดสินค้าฝั่งแอดมิน)
 | ตัวแปร: $product, $optionRows (แถวตัวเลือก), $optionEditRoute (ชื่อ route แก้ไขสินค้า)
 --}}
@if($product->hasVariantOptions())
    <div class="tr-card p-5">
        <div class="text-base font-semibold mb-[4px]"><i class="fas fa-palette [color:var(--accent1)]" aria-hidden="true"></i> ตัวเลือกสินค้า ({{ number_format($optionRows->count()) }} แบบ)</div>
        <div class="text-xs text-tr-muted mb-[10px]">ลูกค้าเลือก {{ collect($product->variant_options)->pluck('name')->implode(' และ ') }} ในหน้าสินค้าก่อนกดซื้อ ราคาและสต็อกแก้แยกทีละแบบ</div>
        <div class="tr-table-wrap max-h-[460px] overflow-y-auto">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>แบบ</th>
                        <th class="num">ราคา</th>
                        <th class="num">สต็อก</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($optionRows as $option)
                        <tr>
                            <td data-label="แบบ">
                                <div class="flex items-center gap-[10px]">
                                    @if($option->primary_image_url)
                                        <img class="w-[38px] h-[38px] rounded-[10px] object-cover flex-none" src="{{ $option->primary_image_url }}" alt="" loading="lazy">
                                    @endif
                                    <div class="min-w-0">
                                        <div class="font-semibold text-tr-ink [overflow-wrap:anywhere]">{{ $option->variant_label }}</div>
                                        <div class="text-xs text-tr-muted">SKU: {{ $option->sku ?: '-' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td data-label="ราคา" class="num whitespace-nowrap"><span class="tr-num font-bold">฿{{ number_format((float) $option->price, 2) }}</span></td>
                            <td data-label="สต็อก" class="num">
                                @if(! $option->track_inventory)
                                    <span class="text-xs text-tr-muted">ไม่นับ</span>
                                @else
                                    <span class="tr-num font-bold {{ (int) $option->stock_quantity > 0 ? '' : 'text-tr-danger' }}">{{ number_format((int) $option->stock_quantity) }}</span>
                                @endif
                            </td>
                            <td data-label="สถานะ"><span class="tr-pill {{ $option->is_active ? 'is-success' : '' }}">{{ $option->is_active ? 'เปิดขาย' : 'ปิดขาย' }}</span></td>
                            <td data-label="จัดการ" class="act"><a class="tr-btn tr-btn-sm" href="{{ route($optionEditRoute, $option) }}"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
