<?php

namespace App\Models\Concerns;

use App\Models\ProductPhotoReview;

/**
 * สินค้าที่รูปหลักยังไม่ได้รับอนุมัติ เปิดขายไม่ได้ไม่ว่าจะแก้จากทางไหน (เว็บ แอป LINE แอดมิน)
 */
trait HeldByPhotoReview
{
    /** คอลัมน์ที่เปิดขายสินค้า */
    abstract public function sellingColumn(): string;

    public static function bootHeldByPhotoReview(): void
    {
        // updating/creating ยิงหลัง saving ทุกตัว → ชนะตัวจัดสถานะสต็อกที่เปิดขายให้อัตโนมัติ
        $hold = function (self $item) {
            if ($item->photoHeld()) {
                $item->setAttribute($item->sellingColumn(), false);
            }
        };
        static::creating($hold);
        static::updating($hold);
    }

    public function photoHeld(): bool
    {
        return in_array($this->photoReviewStatus(), [ProductPhotoReview::PENDING, ProductPhotoReview::REJECTED], true);
    }

    public function photoReviewStatus(): ?string
    {
        // บางหน้าโหลดสินค้าแบบเลือกคอลัมน์ → ไม่มีคอลัมน์นี้ = ไม่บังคับ
        return $this->getAttributes()['photo_review_status'] ?? null;
    }

    /** ข้อความบอกร้าน (null = ไม่ติดเรื่องรูป) */
    public function photoReviewMessage(): ?string
    {
        return match ($this->photoReviewStatus()) {
            ProductPhotoReview::PENDING => 'รอแอดมินอนุมัติรูปหลัก สินค้ายังไม่ขึ้นขาย เปลี่ยนรูปหลักให้ผ่านการตรวจแล้วขึ้นขายได้ทันที',
            ProductPhotoReview::REJECTED => 'แอดมินไม่อนุมัติรูปหลัก กรุณาเปลี่ยนรูปหลักก่อนเปิดขาย',
            default => null,
        };
    }
}
