@extends('layouts.admin-royal')

@section('title', 'ยืนยันบัญชีรับเงิน')

@php
    // 🏦 (2026-12-21) คิวยืนยันบัญชีรับเงิน — แอดมินเทียบชื่อบัญชีกับชื่อที่ผ่าน KYC + ดูรูปหน้าสมุดบัญชี แล้วกดยืนยัน/ไม่ผ่าน
    $tabMeta = [
        'pending' => ['รอตรวจ', 'fa-clock', true],
        'needs_proof' => ['ยังไม่ส่งรูป', 'fa-image', false],
        'rejected' => ['ไม่ผ่าน', 'fa-circle-xmark', false],
        'verified' => ['ยืนยันแล้ว', 'fa-circle-check', false],
    ];
    $tabs = [];
    foreach ($tabMeta as $key => [$label, $icon, $hot]) {
        $tabs[] = ['label' => $label, 'icon' => $icon, 'hot' => $hot, 'count' => $counts[$key] ?? 0, 'active' => $tab === $key,
            'href' => route('admin.payout-accounts.index', array_filter(['status' => $key, 'q' => $search]))];
    }
    $typeLabel = ['bank_transfer' => 'บัญชีธนาคาร', 'promptpay' => 'พร้อมเพย์', 'paypal' => 'PayPal'];
@endphp

@section('content')
<x-royal.page-header title="ยืนยันบัญชีรับเงิน" icon="fa-user-check"
                     sub="ตรวจรูปหน้าสมุดบัญชี / ภาพหน้าจอแอปธนาคาร · ชื่อบัญชีต้องตรงกับชื่อที่ผ่าน KYC ก่อนให้ถอนเงิน" />

{{-- กดอะไรในแผงรายละเอียด = จำรายการไว้ใน ?open= เผื่อส่งฟอร์มไม่ผ่านจะกลับมาที่รายการเดิม --}}
<div class="space-y-4 md:space-y-5"
     @click="const d = $event.target.closest('[data-detail]'); if (d) { const u = new URL(location); u.searchParams.set('open', d.dataset.detail); history.replaceState(null, '', u); }">
    @unless($requireVerifiedBank)
        <x-royal.alert tone="warning">ตอนนี้ปิดการบังคับอยู่ (withdraw_require_verified_bank) — ผู้ใช้ยื่นคำขอด้วยบัญชีที่ยังไม่ยืนยันได้ แต่จะอนุมัติได้หลังยืนยันบัญชีแล้วเท่านั้น</x-royal.alert>
    @endunless

    <x-royal.stats :items="[
        ['label' => 'บัญชีรอตรวจ', 'value' => number_format($counts['pending'] ?? 0), 'unit' => 'บัญชี', 'icon' => 'fa-clock', 'tone' => 'info'],
        ['label' => 'ยังไม่ส่งรูป', 'value' => number_format($counts['needs_proof'] ?? 0), 'unit' => 'บัญชี', 'icon' => 'fa-image'],
        ['label' => 'ยืนยันแล้ว', 'value' => number_format($counts['verified'] ?? 0), 'unit' => 'บัญชี', 'icon' => 'fa-circle-check', 'tone' => 'success'],
    ]" />

    @if($rows->isEmpty())
        <section class="tr-card">
            <x-royal.tabs label="สถานะบัญชี" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.payout-accounts.index')" search="q" placeholder="ชื่อ / อีเมล / เลขบัญชี" :keep="['status']" />
            <x-royal.empty icon="fa-circle-check" title="ไม่มีบัญชีในสถานะนี้" />
        </section>
        {{ $accounts->links('components.royal.pagination') }}
    @else
    <x-royal.desk :ids="$accounts->pluck('id')" title="ตรวจบัญชี" icon="fa-building-columns">
        <section class="tr-card">
            <x-royal.tabs label="สถานะบัญชี" :items="$tabs" />
            <x-royal.toolbar :action="route('admin.payout-accounts.index')" search="q" placeholder="ชื่อ / อีเมล / เลขบัญชี" :keep="['status']" />
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ผู้ใช้</th><th>บัญชีรับเงิน</th><th>เทียบชื่อ KYC</th><th>{{ $tab === 'pending' ? 'ส่งเมื่อ' : 'เพิ่มเมื่อ' }}</th></tr></thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php
                                $account = $row['account'];
                                $when = $tab === 'pending' ? $account->verification_submitted_at : $account->created_at;
                            @endphp
                            <tr data-row="{{ $account->id }}">
                                <td data-label="ผู้ใช้"><span><button type="button" class="tr-rowlink" data-open="{{ $account->id }}">{{ $account->user?->name ?? 'ไม่พบผู้ใช้' }}</button><span class="sub break-all">{{ $account->user?->email }}</span></span></td>
                                <td data-label="บัญชีรับเงิน"><span>{{ $account->type === 'bank_transfer' ? ($account->bank_name ?: '-') : ($typeLabel[$account->type] ?? $account->type) }}<span class="sub tr-num break-all">{{ $account->type === 'paypal' ? $account->paypal_email : $account->account_number }}</span></span></td>
                                <td data-label="เทียบชื่อ KYC">
                                    @if($row['name_match'] === true)<x-royal.status tone="success" icon="fa-check" label="ตรง" />
                                    @elseif($row['name_match'] === false)<x-royal.status tone="danger" icon="fa-xmark" label="ไม่ตรง" />
                                    @else<x-royal.status tone="neutral" icon="fa-circle-question" label="เทียบไม่ได้" />@endif
                                </td>
                                <td data-label="{{ $tab === 'pending' ? 'ส่งเมื่อ' : 'เพิ่มเมื่อ' }}" class="whitespace-nowrap">
                                    @if($when)<span>{{ $when->format('d/m/Y') }}<span class="sub">{{ $when->format('H:i') }} น.</span></span>@else - @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $accounts->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($rows as $row)
                @php
                    /** @var \App\Models\PaymentMethod $account */
                    $account = $row['account'];
                    $owner = $account->user;
                    $hasProof = filled($account->verification_proof_path);
                    $canVerify = ! $account->is_verified && $hasProof;
                    $canReject = $account->verification_state !== 'rejected';
                    $proofUrl = route('admin.payout-accounts.proof', $account->id);
                @endphp
                <div data-detail="{{ $account->id }}" hidden x-data="{ rejecting: false }">
                    <div class="tr-desk-b space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="tr-pill">{{ $typeLabel[$account->type] ?? $account->type }}</span>
                            <x-royal.status :tone="match ($account->verification_state) { 'verified' => 'success', 'rejected' => 'danger', default => 'warning' }"
                                            :icon="match ($account->verification_state) { 'verified' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark', default => 'fa-clock' }"
                                            :label="$account->verification_label" />
                        </div>

                        @if($row['name_match'] === true)
                            <x-royal.alert tone="success" icon="fa-check">ชื่อตรงกับ KYC</x-royal.alert>
                        @elseif($row['name_match'] === false)
                            <x-royal.alert tone="danger">ชื่อไม่ตรงกับ KYC — ตรวจให้ดี</x-royal.alert>
                        @endif

                        {{-- รูปหลักฐาน --}}
                        <div>
                            @if($hasProof)
                                <button type="button" class="block w-full min-h-[120px] rounded-lg overflow-hidden border border-tr-border bg-tr-sunken cursor-zoom-in" @click="$dispatch('desk-zoom', @js($proofUrl))" aria-label="ขยายรูปหลักฐาน">
                                    <img src="{{ $proofUrl }}" alt="รูปหน้าสมุดบัญชี" loading="lazy" class="w-full object-contain" style="max-height:340px;">
                                </button>
                                <p class="tr-help">กดที่รูปเพื่อเปิดขนาดเต็ม · ส่งเมื่อ {{ $account->verification_submitted_at?->format('d/m/Y H:i') ?? '-' }}</p>
                            @else
                                <div class="flex h-40 items-center justify-center rounded-xl border-2 border-dashed border-tr-border text-tr-muted">ผู้ใช้ยังไม่ได้ส่งรูป</div>
                            @endif
                        </div>

                        <dl class="tr-dl">
                            <div><dt>ชื่อบัญชี</dt><dd class="font-bold">{{ $account->type === 'paypal' ? $account->paypal_email : ($account->account_name ?: '-') }}</dd></div>
                            <div><dt>ชื่อที่ผ่าน KYC</dt><dd class="font-bold {{ $row['kyc_name'] ? '' : 'text-tr-muted' }}">{{ $row['kyc_name'] ?? 'ยังไม่มีชื่อจาก KYC' }}</dd></div>
                            @if($account->type !== 'paypal')
                                <div><dt>ธนาคาร</dt><dd>{{ $account->type === 'promptpay' ? 'พร้อมเพย์' : ($account->bank_name ?: '-') }}</dd></div>
                                <div><dt>เลขที่บัญชี</dt><dd class="tr-num tracking-wider">{{ $account->account_number }}</dd></div>
                            @endif
                            <div><dt>ผู้ใช้</dt><dd>{{ $owner?->name ?? 'ไม่พบผู้ใช้' }}<span class="block tr-hint">{{ $owner?->email }}{{ $owner?->phone ? ' · '.$owner->phone : '' }}</span></dd></div>
                            <div><dt>KYC</dt><dd>{{ $owner?->kyc_status === 'approved' ? 'ผ่านแล้ว' : ($owner?->kyc_status ?? 'ยังไม่ส่ง') }}</dd></div>
                            <div><dt>ชื่อเรียก</dt><dd>{{ $account->name }}</dd></div>
                            <div><dt>เพิ่มเมื่อ</dt><dd>{{ $account->created_at?->format('d/m/Y') }}</dd></div>
                        </dl>

                        @if($account->verification_state === 'rejected' && $account->rejection_reason)
                            <x-royal.alert tone="danger">เหตุผลที่ไม่ผ่าน: {{ $account->rejection_reason }}</x-royal.alert>
                        @endif

                        <form id="reject-{{ $account->id }}" method="POST" action="{{ route('admin.payout-accounts.reject', $account->id) }}" x-show="rejecting" x-cloak data-once>
                            @csrf
                            <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                            <label for="reason-{{ $account->id }}" class="tr-label">เหตุผล (ผู้ใช้จะเห็นข้อความนี้) <span class="req">*</span></label>
                            <textarea id="reason-{{ $account->id }}" name="reason" rows="3" maxlength="500" required class="tr-textarea" x-ref="reason"
                                      placeholder="เช่น ชื่อบัญชีไม่ตรงกับชื่อที่ยืนยันตัวตน / รูปไม่ชัด มองไม่เห็นเลขบัญชี"></textarea>
                        </form>
                    </div>

                    {{-- ปุ่มตรวจ — fingerprint กันยืนยันข้อมูลที่ผู้ใช้เพิ่งเปลี่ยนระหว่างแอดมินดู --}}
                    @if($canVerify || $canReject)
                        <div class="tr-desk-f" x-show="! rejecting">
                            @if($canReject)
                                <button type="button" class="tr-btn tr-btn-danger-outline" @click="rejecting = true; $nextTick(() => { $refs.reason.focus(); $refs.reason.scrollIntoView({ block: 'center' }); })">
                                    <i class="fas {{ $account->is_verified ? 'fa-ban' : 'fa-xmark' }}" aria-hidden="true"></i> {{ $account->is_verified ? 'เพิกถอนการยืนยัน' : 'ไม่ผ่าน' }}
                                </button>
                            @endif
                            @if($canVerify)
                                <form method="POST" action="{{ route('admin.payout-accounts.verify', $account->id) }}" data-once>
                                    @csrf
                                    <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                                    <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันบัญชีนี้</button>
                                </form>
                            @endif
                        </div>
                        <div class="tr-desk-f" x-show="rejecting" x-cloak>
                            <button type="button" class="tr-btn" @click="rejecting = false">ยกเลิก</button>
                            <button type="submit" form="reject-{{ $account->id }}" class="tr-btn tr-btn-danger">ยืนยันว่าไม่ผ่าน</button>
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
