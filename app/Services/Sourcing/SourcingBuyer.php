<?php

namespace App\Services\Sourcing;

use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Services\RiderNotificationService;
use App\Support\SourcingSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ให้เครื่อง Chrome สั่งซื้อที่ต้นทางแทนคน
 *
 * สองจังหวะ: "เตรียม" (กรอกที่อยู่ เลือกของ อ่านยอด ไม่กดสั่ง) แล้ว "สั่งจริง" เมื่อแอดมินอนุมัติหรือเปิดโหมดอัตโนมัติ
 *
 * กฎกันเงินหาย: ก่อนกดสั่ง ส่วนขยายต้องขออนุญาตที่ allow() ทุกครั้ง พออนุญาตแล้วรายการจะเป็น "ต้องตรวจสอบ" ทันที
 * ไม่ว่าเครื่องดับหรือเน็ตหลุดหลังจากนั้น ระบบจะไม่สั่งซ้ำเอง ต้องให้คนดูที่ต้นทางก่อน
 *
 * แต่ละเครื่องใช้บัญชีและวิธีจ่ายคนละชุดได้: อนุมัติแล้วต้องจ่ายที่เครื่องที่เตรียมไว้เท่านั้น เครื่องนั้นไม่พร้อม = รอ ไม่ให้เครื่องอื่นจ่ายแทน
 */
class SourcingBuyer
{
    public const OFF = 'off';

    public const CONFIRM = 'confirm';

    public const AUTO = 'auto';

    /** รุ่นส่วนขยายแรกที่ลบที่อยู่ลูกค้าหลังสั่งซื้อและเช็กพัสดุเป็น */
    public const MIN_VERSION = '1.4.0';

    public const WALLET = 'wallet';

    /** วิธีจ่ายที่เลือกได้ในส่วนขยาย · ไม่มีเก็บเงินปลายทาง เพราะลูกค้าจ่ายให้เราแล้ว */
    public const PAYMENTS = [
        self::WALLET => 'วอลเลต Lazada',
        'card' => 'บัตรที่บันทึกไว้ใน Lazada',
        'truemoney' => 'ทรูมันนี่ที่ผูกไว้กับ Lazada',
    ];

    private const MAX_TRIES = 3;

    /** หน้าสั่งซื้อเปิดถี่แล้วถูกขอยืนยันตัวตน จึงเว้นระหว่างครั้ง */
    private const CHECKOUT_GAP_MINUTES = 5;

    /** สาเหตุที่ลองใหม่เองได้ นอกนั้นต้องให้คนแก้ก่อน */
    private const TEMPORARY = ['timeout', 'network', 'captcha', 'server', 'unsupported'];

    /** กลับไปเริ่มที่การเตรียมใหม่ เครื่องไหนเตรียมก็ได้ */
    private const UNPREPARED = ['prepared_at' => null, 'approved_at' => null, 'approved_by' => null, 'worker_id' => null];

    public function __construct(private readonly SourcingQueue $queue) {}

    /** ส่งรายการถัดไปให้เครื่องทำ ทีละรายการเท่านั้น */
    public function plan(): ?SourcingJob
    {
        $mode = SourcingSettings::get('buy_mode');
        if ($mode === self::OFF) {
            return null;
        }
        $ready = self::readyMachines()->modelKeys();
        $this->letGo($ready);
        if ($ready === [] || Cache::has('sourcing:checkout')
            || SourcingJob::where('type', SourcingJob::ORDER)->whereIn('status', SourcingJob::OPEN)->exists()) {
            return null;
        }

        $purchase = SourcingPurchase::with('order')->where('status', SourcingPurchase::WAITING)
            ->whereNull('placing_at')->whereNull('external_order_no')->whereNull('buy_note')
            ->where('cost_checked_at', '>', now()->subHours(3))
            // เตรียมแล้วรออนุมัติ = ไม่เปิดหน้าสั่งซื้อซ้ำ
            ->when($mode === self::CONFIRM, fn ($q) => $q->where(fn ($w) => $w->whereNull('prepared_at')->orWhereNotNull('approved_at')))
            // เครื่องที่ต้องจ่ายยังไม่พร้อม = ข้ามไปก่อน ไม่ให้ขวางรายการอื่น
            ->where(fn ($q) => $q->whereNull('approved_at')->orWhereNull('worker_id')->orWhereIn('worker_id', $ready))
            ->orderByRaw('approved_at IS NULL')->orderBy('id')->limit(50)->get()
            ->first(fn (SourcingPurchase $p) => $p->isPayable());
        if (! $purchase) {
            return null;
        }

        return $this->queue->push($purchase->platform, SourcingJob::ORDER, SourcingJob::ORIGIN_BUY,
            ['purchase_id' => $purchase->id, 'place' => $mode === self::AUTO || $purchase->approved_at !== null],
            SourcingJob::PRIORITY_PURCHASE, ['query_key' => 'buy:'.$purchase->id, 'for_worker_id' => $purchase->approved_at ? $purchase->worker_id : null]);
    }

    /**
     * ปล่อยรายการที่เครื่องของมันรับไม่ได้แล้ว
     *
     * @param  array<int, int>  $ready  เครื่องที่พร้อมตอนนี้
     */
    private function letGo(array $ready): void
    {
        // ยังไม่มีใครรับงานนี้ไป ถอนออกก่อน คิวจะได้ไม่ติด เครื่องกลับมาเมื่อไรค่อยส่งใหม่
        SourcingJob::where('type', SourcingJob::ORDER)->where('status', 'queued')
            ->whereNotNull('for_worker_id')->whereNotIn('for_worker_id', $ready)->delete();

        // เครื่องถูกยกเลิกหรือเลิกรับงานแล้ว: การอนุมัติเดิมใช้กับเครื่องอื่นไม่ได้ ให้เครื่องที่เหลือเตรียมใหม่
        SourcingPurchase::where('status', SourcingPurchase::WAITING)->whereNull('placing_at')->whereNull('external_order_no')
            ->whereNotNull('worker_id')->whereNotIn('worker_id', SourcingWorker::serving()->select('id'))
            ->update(self::UNPREPARED);
    }

    /**
     * รายละเอียดที่ส่งให้เครื่อง ประกอบตอนรับงานเท่านั้น ที่อยู่ลูกค้าจึงไม่ค้างในตารางงาน
     *
     * @return array<string, mixed>
     *
     * @throws SourcingException รายการนี้สั่งไม่ได้แล้ว
     */
    public function payload(SourcingJob $job): array
    {
        $purchase = $this->purchase($job);
        if (! $purchase || $purchase->status !== SourcingPurchase::WAITING || $purchase->placing_at || ! $purchase->isPayable()) {
            throw new SourcingException('รายการนี้เปลี่ยนสถานะไปแล้ว');
        }
        Cache::put('sourcing:checkout', true, now()->addMinutes(self::CHECKOUT_GAP_MINUTES));

        return [
            'purchase_id' => $purchase->id,
            'place' => (bool) ($job->payload['place'] ?? false),
            'url' => $purchase->buyUrl(),
            'item_id' => $purchase->item_id,
            'sku_id' => $purchase->sku_id,
            'quantity' => $purchase->quantity,
            'max_total' => $this->limitFor($purchase),
            'recipient' => $purchase->shipTo(),
        ];
    }

    /**
     * ด่านสุดท้ายก่อนกดสั่ง · ผ่าน = เงินกำลังจะออก รายการถูกล็อกไม่ให้สั่งซ้ำ
     *
     * @param  array{total: float, balance: float|null, payment: string, quantity: int}  $seen  สิ่งที่เครื่องอ่านได้จากหน้าสั่งซื้อ
     * @return string|null null = อนุญาต · ข้อความ = เหตุผลที่ห้าม
     */
    public function allow(SourcingWorker $worker, string $publicId, string $lease, array $seen): ?string
    {
        // ล็อกเดียวทั้งระบบ ยอดรวมต่อวันจึงไม่ถูกนับพร้อมกันสองรายการ
        return Cache::lock('sourcing:buy', 20)->block(10, fn () => DB::transaction(function () use ($worker, $publicId, $lease, $seen) {
            $job = SourcingJob::where('public_id', $publicId)->where('type', SourcingJob::ORDER)->where('worker_id', $worker->id)
                ->where('status', 'leased')->where('lease', $lease)->where('leased_until', '>', now())->first();
            $purchase = $job ? SourcingPurchase::with('order')->lockForUpdate()->find($job->payload['purchase_id'] ?? 0) : null;
            if (! $purchase || ! ($job->payload['place'] ?? false)) {
                return 'งานนี้หมดเวลาหรือไม่ได้รับอนุญาตให้สั่งซื้อ';
            }

            $mode = SourcingSettings::get('buy_mode');
            $total = round($seen['total'], 2);
            $no = match (true) {
                $mode === self::OFF => 'ปิดการสั่งซื้ออัตโนมัติไว้',
                $purchase->status !== SourcingPurchase::WAITING || $purchase->placing_at !== null || $purchase->external_order_no !== null => 'รายการนี้สั่งไปแล้วหรือเปลี่ยนสถานะ',
                ! $purchase->isPayable() => 'ออเดอร์ของลูกค้าถูกยกเลิกหรือยังไม่จ่าย',
                $mode !== self::AUTO && $purchase->approved_at === null => 'ยังไม่ได้อนุมัติให้จ่าย',
                $purchase->approved_at !== null && ! in_array($purchase->worker_id, [null, $worker->id], true) => 'อนุมัติไว้ให้เครื่องอื่นจ่าย',
                $seen['payment'] !== $worker->paymentMethod() => 'วิธีจ่ายไม่ใช่'.self::PAYMENTS[$worker->paymentMethod()].'ที่ตั้งไว้ในส่วนขยาย',
                $purchase->approved_at !== null && $seen['payment'] !== ($purchase->payment_method ?? self::WALLET) => 'วิธีจ่ายเปลี่ยนไปจากที่อนุมัติไว้ กรุณาเตรียมและอนุมัติใหม่',
                $seen['quantity'] !== $purchase->quantity => 'จำนวนไม่ตรงกับที่ลูกค้าซื้อ',
                $total <= 0 => 'อ่านยอดเงินไม่ได้',
                $total > $this->limitFor($purchase) => 'ยอด '.number_format($total, 2).' บาท เกินเพดาน '.number_format($this->limitFor($purchase), 2).' บาทของรายการนี้',
                $seen['payment'] === self::WALLET && $seen['balance'] === null => 'อ่านยอดเงินในวอลเลต Lazada ไม่ได้',
                default => self::shortOf($seen['payment'], $seen['balance'], $total),
            };
            $no ??= match (true) {
                self::spentToday() + $total > SourcingSettings::get('buy_max_day') => 'เกินเพดานต่อวัน วันนี้ใช้ไปแล้ว '.number_format(self::spentToday(), 2).' บาท',
                default => null,
            };
            if ($no !== null) {
                return $no;
            }

            $purchase->update([
                'status' => SourcingPurchase::ATTENTION, 'placing_at' => now(), 'prepared_total' => $total,
                'payment_method' => $seen['payment'], 'wallet_balance' => $seen['balance'], 'worker_id' => $worker->id,
                'note' => 'เครื่องกดสั่งซื้อไปแล้ว แต่ยังไม่ได้รับผล กรุณาดูรายการสั่งซื้อที่ Lazada ก่อน ห้ามสั่งซ้ำ',
            ]);

            return null;
        }));
    }

    /**
     * เครื่องทำงานสั่งซื้อเสร็จ
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function finished(SourcingJob $job, array $data): array
    {
        $purchase = $this->purchase($job);
        if (! $purchase) {
            return ['skipped' => 'removed'];
        }
        $total = is_numeric($data['total'] ?? null) ? round((float) $data['total'], 2) : null;
        $balance = is_numeric($data['balance'] ?? null) ? round((float) $data['balance'], 2) : null;

        if ($purchase->placing_at === null) {
            if ($total === null || $total <= 0) {
                throw new SourcingException('เครื่องอ่านยอดสั่งซื้อไม่ได้');
            }
            $payment = array_key_exists((string) ($data['payment'] ?? ''), self::PAYMENTS) ? $data['payment'] : self::WALLET;
            $purchase->update(['prepared_at' => now(), 'prepared_total' => $total, 'payment_method' => $payment, 'wallet_balance' => $balance,
                'worker_id' => $job->worker_id, 'buy_tries' => 0]);
            $problem = $this->blocker($purchase);
            $this->tell($purchase, $problem ? 'เตรียมสั่งซื้อแล้วแต่ยังจ่ายไม่ได้' : 'รออนุมัติจ่ายที่ Lazada',
                $problem ?? 'ยอด '.number_format($total, 2).' บาท ตรวจของ จำนวน และที่อยู่แล้ว กดอนุมัติให้เครื่องจ่ายได้เลย');

            return ['prepared' => $total];
        }

        $orderNo = trim((string) ($data['order_no'] ?? ''));
        if (! ($data['paid'] ?? false) || ! preg_match('/^\d{8,25}$/', $orderNo)) {
            $this->unsure($purchase, match (true) {
                (bool) ($data['paid'] ?? false) => 'จ่ายเงินแล้วแต่อ่านเลขคำสั่งซื้อไม่ได้ กรุณาเปิดรายการสั่งซื้อที่ Lazada แล้วใส่เลขที่นี่',
                (bool) ($data['needs_person'] ?? false) => 'กดสั่งแล้ว รอคนยืนยันรหัสจ่ายเงิน หน้านั้นเปิดค้างไว้ที่เครื่อง Chrome กรุณายืนยันแล้วใส่เลขคำสั่งซื้อที่นี่ ห้ามสั่งซ้ำ',
                default => 'กดสั่งแล้วแต่ยังไม่เห็นว่าจ่ายสำเร็จ กรุณาดูที่ Lazada ก่อน ห้ามสั่งซ้ำ',
            });

            return ['placed' => true, 'paid' => (bool) ($data['paid'] ?? false)];
        }

        try {
            app(SourcingPurchases::class)->markOrdered($purchase, $orderNo, $purchase->prepared_total, $purchase->approved_by);
        } catch (ValidationException $e) {
            $this->unsure($purchase, 'เครื่องสั่งซื้อแล้ว ได้เลข '.$orderNo.' แต่บันทึกไม่ได้: '.collect($e->errors())->flatten()->first());
        }

        return ['placed' => true, 'order_no' => $orderNo];
    }

    /** เครื่องทำไม่สำเร็จ */
    public function failed(SourcingJob $job, string $code, ?string $message): void
    {
        $purchase = $this->purchase($job);
        if (! $purchase || $purchase->external_order_no) {
            return;
        }
        if ($purchase->placing_at) {
            $this->unsure($purchase, 'เครื่องกดสั่งซื้อไปแล้วแต่หลุดกลางทาง กรุณาดูรายการสั่งซื้อที่ Lazada ก่อน ห้ามสั่งซ้ำ');

            return;
        }
        $tries = $purchase->buy_tries + 1;
        // อนุมัติไว้กับยอดเดิม ถ้าไม่ผ่านต้องเตรียมและอนุมัติใหม่ · หลุดชั่วคราวยังใช้การอนุมัติเดิมได้
        $stop = ! in_array($code, self::TEMPORARY, true) || $tries >= self::MAX_TRIES;
        $purchase->update(['buy_tries' => $tries] + ($stop ? [
            'buy_note' => mb_substr($message ?: 'เครื่องสั่งซื้อไม่สำเร็จ', 0, 300),
        ] + self::UNPREPARED : []));
        if ($stop) {
            $this->tell($purchase, 'เครื่องสั่งซื้อที่ Lazada ไม่สำเร็จ', (string) $purchase->buy_note);
        }
    }

    /**
     * แอดมินอนุมัติให้จ่ายตามยอดที่เตรียมไว้
     *
     * @throws ValidationException
     */
    public function approve(SourcingPurchase $purchase, int $adminId): void
    {
        if ($problem = $this->blocker($purchase)) {
            throw ValidationException::withMessages(['purchase' => $problem]);
        }
        $done = SourcingPurchase::whereKey($purchase->id)->where('status', SourcingPurchase::WAITING)->whereNull('placing_at')
            ->whereNull('external_order_no')->whereNull('approved_at')->whereNotNull('prepared_at')
            ->update(['approved_at' => now(), 'approved_by' => $adminId]);
        if ($done !== 1) {
            throw ValidationException::withMessages(['purchase' => 'รายการนี้เปลี่ยนสถานะไปแล้ว กรุณารีเฟรชหน้า']);
        }
        $this->plan();
    }

    /** ให้เครื่องเตรียมใหม่ (แก้ปัญหาแล้ว เช่น เติมวอลเลต หรือเครื่องที่เตรียมไว้ออฟไลน์นาน) */
    public function retry(SourcingPurchase $purchase): void
    {
        SourcingJob::where('type', SourcingJob::ORDER)->where('status', 'queued')->where('query_key', 'buy:'.$purchase->id)->delete();
        SourcingPurchase::whereKey($purchase->id)->whereNull('placing_at')->whereNull('external_order_no')
            ->update(['buy_note' => null, 'buy_tries' => 0] + self::UNPREPARED);
        $this->plan();
    }

    /** เหตุที่ยังอนุมัติจ่ายไม่ได้ (null = อนุมัติได้) */
    public function blocker(SourcingPurchase $purchase): ?string
    {
        $total = (float) $purchase->prepared_total;
        // อนุมัติคือการยืนยันยอดนี้ จึงเทียบเพดานต่อออเดอร์และทุน ไม่ใช่ยอดที่อนุมัติไว้ก่อน
        $limit = $this->ceiling($purchase);

        return match (true) {
            SourcingSettings::get('buy_mode') === self::OFF => 'ปิดการสั่งซื้ออัตโนมัติไว้',
            $purchase->prepared_at === null => 'เครื่องยังเตรียมคำสั่งซื้อไม่เสร็จ',
            $purchase->worker_id && ! SourcingWorker::serving()->whereKey($purchase->worker_id)->exists() => 'เครื่องที่เตรียมไว้ไม่รับงานแล้ว กรุณากดให้เครื่องเตรียมใหม่',
            $total > $limit => 'ยอด '.number_format($total, 2).' บาท เกินเพดาน '.number_format($limit, 2).' บาทของรายการนี้',
            default => self::shortOf($purchase->payment_method, (float) $purchase->wallet_balance, $total),
        } ?? match (true) {
            self::spentToday() + $total > SourcingSettings::get('buy_max_day') => 'เกินเพดานต่อวัน วันนี้ใช้ไปแล้ว '.number_format(self::spentToday(), 2).' บาท',
            default => null,
        };
    }

    /** เงินในวอลเลตไม่พอ (null = พอ หรือวิธีจ่ายนี้ Lazada ไม่บอกยอดคงเหลือ) */
    private static function shortOf(?string $payment, ?float $balance, float $total): ?string
    {
        return ($payment ?? self::WALLET) === self::WALLET && (float) $balance < $total
            ? 'เงินในวอลเลต Lazada ไม่พอ มี '.number_format((float) $balance, 2).' บาท ต้องใช้ '.number_format($total, 2).' บาท' : null;
    }

    /** เงินที่เครื่องกดจ่ายวันนี้ (นับรายการที่ยังไม่รู้ผลด้วย) */
    public static function spentToday(): float
    {
        return (float) SourcingPurchase::where('placing_at', '>=', SourcingPlanner::today())->sum('prepared_total');
    }

    /** เคยสั่งสำเร็จจริงแล้วไหม — ก่อนนั้นห้ามเปิดโหมดจ่ายเองโดยไม่ถาม */
    public static function proven(): bool
    {
        return SourcingPurchase::whereNotNull('placing_at')->whereNotNull('external_order_no')
            ->whereIn('status', [SourcingPurchase::ORDERED, SourcingPurchase::SHIPPED])->exists();
    }

    public static function machineReady(): bool
    {
        return self::readyMachines()->isNotEmpty();
    }

    /** @return Collection<int, SourcingWorker> เครื่องที่สั่งซื้อและเช็กพัสดุได้ตอนนี้ */
    public static function readyMachines(): Collection
    {
        return SourcingWorker::ready()->orderBy('id')->get()->filter(fn (SourcingWorker $w) => $w->canBuy())->values();
    }

    /** อนุมัติแล้ว แต่ต้องรอเครื่องที่เตรียมไว้กลับมา (เครื่องที่กำลังทำงานสั่งซื้ออยู่จะเงียบไปหลายนาที ไม่นับว่าหาย) */
    public function waitsForMachine(SourcingPurchase $purchase): bool
    {
        return $purchase->approved_at !== null && $purchase->placing_at === null && $purchase->worker_id !== null
            && ! self::readyMachines()->contains('id', $purchase->worker_id)
            && ! SourcingJob::where('type', SourcingJob::ORDER)->where('worker_id', $purchase->worker_id)->whereIn('status', ['leased', 'processing'])->exists();
    }

    /** ยอดสูงสุดของรายการนี้: เพดานต่อออเดอร์ และทุนตอนขายบวกส่วนที่ยอมรับ */
    private function ceiling(SourcingPurchase $purchase): float
    {
        return round(min(SourcingSettings::get('buy_max_order'),
            $purchase->expected_cost * $purchase->quantity * (1 + SourcingSettings::get('cost_tolerance_percent') / 100)), 2);
    }

    /** อนุมัติแล้ว = ห้ามเกินยอดที่คนเห็นตอนกดอนุมัติ */
    private function limitFor(SourcingPurchase $purchase): float
    {
        return $purchase->approved_at ? min($this->ceiling($purchase), (float) $purchase->prepared_total) : $this->ceiling($purchase);
    }

    private function purchase(SourcingJob $job): ?SourcingPurchase
    {
        return SourcingPurchase::with('order')->find($job->payload['purchase_id'] ?? 0);
    }

    private function unsure(SourcingPurchase $purchase, string $note): void
    {
        SourcingPurchase::whereKey($purchase->id)->whereNull('external_order_no')
            ->update(['status' => SourcingPurchase::ATTENTION, 'note' => mb_substr($note, 0, 300)]);
        $this->tell($purchase, 'ต้องตรวจคำสั่งซื้อที่ Lazada ด่วน', $note);
    }

    private function tell(SourcingPurchase $purchase, string $title, string $text): void
    {
        app(RiderNotificationService::class)->notifyAdmins($title, 'ออเดอร์ '.($purchase->order?->order_number ?? '#'.$purchase->order_id).': '.$text,
            ['order_id' => $purchase->order_id], route('admin.lazada-hub.sourcing.purchases'), 'sourcing_alert');
    }
}
