@extends('layouts.seller-v4')

@section('title', 'ถอนเงิน')

@php
    $maxWithdraw = max(0, min((float) $balance, (float) $withdrawalSettings['max_amount']));
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px; max-width:820px; margin-inline:auto; width:100%;">

    {{-- ── Hero + ยอดถอนได้ ──────────────────────────────────── --}}
    <div class="tp-card" style="padding:22px 24px; background:linear-gradient(120deg, color-mix(in srgb, var(--accent1) 18%, transparent), transparent 72%);">
        <div style="display:flex; align-items:center; gap:12px; margin-bottom:16px;">
            <a href="{{ route('seller.wallet.index') }}" class="tp-btn" style="width:40px; height:40px; border-radius:12px; display:inline-flex; align-items:center; justify-content:center; background:var(--surf); box-shadow:var(--inset-sm); color:var(--ink); text-decoration:none; flex-shrink:0;">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 style="font-size:clamp(19px,3.5vw,24px); font-weight:800; margin:0; color:var(--ink);">💸 ถอนเงิน</h1>
                <div style="font-size:13px; color:var(--ink2); margin-top:2px;">ถอนเงินจากกระเป๋าร้าน e-commerce (แยกจากกระเป๋าส่วนตัว)</div>
            </div>
        </div>
        <div class="tp-card" style="padding:18px 20px; box-shadow:var(--inset-sm);" data-tour="shop.withdraw.balance">
            <div style="font-size:12px; color:var(--ink2); margin-bottom:5px;">ยอดเงินที่สามารถถอนได้</div>
            <div class="tp-num" style="font-size:clamp(26px,5vw,34px); font-weight:800; color:var(--deep1);">฿{{ number_format($balance, 2) }}</div>
        </div>
    </div>

    {{-- 🧾 มียอดค้างชำระ → ถอนไม่ได้จนกว่าจะหักครบ (หน้าตาและข้อความเดียวกับหน้าถอนเงินของสมาชิก) --}}
    @if($debtMessage)
        <section class="nvm-card nvm-alert" role="status">
            <span class="nvm-alert__ic"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg></span>
            <div class="nvm-alert__txt">
                <b>มียอดค้างชำระ ยังถอนเงินไม่ได้</b>
                <p>{{ $debtMessage }}</p>
                @if(\Illuminate\Support\Facades\Route::has('user.wallet.debts'))
                    <p><a class="nvm-link" href="{{ route('user.wallet.debts') }}">ดูรายการค้างชำระ →</a></p>
                @endif
            </div>
        </section>
    @endif

    {{-- ── Error / Success ───────────────────────────────────── --}}
    @if($errors->any())
        <div class="tp-card" style="padding:16px 20px; background:color-mix(in srgb, #d9534f 10%, transparent); border:1px solid color-mix(in srgb, #d9534f 32%, transparent);">
            <div style="display:flex; gap:12px; align-items:flex-start;">
                <span style="font-size:20px;">⚠️</span>
                <div>
                    <h3 style="font-weight:800; color:var(--ink); margin:0 0 4px; font-size:14px;">เกิดข้อผิดพลาด</h3>
                    <ul style="margin:0; padding-left:18px; color:#d9534f; font-size:13px;">
                        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif
    @if(session('success'))
        <div class="tp-card" style="padding:16px 20px; background:color-mix(in srgb, #5aa07e 12%, transparent); border:1px solid color-mix(in srgb, #5aa07e 32%, transparent);">
            <div style="display:flex; gap:12px; align-items:center;">
                <span style="font-size:20px;">✅</span>
                <p style="color:var(--ink); font-weight:600; font-size:14px; margin:0;">{{ session('success') }}</p>
            </div>
        </div>
    @endif

    {{-- ── ฟอร์มถอนเงิน ─────────────────────────────────────── --}}
    <div class="tp-card" style="padding:24px;">
        <h2 style="font-size:16px; font-weight:800; color:var(--ink); margin:0 0 20px;">แบบฟอร์มถอนเงิน</h2>

        @if($paymentMethods->isEmpty())
            <div class="tp-card" style="padding:32px 24px; text-align:center; box-shadow:var(--inset-sm);" data-tour="shop.withdraw.no-method">
                <span style="font-size:48px; display:block; margin-bottom:12px;">🏦</span>
                <h3 style="font-size:16px; font-weight:800; color:var(--ink); margin:0 0 6px;">ยังไม่มีช่องทางรับเงิน{{ $hasOtherAccounts ? 'สำหรับกระเป๋าร้าน e-commerce' : '' }}</h3>
                <p style="color:var(--ink2); font-size:13.5px; margin:0 0 18px;">{{ $hasOtherAccounts ? 'บัญชีที่มีอยู่ตั้งไว้ให้กระเป๋าใบอื่น ไปติ๊กเลือกกระเป๋าร้าน e-commerceให้บัญชีเดิม หรือเพิ่มบัญชีใหม่' : 'กรุณาเพิ่มช่องทางรับเงินก่อนทำการถอน' }}</p>
                @if(\Illuminate\Support\Facades\Route::has('user.wallet.payment-methods'))
                    <a href="{{ route('user.wallet.payment-methods') }}" class="tp-btn" style="display:inline-block; padding:11px 22px; border-radius:13px; background:linear-gradient(135deg, var(--accent1), var(--accent2)); color:#fff; font-weight:700; font-size:14px; box-shadow:var(--raise);">เพิ่มช่องทางรับเงิน</a>
                @endif
            </div>
        @elseif(! empty($withdrawalSettings['require_verified_bank']) && $paymentMethods->where('is_verified', true)->isEmpty())
            {{-- 🏦 (2026-12-21) มีบัญชีแต่ยังไม่มีบัญชีไหนผ่านการยืนยัน → บอกสถานะทีละบัญชี + ทางไปส่งรูป --}}
            <div class="tp-card" style="padding:28px 24px; box-shadow:var(--inset-sm);" data-tour="shop.withdraw.unverified">
                <div style="text-align:center;">
                    <span style="font-size:44px; display:block; margin-bottom:10px;">🏦</span>
                    <h3 style="font-size:16px; font-weight:800; color:var(--ink); margin:0 0 6px;">บัญชีรับเงินยังไม่ผ่านการยืนยัน</h3>
                    <p style="color:var(--ink2); font-size:13.5px; margin:0 0 14px;">ถอนเงินได้เฉพาะบัญชีที่แอดมินตรวจรูปหน้าสมุดบัญชีแล้ว</p>
                </div>
                <ul style="margin:0 0 16px; padding-left:18px; color:var(--ink2); font-size:13px; display:flex; flex-direction:column; gap:6px;">
                    @foreach($paymentMethods as $method)
                        <li>
                            <b style="color:var(--ink);">{{ $method->bank_name ?: $method->name }} ({{ substr((string) $method->account_number, -4) }})</b> —
                            {{ $method->verification_label }}@if($method->verification_state === 'rejected' && $method->rejection_reason): {{ $method->rejection_reason }}@endif
                        </li>
                    @endforeach
                </ul>
                @if(\Illuminate\Support\Facades\Route::has('user.wallet.payment-methods'))
                    <div style="text-align:center;">
                        <a href="{{ route('user.wallet.payment-methods') }}" class="tp-btn" style="display:inline-block; padding:11px 22px; border-radius:13px; background:linear-gradient(135deg, var(--accent1), var(--accent2)); color:#fff; font-weight:700; font-size:14px; box-shadow:var(--raise);">ส่งรูป / ดูสถานะบัญชีรับเงิน</a>
                    </div>
                @endif
            </div>
        @elseif($balance <= 0)
            <div class="tp-card" style="padding:32px 24px; text-align:center; box-shadow:var(--inset-sm);" data-tour="shop.withdraw.no-balance">
                <span style="font-size:48px; display:block; margin-bottom:12px;">💰</span>
                <h3 style="font-size:16px; font-weight:800; color:var(--ink); margin:0 0 6px;">ไม่มียอดเงินที่สามารถถอนได้</h3>
                <p style="color:var(--ink2); font-size:13.5px; margin:0 0 18px;">ยอดเงินในกระเป๋าร้าน e-commerce เป็น 0 บาท</p>
                <a href="{{ route('seller.dashboard') }}" class="tp-btn" style="display:inline-block; padding:11px 22px; border-radius:13px; background:linear-gradient(135deg, var(--accent1), var(--accent2)); color:#fff; font-weight:700; font-size:14px; box-shadow:var(--raise);">กลับไปหน้าแดชบอร์ด</a>
            </div>
        @else
            <form method="POST" action="{{ route('seller.wallet.withdraw.submit') }}" style="display:flex; flex-direction:column; gap:18px;"
                  x-ref="form" x-data="sellerWithdraw(@js(['url' => route('seller.wallet.withdraw.preview'), 'amount' => (string) old('amount', ''), 'max' => (float) $maxWithdraw]))"
                  @submit.prevent="ask()">
                @csrf
                {{-- ยอดที่ร้านเห็นตอนกดยืนยัน — ถ้าเงินในกระเป๋าหรืออัตราเปลี่ยนไปแล้ว ระบบจะให้ดูยอดใหม่ก่อน --}}
                <input type="hidden" name="expected_net_amount" :value="result ? result.net_amount : ''">

                <div data-tour="shop.withdraw.method">
                    <label style="display:block; font-size:13px; font-weight:700; color:var(--ink); margin-bottom:7px;">เลือกช่องทางรับเงิน</label>
                    <select name="payment_method_id" required x-ref="method"
                            style="width:100%; padding:12px 14px; border-radius:12px; background:var(--surf); box-shadow:var(--inset-sm); border:1px solid transparent; color:var(--ink); font-size:14px;">
                        <option value="">-- เลือกช่องทางรับเงิน --</option>
                        @foreach($paymentMethods as $method)
                            @php $canPick = empty($withdrawalSettings['require_verified_bank']) || $method->is_verified; @endphp
                            <option value="{{ $method->id }}" {{ $canPick && old('payment_method_id') == $method->id ? 'selected' : '' }} @disabled(! $canPick)>
                                @if($method->type === 'bank_transfer')
                                    🏦 {{ $method->bank_name }} - {{ $method->account_name }} ({{ substr($method->account_number, -4) }})
                                @elseif($method->type === 'promptpay')
                                    💳 PromptPay - {{ $method->account_name }} ({{ substr($method->account_number, -4) }})
                                @elseif($method->type === 'paypal')
                                    💰 PayPal - {{ $method->paypal_email }}
                                @else
                                    📌 {{ $method->type }} - {{ $method->account_name }}
                                @endif
                                @if($method->is_default) ⭐ (ค่าเริ่มต้น) @endif
                                @if(! $canPick) — {{ $method->verification_label }} (ยังเลือกไม่ได้) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div data-tour="shop.withdraw.amount">
                    <label style="display:block; font-size:13px; font-weight:700; color:var(--ink); margin-bottom:7px;">จำนวนเงิน (บาท)</label>
                    <input type="number" name="amount" step="0.01" inputmode="decimal"
                           min="{{ $withdrawalSettings['min_amount'] }}"
                           max="{{ $maxWithdraw }}"
                           value="{{ old('amount') }}" required x-model="amount" @input="queue()"
                           style="width:100%; padding:12px 14px; border-radius:12px; background:var(--surf); box-shadow:var(--inset-sm); border:1px solid transparent; color:var(--ink); font-size:14px;"
                           placeholder="ระบุจำนวนเงินที่ต้องการถอน">
                    <p style="font-size:12px; color:var(--ink2); margin:7px 0 0;">
                        ขั้นต่ำ: ฿{{ number_format($withdrawalSettings['min_amount'], 2) }} |
                        สูงสุด: ฿{{ number_format($maxWithdraw, 2) }}
                    </p>
                    <button type="button" class="mt-2 min-h-[44px] rounded-xl border border-gray-200 px-4 py-2 text-sm font-bold hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800"
                            @click="amount = String(max); load()">ถอนทั้งหมด ฿{{ number_format($maxWithdraw, 2) }}</button>
                </div>

                {{-- 💰 ยอดที่จะเข้าบัญชีจริง — ตัวเลขมาจากเซิร์ฟเวอร์ (สูตรเดียวกับตอนสร้างคำขอ) หน้าเว็บไม่คิดเอง --}}
                <div class="rounded-2xl border border-gray-200 p-4 dark:border-gray-700" x-show="amount !== ''" x-cloak aria-live="polite" data-tour="shop.withdraw.summary">
                    <dl class="m-0 grid grid-cols-2 gap-y-1.5 text-sm" :class="loading ? 'opacity-50' : ''" x-show="result">
                        <dt style="color:var(--ink2);">ยอดถอน</dt>
                        <dd class="tp-num m-0 text-right font-bold" x-text="baht(result?.amount)"></dd>
                        <dt style="color:var(--ink2);">ค่าธรรมเนียม</dt>
                        <dd class="tp-num m-0 text-right font-bold" x-text="'-' + baht(result?.fee)"></dd>
                        <dt style="color:var(--ink2);">ภาษีหัก ณ ที่จ่าย</dt>
                        <dd class="tp-num m-0 text-right font-bold" x-text="'-' + baht(result?.tax)"></dd>
                        <dt class="font-extrabold">ได้รับเข้าบัญชี</dt>
                        <dd class="tp-num m-0 text-right text-lg font-extrabold text-emerald-700 dark:text-emerald-300" x-text="baht(result?.net_amount)"></dd>
                        <dt style="color:var(--ink2);">รอบโอน</dt>
                        <dd class="m-0 text-right font-bold" x-text="result?.payout_date_text"></dd>
                    </dl>
                    {{-- ภาษีแยกตามที่มาของเงิน + เหตุผลของอัตรา --}}
                    <div class="mt-2 text-xs" style="color:var(--ink2);" x-show="result && lines.length">
                        <p class="m-0" x-text="result?.tax_note"></p>
                        <template x-for="line in (lines.length > 1 || result?.tax_platform_share > 0 ? lines : [])" :key="line.source">
                            <p class="tp-num m-0 mt-1" x-text="lineText(line)"></p>
                        </template>
                    </div>
                    <p class="m-0 text-sm" style="color:var(--ink2);" x-show="loading && !result">กำลังคำนวณยอดที่จะได้รับ…</p>
                    <p class="m-0 mt-2 text-sm font-bold text-red-600 dark:text-red-400" x-show="error" x-text="error" role="alert"></p>
                </div>

                <div data-tour="shop.withdraw.note">
                    <label style="display:block; font-size:13px; font-weight:700; color:var(--ink); margin-bottom:7px;">หมายเหตุ (ถ้ามี)</label>
                    <textarea name="user_note" rows="3" maxlength="500"
                              style="width:100%; padding:12px 14px; border-radius:12px; background:var(--surf); box-shadow:var(--inset-sm); border:1px solid transparent; color:var(--ink); font-size:14px; resize:vertical;"
                              placeholder="หมายเหตุเพิ่มเติม (ไม่เกิน 500 ตัวอักษร)">{{ old('user_note') }}</textarea>
                </div>

                @if(!empty($withdrawalSettings['requires_pin']))
                    {{-- PIN กระเป๋าเงิน (บังคับเมื่อกระเป๋าตั้ง PIN ไว้ — ตรวจจริงใน WithdrawalService) --}}
                    <div data-tour="shop.withdraw.pin">
                        <label style="display:block; font-size:13px; font-weight:700; color:var(--ink); margin-bottom:7px;">PIN กระเป๋าเงิน</label>
                        <input type="password" name="pin" inputmode="numeric" autocomplete="off" maxlength="20" required
                               style="width:100%; padding:12px 14px; border-radius:12px; background:var(--surf); box-shadow:var(--inset-sm); border:1px solid transparent; color:var(--ink); font-size:14px; letter-spacing:4px;"
                               placeholder="กรอก PIN เพื่อยืนยันการถอน">
                    </div>
                @endif

                <div class="tp-card" style="padding:16px 18px; box-shadow:var(--inset-sm);" data-tour="shop.withdraw.terms">
                    <h4 style="font-weight:800; color:var(--ink); margin:0 0 8px; font-size:14px;">📋 เงื่อนไขการถอนเงิน</h4>
                    <ul style="margin:0; padding-left:16px; color:var(--ink2); font-size:13px; display:flex; flex-direction:column; gap:4px;">
                        <li>จำนวนเงินขั้นต่ำในการถอนคือ {{ number_format($withdrawalSettings['min_amount']) }} บาท</li>
                        <li>{{ $withdrawalSettings['fee_text'] }}</li>
                        @if($withdrawalSettings['tax_policy'])
                            <li>ภาษีดูจากที่มาของเงินในกระเป๋า
                                <ul style="margin:4px 0 0; padding-left:16px; display:flex; flex-direction:column; gap:4px;">
                                    @foreach($withdrawalSettings['tax_policy'] as $rule)
                                        <li><b style="color:var(--ink);">{{ $rule['label'] }}@if($rule['is_yours']) (มีในกระเป๋าคุณ)@endif</b> — {{ $rule['reason'] }}</li>
                                    @endforeach
                                </ul>
                                {{ $withdrawalSettings['tax_mixed_note'] }}
                            </li>
                        @endif
                        <li>โอนเข้าบัญชี{{ $withdrawalSettings['payout_text'] }} ขอวันนี้จะได้รับ{{ $withdrawalSettings['payout_next'] }} ({{ $withdrawalSettings['payout_cutoff'] }})</li>
                        <li>กรุณาตรวจสอบข้อมูลบัญชีให้ถูกต้อง</li>
                        @if(!empty($withdrawalSettings['require_verified_bank']))
                            <li>ถอนได้เฉพาะบัญชีที่แอดมินยืนยันหน้าสมุดบัญชีแล้ว (บัญชีที่ยังไม่ผ่านจะเลือกไม่ได้)</li>
                        @endif
                        <li>หากพบปัญหา กรุณาติดต่อฝ่ายสนับสนุน</li>
                    </ul>
                </div>

                {{-- 🔐 ตรวจบอท (แสดงเฉพาะเมื่อเปิดใช้) — ต้องอยู่ในฟอร์มเพราะเส้นทางส่งคำขอตรวจ turnstile:withdrawal_request --}}
                <x-turnstile point="withdrawal_request" />

                <div style="display:flex; flex-wrap:wrap; gap:12px;" data-tour="shop.withdraw.submit">
                    <a href="{{ route('seller.wallet.index') }}" class="tp-btn" style="flex:1; min-width:140px; padding:13px; border-radius:14px; background:var(--surf); box-shadow:var(--inset-sm); color:var(--ink); font-weight:600; font-size:14px; text-align:center;">ยกเลิก</a>
                    <button type="submit" class="tp-btn disabled:opacity-60" @disabled($debtMessage) :disabled="@js((bool) $debtMessage) || loading || busy" style="flex:1; min-width:180px; padding:13px; border-radius:14px; background:linear-gradient(135deg, var(--accent1), var(--accent2)); color:#fff; font-weight:700; font-size:14.5px; box-shadow:var(--raise);"><span x-text="busy ? 'กำลังส่งคำขอ…' : 'ตรวจยอดและยืนยัน'">ตรวจยอดและยืนยัน</span></button>
                </div>

                {{-- ขั้นยืนยัน: แสดงยอดที่จะได้รับจริงอีกครั้งก่อนส่ง --}}
                <template x-teleport="body">
                    <div x-show="confirming" x-cloak class="fixed inset-0 z-[90] flex items-end justify-center bg-black/50 p-4 sm:items-center"
                         @keydown.escape.window="confirming = false" @click.self="confirming = false">
                        <div class="w-full max-w-md rounded-2xl bg-white p-5 text-gray-900 shadow-xl dark:bg-gray-900 dark:text-gray-100" role="dialog" aria-modal="true" aria-labelledby="wd-confirm-title">
                            <h3 id="wd-confirm-title" class="m-0 text-lg font-extrabold">ยืนยันถอนเงิน</h3>
                            <dl class="my-4 grid grid-cols-2 gap-y-2 text-sm">
                                <dt class="text-gray-500 dark:text-gray-400">ยอดถอน</dt>
                                <dd class="m-0 text-right font-bold" x-text="baht(result?.amount)"></dd>
                                <dt class="text-gray-500 dark:text-gray-400">ค่าธรรมเนียม</dt>
                                <dd class="m-0 text-right font-bold" x-text="'-' + baht(result?.fee)"></dd>
                                <dt class="text-gray-500 dark:text-gray-400">ภาษีหัก ณ ที่จ่าย</dt>
                                <dd class="m-0 text-right font-bold" x-text="'-' + baht(result?.tax)"></dd>
                                <dt class="border-t border-gray-200 pt-2 font-extrabold dark:border-gray-700">ได้รับเข้าบัญชี</dt>
                                <dd class="m-0 border-t border-gray-200 pt-2 text-right text-lg font-extrabold text-emerald-700 dark:border-gray-700 dark:text-emerald-300" x-text="baht(result?.net_amount)"></dd>
                            </dl>
                            <p class="m-0 mb-4 text-sm text-gray-600 dark:text-gray-300" x-text="'โอนเข้า ' + method"></p>
                            <div class="flex gap-3">
                                <button type="button" class="min-h-[44px] flex-1 rounded-xl border border-gray-300 px-4 py-2.5 font-bold dark:border-gray-600" @click="confirming = false">แก้ไข</button>
                                <button type="button" class="min-h-[44px] flex-1 rounded-xl bg-emerald-600 px-4 py-2.5 font-bold text-white hover:bg-emerald-700 disabled:opacity-60" :disabled="busy" @click="send()">ยืนยันถอนเงิน</button>
                            </div>
                        </div>
                    </div>
                </template>
            </form>
        @endif
    </div>

    {{-- ── คำขอถอนเงินล่าสุด ─────────────────────────────────── --}}
    @if($recentWithdrawals && $recentWithdrawals->count() > 0)
        @php
            $wStatusColor = ['pending' => '#e0a52e', 'approved' => '#5689b8', 'processing' => '#5689b8', 'completed' => '#5aa07e', 'rejected' => '#d9534f'];
        @endphp
        <div class="tp-card" style="padding:22px 24px;" data-tour="shop.withdraw.recent">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px;">
                <h3 style="font-size:15px; font-weight:800; color:var(--ink); margin:0;">📋 คำขอถอนเงินล่าสุด</h3>
                <a href="{{ route('seller.wallet.withdrawals') }}" style="font-size:13px; color:var(--deep1); font-weight:700; text-decoration:none;">ดูทั้งหมด →</a>
            </div>
            <div style="display:flex; flex-direction:column;">
                @foreach($recentWithdrawals as $withdrawal)
                    @php $wc = $wStatusColor[$withdrawal->status] ?? '#9a8f7c'; @endphp
                    <div style="padding:13px 0; display:flex; align-items:center; justify-content:space-between; gap:12px; {{ !$loop->last ? 'border-bottom:1px solid color-mix(in srgb, var(--ink2) 15%, transparent);' : '' }}">
                        <div>
                            <p style="font-weight:700; color:var(--ink); margin:0; font-size:13.5px;">{{ $withdrawal->request_id }}</p>
                            <p style="font-size:12px; color:var(--ink2); margin:2px 0 0;">{{ $withdrawal->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                        <div style="text-align:right;">
                            <p class="tp-num" style="font-weight:800; color:var(--ink); margin:0; font-size:14.5px;">฿{{ number_format($withdrawal->amount, 2) }}</p>
                            <p class="tp-num" style="font-size:12px; color:var(--ink2); margin:2px 0 0;">ได้รับ ฿{{ number_format($withdrawal->net_amount, 2) }}</p>
                            <span class="tp-pill" style="background:color-mix(in srgb, {{ $wc }} 18%, transparent); color:{{ $wc }}; font-size:11px; font-weight:700; margin-top:3px;">{{ $withdrawal->status_label }}</span>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
    /**
     * ฟอร์มถอนเงินของร้าน: ถามค่าธรรมเนียม/ภาษี/ยอดโอนจริงจากเซิร์ฟเวอร์ แล้วให้ยืนยันอีกครั้งก่อนส่ง
     */
    function sellerWithdraw(o) {
        return {
            amount: o.amount, max: o.max,
            result: null, error: '', loading: false, confirming: false, busy: false, method: '',
            timer: null, seq: 0,
            init() {
                if (this.amount !== '') this.load();
                // กดย้อนกลับมาหน้านี้ → ปุ่มต้องกดได้อีกครั้ง
                window.addEventListener('pageshow', (e) => { if (e.persisted) this.busy = false; });
            },
            get lines() { return (this.result && this.result.tax_breakdown) || []; },
            lineText(l) {
                return l.label + ' ' + this.baht(l.amount)
                    + (l.rate > 0 ? ' หักภาษี ' + l.rate + '% = ' + this.baht(l.tax) : ' ไม่หักภาษี')
                    + (l.platform_share > 0 ? ' (แพลตฟอร์มออกให้อีก ' + this.baht(l.platform_share) + ')' : '');
            },
            baht(n) { return '฿' + Number(n || 0).toLocaleString('th-TH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
            queue() {
                clearTimeout(this.timer);
                this.loading = this.amount !== '';
                this.timer = setTimeout(() => this.load(), 350);
            },
            async load() {
                clearTimeout(this.timer);
                const seq = ++this.seq;
                this.error = '';
                if (this.amount === '') { this.result = null; this.loading = false; return; }
                this.loading = true;
                try {
                    const res = await fetch(o.url + '?amount=' + encodeURIComponent(this.amount), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const json = await res.json().catch(() => ({}));
                    if (seq !== this.seq) return; // พิมพ์ยอดใหม่ไปแล้ว → ทิ้งคำตอบเก่า
                    if (! res.ok || ! json.success) {
                        this.result = null;
                        this.error = json.message || 'คำนวณยอดที่จะได้รับไม่สำเร็จ กรุณาลองใหม่';
                        return;
                    }
                    this.result = json.data;
                    this.error = (json.data.errors || [])[0] || '';
                } catch (e) {
                    if (seq !== this.seq) return;
                    this.result = null;
                    this.error = 'เชื่อมต่อไม่ได้ กรุณาลองใหม่';
                } finally {
                    if (seq === this.seq) this.loading = false;
                }
            },
            async ask() {
                if (this.busy) return;
                await this.load();
                if (! this.result || ! this.result.can_submit) return;
                const select = this.$refs.method;
                this.method = select && select.selectedIndex > 0 ? select.options[select.selectedIndex].text.trim() : '';
                this.confirming = true;
            },
            send() {
                if (this.busy) return;
                this.busy = true;
                this.confirming = false;
                this.$refs.form.submit();
            },
        };
    }
</script>
@endpush
