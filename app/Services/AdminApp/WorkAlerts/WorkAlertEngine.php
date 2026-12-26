<?php

namespace App\Services\AdminApp\WorkAlerts;

use App\Models\AdminWorkAlert;
use App\Models\User;
use App\Support\SafeLog;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * 🚨 ตัดสินว่างานไหนต้องเตือน เตือนซ้ำ หรือหยุดเตือน (เขียนสถานะลง admin_work_alerts — ไม่ส่งเอง)
 *
 * กติกา:
 *   - งานใหม่ = คีย์งานที่ไม่เคยเห็น · งานที่หายไปจากคิวแล้วกลับมาภายใน FORGET_MINUTES = งานเดิม (กันเตือนกระพริบ)
 *   - รอบแรกของชนิดงาน = จำของที่ค้างอยู่ไว้เฉย ๆ ไม่เตือนย้อนหลังทั้งกอง
 *   - ระดับ alarm: ยังไม่มีใครกดจัดการและงานยังอยู่ → เตือนซ้ำทุก REPEAT_MINUTES จนครบ MAX_RINGS ครั้ง
 *   - กดจัดการ = หยุดทุกเครื่อง · ผ่านไป REMIND_MINUTES งานเดิมยังอยู่ → แจ้งธรรมดาอีกครั้งเดียว
 *   - งานของรอบนั้นหมดจากคิว = ปิดรอบ และบอกทุกเครื่องให้เก็บแจ้งเตือน
 *
 * ทุกเมธอดคืน "สิ่งที่ต้องส่ง" ให้ WorkAlertPusher — ส่งนอก transaction เพื่อไม่ถือ lock ระหว่างรอเครือข่าย
 *
 * @phpstan-type Event array{kind: string, type: string, level: string, uid: string, ring: int, title: string, body: string, route: string, count: int, by: string|null, except_token_id: int|null}
 */
class WorkAlertEngine
{
    public const MAX_RINGS = 3;

    /** ห่างจากครั้งก่อนอย่างน้อยเท่านี้จึงดังซ้ำ (คำสั่งวิ่งทุก 2 นาที → ดังจริงราวทุก 6 นาที) */
    public const REPEAT_MINUTES = 5;

    /** งานใหม่เข้ามาระหว่างที่รอบก่อนยังไม่มีคนรับ: รอเท่ากับช่วงดังซ้ำ · รับไปแล้ว/จบแล้ว: ดังได้ในรอบถัดไปเลย */
    public const ALARM_GAP_SECONDS = 70;

    /** แจ้งธรรมดา: ชนิดเดียวกันห่างกันอย่างน้อย */
    public const NOTICE_COOLDOWN_MINUTES = 15;

    /** กดจัดการแล้วแต่งานยังค้างอยู่นานเท่านี้ → เตือนเบา ๆ หนึ่งครั้ง */
    public const REMIND_MINUTES = 15;

    /** งานหายจากคิวเกินนี้แล้วกลับมา = นับเป็นงานใหม่ */
    public const FORGET_MINUTES = 30;

    /** แอปดังย้อนหลังให้เฉพาะการเตือนที่ใหม่กว่านี้ */
    public const FRESH_MINUTES = 10;

    public function __construct(private readonly WorkAlertCatalog $catalog) {}

    /**
     * ตรวจทุกชนิดงาน (เรียกจาก admin-app:push-alerts ทุก 2 นาที)
     *
     * @return array<int, Event>
     */
    public function tick(?CarbonInterface $now = null, bool $dry = false): array
    {
        $now ??= now();
        $events = [];

        foreach (array_keys(WorkAlertCatalog::TYPES) as $type) {
            try {
                $box = $this->catalog->read($type, $now);
            } catch (\Throwable $e) {
                // อ่านคิวนี้ไม่ได้ → คงสถานะเดิมไว้ (กันเตือนหลอกตอนกลับมาอ่านได้) คิวอื่นไปต่อ
                Log::warning('admin-app:push-alerts: อ่านคิวไม่ได้ — ข้ามคิวนี้', [
                    'type' => $type, 'error' => SafeLog::exceptionMessage($e),
                ]);

                continue;
            }

            array_push($events, ...$this->advance($type, $box, $now, $dry));
        }

        return $events;
    }

    /**
     * แอดมินกด "จัดการ" → หยุดเสียงและหยุดเตือนซ้ำทุกเครื่อง
     *
     * @return array{state: string, by: string|null, events: array<int, Event>} state: claimed | already | gone
     */
    public function claim(string $type, ?string $uid, User $admin, ?int $exceptTokenId = null): array
    {
        return DB::transaction(function () use ($type, $uid, $admin, $exceptTokenId) {
            $row = AdminWorkAlert::query()->where('type', $type)->lockForUpdate()->first();

            if (! $row || ! $row->isActive() || ($uid !== null && $row->alert_uid !== $uid)) {
                return ['state' => 'gone', 'by' => null, 'events' => []];
            }

            if ($row->claimed_at !== null) {
                return ['state' => 'already', 'by' => $row->claimer?->name, 'events' => []];
            }

            $row->forceFill(['claimed_by' => $admin->id, 'claimed_at' => now()])->save();

            return ['state' => 'claimed', 'by' => $admin->name, 'events' => [
                $this->event('claimed', $row, by: $admin->name, exceptTokenId: $exceptTokenId),
            ]];
        });
    }

    /**
     * แอดมินเพิ่งทำรายการ (เว็บหรือแอป) → งานที่กำลังเตือนลดลง = มีคนจัดการแล้ว ไม่ต้องรอรอบ 2 นาที
     *
     * @return array<int, Event>
     */
    public function settleAfterAdminAction(User $admin, ?CarbonInterface $now = null): array
    {
        $types = AdminWorkAlert::query()->active()
            ->where('level', WorkAlertCatalog::LEVEL_ALARM)
            ->whereNull('claimed_at')
            ->pluck('type');

        $now ??= now();
        $events = [];

        foreach ($types as $type) {
            if (! isset(WorkAlertCatalog::TYPES[$type])) {
                continue;
            }
            $items = $this->catalog->read($type, $now)['items'];

            $event = DB::transaction(function () use ($type, $items, $admin, $now) {
                $row = AdminWorkAlert::query()->where('type', $type)->lockForUpdate()->first();
                if (! $row || ! $row->isActive() || $row->claimed_at !== null) {
                    return null;
                }

                $left = $this->remaining($row, $items);
                if (count($left) === count((array) $row->alert_items)) {
                    return null; // รายการที่แอดมินทำไม่เกี่ยวกับการเตือนนี้
                }

                $row->forceFill([
                    'claimed_by' => $admin->id,
                    'claimed_at' => $now,
                    'closed_at' => $left === [] ? $now : null,
                ])->save();

                return $this->event($left === [] ? 'handled' : 'claimed', $row, by: $admin->name);
            });

            if ($event !== null) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * ไม่มีเครื่องไหนรับแจ้งเตือน → ลืมสถานะ (เครื่องแรกที่ลงทะเบียนจะไม่โดนเตือนย้อนหลังทั้งกอง)
     */
    public function reset(): void
    {
        AdminWorkAlert::query()->delete();
    }

    /**
     * เดินสถานะของชนิดงานหนึ่งไปหนึ่งรอบ
     *
     * @param  array{items: array<string, string>, count: int, amount: float|null}  $box
     * @return array<int, Event>
     */
    private function advance(string $type, array $box, CarbonInterface $now, bool $dry): array
    {
        return DB::transaction(function () use ($type, $box, $now, $dry) {
            $level = WorkAlertCatalog::TYPES[$type]['level'];
            $row = AdminWorkAlert::query()->where('type', $type)->lockForUpdate()->first();
            $nowTs = $now->getTimestamp();
            $keys = array_keys($box['items']);

            if (! $row) {
                if (! $dry) {
                    AdminWorkAlert::query()->create([
                        'type' => $type, 'level' => $level, 'item_count' => $box['count'],
                        'known_items' => array_fill_keys($keys, $nowTs),
                    ]);
                }

                return [];
            }

            $events = [];
            $known = (array) $row->known_items;
            $fresh = array_values(array_diff($keys, array_keys($known)));

            // จำงานที่ยังอยู่ (ต่อเวลา) · ลืมงานที่หายไปนานแล้ว
            foreach (array_intersect($keys, array_keys($known)) as $key) {
                $known[$key] = $nowTs;
            }
            $known = array_filter($known, fn ($seen) => (int) $seen >= $nowTs - self::FORGET_MINUTES * 60);

            $left = $row->isActive() ? $this->remaining($row, $box['items']) : [];
            if ($row->isActive() && $left === []) {
                $row->closed_at = $now;
                $events[] = $this->event('handled', $row, by: $row->claimer?->name);
            } elseif ($row->isActive()) {
                $row->alert_items = $left; // งานที่ระบบเคลียร์เองระหว่างทาง ต้องไม่ถูกนับว่าแอดมินเพิ่งทำ
            }

            if ($fresh !== [] && $this->mayStart($row, $level, $nowTs)) {
                // ยังไม่มีใครรับรอบก่อน → รวมงานเก่าที่ยังค้างเข้ารอบใหม่ (ดังทีเดียว ไม่แยกเสียง)
                $carry = $row->isActive() && $row->claimed_at === null ? $left : [];
                $message = WorkAlertCatalog::message($type, $box, $fresh);

                $row->forceFill([
                    'alert_uid' => (string) Str::ulid(),
                    'alert_items' => array_values(array_unique([...$carry, ...$fresh])),
                    'level' => $level,
                    'title' => $message['title'],
                    'body' => $message['body'],
                    'route' => $message['route'],
                    'ring_count' => 1,
                    'started_at' => $now,
                    'last_sent_at' => $now,
                    'claimed_by' => null,
                    'claimed_at' => null,
                    'reminded_at' => null,
                    'closed_at' => null,
                ]);
                $known += array_fill_keys($fresh, $nowTs);
                $row->item_count = $box['count'];
                $events = [$this->event('alert', $row)]; // แทนที่ "จัดการแล้ว" ของรอบก่อน — แจ้งเตือนใบเดียวกัน
            } elseif ($row->isActive()) {
                $events = [...$events, ...$this->followUp($row, $box, $now)];
            }

            $row->item_count = $box['count'];
            $row->known_items = $known;
            if (! $dry) {
                $row->save();
            }

            return $events;
        });
    }

    /**
     * การเตือนที่ยังเปิดอยู่: ดังซ้ำถ้ายังไม่มีใครรับ · สะกิดเบา ๆ ถ้ารับแล้วแต่งานยังค้าง
     *
     * @param  array{items: array<string, string>, count: int, amount: float|null}  $box
     * @return array<int, Event>
     */
    private function followUp(AdminWorkAlert $row, array $box, CarbonInterface $now): array
    {
        if ($row->claimed_at === null) {
            if ($row->level !== WorkAlertCatalog::LEVEL_ALARM
                || $row->ring_count >= self::MAX_RINGS
                || $row->last_sent_at?->gt($now->copy()->subMinutes(self::REPEAT_MINUTES))) {
                return [];
            }

            $row->ring_count++;
            $row->last_sent_at = $now;
            $row->body = WorkAlertCatalog::message($row->type, $box, (array) $row->alert_items)['body'];
            $row->item_count = $box['count'];

            return [$this->event('repeat', $row)];
        }

        if ($row->reminded_at !== null || $row->claimed_at->gt($now->copy()->subMinutes(self::REMIND_MINUTES))) {
            return [];
        }

        $row->reminded_at = $now;
        $row->item_count = $box['count'];

        return [$this->event('reminder', $row, by: $row->claimer?->name)];
    }

    /**
     * เริ่มเตือนรอบใหม่ได้หรือยัง (งานใหม่ที่ยังเตือนไม่ได้จะไม่ถูกจำ → รอบถัดไปยังนับเป็นงานใหม่)
     */
    private function mayStart(AdminWorkAlert $row, string $level, int $nowTs): bool
    {
        if ($row->last_sent_at === null) {
            return true;
        }

        $wait = match (true) {
            $level !== WorkAlertCatalog::LEVEL_ALARM => self::NOTICE_COOLDOWN_MINUTES * 60,
            $row->isActive() && $row->claimed_at === null => self::REPEAT_MINUTES * 60,
            default => self::ALARM_GAP_SECONDS,
        };

        return $nowTs - $row->last_sent_at->getTimestamp() >= $wait;
    }

    /**
     * งานของการเตือนรอบนี้ที่ยังค้างอยู่
     *
     * @param  array<string, string>  $items
     * @return array<int, string>
     */
    private function remaining(AdminWorkAlert $row, array $items): array
    {
        return array_values(array_filter((array) $row->alert_items, fn ($key) => isset($items[$key])));
    }

    /**
     * @return Event
     */
    private function event(string $kind, AdminWorkAlert $row, ?string $by = null, ?int $exceptTokenId = null): array
    {
        return [
            'kind' => $kind,
            'type' => $row->type,
            'level' => $row->level,
            'uid' => (string) $row->alert_uid,
            'ring' => (int) $row->ring_count,
            'title' => (string) $row->title,
            'body' => (string) $row->body,
            'route' => (string) $row->route,
            'count' => (int) $row->item_count,
            'by' => $by,
            'except_token_id' => $exceptTokenId,
        ];
    }
}
