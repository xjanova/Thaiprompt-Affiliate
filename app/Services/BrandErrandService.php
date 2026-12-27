<?php

namespace App\Services;

use App\Exceptions\FreshMarketException;
use App\Exceptions\RiderJobException;
use App\Models\BrandErrand;
use App\Models\DeliveryHandover;
use App\Models\PlatformTransaction;
use App\Models\PlatformWallet;
use App\Models\Rider;
use App\Models\RiderFeeSplitPayout;
use App\Models\RiderJob;
use App\Models\ShopBrandBranch;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\ErrandItemRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ฝากไรเดอร์ซื้อของจากสาขาแบรนด์ — ราคา เงินพัก และการคืนเงินทั้งหมดอยู่ที่นี่
 *
 * ผู้ซื้อจ่ายเต็มก่อน = งบ (ค่าสินค้า + ค่าหิ้ว) + ค่าส่ง + ทิป · ไรเดอร์ออกเงินซื้อเอง
 * ราคาหน้าร้าน (item_price) กับค่าหิ้ว (service_fee) แยกกันเสมอ ผู้ซื้อต้องเห็นทั้งสองยอดก่อนยืนยัน
 * ส่งสำเร็จ: คืนค่าสินค้าที่ไรเดอร์ออกไปเต็มจำนวน + ค่าหิ้วหลังหักส่วนของระบบ (ที่นี่) + ค่าวิ่ง/ทิป (RiderEarningService) · เงินงบที่เหลือคืนผู้ซื้อ
 * ค่าหิ้วแบ่งอัตราเดียวกับค่าส่ง (rider.rider_share_percent) ล็อกส่วนของระบบไว้ตอนไรเดอร์แจ้งราคา
 *
 * ลำดับล็อก: ใบฝากซื้อ → งานไรเดอร์ → กระเป๋าเงิน (เหมือนออเดอร์อื่นของระบบไรเดอร์)
 */
class BrandErrandService
{
    public const REF_PAYMENT = 'brand_errand_payment';

    public const REF_REFUND = 'brand_errand_refund';

    /** คืนค่าสินค้าที่ไรเดอร์ออกเงินไปก่อน (ไม่ใช่รายได้) */
    public const REF_ITEM = 'brand_errand_item';

    /** ค่าหิ้วส่วนของไรเดอร์ (รายได้) */
    public const REF_SERVICE_FEE = 'brand_errand_service_fee';

    /** ค่าหิ้วส่วนของระบบ — รายการในกระเป๋าค่าธรรมเนียม */
    public const PLATFORM_SUB_TYPE = 'errand_service_fee';

    public const REF_COMPENSATION = 'brand_errand_comp';

    /** อายุราคาที่เสนอ (นาที) */
    public const QUOTE_MINUTES = 5;

    /** ใบที่ยังไม่จบต่อคน */
    public const MAX_ACTIVE = 3;

    /** ถือว่าไรเดอร์ถึงสาขาแล้ว (กม.) */
    public const NEAR_BRANCH_KM = 0.3;

    /** ซื้อของนานเกินนี้ → แจ้งแอดมิน (นาที) */
    private const STUCK_MINUTES = 60;

    /** รูปหลักฐานเก็บแบบ private */
    public const PHOTO_DISK = 'local';

    public function __construct(
        private readonly DeliveryFeeCalculator $fees,
        private readonly WalletService $wallets,
        private readonly RiderDispatchService $dispatch,
        private readonly RiderNotificationService $notifier,
    ) {}

    public function enabled(): bool
    {
        return $this->fees->boolSetting('rider.errand_enabled');
    }

    // =====================================================
    // เสนอราคา + สั่ง
    // =====================================================

    /**
     * คิดค่าส่งจากไรเดอร์ว่างที่ใกล้สาขาที่สุด แล้วล็อกราคาไว้ 5 นาที (ไม่เปิดเผยตำแหน่งไรเดอร์)
     *
     * @return array<string, mixed>
     */
    public function quote(User $buyer, ShopBrandBranch $branch, float $lat, float $lng): array
    {
        $this->assertCanOrder($buyer, $branch);

        if (! DeliveryFeeCalculator::isValidCoordinate($lat, $lng)) {
            throw FreshMarketException::make('INVALID_LOCATION', 'กรุณาปักหมุดจุดส่งบนแผนที่');
        }

        $probe = new RiderJob([
            'job_type' => BrandErrand::JOB_TYPE,
            'pickup_latitude' => $branch->latitude,
            'pickup_longitude' => $branch->longitude,
            'customer_id' => $buyer->id,
        ]);
        $rider = $this->dispatch->findEligibleRiders($probe, $this->fees->floatSetting('rider.max_offer_radius_km'), 1)->first();
        if (! $rider) {
            throw FreshMarketException::make('NO_RIDER', 'ตอนนี้ไม่มีไรเดอร์ว่างใกล้สาขานี้ ลองใหม่อีกครั้งภายหลังหรือเลือกสาขาอื่น', 409);
        }

        // ปัดตำแหน่งไรเดอร์เป็นช่องละ ~200 ม. — กันคนขยับหมุดแล้วคำนวณย้อนหาตำแหน่งไรเดอร์จากราคา
        $rLat = round((float) $rider->last_latitude / 0.002) * 0.002;
        $rLng = round((float) $rider->last_longitude / 0.002) * 0.002;
        $km = fn (float $a, float $b, float $c, float $d): float => (float) $this->fees->route($a, $b, $c, $d)->distance_km;

        $tripKm = round($km($rLat, $rLng, $lat, $lng), 2);
        $shopToBuyerKm = $km((float) $branch->latitude, (float) $branch->longitude, $lat, $lng);
        $detourKm = round(max(0.0, $km($rLat, $rLng, (float) $branch->latitude, (float) $branch->longitude) + $shopToBuyerKm - $tripKm), 2);

        $farthest = max($tripKm, $shopToBuyerKm);
        $maxKm = $this->fees->floatSetting('rider.errand_max_km');
        if ($farthest > $maxKm) {
            throw FreshMarketException::make('TOO_FAR', 'จุดส่งไกลเกินไป ฝากซื้อได้ไม่เกิน '.number_format($maxKm).' กม. ลองเลือกสาขาที่ใกล้กว่านี้');
        }

        $tripFee = (float) $this->fees->quoteForDistance($tripKm, null, now())['total_fee'];
        $detourFee = (float) ceil(round(
            max(0.0, $detourKm - $this->fees->floatSetting('rider.errand_detour_free_km')) * $this->fees->floatSetting('rider.errand_detour_per_km'), 2
        ));

        $quote = [
            'quote_ref' => (string) Str::uuid(),
            'branch_id' => (int) $branch->id,
            'lat' => $lat,
            'lng' => $lng,
            'trip_km' => $tripKm,
            'detour_km' => $detourKm,
            'trip_fee' => $tripFee,
            'detour_fee' => $detourFee,
            'delivery_fee' => max($this->fees->floatSetting('rider.errand_min_fee'), $tripFee + $detourFee),
            // นอกพื้นที่ปกติ → ต้องให้ทิปขั้นต่ำจูงใจไรเดอร์
            'min_tip' => $farthest > $this->fees->maxDistanceKm() ? $this->fees->floatSetting('rider.errand_far_min_tip') : 0.0,
            'expires_at' => now()->addMinutes(self::QUOTE_MINUTES)->toIso8601String(),
        ];
        Cache::put($this->quoteKey($buyer, $quote['quote_ref']), $quote, now()->addMinutes(self::QUOTE_MINUTES));

        return $quote;
    }

    /**
     * สั่งฝากซื้อ: หักกระเป๋าเงินเต็มจำนวน (พักไว้) → เรียกไรเดอร์
     *
     * @param  array{quote_ref: string, items: array<int, array{name: string, qty: int, note?: ?string}>, budget: float, tip?: ?float, address: string, note?: ?string}  $data
     */
    public function place(User $buyer, array $data): BrandErrand
    {
        $existing = BrandErrand::where('quote_ref', $data['quote_ref'])->where('buyer_id', $buyer->id)->first();
        if ($existing) {
            return $existing; // กดซ้ำ/เน็ตหลุดแล้วส่งใหม่
        }

        $quote = Cache::get($this->quoteKey($buyer, $data['quote_ref']));
        if (! is_array($quote)) {
            throw FreshMarketException::make('QUOTE_EXPIRED', 'ราคาค่าส่งหมดอายุแล้ว กรุณากดคิดค่าส่งใหม่', 409);
        }

        $branch = ShopBrandBranch::with('brand')->findOrFail($quote['branch_id']);
        $this->assertCanOrder($buyer, $branch);
        $this->assertItemsAllowed($data);

        $budget = round((float) $data['budget'], 2);
        $tip = round((float) ($data['tip'] ?? 0), 2);
        $maxBudget = $this->fees->floatSetting('rider.errand_max_budget');
        if ($budget < 1 || $budget > $maxBudget) {
            throw FreshMarketException::make('INVALID_BUDGET', 'งบค่าสินค้าต้องอยู่ระหว่าง 1 ถึง '.number_format($maxBudget).' บาท');
        }
        if ($tip < (float) $quote['min_tip']) {
            throw FreshMarketException::make('TIP_REQUIRED', 'จุดส่งอยู่นอกพื้นที่ปกติ กรุณาให้ทิปไรเดอร์อย่างน้อย '.number_format($quote['min_tip']).' บาท');
        }

        $total = round($budget + $quote['delivery_fee'] + $tip, 2);

        try {
            $errand = DB::transaction(function () use ($buyer, $data, $quote, $branch, $budget, $tip, $total) {
                // ล็อกกระเป๋าก่อน = คำสั่งพร้อมกันของคนเดียวกันเข้าทีละใบ (นับใบค้างได้ถูกต้อง)
                $wallet = Wallet::whereKey($this->wallets->getOrCreateWallet($buyer)->id)->lockForUpdate()->first();
                if (! $wallet || ! $wallet->isActive()) {
                    throw FreshMarketException::make('WALLET_INACTIVE', 'กระเป๋าเงินถูกระงับหรือยังไม่พร้อมใช้งาน');
                }
                if (BrandErrand::where('buyer_id', $buyer->id)->whereNotIn('status', BrandErrand::TERMINAL_STATUSES)->count() >= self::MAX_ACTIVE) {
                    throw FreshMarketException::make('TOO_MANY_ACTIVE', 'มีรายการฝากซื้อที่ยังไม่จบ '.self::MAX_ACTIVE.' รายการแล้ว รอให้จบก่อนนะคะ', 409);
                }
                if ((float) $wallet->balance < $total) {
                    throw FreshMarketException::make('INSUFFICIENT_BALANCE', 'ยอดเงินในกระเป๋าไม่พอ (ต้องใช้ ฿'.number_format($total, 2).' มี ฿'.number_format((float) $wallet->balance, 2).')');
                }

                $errand = BrandErrand::create([
                    'order_number' => 'BE'.now()->format('ymd').strtoupper(Str::random(7)),
                    'quote_ref' => $quote['quote_ref'],
                    'buyer_id' => $buyer->id,
                    'shop_brand_id' => $branch->shop_brand_id,
                    'shop_brand_branch_id' => $branch->id,
                    'status' => BrandErrand::STATUS_SEARCHING,
                    'items' => array_values(array_map(fn (array $i) => [
                        'name' => trim($i['name']),
                        'qty' => (int) $i['qty'],
                        'note' => trim((string) ($i['note'] ?? '')) ?: null,
                    ], $data['items'])),
                    'buyer_note' => trim((string) ($data['note'] ?? '')) ?: null,
                    'delivery_address' => trim($data['address']),
                    'delivery_latitude' => $quote['lat'],
                    'delivery_longitude' => $quote['lng'],
                    'budget_amount' => $budget,
                    'trip_km' => $quote['trip_km'],
                    'detour_km' => $quote['detour_km'],
                    'trip_fee' => $quote['trip_fee'],
                    'detour_fee' => $quote['detour_fee'],
                    'delivery_fee' => $quote['delivery_fee'],
                    'rider_bonus_amount' => $tip,
                    'paid_amount' => $total,
                    'payment_status' => 'paid',
                    'escrow_status' => 'held',
                ]);

                $this->wallets->deductForService($wallet, $total, 'ฝากซื้อ '.$errand->branchName().' #'.$errand->order_number, self::REF_PAYMENT, $errand->id, [
                    'order_number' => $errand->order_number, 'budget' => $budget, 'delivery_fee' => $quote['delivery_fee'], 'tip' => $tip,
                ]);

                return $errand;
            });
        } catch (UniqueConstraintViolationException $e) {
            // กดสั่ง 2 ครั้งพร้อมกันด้วยราคาเดียวกัน → ใบแรกชนะ ใบที่สองไม่ถูกหักเงิน
            return BrandErrand::where('quote_ref', $data['quote_ref'])->where('buyer_id', $buyer->id)->first() ?? throw $e;
        }

        try {
            $job = $this->dispatch->createJobForSource($errand, BrandErrand::JOB_TYPE);
            BrandErrand::whereKey($errand->id)->whereNull('rider_job_id')->update(['rider_job_id' => $job->id]);
        } catch (\Throwable $e) {
            Log::error('BrandErrand: cannot create rider job, refunding', ['errand_id' => $errand->id, 'error' => $e->getMessage()]);
            $this->cancel($errand, 'system', 'เรียกไรเดอร์ไม่สำเร็จ', false);

            throw FreshMarketException::make('DISPATCH_FAILED', 'เรียกไรเดอร์ไม่สำเร็จ ระบบคืนเงินให้ครบแล้ว กรุณาลองใหม่', 409);
        }

        return $errand->fresh();
    }

    // =====================================================
    // ราคาสินค้า
    // =====================================================

    /**
     * ไรเดอร์แจ้งราคาหน้าร้าน + ค่าหิ้วของตัวเอง (รวมกันไม่เกินงบของลูกค้า) — แก้ได้จนกว่าลูกค้าจะยืนยัน
     */
    public function proposePrice(Rider $rider, RiderJob $job, float $price, float $serviceFee = 0.0): BrandErrand
    {
        $price = round($price, 2);
        $serviceFee = round($serviceFee, 2);
        $total = round($price + $serviceFee, 2);

        $errand = DB::transaction(function () use ($rider, $job, $price, $serviceFee, $total) {
            $errand = $this->lockForRider($rider, $job, [BrandErrand::STATUS_ACCEPTED, BrandErrand::STATUS_PRICED], 'ตอนนี้แจ้งราคาไม่ได้แล้ว');

            if ($price < 1 || $serviceFee < 0 || $total > $errand->budget_amount) {
                throw FreshMarketException::make('INVALID_PRICE', 'ค่าสินค้ารวมค่าหิ้วต้องไม่เกินงบของลูกค้า ฿'.number_format($errand->budget_amount, 2).' ถ้าราคาจริงสูงกว่านี้ให้กด "ซื้อไม่ได้"');
            }

            $errand->forceFill(['status' => BrandErrand::STATUS_PRICED, 'item_price' => $price, 'service_fee' => $serviceFee, 'service_fee_platform' => $this->fees->split($serviceFee)['platform_fee'], 'priced_at' => now()])->save();

            return $errand;
        });

        $this->tellBuyer($errand, 'ไรเดอร์แจ้งราคาแล้ว', $errand->branchName().' ค่าสินค้าหน้าร้าน ฿'.number_format($price, 2).' + ค่าหิ้ว ฿'.number_format($serviceFee, 2).' กดยืนยันเพื่อให้ไรเดอร์เริ่มซื้อ');

        return $errand;
    }

    /**
     * ผู้ซื้อยืนยันราคา — ทั้งราคาสินค้าและค่าหิ้วต้องตรงกับที่เห็นบนจอ (กันไรเดอร์แก้ระหว่างกด)
     */
    public function approvePrice(User $buyer, BrandErrand $errand, float $seenPrice, float $seenFee = 0.0): BrandErrand
    {
        $errand = DB::transaction(function () use ($buyer, $errand, $seenPrice, $seenFee) {
            $locked = $this->lockForBuyer($buyer, $errand);
            $same = abs($locked->item_price - $seenPrice) < 0.005 && abs($locked->service_fee - $seenFee) < 0.005;

            if ($locked->status === BrandErrand::STATUS_BUYING && $same) {
                return $locked; // กดซ้ำ
            }
            if ($locked->status !== BrandErrand::STATUS_PRICED) {
                throw FreshMarketException::make('INVALID_STATUS', 'ยังยืนยันราคาไม่ได้ในสถานะนี้', 409);
            }
            if (! $same) {
                throw FreshMarketException::make('PRICE_CHANGED', 'ไรเดอร์เพิ่งแก้ราคา กรุณาดูราคาใหม่ก่อนยืนยัน', 409);
            }

            $locked->forceFill(['status' => BrandErrand::STATUS_BUYING, 'approved_at' => now()])->save();
            // ยอด "คุณได้รับ" และสรุปรายได้ของไรเดอร์อ่านจากงาน
            RiderJob::whereKey($locked->rider_job_id)->update(['carry_fee' => $locked->riderServiceFee()]);

            return $locked;
        });

        $this->tellRider($errand, 'ลูกค้ายืนยันราคาแล้ว ซื้อได้เลย', 'ค่าสินค้า ฿'.number_format($errand->item_price, 2).' ค่าหิ้ว ฿'.number_format($errand->service_fee, 2).' ซื้อเสร็จถ่ายรูปใบเสร็จตอนกดรับของ', 'errand_approved');

        return $errand;
    }

    // =====================================================
    // ยกเลิก
    // =====================================================

    /**
     * ผู้ซื้อยกเลิก/ไม่รับราคา — ทำได้จนกว่าจะยืนยันราคา
     */
    public function cancelByBuyer(User $buyer, BrandErrand $errand): BrandErrand
    {
        if ((int) $errand->buyer_id !== (int) $buyer->id) {
            throw FreshMarketException::make('NOT_FOUND', 'ไม่พบรายการฝากซื้อ', 404);
        }

        return $this->cancel($errand, 'buyer', 'ผู้ซื้อยกเลิก', true, [BrandErrand::STATUS_SEARCHING, BrandErrand::STATUS_ACCEPTED, BrandErrand::STATUS_PRICED]);
    }

    /**
     * ไรเดอร์แจ้งซื้อไม่ได้ (ของหมด/ร้านปิด/ราคาเกินงบ) — ต้องอยู่ที่สาขาจริงและมีรูป
     */
    public function reportUnavailable(Rider $rider, RiderJob $job, UploadedFile $photo): BrandErrand
    {
        $allowed = [BrandErrand::STATUS_ACCEPTED, BrandErrand::STATUS_PRICED, BrandErrand::STATUS_BUYING];

        return DB::transaction(function () use ($rider, $job, $photo, $allowed) {
            $errand = $this->lockForRider($rider, $job, $allowed, 'ตอนนี้แจ้งซื้อไม่ได้แล้ว');

            $distance = $errand->riderDistanceKm($rider->fresh());
            if ($distance === null || $distance > self::NEAR_BRANCH_KM) {
                throw FreshMarketException::make('NOT_AT_BRANCH', 'ต้องอยู่ที่สาขาและเปิด GPS ก่อนแจ้งซื้อไม่ได้ ถ้าไปต่อไม่ได้ให้กดคืนงานแทน', 409);
            }

            $path = $photo->store('brand_errands/'.$errand->id, self::PHOTO_DISK);
            if (! $path) {
                throw FreshMarketException::make('PHOTO_FAILED', 'บันทึกรูปไม่สำเร็จ กรุณาลองใหม่');
            }
            $errand->forceFill(['evidence_image' => $path])->save();

            return $this->cancel($errand, 'rider', 'ไรเดอร์แจ้งว่าซื้อไม่ได้ (ของหมด ร้านปิด หรือราคาเกินงบ)', true, $allowed);
        });
    }

    public function cancelForNoRider(BrandErrand $errand, string $reason): bool
    {
        try {
            return $this->cancel($errand, 'system', $reason, false, [BrandErrand::STATUS_SEARCHING])->cancelled_by === 'system';
        } catch (FreshMarketException) {
            return false; // ไรเดอร์เพิ่งรับงานพอดี
        }
    }

    public function cancelByAdmin(User $admin, BrandErrand $errand, string $reason): BrandErrand
    {
        $done = $this->cancel($errand, 'admin', $reason, false, BrandErrand::BEFORE_PICKUP_STATUSES);
        BrandErrand::whereKey($done->id)->update(['resolved_by' => $admin->id]);

        return $done;
    }

    /**
     * ยกเลิก + ปิดงานไรเดอร์ + คืนเงิน (หักค่าเสียเวลาไรเดอร์เฉพาะเมื่อเดินทางจริง)
     *
     * @param  array<int, string>  $allowed  สถานะที่ยกเลิกได้
     */
    private function cancel(BrandErrand $errand, string $by, string $reason, bool $compensate, array $allowed = BrandErrand::BEFORE_PICKUP_STATUSES): BrandErrand
    {
        $closed = DB::transaction(function () use ($errand, $by, $reason, $compensate, $allowed) {
            $locked = BrandErrand::whereKey($errand->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === BrandErrand::STATUS_CANCELLED) {
                return $locked;
            }
            if (! in_array($locked->status, $allowed, true)) {
                throw FreshMarketException::make('CANNOT_CANCEL', $locked->status === BrandErrand::STATUS_BUYING
                    ? 'ยืนยันราคาแล้ว ไรเดอร์กำลังซื้อของ ยกเลิกเองไม่ได้ กรุณาติดต่อทีมงาน'
                    : 'รายการนี้ยกเลิกไม่ได้แล้ว', 409);
            }

            $compensation = $compensate ? $this->compensationFor($locked) : 0.0;

            $this->dispatch->cancelJobsForSource($locked, $by, $reason);
            if (RiderJob::forSource($locked)->nonTerminal()->exists()) {
                throw FreshMarketException::make('CANNOT_CANCEL', 'ยกเลิกไม่สำเร็จ กรุณาลองใหม่อีกครั้ง', 409);
            }

            return $this->closeWithRefund($locked, $by, $reason, $compensation);
        });

        if ($by !== 'buyer') {
            $this->tellBuyer($closed, 'ยกเลิกรายการฝากซื้อแล้ว', $reason.' คืนเงินเข้ากระเป๋า ฿'.number_format($closed->refunded_amount, 2));
        }

        return $closed;
    }

    /**
     * ปิดใบ + คืนเงินทั้งหมดที่พักไว้ ลบค่าเสียเวลาไรเดอร์ (ต้องล็อกแถวใบแล้ว อยู่ใน transaction)
     */
    public function closeWithRefund(BrandErrand $locked, string $by, string $reason, float $compensation = 0.0): BrandErrand
    {
        if ($locked->escrow_status !== 'held') {
            return $locked;
        }

        $compensation = round(min($compensation, $locked->paid_amount), 2);
        if ($compensation > 0) {
            $this->credit($this->riderUser($locked), $compensation, 'ค่าเสียเวลา งานฝากซื้อถูกยกเลิก #'.$locked->order_number, self::REF_COMPENSATION, $locked);
        }
        $refund = round($locked->paid_amount - $compensation, 2);
        $this->credit($locked->buyer, $refund, 'คืนเงินฝากซื้อ #'.$locked->order_number, self::REF_REFUND, $locked);

        $locked->forceFill([
            'status' => BrandErrand::STATUS_CANCELLED,
            'escrow_status' => 'refunded',
            'payment_status' => 'refunded',
            'rider_compensation' => $compensation,
            'refunded_amount' => $refund,
            'cancelled_at' => now(),
            'cancelled_by' => $by,
            'cancel_reason' => mb_substr($reason, 0, 500),
        ])->save();

        return $locked;
    }

    /**
     * ค่าเสียเวลาไรเดอร์เมื่อยกเลิกหลังรับงาน — ได้เฉพาะเมื่อ GPS ยืนยันว่าถึงสาขา หรือเข้าใกล้มาแล้วอย่างน้อยครึ่งทาง
     * (กันไรเดอร์รับงานแล้วนั่งรอค่าเสียเวลาเฉย ๆ)
     */
    public function compensationFor(BrandErrand $errand): float
    {
        if (! $errand->rider_id) {
            return 0.0;
        }

        $now = $errand->riderDistanceKm(Rider::find($errand->rider_id));
        $start = $errand->rider_start_km;
        $travelled = $now !== null && (
            $now <= self::NEAR_BRANCH_KM && ($start === null || $start > self::NEAR_BRANCH_KM || $errand->priced_at !== null)
            || ($start !== null && $start > self::NEAR_BRANCH_KM && $now <= $start / 2)
        );
        if (! $travelled) {
            return 0.0;
        }

        $percent = min(100.0, max(0.0, $this->fees->floatSetting('rider.errand_cancel_percent')));

        return round($this->fees->split($errand->delivery_fee)['rider_earnings'] * $percent / 100, 2);
    }

    // =====================================================
    // จบงาน
    // =====================================================

    /**
     * ส่งถึงมือแล้ว: จ่ายไรเดอร์ + คืนงบที่เหลือ (ครั้งเดียว เรียกซ้ำได้)
     */
    public function settleCompleted(int $errandId): void
    {
        DB::transaction(function () use ($errandId) {
            $locked = BrandErrand::whereKey($errandId)->lockForUpdate()->first();
            if (! $locked || $locked->status !== BrandErrand::STATUS_COMPLETED || $locked->escrow_status !== 'held') {
                return;
            }

            $goods = $locked->goodsTotal();
            $change = round($locked->budget_amount - $goods, 2);
            $this->payRider($locked);
            $this->credit($locked->buyer, $change, 'คืนงบที่เหลือ #'.$locked->order_number, self::REF_REFUND, $locked);

            $locked->forceFill(['escrow_status' => 'released', 'refunded_amount' => max(0.0, $change)])->save();
        });
    }

    /**
     * แอดมินตัดสินงานที่ส่งไม่สำเร็จหลังซื้อของแล้ว
     *
     * @param  string  $decision  pay_rider = จ่ายค่าสินค้า + ค่าหิ้วให้ไรเดอร์ ที่เหลือคืนผู้ซื้อ | refund = คืนผู้ซื้อ ไรเดอร์รับผิดชอบค่าสินค้าเอง
     */
    public function resolveReview(BrandErrand $errand, string $decision, User $admin, ?string $note = null): BrandErrand
    {
        $done = DB::transaction(function () use ($errand, $decision, $admin, $note) {
            $locked = BrandErrand::whereKey($errand->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== BrandErrand::STATUS_REVIEW || $locked->escrow_status !== 'held') {
                throw FreshMarketException::make('INVALID_STATUS', 'รายการนี้ตัดสินไปแล้วหรือยังไม่ถึงขั้นตัดสิน', 409);
            }

            // 🛡️ (2026-12-27) ต้องตัดสินหลักฐานค่าวิ่งก่อน ไม่งั้นคืนเงินไปแล้วหักจากลูกค้าไม่ได้อีก
            if ($hold = app(\App\Services\Rider\FailureReviewService::class)->refundHoldMessage($locked)) {
                throw FreshMarketException::make('FAILURE_REVIEW_PENDING', $hold, 409);
            }

            $itemPaid = $decision === 'pay_rider' ? $locked->goodsTotal() : 0.0;
            $refundable = round($locked->paid_amount - $itemPaid, 2);
            // งานล้มเพราะฝั่งลูกค้า → ค่าวิ่งครึ่งหนึ่งที่ระบบจ่ายไรเดอร์ไปแล้ว หักจากเงินคืน (กติกาเดียวกับออเดอร์อื่น)
            $refund = round($refundable - app(RiderEarningService::class)->withheldFromRefund($locked, $refundable), 2);

            if ($itemPaid > 0) {
                $this->payRider($locked);
            }
            $this->credit($locked->buyer, $refund, 'คืนเงินฝากซื้อ #'.$locked->order_number, self::REF_REFUND, $locked);

            DeliveryHandover::where('rider_job_id', $locked->rider_job_id)
                ->whereNotIn('status', DeliveryHandover::FINAL_STATUSES)
                ->update(['status' => DeliveryHandover::STATUS_REFUNDED, 'resolution' => 'refund', 'resolved_at' => now(), 'resolved_by' => $admin->id]);

            $locked->forceFill([
                'status' => BrandErrand::STATUS_CANCELLED,
                'escrow_status' => 'refunded',
                'payment_status' => 'refunded',
                'refunded_amount' => $refund,
                'cancelled_at' => now(),
                'cancelled_by' => 'admin',
                'cancel_reason' => mb_substr('ส่งไม่สำเร็จ'.($note ? ': '.$note : ''), 0, 500),
                'resolution' => $decision,
                'resolved_by' => $admin->id,
            ])->save();

            return $locked;
        });

        $this->tellBuyer($done, 'ทีมงานตัดสินรายการฝากซื้อแล้ว', 'คืนเงินเข้ากระเป๋า ฿'.number_format($done->refunded_amount, 2));
        $this->tellRider($done, 'ทีมงานตัดสินงานฝากซื้อแล้ว', $decision === 'pay_rider' ? 'โอนค่าสินค้า'.($done->riderServiceFee() > 0 ? 'และค่าหิ้ว' : '').' ฿'.number_format($done->item_price + $done->riderServiceFee(), 2).' เข้ากระเป๋าแล้ว' : 'คืนเงินให้ลูกค้าแล้ว ไม่มีการจ่ายค่าสินค้า', 'errand_resolved');

        return $done;
    }

    /**
     * เก็บกวาดทุกนาที: ลูกค้าไม่ตอบราคา · เรียกไรเดอร์ค้าง · จ่ายเงินค้าง · ซื้อนานผิดปกติ
     *
     * @return array<string, int>
     */
    public function sweep(): array
    {
        $count = ['timed_out' => 0, 'orphaned' => 0, 'settled' => 0, 'stuck' => 0];
        $run = function ($query, string $key, callable $do) use (&$count) {
            foreach ($query->orderBy('id')->limit(100)->get() as $errand) {
                try {
                    $do($errand);
                    $count[$key]++;
                } catch (\Throwable $e) {
                    Log::warning('BrandErrand: sweep failed', ['errand_id' => $errand->id, 'step' => $key, 'error' => $e->getMessage()]);
                }
            }
        };

        $minutes = max(1, $this->fees->intSetting('rider.errand_approve_minutes'));
        $run(
            BrandErrand::where('status', BrandErrand::STATUS_PRICED)->where('priced_at', '<=', now()->subMinutes($minutes)),
            'timed_out',
            fn (BrandErrand $e) => $this->cancel($e, 'system', "ไม่มีการยืนยันราคาภายใน {$minutes} นาที", true, [BrandErrand::STATUS_PRICED])
        );
        // เซิร์ฟเวอร์ดับหลังหักเงินก่อนเรียกไรเดอร์ → คืนเงิน
        $run(
            BrandErrand::where('status', BrandErrand::STATUS_SEARCHING)->whereNull('rider_job_id')->where('created_at', '<=', now()->subMinutes(3))
                ->whereNotExists(fn ($q) => $q->from('rider_jobs')->where('source_type', (new BrandErrand)->getMorphClass())->whereColumn('source_id', 'brand_errands.id')),
            'orphaned',
            fn (BrandErrand $e) => $this->cancel($e, 'system', 'เรียกไรเดอร์ไม่สำเร็จ', false, [BrandErrand::STATUS_SEARCHING])
        );
        $run(
            BrandErrand::where('status', BrandErrand::STATUS_COMPLETED)->where('escrow_status', 'held'),
            'settled',
            fn (BrandErrand $e) => $this->settleCompleted((int) $e->id)
        );
        $run(
            BrandErrand::where('status', BrandErrand::STATUS_BUYING)->whereNull('stuck_alerted_at')->where('approved_at', '<=', now()->subMinutes(self::STUCK_MINUTES)),
            'stuck',
            function (BrandErrand $e) {
                BrandErrand::whereKey($e->id)->update(['stuck_alerted_at' => now()]);
                $this->notifier->notifyAdmins('งานฝากซื้อค้างนาน', "#{$e->order_number} ไรเดอร์ยังไม่กดรับของเกิน ".self::STUCK_MINUTES.' นาทีหลังลูกค้ายืนยันราคา', ['job_id' => (int) $e->rider_job_id], route('admin.brand-errands.index'));
            }
        );

        return $count;
    }

    // =====================================================
    // ภายใน
    // =====================================================

    private function assertCanOrder(User $buyer, ShopBrandBranch $branch): void
    {
        if (! $this->enabled()) {
            throw FreshMarketException::make('ERRAND_DISABLED', 'บริการฝากซื้อยังไม่เปิดให้บริการ', 403);
        }
        if (! $branch->is_active || ! $branch->brand?->is_active) {
            throw FreshMarketException::make('BRANCH_CLOSED', 'สาขานี้ยังสั่งไม่ได้ กรุณาเลือกสาขาอื่น');
        }
    }

    /**
     * ของต้องห้าม (เหล้า บุหรี่ ยา) — ตรวจก่อนหักเงิน ทั้งชื่อ หมายเหตุ และโน้ตถึงไรเดอร์
     *
     * @param  array{items: array<int, array{name: string, note?: ?string}>, note?: ?string}  $data
     */
    private function assertItemsAllowed(array $data): void
    {
        $texts = [];
        foreach ($data['items'] as $item) {
            $texts[] = $item['name'];
            $texts[] = $item['note'] ?? '';
        }
        $texts[] = $data['note'] ?? '';

        foreach ($texts as $text) {
            if ($kind = ErrandItemRules::prohibitedKind($text)) {
                throw FreshMarketException::make('ITEM_PROHIBITED', '"'.mb_substr(trim($text), 0, 60).'" ฝากซื้อไม่ได้ เพราะเข้าข่าย'.$kind.' กรุณาเอาออกแล้วลองใหม่');
            }
        }
    }

    /**
     * จ่ายไรเดอร์: คืนค่าสินค้าเต็มจำนวน + ค่าหิ้วส่วนของไรเดอร์ · ส่วนของระบบเข้ากระเป๋าค่าธรรมเนียม
     * เรียกใน transaction ที่ล็อกใบไว้แล้วเท่านั้น
     */
    private function payRider(BrandErrand $locked): void
    {
        $user = $this->riderUser($locked);
        $this->credit($user, round((float) $locked->item_price, 2), 'คืนค่าสินค้าที่ซื้อแทนลูกค้า #'.$locked->order_number, self::REF_ITEM, $locked);
        $this->credit($user, $locked->riderServiceFee(), 'ค่าหิ้ว (หลังหักส่วนของระบบ) #'.$locked->order_number, self::REF_SERVICE_FEE, $locked);

        $platform = round((float) $locked->service_fee_platform, 2);
        $recorded = PlatformTransaction::where('source_type', BrandErrand::JOB_TYPE)->where('source_id', $locked->id)->where('sub_type', self::PLATFORM_SUB_TYPE);
        if ($platform > 0 && ! $recorded->exists()) {
            PlatformWallet::getFeeWallet()->addFunds($platform, self::PLATFORM_SUB_TYPE, BrandErrand::JOB_TYPE, (int) $locked->id, [
                'order_number' => $locked->order_number,
                'service_fee' => round((float) $locked->service_fee, 2),
                'rider_share' => $locked->riderServiceFee(),
            ]);
            // (2026-12-25) ครึ่งหนึ่งของส่วนนี้แบ่งต่อให้ CEO / คีย์แมน / ผัง 20 ชั้น หลังเงินใบนี้ลงฐานข้อมูลแล้ว
            GpSplitService::splitRiderFeeAfterCommit(RiderFeeSplitPayout::SOURCE_ERRAND, (int) $locked->id);
        }
    }

    private function quoteKey(User $buyer, string $ref): string
    {
        return "brand-errand-quote:{$buyer->id}:{$ref}";
    }

    private function lockForBuyer(User $buyer, BrandErrand $errand): BrandErrand
    {
        return BrandErrand::whereKey($errand->id)->where('buyer_id', $buyer->id)->lockForUpdate()->first()
            ?? throw FreshMarketException::make('NOT_FOUND', 'ไม่พบรายการฝากซื้อ', 404);
    }

    /**
     * @param  array<int, string>  $allowed
     */
    private function lockForRider(Rider $rider, RiderJob $job, array $allowed, string $message): BrandErrand
    {
        $source = $job->deliverableSource();
        if (! $source instanceof BrandErrand) {
            throw FreshMarketException::make('NOT_ERRAND', 'งานนี้ไม่ใช่งานฝากซื้อ', 404);
        }

        $errand = BrandErrand::whereKey($source->id)->lockForUpdate()->firstOrFail();
        if ((int) $errand->rider_id !== (int) $rider->id || (int) $errand->rider_job_id !== (int) $job->id) {
            throw RiderJobException::notYourJob();
        }
        if (! in_array($errand->status, $allowed, true)) {
            throw FreshMarketException::make('INVALID_STATUS', $message, 409);
        }

        return $errand;
    }

    private function riderUser(BrandErrand $errand): ?User
    {
        $userId = $errand->rider_id ? Rider::withTrashed()->whereKey($errand->rider_id)->value('user_id') : null;

        return $userId ? User::withTrashed()->find($userId) : null;
    }

    /**
     * เงินเข้ากระเป๋า ครั้งเดียวต่อใบต่อประเภท (0 = ไม่ทำอะไร)
     */
    private function credit(?User $user, float $amount, string $description, string $ref, BrandErrand $errand): void
    {
        if ($amount <= 0 || WalletTransaction::where('reference_type', $ref)->where('reference_id', $errand->id)->exists()) {
            return;
        }
        if (! $user) {
            throw new \RuntimeException("BrandErrand #{$errand->id}: missing user for {$ref}");
        }

        // กระเป๋าถูกระงับก็ยังรับเงินคืนได้ (ถอนไม่ได้จนกว่าจะปลด) — ไม่ให้เงินค้างกลางทาง
        // เงินของไรเดอร์เข้ากระเป๋าไรเดอร์ · เงินคืนผู้ซื้อเข้ากระเป๋าส่วนตัว
        $wallet = $ref === self::REF_REFUND ? $this->wallets->getOrCreateWallet($user) : $this->wallets->getOrCreateRiderWallet($user);
        $this->wallets->deposit($wallet, $amount, $description, $ref, $errand->id, ['order_number' => $errand->order_number], 'deposit', true);
    }

    private function tellBuyer(BrandErrand $errand, string $title, string $message): void
    {
        rescue(fn () => $this->notifier->notifyUser((int) $errand->buyer_id, 'brand_errand', $title, $message, ['type' => 'brand_errand', 'errand_id' => (int) $errand->id], route('taladsod.errands.show', $errand), 'high'));
    }

    private function tellRider(BrandErrand $errand, string $title, string $message, string $event): void
    {
        $job = $errand->rider_job_id ? RiderJob::find($errand->rider_job_id) : null;
        if ($job && $errand->rider_id) {
            rescue(fn () => $this->notifier->notifyRider(Rider::find($errand->rider_id), $job, $title, $message, $event));
        }
    }
}
