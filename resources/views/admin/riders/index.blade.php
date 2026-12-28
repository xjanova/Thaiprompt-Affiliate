{{--
 | จัดการไรเดอร์ (admin.riders.index) — ธีม V4
 | ตัวแปรจาก Admin\RiderController@index: $riders (paginator), $stats{total,pending,approved,rejected,suspended,online,busy,needs_review}, $pageTitle
 | ตัวกรอง GET: search, status, availability, vehicle_type, needs_review=1
 | ปุ่มจัดการส่งฟอร์ม POST จริงผ่านโมดัลยืนยัน (controller ตอบ redirect back + flash)
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'จัดการไรเดอร์')

@section('content')
@include('admin.riders.partials.v4-kit')
@php
    $vehicleIcons = ['motorcycle' => 'fa-motorcycle', 'car' => 'fa-car', 'bicycle' => 'fa-bicycle', 'walk' => 'fa-person-walking'];
    $vehicleNames = \App\Services\RiderAccountService::VEHICLE_TYPES;
    $hasFilter = request()->hasAny(['search', 'status', 'availability', 'vehicle_type', 'needs_review']);
@endphp
<x-royal.page-header title="ไรเดอร์ทั้งหมด" icon="fa-motorcycle" sub="ตรวจใบสมัคร ดูเอกสาร ระงับ/ปลดระงับ และติดตามตำแหน่งไรเดอร์">
    <a href="{{ route('admin.riders.settings') }}" class="tr-btn"><i class="fas fa-sliders" aria-hidden="true"></i> ตั้งค่าค่าส่ง</a>
    <a href="{{ route('admin.riders.pending') }}" class="tr-btn tr-btn-primary"><i class="fas fa-user-clock" aria-hidden="true"></i> รออนุมัติ</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5" x-data="{}">

    <x-royal.stats :items="[
        ['label' => 'ไรเดอร์ทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'icon' => 'fa-users', 'href' => route('admin.riders.index')],
        ['label' => 'พร้อมรับงาน', 'value' => number_format($stats['online'] ?? 0), 'icon' => 'fa-signal', 'tone' => 'success', 'href' => route('admin.riders.index', ['availability' => 'online'])],
        ['label' => 'กำลังส่งงาน', 'value' => number_format($stats['busy'] ?? 0), 'icon' => 'fa-motorcycle', 'tone' => 'info', 'href' => route('admin.riders.index', ['availability' => 'busy'])],
        ['label' => 'เอกสารเปลี่ยน รอตรวจซ้ำ', 'value' => number_format($stats['needs_review'] ?? 0), 'icon' => 'fa-file-circle-exclamation', 'tone' => 'info', 'href' => route('admin.riders.index', ['needs_review' => 1])],
    ]" />

    <section class="tr-card tp-card !p-0">
        @php
            $trTabs = [['label' => 'ทั้งหมด', 'href' => route('admin.riders.index'), 'active' => ! request()->filled('status'), 'count' => $stats['total'] ?? 0, 'icon' => 'fa-list']];
            foreach (['pending' => ['รอตรวจสอบ', 'fa-clock'], 'approved' => ['อนุมัติแล้ว', 'fa-circle-check'], 'suspended' => ['ถูกระงับ', 'fa-ban'], 'rejected' => ['ถูกปฏิเสธ', 'fa-circle-xmark']] as $v => [$l, $ic]) {
                $trTabs[] = ['label' => $l, 'href' => route('admin.riders.index', ['status' => $v]), 'active' => request('status') === $v, 'count' => $stats[$v] ?? 0, 'icon' => $ic, 'hot' => $v === 'pending'];
            }
        @endphp
        <x-royal.tabs label="สถานะบัญชีไรเดอร์" :items="$trTabs" />
        <x-royal.toolbar :action="route('admin.riders.index')" search="search" placeholder="ชื่อ เบอร์โทร เลขบัตร ทะเบียนรถ หรืออีเมล">
            <select name="status" class="tr-select" aria-label="สถานะบัญชี">
                <option value="">ทุกสถานะบัญชี</option>
                @foreach (['pending' => 'รอตรวจสอบ', 'approved' => 'อนุมัติแล้ว', 'rejected' => 'ถูกปฏิเสธ', 'suspended' => 'ถูกระงับ', 'inactive' => 'ไม่ใช้งาน'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="availability" class="tr-select" aria-label="สถานะรับงาน">
                <option value="">ทุกสถานะรับงาน</option>
                @foreach (['online' => 'พร้อมรับงาน', 'busy' => 'กำลังส่งงาน', 'offline' => 'ออฟไลน์'] as $value => $label)
                    <option value="{{ $value }}" @selected(request('availability') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="vehicle_type" class="tr-select" aria-label="ยานพาหนะ">
                <option value="">ทุกยานพาหนะ</option>
                @foreach ($vehicleNames as $value => $label)
                    <option value="{{ $value }}" @selected(request('vehicle_type') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <label class="tr-check-row"><input type="checkbox" class="tr-check" name="needs_review" value="1" @checked(request()->boolean('needs_review'))> เฉพาะเอกสารรอตรวจซ้ำ</label>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ไรเดอร์</th>
                        <th>ติดต่อ / ยานพาหนะ</th>
                        <th>ผลงาน</th>
                        <th>สถานะ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($riders as $rider)
                        <tr>
                            <td data-label="ไรเดอร์">
                                <div class="flex items-center gap-2.5">
                                    @if ($rider->profile_image)
                                        <img class="w-10 h-10 rounded-full object-cover flex-none" src="{{ route('admin.riders.document', [$rider, 'profile']) }}" alt="" loading="lazy"
>
                                    @else
                                        <span class="grid shrink-0 place-items-center border border-tr-gold-line bg-tr-raised text-tr-gold-ink w-10 h-10 rounded-full font-bold">{{ mb_substr($rider->full_name ?: 'R', 0, 1) }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.riders.show', $rider) }}" class="tr-link">{{ $rider->full_name }}</a>
                                        <div class="text-xs text-tr-muted">#{{ $rider->id }} · สมัคร {{ $rider->created_at?->thaidate('j M Y') }}</div>
                                        @if (in_array($rider->id, $vehicleRequestRiderIds, false))
                                            <div class="mt-1">@include('admin.riders.partials.pill', ['pillTone' => 'warn', 'pillText' => 'ขอเปลี่ยนรถ รออนุมัติ', 'pillIcon' => 'fa-motorcycle', 'pillTitle' => null])</div>
                                        @endif
                                        @if ($rider->documents_changed_at)
                                            <div class="mt-1">@include('admin.riders.partials.pill', ['pillTone' => 'info', 'pillText' => 'เอกสารเปลี่ยน รอตรวจ', 'pillIcon' => 'fa-file-circle-exclamation', 'pillTitle' => null])</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td data-label="ติดต่อ">
                                <div><a href="tel:{{ $rider->phone }}" class="tr-link">{{ $rider->phone }}</a></div>
                                <div class="text-xs text-tr-muted overflow-hidden text-ellipsis max-w-[220px] whitespace-nowrap">{{ $rider->user?->email ?? '-' }}</div>
                                <div class="text-xs mt-1">
                                    <i class="fas {{ $vehicleIcons[$rider->vehicle_type] ?? 'fa-question' }} text-tr-muted"></i>
                                    {{ $rider->vehicle_type_text }} @if ($rider->vehicle_plate)<span class="tr-num text-tr-muted">· {{ $rider->vehicle_plate }}</span>@endif
                                </div>
                            </td>
                            <td data-label="ผลงาน">
                                <div><i class="fas fa-star text-tr-gold-ink"></i> <b class="tr-num">{{ number_format((float) $rider->rating, 1) }}</b> <span class="text-xs text-tr-muted">({{ number_format((int) $rider->rating_count) }})</span></div>
                                <div class="text-xs text-tr-muted">สำเร็จ <b class="tr-num text-tr-ink">{{ number_format((int) $rider->completed_jobs) }}</b> / {{ number_format((int) $rider->total_jobs) }} งาน</div>
                            </td>
                            <td data-label="สถานะ">
                                <div class="flex flex-col items-start gap-1">
                                    @include('admin.riders.partials.status', ['statusKind' => 'rider', 'statusValue' => $rider->status, 'statusLabel' => null])
                                    @if ($rider->status === 'approved')
                                        @include('admin.riders.partials.status', ['statusKind' => 'availability', 'statusValue' => $rider->availability, 'statusLabel' => null])
                                    @endif
                                </div>
                            </td>
                            <td class="act">
                                <a href="{{ route('admin.riders.show', $rider) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                @component('admin.users._row-menu')
                                    <a href="{{ route('admin.riders.locations', $rider) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="ตำแหน่ง GPS"><i class="fas fa-location-crosshairs" aria-hidden="true"></i><span>ตำแหน่ง GPS</span></a>
                                    @if ($rider->status === 'pending')
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="อนุมัติ"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.approve', $rider), 'title' => 'อนุมัติไรเดอร์ '.$rider->full_name, 'message' => 'ระบบจะตรวจว่ามีเอกสารที่บังคับครบก่อนอนุมัติ ไรเดอร์จะได้รับแจ้งเตือนในแอปทันที', 'reason' => 'none', 'confirm' => 'อนุมัติ', 'tone' => 'ok', 'icon' => 'fa-circle-check']))">
                                            <i class="fas fa-check" aria-hidden="true"></i><span>อนุมัติ</span>
                                        </button>
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="ปฏิเสธ"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.reject', $rider), 'title' => 'ปฏิเสธใบสมัคร '.$rider->full_name, 'message' => 'ไรเดอร์จะเห็นเหตุผลนี้ในแอป และแก้ไขแล้วส่งใหม่ได้', 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ไม่อนุมัติ', 'placeholder' => 'เช่น รูปบัตรประชาชนไม่ชัด กรุณาถ่ายใหม่', 'confirm' => 'ปฏิเสธ', 'tone' => 'bad', 'icon' => 'fa-circle-xmark']))">
                                            <i class="fas fa-xmark" aria-hidden="true"></i><span>ปฏิเสธ</span>
                                        </button>
                                    @elseif ($rider->status === 'approved')
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="ระงับ"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.suspend', $rider), 'title' => 'ระงับไรเดอร์ '.$rider->full_name, 'message' => "ไรเดอร์จะถูกบังคับออฟไลน์ทันที\nงานที่ยังไม่รับของจะคืนเข้าคิว — งานที่รับของแล้วต้องมอบหมายไรเดอร์ใหม่", 'reason' => 'required', 'reasonLabel' => 'เหตุผลที่ระงับ', 'confirm' => 'ระงับ', 'tone' => 'bad', 'icon' => 'fa-ban']))">
                                            <i class="fas fa-ban" aria-hidden="true"></i><span>ระงับ</span>
                                        </button>
                                    @elseif ($rider->status === 'suspended')
                                        <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" title="ยกเลิกการระงับ"
                                                @click="$dispatch('w1-action', @js(['url' => route('admin.riders.toggle-active', $rider), 'title' => 'ยกเลิกการระงับ '.$rider->full_name, 'message' => 'บัญชีกลับเป็น "อนุมัติแล้ว" แต่ยังออฟไลน์ ไรเดอร์ต้องกดเปิดรับงานเอง', 'reason' => 'none', 'confirm' => 'ยกเลิกการระงับ', 'tone' => 'ok', 'icon' => 'fa-unlock']))">
                                            <i class="fas fa-unlock" aria-hidden="true"></i><span>ยกเลิกการระงับ</span>
                                        </button>
                                    @endif
                                @endcomponent
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty icon="fa-motorcycle" :title="$hasFilter ? 'ไม่พบไรเดอร์ตามเงื่อนไขที่เลือก' : 'ยังไม่มีไรเดอร์สมัครเข้ามา'" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{ $riders->links('components.royal.pagination') }}
</div>
@endsection
