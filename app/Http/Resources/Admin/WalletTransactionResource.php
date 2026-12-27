<?php

namespace App\Http\Resources\Admin;

use App\Support\Wallet\TransactionLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource สำหรับ WalletTransaction (Admin Mobile API)
 */
class WalletTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'transaction_id' => $this->transaction_id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            // ทิศทางเงินตามกติกากลาง (ห้ามดูจากเครื่องหมายของ amount)
            'is_incoming' => $this->isIncoming(),
            'status' => $this->status,
            'status_label' => $this->status_label,
            'currency' => $this->currency,

            // Amounts
            'amount' => (float) $this->amount,
            'balance_before' => (float) $this->balance_before,
            'balance_after' => (float) $this->balance_after,

            // Description
            'description' => $this->description,

            // Reference (related model — order, commission, withdrawal etc.)
            'reference' => $this->when($this->reference_type, fn () => [
                'type' => $this->reference_type,
                'id' => $this->reference_id,
            ]),

            // Related wallet (สำหรับ transfer)
            'related_wallet_id' => $this->related_wallet_id,
            // เรื่องที่ทำให้เกิดรายการนี้ เช่น "จาก สมชาย" "คำขอถอน" (ป้ายเดียวกับหน้าเว็บ) · คู่โอนเปิดต่อได้ด้วย related_user_id
            // (ใช้ when ไม่ใช่ whenLoaded — whenLoaded คืน null ทันทีเมื่อรายการไม่มีคู่โอน ป้าย "คำขอถอน" จะหาย)
            'link_label' => $this->when($this->resource->relationLoaded('relatedWallet'), fn () => TransactionLink::for($this->resource)['label'] ?? null),
            'related_user_id' => $this->whenLoaded('relatedWallet', fn () => $this->relatedWallet->user_id),

            // Owner
            'user_id' => $this->user_id,
            'user_name' => $this->whenLoaded('wallet', fn () => $this->wallet->relationLoaded('user') ? $this->wallet->user?->name : null),
            'wallet_id' => $this->wallet_id,
            'wallet_type' => $this->whenLoaded('wallet', fn () => $this->wallet->type),
            'wallet_label' => $this->whenLoaded('wallet', fn () => $this->wallet->type_label),

            // Metadata + IP
            'metadata' => $this->metadata,

            // Timestamps
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
