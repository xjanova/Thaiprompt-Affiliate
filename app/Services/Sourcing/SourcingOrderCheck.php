<?php

namespace App\Services\Sourcing;

use App\Models\Product;
use App\Models\Sourcing\SourcedProduct;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Models\User;
use App\Support\SourcingSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * ก่อนรับเงินค่าสินค้าจาก Lazada ต้องเพิ่งเช็กกับ Lazada แล้วว่ามีของ (เจ้าของสั่ง 2026-12-30)
 *
 * หน้าชำระเงินเริ่มเช็กให้ตั้งแต่เปิดหน้า · เช็กยังไม่เสร็จ = ไม่สร้างออเดอร์ ไม่ตัดเงิน
 */
class SourcingOrderCheck
{
    public const READY = 'ready';

    public const CHECKING = 'checking';

    /** ไม่มีเครื่องไหนเปิดหน้าต้นทางได้ตอนนี้ */
    public const OFFLINE = 'offline';

    public const FAILED = 'failed';

    /** เปิดหน้าต้นทางแบบไม่เว้นจังหวะได้กี่หน้าต่อคนใน 10 นาที เกินนี้ยังเช็กให้ แต่ตามจังหวะงานเบื้องหลัง */
    private const FAST_PER_USER = 12;

    /** งานด่วนค้างพร้อมกันได้กี่หน้า (เปิดถี่เกินไป Lazada จะขอยืนยันตัวตน) */
    private const FAST_OPEN = 15;

    /** เช็กไม่สำเร็จแล้วรอกี่วินาทีจึงลองใหม่ */
    private const RETRY_SECONDS = 60;

    public function __construct(private readonly SourcingPlanner $planner) {}

    /**
     * @param  iterable<Product|null>  $products
     * @param  bool  $start  ให้เครื่องเริ่มเช็กชิ้นที่ยังไม่ได้เช็กเลยไหม
     * @return array{state: string, message: string|null, pending: int}
     */
    public function status(User $user, iterable $products, bool $start): array
    {
        $waiting = $this->waiting($products);
        if ($waiting->isEmpty()) {
            return self::answer(self::READY, $waiting);
        }
        if (! SourcingWorker::anyReady()) {
            return self::answer(self::OFFLINE, $waiting);
        }

        $failed = 0;
        foreach ($waiting as $source) {
            $job = SourcingJob::where('type', SourcingJob::PRODUCT)->where('query_key', $source->platform.':'.$source->item_id)->latest('id')->first();
            if ($job?->status === 'failed' && $job->finished_at?->gt(now()->subSeconds(self::RETRY_SECONDS))) {
                $failed++;
            } elseif ($start) {
                $this->ask($user, $source, $job);
            }
        }

        return self::answer($failed === $waiting->count() ? self::FAILED : self::CHECKING, $waiting);
    }

    /**
     * ของจากต้นทางที่ยังไม่ได้เช็กในช่วงที่ตั้งไว้ (ตัวเลือกสีและขนาดเช็กพร้อมกันทั้งหน้า จึงดูที่สินค้าหลัก)
     *
     * @param  iterable<Product|null>  $products
     * @return Collection<int, SourcedProduct>
     */
    public function waiting(iterable $products): Collection
    {
        $ids = collect($products)
            ->filter(fn (?Product $p) => $p && filled($p->external_platform) && ! $p->is_affiliate)
            ->map(fn (Product $p) => (int) ($p->parent_product_id ?: $p->id))->unique();
        $minutes = $ids->isEmpty() ? 0 : (int) SourcingSettings::get('order_check_minutes');
        if ($minutes <= 0) {
            return collect();
        }

        return SourcedProduct::with('product:id,name')->whereIn('product_id', $ids->all())->get()
            ->filter(fn (SourcedProduct $s) => ! $s->checkedSince(now()->subMinutes($minutes)))->values();
    }

    private function ask(User $user, SourcedProduct $source, ?SourcingJob $last): void
    {
        $open = $last?->isOpen() ?? false;
        if ($open && ($last->status !== 'queued' || $last->priority <= SourcingJob::PRIORITY_CUSTOMER)) {
            return;
        }
        // หน้าชำระเงินเปิดค้างสองจอถามพร้อมกัน ต้องไม่ได้งานซ้ำ
        if (! $open && ! Cache::add('sourcing:order-check:'.$source->id, true, 5)) {
            return;
        }

        $fast = SourcingJob::where('type', SourcingJob::PRODUCT)->where('priority', SourcingJob::PRIORITY_CUSTOMER)
            ->whereIn('status', SourcingJob::OPEN)->count() < self::FAST_OPEN
            && RateLimiter::attempt('sourcing-order-check:'.$user->id, self::FAST_PER_USER, fn () => true, 600);
        if ($fast) {
            $this->planner->refresh($source, SourcingJob::PRIORITY_CUSTOMER);
        } elseif (! $open && $this->planner->hasRoomForSoon()) {
            $this->planner->refresh($source, SourcingJob::PRIORITY_SOON);
        }
    }

    /**
     * @param  Collection<int, SourcedProduct>  $waiting
     * @return array{state: string, message: string|null, pending: int}
     */
    private static function answer(string $state, Collection $waiting): array
    {
        $names = '"'.Str::limit((string) $waiting->first()?->product?->name, 40).'"'
            .($waiting->count() > 1 ? ' และอีก '.($waiting->count() - 1).' รายการ' : '');

        return [
            'state' => $state,
            'message' => match ($state) {
                self::CHECKING => "กำลังเช็กว่าร้านต้นทางยังมี {$names} ยังไม่ตัดเงิน รอสักครู่แล้วกดสั่งซื้ออีกครั้ง",
                self::OFFLINE => "ตอนนี้เช็กสต็อกกับร้านต้นทางไม่ได้ จึงยังไม่รับเงินค่า {$names} ลองใหม่ภายหลัง หรือนำออกจากตะกร้าแล้วสั่งชิ้นอื่นก่อน",
                self::FAILED => "เช็กสต็อก {$names} กับร้านต้นทางไม่สำเร็จ ยังไม่ตัดเงิน ระบบจะลองใหม่ใน 1 นาที",
                default => null,
            },
            'pending' => $waiting->count(),
        ];
    }
}
