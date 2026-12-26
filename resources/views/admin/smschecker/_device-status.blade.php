{{-- ป้ายสถานะอุปกรณ์ ($d) --}}
@php($ds = ['active' => ['success', 'fa-circle-check', 'ใช้งาน'], 'inactive' => ['neutral', 'fa-circle-pause', 'ปิดใช้งาน'], 'blocked' => ['danger', 'fa-ban', 'บล็อก']][$d->status] ?? ['danger', 'fa-ban', $d->status])
<x-royal.status :tone="$ds[0]" :icon="$ds[1]" :label="$ds[2]" />
