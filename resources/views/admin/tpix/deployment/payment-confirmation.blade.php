@extends('layouts.admin-royal')

@section('title', 'ยืนยันการชำระเงิน - TPIX Deployment')

@section('content')
<div class="">
    <div class="">
        {{-- Header --}}
        <div class="mb-8 text-center">
            <h1 class="text-2xl font-bold mb-2 text-tr-ink">
                <i class="fas fa-credit-card text-tr-gold-ink mr-2" aria-hidden="true"></i>ยืนยันการชำระเงิน
            </h1>
            <p class="text-tr-muted">
                กรุณาตรวจสอบรายละเอียดและยืนยันการชำระเงินก่อน Deploy Token
            </p>
        </div>

        {{-- Wallet Connection Status --}}
        <div class="mb-6">
            @php
                $pricingService = app(\App\Services\TPIX\TpixPricingService::class);
                $pricing = $pricingService->calculateTotalPrice($config);
                $requiredTPIX = $pricing['total'];
            @endphp
            <x-tpix.wallet-connector
                :requiredAmount="$requiredTPIX"
                :showBalance="true"
                :required="true"
            />
        </div>

        <div x-data="paymentConfirmation({{ json_encode($pricing) }}, {{ $requiredTPIX }})">
            {{-- Token Information Card --}}
            <div class="rounded-xl p-8 mb-6 border border-tr-border bg-tr-surface">
                <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                    <span class="text-3xl"><i class="fas fa-coins text-tr-gold-ink" aria-hidden="true"></i></span>
                    ข้อมูล Token ที่จะ Deploy
                </h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <p class="text-sm text-tr-muted">ชื่อ Token</p>
                        <p class="text-lg font-semibold text-tr-ink">{{ $config->token_name }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Symbol</p>
                        <p class="text-lg font-semibold text-tr-ink">{{ $config->token_symbol }}</p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Total Supply</p>
                        <p class="text-lg font-semibold text-tr-ink">
                            {{ number_format($config->total_supply) }}
                        </p>
                    </div>
                    <div>
                        <p class="text-sm text-tr-muted">Network</p>
                        <p class="text-lg font-semibold text-tr-ink">
                            TPIX Chain
                        </p>
                    </div>
                </div>

                @if($config->contract_features && count($config->contract_features) > 0)
                <div class="mt-6 pt-6 border-t border-tr-border">
                    <p class="text-sm text-tr-muted mb-3">Features ที่เลือก</p>
                    <div class="flex flex-wrap gap-2">
                        @foreach($config->contract_features as $feature)
                        <span class="px-4 py-2 text-tr-info rounded-full text-sm font-medium bg-tr-info-soft">
                            <i class="fas fa-check text-tr-gold-ink mr-2" aria-hidden="true"></i>{{ ucfirst($feature) }}
                        </span>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>

            {{-- Pricing Breakdown Card --}}
            <div class="rounded-xl p-8 mb-6 border border-tr-border bg-tr-surface">
                <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                    <span class="text-3xl"><i class="fas fa-coins text-tr-gold-ink" aria-hidden="true"></i></span>
                    สรุปค่าบริการ
                </h2>

                <x-tpix.pricing-calculator
                    :config="$config"
                    :showBreakdown="true"
                />
            </div>

            {{-- Payment Agreement --}}
            <div class="rounded-xl p-6 mb-6 border-2 border-tr-warning bg-tr-warning-soft">
                <h3 class="text-lg font-bold text-tr-warning mb-4 flex items-center gap-2">
                    <i class="fas fa-triangle-exclamation text-tr-gold-ink mr-2" aria-hidden="true"></i>ข้อตกลงการชำระเงิน
                </h3>
                <div class="space-y-3 text-sm text-tr-warning">
                    <label class="flex items-start gap-3 cursor-pointer">
                        <input type="checkbox"
                               x-model="agreedToTerms"
                               class="mt-1 w-5 h-5 text-tr-info rounded focus:ring-2 focus:ring-tr-gold-line">
                        <span>
                            ฉันเข้าใจและยอมรับว่า:
                            <ul class="mt-2 ml-5 space-y-1 list-disc">
                                <li>การชำระเงินจะทำผ่าน Web3 Wallet ด้วย TPIX Token เท่านั้น</li>
                                <li>ค่า Gas Fee จะแยกจากค่าบริการและคำนวณเองโดย TPIX Chain</li>
                                <li>หาก Deploy สำเร็จแต่ Verify ล้มเหลว ระบบจะดำเนินการ Verify ให้อีกครั้ง</li>
                                <li>หาก Deploy ล้มเหลว จะได้รับเงินคืน 80% (หัก 20% ค่าดำเนินการ)</li>
                                <li>ไม่สามารถยกเลิกหรือขอคืนเงินได้หลังจาก Deploy สำเร็จแล้ว</li>
                            </ul>
                        </span>
                    </label>
                </div>
            </div>

            {{-- Payment Action Buttons --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                {{-- Status Messages --}}
                <div x-show="statusMessage" x-cloak class="mb-6">
                    <div :class="{
                        'border-tr-success text-tr-success bg-tr-success-soft': statusType === 'success',
                        'border-tr-danger text-tr-danger bg-tr-danger-soft': statusType === 'error',
                        'border-tr-info text-tr-info bg-tr-info-soft': statusType === 'info'
                    }" class="p-4 rounded-xl border-l-4">
                        <p x-text="statusMessage"></p>
                    </div>
                </div>

                {{-- Transaction Hash Display --}}
                <div x-show="txHash" x-cloak class="mb-6">
                    <div class="p-4 rounded-xl border border-tr-info bg-tr-info-soft">
                        <p class="text-sm text-tr-info mb-2">Transaction Hash:</p>
                        <div class="flex items-center gap-2">
                            <code class="text-xs px-3 py-2 rounded flex-1 overflow-x-auto bg-tr-surface" x-text="txHash"></code>
                            <button @click="copyTxHash()" class="px-3 py-2 rounded hover:bg-tr-primary-hover transition text-sm bg-tr-primary text-tr-on-primary">
                                Copy
                            </button>
                        </div>
                        <a :href="`https://explorer.tpix.io/tx/${txHash}`" target="_blank"
                           class="text-sm text-tr-info hover:underline mt-2 inline-block">
                            ดูบน Block Explorer →
                        </a>
                    </div>
                </div>

                {{-- Action Buttons --}}
                <div class="flex flex-col sm:flex-row gap-4">
                    <button @click="cancelPayment()"
                            :disabled="processing"
                            class="flex-1 px-8 py-4 text-tr-ink rounded-xl font-semibold hover:bg-tr-sunken transition disabled:opacity-50 disabled:cursor-not-allowed bg-tr-sunken">
                        ← ย้อนกลับ
                    </button>

                    {{-- ต้องซ่อนปุ่มตั้งแต่หน้านี้ เพราะ processPayment โอนเงินบนเชนก่อนแล้วค่อยบันทึกลงระบบ --}}
                    @if($blockedReason)
                        <div class="flex-1 p-4 border-l-4 border-tr-warning rounded-r-xl text-sm text-tr-warning bg-tr-warning-soft">
                            {{ $blockedReason }}
                        </div>
                    @else
                    <button @click="processPayment()"
                            :disabled="!canProceedPayment()"
                            class="flex-1 px-8 py-4 rounded-xl font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed bg-tr-primary text-tr-on-primary">
                        <span x-show="!processing"><i class="fas fa-credit-card text-tr-gold-ink mr-2" aria-hidden="true"></i>ชำระเงิน {{ number_format($requiredTPIX, 2) }} TPIX</span>
                        <span x-show="processing" class="flex items-center justify-center gap-2">
                            <svg class="animate-spin h-5 w-5 text-tr-ink" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>กำลังประมวลผล...</span>
                        </span>
                    </button>
                    @endif
                </div>

                {{-- Helper Text --}}
                <div class="mt-6 text-center">
                    <p class="text-sm text-tr-muted">
                        <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>คำแนะนำ:</strong>
                        <span x-show="!window.ethereum">กรุณาเชื่อมต่อ Web3 Wallet ก่อนชำระเงิน</span>
                        <template x-if="window.ethereum && !agreedToTerms">
                            กรุณายอมรับข้อตกลงด้านบนก่อนดำเนินการ
                        </template>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
/**
 * Alpine.js Component สำหรับ Payment Confirmation
 */
function paymentConfirmation(pricing, requiredAmount) {
    return {
        pricing: pricing,
        requiredAmount: requiredAmount,
        agreedToTerms: false,
        processing: false,
        statusMessage: '',
        statusType: 'info',
        txHash: '',

        /**
         * ตรวจสอบว่าสามารถดำเนินการชำระเงินได้หรือไม่
         */
        canProceedPayment() {
            // ต้องเชื่อมต่อ wallet
            if (!window.ethereum) {
                return false;
            }

            // ต้องยอมรับข้อตกลง
            if (!this.agreedToTerms) {
                return false;
            }

            // ต้องไม่กำลังประมวลผล
            if (this.processing) {
                return false;
            }

            return true;
        },

        /**
         * ประมวลผลการชำระเงิน
         */
        async processPayment() {
            if (!this.canProceedPayment()) {
                return;
            }

            this.processing = true;
            this.statusMessage = 'กำลังเตรียมการชำระเงิน...';
            this.statusType = 'info';

            try {
                // 1. ตรวจสอบ wallet connection
                const accounts = await window.ethereum.request({ method: 'eth_accounts' });
                if (accounts.length === 0) {
                    throw new Error('กรุณาเชื่อมต่อ Web3 Wallet ก่อน');
                }
                const walletAddress = accounts[0];

                // 2. ตรวจสอบ Chain ID
                const chainId = await window.ethereum.request({ method: 'eth_chainId' });
                if (chainId !== '0x1389') { // 5001
                    this.statusMessage = 'กำลัง Switch ไป TPIX Chain...';
                    await window.ethereum.request({
                        method: 'wallet_switchEthereumChain',
                        params: [{ chainId: '0x1389' }],
                    });
                }

                // 3. ตรวจสอบ TPIX Balance
                this.statusMessage = 'กำลังตรวจสอบยอด TPIX...';
                const balance = await window.ethereum.request({
                    method: 'eth_getBalance',
                    params: [walletAddress, 'latest']
                });
                const balanceTPIX = parseInt(balance, 16) / 1e18;

                if (balanceTPIX < this.requiredAmount) {
                    throw new Error(`TPIX ไม่เพียงพอ! ต้องการ ${this.requiredAmount} TPIX แต่มีเพียง ${balanceTPIX.toFixed(2)} TPIX`);
                }

                // 4. สร้าง Payment Transaction
                this.statusMessage = 'กำลังสร้าง Transaction...';
                const serviceWallet = '{{ config("tpix-pricing.service_fee_wallet", "0x742d35Cc6634C0532925a3b844Bc9e7595f0bEb") }}';
                const amountWei = '0x' + Math.floor(this.requiredAmount * 1e18).toString(16);

                const txHash = await window.ethereum.request({
                    method: 'eth_sendTransaction',
                    params: [{
                        from: walletAddress,
                        to: serviceWallet,
                        value: amountWei,
                        gas: '0x5208', // 21000
                    }],
                });

                this.txHash = txHash;
                this.statusMessage = 'Transaction ส่งสำเร็จ! กำลังรอ Confirmation...';
                this.statusType = 'success';

                // 5. บันทึกข้อมูลการชำระเงินผ่าน Laravel
                const response = await fetch('{{ route("admin.tpix.deployment.payment.process", $config->slug) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({
                        wallet_address: walletAddress,
                        payment_tx_hash: txHash,
                        payment_amount: this.requiredAmount,
                        pricing_breakdown: this.pricing.breakdown,
                        subtotal_amount: this.pricing.subtotal,
                        discount_amount: this.pricing.discount,
                    }),
                });

                const result = await response.json();

                if (result.success) {
                    this.statusMessage = 'ชำระเงินสำเร็จ! กำลัง Redirect ไปหน้า Deploy...';
                    this.statusType = 'success';

                    // Redirect ไปหน้า Deploy หลัง 2 วินาที
                    setTimeout(() => {
                        window.location.href = '{{ route("admin.tpix.deployment.step5", $config->slug) }}';
                    }, 2000);
                } else {
                    throw new Error(result.message || 'เกิดข้อผิดพลาดในการบันทึกข้อมูล');
                }

            } catch (error) {
                console.error('Payment Error:', error);
                this.statusMessage = 'เกิดข้อผิดพลาด: ' + (error.message || 'Unknown error');
                this.statusType = 'error';
                this.processing = false;
            }
        },

        /**
         * ยกเลิกการชำระเงิน
         */
        async cancelPayment() {
            if (await trAsk('ยืนยันการยกเลิกการชำระเงิน?')) {
                window.location.href = '{{ route("admin.tpix.deployment.step4", $config->slug) }}';
            }
        },

        /**
         * Copy Transaction Hash
         */
        async copyTxHash() {
            try {
                await navigator.clipboard.writeText(this.txHash);
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'success', message: 'Copy Transaction Hash สำเร็จ!' } }));
            } catch (err) {
                console.error('Failed to copy:', err);
            }
        },
    };
}
</script>
@endpush
@endsection
