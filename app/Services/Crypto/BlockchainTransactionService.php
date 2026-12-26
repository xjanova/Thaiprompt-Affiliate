<?php

namespace App\Services\Crypto;

use App\Exceptions\BroadcastUncertainException;
use App\Models\CryptoAddress;
use App\Models\CryptoCurrency;
use App\Models\CryptoTransaction;
use App\Models\CryptoWallet;
use App\Support\SafeLog;
use Illuminate\Support\Facades\Log;
use Web3\Web3;

class BlockchainTransactionService
{
    /** ล้มก่อนยิงออกไป หรือ node ปฏิเสธชัดเจน — เหรียญยังอยู่ คืนยอดได้ */
    public const BROADCAST_NOT_SENT = 'not_sent';

    /** node รับธุรกรรมแล้ว มี tx_hash */
    public const BROADCAST_SENT = 'sent';

    /** ยิงออกไปแล้วแต่ไม่รู้ผล — ต้องให้คนตรวจ */
    public const BROADCAST_UNKNOWN = 'unknown';

    protected Web3Service $web3Service;

    protected CryptoPriceService $priceService;

    public function __construct(
        Web3Service $web3Service,
        CryptoPriceService $priceService
    ) {
        $this->web3Service = $web3Service;
        $this->priceService = $priceService;
    }

    /**
     * ส่งเหรียญไปที่อยู่ภายนอก
     *
     * ผลลัพธ์มีคีย์ `broadcast` (BROADCAST_*) เสมอ ผู้เรียกต้องใช้ค่านี้ตัดสินว่าคืนยอดได้ไหม
     * `success = false` อย่างเดียวไม่ได้แปลว่าเหรียญยังไม่ออก
     *
     * @return array{success: bool, broadcast: string, tx_hash?: string, transaction_id?: int, gas_fee?: float, error?: string}
     */
    public function sendTransaction(
        CryptoWallet $wallet,
        string $toAddress,
        float $amount,
        CryptoCurrency $currency,
        string $network = 'ethereum'
    ): array {
        try {
            // Validate wallet has sufficient balance
            $balance = $this->getWalletBalance($wallet, $currency);
            if ($balance < $amount) {
                throw new \Exception('Insufficient balance');
            }

            // Estimate gas fee
            $gasFee = $this->estimateGasFee($network, $currency);

            // Get wallet's private key (for custodial wallets only)
            if ($wallet->type !== 'custodial') {
                throw new \Exception('Can only send from custodial wallets');
            }

            $fromAddress = $wallet->cryptoAddresses()
                ->whereHas('currency', fn ($q) => $q->where('network', $network))
                ->first();

            if (! $fromAddress) {
                throw new \Exception('No address found for this network');
            }

            // Create pending transaction record
            $transaction = $this->createPendingTransaction(
                $wallet,
                $currency,
                $fromAddress->address,
                $toAddress,
                $amount,
                $gasFee,
                'withdrawal'
            );

            // Execute blockchain transaction
            $txHash = $this->executeBlockchainTransaction(
                $fromAddress,
                $toAddress,
                $amount,
                $currency,
                $network
            );

        } catch (\Throwable $e) {
            // Throwable: TypeError ฯลฯ ระหว่างส่งต้องไม่หลุดออกไปโดยไม่บอกว่าส่งแล้วหรือยัง
            $uncertain = $e instanceof BroadcastUncertainException;
            $error = SafeLog::exceptionMessage($e);

            Log::error('Failed to send blockchain transaction', [
                'wallet_id' => $wallet->id,
                'broadcast' => $uncertain ? self::BROADCAST_UNKNOWN : self::BROADCAST_NOT_SENT,
                'error' => $error,
            ]);

            if (isset($transaction)) {
                // ไม่แน่ใจว่าส่งไปหรือยัง = ยังห้ามตีว่าล้มเหลว
                $this->updateTransactionRecord($transaction, $uncertain
                    ? ['error_message' => $error]
                    : ['status' => 'failed', 'error_message' => $error]);
            }

            return [
                'success' => false,
                'broadcast' => $uncertain ? self::BROADCAST_UNKNOWN : self::BROADCAST_NOT_SENT,
                'error' => $error,
            ];
        }

        // เหรียญออกไปแล้ว: ตั้งแต่ตรงนี้ทุกอย่างที่ล้มต้องไม่กลบ tx_hash
        Log::info('Blockchain transaction sent', [
            'tx_hash' => $txHash,
            'from' => $fromAddress->address,
            'to' => $toAddress,
            'amount' => $amount,
            'currency' => $currency->code,
        ]);

        $this->updateTransactionRecord($transaction, [
            'tx_hash' => $txHash,
            'status' => 'pending',
            'confirmed_at' => null,
        ]);

        return [
            'success' => true,
            'broadcast' => self::BROADCAST_SENT,
            'tx_hash' => $txHash,
            'transaction_id' => $transaction->id,
            'gas_fee' => $gasFee,
        ];
    }

    /**
     * อัปเดตแถวธุรกรรมโดยไม่ให้ฐานข้อมูลที่ล้มเปลี่ยนผลการส่ง
     */
    protected function updateTransactionRecord(CryptoTransaction $transaction, array $values): void
    {
        try {
            $transaction->update($values);
        } catch (\Throwable $e) {
            Log::critical('Crypto transaction record not updated', [
                'transaction_id' => $transaction->id,
                'tx_hash' => $values['tx_hash'] ?? null,
                'error' => SafeLog::exceptionMessage($e),
            ]);
        }
    }

    /**
     * Execute actual blockchain transaction
     */
    protected function executeBlockchainTransaction(
        CryptoAddress $fromAddress,
        string $toAddress,
        float $amount,
        CryptoCurrency $currency,
        string $network
    ): string {
        // Get private key from encrypted storage
        $privateKey = $this->getPrivateKey($fromAddress);

        if ($currency->is_native) {
            // Send native currency (ETH, BNB, MATIC, etc.)
            return $this->sendNativeToken(
                $privateKey,
                $toAddress,
                $amount,
                $network
            );
        } else {
            // Send ERC-20/BEP-20 token
            return $this->sendERC20Token(
                $privateKey,
                $toAddress,
                $amount,
                $currency,
                $network
            );
        }
    }

    /**
     * Send native blockchain token (ETH, BNB, etc.)
     */
    protected function sendNativeToken(
        string $privateKey,
        string $toAddress,
        float $amount,
        string $network
    ): string {
        $web3 = $this->web3Service->getWeb3($network);

        // Convert amount to Wei
        $amountWei = bcmul($amount, '1000000000000000000', 0);

        // Get nonce
        $nonce = $this->web3Service->getNonce($network, $this->getAddressFromPrivateKey($privateKey));

        // Get gas price
        $gasPrice = $this->web3Service->getGasPrice($network);

        // Build transaction
        $transaction = [
            'from' => $this->getAddressFromPrivateKey($privateKey),
            'to' => $toAddress,
            'value' => '0x'.dechex($amountWei),
            'gas' => '0x5208', // 21000 gas for simple transfer
            'gasPrice' => '0x'.dechex($gasPrice),
            'nonce' => '0x'.dechex($nonce),
        ];

        // Sign transaction
        $signedTx = $this->signTransaction($transaction, $privateKey);

        // Send raw transaction
        return $this->broadcastRawTransaction($web3, '0x'.$signedTx);
    }

    /**
     * Send ERC-20/BEP-20 token
     */
    protected function sendERC20Token(
        string $privateKey,
        string $toAddress,
        float $amount,
        CryptoCurrency $currency,
        string $network
    ): string {
        $web3 = $this->web3Service->getWeb3($network);

        // Convert amount based on token decimals
        $decimals = $currency->decimals ?? 18;
        $amountInSmallestUnit = bcmul($amount, bcpow('10', $decimals, 0), 0);

        // ERC-20 transfer function signature
        $functionSignature = '0xa9059cbb'; // transfer(address,uint256)

        // Encode parameters
        $toAddressEncoded = str_pad(substr($toAddress, 2), 64, '0', STR_PAD_LEFT);
        $amountEncoded = str_pad(dechex($amountInSmallestUnit), 64, '0', STR_PAD_LEFT);

        $data = $functionSignature.$toAddressEncoded.$amountEncoded;

        // Get nonce
        $fromAddress = $this->getAddressFromPrivateKey($privateKey);
        $nonce = $this->web3Service->getNonce($network, $fromAddress);

        // Get gas price
        $gasPrice = $this->web3Service->getGasPrice($network);

        // Estimate gas
        $gasLimit = 100000; // Standard for ERC-20 transfer

        // Build transaction
        $transaction = [
            'from' => $fromAddress,
            'to' => $currency->contract_address,
            'value' => '0x0',
            'gas' => '0x'.dechex($gasLimit),
            'gasPrice' => '0x'.dechex($gasPrice),
            'nonce' => '0x'.dechex($nonce),
            'data' => $data,
        ];

        // Sign transaction
        $signedTx = $this->signTransaction($transaction, $privateKey);

        // Send raw transaction
        return $this->broadcastRawTransaction($web3, '0x'.$signedTx);
    }

    /**
     * ยิงธุรกรรมที่เซ็นแล้วออกไป แล้วแยกผลให้ชัด
     *
     * @return string tx_hash ที่ node ตอบกลับ
     *
     * @throws BroadcastUncertainException ยิงแล้วแต่ไม่รู้ผล
     * @throws \Exception node ปฏิเสธชัดเจน หรือข้อมูลไม่ผ่านก่อนยิง (เหรียญยังไม่ออก)
     */
    protected function broadcastRawTransaction(Web3 $web3, string $signedTx): string
    {
        $answered = false;
        $txHash = null;
        $error = null;

        try {
            // web3.php ส่งผลผ่าน callback เท่านั้น ค่าที่เมธอดคืนเป็น null เสมอ
            $web3->eth->sendRawTransaction($signedTx, function ($err, $hash) use (&$answered, &$txHash, &$error) {
                $answered = true;
                $error = $err;
                $txHash = $hash;
            });
        } catch (\Throwable $e) {
            // InvalidArgumentException ก่อนมีคำตอบ = พารามิเตอร์ไม่ผ่าน ยังไม่ได้ยิงออกไป
            if (! $answered && $e instanceof \InvalidArgumentException) {
                throw $e;
            }

            // ConnectException ของ Guzzle รวม timeout หลังส่งข้อมูลไปแล้วด้วย จึงนับว่าไม่แน่ใจ
            throw new BroadcastUncertainException('Broadcast result unknown: '.$e->getMessage(), 0, $e);
        }

        if ($error !== null) {
            $message = $error instanceof \Throwable ? $error->getMessage() : 'unexpected error format';

            if ($this->isDefiniteRejection($error)) {
                throw new \Exception('Node rejected transaction: '.$message);
            }

            throw new BroadcastUncertainException('Broadcast result unknown: '.$message);
        }

        if (! is_string($txHash) || $txHash === '') {
            throw new BroadcastUncertainException('Broadcast result unknown: node returned no transaction hash');
        }

        return $txHash;
    }

    /**
     * node ตอบปฏิเสธแบบที่ธุรกรรมไม่มีทางเข้าคิวแล้วใช่ไหม
     *
     * นับเฉพาะข้อความที่รู้จัก — "already known" / "nonce too low" แปลว่าอาจเคยส่งไปแล้ว ต้องให้คนตรวจ
     * web3.php ใช้ RuntimeException ตรงตัวกับ error ที่ node ตอบ ส่วนของ Guzzle เป็นคลาสลูก
     */
    protected function isDefiniteRejection(mixed $error): bool
    {
        return is_object($error)
            && $error::class === \RuntimeException::class
            && preg_match('/insufficient funds|intrinsic gas too low|invalid sender/i', $error->getMessage()) === 1;
    }

    /**
     * Get wallet balance
     */
    protected function getWalletBalance(CryptoWallet $wallet, CryptoCurrency $currency): float
    {
        $balance = $wallet->balances()
            ->where('crypto_currency_id', $currency->id)
            ->first();

        return $balance ? $balance->balance : 0;
    }

    /**
     * Estimate gas fee for transaction
     */
    protected function estimateGasFee(string $network, CryptoCurrency $currency): float
    {
        try {
            $gasPrice = $this->web3Service->getGasPrice($network);

            // Estimate gas limit based on transaction type
            $gasLimit = $currency->is_native ? 21000 : 100000;

            // Calculate fee in native token
            $feeWei = $gasPrice * $gasLimit;
            $fee = $feeWei / 1000000000000000000; // Convert to ETH/BNB/MATIC

            // Get native token price in THB
            $nativeToken = $this->getNativeTokenForNetwork($network);
            $rate = $this->priceService->getCurrentRate($nativeToken);

            return $fee * ($rate->rate_thb ?? 0);

        } catch (\Exception $e) {
            Log::warning('Failed to estimate gas fee', [
                'network' => $network,
                'error' => $e->getMessage(),
            ]);

            // Return default fee
            return 50; // 50 THB default
        }
    }

    /**
     * Create pending transaction record
     */
    protected function createPendingTransaction(
        CryptoWallet $wallet,
        CryptoCurrency $currency,
        string $fromAddress,
        string $toAddress,
        float $amount,
        float $fee,
        string $type
    ): CryptoTransaction {
        return CryptoTransaction::create([
            'user_id' => $wallet->user_id,
            'crypto_wallet_id' => $wallet->id,
            'crypto_currency_id' => $currency->id,
            'type' => $type,
            'from_address' => $fromAddress,
            'to_address' => $toAddress,
            'amount' => $amount,
            'fee' => $fee,
            'status' => 'processing',
            'tx_hash' => null,
            'confirmations' => 0,
            'required_confirmations' => $this->getRequiredConfirmations($currency),
        ]);
    }

    /**
     * Get required confirmations for currency
     */
    protected function getRequiredConfirmations(CryptoCurrency $currency): int
    {
        // Different networks require different confirmation counts
        return match ($currency->network) {
            'ethereum' => 12,
            'bsc' => 15,
            'polygon' => 128,
            'bitcoin' => 6,
            default => 12,
        };
    }

    /**
     * Get native token for network
     */
    protected function getNativeTokenForNetwork(string $network): ?CryptoCurrency
    {
        $codes = [
            'ethereum' => 'ETH',
            'bsc' => 'BNB',
            'polygon' => 'MATIC',
            'bitcoin' => 'BTC',
        ];

        if (! isset($codes[$network])) {
            return null;
        }

        return CryptoCurrency::where('code', $codes[$network])->first();
    }

    /**
     * Get private key from encrypted storage
     * NOTE: This is a simplified version. In production, use HSM or KMS
     */
    protected function getPrivateKey(CryptoAddress $address): string
    {
        // In production, retrieve from secure key management system
        // For now, this is a placeholder

        if (! $address->encrypted_private_key) {
            throw new \Exception('Private key not found for custodial wallet');
        }

        return decrypt($address->encrypted_private_key);
    }

    /**
     * Get address from private key
     */
    protected function getAddressFromPrivateKey(string $privateKey): string
    {
        // Use elliptic curve cryptography to derive address from private key
        // This is a simplified version
        return '0x'.substr(hash('sha256', $privateKey), 0, 40);
    }

    /**
     * Sign transaction with private key
     */
    protected function signTransaction(array $transaction, string $privateKey): string
    {
        // Sign transaction using Ethereum transaction signing
        // This is a simplified version - in production use proper libraries

        $rlpEncoded = $this->rlpEncode($transaction);
        $hash = hash('sha256', $rlpEncoded);

        // Sign with private key (simplified)
        $signature = hash_hmac('sha256', $hash, $privateKey);

        return $signature.$rlpEncoded;
    }

    /**
     * RLP encode transaction (simplified)
     */
    protected function rlpEncode(array $transaction): string
    {
        // Simplified RLP encoding
        // In production, use proper RLP library
        return json_encode($transaction);
    }

    /**
     * Check transaction status on blockchain
     */
    public function checkTransactionStatus(string $txHash, string $network): array
    {
        try {
            $receipt = $this->web3Service->getTransactionReceipt($network, $txHash);

            if (! $receipt) {
                return [
                    'status' => 'pending',
                    'confirmations' => 0,
                ];
            }

            $currentBlock = $this->web3Service->getCurrentBlockNumber($network);
            $confirmations = $currentBlock - $receipt->blockNumber;

            return [
                'status' => $receipt->status ? 'confirmed' : 'failed',
                'confirmations' => $confirmations,
                'block_number' => $receipt->blockNumber,
                'gas_used' => $receipt->gasUsed,
            ];

        } catch (\Exception $e) {
            Log::error('Failed to check transaction status', [
                'tx_hash' => $txHash,
                'network' => $network,
                'error' => $e->getMessage(),
            ]);

            return [
                'status' => 'unknown',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Update transaction confirmations
     */
    public function updateTransactionConfirmations(CryptoTransaction $transaction): bool
    {
        if (! $transaction->tx_hash) {
            return false;
        }

        $currency = $transaction->currency;
        $status = $this->checkTransactionStatus($transaction->tx_hash, $currency->network);

        $transaction->update([
            'confirmations' => $status['confirmations'] ?? 0,
            'status' => $status['status'] ?? $transaction->status,
        ]);

        // Mark as confirmed if reached required confirmations
        if (($status['confirmations'] ?? 0) >= $transaction->required_confirmations) {
            $transaction->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);

            return true;
        }

        return false;
    }
}
