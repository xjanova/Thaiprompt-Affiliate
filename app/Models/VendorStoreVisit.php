<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorStoreVisit extends Model
{
    protected $fillable = [
        'store_id',
        'visitor_id',
        'session_id',
        'ip_address',
        'user_agent',
        'page_url',
        'referrer',
        'visited_at',
    ];

    protected $casts = [
        'visited_at' => 'datetime',
    ];

    /**
     * Get the store
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(VendorStore::class, 'store_id');
    }

    /**
     * Generate a visitor ID from request
     */
    public static function generateVisitorId($request): string
    {
        // Use IP + User Agent to create a unique visitor ID
        $identifier = $request->ip().'|'.$request->userAgent();

        return hash('sha256', $identifier);
    }

    /**
     * Record a visit to a vendor store
     */
    public static function recordVisit(VendorStore $store, $request): ?self
    {
        // ทำตามที่ร้านเลือกในหน้าตั้งค่าการวิเคราะห์ (ยังไม่เคยตั้ง = นับ ซ่อน IP และเคารพคนที่ไม่อยากให้ติดตาม)
        $settings = VendorAnalyticsSetting::where('store_id', $store->id)->first();
        $asked = fn (string $key) => $settings === null || (bool) $settings->{$key};
        if (! $asked('track_visits') || ($asked('respect_dnt') && in_array('1', [$request->header('DNT'), $request->header('Sec-GPC')], true))) {
            return null;
        }

        $visitorId = self::generateVisitorId($request);
        $sessionId = $request->session()->getId();

        return self::create([
            'store_id' => $store->id,
            'visitor_id' => $visitorId,
            'session_id' => $sessionId,
            'ip_address' => $asked('anonymize_ip') ? substr(hash_hmac('sha256', (string) $request->ip(), (string) config('app.key')), 0, 40) : $request->ip(),
            'user_agent' => $request->userAgent(),
            'page_url' => $request->fullUrl(),
            'referrer' => $request->header('referer'),
            'visited_at' => now(),
        ]);
    }
}
