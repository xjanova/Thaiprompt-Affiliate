@extends('layouts.admin-royal')

@section('title', 'จัดการ Cashback Settings')

@section('content')
<x-royal.page-header title="จัดการ Cashback" icon="fa-rotate-left" sub="ตั้งค่าและจัดการระบบคืนเงินสำหรับลูกค้า">
    <a href="{{ route('admin.cashback.statistics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> รายงานสถิติ Cashback</a>
    <a href="{{ route('admin.cashback.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม Cashback Setting</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'Cashback ทั้งหมด', 'value' => '฿'.number_format($stats['total_cashback'] ?? 0, 2), 'icon' => 'fa-coins'],
        ['label' => 'คำสั่งซื้อที่ได้ Cashback', 'value' => number_format($stats['total_orders'] ?? 0), 'unit' => 'คำสั่งซื้อ', 'icon' => 'fa-bag-shopping', 'tone' => 'info'],
        ['label' => 'การตั้งค่าที่ใช้งาน', 'value' => number_format($stats['active_settings'] ?? 0), 'unit' => 'รายการ', 'icon' => 'fa-gear', 'tone' => 'success'],
        ['label' => 'Cashback เฉลี่ย', 'value' => '฿'.number_format($stats['average_cashback'] ?? 0, 2), 'unit' => '/คำสั่งซื้อ', 'icon' => 'fa-chart-simple'],
    ]" />

    {{-- รายการตั้งค่า --}}
    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.cashback.index')" search="search">
            <select name="type" class="tr-select" aria-label="ประเภท">
                <option value="">ทุกประเภท</option>
                <option value="global" {{ request('type') === 'global' ? 'selected' : '' }}>Global</option>
                <option value="product" {{ request('type') === 'product' ? 'selected' : '' }}>Product-specific</option>
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>เปิดใช้งาน</option>
                <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>ปิดใช้งาน</option>
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ประเภท</th>
                        <th>สินค้า</th>
                        <th class="num">ค่า Cashback</th>
                        <th>เงื่อนไข</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($settings as $setting)
                        <tr>
                            <td data-label="ประเภท">
                                @if($setting->type === 'global')
                                    <x-royal.status tone="info" icon="fa-globe" label="Global" />
                                @else
                                    <x-royal.status tone="neutral" icon="fa-box" label="Product" />
                                @endif
                            </td>
                            <td data-label="สินค้า">
                                @if($setting->type === 'product' && $setting->product)
                                    <b>{{ $setting->product->name }}</b>
                                @else
                                    <span class="text-tr-muted">ทั้งหมด</span>
                                @endif
                            </td>
                            <td data-label="ค่า Cashback" class="num">
                                <b>
                                    @if($setting->value_type === 'percentage')
                                        {{ number_format($setting->value, 2) }}%
                                    @else
                                        ฿{{ number_format($setting->value, 2) }}
                                    @endif
                                </b>
                            </td>
                            <td data-label="เงื่อนไข">
                                <span class="block">
                                    @if($setting->min_order_amount)
                                        <span class="block">ยอดขั้นต่ำ: <span class="tr-num">฿{{ number_format($setting->min_order_amount, 2) }}</span></span>
                                    @endif
                                    @if($setting->max_cashback_amount)
                                        <span class="block">สูงสุด: <span class="tr-num">฿{{ number_format($setting->max_cashback_amount, 2) }}</span></span>
                                    @endif
                                    @if(!$setting->min_order_amount && !$setting->max_cashback_amount)
                                        <span class="text-tr-muted">ไม่มีเงื่อนไข</span>
                                    @endif
                                </span>
                            </td>
                            <td data-label="สถานะ">
                                <form action="{{ route('admin.cashback.toggle-active', $setting) }}" method="POST" class="inline-block" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm" title="กดเพื่อสลับสถานะ">
                                        @if($setting->is_active)
                                            <i class="fas fa-toggle-on text-tr-success" aria-hidden="true"></i> เปิดใช้งาน
                                        @else
                                            <i class="fas fa-toggle-off text-tr-muted" aria-hidden="true"></i> ปิดใช้งาน
                                        @endif
                                    </button>
                                </form>
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.cashback.edit', $setting) }}" class="tr-btn tr-btn-sm" title="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                <form action="{{ route('admin.cashback.destroy', $setting) }}" method="POST" class="inline-block"
                                      data-confirm="คุณแน่ใจหรือไม่ที่จะลบการตั้งค่านี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="full">
                                <x-royal.empty title="ยังไม่มีการตั้งค่า Cashback" text="เริ่มต้นด้วยการสร้างการตั้งค่า Cashback ใหม่">
                                    <a href="{{ route('admin.cashback.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างเลย</a>
                                </x-royal.empty>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $settings->links('components.royal.pagination') }}
</div>
@endsection
