<?php

namespace App\Services\Sourcing;

use App\Models\Product;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Support\SourcingSettings;
use Illuminate\Support\Facades\RateLimiter;

/**
 * น้อง Eve หาต่อที่ Lazada เมื่อในร้านไม่มี — ของที่เจอลงขายในร้านทางการแล้วส่งการ์ดให้ลูกค้าในแชทเดิม
 */
class EveSourcing
{
    /** ลูกค้ารอได้นานสุด (วินาที) */
    public const WAIT_SECONDS = 90;

    public function __construct(private readonly SourcingQueue $queue) {}

    /**
     * เริ่มค้น · null = ค้นไม่ได้ตอนนี้ (ปิดไว้ / เครื่องไม่ออนไลน์ / ขอถี่เกิน / คำต้องห้าม)
     *
     * @param  string  $who  ผู้ขอ (id สมาชิกหรือ IP) ใช้จำกัดความถี่
     */
    public function start(string $query, ?float $budget, string $who): ?string
    {
        $query = trim(mb_substr($query, 0, 80));
        if (mb_strlen($query) < 2 || ! SourcingSettings::get('eve_search') || ! SourcingWorker::anyReady()
            || SourcingSelector::blockedWord($query, SourcingSettings::blockedWords()) !== null) {
            return null;
        }

        $key = 'eve:'.sha1(mb_strtolower($query).'|'.($budget ?? ''));
        $recent = SourcingJob::where('query_key', $key)->where('type', SourcingJob::SEARCH)->where('created_at', '>', now()->subHours(6))
            ->where('status', '!=', 'failed')->latest('id')->first();
        if ($recent) {
            return $recent->public_id;
        }

        $mine = 'eve-sourcing:'.sha1($who);
        if (RateLimiter::tooManyAttempts($mine, 6) || RateLimiter::tooManyAttempts('eve-sourcing:all', 60)) {
            return null;
        }
        RateLimiter::hit($mine, 3600);
        RateLimiter::hit('eve-sourcing:all', 3600);

        return $this->queue->push('lazada', SourcingJob::SEARCH, SourcingJob::ORIGIN_EVE,
            ['keyword' => $query, 'page' => 1, 'budget' => $budget], SourcingJob::PRIORITY_CUSTOMER, ['query_key' => $key])->public_id;
    }

    /**
     * @return array{state: 'searching'|'found'|'none', products: \Illuminate\Support\Collection<int, Product>}
     */
    public function status(string $publicId): array
    {
        $none = ['state' => 'none', 'products' => collect()];
        $job = SourcingJob::where('public_id', $publicId)->where('origin', SourcingJob::ORIGIN_EVE)->where('type', SourcingJob::SEARCH)->first();
        if (! $job) {
            return $none;
        }
        $children = $job->children()->get();
        $ids = $children->pluck('result.product_id')->merge($job->result['have'] ?? [])->filter()->unique();
        $products = Product::whereIn('id', $ids)->publicVisible()->inStock()
            ->when($job->payload['budget'] ?? null, fn ($q, $budget) => $q->where('price', '<=', $budget))
            ->orderBy('price')->limit(SourcingResults::EVE_PICKS)->get();

        $busy = $job->isOpen() || $children->contains(fn (SourcingJob $c) => $c->isOpen());
        if ($busy && $job->created_at->gt(now()->subSeconds(self::WAIT_SECONDS))) {
            return ['state' => 'searching', 'products' => $products];
        }

        return $products->isEmpty() ? $none : ['state' => 'found', 'products' => $products];
    }
}
