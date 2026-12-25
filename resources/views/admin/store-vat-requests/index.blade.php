@extends('layouts.admin-royal')

@section('title', 'ตรวจคำขอ VAT ของร้าน')

@php
    $tabMeta = [
        'pending' => ['รอตรวจ', 'fa-clock', true],
        'approved' => ['อนุมัติแล้ว', 'fa-circle-check', false],
        'rejected' => ['ไม่ผ่าน', 'fa-circle-xmark', false],
    ];
    $tabs = [];
    foreach ($tabMeta as $key => [$label, $icon, $hot]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'hot' => $hot, 'count' => $counts[$key] ?? 0, 'active' => $tab === $key,
            'href' => route('admin.store-vat-requests.index', array_filter(['status' => $key, 'q' => $search]))];
    }
@endphp

@section('content')
<x-royal.page-header title="ตรวจคำขอ VAT ของร้าน" icon="fa-file-invoice"
                     sub="ร้านจด VAT ไม่โดนหัก 3% ตอนถอน · เทียบเลขและชื่อกับทะเบียนกรมสรรพากรก่อนอนุมัติทุกครั้ง" />

<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif

    @if($requests->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอ" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.store-vat-requests.index')" search="q" placeholder="ชื่อร้าน / ชื่อตามทะเบียน / เลข 13 หลัก" :keep="['status']" />
            <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอในสถานะนี้" />
        </section>
        {{ $requests->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$requests->pluck('id')" title="ตรวจคำขอ" icon="fa-file-invoice">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำขอ" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.store-vat-requests.index')" search="q" placeholder="ชื่อร้าน / ชื่อตามทะเบียน / เลข 13 หลัก" :keep="['status']" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ร้าน</th><th>ชื่อตามทะเบียน</th><th>เลขผู้เสียภาษี</th><th>ส่งเมื่อ</th></tr></thead>
                    <tbody>
                        @foreach($requests as $r)
                            <tr data-row="{{ $r->id }}">
                                <td data-label="ร้าน"><span><button type="button" class="tr-rowlink" data-open="{{ $r->id }}">{{ $r->store?->store_name ?? 'ร้านถูกลบแล้ว' }}</button><span class="sub break-all">{{ $r->user?->name }}</span></span></td>
                                <td data-label="ชื่อตามทะเบียน">{{ $r->registered_name }}</td>
                                <td data-label="เลขผู้เสียภาษี"><span><span class="tr-num">{{ $r->tax_id }}</span>@if($duplicates[$r->id]->isNotEmpty())<span class="sub text-tr-danger">ซ้ำกับร้านอื่น</span>@endif</span></td>
                                <td data-label="ส่งเมื่อ" class="whitespace-nowrap">{{ $r->created_at?->format('d/m/Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $requests->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($requests as $r)
                @php($documentUrl = route('admin.store-vat-requests.document', $r->id))
                <div data-detail="{{ $r->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        @if($duplicates[$r->id]->isNotEmpty())
                            <x-royal.alert tone="danger">เลขนี้อยู่กับร้านของเจ้าของคนอื่น:
                                {{ $duplicates[$r->id]->map(fn ($s) => $s->store_name.($s->vat_registered ? ' (จด VAT)' : ''))->implode(', ') }}</x-royal.alert>
                        @endif

                        <div>
                            <button type="button" class="block w-full min-h-[120px] rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" @click="$dispatch('desk-zoom', @js($documentUrl))" aria-label="ขยายรูป ภ.พ.20">
                                <img src="{{ $documentUrl }}" alt="รูป ภ.พ.20" loading="lazy" class="w-full object-contain" style="max-height:340px;">
                            </button>
                            <p class="tr-help">กดที่รูปเพื่อเปิดขนาดเต็ม</p>
                        </div>

                        <dl class="tr-dl">
                            <div><dt>เลขผู้เสียภาษี</dt><dd class="tr-num font-bold tracking-wider">{{ $r->tax_id }}</dd></div>
                            <div><dt>ชื่อตามทะเบียน</dt><dd class="font-bold">{{ $r->registered_name }}</dd></div>
                            <div><dt>ร้าน</dt><dd>{{ $r->store?->store_name ?? 'ร้านถูกลบแล้ว' }}@if($r->store?->company_name)<span class="block tr-hint">{{ $r->store->company_name }}</span>@endif</dd></div>
                            <div><dt>เจ้าของร้าน</dt><dd>{{ $r->user?->name ?? 'ไม่พบผู้ใช้' }}<span class="block tr-hint">{{ $r->user?->email }}</span></dd></div>
                            @if($r->reviewed_at)
                                <div><dt>ตรวจโดย</dt><dd>{{ $r->reviewer?->name ?? '-' }}<span class="block tr-hint">{{ $r->reviewed_at->format('d/m/Y H:i') }}</span></dd></div>
                            @endif
                        </dl>

                        @if($r->reject_reason)
                            <x-royal.alert tone="danger">เหตุผลที่ไม่ผ่าน: {{ $r->reject_reason }}</x-royal.alert>
                        @endif

                        @if($r->status === 'pending')
                            <a href="{{ \App\Services\Shop\StoreVatRequestService::REGISTRY_URL }}" target="_blank" rel="noopener noreferrer" class="tr-btn w-full">
                                <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> เปิดหน้าค้นหาของกรมสรรพากร
                            </a>
                            <form id="approve-{{ $r->id }}" method="POST" action="{{ route('admin.store-vat-requests.approve', $r->id) }}" x-show="! rejecting" data-once>
                                @csrf
                                <label class="flex items-start gap-2 cursor-pointer">
                                    <input type="checkbox" name="registry_checked" value="1" required class="mt-1">
                                    <span>ตรวจแล้ว เลขและชื่อตรงกับทะเบียนกรมสรรพากร และสถานะยังเป็นผู้ประกอบการ VAT</span>
                                </label>
                            </form>
                            <form id="reject-{{ $r->id }}" method="POST" action="{{ route('admin.store-vat-requests.reject', $r->id) }}" x-show="rejecting" x-cloak data-once>
                                @csrf
                                <label for="reason-{{ $r->id }}" class="tr-label">เหตุผล (ร้านจะเห็นข้อความนี้) <span class="req">*</span></label>
                                <textarea id="reason-{{ $r->id }}" name="reason" rows="3" maxlength="500" required class="tr-textarea" x-ref="reason"
                                          placeholder="เช่น ไม่พบเลขนี้ในทะเบียน / ชื่อไม่ตรงกับ ภ.พ.20 / รูปไม่ชัด"></textarea>
                            </form>
                        @endif
                    </div>

                    @if($r->status === 'pending')
                        <div class="tr-desk-f" x-show="! rejecting">
                            <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => $refs.reason.focus())"><i class="fas fa-xmark" aria-hidden="true"></i> ไม่ผ่าน</button>
                            <button type="submit" form="approve-{{ $r->id }}" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ VAT</button>
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $r->id }}" class="tr-btn tr-btn-danger">ยืนยันว่าไม่ผ่าน</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @include('admin.partials.desk-zoom')
    @endif
</div>
@endsection
