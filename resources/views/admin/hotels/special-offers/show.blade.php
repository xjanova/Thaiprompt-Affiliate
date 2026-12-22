@extends('layouts.admin-v3')

@section('title', 'รายละเอียดโปรโมชั่น - ' . $offer->name)

@section('content')
<div class="">
    <!-- Header -->
    <div class="mb-6">
        <div class="flex items-center justify-between mb-4">
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-tags text-tr-info mr-2"></i>
                {{ $offer->name }}
            </h1>
            <div class="flex space-x-2">
                <a href="{{ route('admin.hotels.special-offers.edit', $offer->id) }}"
                   class="px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-edit mr-2"></i>แก้ไข
                </a>
                <form action="{{ route('admin.hotels.special-offers.destroy', $offer->id) }}" method="POST" class="inline"
                      onsubmit="return confirm('คุณแน่ใจหรือไม่ที่จะลบโปรโมชั่นนี้?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-danger-fill">
                        <i class="fas fa-trash mr-2"></i>ลบ
                    </button>
                </form>
            </div>
        </div>

        <!-- Breadcrumb -->
        <nav class="flex text-sm text-tr-muted space-x-2">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-tr-info">Dashboard</a>
            <span>/</span>
            <a href="{{ route('admin.hotels.special-offers.index') }}" class="hover:text-tr-info">โปรโมชั่นพิเศษ</a>
            <span>/</span>
            <span class="text-tr-ink font-medium">{{ $offer->name }}</span>
        </nav>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Main Content (Left 2 columns) -->
        <div class="lg:col-span-2 space-y-6">
            <!-- Banner -->
            @if($offer->banner_image)
                <div class="rounded-xl overflow-hidden bg-tr-surface">
                    <img src="{{ Storage::url($offer->banner_image) }}" alt="{{ $offer->name }}"
                         class="w-full h-64 object-cover">
                </div>
            @endif

            <!-- Basic Information -->
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-info-circle text-tr-info mr-2"></i>
                    ข้อมูลพื้นฐาน
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">ชื่อโปรโมชั่น:</label>
                        <p class="text-tr-ink">{{ $offer->name }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">โค้ดส่วนลด:</label>
                        <div class="flex items-center space-x-2">
                            <code id="offerCode" class="px-3 py-2 text-tr-ink rounded-lg font-mono bg-tr-sunken">{{ $offer->code }}</code>
                            <button type="button" onclick="copyCode()"
                                    class="px-3 py-2 hover:bg-tr-primary-hover rounded-lg transition text-sm bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-copy mr-1"></i>คัดลอก
                            </button>
                        </div>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-tr-ink mb-1">โรงแรม:</label>
                        <a href="{{ route('admin.hotels.show', $offer->hotel_id) }}"
                           class="inline-flex items-center px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition text-sm bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-hotel mr-2"></i>{{ $offer->hotel->name }}
                        </a>
                    </div>

                    @if($offer->description)
                        <div class="md:col-span-2">
                            <label class="block text-sm font-medium text-tr-ink mb-1">คำอธิบาย:</label>
                            <p class="text-tr-ink">{{ $offer->description }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Discount Details -->
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="text-lg font-bold mb-4 flex items-center">
                    <i class="fas fa-percent mr-2"></i>
                    รายละเอียดส่วนลด
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-white/85 mb-1">ประเภทส่วนลด:</label>
                        <p>
                            @if($offer->discount_type == 'percentage')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-white/15">
                                    เปอร์เซ็นต์
                                </span>
                            @elseif($offer->discount_type == 'fixed')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-white/15">
                                    จำนวนเงินคงที่
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-white/15">
                                    ฟรีจำนวนคืน
                                </span>
                            @endif
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-white/85 mb-1">มูลค่าส่วนลด:</label>
                        <p class="text-3xl font-bold">
                            @if($offer->discount_type == 'percentage')
                                {{ $offer->discount_value }}%
                            @elseif($offer->discount_type == 'fixed')
                                ฿{{ number_format($offer->discount_value) }}
                            @else
                                {{ $offer->free_nights }} คืน
                            @endif
                        </p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-white/85 mb-1">สถานะ:</label>
                        <div class="flex flex-wrap gap-2">
                            @if($offer->is_active)
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-white/15">
                                    เปิดใช้งาน
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-white/15">
                                    ปิดใช้งาน
                                </span>
                            @endif
                            @if($offer->is_featured)
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-white bg-tr-warning-fill">
                                    แนะนำ
                                </span>
                            @endif
                        </div>
                    </div>

                    @if($offer->min_nights)
                        <div>
                            <label class="block text-sm font-medium text-white/85 mb-1">จำนวนคืนขั้นต่ำ:</label>
                            <p class="text-xl font-semibold">{{ $offer->min_nights }} คืน</p>
                        </div>
                    @endif

                    @if($offer->min_amount)
                        <div>
                            <label class="block text-sm font-medium text-white/85 mb-1">ยอดขั้นต่ำ:</label>
                            <p class="text-xl font-semibold">฿{{ number_format($offer->min_amount) }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Validity Period -->
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-calendar text-tr-info mr-2"></i>
                    ระยะเวลาใช้งาน
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">วันที่เริ่มต้น:</label>
                        <p class="text-tr-ink">{{ \Carbon\Carbon::parse($offer->valid_from)->format('d/m/Y') }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">วันที่สิ้นสุด:</label>
                        <p class="text-tr-ink">{{ \Carbon\Carbon::parse($offer->valid_until)->format('d/m/Y') }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">สถานะ:</label>
                        @php
                            $now = now();
                            $validFrom = \Carbon\Carbon::parse($offer->valid_from);
                            $validTo = \Carbon\Carbon::parse($offer->valid_until);
                        @endphp
                        <p>
                            @if($now->lt($validFrom))
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-info bg-tr-info-soft">
                                    ยังไม่เริ่ม
                                </span>
                            @elseif($now->gt($validTo))
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-danger bg-tr-danger-soft">
                                    หมดอายุ
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium text-tr-success bg-tr-success-soft">
                                    กำลังใช้งาน
                                </span>
                            @endif
                        </p>
                    </div>

                    @if($offer->applicable_days && count($offer->applicable_days) > 0)
                        <div class="md:col-span-3">
                            <label class="block text-sm font-medium text-tr-ink mb-1">วันที่ใช้ได้:</label>
                            @php
                                $dayNames = [
                                    'monday' => 'จันทร์', 'tuesday' => 'อังคาร', 'wednesday' => 'พุธ',
                                    'thursday' => 'พฤหัสบดี', 'friday' => 'ศุกร์', 'saturday' => 'เสาร์', 'sunday' => 'อาทิตย์'
                                ];
                                $days = array_map(function($day) use ($dayNames) {
                                    return $dayNames[$day] ?? $day;
                                }, $offer->applicable_days);
                            @endphp
                            <p class="text-tr-ink">{{ implode(', ', $days) }}</p>
                        </div>
                    @else
                        <div class="md:col-span-3">
                            <p class="text-tr-muted italic">ใช้ได้ทุกวัน</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Room Types -->
            @if($offer->room_type_ids && count($offer->room_type_ids) > 0)
                <div class="rounded-xl p-6 bg-tr-surface">
                    <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                        <i class="fas fa-bed text-tr-info mr-2"></i>
                        ห้องพักที่ใช้ได้
                    </h3>

                    @php
                        $roomTypes = \App\Models\RoomType::whereIn('id', $offer->room_type_ids)->get();
                    @endphp

                    @if($roomTypes->count() > 0)
                        <ul class="space-y-2">
                            @foreach($roomTypes as $room)
                                <li class="flex items-center space-x-2">
                                    <i class="fas fa-check text-tr-success"></i>
                                    <a href="{{ route('admin.hotels.rooms.show', [$offer->hotel_id, $room->id]) }}"
                                       class="text-tr-info hover:underline">
                                        {{ $room->name }}
                                    </a>
                                    <span class="text-tr-muted text-sm">(฿{{ number_format($room->base_price) }})</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-tr-muted">ไม่พบห้องพัก</p>
                    @endif
                </div>
            @else
                <div class="rounded-xl p-6 bg-tr-surface">
                    <p class="text-tr-muted italic">ใช้ได้กับทุกห้องพัก</p>
                </div>
            @endif
        </div>

        <!-- Sidebar (Right 1 column) -->
        <div class="space-y-6">
            <!-- Statistics -->
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <h3 class="text-lg font-bold mb-4 flex items-center">
                    <i class="fas fa-chart-bar mr-2"></i>
                    สถิติการใช้งาน
                </h3>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-white/85 mb-1">จำนวนครั้งที่ใช้:</label>
                        <p class="text-4xl font-bold">{{ number_format($stats['total_uses']) }}</p>
                        @if($offer->max_usage)
                            <p class="text-sm text-white/85 mt-1">จาก {{ number_format($offer->max_usage) }} ครั้ง</p>
                            <div class="mt-2 h-2 rounded-full overflow-hidden bg-white/15">
                                <div class="h-full rounded-full bg-tr-surface" style="width: {{ min(($stats['total_uses'] / $offer->max_usage) * 100, 100) }}%"></div>
                            </div>
                        @endif
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-white/85 mb-1">ยอดส่วนลดรวม:</label>
                        <p class="text-3xl font-bold">฿{{ number_format($stats['total_savings']) }}</p>
                    </div>

                </div>
            </div>

            <!-- Quick Actions -->
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-bolt text-tr-info mr-2"></i>
                    การดำเนินการ
                </h3>

                <div class="space-y-2">
                    @if($offer->is_active)
                        <form action="{{ route('admin.hotels.special-offers.toggle-status', $offer->id) }}" method="POST">
                            @csrf
                            <button type="submit"
                                    class="w-full px-4 py-3 hover:opacity-90 text-white rounded-lg transition bg-tr-warning-fill">
                                <i class="fas fa-pause mr-2"></i>ปิดใช้งาน
                            </button>
                        </form>
                    @else
                        <form action="{{ route('admin.hotels.special-offers.toggle-status', $offer->id) }}" method="POST">
                            @csrf
                            <button type="submit"
                                    class="w-full px-4 py-3 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                                <i class="fas fa-play mr-2"></i>เปิดใช้งาน
                            </button>
                        </form>
                    @endif

                    <form action="{{ route('admin.hotels.special-offers.toggle-featured', $offer->id) }}" method="POST">
                        @csrf
                        <button type="submit"
                                class="w-full px-4 py-3 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                            <i class="fas fa-star mr-2"></i>{{ $offer->is_featured ? 'ยกเลิกแนะนำ' : 'ตั้งเป็นแนะนำ' }}
                        </button>
                    </form>

                    <a href="{{ route('admin.hotels.special-offers.edit', $offer->id) }}"
                       class="block w-full px-4 py-3 hover:bg-tr-primary-hover text-center rounded-lg transition bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-edit mr-2"></i>แก้ไขโปรโมชั่น
                    </a>
                </div>
            </div>

            <!-- Metadata -->
            <div class="rounded-xl p-6 bg-tr-surface">
                <h3 class="text-lg font-bold text-tr-ink mb-4 flex items-center">
                    <i class="fas fa-info text-tr-info mr-2"></i>
                    ข้อมูลเพิ่มเติม
                </h3>

                <div class="space-y-3">
                    <div>
                        <strong class="text-tr-ink">สร้างเมื่อ:</strong>
                        <p class="text-tr-muted text-sm">{{ $offer->created_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div>
                        <strong class="text-tr-ink">แก้ไขล่าสุด:</strong>
                        <p class="text-tr-muted text-sm">{{ $offer->updated_at->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function copyCode() {
    const code = document.getElementById('offerCode').textContent;
    navigator.clipboard.writeText(code).then(() => {
        alert('คัดลอกโค้ด ' + code + ' เรียบร้อยแล้ว!');
    });
}
</script>
@endsection
