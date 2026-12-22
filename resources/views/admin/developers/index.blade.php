{{--
    นักพัฒนาซอฟต์แวร์ — โต๊ะอนุมัติ
    ข้อมูล: DeveloperApprovalController@index ส่ง $developers (หน้าละ 20), $stats, $currentStatus
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการนักพัฒนา')

@php
    $statusMeta = [
        'pending' => ['รออนุมัติ', 'warning', 'fa-hourglass-half'],
        'approved' => ['อนุมัติแล้ว', 'success', 'fa-circle-check'],
        'rejected' => ['ปฏิเสธ', 'danger', 'fa-circle-xmark'],
        'suspended' => ['ระงับ', 'neutral', 'fa-pause'],
    ];
    $search = trim((string) request('search'));
    $tabUrl = fn (?string $key) => route('admin.developers.index', array_filter(['status' => $key, 'search' => $search], fn ($v) => $v !== null && $v !== ''));
    $tabs = [['label' => 'ทั้งหมด', 'icon' => 'fa-list', 'href' => $tabUrl(null), 'active' => $currentStatus === 'all', 'count' => $stats['total'] ?? 0]];
    foreach ($statusMeta as $key => [$label, $tone, $icon]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'href' => $tabUrl($key), 'active' => $currentStatus === $key, 'count' => $stats[$key] ?? 0, 'hot' => $key === 'pending'];
    }
@endphp

@section('content')
<x-royal.page-header title="จัดการนักพัฒนา" icon="fa-code" sub="อนุมัติและจัดการบัญชีนักพัฒนาซอฟต์แวร์" />

<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format($stats['pending'] ?? 0), 'unit' => 'ราย', 'icon' => 'fa-hourglass-half', 'tone' => 'info'],
        ['label' => 'อนุมัติแล้ว', 'value' => number_format($stats['approved'] ?? 0), 'unit' => 'ราย', 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'นักพัฒนาทั้งหมด', 'value' => number_format($stats['total'] ?? 0), 'unit' => 'ราย', 'icon' => 'fa-users'],
    ]" />

    @if($developers->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะนักพัฒนา" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.developers.index')" search="search" placeholder="ชื่อ, อีเมล, LINE ID" :keep="['status']" />
            <x-royal.empty icon="fa-code" title="ไม่พบข้อมูลนักพัฒนา" />
        </section>
        {{ $developers->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$developers->pluck('id')" title="ตรวจใบสมัครนักพัฒนา" icon="fa-code">
        <section class="tr-card">
            <x-royal.tabs label="สถานะนักพัฒนา" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.developers.index')" search="search" placeholder="ชื่อ, อีเมล, LINE ID" :keep="['status']" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>นักพัฒนา</th><th>สถานะ</th><th class="num">ส่วนแบ่ง</th><th>วันที่สมัคร</th></tr></thead>
                    <tbody>
                        @foreach($developers as $developer)
                            @php [$stTh, $stTone, $stIcon] = $statusMeta[$developer->status] ?? [$developer->status, 'neutral', 'fa-circle']; @endphp
                            <tr data-row="{{ $developer->id }}">
                                <td data-label="นักพัฒนา"><span><button type="button" class="tr-rowlink" data-open="{{ $developer->id }}">{{ $developer->display_name }}</button><span class="sub break-all">{{ $developer->email }}</span></span></td>
                                <td data-label="สถานะ"><x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" /></td>
                                <td data-label="ส่วนแบ่ง" class="num">{{ number_format($developer->commission_rate, 2) }}%</td>
                                <td data-label="วันที่สมัคร" class="whitespace-nowrap"><span>{{ $developer->created_at?->format('d/m/Y') }}<span class="sub">{{ $developer->created_at?->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $developers->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($developers as $developer)
                @php [$stTh, $stTone, $stIcon] = $statusMeta[$developer->status] ?? [$developer->status, 'neutral', 'fa-circle']; @endphp
                <div data-detail="{{ $developer->id }}" hidden x-data="{ form: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <b class="text-base">{{ $developer->display_name }}</b>
                                <div class="tr-hint">{{ $developer->user?->name }}</div>
                            </div>
                            <x-royal.status :tone="$stTone" :icon="$stIcon" :label="$stTh" />
                        </div>

                        <dl class="tr-dl">
                            <div><dt>อีเมล</dt><dd class="break-all">{{ $developer->email }}</dd></div>
                            @if($developer->phone)<div><dt>เบอร์โทร</dt><dd class="tr-num">{{ $developer->phone }}</dd></div>@endif
                            @if($developer->line_id)<div><dt>LINE ID</dt><dd>{{ $developer->line_id }}</dd></div>@endif
                            @if($developer->company_name)<div><dt>บริษัท</dt><dd>{{ $developer->company_name }}</dd></div>@endif
                            <div><dt>เอกสาร KYC</dt><dd>{{ $developer->id_card_image ? 'แนบแล้ว (ดูในหน้าเต็ม)' : 'ไม่มีเอกสาร KYC' }}</dd></div>
                            <div><dt>ส่วนแบ่ง</dt><dd class="tr-num">{{ number_format($developer->commission_rate, 2) }}%</dd></div>
                            <div><dt>สมัครเมื่อ</dt><dd>{{ $developer->created_at?->format('d/m/Y H:i') }}</dd></div>
                            @if($developer->approved_at)<div><dt>อนุมัติเมื่อ</dt><dd>{{ $developer->approved_at->format('d/m/Y H:i') }}</dd></div>@endif
                        </dl>
                        @if($developer->bio)
                            <div class="rounded-lg bg-tr-sunken p-3">
                                <div class="tr-hint mb-1">ประวัติ/ผลงาน</div>
                                <p class="m-0 whitespace-pre-wrap break-words">{{ \Illuminate\Support\Str::limit($developer->bio, 300) }}</p>
                            </div>
                        @endif
                        @if($developer->rejection_reason)
                            <x-royal.alert tone="danger" title="เหตุผล">{{ $developer->rejection_reason }}</x-royal.alert>
                        @endif
                        <a href="{{ route('admin.developers.show', $developer) }}" class="tr-link"><i class="fas fa-up-right-from-square" aria-hidden="true"></i> เปิดหน้ารายละเอียดเต็ม</a>

                        @if($developer->status === 'pending')
                            <form id="reject-{{ $developer->id }}" method="POST" action="{{ route('admin.developers.reject', $developer) }}" x-show="form" x-cloak data-once>
                                @csrf
                                <label class="tr-label" for="rejection-{{ $developer->id }}">เหตุผลในการปฏิเสธ <span class="req">*</span></label>
                                <textarea id="rejection-{{ $developer->id }}" name="rejection_reason" rows="3" required maxlength="1000" class="tr-textarea" x-ref="reason"></textarea>
                            </form>
                        @elseif($developer->status === 'approved')
                            <form id="suspend-{{ $developer->id }}" method="POST" action="{{ route('admin.developers.suspend', $developer) }}" x-show="form" x-cloak data-once>
                                @csrf
                                <label class="tr-label" for="suspension-{{ $developer->id }}">เหตุผลในการระงับ <span class="req">*</span></label>
                                <textarea id="suspension-{{ $developer->id }}" name="suspension_reason" rows="3" required maxlength="1000" class="tr-textarea" x-ref="reason"></textarea>
                            </form>
                        @endif
                    </div>
                    @if($developer->status === 'pending')
                        <div class="tr-desk-f" x-show="! form">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="form = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-xmark" aria-hidden="true"></i> ปฏิเสธ</button>
                            <form method="POST" action="{{ route('admin.developers.approve', $developer) }}" data-confirm="ต้องการอนุมัติบัญชีนักพัฒนาของ {{ $developer->display_name }} ใช่หรือไม่?" data-confirm-ok="ยืนยันการอนุมัติ">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                            </form>
                        </div>
                        <div class="tr-desk-f" x-show="form" x-cloak>
                            <button type="button" class="tr-btn" @click="form = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $developer->id }}" class="tr-btn tr-btn-danger">ยืนยันการปฏิเสธ</button>
                        </div>
                    @elseif($developer->status === 'approved')
                        <div class="tr-desk-f" x-show="! form">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="form = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-pause" aria-hidden="true"></i> ระงับบัญชี</button>
                        </div>
                        <div class="tr-desk-f" x-show="form" x-cloak>
                            <button type="button" class="tr-btn" @click="form = false">ยกเลิก</button>
                            <button type="submit" form="suspend-{{ $developer->id }}" class="tr-btn tr-btn-danger">ยืนยันการระงับ</button>
                        </div>
                    @elseif($developer->status === 'suspended')
                        <div class="tr-desk-f">
                            <form method="POST" action="{{ route('admin.developers.unsuspend', $developer) }}" data-confirm="ยกเลิกการระงับบัญชีนี้ และกลับเป็นสถานะอนุมัติแล้ว?">
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-play" aria-hidden="true"></i> ยกเลิกการระงับ</button>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
