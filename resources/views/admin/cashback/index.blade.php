@extends('layouts.admin-royal')

@section('title', 'จัดการ Cashback Settings')

@section('content')
<x-royal.page-header title="จัดการ Cashback" icon="fa-rotate-left" sub="ตั้งค่าและจัดการระบบคืนเงินสำหรับลูกค้า">
    <a href="{{ route('admin.cashback.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม Cashback Setting</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    {{-- ตัวเลขสรุป --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Cashback ทั้งหมด" icon="fa-coins" :value="'฿'.number_format($stats['total_cashback'] ?? 0, 2)" />
        <x-royal.kpi label="คำสั่งซื้อที่ได้ Cashback" icon="fa-bag-shopping" tone="info" :value="number_format($stats['total_orders'] ?? 0)" unit="คำสั่งซื้อ" />
        <x-royal.kpi label="การตั้งค่าที่ใช้งาน" icon="fa-gear" tone="success" :value="number_format($stats['active_settings'] ?? 0)" unit="รายการ" />
        <x-royal.kpi label="Cashback เฉลี่ย" icon="fa-chart-simple" :value="'฿'.number_format($stats['average_cashback'] ?? 0, 2)" unit="/คำสั่งซื้อ" />
    </div>

    {{-- ตัวกรอง --}}
    <section class="tr-card">
        <form method="GET" action="{{ route('admin.cashback.index') }}" class="tr-filter grid-cols-1 md:grid-cols-4">
            <div>
                <label class="tr-label" for="cb-search">ค้นหา</label>
                <input type="text" id="cb-search" name="search" value="{{ request('search') }}" placeholder="ค้นหา..." class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="cb-type">ประเภท</label>
                <select id="cb-type" name="type" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="global" {{ request('type') === 'global' ? 'selected' : '' }}>Global</option>
                    <option value="product" {{ request('type') === 'product' ? 'selected' : '' }}>Product-specific</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="cb-status">สถานะ</label>
                <select id="cb-status" name="status" class="tr-select">
                    <option value="">ทั้งหมด</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>เปิดใช้งาน</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>ปิดใช้งาน</option>
                </select>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </section>

    {{-- รายการตั้งค่า --}}
    <section class="tr-card">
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

    {{-- ลิงก์ไปหน้าสถิติ --}}
    <a href="{{ route('admin.cashback.statistics') }}" class="tr-option items-center" style="text-decoration:none; color:inherit;">
        <i class="fas fa-chart-line text-tr-gold-ink text-2xl w-8 text-center" aria-hidden="true"></i>
        <span class="flex-1 min-w-0">
            <b class="block">รายงานสถิติ Cashback</b>
            <span class="tr-hint block">ดูรายงานและการวิเคราะห์แบบละเอียด</span>
        </span>
        <i class="fas fa-chevron-right text-tr-muted" aria-hidden="true"></i>
    </a>
</div>
@endsection
