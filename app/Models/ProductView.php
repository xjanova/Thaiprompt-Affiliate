<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ProductView Model
 *
 * บันทึกประวัติการดูสินค้าของผู้ใช้
 *
 * @property int $id
 * @property int|null $user_id
 * @property int $product_id
 * @property string|null $session_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $referrer
 * @property int $view_duration
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 * @property-read User|null $user
 * @property-read Product $product
 */
class ProductView extends Model
{
    use HasFactory;
    use MassPrunable;

    /**
     * ชื่อตารางในฐานข้อมูล
     *
     * @var string
     */
    protected $table = 'product_views';

    /**
     * คอลัมน์ที่สามารถกำหนดค่าได้
     *
     * @var array<string>
     */
    protected $fillable = [
        'user_id',
        'product_id',
        'session_id',
        'ip_address',
        'user_agent',
        'referrer',
        'view_duration',
    ];

    /**
     * ความสัมพันธ์กับ User
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * ความสัมพันธ์กับ Product
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * บันทึกการดูสินค้า
     *
     * @param  array  $data  ข้อมูลเพิ่มเติม
     */
    public static function recordView(int $productId, ?int $userId = null, array $data = []): static
    {
        $view = static::create(array_merge([
            'product_id' => $productId,
            'user_id' => $userId,
            'session_id' => session()->getId(),
            'ip_address' => request()->ip(),
            'user_agent' => substr(request()->userAgent() ?? '', 0, 500),
            'referrer' => substr(request()->header('referer') ?? '', 0, 500),
        ], $data));

        // อัพเดท view_count ใน products
        Product::where('id', $productId)->increment('view_count');

        return $view;
    }

    /**
     * จดว่ามีคนเปิดดูสินค้า — ใช้จัดสินค้าแนะนำหน้าแรก (HomeProductRanker) เก็บ 90 วัน
     *
     * ไม่นับบอท เจ้าของสินค้า และการเปิดซ้ำภายใน 30 นาที · ไม่เก็บ IP และข้อมูลเครื่อง
     * ไม่เพิ่ม view_count เพราะหน้าสินค้านับเองอยู่แล้ว · จดไม่สำเร็จต้องไม่ทำให้หน้าสินค้าเปิดไม่ได้
     */
    public static function note(Product $product): void
    {
        $request = request();
        $user = $request->user();
        if (! $request->isMethod('GET') || ! $request->hasSession()
            || ($user && (int) $user->id === (int) $product->seller_id)
            || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless/i', $request->userAgent() ?: 'bot')) {
            return;
        }

        rescue(function () use ($product, $user, $request) {
            $who = $user ? ['user_id' => $user->id, 'session_id' => null] : ['user_id' => null, 'session_id' => $request->session()->getId()];
            $again = static::where($who)->where('product_id', $product->id)->where('created_at', '>=', now()->subMinutes(30))->exists();
            if (! $again) {
                static::create($who + ['product_id' => $product->id]);
            }
        });
    }

    /**
     * ลบประวัติที่เก่ากว่า 90 วัน (ตรงกับนโยบายความเป็นส่วนตัวข้อ 7)
     */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(90));
    }

    /**
     * ดึงสินค้าที่ดูล่าสุดของผู้ใช้
     */
    public static function getRecentlyViewed(int $userId, int $limit = 20): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('user_id', $userId)
            ->with('product')
            ->orderByDesc('created_at')
            ->take($limit)
            ->get()
            ->unique('product_id')
            ->pluck('product')
            ->filter();
    }

    /**
     * ดึงสินค้าที่ดูล่าสุดจาก session
     */
    public static function getRecentlyViewedBySession(string $sessionId, int $limit = 20): \Illuminate\Database\Eloquent\Collection
    {
        return static::where('session_id', $sessionId)
            ->with('product')
            ->orderByDesc('created_at')
            ->take($limit)
            ->get()
            ->unique('product_id')
            ->pluck('product')
            ->filter();
    }
}
