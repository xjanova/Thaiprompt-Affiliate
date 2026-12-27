<?php

namespace App\Services\ProductSafety;

use App\Models\FreshMarketListing;
use App\Models\Product;
use App\Models\ProductPhotoReview;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\RiderNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 📷 รูปหลักไม่ผ่าน AI แต่ร้านยืนยันใช้ → พักขายไว้จนกว่าแอดมินอนุมัติ (เจ้าของสั่ง 2026-12-27)
 */
class ProductPhotoReviewService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly RiderNotificationService $admins,
    ) {}

    /**
     * เรียกหลังบันทึกสินค้า (ใน transaction เดียวกัน) พร้อมผลจากด่าน AI
     *
     * @param  array<string, mixed>|null  $flag  ปัญหาของรูปที่ร้านยืนยันแล้ว (null = ผ่าน หรือไม่ต้องตรวจ)
     * @return bool true = สินค้านี้ยังขึ้นขายไม่ได้
     */
    public function settle(Product|FreshMarketListing $item, ?array $flag, ?int $userId): bool
    {
        if ($flag === null && ! $item->photoHeld()) {
            return false;
        }

        DB::transaction(function () use ($item, $flag, $userId) {
            $locked = $item->newQuery()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $last = $this->reviews($locked)->latest('id')->lockForUpdate()->first();

            if ($flag !== null) {
                $this->hold($locked, $last, (string) ($flag['photo_issue'] ?? $flag['message']), $userId);

                return;
            }

            // ผ่าน AI แล้วและรูปหรือชื่อไม่ใช่ชุดที่รอตัดสินอยู่ → กลับมาขายได้เลย (แก้แค่ราคา = ยังรอเหมือนเดิม)
            if ($last === null || ! $this->sameContent($locked, $last->image_path, $last->product_name)) {
                if ($last?->status === ProductPhotoReview::PENDING) {
                    $last->update(['status' => ProductPhotoReview::REPLACED]);
                }
                $this->release($locked, $last?->was_selling ?? true);
            }
        });

        $item->refresh();

        return $item->photoHeld();
    }

    /** แอดมินเคยอนุมัติรูปนี้กับชื่อนี้แล้ว → ไม่ต้องยืนยันซ้ำเวลาแก้ช่องอื่น */
    public function isApproved(Product|FreshMarketListing $item, ?string $imagePath, string $name): bool
    {
        return $this->reviews($item)
            ->where('status', ProductPhotoReview::APPROVED)
            ->get()
            ->contains(fn (ProductPhotoReview $r) => self::path($r->image_path) === self::path($imagePath)
                && self::text($r->product_name) === self::text($name));
    }

    /** @return bool false = ตัดสินไปแล้ว หรือร้านเปลี่ยนรูประหว่างที่แอดมินดูอยู่ */
    public function approve(ProductPhotoReview $review, User $admin, ?string $seenKey = null): bool
    {
        return $this->decide($review, $admin, ProductPhotoReview::APPROVED, null, $seenKey);
    }

    public function reject(ProductPhotoReview $review, User $admin, string $note, ?string $seenKey = null): bool
    {
        return $this->decide($review, $admin, ProductPhotoReview::REJECTED, $note, $seenKey);
    }

    public function pendingFor(Product|FreshMarketListing $item): ?ProductPhotoReview
    {
        return $this->reviews($item)->where('status', ProductPhotoReview::PENDING)->latest('id')->first();
    }

    private function decide(ProductPhotoReview $review, User $admin, string $status, ?string $note, ?string $seenKey): bool
    {
        return DB::transaction(function () use ($review, $admin, $status, $note, $seenKey) {
            // ลำดับล็อกเดียวกับ settle(): สินค้าก่อน แล้วค่อยแถวตรวจ
            $item = $review->reviewable()->lockForUpdate()->first();
            $locked = ProductPhotoReview::whereKey($review->id)->lockForUpdate()->first();
            if ($item === null || $locked?->status !== ProductPhotoReview::PENDING
                || ($seenKey !== null && ! hash_equals($locked->seenKey(), $seenKey))) {
                return false;
            }

            $locked->update(['status' => $status, 'note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

            if ($status === ProductPhotoReview::APPROVED) {
                $this->release($item, $locked->was_selling);
            } else {
                $item->forceFill(['photo_review_status' => ProductPhotoReview::REJECTED])->save();
            }

            activity()->performedOn($item)->causedBy($admin)->withProperties(['note' => $note])->log('product_photo_'.$status);
            $this->notifySeller($locked, $item);

            return true;
        });
    }

    private function hold(Product|FreshMarketListing $item, ?ProductPhotoReview $last, string $issue, ?int $userId): void
    {
        $values = [
            'user_id' => $userId,
            'product_name' => mb_substr($this->name($item), 0, 255),
            'image_path' => (string) $item->getRawOriginal('main_image_url'),
            'issue' => mb_substr($issue, 0, 500),
        ];

        if ($last?->status === ProductPhotoReview::PENDING) {
            $last->update($values);
        } else {
            $review = ProductPhotoReview::create($values + [
                'reviewable_type' => $item->getMorphClass(),
                'reviewable_id' => $item->getKey(),
                'status' => ProductPhotoReview::PENDING,
                'was_selling' => $item->photoHeld()
                    ? ($last?->was_selling ?? true)
                    : ((bool) $item->getAttribute($item->sellingColumn()) || ($item instanceof FreshMarketListing && $item->status === 'sold_out')),
            ]);
            NotificationService::sendAfterCommit(fn () => $this->admins->notifyAdmins(
                'รูปสินค้ารออนุมัติ',
                "{$review->product_name}: {$review->issue}",
                ['review_id' => (int) $review->id],
                route('admin.ecommerce.photo-reviews.index'),
                'product_photo_review',
            ));
        }

        $item->forceFill(['photo_review_status' => ProductPhotoReview::PENDING, $item->sellingColumn() => false])->save();
    }

    private function release(Product|FreshMarketListing $item, bool $sell): void
    {
        $item->forceFill(['photo_review_status' => null]);

        if ($item instanceof Product) {
            $item->forceFill(['is_active' => $sell && ! $item->is_blocked]);
        } elseif (in_array($item->status, ['active', 'sold_out'], true)) {
            $hasStock = ! $item->tracksStock() || (int) $item->quantity_available > 0;
            $item->forceFill(['status' => $hasStock ? 'active' : 'sold_out', 'is_available' => $sell && $hasStock]);
        }

        $item->save();
    }

    private function notifySeller(ProductPhotoReview $review, Product|FreshMarketListing $item): void
    {
        $seller = $item instanceof Product ? $item->seller : $item->seller?->user;
        if (! $seller instanceof User) {
            return;
        }

        $approved = $review->status === ProductPhotoReview::APPROVED;
        $url = $item instanceof Product ? route('seller.products.edit', $item->id) : route('taladsod.listing.edit', $item->id);

        NotificationService::sendAfterCommit(function () use ($seller, $review, $approved, $url) {
            try {
                $this->notifications->create(
                    $seller,
                    'product_photo_review',
                    $approved ? 'แอดมินอนุมัติรูปสินค้าแล้ว' : 'แอดมินไม่อนุมัติรูปสินค้า',
                    $approved
                        ? "{$review->product_name} ใช้รูปนี้ขายได้แล้ว"
                        : "{$review->product_name}: {$review->note} กรุณาเปลี่ยนรูปหลัก สินค้าจะขึ้นขายเมื่อรูปผ่าน",
                    ['review_id' => (int) $review->id],
                    $url,
                    'ดูสินค้า',
                );
            } catch (\Throwable $e) {
                Log::warning('Product photo review: seller notification failed', ['review_id' => $review->id, 'error' => $e->getMessage()]);
            }
        });
    }

    private function reviews(Product|FreshMarketListing $item)
    {
        return ProductPhotoReview::query()
            ->where('reviewable_type', $item->getMorphClass())
            ->where('reviewable_id', $item->getKey());
    }

    private function sameContent(Product|FreshMarketListing $item, string $imagePath, string $name): bool
    {
        return self::path((string) $item->getRawOriginal('main_image_url')) === self::path($imagePath)
            && self::text($this->name($item)) === self::text($name);
    }

    private function name(Product|FreshMarketListing $item): string
    {
        return (string) ($item instanceof Product ? $item->name : $item->title);
    }

    private static function text(string $value): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 255);
    }

    private static function path(?string $url): string
    {
        return (string) preg_replace('#^/?(storage/)?#', '', (string) parse_url((string) $url, PHP_URL_PATH));
    }
}
