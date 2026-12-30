<?php

namespace App\Services;

use App\Http\Controllers\Api\V1\FreshMarketApiController;
use App\Http\Controllers\Api\V1\MobileShopController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FreshMarket\CartController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckoutAnalytics
{
    private static function channel(Request $request): ?string
    {
        return match ($request->route()?->getActionName()) {
            MobileShopController::class.'@checkout', FreshMarketApiController::class.'@storeOrder' => 'app',
            CheckoutController::class.'@process', CartController::class.'@placeOrder' => 'web',
            default => null,
        };
    }

    public static function created(Model $order): void
    {
        if (! app()->bound('request') || ! self::channel($request = request())) {
            return;
        }

        // A checkout can split across stores. Replays and rolled-back inserts count zero.
        $order->getConnection()->afterCommit(static function () use ($request) {
            $attributes = $request->attributes;
            $attributes->set('checkout_created', $attributes->get('checkout_created', 0) + 1);
        });
    }

    public static function handled(RequestHandled $event): void
    {
        $request = $event->request;
        $channel = self::channel($request);
        if (! $channel) {
            return;
        }

        $started = $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $request->attributes->set('checkout_sample', [
            'minute' => intdiv(now()->timestamp, 60),
            'channel' => $channel,
            'orders' => $request->attributes->get('checkout_created', 0),
            'status' => $event->response->getStatusCode(),
            'duration_ms' => max(0, round((microtime(true) - $started) * 1000)),
        ]);
    }

    public static function flush(): void
    {
        $sample = request()->attributes->get('checkout_sample');
        if ($sample) {
            // Best effort after response delivery, including during rolling deployments.
            rescue(fn () => DB::table('checkout_samples')->insert($sample));
        }
    }

    public static function report(): ?array
    {
        if (! Schema::hasTable('checkout_samples')) {
            return null;
        }

        $end = intdiv(now()->timestamp, 60);
        $peak = DB::table('checkout_samples')
            ->whereBetween('minute', [$end - 1440, $end - 1])
            ->selectRaw('minute, SUM(orders) AS volume')
            ->groupBy('minute')->orderByDesc('volume')->orderByDesc('minute')->first();

        $rows = DB::table('checkout_samples')->where('minute', $end - 1)
            ->orderBy('duration_ms')->get(['channel', 'orders', 'status', 'duration_ms']);
        $report = [
            'minute' => now()->setTimestamp(($end - 1) * 60)->toIso8601String(),
            'peak_24h' => $peak ? (int) $peak->volume : null,
            'peak_at' => $peak && $peak->volume ? now()->setTimestamp($peak->minute * 60)->toIso8601String() : null,
        ];
        foreach (['app', 'web', 'total'] as $channel) {
            $samples = $channel === 'total' ? $rows : $rows->where('channel', $channel)->values();
            $count = $samples->count();
            $report[$channel] = [
                'requests' => $count,
                'orders' => $samples->sum('orders'),
                'throttled' => $samples->where('status', 429)->count(),
                'errors' => $samples->where('status', '>=', 500)->count(),
                'p95_ms' => $count ? $samples[(int) ceil(0.95 * $count) - 1]->duration_ms : null,
            ];
        }

        return $report;
    }
}
