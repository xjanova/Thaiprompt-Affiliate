@extends('layouts.admin-v3')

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
<div class="space-y-6">
    {{-- หัวหน้า --}}
    <div class="rounded-2xl bg-gradient-to-br from-emerald-500 via-teal-500 to-cyan-600 p-6 text-white shadow-xl sm:p-8">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-2xl font-bold sm:text-3xl">ยืนยันบัญชีรับเงิน</h2>
                <p class="mt-1 text-sm text-emerald-50">ตรวจรูปหน้าสมุดบัญชี / ภาพหน้าจอแอปธนาคาร · ชื่อบัญชีต้องตรงกับชื่อที่ผ่าน KYC ก่อนให้ถอนเงิน</p>
            </div>
            <div class="text-left sm:text-right">
                <div class="text-5xl font-bold">{{ number_format($counts['pending'] ?? 0) }}</div>
                <div class="text-sm text-emerald-50">บัญชีรอตรวจ</div>
            </div>
        </div>
        @unless($requireVerifiedBank)
            <p class="mt-4 rounded-xl bg-white/20 px-4 py-2 text-sm">⚠️ ตอนนี้ปิดการบังคับอยู่ (withdraw_require_verified_bank) — ผู้ใช้ถอนเข้าบัญชีที่ยังไม่ยืนยันได้</p>
        @endunless
    </div>

    @if(session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/30 dark:text-green-200" role="status">{{ session('success') }}</div>
    @endif
    @if(session('error') || $errors->any())
        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/30 dark:text-red-200" role="alert">
            @if(session('error'))<p>{{ session('error') }}</p>@endif
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- แท็บสถานะ + ค้นหา --}}
    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <nav class="flex flex-wrap gap-2" aria-label="สถานะบัญชี">
            @foreach($tabs as $key => [$label, $count])
                <a href="{{ route('admin.payout-accounts.index', array_filter(['status' => $key, 'q' => $search])) }}"
                   class="rounded-xl px-4 py-2 text-sm font-semibold transition {{ $tab === $key ? 'bg-emerald-600 text-white shadow' : 'bg-white text-gray-700 hover:bg-gray-100 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700' }}">
                    {{ $label }}@if($count !== null) <span class="ml-1 rounded-full bg-black/10 px-2 py-0.5 text-xs dark:bg-white/10">{{ number_format($count) }}</span>@endif
                </a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.payout-accounts.index') }}" class="flex w-full gap-2 lg:w-auto">
            <input type="hidden" name="status" value="{{ $tab }}">
            <input type="search" name="q" value="{{ $search }}" placeholder="ชื่อ / อีเมล / เลขบัญชี"
                   class="w-full rounded-xl border border-gray-300 bg-white px-4 py-2 text-sm text-gray-900 focus:border-emerald-500 focus:ring-emerald-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100 lg:w-72">
            <button type="submit" class="rounded-xl bg-gray-800 px-4 py-2 text-sm font-semibold text-white hover:bg-gray-700 dark:bg-gray-600 dark:hover:bg-gray-500">ค้นหา</button>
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
        <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-6"
             x-data="{ rejecting: false, busy: false }" @pageshow.window="busy = false">
            <div class="grid gap-5 lg:grid-cols-3">
                {{-- รูปหลักฐาน --}}
                <div>
                    @if($hasProof)
                        <a href="{{ route('admin.payout-accounts.proof', $account->id) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                            <img src="{{ route('admin.payout-accounts.proof', $account->id) }}" alt="รูปหน้าสมุดบัญชี" loading="lazy" class="h-56 w-full bg-gray-100 object-contain dark:bg-gray-900">
                        </a>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">กดที่รูปเพื่อเปิดขนาดเต็ม · ส่งเมื่อ {{ $account->verification_submitted_at?->format('d/m/Y H:i') ?? '-' }}</p>
                    @else
                        <div class="flex h-56 items-center justify-center rounded-xl border-2 border-dashed border-gray-300 text-sm text-gray-500 dark:border-gray-600 dark:text-gray-400">ผู้ใช้ยังไม่ได้ส่งรูป</div>
                    @endif
                </div>

                {{-- เทียบชื่อ --}}
                <div class="space-y-3 lg:col-span-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">{{ $typeLabel[$account->type] ?? $account->type }}</span>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold
                            {{ match ($account->verification_state) {
                                'verified' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200',
                                'rejected' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-200',
                                default => 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
                            } }}">{{ $account->verification_label }}</span>
                        @if($row['name_match'] === true)
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-800 dark:bg-green-900/40 dark:text-green-200">✓ ชื่อตรงกับ KYC</span>
                        @elseif($row['name_match'] === false)
                            <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-800 dark:bg-red-900/40 dark:text-red-200">✗ ชื่อไม่ตรงกับ KYC — ตรวจให้ดี</span>
                        @endif
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-gray-900/50">
                            <div class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">ผู้ใช้ / ชื่อที่ผ่าน KYC</div>
                            <div class="mt-1 font-bold text-gray-900 dark:text-white">{{ $owner?->name ?? 'ไม่พบผู้ใช้' }}</div>
                            <div class="text-sm text-gray-600 dark:text-gray-300">{{ $owner?->email }}{{ $owner?->phone ? ' · '.$owner->phone : '' }}</div>
                            <div class="mt-2 text-lg font-bold {{ $row['kyc_name'] ? 'text-indigo-700 dark:text-indigo-300' : 'text-gray-400' }}">{{ $row['kyc_name'] ?? 'ยังไม่มีชื่อจาก KYC' }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">KYC: {{ $owner?->kyc_status === 'approved' ? 'ผ่านแล้ว' : ($owner?->kyc_status ?? 'ยังไม่ส่ง') }}</div>
                        </div>
                        <div class="rounded-xl bg-gray-50 p-4 dark:bg-gray-900/50">
                            <div class="text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">บัญชีรับเงิน</div>
                            @if($account->type === 'paypal')
                                <div class="mt-1 font-bold text-gray-900 dark:text-white">{{ $account->paypal_email }}</div>
                            @else
                                <div class="mt-1 text-lg font-bold text-indigo-700 dark:text-indigo-300">{{ $account->account_name ?: '-' }}</div>
                                <div class="text-sm text-gray-700 dark:text-gray-200">{{ $account->type === 'promptpay' ? 'พร้อมเพย์' : ($account->bank_name ?: '-') }}</div>
                                <div class="font-mono text-base tracking-wider text-gray-900 dark:text-white">{{ $account->account_number }}</div>
                            @endif
                            <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">ชื่อเรียก: {{ $account->name }} · เพิ่มเมื่อ {{ $account->created_at?->format('d/m/Y') }}</div>
                        </div>
                    </div>

                    @if($account->verification_state === 'rejected' && $account->rejection_reason)
                        <p class="rounded-xl bg-red-50 px-4 py-2 text-sm text-red-800 dark:bg-red-900/30 dark:text-red-200">เหตุผลที่ไม่ผ่าน: {{ $account->rejection_reason }}</p>
                    @endif

                    {{-- ปุ่มตรวจ — fingerprint กันยืนยันข้อมูลที่ผู้ใช้เพิ่งเปลี่ยนระหว่างแอดมินดู --}}
                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap" x-show="! rejecting">
                        @if(! $account->is_verified && $hasProof)
                            <form method="POST" action="{{ route('admin.payout-accounts.verify', $account->id) }}" @submit="busy = true">
                                @csrf
                                <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                                <button type="submit" :disabled="busy" class="w-full rounded-xl bg-green-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-green-700 disabled:opacity-60 sm:w-auto">✅ ยืนยันบัญชีนี้</button>
                            </form>
                        @endif
                        @if($account->verification_state !== 'rejected')
                            <button type="button" @click="rejecting = true" class="w-full rounded-xl bg-red-600 px-5 py-3 text-sm font-semibold text-white transition hover:bg-red-700 sm:w-auto">
                                {{ $account->is_verified ? '⛔ เพิกถอนการยืนยัน' : '❌ ไม่ผ่าน' }}
                            </button>
                        @endif
                    </div>

                    <form method="POST" action="{{ route('admin.payout-accounts.reject', $account->id) }}" x-show="rejecting" x-cloak @submit="busy = true" class="space-y-2">
                        @csrf
                        <input type="hidden" name="fingerprint" value="{{ $row['fingerprint'] }}">
                        <label for="reason-{{ $account->id }}" class="block text-sm font-semibold text-gray-700 dark:text-gray-200">เหตุผล (ผู้ใช้จะเห็นข้อความนี้)</label>
                        <textarea id="reason-{{ $account->id }}" name="reason" rows="2" maxlength="500" required
                                  class="w-full rounded-xl border border-gray-300 bg-white px-4 py-2 text-sm text-gray-900 focus:border-red-500 focus:ring-red-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                                  placeholder="เช่น ชื่อบัญชีไม่ตรงกับชื่อที่ยืนยันตัวตน / รูปไม่ชัด มองไม่เห็นเลขบัญชี"></textarea>
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <button type="submit" :disabled="busy" class="rounded-xl bg-red-600 px-5 py-3 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-60">ยืนยันว่าไม่ผ่าน</button>
                            <button type="button" @click="rejecting = false" :disabled="busy" class="rounded-xl bg-gray-200 px-5 py-3 text-sm font-semibold text-gray-800 hover:bg-gray-300 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600">ยกเลิก</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @empty
        <div class="rounded-2xl border border-gray-200 bg-white p-12 text-center text-gray-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-400">
            ไม่มีบัญชีในสถานะนี้
        </div>
    @endforelse

    <div>{{ $accounts->links() }}</div>
</div>
@endsection
