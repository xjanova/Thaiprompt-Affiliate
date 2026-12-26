<?php

namespace App\Models;

use App\Support\TransactionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * StoreRating Model
 *
 * ระบบดาวร้าน - ให้คะแนนร้านค้าโดยตรง (แยกจาก ProductReview และ Trophy)
 *
 * คะแนน 4 ด้าน:
 * - rating: คะแนนรวม 1-5 ดาว
 * - service_rating: คะแนนบริการ
 * - shipping_rating: คะแนนจัดส่ง
 * - communication_rating: คะแนนการสื่อสาร
 *
 * @property int $id
 * @property int $store_id
 * @property int $user_id
 * @property int|null $order_id
 * @property int $rating
 * @property int|null $service_rating
 * @property int|null $shipping_rating
 * @property int|null $communication_rating
 * @property string|null $comment
 * @property array|null $images
 * @property bool $is_anonymous
 * @property bool $is_verified_purchase
 * @property bool $is_approved
 * @property int $helpful_count
 * @property string|null $seller_response
 * @property \Carbon\Carbon|null $seller_responded_at
 */
class StoreRating extends Model
{
    use SoftDeletes;

    /**
     * ตารางที่ใช้
     *
     * @var string
     */
    protected $table = 'store_ratings';

    /**
     * ฟิลด์ที่สามารถกำหนดค่าได้
     *
     * @var array<string>
     */
    protected $fillable = [
        'store_id',
        'user_id',
        'order_id',
        'rating',
        'service_rating',
        'shipping_rating',
        'communication_rating',
        'comment',
        'images',
        'is_anonymous',
        'is_verified_purchase',
        'is_approved',
        'helpful_count',
        'seller_response',
        'seller_responded_at',
    ];

    /**
     * การ cast ประเภทข้อมูล
     *
     * @var array<string, string>
     */
    protected $casts = [
        'rating' => 'integer',
        'service_rating' => 'integer',
        'shipping_rating' => 'integer',
        'communication_rating' => 'integer',
        'images' => 'array',
        'is_anonymous' => 'boolean',
        'is_verified_purchase' => 'boolean',
        'is_approved' => 'boolean',
        'helpful_count' => 'integer',
        'seller_responded_at' => 'datetime',
    ];

    // ===== Relationships =====

    /**
     * ร้านค้า
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * ผู้ให้คะแนน
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * คำสั่งซื้อ
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    // ===== Scopes =====

    /**
     * เฉพาะที่อนุมัติแล้ว
     */
    public function scopeApproved($query)
    {
        return $query->where('is_approved', true);
    }

    /**
     * เฉพาะซื้อจริง
     */
    public function scopeVerifiedPurchase($query)
    {
        return $query->where('is_verified_purchase', true);
    }

    /**
     * เฉพาะที่มี comment
     */
    public function scopeWithComment($query)
    {
        return $query->whereNotNull('comment')->where('comment', '!=', '');
    }

    /**
     * เรียงตาม helpful
     */
    public function scopeOrderByHelpful($query)
    {
        return $query->orderByDesc('helpful_count');
    }

    // ===== Static Methods =====

    /**
     * ให้คะแนนร้านค้า
     */
    public static function rateStore(VendorStore $store, User $user, array $data): static
    {
        return DB::transaction(function () use ($store, $user, $data) {
            // ล็อกแถวร้านเป็นคำสั่งแรก: บันทึกรีวิวก่อนแล้วค่อยขอล็อก = ลูกค้าสองคนให้ดาวพร้อมกันจะชนล็อก
            // (รีวิวหนึ่งหาย) และค่าเฉลี่ยคิดจากภาพข้อมูลเก่าที่ยังไม่เห็นรีวิวของอีกคน
            VendorStore::withTrashed()->whereKey($store->id)->lockForUpdate()->first(['id']);

            // ตรวจสอบว่าเคยให้คะแนนแล้วหรือยัง (ถ้าไม่มี order_id)
            $orderId = $data['order_id'] ?? null;

            $existing = static::where('user_id', $user->id)
                ->where('store_id', $store->id)
                ->where('order_id', $orderId)
                ->first();

            if ($existing) {
                // อัพเดทคะแนนเดิม
                $oldImages = (array) $existing->images;
                $existing->update([
                    'rating' => $data['rating'],
                    'service_rating' => $data['service_rating'] ?? null,
                    'shipping_rating' => $data['shipping_rating'] ?? null,
                    'communication_rating' => $data['communication_rating'] ?? null,
                    'comment' => $data['comment'] ?? null,
                    'images' => $data['images'] ?? null,
                ]);
                $rating = $existing;

                // รูปรีวิวที่ถูกแทน → ลบไฟล์หลังบันทึกสำเร็จ (เฉพาะไฟล์ในโฟลเดอร์ของรีวิวร้าน)
                $unused = array_filter(
                    array_diff($oldImages, (array) $existing->images),
                    fn ($path): bool => is_string($path) && str_starts_with($path, 'store-ratings/') && ! str_contains($path, '..')
                );
                if ($unused !== []) {
                    DB::afterCommit(fn () => \Illuminate\Support\Facades\Storage::disk('public')->delete(array_values($unused)));
                }
            } else {
                // สร้างคะแนนใหม่
                $rating = static::create([
                    'store_id' => $store->id,
                    'user_id' => $user->id,
                    'order_id' => $orderId,
                    'rating' => $data['rating'],
                    'service_rating' => $data['service_rating'] ?? null,
                    'shipping_rating' => $data['shipping_rating'] ?? null,
                    'communication_rating' => $data['communication_rating'] ?? null,
                    'comment' => $data['comment'] ?? null,
                    'images' => $data['images'] ?? null,
                    'is_anonymous' => $data['is_anonymous'] ?? false,
                    'is_verified_purchase' => $orderId !== null,
                    'is_approved' => true,
                ]);

                // 🔔 ดาวร้านครั้งแรก → แจ้งเจ้าของร้าน (ส่งหลัง commit · แก้คะแนนเดิมไม่แจ้งซ้ำ)
                app(\App\Services\SellerReviewNotifier::class)->storeRating($rating);
            }

            // อัพเดทคะแนนเฉลี่ยของร้าน
            static::updateStoreAverages($store);

            return $rating;
        }, TransactionGuard::ATTEMPTS);
    }

    /**
     * อัพเดทคะแนนเฉลี่ยของร้าน
     * รวมดาวที่แอดมินลดเพราะปฏิเสธออเดอร์โดยไม่สมควร (ShopOrderCase — เรื่องละ 1 รายการ)
     */
    public static function updateStoreAverages(VendorStore $store): void
    {
        // ล็อกแถวร้านก่อนนับ: รีวิวใหม่กับแอดมินลดดาวพร้อมกัน ต้องคำนวณทีละฝั่ง ไม่เขียนทับกัน
        // (ต้องอยู่ใน transaction — ไม่งั้นล็อกหลุดทันทีที่ query จบ)
        DB::transaction(function () use ($store) {
            $locked = VendorStore::withTrashed()->whereKey($store->id)->lockForUpdate()->first();

            $stats = static::where('store_id', $store->id)
                ->approved()
                ->selectRaw('
                    AVG(service_rating) as avg_service,
                    AVG(shipping_rating) as avg_shipping,
                    AVG(communication_rating) as avg_communication
                ')
                ->toBase()
                ->first();
            $totals = static::storeTotals((int) $store->id, true);

            // rating_count (หน้าร้าน/แอปอ่าน) กับ store_rating_count ต้องเท่ากันเสมอ
            $rating = [
                'rating_average' => ShopOrderCase::averageOf($totals['sum'], $totals['count']),
                'service_rating_average' => round((float) ($stats->avg_service ?? 0), 2),
                'shipping_rating_average' => round((float) ($stats->avg_shipping ?? 0), 2),
                'communication_rating_average' => round((float) ($stats->avg_communication ?? 0), 2),
                'rating_count' => $totals['count'],
                'store_rating_count' => $totals['count'],
            ];

            // forceFill: คอลัมน์คะแนนแยกด้านกับ store_rating_count ไม่อยู่ใน $fillable — update() ทิ้งเงียบๆ
            // บันทึกผ่านแถวที่เพิ่งล็อก — $store ที่ส่งมาอาจถือค่าเก่า แล้ว Eloquent คิดว่าไม่มีอะไรเปลี่ยน
            $locked?->forceFill($rating)->save();
            $store->forceFill($rating)->syncOriginalAttributes(array_keys($rating));
        });
    }

    /**
     * ผลรวมดาว + จำนวนที่ใช้คิดคะแนนร้าน (รีวิวที่อนุมัติแล้ว + ดาวที่แอดมินลด)
     *
     * @return array{sum: float, count: int}
     */
    public static function storeTotals(int $storeId, bool $lock = false): array
    {
        $stats = static::where('store_id', $storeId)
            ->approved()
            ->selectRaw('SUM(rating) as total_stars, COUNT(*) as total')
            ->toBase()
            ->first();

        $penalties = ShopOrderCase::penaltyStars('vendor_store_id', $storeId, $lock);
        $penaltySum = array_sum(array_map(fn ($stars, $count) => $stars * $count, array_keys($penalties), $penalties));

        return [
            'sum' => (float) ($stats->total_stars ?? 0) + $penaltySum,
            'count' => (int) ($stats->total ?? 0) + array_sum($penalties),
        ];
    }

    /**
     * ตรวจสอบว่าผู้ใช้ให้คะแนนแล้วหรือยัง
     */
    public static function hasRated(int $userId, int $storeId, ?int $orderId = null): bool
    {
        $query = static::where('user_id', $userId)
            ->where('store_id', $storeId);

        if ($orderId) {
            $query->where('order_id', $orderId);
        }

        return $query->exists();
    }

    /**
     * ดึงสถิติคะแนนของร้าน
     */
    public static function getStoreStats(int $storeId): array
    {
        $ratings = static::where('store_id', $storeId)
            ->approved()
            ->get();

        $distribution = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0];
        foreach ($ratings as $rating) {
            $distribution[$rating->rating]++;
        }

        // ดาวที่แอดมินลดนับเหมือนรีวิว 1 รายการ — ตัวเลขชุดนี้ต้องตรงกับ vendor_stores.rating_average/rating_count
        $starSum = (float) $ratings->sum('rating');
        foreach (ShopOrderCase::penaltyStars('vendor_store_id', $storeId) as $stars => $count) {
            $distribution[$stars] = ($distribution[$stars] ?? 0) + $count;
            $starSum += $stars * $count;
        }

        $total = array_sum($distribution);

        return [
            'average' => $total > 0 ? round($starSum / $total, 1) : 0,
            'total' => $total,
            'distribution' => $distribution,
            'distribution_percent' => array_map(
                fn ($count) => $total > 0 ? round(($count / $total) * 100, 1) : 0,
                $distribution
            ),
            'service_average' => round($ratings->avg('service_rating') ?? 0, 1),
            'shipping_average' => round($ratings->avg('shipping_rating') ?? 0, 1),
            'communication_average' => round($ratings->avg('communication_rating') ?? 0, 1),
        ];
    }

    // ===== Instance Methods =====

    /**
     * ตอบกลับรีวิว
     */
    public function addSellerResponse(string $response): void
    {
        $this->seller_response = $response;
        $this->seller_responded_at = now();
        $this->save();
    }

    /**
     * เพิ่ม helpful count
     */
    public function incrementHelpful(): void
    {
        $this->increment('helpful_count');
    }

    // ===== Accessors =====

    /**
     * ดาวแสดงผล
     */
    public function getRatingStarsAttribute(): string
    {
        return str_repeat('⭐', $this->rating);
    }

    /**
     * คะแนนเฉลี่ยทุกด้าน
     */
    public function getOverallRatingAttribute(): float
    {
        $ratings = array_filter([
            $this->rating,
            $this->service_rating,
            $this->shipping_rating,
            $this->communication_rating,
        ]);

        return count($ratings) > 0 ? round(array_sum($ratings) / count($ratings), 1) : 0;
    }

    /**
     * ชื่อผู้รีวิว (ซ่อนถ้า anonymous)
     */
    public function getReviewerNameAttribute(): string
    {
        if ($this->is_anonymous) {
            return 'ผู้ใช้ไม่ระบุชื่อ';
        }

        return $this->user->name ?? 'ผู้ใช้งาน';
    }

    /**
     * ตรวจสอบว่าตอบกลับแล้วหรือยัง
     */
    public function hasSellerResponse(): bool
    {
        return ! empty($this->seller_response);
    }
}
