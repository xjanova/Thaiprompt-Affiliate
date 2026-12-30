<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

/**
 * ที่อยู่หน้าร้านเดิมของร้าน e-commerce — QR และลิงก์ที่แจกก่อนร้านแก้ชื่อยังเปิดเข้าร้านได้
 *
 * @property int $vendor_store_id
 * @property string $slug
 */
class VendorStoreOldSlug extends Model
{
    protected $fillable = ['vendor_store_id', 'slug'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'vendor_store_id');
    }

    /**
     * จดชื่อเดิมตอนร้านเปลี่ยน slug — จดพลาดต้องไม่ทำให้การบันทึกร้านล้ม
     */
    public static function rememberRename(int $storeId, string $old, string $new): void
    {
        try {
            // ชื่อที่กลับมาใช้อยู่แล้วไม่ใช่ชื่อเดิมอีกต่อไป
            static::where('slug', $new)->delete();

            if ($old !== '') {
                static::updateOrCreate(['slug' => $old], ['vendor_store_id' => $storeId]);
            }
        } catch (\Throwable $e) {
            Log::warning('VendorStoreOldSlug::rememberRename failed', ['store' => $storeId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * slug ปัจจุบันของร้านที่เคยใช้ชื่อนี้ (null = ไม่มีร้านไหนเคยใช้ หรือร้านถูกลบแล้ว)
     */
    public static function currentSlugFor(string $old): ?string
    {
        $now = static::where('slug', $old)->first()?->store?->store_slug;

        return $now && $now !== $old ? $now : null;
    }

    /**
     * ชื่อนี้เป็นชื่อเดิมของร้านอื่นหรือไม่ — ให้ร้านอื่นใช้ซ้ำแล้ว QR เก่าจะพาลูกค้าไปผิดร้าน
     */
    public static function belongsToAnother(string $slug, ?int $storeId): bool
    {
        try {
            return static::where('slug', $slug)
                ->when($storeId, fn ($q) => $q->where('vendor_store_id', '!=', $storeId))
                ->exists();
        } catch (QueryException) {
            return false; // ยังไม่ได้ migrate (ร้านถูกสร้างระหว่าง migration/seed)
        }
    }
}
