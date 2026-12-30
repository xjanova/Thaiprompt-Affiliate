<?php

namespace App\Services\Marketplace;

use App\Jobs\ScanLazadaDealsJob;
use App\Models\Sourcing\SourcingJob;
use App\Models\Sourcing\SourcingWorker;
use App\Services\Sourcing\SourcingQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * ⚡ ของลดราคาที่ Chrome ค้นเจอจาก Lazada — วัตถุดิบของ Flash Deals หน้าแรก
 *
 * เซิร์ฟเวอร์อ่านหน้ารายการ Lazada เองไม่ได้ (เจอหน้ายืนยันตัวตนทุกครั้ง และเราไม่แก้หรือหลบหน้านั้น)
 * จึงฝากคำค้นไว้ในคิวเดียวกับการหาสินค้าเข้าร้าน: เว้นจังหวะเปิดหน้าเหมือนกัน และเครื่องพักเองเมื่อถูกขอยืนยันตัวตน
 *
 * ผลค้นเก็บไว้กับงาน (sourcing_jobs.result.deals) ส่วน lazada:scan-deals เป็นคนตรวจราคาจริงกับฟีดแล้วเอาขึ้นหน้าแรก
 */
class LazadaDealFinds
{
    /** ราคาก่อนลดมีเฉพาะบนหน้ารายการ ใช้ผลค้นเก่าได้ไม่เกินนี้ (ราคาขายตรวจกับฟีดใหม่ทุกรอบ) */
    public const USABLE_HOURS = 30;

    /** แอดมินรอผลค้นอยู่ ค้นครบแล้วให้เอาขึ้นหน้าแรกทันที */
    public const WAIT_KEY = 'lazada:scan-deals:waiting';

    /**
     * ทุกคำถูกค้นครบภายในกี่รอบของ cron (รอบละ 3 ชม. = ราว 21 ชม.) ให้เสร็จก่อนผลเก่าหมดอายุ
     * 21 คำ = รอบละ 3 หน้า วันละราว 24 หน้า
     */
    private const ROUNDS = 7;

    /** คำเดิมไม่ค้นซ้ำถี่กว่านี้ */
    private const REST_HOURS = 9;

    /** แอดมินกดเอง: คำที่เพิ่งค้นได้ผลไม่ต้องค้นใหม่ */
    private const MANUAL_REST_HOURS = 3;

    public function __construct(private readonly SourcingQueue $queue) {}

    /**
     * ฝากคำค้นที่ถึงรอบให้ Chrome — คืนจำนวนหน้าที่เพิ่งฝาก
     *
     * @param  array<int,array{keyword:string,category:?string}>  $seeds
     * @param  bool  $now  แอดมินรออยู่: ค้นทุกคำที่ผลไม่ใหม่พอในคราวเดียว
     */
    public function ask(array $seeds, int $pages, bool $now = false): int
    {
        $units = $this->units($seeds, $pages);
        $jobs = $this->searches()->whereIn('query_key', array_keys($units))->orderBy('id')
            ->get(['id', 'query_key', 'status', 'created_at', 'finished_at'])->groupBy('query_key');
        $rest = now()->subHours($now ? self::MANUAL_REST_HOURS : self::REST_HOURS);

        $due = [];
        foreach ($units as $key => $unit) {
            $last = $jobs->get($key)?->last();
            $fresh = $last && ($now ? $last->status === 'done' : true) && $last->created_at->gt($rest);
            if (! $last?->isOpen() && ! $fresh) {
                $due[$key] = $last?->created_at?->timestamp ?? 0;
            }
        }
        asort($due);

        // ยังไม่มีผลให้ใช้เลย (เพิ่งเริ่มหรือเครื่องปิดไปนาน) = ค้นทุกคำ ไม่ต้องรอเป็นวัน
        $all = $now || ! $jobs->flatten()->contains(fn (SourcingJob $job) => $job->isOpen() || ($job->status === 'done' && $job->finished_at?->gt(now()->subHours(self::USABLE_HOURS))));
        $due = array_slice(array_keys($due), 0, $all ? null : (int) ceil(count($units) / self::ROUNDS));

        foreach ($due as $key) {
            $this->queue->push('lazada', SourcingJob::SEARCH, SourcingJob::ORIGIN_DEAL,
                ['keyword' => $units[$key]['keyword'], 'page' => $units[$key]['page']], SourcingJob::PRIORITY_PICK, ['query_key' => $key]);
        }

        return count($due);
    }

    /**
     * Chrome ค้นเสร็จ — เก็บเฉพาะของที่ซื้อได้และมีราคาก่อนลด (ไม่กรองเกณฑ์ตรงนี้ แอดมินแก้เกณฑ์แล้วจะได้มีผลกับผลค้นที่มีอยู่)
     *
     * @param  array<string, mixed>  $data
     * @return array{seen: int, picked: int, deals: array<int, array<string, mixed>>}
     */
    public function keep(SourcingJob $job, array $data): array
    {
        $rows = app(LazadaDealScanner::class)->rows($data);
        $deals = array_values(array_filter($rows, fn (array $row) => $row['in_stock'] && $row['original_price'] !== null));

        // ผลเก่าของคำเดียวกันไม่ใช้แล้ว · ค้นรอบนี้ไม่ได้อะไรเลย (Lazada สะดุด) ให้ใช้ผลเก่าต่อจนหมดอายุ
        if ($deals !== []) {
            $this->searches()->where('query_key', $job->query_key)->where('id', '<', $job->id)
                ->whereNotIn('status', SourcingJob::OPEN)->delete();
        }

        return ['seen' => count($rows), 'picked' => count($deals), 'deals' => $deals];
    }

    /**
     * งานค้นดีลจบไปหนึ่งงาน — ถ้าแอดมินรออยู่และค้นครบแล้ว เอาขึ้นหน้าแรกเลย
     */
    public function settled(): void
    {
        if (Cache::has(self::WAIT_KEY) && $this->waiting() === 0 && Cache::pull(self::WAIT_KEY)) {
            ScanLazadaDealsJob::dispatch();
        }
    }

    /**
     * ผลค้นที่ยังใช้ได้ของคำค้นที่ตั้งไว้ตอนนี้
     *
     * @param  array<int,array{keyword:string,category:?string}>  $seeds
     * @return array{searched: int, seen: int, rows: array<string, array<string, mixed>>} rows: เลขสินค้า → แถว (ชิ้นเดียวกันจากหลายคำค้น ใช้คำแรก)
     */
    public function recent(array $seeds, int $pages): array
    {
        $units = $this->units($seeds, $pages);
        $jobs = $this->searches()->whereIn('query_key', array_keys($units))->where('status', 'done')
            ->where('finished_at', '>', now()->subHours(self::USABLE_HOURS))->orderBy('id')->get(['id', 'query_key', 'result'])
            // ผลล่าสุดที่มีของ ถ้าไม่มีเลยใช้ผลล่าสุด
            ->groupBy('query_key')->map(fn ($same) => $same->last(fn (SourcingJob $job) => ! empty($job->result['deals'])) ?? $same->last());

        $out = ['searched' => $jobs->count(), 'seen' => 0, 'rows' => []];
        foreach ($units as $key => $unit) {
            $result = $jobs->get($key)?->result ?? [];
            $out['seen'] += (int) ($result['seen'] ?? 0);
            foreach ((array) ($result['deals'] ?? []) as $row) {
                $out['rows']['i'.$row['item_id']] ??= $row + ['category_slug' => $unit['category'], 'seed_index' => $unit['seed']];
            }
        }

        return $out;
    }

    /** งานค้นดีลที่ยังไม่จบ */
    public function waiting(): int
    {
        return $this->searches()->whereIn('status', SourcingJob::OPEN)->count();
    }

    /**
     * ทำไมยังไม่มีผลค้นให้ใช้ — บอกแอดมินว่าติดที่ไหนและต้องทำอะไร
     */
    public function whyNothing(): string
    {
        $workers = SourcingWorker::serving()->get();
        if ($workers->isEmpty()) {
            return 'ยังไม่มีเครื่อง Chrome เชื่อมกับเว็บ จึงไม่มีใครอ่านหน้า Lazada ให้ เชื่อมเครื่องได้ที่เมนู "หาสินค้าเข้าร้านทางการ"';
        }

        $online = $workers->filter(fn (SourcingWorker $worker) => $worker->isOnline());
        if ($online->isEmpty()) {
            return 'เครื่อง Chrome ที่อ่านหน้า Lazada ไม่ได้เปิดอยู่ ('.$workers->pluck('name')->implode(', ').') เปิด Chrome บนเครื่องนั้นแล้วระบบจะค้นต่อเอง';
        }
        if ($online->every(fn (SourcingWorker $worker) => $worker->captcha)) {
            return 'Lazada ขอให้ยืนยันตัวตนที่เครื่อง '.$online->pluck('name')->implode(', ').' เครื่องพักแล้วจะลองใหม่เอง ถ้าอยากให้ทำต่อทันที เปิด Chrome บนเครื่องนั้นแล้วยืนยันให้ผ่าน';
        }
        if (($left = $this->waiting()) > 0) {
            return "กำลังรอ Chrome ค้น Lazada อีก {$left} หน้า เสร็จแล้วรอบถัดไปจะเอาขึ้นหน้าแรกเอง";
        }

        $failed = $this->searches()->where('status', 'failed')->latest('id')->first();

        return 'Chrome ยังค้น Lazada ไม่สำเร็จ'.($failed ? ' ('.($failed->error_message ?: $failed->error_code).')' : '').' รอบถัดไปจะลองใหม่เอง';
    }

    /** cron ทำให้ Chrome เปิดหน้าค้น Lazada วันละไม่เกินกี่หน้า (cron ทุก 3 ชม. = 8 รอบ) */
    public static function pagesPerDay(int $seeds, int $pages): int
    {
        $units = $seeds * $pages;

        return min((int) ceil($units / self::ROUNDS) * 8, $units * (int) ceil(24 / self::REST_HOURS));
    }

    /**
     * คำค้น × หน้า ตามลำดับที่ตั้งไว้
     *
     * @param  array<int,array{keyword:string,category:?string}>  $seeds
     * @return array<string,array{keyword:string,page:int,category:?string,seed:int}>
     */
    private function units(array $seeds, int $pages): array
    {
        $units = [];
        foreach (array_values($seeds) as $index => $seed) {
            for ($page = 1; $page <= $pages; $page++) {
                $units['deal:'.md5(mb_strtolower($seed['keyword'])).':'.$page] ??= ['keyword' => $seed['keyword'], 'page' => $page, 'category' => $seed['category'], 'seed' => $index];
            }
        }

        return $units;
    }

    private function searches(): Builder
    {
        return SourcingJob::where('origin', SourcingJob::ORIGIN_DEAL)->where('type', SourcingJob::SEARCH);
    }
}
