@extends('layouts.admin-royal')

@section('title', 'ยืนยันบัญชีรับเงิน')

@php
    // 🏦 (2026-12-21) คิวยืนยันบัญชีรับเงิน — แอดมินเทียบชื่อบัญชีกับชื่อที่ผ่าน KYC + ดูรูปหน้าสมุดบัญชี แล้วกดยืนยัน/ไม่ผ่าน
    $tabs = [
        'pending' => ['รอตรวจ', $counts['pending'] ?? null],
        'needs_proof' => ['ยังไม่ส่งรูป', $counts['needs_proof'] ?? null],
        'rejected' => ['ไม่ผ่าน', $counts['rejected'] ?? null],
        'verified' => ['ยืนยันแล้ว', null],
    ];
    $typeLabel = ['bank_transfer' => 'บัญชีธนาคาร', 'promptpay' => 'พร้อมเพย์', 'paypal' => 'PayPal'];
@endphp

@section('content')
<x-royal.page-header title="ยืนยันบัญชีรับเงิน" icon="fa-user-check"
                     sub="ตรวจรูปหน้าสมุดบัญชี / ภาพหน้าจอแอปธนาคาร · ชื่อบัญชีต้องตรงกับชื่อที่ผ่าน KYC ก่อนให้ถอนเงิน">
    <x-royal.status tone="warning" icon="fa-clock" label="บัญชีรอตรวจ {{ number_format($counts['pending'] ?? 0) }}" />
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @unless($requireVerifiedBank)
        <x-royal.alert tone="warning">ตอนนี้ปิดการบังคับอยู่ (withdraw_require_verified_bank) — ผู้ใช้ถอนเข้าบัญชีที่ยังไม่ยืนยันได้</x-royal.alert>
    @endunless

    {{-- แท็บสถานะ + ค้นหา --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav class="tr-tabs min-w-0" aria-label="สถานะบัญชี">
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ route('admin.payout-accounts.index', array_filter(['status' => $key, 'q' => $search])) }}"
                   class="tr-tab" @if($tab === $key) aria-current="page" @endif>
                    {{ $label }}@if($count !== null) <span class="tr-pill tr-num">{{ number_format($count) }}</span>@endif
                </a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.payout-accounts.index') }}" class="flex w-full gap-2 lg:w-auto">
            <input type="hidden" name="status" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="ชื่อ / อีเมล / เลขบัญชี" aria-label="ค้นหาชื่อ อีเมล หรือเลขบัญชี"
                   class="tr-input lg:!w-72">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
        </form>
    </div>

    {{-- รายการ --}}
    @forelse($rows as $row)
        @php
            /** @var \App\Models\PaymentMethod $account */
            $account = $row['account'];
            $owner = $account->user;
            $hasProof = filled($account->verification_proof_path);
        @endphp
        <div class="tr-card p-4 sm:p-5" x-data="{ rejecting: false, busy: false }" @pageshow.window="busy = false">
            <div class="grid gap-5 lg:grid-cols-3">
                {{-- รูปหลักฐาน --}}
                <div class="min-w-0">
                    @if($hasProof)
                        <a href="{{ route('admin.payout-accounts.proof', $account->id) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-tr-border">
                            <img src="{{ route('admin.payout-accounts.proof', $account->id) }}" alt="รูปหน้าสมุดบัญชี" loading="lazy" class="h-56 w-full object-contain">
                        </a>
                        <p class="tr-help">กดที่รูปเพื่อเปิดขนาดเต็ม · ส่งเมื่อ {{ $account->verification_submitted_at?->format('d/m/Y H:i') ?? '-' }}</p>
                    @else
                        <div class="flex h-56 items-center justify-center rounded-xl border-2 border-dashed border-tr-border text-tr-muted">ผู้ใช้ยังไม่ได้ส่งรูป</div>
                    @endif
                </div>

                {{-- เทียบชื่อ --}}
                <div class="min-w-0 space-y-3 lg:col-span-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="tr-pill">{{ $typeLabel[$account->type] ?? $account->type }}</span>
                        <x-royal.status :tone="match ($account->verification_state) { 'verified' => 'success', 'rejected' => 'danger', default => 'warning' }"
                                        :icon="match ($account->verification_state) { 'verified' => 'fa-circle-check', 'rejected' => 'fa-circle-xmark', default => 'fa-clock' }"
                                        :label="$account->verification_label" />
                        @if($row['name_match'] === true)
                            <x-royal.status tone="success" icon="fa-check" label="ชื่อตรงกับ KYC" />
                        @elseif($row['name_match'] === false)
                            <x-royal.status tone="danger" icon="fa-xmark" label="ชื่อไม่ตรงกับ KYC — ตรวจให้ดี" />
                        @endif
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl border border-tr-border p-4 min-w-0 break-words">
                            <div class="tr-hint font-semibold">ผู้ใช้ / ชื่อที่ผ่าน KYC</div>
                            <div class="mt-1 font-bold">{{ $owner?->name ?? 'ไม่พบผู้ใช้' }}</div>
                            <div class="text-tr-muted">{{ $owner?->email }}{{ $owner?->phone ? ' · '.$owner->phone : '' }}</div>
                            <div class="mt-2 text-lg font-bold {{ $row['kyc_name'] ? '' : 'text-tr-muted' }}">{{ $row['kyc_name'] ?? 'ยังไม่มีชื่อจาก KYC' }}</div>
                            <div class="tr-hint">KYC: {{ $owner?->kyc_status === 'approved' ? 'ผ่านแล้ว' : ($owner?->kyc_status ?? 'ยังไม่ส่ง') }}</div>
                        </div>
                        <div class="rounded-xl border border-tr-border p-4 min-w-0 break-words">
                            <div class="tr-hint font-semibold">บัญชีรับเงิน</div>
                            @if($account->type === 'paypal')
                                <div class="mt-1 font-bold">{{ $account->paypal_email }}</div>
                            @else
                                <div class="mt-1 text-lg font-bold">{{ $account->account_name ?: '-' }}</div>
                                <div>{{ $account->type === 'promptpay' ? 'พร้อมเพย์' : ($account->bank_name ?: '-') }}</div>
                                <div class="tr-num text-base tracking-wider">{{ $account->account_number }}</div>
                            @endif
                            <div class="tr-hint mt-1">ชื่อเรียก: {{ $account->name }} · เพิ่มเมื่อ {{ $account->created_at?->format('d/m/Y') }}</div>
                        </div>
                    </div>

                    @if($account->verification_state === 'rejected' && $account->rejection_reason)
                        <x-royal.alert tone="danger">เหตุผลที่ไม่ผ่าน: {{ $account->rejection_reason }}</x-royal.alert>
                    @endif

                    {{-- ปุ่มตรวจ — fingerprint กันยืนยันข้อมูลที่ผู้ใช้เพิ่งเปลี่ยนระหว่างแอดมินดู --}}
                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap" x-show="! rejecting">
                        @if(! $account->is_verified && $hasProof)
                            <form method="POST" action="{{ route('admin.payout-accounts.verify', $account->id) }}" @submit="busy = true" data-once>
                                @csrf
                                <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                                <button type="submit" :disabled="busy" class="tr-btn tr-btn-success w-full sm:w-auto"><i class="fas fa-check" aria-hidden="true"></i> ยืนยันบัญชีนี้</button>
                            </form>
                        @endif
                        @if($account->verification_state !== 'rejected')
                            <button type="button" @click="rejecting = true" class="tr-btn tr-btn-danger-outline w-full sm:w-auto">
                                <i class="fas {{ $account->is_verified ? 'fa-ban' : 'fa-xmark' }}" aria-hidden="true"></i> {{ $account->is_verified ? 'เพิกถอนการยืนยัน' : 'ไม่ผ่าน' }}
                            </button>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.payout-accounts.reject', $account->id) }}" x-show="rejecting" x-cloak @submit="busy = true" class="space-y-2" data-once>
                        @csrf
                        <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                        <label for="reason-{{ $account->id }}" class="tr-label">เหตุผล (ผู้ใช้จะเห็นข้อความนี้)</label>
                        <textarea id="reason-{{ $account->id }}" name="reason" rows="2" maxlength="500" required class="tr-textarea"
                                  placeholder="เช่น ชื่อบัญชีไม่ตรงกับชื่อที่ยืนยันตัวตน / รูปไม่ชัด มองไม่เห็นเลขบัญชี"></textarea>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <button type="submit" :disabled="busy" class="tr-btn tr-btn-danger">ยืนยันว่าไม่ผ่าน</button>
                            <button type="button" @click="rejecting = false" :disabled="busy" class="tr-btn">ยกเลิก</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <x-royal.card><x-royal.empty title="ไม่มีบัญชีในสถานะนี้" /></x-royal.card>
    @endforelse

    {{ $accounts->links('components.royal.pagination') }}
</div>
@endsection
