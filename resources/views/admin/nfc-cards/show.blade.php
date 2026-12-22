@extends('layouts.admin-v3')

@section('title', 'รายละเอียดบัตร NFC')

@section('content')
<div class="">
    {{-- Header with Actions --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.nfc-cards.index') }}"
               class="text-tr-muted hover:text-tr-ink transition-colors">
                <i class="fas fa-arrow-left text-xl"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <i class="fas fa-credit-card text-tr-info"></i>
                    รายละเอียดบัตร NFC
                </h1>
                <p class="text-sm text-tr-muted mt-1 font-mono">
                    {{ $nfcCard->card_number }}
                </p>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.nfc-cards.edit', $nfcCard) }}"
               class="px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                <i class="fas fa-edit"></i>
                แก้ไข
            </a>
            <a href="{{ route('admin.nfc-cards.topup-form', $nfcCard) }}"
               class="px-4 py-2 hover:opacity-90 text-white rounded-lg font-medium transition-colors flex items-center gap-2 bg-tr-success-fill">
                <i class="fas fa-money-bill-wave"></i>
                เติมเงิน
            </a>
            {{-- ปุ่มจับคู่และเขียน NFC (รวม Web NFC API) --}}
            <a href="{{ route('admin.nfc-cards.pair-and-write', $nfcCard) }}"
               class="px-4 py-2 rounded-lg font-medium transition-colors flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                <i class="fas fa-wifi"></i>
                อ่าน/เขียน NFC
            </a>
            @if(!$nfcCard->is_paired)
                <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}"
                   class="px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-link"></i>
                    จับคู่กับผู้ใช้
                </a>
            @endif
        </div>
    </div>

    {{-- Success/Error Messages --}}
    @if(session('success'))
        <div class="border-l-4 border-tr-success text-tr-success px-6 py-4 rounded-lg mb-6 bg-tr-success-soft"
             x-data="{ show: true }"
             x-show="show"
             x-transition
             x-init="setTimeout(() => show = false, 5000)">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <i class="fas fa-check-circle text-xl"></i>
                    <span>{{ session('success') }}</span>
                </div>
                <button @click="show = false" class="text-tr-success hover:text-tr-success">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    @endif

    {{-- Main Card Info Section --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
        {{-- Card Details --}}
        <div class="lg:col-span-2 rounded-xl p-6 border border-tr-border bg-tr-surface">
            <h2 class="text-xl font-semibold text-tr-ink mb-6 flex items-center gap-2">
                <i class="fas fa-info-circle text-tr-info"></i>
                ข้อมูลบัตร
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- Card Number --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">เลขบัตร</label>
                    <div class="flex items-center gap-2">
                        <span class="text-lg font-mono font-bold text-tr-ink">
                            {{ $nfcCard->card_number }}
                        </span>
                        <button onclick="navigator.clipboard.writeText('{{ $nfcCard->card_number }}')"
                                class="text-tr-info hover:text-tr-info"
                                title="คัดลอก">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                </div>

                {{-- Card Name --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">ชื่อบัตร</label>
                    <div class="text-lg font-semibold text-tr-ink">
                        {{ $nfcCard->card_name ?? '-' }}
                    </div>
                </div>

                {{-- Card Type --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">ประเภทบัตร</label>
                    <div>
                        @if($nfcCard->card_type === 'standard')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-ink bg-tr-sunken">
                                <i class="fas fa-star mr-2"></i>
                                มาตรฐาน
                            </span>
                        @elseif($nfcCard->card_type === 'premium')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-gold-ink bg-tr-raised">
                                <i class="fas fa-gem mr-2"></i>
                                พรีเมียม
                            </span>
                        @elseif($nfcCard->card_type === 'vip')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-warning bg-tr-warning-soft">
                                <i class="fas fa-crown mr-2"></i>
                                วีไอพี
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Status --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">สถานะ</label>
                    <div>
                        @if($nfcCard->status === 'active')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-success bg-tr-success-soft">
                                <i class="fas fa-check-circle mr-2"></i>
                                ใช้งานอยู่
                            </span>
                        @elseif($nfcCard->status === 'inactive')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-ink bg-tr-sunken">
                                <i class="fas fa-times-circle mr-2"></i>
                                ไม่ใช้งาน
                            </span>
                        @elseif($nfcCard->status === 'blocked')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-danger bg-tr-danger-soft">
                                <i class="fas fa-ban mr-2"></i>
                                บล็อก
                            </span>
                        @elseif($nfcCard->status === 'suspended')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-warning bg-tr-warning-soft">
                                <i class="fas fa-pause-circle mr-2"></i>
                                พักการใช้งาน
                            </span>
                        @elseif($nfcCard->status === 'expired')
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-warning bg-tr-warning-soft">
                                <i class="fas fa-clock mr-2"></i>
                                หมดอายุ
                            </span>
                        @endif
                    </div>
                </div>

                {{-- Issued Date --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">วันที่ออกบัตร</label>
                    <div class="text-lg font-semibold text-tr-ink">
                        {{ $nfcCard->created_at->format('d/m/Y H:i') }}
                    </div>
                    <div class="text-xs text-tr-muted">
                        {{ $nfcCard->created_at->diffForHumans() }}
                    </div>
                </div>

                {{-- Expires At --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">วันหมดอายุ</label>
                    <div class="text-lg font-semibold text-tr-ink">
                        @if($nfcCard->expires_at)
                            {{ $nfcCard->expires_at->format('d/m/Y') }}
                            @if($nfcCard->expires_at->isPast())
                                <span class="text-xs text-tr-danger">
                                    <i class="fas fa-exclamation-circle"></i>
                                    หมดอายุแล้ว
                                </span>
                            @endif
                        @else
                            <span class="text-tr-muted">ไม่กำหนด</span>
                        @endif
                    </div>
                </div>

                {{-- Last Used --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">ใช้งานล่าสุด</label>
                    <div class="text-lg font-semibold text-tr-ink">
                        @if($nfcCard->last_used_at)
                            {{ $nfcCard->last_used_at->format('d/m/Y H:i') }}
                            <div class="text-xs text-tr-muted">
                                {{ $nfcCard->last_used_at->diffForHumans() }}
                            </div>
                        @else
                            <span class="text-tr-muted">ยังไม่เคยใช้งาน</span>
                        @endif
                    </div>
                </div>

                {{-- Paired Status --}}
                <div>
                    <label class="text-sm font-medium text-tr-muted block mb-2">สถานะการจับคู่</label>
                    <div>
                        @if($nfcCard->is_paired)
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-info bg-tr-info-soft">
                                <i class="fas fa-link mr-2"></i>
                                จับคู่แล้ว
                            </span>
                        @else
                            <span class="inline-flex items-center px-4 py-2 rounded-lg text-sm font-semibold text-tr-ink bg-tr-sunken">
                                <i class="fas fa-unlink mr-2"></i>
                                ยังไม่ได้จับคู่
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Notes --}}
            @if($nfcCard->notes)
                <div class="mt-6 pt-6 border-t border-tr-border">
                    <label class="text-sm font-medium text-tr-muted block mb-2">
                        <i class="fas fa-sticky-note mr-1"></i>
                        หมายเหตุ
                    </label>
                    <div class="p-4 rounded-lg border border-tr-warning text-tr-ink bg-tr-warning-soft">
                        {{ $nfcCard->notes }}
                    </div>
                </div>
            @endif
        </div>

        {{-- Balance & User Info --}}
        <div class="space-y-6">
            {{-- Balance Card --}}
            <div class="rounded-xl p-6 text-white bg-tr-navy">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-semibold text-white/85">ยอดเงินคงเหลือ</h3>
                    <i class="fas fa-wallet text-2xl text-white/30"></i>
                </div>
                <div class="text-4xl font-bold mb-2">
                    ฿{{ number_format($nfcCard->balance, 2) }}
                </div>
                @if($nfcCard->credit_limit > 0)
                    <div class="text-sm text-white/85">
                        วงเงินเครดิต: ฿{{ number_format($nfcCard->credit_limit, 2) }}
                    </div>
                @endif
            </div>

            {{-- User Info --}}
            @if($nfcCard->user)
                <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                    <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-user text-tr-gold-ink"></i>
                        ผู้ถือบัตร
                    </h3>
                    <div class="flex items-center gap-4 mb-4">
                        <div class="w-16 h-16 rounded-full flex items-center justify-center text-tr-gold-ink text-2xl font-bold bg-tr-raised border border-tr-gold-line">
                            {{ strtoupper(substr($nfcCard->user->name, 0, 2)) }}
                        </div>
                        <div class="flex-1">
                            <div class="font-semibold text-tr-ink">
                                {{ $nfcCard->user->name }}
                            </div>
                            <div class="text-sm text-tr-muted">
                                {{ $nfcCard->user->email }}
                            </div>
                        </div>
                    </div>
                    <a href="{{ route('admin.users.show', $nfcCard->user) }}"
                       class="block w-full px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors text-center bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-external-link-alt mr-2"></i>
                        ดูโปรไฟล์ผู้ใช้
                    </a>

                    @if($nfcCard->paired_at)
                        <div class="mt-4 text-xs text-tr-muted">
                            จับคู่เมื่อ: {{ $nfcCard->paired_at->format('d/m/Y H:i') }}
                        </div>
                    @endif
                </div>
            @else
                <div class="rounded-xl p-6 border border-tr-border text-center bg-tr-surface">
                    <i class="fas fa-user-slash text-4xl text-tr-muted mb-3"></i>
                    <p class="text-tr-muted mb-4">บัตรนี้ยังไม่ได้จับคู่กับผู้ใช้</p>
                    <a href="{{ route('admin.nfc-cards.pair-form', $nfcCard) }}"
                       class="inline-block px-4 py-2 hover:bg-tr-primary-hover rounded-lg font-medium transition-colors bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-link mr-2"></i>
                        จับคู่ตอนนี้
                    </a>
                </div>
            @endif

            {{-- Issuer Info --}}
            @if($nfcCard->issuer)
                <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                    <h3 class="font-semibold text-tr-ink mb-3 flex items-center gap-2">
                        <i class="fas fa-user-tie text-tr-info"></i>
                        ผู้ออกบัตร
                    </h3>
                    <div class="text-sm space-y-1">
                        <div class="font-medium text-tr-ink">
                            {{ $nfcCard->issuer->name }}
                        </div>
                        <div class="text-tr-muted">
                            {{ $nfcCard->issuer->email }}
                        </div>
                    </div>
                </div>
            @endif

            {{-- NFC Info Card --}}
            <div class="rounded-xl p-6 border border-tr-border bg-tr-surface">
                <h3 class="font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-wifi text-tr-gold-ink"></i>
                    ข้อมูล NFC
                </h3>

                <div class="space-y-4">
                    {{-- NFC UID --}}
                    <div>
                        <label class="text-xs font-medium text-tr-muted block mb-1">NFC UID</label>
                        @if($nfcCard->nfc_uid)
                            <div class="flex items-center gap-2">
                                <code class="text-sm font-mono px-2 py-1 rounded text-tr-ink bg-tr-sunken">
                                    {{ $nfcCard->nfc_uid }}
                                </code>
                                <button onclick="navigator.clipboard.writeText('{{ $nfcCard->nfc_uid }}')"
                                        class="text-tr-info hover:text-tr-info text-sm"
                                        title="คัดลอก">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </div>
                        @else
                            <span class="text-sm text-tr-muted">ยังไม่ได้เขียนลงบัตร</span>
                        @endif
                    </div>

                    {{-- Anti-Counterfeit Status --}}
                    <div>
                        <label class="text-xs font-medium text-tr-muted block mb-1">รหัสป้องกันปลอม</label>
                        @if($nfcCard->anti_counterfeit_code)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                <i class="fas fa-shield-alt mr-1"></i>
                                เขียนแล้ว
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-muted bg-tr-sunken">
                                <i class="fas fa-exclamation-circle mr-1"></i>
                                ยังไม่ได้เขียน
                            </span>
                        @endif
                    </div>

                    {{-- Written At --}}
                    @if($nfcCard->nfc_written_at)
                        <div>
                            <label class="text-xs font-medium text-tr-muted block mb-1">เขียนข้อมูลเมื่อ</label>
                            <div class="text-sm text-tr-ink">
                                {{ $nfcCard->nfc_written_at->format('d/m/Y H:i') }}
                            </div>
                            <div class="text-xs text-tr-muted">
                                {{ $nfcCard->nfc_written_at->diffForHumans() }}
                            </div>
                        </div>
                    @endif

                    {{-- Card Type Detected --}}
                    @if($nfcCard->card_type_detected)
                        <div>
                            <label class="text-xs font-medium text-tr-muted block mb-1">ประเภทบัตร NFC</label>
                            <div class="text-sm text-tr-ink">
                                {{ $nfcCard->card_type_detected_label ?? $nfcCard->card_type_detected }}
                            </div>
                        </div>
                    @endif

                    {{-- Lock Status --}}
                    <div>
                        <label class="text-xs font-medium text-tr-muted block mb-1">สถานะล็อค</label>
                        @if($nfcCard->is_locked)
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                <i class="fas fa-lock mr-1"></i>
                                ล็อคแล้ว
                            </span>
                        @else
                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-info bg-tr-info-soft">
                                <i class="fas fa-lock-open mr-1"></i>
                                ปลดล็อค
                            </span>
                        @endif
                    </div>
                </div>

                {{-- NFC Action Button --}}
                <div class="mt-4 pt-4 border-t border-tr-border">
                    <a href="{{ route('admin.nfc-cards.pair-and-write', $nfcCard) }}"
                       class="block w-full px-4 py-2 rounded-lg font-medium transition-colors text-center bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-wifi mr-2"></i>
                        อ่าน/เขียน NFC
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- Statistics Section (ถ้ามี) --}}
    @if(isset($statistics) && !empty($statistics))
        <div class="rounded-xl p-6 border border-tr-border mb-6 bg-tr-surface">
            <h2 class="text-xl font-semibold text-tr-ink mb-6 flex items-center gap-2">
                <i class="fas fa-chart-bar text-tr-success"></i>
                สถิติการใช้งาน
            </h2>

            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                @foreach($statistics as $key => $value)
                    <div class="text-center p-4 rounded-lg bg-tr-sunken">
                        <div class="text-2xl font-bold text-tr-ink">
                            {{ is_numeric($value) ? number_format($value) : $value }}
                        </div>
                        <div class="text-sm text-tr-muted mt-1">
                            {{ ucfirst(str_replace('_', ' ', $key)) }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Recent Transactions --}}
    <div class="rounded-xl border border-tr-border bg-tr-surface">
        <div class="p-6 border-b border-tr-border">
            <h2 class="text-xl font-semibold text-tr-ink flex items-center gap-2">
                <i class="fas fa-history text-tr-warning"></i>
                ธุรกรรมล่าสุด
            </h2>
        </div>

        @if($recentTransactions->count() > 0)
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line">
                    <thead class="bg-tr-sunken">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">วันที่</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">ประเภท</th>
                            <th class="px-6 py-3 text-right text-xs font-semibold text-tr-ink uppercase">จำนวน</th>
                            <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">สถานะ</th>
                            <th class="px-6 py-3 text-center text-xs font-semibold text-tr-ink uppercase">รายละเอียด</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line bg-tr-surface">
                        @foreach($recentTransactions as $transaction)
                            <tr class="hover:bg-tr-sunken transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                                    {{ $transaction->created_at->format('d/m/Y H:i') }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                    {{ $transaction->type }}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-right font-semibold">
                                    <span class="{{ $transaction->amount >= 0 ? 'text-tr-success' : 'text-tr-danger' }}">
                                        {{ $transaction->amount >= 0 ? '+' : '' }}฿{{ number_format($transaction->amount, 2) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    @if($transaction->status === 'completed')
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium text-tr-success bg-tr-success-soft">
                                            สำเร็จ
                                        </span>
                                    @elseif($transaction->status === 'pending')
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium text-tr-warning bg-tr-warning-soft">
                                            รอดำเนินการ
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium text-tr-danger bg-tr-danger-soft">
                                            ล้มเหลว
                                        </span>
                                    @endif
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-center">
                                    <button class="text-tr-info hover:text-tr-info text-sm"
                                            title="ดูรายละเอียด">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-12 text-center text-tr-muted">
                <i class="fas fa-receipt text-6xl mb-4 text-tr-muted"></i>
                <p class="text-lg">ยังไม่มีธุรกรรม</p>
                <p class="text-sm">บัตรนี้ยังไม่เคยมีการทำธุรกรรมใดๆ</p>
            </div>
        @endif
    </div>
</div>
@endsection
