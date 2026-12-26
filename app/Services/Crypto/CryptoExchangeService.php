<?php

namespace App\Services\Crypto;

use App\Models\CryptoCurrency;
use App\Models\CryptoExchangeRate;
use App\Models\CryptoExchangeTransaction;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CryptoExchangeService
{
    protected CryptoPriceService $priceService;

    protected WalletService $walletService;

    protected CryptoWalletService $cryptoWalletService;

    public function __construct(
        CryptoPriceService $priceService,
        WalletService $walletService,
        CryptoWalletService $cryptoWalletService
    ) {
        $this->priceService = $priceService;
        $this->walletService = $walletService;
        $this->cryptoWalletService = $cryptoWalletService;
    }

    /** ส่งรายการเดิมซ้ำภายในกี่วินาทีถือว่ากดซ้ำ */
    private const DUPLICATE_WINDOW_SECONDS = 10;

    /** ทศนิยมของจำนวนเหรียญ (เท่ากับที่หน้าเว็บแสดงและช่องขายรับ) */
    private const COIN_DECIMALS = 8;

    /**
     * ซื้อเหรียญด้วยเงินบาทในกระเป๋า
     *
     * ลำดับ: ตรวจ PIN และดึงราคาก่อนเปิด transaction → ล็อกกระเป๋าคริปโต → หักเงินบาท → เพิ่มเหรียญ
     * ผิดพลาดขั้นไหนต้องคืนทั้งหมด ห้ามมีกรณีหักเงินแล้วเหรียญไม่เข้า
     */
    public function buyCrypto(
        User $user,
        CryptoCurrency $currency,
        float $thbAmount,
        ?CryptoWallet $cryptoWallet = null,
        #[\SensitiveParameter] ?string $pin = null,
        array $options = []
    ): CryptoExchangeTransaction {
        try {
            $thbAmount = round($thbAmount, 2);
            $this->assertExchangeOpen($currency);
            $this->assertMinimum($currency, $thbAmount);

            $thbWallet = $this->walletService->getOrCreateWallet($user);
            $this->assertThbPin($thbWallet, (string) $pin);

            if ($thbWallet->balance < $thbAmount) {
                throw new \Exception('ยอดเงินบาทในกระเป๋าไม่เพียงพอ');
            }

            $cryptoWallet ??= $this->cryptoWalletService->getOrCreateDefaultWallet($user);
            $this->assertExchangeWallet($cryptoWallet, $user);

            $rate = $this->currentRate($currency);
            $cryptoAmount = $this->truncate($rate->calculateCryptoFromTHB($thbAmount), self::COIN_DECIMALS);
            if (bccomp($cryptoAmount, '0', self::COIN_DECIMALS) <= 0) {
                throw new \Exception('ยอดเงินน้อยเกินไปสำหรับซื้อเหรียญนี้');
            }

            $feePercentage = $currency->exchange_fee_percentage;
            $feeAmount = $thbAmount * ($feePercentage / 100);

            $exchangeTx = DB::transaction(function () use ($user, $currency, $thbAmount, $thbWallet, $cryptoWallet, $pin, $options, $rate, $cryptoAmount, $feePercentage, $feeAmount) {
                $cryptoWallet = $this->lockCryptoWallet($cryptoWallet);
                $this->assertNotDuplicate($user, 'buy', $currency, $thbAmount);

                $exchangeTx = CryptoExchangeTransaction::create([
                    'user_id' => $user->id,
                    'type' => 'buy',
                    'from_currency_type' => 'fiat',
                    'from_currency_code' => 'THB',
                    'from_amount' => $thbAmount,
                    'from_wallet_id' => $thbWallet->id,
                    'to_currency_type' => 'crypto',
                    'to_currency_code' => $currency->code,
                    'to_amount' => $cryptoAmount,
                    'to_crypto_wallet_id' => $cryptoWallet->id,
                    'exchange_rate' => $rate->buy_rate_thb,
                    'crypto_exchange_rate_id' => $rate->id,
                    'fee_percentage' => $feePercentage,
                    'fee_amount' => $feeAmount,
                    'fee_currency' => 'THB',
                    'final_from_amount' => $thbAmount,
                    'final_to_amount' => $cryptoAmount,
                    'status' => 'pending',
                    'max_slippage_percentage' => $options['max_slippage'] ?? 1.0,
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'description' => "ซื้อ {$cryptoAmount} {$currency->code} ด้วยเงิน ".number_format($thbAmount, 2).' บาท',
                ]);

                // เพิ่มเหรียญก่อนหักเงิน: ล็อกยอดเหรียญ → กระเป๋าบาท ลำดับเดียวกับตอนขาย กัน deadlock
                $this->cryptoWalletService->lockBalanceAddress($cryptoWallet, $currency)
                    ->increment('balance', $cryptoAmount, ['balance_updated_at' => now()]);

                $walletTx = $this->walletService->withdraw(
                    $thbWallet,
                    $thbAmount,
                    (string) $pin,
                    "ซื้อเหรียญ {$currency->code}",
                    'exchange_buy',
                    $exchangeTx->id,
                    [
                        'exchange_transaction_id' => $exchangeTx->id,
                        'crypto_currency' => $currency->code,
                        'crypto_amount' => $cryptoAmount,
                    ]
                );

                $cryptoTx = CryptoTransaction::create([
                    'user_id' => $user->id,
                    'crypto_wallet_id' => $cryptoWallet->id,
                    'crypto_currency_id' => $currency->id,
                    'type' => 'exchange_buy',
                    'amount' => $cryptoAmount,
                    'fee' => 0, // ค่าธรรมเนียมรวมอยู่ในราคาซื้อเป็นเงินบาทแล้ว
                    'amount_thb' => $thbAmount,
                    'exchange_rate' => $rate->buy_rate_thb,
                    'status' => 'completed',
                    'confirmations' => 999, // รายการภายในระบบ ไม่ได้ขึ้นเชน
                    'confirmations_required' => 0,
                    'wallet_transaction_id' => $walletTx->id,
                    'description' => "ซื้อเหรียญ {$currency->code} ด้วยเงินบาท",
                    'network' => $currency->network,
                    'completed_at' => now(),
                ]);

                return $this->complete($exchangeTx, $walletTx, $cryptoTx);
            });
        } catch (\Throwable $e) {
            // จับ Throwable ไม่ใช่ Exception: TypeError ก็ต้องลง log และตอบผู้ใช้เป็นข้อความปกติ
            Log::error('Crypto purchase failed', [
                'user_id' => $user->id,
                'currency' => $currency->code,
                'thb_amount' => $thbAmount,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        Log::info('Crypto purchase completed', [
            'user_id' => $user->id,
            'exchange_id' => $exchangeTx->exchange_id,
            'currency' => $currency->code,
            'thb_amount' => $thbAmount,
            'crypto_amount' => $cryptoAmount,
        ]);

        return $exchangeTx;
    }

    /**
     * ขายเหรียญรับเงินบาทเข้ากระเป๋า (ลำดับเดียวกับ buyCrypto)
     */
    public function sellCrypto(
        User $user,
        CryptoCurrency $currency,
        float $cryptoAmount,
        ?CryptoWallet $cryptoWallet = null,
        #[\SensitiveParameter] ?string $pin = null,
        array $options = []
    ): CryptoExchangeTransaction {
        try {
            $coins = $this->truncate($cryptoAmount, self::COIN_DECIMALS);
            $this->assertExchangeOpen($currency);

            $cryptoWallet ??= $this->cryptoWalletService->getOrCreateDefaultWallet($user);
            $this->assertExchangeWallet($cryptoWallet, $user);

            // ตรวจนอก transaction ไม่งั้นตัวนับ PIN ผิดถูก rollback = เดาได้ไม่จำกัด
            if (! $cryptoWallet->verifyPin((string) $pin)) {
                throw new \Exception('PIN กระเป๋าคริปโตไม่ถูกต้อง');
            }

            if (bccomp($coins, '0', self::COIN_DECIMALS) <= 0) {
                throw new \Exception('กรุณาระบุจำนวนเหรียญ');
            }

            $thbWallet = $this->walletService->getOrCreateWallet($user);
            if ($message = $thbWallet->lockMessage()) {
                throw new \Exception($message);
            }

            $rate = $this->currentRate($currency);
            $thbAmount = $rate->calculateSellPrice((float) $coins);
            $feePercentage = $currency->exchange_fee_percentage;
            $feeAmount = $thbAmount * ($feePercentage / 100);
            $finalThbAmount = (float) $this->truncate($thbAmount - $feeAmount, 2);
            $this->assertMinimum($currency, $finalThbAmount);

            $exchangeTx = DB::transaction(function () use ($user, $currency, $coins, $cryptoWallet, $thbWallet, $options, $rate, $thbAmount, $feePercentage, $feeAmount, $finalThbAmount) {
                $cryptoWallet = $this->lockCryptoWallet($cryptoWallet);
                $this->assertNotDuplicate($user, 'sell', $currency, $coins);

                if (! $this->cryptoWalletService->deductBalance($cryptoWallet, $currency, $coins)) {
                    throw new \Exception('ยอดเหรียญในกระเป๋าไม่เพียงพอ');
                }

                $exchangeTx = CryptoExchangeTransaction::create([
                    'user_id' => $user->id,
                    'type' => 'sell',
                    'from_currency_type' => 'crypto',
                    'from_currency_code' => $currency->code,
                    'from_amount' => $coins,
                    'from_crypto_wallet_id' => $cryptoWallet->id,
                    'to_currency_type' => 'fiat',
                    'to_currency_code' => 'THB',
                    'to_amount' => $thbAmount,
                    'to_wallet_id' => $thbWallet->id,
                    'exchange_rate' => $rate->sell_rate_thb,
                    'crypto_exchange_rate_id' => $rate->id,
                    'fee_percentage' => $feePercentage,
                    'fee_amount' => $feeAmount,
                    'fee_currency' => 'THB',
                    'final_from_amount' => $coins,
                    'final_to_amount' => $finalThbAmount,
                    'status' => 'pending',
                    'max_slippage_percentage' => $options['max_slippage'] ?? 1.0,
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                    'description' => "ขาย {$coins} {$currency->code} ได้รับ ".number_format($finalThbAmount, 2).' บาท',
                ]);

                $walletTx = $this->walletService->deposit(
                    $thbWallet,
                    $finalThbAmount,
                    "ขายเหรียญ {$currency->code}",
                    'exchange_sell',
                    $exchangeTx->id,
                    [
                        'exchange_transaction_id' => $exchangeTx->id,
                        'crypto_currency' => $currency->code,
                        'crypto_amount' => $coins,
                        'fee_deducted' => $feeAmount,
                    ]
                );

                $cryptoTx = CryptoTransaction::create([
                    'user_id' => $user->id,
                    'crypto_wallet_id' => $cryptoWallet->id,
                    'crypto_currency_id' => $currency->id,
                    'type' => 'exchange_sell',
                    'amount' => $coins,
                    'fee' => 0,
                    'amount_thb' => $thbAmount,
                    'exchange_rate' => $rate->sell_rate_thb,
                    'status' => 'completed',
                    'confirmations' => 999,
                    'confirmations_required' => 0,
                    'wallet_transaction_id' => $walletTx->id,
                    'description' => "ขายเหรียญ {$currency->code} รับเงินบาท",
                    'network' => $currency->network,
                    'completed_at' => now(),
                ]);

                return $this->complete($exchangeTx, $walletTx, $cryptoTx);
            });
        } catch (\Throwable $e) {
            Log::error('Crypto sale failed', [
                'user_id' => $user->id,
                'currency' => $currency->code,
                'crypto_amount' => $cryptoAmount,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        Log::info('Crypto sale completed', [
            'user_id' => $user->id,
            'exchange_id' => $exchangeTx->exchange_id,
            'currency' => $currency->code,
            'crypto_amount' => $coins,
            'thb_amount' => $finalThbAmount,
            'fee' => $feeAmount,
        ]);

        return $exchangeTx;
    }

    private function assertExchangeOpen(CryptoCurrency $currency): void
    {
        if (! $currency->is_active || ! $currency->exchange_enabled) {
            throw new \Exception('เหรียญนี้ยังไม่เปิดให้แลกเปลี่ยน');
        }
    }

    private function assertMinimum(CryptoCurrency $currency, float $thbAmount): void
    {
        if ($thbAmount <= 0 || $thbAmount < $currency->min_exchange_amount) {
            throw new \Exception('ยอดแลกเปลี่ยนขั้นต่ำ '.number_format((float) $currency->min_exchange_amount, 2).' บาท');
        }
    }

    /**
     * ตรวจ PIN กระเป๋าเงินบาทด้วยกติกาเดียวกับการโอนเงินออก (เรียกนอก transaction เท่านั้น)
     */
    private function assertThbPin(Wallet $wallet, #[\SensitiveParameter] string $pin): void
    {
        $message = $wallet->lockMessage();
        if (! $message && ! $wallet->hasPIN()) {
            $message = 'กรุณาตั้ง PIN กระเป๋าเงินบาทก่อนซื้อเหรียญ';
        }

        $message ??= $this->walletService->webPinWaitMessage($wallet)
            ?? $this->walletService->pinError($wallet, $pin, 'Invalid PIN attempt (crypto buy)');

        if ($message) {
            throw new \Exception($message);
        }
    }

    /**
     * แลกเปลี่ยนได้เฉพาะกระเป๋าที่ระบบดูแล — เหรียญในกระเป๋าภายนอก (MetaMask) ระบบหักหรือเติมให้ไม่ได้จริง
     */
    private function assertExchangeWallet(?CryptoWallet $wallet, User $user): void
    {
        if (! $wallet || (int) $wallet->user_id !== (int) $user->id || ! $wallet->isCustodial()) {
            throw new \Exception('กระเป๋านี้ใช้แลกเปลี่ยนไม่ได้ กรุณาตั้งกระเป๋าในระบบเป็นกระเป๋าหลัก');
        }

        if (! $wallet->isActive()) {
            throw new \Exception('กระเป๋าคริปโตถูกล็อก ทำรายการไม่ได้ในขณะนี้');
        }
    }

    private function currentRate(CryptoCurrency $currency): CryptoExchangeRate
    {
        return $this->priceService->getCurrentRate($currency)
            ?? throw new \Exception('ดึงราคาแลกเปลี่ยนไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
    }

    /** ล็อกแถวกระเป๋าคริปโตให้ซื้อ/ขายทีละรายการ แล้วตรวจสถานะล่าสุดอีกครั้ง */
    private function lockCryptoWallet(CryptoWallet $wallet): CryptoWallet
    {
        $locked = CryptoWallet::whereKey($wallet->id)->lockForUpdate()->first();
        if (! $locked || $locked->status !== 'active') {
            throw new \Exception('กระเป๋าคริปโตถูกล็อก ทำรายการไม่ได้ในขณะนี้');
        }

        return $locked;
    }

    /** กดส่งซ้ำ/เน็ตส่งคำขอเดิมสองรอบ — ต้องเรียกหลังล็อกกระเป๋าแล้ว */
    private function assertNotDuplicate(User $user, string $type, CryptoCurrency $currency, float|string $fromAmount): void
    {
        $duplicate = CryptoExchangeTransaction::where('user_id', $user->id)
            ->where('type', $type)
            ->where($type === 'buy' ? 'to_currency_code' : 'from_currency_code', $currency->code)
            ->where('from_amount', $fromAmount)
            ->where('status', 'completed')
            ->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_WINDOW_SECONDS))
            ->exists();

        if ($duplicate) {
            throw new \Exception('รายการนี้เพิ่งทำสำเร็จไปแล้ว ดูได้ที่ประวัติการแลกเปลี่ยน');
        }
    }

    private function complete(
        CryptoExchangeTransaction $exchangeTx,
        WalletTransaction $walletTx,
        CryptoTransaction $cryptoTx
    ): CryptoExchangeTransaction {
        $exchangeTx->update([
            'wallet_transaction_id' => $walletTx->id,
            'crypto_transaction_id' => $cryptoTx->id,
        ]);
        $exchangeTx->markAsCompleted();

        return $exchangeTx;
    }

    /** ปัดลงเป็นสตริงทศนิยม (ตัดเศษคลาดเคลื่อนของ float ก่อน) — ปัดขึ้นจะจ่ายเกินราคาจริง */
    private function truncate(float $value, int $decimals): string
    {
        return bcadd(number_format($value, $decimals + 4, '.', ''), '0', $decimals);
    }

    /**
     * Get exchange preview
     *
     * @param  string  $type  ('buy' or 'sell')
     */
    public function getExchangePreview(
        CryptoCurrency $currency,
        float $amount,
        string $type,
        string $fromCurrency = 'THB'
    ): ?array {
        return $this->priceService->calculateExchangePreview(
            $currency,
            $amount,
            $fromCurrency,
            $type
        );
    }

    /**
     * Get user's exchange history
     *
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public function getExchangeHistory(User $user, array $filters = [])
    {
        $query = CryptoExchangeTransaction::where('user_id', $user->id);

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['currency'])) {
            $query->currency($filters['currency']);
        }

        return $query->with(['fromWallet', 'toWallet', 'fromCryptoWallet', 'toCryptoWallet'])
            ->recent()
            ->paginate($filters['per_page'] ?? 20);
    }

    /**
     * Cancel exchange (if still pending)
     */
    public function cancelExchange(CryptoExchangeTransaction $exchange, User $user): bool
    {
        if ($exchange->user_id !== $user->id) {
            throw new \Exception('Unauthorized');
        }

        if (! $exchange->isPending()) {
            throw new \Exception('Can only cancel pending exchanges');
        }

        DB::beginTransaction();
        try {
            // Refund THB or Crypto depending on type
            if ($exchange->type === 'buy' && $exchange->walletTransaction) {
                // Refund THB
                $this->walletService->refund(
                    $exchange->walletTransaction,
                    auth()->user(), // Admin user for refund
                    'Exchange cancelled by user'
                );
            } elseif ($exchange->type === 'sell' && $exchange->cryptoTransaction) {
                // Refund Crypto (restore balance)
                $address = $exchange->fromCryptoWallet->cryptoAddresses()
                    ->where('crypto_currency_id', $exchange->cryptoTransaction->crypto_currency_id)
                    ->first();

                if ($address) {
                    $address->updateBalanceFromBlockchain(
                        $address->balance + $exchange->from_amount
                    );
                }
            }

            $exchange->update([
                'status' => 'cancelled',
            ]);

            DB::commit();

            Log::info('Exchange cancelled', [
                'exchange_id' => $exchange->exchange_id,
                'user_id' => $user->id,
            ]);

            return true;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to cancel exchange', [
                'exchange_id' => $exchange->exchange_id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
