@extends('layouts.admin-royal')

@section('title', 'จัดการหมวดหมู่บริการ')

@section('content')
<div x-data="serviceCategoryManager()">
    <x-royal.page-header title="จัดการหมวดหมู่บริการ" icon="fa-layer-group" sub="ลากที่จับเพื่อเรียงลำดับการแสดงผล">
        <a href="{{ route('admin.service-categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่ใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-3 gap-3 md:gap-4 mb-5">
        <x-royal.kpi label="หมวดหมู่ทั้งหมด" :value="number_format($stats['total'] ?? 0)" icon="fa-layer-group" />
        <x-royal.kpi label="หมวดหมู่ที่เปิดใช้งาน" :value="number_format($stats['active'] ?? 0)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="บริการทั้งหมด" :value="number_format($stats['total_services'] ?? 0)" icon="fa-bell-concierge" tone="info" />
    </div>

    <x-royal.card title="รายการหมวดหมู่บริการ" icon="fa-list" flush class="overflow-hidden">
        @if($categories->isEmpty())
            <x-royal.empty title="ยังไม่มีหมวดหมู่บริการ" text="เริ่มต้นสร้างหมวดหมู่บริการแรกของคุณ" icon="fa-layer-group">
                <a href="{{ route('admin.service-categories.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มหมวดหมู่ใหม่</a>
            </x-royal.empty>
        @else
            <ul id="categoriesList" class="m-0 p-0 list-none">
                @foreach($categories as $category)
                    <li class="category-item flex flex-wrap items-center gap-4 px-4 md:px-6 py-4 border-t border-tr-line bg-tr-surface hover:bg-tr-raised" data-id="{{ $category->id }}">
                        <span class="drag-handle flex-none w-8 h-10 flex items-center justify-center text-tr-muted cursor-grab active:cursor-grabbing" title="ลากเพื่อเรียงลำดับ"><i class="fas fa-grip-vertical" aria-hidden="true"></i></span>
                        {{-- สีหมวดเป็นสีที่ผู้ใช้ตั้งเอง --}}
                        <span class="flex-none w-12 h-12 rounded-xl flex items-center justify-center text-2xl border" style="background: {{ $category->color }}33; border-color: {{ $category->color }};" aria-hidden="true">
                            @if($category->icon){{ $category->icon }}@else<i class="fas fa-box text-tr-gold-ink"></i>@endif
                        </span>
                        <div class="flex-1 min-w-[160px]">
                            <div class="flex flex-wrap items-center gap-2">
                                <b class="text-base">{{ $category->name }}</b>
                                <x-royal.status :value="$category->is_active ? 'active' : 'inactive'" :label="$category->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                            </div>
                            @if($category->description)<p class="m-0 text-tr-muted line-clamp-1">{{ $category->description }}</p>@endif
                            <p class="m-0 tr-hint flex flex-wrap gap-x-4">
                                <span><i class="fas fa-link" aria-hidden="true"></i> {{ $category->slug }}</span>
                                <span><i class="fas fa-bell-concierge" aria-hidden="true"></i> {{ number_format($category->services_count ?? 0) }} บริการ</span>
                                <span><i class="fas fa-sort" aria-hidden="true"></i> ลำดับที่ {{ $category->sort_order ?? 0 }}</span>
                            </p>
                        </div>
                        <div class="flex-none flex items-center gap-2 ml-auto">
                            <button type="button" class="tr-btn tr-btn-sm" @click="toggleActive(@js(route('admin.service-categories.toggle-active', $category)))"
                                    title="{{ $category->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}" aria-label="{{ $category->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}">
                                <i class="fas {{ $category->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off text-tr-muted' }}" aria-hidden="true"></i>
                            </button>
                            <a href="{{ route('admin.service-categories.edit', $category) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                            <form action="{{ route('admin.service-categories.destroy', $category) }}" method="POST"
                                  data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบหมวดหมู่ &quot;{{ $category->name }}&quot;?&#10;การกระทำนี้ไม่สามารถย้อนกลับได้"
                                  data-confirm-title="ยืนยันการลบหมวดหมู่" data-confirm-tone="danger" data-confirm-ok="ลบหมวดหมู่">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-royal.card>

    @if($categories->hasPages())
        <div class="mt-5">{{ $categories->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
<script>
function serviceCategoryManager() {
    const notify = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
    const headers = () => ({
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
    });

    return {
        init() {
            const el = document.getElementById('categoriesList');
            if (!el || typeof Sortable === 'undefined') return;
            Sortable.create(el, { animation: 150, handle: '.drag-handle', ghostClass: 'opacity-40', onEnd: () => this.updateOrder() });
        },

        async updateOrder() {
            const order = Array.from(document.querySelectorAll('.category-item')).map(item => parseInt(item.dataset.id));
            try {
                const response = await fetch(@js(route('admin.service-categories.reorder')), {
                    method: 'POST',
                    headers: headers(),
                    body: JSON.stringify({ order, offset: {{ max(($categories->firstItem() ?? 1) - 1, 0) }} })
                });
                if (!response.ok) throw new Error('Failed to update order');
                notify('success', 'เรียงลำดับหมวดหมู่สำเร็จ');
            } catch (error) {
                console.error('Error updating order:', error);
                notify('error', 'เกิดข้อผิดพลาดในการเรียงลำดับ');
                setTimeout(() => location.reload(), 1500); // กลับสู่ลำดับเดิม
            }
        },

        async toggleActive(url) {
            try {
                const response = await fetch(url, { method: 'POST', headers: headers() });
                if (!response.ok) throw new Error('Failed to toggle status');
                location.reload();
            } catch (error) {
                console.error('Error toggling status:', error);
                notify('error', 'เกิดข้อผิดพลาดในการเปลี่ยนสถานะ');
            }
        }
    }
}
</script>
@endpush
