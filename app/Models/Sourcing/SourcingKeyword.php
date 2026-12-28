<?php

namespace App\Models\Sourcing;

use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * คำค้นที่ใช้หาสินค้าเข้าร้าน — คำประจำหมวด หรือแคมเปญ (is_campaign) ที่มีช่วงวัน/จำนวน/กำไรของตัวเอง
 */
class SourcingKeyword extends Model
{
    protected $fillable = [
        'platform', 'category_id', 'keyword', 'is_campaign', 'campaign_name', 'daily_quota', 'markup_percent',
        'starts_on', 'ends_on', 'is_active', 'next_page', 'last_run_at',
    ];

    protected $casts = [
        'is_campaign' => 'boolean',
        'is_active' => 'boolean',
        'markup_percent' => 'float',
        'daily_quota' => 'integer',
        'next_page' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'last_run_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** ใช้งานได้วันนี้ (เปิดอยู่ + อยู่ในช่วงวันของแคมเปญ) */
    public function scopeRunnable(Builder $query): Builder
    {
        $today = now('Asia/Bangkok')->toDateString();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }
}
