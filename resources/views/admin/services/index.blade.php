@extends('layouts.admin-royal')

@section('title', 'จัดการบริการ')

@section('content')
<x-royal.page-header title="จัดการบริการ" icon="fa-bell-concierge" sub="บริการที่ลูกค้าจองได้ในระบบ">
    <a href="{{ route('admin.services.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบริการใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">

<section class="tr-card">
    <x-royal.tabs label="สถานะบริการ" :items="[
        ['label' => 'ทั้งหมด', 'href' => route('admin.services.index'), 'active' => ! request()->filled('status'), 'count' => $counts['all'], 'icon' => 'fa-list'],
        ['label' => 'เปิดใช้งาน', 'href' => route('admin.services.index', ['status' => 'active']), 'active' => request('status') === 'active', 'count' => $counts['active'], 'icon' => 'fa-circle-check'],
        ['label' => 'ปิดใช้งาน', 'href' => route('admin.services.index', ['status' => 'inactive']), 'active' => request('status') === 'inactive', 'count' => $counts['inactive'], 'icon' => 'fa-circle-pause'],
        ['label' => 'บริการแนะนำ', 'href' => route('admin.services.index', ['status' => 'featured']), 'active' => request('status') === 'featured', 'count' => $counts['featured'], 'icon' => 'fa-star'],
    ]" />
    <x-royal.toolbar :action="route('admin.services.index')" search="search" placeholder="ชื่อบริการ" :keep="['status']">
        <select name="category_id" class="tr-select" aria-label="หมวดหมู่">
            <option value="">ทุกหมวดหมู่</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" @selected(request('category_id') == $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
    </x-royal.toolbar>
    @if($services->count())
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>บริการ</th><th>หมวดหมู่</th><th class="num">ราคา</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($services as $service)
                        <tr>
                            <td data-label="บริการ">
                                <div class="flex items-center gap-3">
                                    <span class="flex-none w-10 h-10 rounded-lg flex items-center justify-center text-xl bg-tr-raised border border-tr-border" aria-hidden="true">
                                        @if($service->category?->icon){{ $service->category->icon }}@else<i class="fas fa-bell-concierge text-tr-gold-ink"></i>@endif
                                    </span>
                                    <span>
                                        <b class="block">{{ $service->name }}</b>
                                        <span class="sub">{{ \Illuminate\Support\Str::limit($service->description, 60) }}</span>
                                    </span>
                                </div>
                            </td>
                            <td data-label="หมวดหมู่">{{ $service->category->name ?? '-' }}</td>
                            <td class="num" data-label="ราคา">฿{{ number_format($service->base_price, 2) }}</td>
                            <td data-label="สถานะ">
                                <span class="flex flex-wrap gap-1">
                                    <x-royal.status :value="$service->is_active ? 'active' : 'inactive'" :label="$service->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                                    @if($service->is_blocked)<x-royal.status value="suspended" label="ถูกบล็อก" />@endif
                                </span>
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.services.edit', $service) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                <form action="{{ route('admin.services.destroy', $service) }}" method="POST" class="inline"
                                      data-confirm="ยืนยันการลบ &quot;{{ $service->name }}&quot;?" data-confirm-tone="danger" data-confirm-ok="ลบบริการ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <x-royal.empty title="ไม่มีบริการ" icon="fa-bell-concierge">
            <a href="{{ route('admin.services.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มบริการใหม่</a>
        </x-royal.empty>
    @endif
</section>

{{ $services->links('components.royal.pagination') }}
</div>
@endsection
