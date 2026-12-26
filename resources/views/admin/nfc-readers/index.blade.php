@extends('layouts.admin-royal')

@section('title', 'จัดการเครื่องอ่านบัตร NFC')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="จัดการเครื่องอ่านบัตร NFC" icon="fa-tower-broadcast" sub="ระบบจัดการและควบคุมเครื่องอ่านบัตร NFC ทุกเครื่อง" class="!mb-0">
        <a href="{{ route('admin.nfc-readers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเครื่องอ่านบัตร</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="เครื่องอ่านทั้งหมด" :value="number_format($statistics['total_readers'])" icon="fa-tower-broadcast" />
        <x-royal.kpi label="เปิดใช้งาน" :value="number_format($statistics['active_readers'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ออนไลน์" :value="number_format($statistics['online_readers'])" icon="fa-wifi" tone="success" />
        <x-royal.kpi label="ออฟไลน์" :value="number_format($statistics['offline_readers'])" icon="fa-plug-circle-xmark" tone="warning" />
    </div>

    <form method="GET" action="{{ route('admin.nfc-readers.index') }}" class="tr-card p-4 grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 items-end">
        <label class="block"><span class="tr-label"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</span>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="ชื่อ, Reader ID, Serial, สถานที่..." class="tr-input"></label>
        <label class="block"><span class="tr-label"><i class="fas fa-circle-info" aria-hidden="true"></i> สถานะ</span>
            <select name="status" class="tr-select">
                <option value="">ทั้งหมด</option>
                @foreach(['active' => 'เปิดใช้งาน', 'inactive' => 'ปิดใช้งาน', 'maintenance' => 'ปรับปรุง'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select></label>
        <label class="block"><span class="tr-label"><i class="fas fa-location-dot" aria-hidden="true"></i> สถานที่</span>
            <input type="text" name="location" value="{{ request('location') }}" placeholder="สถานที่ติดตั้ง..." class="tr-input"></label>
        <div class="flex gap-2">
            <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-filter" aria-hidden="true"></i> กรองข้อมูล</button>
            <a href="{{ route('admin.nfc-readers.index') }}" class="tr-btn"><i class="fas fa-rotate" aria-hidden="true"></i> รีเซ็ต</a>
        </div>
    </form>

    <x-royal.card :title="'เครื่องอ่านบัตร ('.number_format($readers->total()).')'" icon="fa-list" flush>
        @if($readers->isEmpty())
            <x-royal.empty icon="fa-tower-broadcast" title="ไม่พบข้อมูลเครื่องอ่านบัตร NFC" text="ยังไม่มีเครื่องอ่านบัตรในระบบหรือไม่พบผลลัพธ์ที่ค้นหา">
                <a href="{{ route('admin.nfc-readers.create') }}" class="tr-btn"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มเครื่องอ่านบัตรใหม่เลย</a>
            </x-royal.empty>
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>ชื่อเครื่อง</th><th>Reader ID / Serial</th><th>สถานที่</th><th>สถานะ</th><th>Heartbeat</th><th class="act">จัดการ</th></tr></thead>
                <tbody>
                    @foreach($readers as $reader)
                        <tr>
                            <td data-label="ชื่อเครื่อง"><b>{{ $reader->name }}</b>@if($reader->description)<span class="sub">{{ \Illuminate\Support\Str::limit($reader->description, 40) }}</span>@endif</td>
                            <td data-label="Reader ID / Serial"><span class="tr-code">{{ $reader->reader_id }}</span><span class="sub">{{ $reader->serial_number }}</span></td>
                            <td data-label="สถานที่">{{ $reader->location }}</td>
                            <td data-label="สถานะ">@include('admin.nfc-readers._status')</td>
                            <td data-label="Heartbeat">@if($reader->last_heartbeat){{ $reader->last_heartbeat->format('d/m/Y H:i') }}<span class="sub">{{ $reader->last_heartbeat->diffForHumans() }}</span>@else<span class="text-tr-muted">ไม่มีข้อมูล</span>@endif</td>
                            <td class="act">
                                <div class="flex flex-wrap justify-end gap-1">
                                    <a href="{{ route('admin.nfc-readers.show', $reader) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                                    <a href="{{ route('admin.nfc-readers.edit', $reader) }}" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                                    @if($reader->status === 'active')
                                        <form action="{{ route('admin.nfc-readers.deactivate', $reader) }}" method="POST" class="inline">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="ปิดการใช้งาน" aria-label="ปิดการใช้งาน"><i class="fas fa-circle-stop" aria-hidden="true"></i></button></form>
                                    @else
                                        <form action="{{ route('admin.nfc-readers.activate', $reader) }}" method="POST" class="inline">@csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="เปิดการใช้งาน" aria-label="เปิดการใช้งาน"><i class="fas fa-circle-play" aria-hidden="true"></i></button></form>
                                    @endif
                                    <form action="{{ route('admin.nfc-readers.maintenance', $reader) }}" method="POST" class="inline">@csrf
                                        <button type="submit" class="tr-btn tr-btn-sm" title="ตั้งค่าปรับปรุง" aria-label="ตั้งค่าปรับปรุง"><i class="fas fa-wrench" aria-hidden="true"></i></button></form>
                                    <form action="{{ route('admin.nfc-readers.destroy', $reader) }}" method="POST" class="inline"
                                          data-confirm="คุณแน่ใจที่จะลบเครื่องอ่านบัตรนี้? การลบจะไม่สามารถกู้คืนได้" data-confirm-ok="ลบ" data-confirm-tone="danger">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm" title="ลบเครื่องอ่านบัตร" aria-label="ลบเครื่องอ่านบัตร"><i class="fas fa-trash text-tr-danger" aria-hidden="true"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if($readers->hasPages())
                <div class="p-4">{{ $readers->appends(request()->except('page'))->links('components.royal.pagination') }}</div>
            @endif
        @endif
    </x-royal.card>
</div>
@endsection
