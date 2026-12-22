@extends('layouts.admin-v3')

@section('title', 'จัดการหมวดหมู่การทำนาย')

@section('content')
<div class="" x-data="categoryManager()">
    {{-- Header Section --}}
    <div class="mb-8">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div class="flex items-center gap-4">
                <a href="{{ route('admin.tarot.index') }}"
                   class="p-2 rounded-xl hover:bg-tr-sunken transition-all bg-tr-sunken">
                    <i class="fas fa-arrow-left text-tr-muted"></i>
                </a>
                <div>
                    <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                            <i class="fas fa-folder-open text-tr-gold-ink text-xl"></i>
                        </div>
                        จัดการหมวดหมู่การทำนาย
                    </h1>
                    <p class="text-tr-muted mt-1 ml-16">
                        จัดการหมวดหมู่สำหรับการดูดวงไพ่ทาโร่ต์
                    </p>
                </div>
            </div>
            <a href="{{ route('admin.tarot.categories.create') }}"
               class="inline-flex items-center gap-2 px-6 py-3 font-semibold rounded-xl transform transition-all bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus"></i>
                <span>เพิ่มหมวดหมู่ใหม่</span>
            </a>
        </div>
    </div>

    {{-- Stats Cards --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-8">
        <div class="p-4 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-folder text-tr-gold-ink"></i>
                </div>
                <div>
                    <div class="text-2xl font-bold text-tr-ink">{{ $categories->count() }}</div>
                    <div class="text-xs text-tr-muted">หมวดหมู่ทั้งหมด</div>
                </div>
            </div>
        </div>
        <div class="p-4 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check-circle text-tr-gold-ink"></i>
                </div>
                <div>
                    <div class="text-2xl font-bold text-tr-ink">{{ $categories->where('is_active', true)->count() }}</div>
                    <div class="text-xs text-tr-muted">เปิดใช้งาน</div>
                </div>
            </div>
        </div>
        <div class="p-4 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-gift text-tr-gold-ink"></i>
                </div>
                <div>
                    <div class="text-2xl font-bold text-tr-ink">{{ $categories->where('is_free_first', true)->count() }}</div>
                    <div class="text-xs text-tr-muted">ฟรีครั้งแรก</div>
                </div>
            </div>
        </div>
        <div class="p-4 tr-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-baht-sign text-tr-gold-ink"></i>
                </div>
                <div>
                    <div class="text-2xl font-bold text-tr-ink">{{ $categories->where('price', '>', 0)->count() }}</div>
                    <div class="text-xs text-tr-muted">แบบเสียเงิน</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Category Cards --}}
    @if($categories->count() > 0)
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach($categories as $category)
            <div class="overflow-hidden group transition-all duration-300 tr-card">
                {{-- Header with icon --}}
                <div class="h-24 relative overflow-hidden" style="background: linear-gradient(135deg, {{ $category->color }}40, {{ $category->color }}20);">
                    {{-- Decorative circles --}}
                    <div class="absolute -top-4 -right-4 w-24 h-24 rounded-full opacity-30" style="background: {{ $category->color }};"></div>
                    <div class="absolute top-8 right-8 w-12 h-12 rounded-full opacity-20" style="background: {{ $category->color }};"></div>

                    {{-- Icon --}}
                    <div class="absolute bottom-4 left-6">
                        <div class="w-14 h-14 rounded-xl flex items-center justify-center"
                             style="background: {{ $category->color }};">
                            <i class="fas {{ $category->icon ?? 'fa-star' }} text-white text-2xl"></i>
                        </div>
                    </div>

                    {{-- Status Badge --}}
                    <div class="absolute top-4 right-4">
                        @if($category->is_active)
                            <span class="px-3 py-1 text-white text-xs font-medium rounded-full bg-tr-success-fill">
                                <i class="fas fa-check mr-1"></i> เปิดใช้งาน
                            </span>
                        @else
                            <span class="px-3 py-1 text-white text-xs font-medium rounded-full bg-white/15">
                                <i class="fas fa-pause mr-1"></i> ปิดใช้งาน
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Content --}}
                <div class="p-6">
                    <h3 class="text-xl font-bold text-tr-ink mb-2">
                        {{ $category->name_th }}
                    </h3>
                    <p class="text-sm text-tr-muted mb-1">{{ $category->name_en ?? '' }}</p>

                    @if($category->description_th)
                        <p class="text-tr-muted text-sm mt-3 line-clamp-2">
                            {{ $category->description_th }}
                        </p>
                    @endif

                    {{-- Price --}}
                    <div class="mt-4 pt-4 border-t border-tr-border">
                        <div class="flex items-center justify-between">
                            <div>
                                @if($category->price > 0)
                                    <div class="text-2xl font-bold text-tr-ink">
                                        ฿{{ number_format($category->price, 0) }}
                                    </div>
                                    @if($category->is_free_first)
                                        <div class="flex items-center gap-1 text-xs text-tr-success mt-1">
                                            <i class="fas fa-gift"></i>
                                            <span>ฟรีครั้งแรกต่อวัน</span>
                                        </div>
                                    @endif
                                @else
                                    <div class="text-2xl font-bold text-tr-success">
                                        <i class="fas fa-gift mr-1"></i> ฟรี
                                    </div>
                                @endif
                            </div>

                            {{-- Action Buttons --}}
                            <div class="flex items-center gap-2">
                                <a href="{{ route('admin.tarot.categories.edit', $category->id) }}"
                                   class="w-10 h-10 rounded-xl text-tr-info hover:bg-tr-info-soft flex items-center justify-center transition-colors bg-tr-info-soft"
                                   title="แก้ไข">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <button @click="deleteCategory({{ $category->id }}, '{{ $category->name_th }}')"
                                        class="w-10 h-10 rounded-xl text-tr-danger hover:bg-tr-danger-soft flex items-center justify-center transition-colors bg-tr-danger-soft"
                                        title="ลบ">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
    @else
        {{-- Empty State --}}
        <div class="p-12 text-center tr-card">
            <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-raised">
                <i class="fas fa-folder-open text-4xl text-tr-gold-ink"></i>
            </div>
            <h3 class="text-xl font-bold text-tr-ink mb-2">ยังไม่มีหมวดหมู่</h3>
            <p class="text-tr-muted mb-6">เริ่มต้นสร้างหมวดหมู่แรกของคุณเพื่อจัดระเบียบการทำนายไพ่ทาโร่ต์</p>
            <a href="{{ route('admin.tarot.categories.create') }}"
               class="inline-flex items-center gap-2 px-6 py-3 font-semibold rounded-xl transition-all bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus"></i>
                <span>สร้างหมวดหมู่แรก</span>
            </a>
        </div>
    @endif

    {{-- Delete Confirmation Modal --}}
    <div x-show="showDeleteModal"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         x-transition:enter="ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        {{-- Backdrop --}}
        <div class="bg-black/50 absolute inset-0 backdrop-blur-sm" @click="showDeleteModal = false"></div>

        {{-- Modal --}}
        <div class="relative p-6 max-w-md w-full tr-card"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100">
            <div class="text-center">
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4 bg-tr-danger-soft">
                    <i class="fas fa-trash-alt text-2xl text-tr-danger"></i>
                </div>
                <h3 class="text-xl font-bold text-tr-ink mb-2">ยืนยันการลบ</h3>
                <p class="text-tr-muted mb-6">
                    คุณต้องการลบหมวดหมู่ "<span class="font-semibold text-tr-ink" x-text="deleteCategoryName"></span>" หรือไม่?
                </p>
                <div class="flex gap-3">
                    <button @click="showDeleteModal = false"
                            class="flex-1 px-4 py-3 text-tr-ink font-medium rounded-xl hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        ยกเลิก
                    </button>
                    <form :action="deleteUrl" method="POST" class="flex-1">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="w-full px-4 py-3 hover:opacity-90 text-white font-medium rounded-xl transition-colors bg-tr-danger-fill">
                            <i class="fas fa-trash mr-2"></i> ลบ
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function categoryManager() {
    return {
        showDeleteModal: false,
        deleteCategoryId: null,
        deleteCategoryName: '',
        deleteUrl: '',

        deleteCategory(id, name) {
            this.deleteCategoryId = id;
            this.deleteCategoryName = name;
            this.deleteUrl = '{{ route("admin.tarot.categories.index") }}/' + id;
            this.showDeleteModal = true;
        }
    }
}
</script>

<style>
[x-cloak] { display: none !important; }

.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>
@endsection
