@extends('layouts.admin-v3')

@section('title', 'จัดการบริการ')

@section('content')
<div class="">
    <div class="mb-6 p-6 rounded-xl bg-tr-surface">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-tr-ink">
                <i class="fas fa-concierge-bell mr-3"></i>จัดการบริการ
            </h1>
            <a href="{{ route('admin.services.create') }}" class="px-6 py-3 rounded-xl font-semibold bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus mr-2"></i>เพิ่มบริการใหม่
            </a>
        </div>
    </div>

    <div class="rounded-xl overflow-hidden bg-tr-surface">
        <table class="min-w-full divide-y divide-tr-line">
            <thead class="bg-tr-sunken">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">บริการ</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">หมวดหมู่</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">ราคา</th>
                    <th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">สถานะ</th>
                    <th class="px-6 py-3 text-right text-xs font-medium text-tr-muted uppercase">จัดการ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-tr-line">
                @forelse($services as $service)
                <tr class="hover:bg-tr-sunken">
                    <td class="px-6 py-4">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl">{{ $service->category->icon ?? '🔧' }}</span>
                            <div>
                                <div class="font-semibold text-tr-ink">{{ $service->name }}</div>
                                <div class="text-xs text-tr-muted">{{ Str::limit($service->description, 50) }}</div>
                            </div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-sm">{{ $service->category->name }}</td>
                    <td class="px-6 py-4 text-sm font-bold">฿{{ number_format($service->base_price, 2) }}</td>
                    <td class="px-6 py-4">
                        <span class="px-2 py-1 text-xs rounded-full {{ $service->is_active ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft' }}">
                            {{ $service->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน' }}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-right">
                        <a href="{{ route('admin.services.edit', $service) }}" class="text-tr-info hover:text-tr-info mr-3">
                            <i class="fas fa-edit"></i>
                        </a>
                        <form action="{{ route('admin.services.destroy', $service) }}" method="POST" class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" onclick="return confirm('ยืนยันการลบ?')" class="text-tr-danger hover:text-tr-danger">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="5" class="px-6 py-12 text-center text-tr-muted">ไม่มีบริการ</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($services->hasPages())
        <div class="mt-6">{{ $services->links('components.royal.pagination') }}</div>
    @endif
</div>
@endsection
