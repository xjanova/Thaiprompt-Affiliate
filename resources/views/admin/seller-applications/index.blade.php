{{--
 | คิวอนุมัติคำขอเปิดร้าน e-commerce (SELLER-07) — โต๊ะอนุมัติ
 | ตัวแปร: $applications (paginator ของ VendorStore status=pending พร้อม user), $recent (Collection ร้านที่เพิ่งอนุมัติ/ปฏิเสธ 30 วัน), $stats ['pending','active']
 | action: POST admin.seller-applications.approve / admin.seller-applications.reject (reason)
 --}}
@extends('layouts.admin-royal')

@section('title', 'คำขอเปิดร้าน e-commerce')

@php
    $tab = request('tab') === 'recent' ? 'recent' : 'pending';
    $tabs = [
        ['label' => 'รออนุมัติ', 'icon' => 'fa-clock', 'href' => route('admin.seller-applications.index'), 'active' => $tab === 'pending', 'count' => $stats['pending'], 'hot' => true],
        ['label' => 'ความเคลื่อนไหว 30 วันล่าสุด', 'icon' => 'fa-clock-rotate-left', 'href' => route('admin.seller-applications.index', ['tab' => 'recent']), 'active' => $tab === 'recent'],
    ];
    // แต่ละร้านติดขั้นไหน (KYC / เรียน / สอบ / บัญชี) — ชุดเดียวกับแอปแอดมินและหน้าผู้สมัคร
    $sellerApps = app(\App\Services\Seller\SellerApplicationService::class);
    $progress = $tab === 'pending' ? $applications->getCollection()->mapWithKeys(fn ($s) => [$s->id => $sellerApps->pendingProgress($s)]) : collect();
    $bizLabel = fn ($store) => $store->business_type === 'company' ? 'นิติบุคคล' : 'บุคคลธรรมดา';
@endphp

@section('content')
<x-royal.page-header title="คำขอเปิดร้าน e-commerce" icon="fa-store" sub="อนุมัติแล้วผู้ใช้จะกลายเป็นผู้ขาย และเข้าหลังร้านเพื่อทำ KYC/ลงสินค้าต่อได้ทันที">
    <a href="{{ route('admin.storefront.vendor-stores.index') }}" class="tr-btn"><i class="fas fa-shop" aria-hidden="true"></i> ร้านค้าทั้งหมด</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    <x-royal.stats :items="[
        ['label' => 'รออนุมัติ', 'value' => number_format($stats['pending']), 'unit' => 'คำขอ', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'ร้านที่เปิดอยู่', 'value' => number_format($stats['active']), 'unit' => 'ร้าน', 'icon' => 'fa-store', 'tone' => 'success'],
    ]" />

    {{-- โหมดอนุมัติ: อัตโนมัติ / รอแอดมิน (มีผลกับคำขอใหม่เท่านั้น) --}}
    <section class="tr-card p-4 md:px-[22px] flex flex-wrap items-center justify-between gap-3">
        <div class="flex-1 min-w-[240px]">
            <h2 class="m-0 text-base font-semibold"><i class="fas fa-sliders text-tr-gold-ink" aria-hidden="true"></i> โหมดอนุมัติคำขอเปิดร้าน</h2>
            <p class="tr-hint m-0 mt-1">
                @if($autoApprove)
                    <strong>อนุมัติอัตโนมัติ</strong> — สมาชิกที่สอบผ่านคอร์สผู้ขายแล้วจะเปิดร้านได้ทันที (ยังต้องผ่าน KYC ก่อนลงสินค้า) และแอดมินจะได้รับแจ้งเตือนที่กระดิ่ง
                @else
                    <strong>รอแอดมินอนุมัติ</strong> — คำขอใหม่ของคนที่ยังไม่ผ่าน KYC จะเข้าคิวด้านล่างจนกว่าแอดมินจะกดอนุมัติ
                @endif
                <br>สมาชิกที่ผ่าน KYC และสอบผ่านคอร์สผู้ขายแล้วได้รับอนุมัติทันทีทั้งสองโหมด (รวมคำขอที่ค้างอยู่เมื่อ KYC ผ่าน)
                <br>การสลับโหมดไม่ได้อนุมัติคำขอที่ค้างอยู่ให้ ต้องกดอนุมัติเอง หรือรอเจ้าของร้านผ่าน KYC
            </p>
        </div>
        {{-- ค่าโหมดมาจากปุ่มที่กด → ห้ามตั้ง disabled ให้ปุ่มตอน submit (เบราว์เซอร์จะไม่ส่งค่าปุ่มนั้น) กันกดซ้ำใช้ data-once --}}
        <form method="POST" action="{{ route('admin.seller-applications.settings') }}" data-once class="flex flex-wrap gap-2">
            @csrf
            <button type="submit" name="auto_approve" value="0" class="tr-btn {{ $autoApprove ? '' : 'tr-btn-primary' }}" @disabled(! $autoApprove)>
                <i class="fas fa-user-check" aria-hidden="true"></i> รอแอดมินอนุมัติ
            </button>
            <button type="submit" name="auto_approve" value="1" class="tr-btn {{ $autoApprove ? 'tr-btn-primary' : '' }}" @disabled($autoApprove)>
                <i class="fas fa-bolt" aria-hidden="true"></i> อนุมัติอัตโนมัติ
            </button>
        </form>
    </section>

    @if($tab === 'recent')
        <section class="tr-card">
            <x-royal.tabs label="คำขอเปิดร้าน" :items="$tabs" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ร้าน</th><th>เจ้าของ</th><th>ผล</th><th>เมื่อ</th></tr></thead>
                    <tbody>
                        @forelse($recent as $store)
                            <tr>
                                <td data-label="ร้าน"><a href="{{ route('admin.storefront.vendor-stores.show', $store->id) }}" class="tr-link font-semibold">{{ $store->store_name }}</a></td>
                                <td data-label="เจ้าของ">{{ $store->user?->name ?? '-' }}</td>
                                <td data-label="ผล">
                                    @if($store->status === 'active')
                                        <x-royal.status tone="success" icon="fa-circle-check" label="เปิดอยู่" />
                                    @else
                                        <x-royal.status tone="neutral" icon="fa-ban" label="ปิด/ปฏิเสธ" :title="$store->suspension_reason" />
                                    @endif
                                </td>
                                <td data-label="เมื่อ" class="whitespace-nowrap"><span>{{ $store->updated_at?->format('d/m/Y') }}<span class="sub">{{ $store->updated_at?->format('H:i') }} น.</span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty title="ยังไม่มีความเคลื่อนไหวใน 30 วันล่าสุด" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($applications->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="คำขอเปิดร้าน" :items="$tabs" />
            <x-royal.empty icon="fa-circle-check" title="ไม่มีคำขอที่รออนุมัติ" />
        </section>
        {{ $applications->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$applications->pluck('id')" title="ตรวจคำขอเปิดร้าน" icon="fa-store">
        <section class="tr-card">
            <x-royal.tabs label="คำขอเปิดร้าน" :items="$tabs" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ร้าน</th><th>เจ้าของ</th><th>ยังไม่อนุมัติเพราะ</th><th>ยื่นเมื่อ</th></tr></thead>
                    <tbody>
                        @foreach($applications as $store)
                            <tr data-row="{{ $store->id }}">
                                <td data-label="ร้าน"><span><button type="button" class="tr-rowlink" data-open="{{ $store->id }}">{{ $store->store_name }}</button><span class="sub">{{ $bizLabel($store) }}</span></span></td>
                                <td data-label="เจ้าของ"><span>{{ $store->user?->name ?? 'ไม่พบบัญชีเจ้าของ' }}<span class="sub break-all">{{ $store->user?->email }}</span></span></td>
                                <td data-label="ยังไม่อนุมัติเพราะ">
                                    <span class="flex flex-wrap gap-1">
                                        @foreach($progress[$store->id]['reasons'] ?? [] as $reason)<x-royal.status tone="warning" icon="fa-clock" :label="$reason" />@endforeach
                                    </span>
                                </td>
                                <td data-label="ยื่นเมื่อ" class="whitespace-nowrap"><span>{{ $store->updated_at?->format('d/m/Y') }}<span class="sub">{{ $store->updated_at?->format('H:i') }} น.</span></span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $applications->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($applications as $store)
                @php $owner = $store->user; @endphp
                <div data-detail="{{ $store->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <b class="text-base">{{ $store->store_name }}</b>
                            <x-royal.status value="pending" label="รออนุมัติ" />
                        </div>

                        @if($info = $progress[$store->id] ?? null)
                            <section class="space-y-2" aria-label="ขั้นตอนก่อนอนุมัติ">
                                <b class="text-sm">ขั้นตอนก่อนอนุมัติ</b>
                                <ol class="m-0 list-none space-y-2 p-0">
                                    @foreach($info['steps'] as $step)
                                        <li class="flex items-start justify-between gap-3">
                                            <span class="min-w-0 text-sm">{{ $loop->iteration }}. {{ $step['label'] }}<span class="block tr-hint">{{ $step['detail'] }}</span></span>
                                            @if($step['state'] === 'done')<x-royal.status tone="success" icon="fa-circle-check" label="ผ่านแล้ว" />
                                            @elseif($step['state'] === 'todo')<x-royal.status tone="warning" icon="fa-circle-exclamation" label="ยังไม่ผ่าน" />
                                            @else<x-royal.status tone="info" icon="fa-clock" label="รอ" />@endif
                                        </li>
                                    @endforeach
                                </ol>
                            </section>
                        @endif
                        @if($owner?->blocked_at)<x-royal.alert tone="danger">บัญชีเจ้าของถูกระงับ</x-royal.alert>@endif
                        @if($owner?->trashed())<x-royal.alert tone="danger">บัญชีเจ้าของถูกลบแล้ว</x-royal.alert>@endif

                        <dl class="tr-dl">
                            <div><dt>ประเภท</dt><dd>{{ $bizLabel($store) }}</dd></div>
                            @if($store->business_type === 'company' && $store->company_name)
                                <div><dt>ชื่อบริษัท</dt><dd>{{ $store->company_name }} ({{ $store->tax_id }})</dd></div>
                            @endif
                            <div><dt>ที่อยู่ร้าน</dt><dd>{{ $store->store_address }} {{ $store->store_city }} {{ $store->store_state }} {{ $store->store_postal_code }}</dd></div>
                            <div><dt>โทรร้าน</dt><dd class="tr-num">{{ $store->store_phone ?? '-' }}</dd></div>
                            @if($store->store_description)
                                <div><dt>รายละเอียด</dt><dd>{{ \Illuminate\Support\Str::limit($store->store_description, 200) }}</dd></div>
                            @endif
                            <div><dt>ยื่นเมื่อ</dt><dd>{{ $store->updated_at?->format('d/m/Y H:i') }}</dd></div>
                            <div><dt>ข้อตกลงผู้ขาย</dt><dd>{{ \App\Support\Seller\SellerAgreement::acceptedBy($store) ? 'ยอมรับแล้ว '.$store->seller_terms_accepted_at?->format('d/m/Y H:i') : 'ยังไม่ได้ยอมรับฉบับปัจจุบัน' }}</dd></div>
                        </dl>

                        <dl class="tr-dl border-t border-tr-gold-line">
                            @if($owner)
                                <div><dt>เจ้าของ</dt><dd>{{ $owner->name }}<span class="block tr-hint">{{ $owner->email }} · {{ $owner->member_number }}</span></dd></div>
                                <div><dt>บทบาท</dt><dd>{{ $owner->role }}</dd></div>
                                <div><dt>KYC</dt><dd>{{ $owner->kyc_status ?? 'ยังไม่ส่ง' }}</dd></div>
                            @else
                                <div><dt>เจ้าของ</dt><dd>ไม่พบบัญชีเจ้าของ</dd></div>
                            @endif
                        </dl>
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <a href="{{ route('admin.storefront.vendor-stores.show', $store->id) }}" class="tr-link"><i class="fas fa-store" aria-hidden="true"></i> รายละเอียดร้าน</a>
                            @if($owner)<a href="{{ route('admin.users.show', $owner->id) }}" class="tr-link"><i class="fas fa-user" aria-hidden="true"></i> ดูข้อมูลผู้ใช้</a>@endif
                        </div>

                        <form id="reject-{{ $store->id }}" method="POST" action="{{ route('admin.seller-applications.reject', $store->id) }}" x-show="rejecting" x-cloak data-once>
                            @csrf
                            <label class="tr-label" for="reason-{{ $store->id }}">เหตุผลที่ปฏิเสธ (ผู้สมัครจะเห็นข้อความนี้) <span class="req">*</span></label>
                            <textarea id="reason-{{ $store->id }}" name="reason" rows="3" maxlength="500" required class="tr-textarea" x-ref="reason"></textarea>
                        </form>
                    </div>
                    <div class="tr-desk-f" x-show="! rejecting">
                        <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })"><i class="fas fa-ban" aria-hidden="true"></i> ปฏิเสธ</button>
                        <form method="POST" action="{{ route('admin.seller-applications.approve', $store->id) }}" data-confirm="อนุมัติร้าน {{ $store->store_name }} ?">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-success disabled:cursor-not-allowed disabled:opacity-50" @disabled(! ($info['can_approve'] ?? true)) @if(! ($info['can_approve'] ?? true)) title="{{ $info['next'] }}" @endif><i class="fas fa-check" aria-hidden="true"></i> อนุมัติ</button>
                        </form>
                    </div>
                    <div class="tr-desk-f" x-show="rejecting" x-cloak>
                        <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                        <button type="submit" form="reject-{{ $store->id }}" class="tr-btn tr-btn-danger">ยืนยันปฏิเสธ</button>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
    @endif
</div>
@endsection
