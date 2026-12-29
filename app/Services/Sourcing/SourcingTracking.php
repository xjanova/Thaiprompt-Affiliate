<?php

namespace App\Services\Sourcing;

use App\Models\Order;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingPurchase;
use App\Models\Sourcing\SourcingWorker;
use App\Services\RiderNotificationService;
use App\Support\Carriers;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * เช็กของที่สั่งไปแล้วที่ Lazada: ถูกยกเลิกไหม ได้เลขพัสดุหรือยัง ขนส่งเจ้าไหน ถึงไหนแล้ว
 *
 * ได้เลขพัสดุ = บันทึกและแจ้งส่งให้ลูกค้าเอง · อะไรที่ไม่ชัด (หลายกล่อง ไม่รู้ขนส่ง) ให้คนกรอก ไม่เดา
 * คำสั่งซื้อเปิดดูได้เฉพาะบัญชีที่สั่ง จึงให้เครื่องที่สั่งเป็นคนเช็ก
 */
class SourcingTracking
{
    /** เปิดดูไม่เกินกี่คำสั่งซื้อต่อรอบ 10 นาที */
    private const PER_RUN = 5;

    private const WAITING_HOURS = 3;

    private const MOVING_HOURS = 12;

    /** เลิกตามเมื่อผ่านไปนานเกินนี้ */
    private const MAX_DAYS = 45;

    public function __construct(private readonly SourcingQueue $queue) {}

    /** เช็กตามรอบ คืนจำนวนที่ส่งให้เครื่อง */
    public function plan(): int
    {
        $ready = SourcingBuyer::readyMachines()->modelKeys();
        if ($ready === []) {
            return 0;
        }
        $due = SourcingPurchase::whereIn('status', [SourcingPurchase::ORDERED, SourcingPurchase::SHIPPED])
            ->where('platform', 'lazada')->whereRaw("external_order_no REGEXP '^[0-9]{8,25}$'")->whereNull('parcel_delivered_at')
            ->whereBetween('ordered_at', [now()->subDays(self::MAX_DAYS), now()->subHour()])
            // เครื่องที่สั่งยังรับงานอยู่แต่ตอนนี้ไม่พร้อม = รอเครื่องนั้น ไม่ให้กินโควตาของรายการอื่น
            ->where(fn ($q) => $q->whereNull('worker_id')->orWhereNotIn('worker_id', SourcingWorker::serving()->whereKeyNot($ready)->select('id')))
            ->where(fn ($q) => $q->whereNull('tracking_checked_at')
                ->orWhere('tracking_checked_at', '<', now()->subHours(self::MOVING_HOURS))
                ->orWhere(fn ($w) => $w->where('status', SourcingPurchase::ORDERED)->where('tracking_checked_at', '<', now()->subHours(self::WAITING_HOURS))))
            ->orderBy('tracking_checked_at')->orderBy('id')->limit(50)->get()->unique('external_order_no')->take(self::PER_RUN);
        $due->each(fn (SourcingPurchase $p) => $this->ask($p, SourcingJob::PRIORITY_SOON));

        return $due->count();
    }

    /** แอดมินกดเช็กตอนนี้ */
    public function check(SourcingPurchase $purchase): void
    {
        if (! $purchase->canTrack()) {
            throw ValidationException::withMessages(['purchase' => 'รายการนี้ยังไม่มีเลขคำสั่งซื้อของ Lazada ที่ใช้เช็กได้']);
        }
        $this->ask($purchase, SourcingJob::PRIORITY_MANUAL);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function finished(SourcingJob $job, array $data): array
    {
        $items = $this->rows($data['items'] ?? null);
        if ($items->isEmpty()) {
            throw new SourcingException('อ่านคำสั่งซื้อที่ Lazada ไม่ได้');
        }
        $parcels = $this->rows($data['parcels'] ?? null)->map(fn (array $p) => [
            'carrier' => mb_substr(trim((string) ($p['provider'] ?? '')), 0, 100),
            'number' => preg_match('/^[A-Za-z0-9-]{6,60}$/', (string) ($p['number'] ?? '')) ? (string) $p['number'] : '',
            'status' => mb_substr(trim((string) ($p['status'] ?? '')), 0, 100),
            'event' => mb_substr(trim(((string) ($p['event'] ?? '')).' '.((string) ($p['event_at'] ?? ''))), 0, 200),
            'delivered' => ($p['delivered'] ?? false) === true,
        ])->values();

        $purchases = $this->purchases($job);
        foreach ($purchases as $purchase) {
            $this->apply($purchase, $items, $parcels, $purchases->count() === 1, $job->worker_id);
        }

        return ['orders' => $purchases->count(), 'parcels' => $parcels->count()];
    }

    /** เปิดดูไม่ได้ เว้นไปรอบหน้า */
    public function failed(SourcingJob $job, ?string $message): void
    {
        foreach ($this->purchases($job) as $purchase) {
            $purchase->update(['tracking_checked_at' => now(), 'tracking_note' => mb_substr('เช็กที่ Lazada ไม่สำเร็จ: '.$message, 0, 300)]);
        }
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  Collection<int, array<string, mixed>>  $parcels
     * @param  bool  $alone  คำสั่งซื้อนี้มีของเราบรรทัดเดียว ทุกกล่องจึงเป็นของบรรทัดนี้
     */
    private function apply(SourcingPurchase $purchase, Collection $items, Collection $parcels, bool $alone, ?int $workerId): void
    {
        $purchase->update(['tracking_checked_at' => now()]);
        $mine = $items->filter(fn (array $i) => (string) ($i['item_id'] ?? '') === (string) $purchase->item_id
            && (blank($purchase->sku_id) || blank($i['sku_id'] ?? null) || (string) $i['sku_id'] === (string) $purchase->sku_id));
        if ($mine->isEmpty()) {
            $this->note($purchase, null, 'คำสั่งซื้อเลขนี้ไม่มีสินค้าที่ลูกค้าซื้อ กรุณาตรวจเลขคำสั่งซื้อ');

            return;
        }
        // เปิดเจอจากบัญชีของเครื่องนี้ รอบหน้าให้เครื่องนี้เช็กต่อ
        $purchase->update(['worker_id' => $workerId]);
        if ($mine->every(fn (array $i) => preg_match('/cancel|ยกเลิก/iu', (string) ($i['status'] ?? '')) === 1)) {
            $this->cancelled($purchase);

            return;
        }

        $numbered = $parcels->filter(fn (array $p) => $p['number'] !== '')->values();
        $list = $numbered->map(fn (array $p) => trim($p['carrier'].' '.$p['number']))->implode(', ');
        if ($numbered->isEmpty()) {
            $this->note($purchase, 'ร้านยังไม่ส่งของ', $parcels->first()['event'] ?? null);

            return;
        }
        if (! $alone && $parcels->count() > 1) {
            $this->note($purchase, 'แยกส่งหลายกล่อง', 'คำสั่งซื้อนี้มีหลายกล่อง กรุณาเลือกเลขของสินค้านี้เอง: '.$list);

            return;
        }

        $parcel = $numbered->first(fn (array $p) => $p['number'] === $purchase->tracking_number) ?? $numbered->first();
        $note = $numbered->count() > 1 ? 'แยกส่ง '.$numbered->count().' กล่อง: '.$list : $parcel['event'];
        if ($parcel['carrier'] === '') {
            $note = 'ได้เลข '.$parcel['number'].' แต่ Lazada ไม่บอกบริษัทขนส่ง กรุณากรอกเอง';
        } elseif ($purchase->status === SourcingPurchase::ORDERED) {
            try {
                app(SourcingPurchases::class)->markShipped($purchase, $parcel['number'], $parcel['carrier'], null);
            } catch (ValidationException) {
                return; // แอดมินเพิ่งจัดการรายการนี้พอดี
            }
        } elseif ($purchase->tracking_number !== $parcel['number']) {
            $note = 'ที่ Lazada เป็น '.$list.' ไม่ตรงกับเลขที่บันทึกไว้ กรุณาตรวจ';
        } else {
            $this->fixCarrier($purchase, $parcel['carrier']);
        }
        $this->note($purchase, $parcel['status'] ?: null, $note, $parcels->every(fn (array $p) => $p['delivered']));
    }

    private function cancelled(SourcingPurchase $purchase): void
    {
        $text = 'Lazada แสดงว่าคำสั่งซื้อนี้ถูกยกเลิกแล้ว กรุณาตรวจเงินคืน แล้วสั่งใหม่หรือคืนเงินลูกค้า';
        $isNew = SourcingPurchase::whereKey($purchase->id)->where(fn ($q) => $q->whereNull('tracking_status')->orWhere('tracking_status', '!=', 'ยกเลิก'))
            ->update(['tracking_status' => 'ยกเลิก', 'tracking_note' => null]) === 1;
        // ส่งให้ลูกค้าไปแล้วไม่ย้อนสถานะเอง ให้คนดู
        SourcingPurchase::whereKey($purchase->id)->where('status', SourcingPurchase::ORDERED)->update(['status' => SourcingPurchase::ATTENTION, 'note' => $text]);
        if ($isNew) {
            app(RiderNotificationService::class)->notifyAdmins('คำสั่งซื้อที่ Lazada ถูกยกเลิก',
                'ออเดอร์ '.($purchase->order?->order_number ?? '#'.$purchase->order_id).': '.$text,
                ['order_id' => $purchase->order_id], route('admin.lazada-hub.sourcing.purchases'), 'sourcing_alert');
        }
    }

    /** เลขเดียวกันแต่ตอนกรอกมือใส่ชื่อขนส่งผิดเจ้า: แก้ทั้งรายการนี้และออเดอร์ของลูกค้า ลิงก์ติดตามจะได้ถูกเจ้า */
    private function fixCarrier(SourcingPurchase $purchase, string $carrier): void
    {
        if (Carriers::code($carrier) === null || Carriers::code($carrier) === Carriers::code($purchase->carrier)) {
            return;
        }
        $purchase->update(['carrier' => $carrier]);
        $provider = Carriers::provider($carrier);
        Order::whereKey($purchase->order_id)->where('tracking_number', $purchase->tracking_number)
            ->update(['shipping_provider' => $provider?->name ?? $carrier, 'shipping_provider_id' => $provider?->id]);
    }

    private function note(SourcingPurchase $purchase, ?string $status, ?string $note, bool $delivered = false): void
    {
        SourcingPurchase::whereKey($purchase->id)->update([
            'tracking_status' => $status, 'tracking_note' => blank($note) ? null : mb_substr($note, 0, 300),
        ] + ($delivered ? ['parcel_delivered_at' => now()] : []));
    }

    private function ask(SourcingPurchase $purchase, int $priority): void
    {
        $key = 'track:'.$purchase->external_order_no;
        $open = SourcingJob::where('type', SourcingJob::TRACK)->where('query_key', $key)->whereIn('status', SourcingJob::OPEN);
        // เครื่องที่สั่งเลิกรับงานแล้ว = ให้เครื่องอื่นลอง เผื่อใช้บัญชีเดียวกัน
        $machine = $purchase->worker_id && SourcingWorker::serving()->whereKey($purchase->worker_id)->exists() ? $purchase->worker_id : null;
        if ((clone $open)->exists()) {
            (clone $open)->where('status', 'queued')->update(['for_worker_id' => $machine]);
            $open->where('status', 'queued')->where('priority', '>', $priority)->update(['priority' => $priority]);

            return;
        }
        $this->queue->push($purchase->platform, SourcingJob::TRACK, SourcingJob::ORIGIN_BUY,
            ['order_no' => $purchase->external_order_no], $priority, ['query_key' => $key, 'for_worker_id' => $machine]);
    }

    /** @return Collection<int, SourcingPurchase> */
    private function purchases(SourcingJob $job): Collection
    {
        return SourcingPurchase::with('order')->where('platform', $job->platform)->where('external_order_no', (string) ($job->payload['order_no'] ?? '-'))
            ->whereIn('status', [SourcingPurchase::ORDERED, SourcingPurchase::SHIPPED])->get();
    }

    /** @return Collection<int, array<string, mixed>> */
    private function rows(mixed $rows): Collection
    {
        return collect(is_array($rows) ? $rows : [])->filter(fn ($row) => is_array($row))->take(50)->values();
    }
}
