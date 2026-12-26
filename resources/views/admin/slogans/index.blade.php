@extends('layouts.admin-royal')

@section('title', 'จัดการคำขวัญ')

@section('content')
<x-royal.page-header title="จัดการคำขวัญ" icon="fa-quote-left" sub="จัดการคำขวัญ/คำคมสำหรับแสดงใน Dashboard และส่วนต่างๆ ของระบบ">
    <a href="{{ route('admin.slogans.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มคำขวัญใหม่</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="sloganManager()">
    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'icon' => 'fa-quote-left'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($stats['active'] ?? 0), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ปิดใช้งาน', 'value' => number_format($stats['inactive'] ?? 0), 'icon' => 'fa-circle-minus', 'tone' => 'warning'],
        ['label' => 'แสดงรวม', 'value' => number_format($stats['total_displays'] ?? 0), 'icon' => 'fa-eye', 'tone' => 'info'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.slogans.index')" search="search" placeholder="ค้นหาคำขวัญหรือผู้แต่ง...">
            <select name="category" class="tr-select" aria-label="หมวดหมู่">
                <option value="">ทุกหมวดหมู่</option>
                @foreach($categories as $key => $name)
                    <option value="{{ $key }}" @selected(request('category') == $key)>{{ $name }}</option>
                @endforeach
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ">
                <option value="">ทุกสถานะ</option>
                <option value="active" @selected(request('status') == 'active')>เปิดใช้งาน</option>
                <option value="inactive" @selected(request('status') == 'inactive')>ปิดใช้งาน</option>
            </select>
        </x-royal.toolbar>
        @if($slogans->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>คำขวัญ</th><th>หมวดหมู่</th><th>ลำดับความสำคัญ</th><th class="num">แสดงแล้ว</th><th>เปิดใช้งาน</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($slogans as $slogan)
                            <tr>
                                <td data-label="คำขวัญ">
                                    <span class="flex items-start gap-3">
                                        <span class="text-2xl flex-shrink-0">{{ $slogan->icon }}</span>
                                        <span class="min-w-0"><span class="line-clamp-2">{{ $slogan->content }}</span>
                                        @if($slogan->author)<span class="sub">— {{ $slogan->author }}</span>@endif</span>
                                    </span>
                                </td>
                                <td data-label="หมวดหมู่"><span class="tr-pill is-info"><i class="fas fa-tag" aria-hidden="true"></i>{{ $slogan->category_name }}</span></td>
                                <td data-label="ลำดับความสำคัญ"><span class="tr-num whitespace-nowrap"><i class="fas fa-star text-tr-gold-ink" aria-hidden="true"></i> {{ $slogan->priority }}/10</span></td>
                                <td data-label="แสดงแล้ว" class="num">{{ number_format($slogan->display_count) }}</td>
                                <td data-label="เปิดใช้งาน">
                                    <input type="checkbox" class="tr-switch" aria-label="เปิดใช้งานคำขวัญ {{ Str::limit($slogan->content, 30) }}" title="เปิด/ปิดใช้งาน"
                                           @checked($slogan->is_active) @change="toggleActive({{ $slogan->id }}, $event.target)">
                                </td>
                                <td class="act">
                                    <a href="{{ route('admin.slogans.edit', $slogan) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                    <form action="{{ route('admin.slogans.destroy', $slogan) }}" method="POST" class="inline-block"
                                          data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบคำขวัญนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            @if(request()->hasAny(['search', 'category', 'status']))
                <x-royal.empty icon="fa-magnifying-glass" title="ไม่พบคำขวัญตามเงื่อนไข" />
            @else
                <x-royal.empty icon="fa-quote-left" title="ยังไม่มีคำขวัญในระบบ" text="เริ่มต้นเพิ่มคำขวัญเพื่อสร้างแรงบันดาลใจ">
                    <a href="{{ route('admin.slogans.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มคำขวัญแรก</a>
                </x-royal.empty>
            @endif
        @endif
    </section>

    @if($slogans->hasPages())
        {{ $slogans->withQueryString()->links('components.royal.pagination') }}
    @endif

    @if(!empty($stats['by_category']))
        <x-royal.card title="สถิติตามหมวดหมู่" icon="fa-chart-simple">
            <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-6 gap-3">
                @foreach($stats['by_category'] as $cat => $count)
                    <div class="tr-total text-center"><b>{{ number_format($count) }}</b><span class="tr-hint">{{ $categories[$cat] ?? $cat }}</span></div>
                @endforeach
            </div>
        </x-royal.card>
    @endif
</div>
@endsection

@push('scripts')
<script>
function sloganManager() {
    return {
        async toggleActive(id, box) {
            box.disabled = true;
            try {
                const response = await fetch(`{{ url('admin/slogans') }}/${id}/toggle-active`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                    },
                });
                const data = await response.json();
                if (!response.ok || !data.success) throw new Error('toggle failed');
                box.checked = !!data.is_active;
                window.dispatchEvent(new CustomEvent('notify', { detail: { message: data.message, type: 'success' } }));
            } catch (error) {
                // บันทึกไม่สำเร็จ → คืนสวิตช์กลับ
                box.checked = !box.checked;
                window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'เกิดข้อผิดพลาด', type: 'error' } }));
            } finally {
                box.disabled = false;
            }
        }
    }
}
</script>
@endpush
