<?php

namespace App\Services\Fortune;

use App\Models\FortuneCelticQuestion;
use App\Models\FortuneReading;
use App\Models\JuntraFinale;
use App\Models\TarotCard;
use App\Services\CelticCrossService;
use App\Support\CelticFinaleMessage;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * 🌟 (2026-11-30) บทสรุปสุดท้าย (Grand Finale) ให้ห้องดูดวงของเว็บจันทรา
 *
 * บอสอนุมัติ: เว็บต้องใช้ prompt ชุดเดียวกับบอท FB — prompt อยู่ที่เดียวคือ CelticCrossService
 *   ที่นี่ทำแค่ "แปลงของที่เว็บส่งมาให้อยู่ในรูปที่บอทเก็บ" แล้วเรียกตัวสร้างบทสรุปเดิม
 *   ❌ ห้ามแต่ง prompt เอง · ❌ ห้ามบันทึก FortuneReading (กันโผล่ในสถิติ/แอดมิน/cron ส่งซ้ำ)
 *
 * เปิดเฉพาะชุดไพ่ที่บอสอนุมัติ prompt แล้ว (DEFAULT_SPREADS) — ตอนนี้ Celtic 10 ใบเท่านั้น
 */
class JuntraFinaleService
{
    /** ชุดไพ่ที่อนุมัติ prompt บทสรุปแล้ว — เพิ่มได้เมื่อบอสอนุมัติเท่านั้น */
    public const DEFAULT_SPREADS = ['celtic'];

    /** จำนวนไพ่ของ Celtic Cross */
    public const CELTIC_CARD_COUNT = 10;

    /** ป้ายที่มาของเวลาเกิดที่ลูกค้ากรอกบนเว็บ (ไม่ใช่ 'default' = ลูกค้าบอกเวลาเกิดจริง) */
    public const BIRTH_TIME_SOURCE_WEB = 'juntraweb';

    /**
     * ชุดไพ่ที่เปิดให้ขอบทสรุป — อ่าน config('services.juntra.finale_spreads') ถ้าตั้งไว้
     *
     * @return array<int,string>
     */
    public static function enabledSpreads(): array
    {
        $configured = config('services.juntra.finale_spreads');

        return is_array($configured) ? array_values(array_map('strval', $configured)) : self::DEFAULT_SPREADS;
    }

    public static function spreadEnabled(?string $spreadKey): bool
    {
        return is_string($spreadKey) && in_array($spreadKey, self::enabledSpreads(), true);
    }

    /**
     * ไพ่ 10 ใบจากเว็บ → ไพ่ในรูปเดียวกับที่บอทเก็บใน conversation_state.celtic_cards
     *
     * เลขใบของเว็บไม่ตรงกับเลขตำแหน่งของบอทที่ใบ 3-5 (เว็บ 3 รากฐาน · 4 อดีต · 5 เป้าหมาย
     * ส่วนบอท 3 เป้าหมาย · 4 รากฐาน · 5 อดีต) → แปลงตามบทบาทด้วย JuntraSpreadProfiles::CELTIC_WEB_TO_CANONICAL
     * ตัวเดียวกับที่ tarot/interpret ใช้ แล้วติดป้ายตำแหน่งจาก FortuneReading::CELTIC_POSITIONS (prompt อ้าง ต.6/ต.10 ตรง ๆ)
     *
     * ชื่อไพ่ต้องจับเข้าคลังไพ่ของบอท (tarot_cards) ได้ครบ — คลังความรู้ของบอทจับไพ่ด้วยชื่ออังกฤษตรงตัว
     * ถ้าจับไม่ได้แม้ใบเดียว = ไม่สร้าง (prompt จะขาดความหมาย/ตำราของใบนั้นแบบเงียบ ๆ)
     *
     * @param  array<int,array<string,mixed>>  $rawCards  cards จากคำขอ (validate แล้ว)
     * @return array{cards: array<int,array<string,mixed>>, unknown: array<int,int>}
     *                                                                               unknown = เลขใบของเว็บที่จับเข้าคลังไม่ได้ (ว่าง = ครบ)
     */
    public function resolveCelticCards(array $rawCards): array
    {
        $byWebPosition = [];
        foreach ($rawCards as $c) {
            $byWebPosition[(int) $c['position']] = $c;
        }
        ksort($byWebPosition);

        $catalog = TarotCard::query()->where('is_active', true)->get();

        $cards = [];
        $unknown = [];
        foreach (JuntraSpreadProfiles::CELTIC_WEB_TO_CANONICAL as $webPos => $canonPos) {
            $raw = $byWebPosition[$webPos] ?? null;
            $card = $raw !== null ? $this->matchCard($catalog, $raw) : null;
            if ($card === null) {
                $unknown[] = $webPos;

                continue;
            }

            $isReversed = (bool) ($raw['is_reversed'] ?? $raw['reversed'] ?? false);

            // รูปเดียวกับ FortuneReading::addCelticCard + CelticCrossService::pickNextCard ทุกคีย์
            $cards[$canonPos] = [
                'position' => $canonPos,
                'position_name' => FortuneReading::CELTIC_POSITIONS[$canonPos]['name'] ?? '?',
                'position_description' => FortuneReading::CELTIC_POSITIONS[$canonPos]['description'] ?? '',
                'card_id' => (int) $card->id,
                'card_name_th' => $card->getName('th'),
                'card_name_en' => $card->getName('en'),
                'is_reversed' => $isReversed,
                'meaning' => $card->getMeaning($isReversed, 'th'),
                'image_url' => null,
                'picked_at' => null,
            ];
        }
        ksort($cards);

        return ['cards' => $cards, 'unknown' => $unknown];
    }

    /**
     * จับไพ่หนึ่งใบเข้าคลัง — ชื่ออังกฤษตรงตัวก่อน แล้วค่อยแบบไม่สนตัวพิมพ์/ช่องว่าง แล้วค่อยชื่อไทย
     *
     * @param  Collection<int,TarotCard>  $catalog
     * @param  array<string,mixed>  $raw
     */
    protected function matchCard(Collection $catalog, array $raw): ?TarotCard
    {
        $nameEn = trim((string) ($raw['card_name_en'] ?? $raw['name_en'] ?? ''));
        $nameTh = trim((string) ($raw['card_name_th'] ?? $raw['name_th'] ?? ''));

        if ($nameEn !== '') {
            $exact = $catalog->first(fn (TarotCard $c) => $c->name_en === $nameEn);
            if ($exact !== null) {
                return $exact;
            }

            $key = self::nameKey($nameEn);
            $loose = $catalog->filter(fn (TarotCard $c) => self::nameKey((string) $c->name_en) === $key);
            if ($loose->count() === 1) {
                return $loose->first();
            }
        }

        if ($nameTh !== '') {
            $key = self::nameKey($nameTh);
            $byTh = $catalog->filter(fn (TarotCard $c) => $c->name_th !== null && self::nameKey((string) $c->name_th) === $key);
            if ($byTh->count() === 1) {
                return $byTh->first();
            }
        }

        return null;
    }

    /** คีย์เทียบชื่อ — ตัวพิมพ์เล็ก + ยุบช่องว่าง (ไม่ตัดอักขระ กันสระ/วรรณยุกต์ไทยหาย) */
    private static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /**
     * คู่ถาม-ตอบจากเว็บ → [ตอบแล้ว, ยังค้างคำตอบ] ในรูปที่ตัวสร้าง prompt อ่าน (question / response)
     *
     * กติกาเดียวกับบอท: คำตอบว่าง = ยังค้าง → เข้าบล็อก "⏳ คำถามที่ถามทิ้งไว้" ให้บทสรุปตอบปิด
     * (ความยาว q 500 / a 1500 ตัวที่ตัวสร้าง prompt ตัดเองอยู่แล้ว)
     *
     * แถวเป็น FortuneCelticQuestion ที่ไม่บันทึก DB ใน Eloquent Collection — ชนิดเดียวกับที่บอทดึงจากตาราง
     * (ตัวสร้าง prompt บังคับชนิด Eloquent Collection)
     *
     * @param  array<int,array{q:string,a?:string|null}>  $qa
     * @return array{0: EloquentCollection<int,FortuneCelticQuestion>, 1: EloquentCollection<int,FortuneCelticQuestion>}
     */
    public function questionsFrom(array $qa): array
    {
        $answered = [];
        $pending = [];

        foreach (array_values($qa) as $i => $pair) {
            $answer = $pair['a'] ?? null;
            $row = new FortuneCelticQuestion([
                'sequence' => $i + 1,
                'question' => (string) ($pair['q'] ?? ''),
                'response' => $answer,
            ]);

            if ($answer === null || trim((string) $answer) === '') {
                $pending[] = $row;
            } else {
                // เหมือนแถวของบอทที่ตอบแล้ว — ตัวตรวจหัวข้อของบอทเลือก "ข้อที่ตอบแล้ว" ด้วย answered_at
                $row->answered_at = now();
                $answered[] = $row;
            }
        }

        return [new EloquentCollection($answered), new EloquentCollection($pending)];
    }

    /**
     * FortuneReading ชั่วคราว (ไม่บันทึก DB) ให้ตัวสร้าง prompt ของบอทอ่าน
     *
     * ⚠️ ห้าม save() — creating hook จะออกเลขบิล Celtic ใหม่ และแถวจะโผล่ในสถิติ/แอดมิน/cron ส่งซ้ำ
     * ⚠️ ไม่ใส่ facebook_user_id / platform_user_id — ใส่แล้วตัวสร้าง prompt จะไปดึงบิล 39/ธงคุณไสย์
     *    ของคนอื่นที่บังเอิญ id ว่างตรงกัน (เว็บไม่มีบิล 39 ที่ลิงก์ → deepReading = null)
     *
     * @param  array<string,mixed>  $payload  JuntraFinale::payload
     */
    public function transientReading(array $payload): FortuneReading
    {
        $attributes = [
            'reading_type' => FortuneReading::READING_TYPE_CELTIC_CROSS,
            'platform' => 'juntraweb',
            'conversation_state' => ['celtic_cards' => $payload['cards'] ?? []],
        ];

        // ชื่อที่ลูกค้าใช้บนเว็บ — บอทอ่านชื่อลูกค้าจากช่องนี้ (forReading / resolveCustomerName)
        if (! empty($payload['customer_name'])) {
            $attributes['facebook_user_name'] = (string) $payload['customer_name'];
        }

        if (! empty($payload['birth_date'])) {
            $attributes['birth_date'] = (string) $payload['birth_date'];
            // เหมือน saving hook ของบิลบอท: ไม่รู้เวลาเกิด = 12:00 ป้าย default (ห้ามอ้างว่าลูกค้าบอกเวลา)
            if (! empty($payload['birth_time'])) {
                $attributes['birth_time'] = $payload['birth_time'].':00';
                $attributes['birth_time_source'] = self::BIRTH_TIME_SOURCE_WEB;
            } else {
                $attributes['birth_time'] = FortuneReading::DEFAULT_BIRTH_TIME;
                $attributes['birth_time_source'] = FortuneReading::BIRTH_TIME_SOURCE_DEFAULT;
            }
        }

        return new FortuneReading($attributes);
    }

    /**
     * สร้างบทสรุปของแถวนี้ (เรียกจาก GenerateJuntraFinaleJob) — จบด้วย ready หรือ failed เสมอ
     *
     * กันเรียก AI ซ้ำ: จองแถวแบบ atomic ก่อน (status pending + ยังไม่มีคนหยิบ) ตัวที่จองไม่ได้ = ออกเลย
     */
    public function generate(int $finaleId): void
    {
        $claimed = JuntraFinale::query()
            ->whereKey($finaleId)
            ->where('status', JuntraFinale::STATUS_PENDING)
            ->whereNull('started_at')
            ->update([
                'started_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($claimed !== 1) {
            return;
        }

        /** @var JuntraFinale $finale */
        $finale = JuntraFinale::query()->findOrFail($finaleId);
        $payload = (array) ($finale->payload ?? []);

        try {
            $reading = $this->transientReading($payload);
            [$answered, $pending] = $this->questionsFrom((array) ($payload['qa'] ?? []));

            // service ใหม่ทุกครั้ง — memo ภายใน (ผูกกับ id ของบิล) ห้ามค้างข้ามห้องใน worker รันยาว
            $result = app(CelticCrossService::class)->generateGrandFinaleForWeb(
                $reading,
                $answered,
                $pending,
                'jw_finale:'.$finale->spread_key,
            );
        } catch (\Throwable $e) {
            $result = ['success' => false, 'reason' => 'exception', 'error' => $e->getMessage()];
        }

        if (! ($result['success'] ?? false)) {
            $finale->forceFill([
                'status' => JuntraFinale::STATUS_FAILED,
                'error_code' => (string) ($result['reason'] ?? 'ai_failed'),
                'ai_provider' => $result['provider'] ?? $finale->ai_provider,
                'ai_model' => $result['model'] ?? $finale->ai_model,
                'finished_at' => now(),
            ])->save();

            Log::warning('JuntraFinale: สร้างบทสรุปไม่สำเร็จ', [
                'finale_id' => $finale->id,
                'reason' => $result['reason'] ?? null,
                'error' => isset($result['error']) ? mb_substr((string) $result['error'], 0, 300) : null,
                'attempts' => $finale->attempts,
            ]);

            return;
        }

        $summary = (string) $result['summary'];

        $finale->forceFill([
            'status' => JuntraFinale::STATUS_READY,
            'summary' => $summary,
            'message' => $this->message($summary, $finale->reason, (int) ($payload['qa_minutes'] ?? 0)),
            'ai_provider' => $result['provider'] ?? null,
            'ai_model' => $result['model'] ?? null,
            'tokens_used' => (int) ($result['tokens_used'] ?? 0),
            'error_code' => null,
            'finished_at' => now(),
            // ได้ผลแล้วไม่ต้องเก็บถาม-ตอบ/วันเกิดของลูกค้าไว้อีก (ไม่มีการสร้างซ้ำหลัง ready)
            'payload' => null,
        ])->save();

        Log::info('JuntraFinale: บทสรุปพร้อม', [
            'finale_id' => $finale->id,
            'summary_len' => mb_strlen($summary),
            'tokens' => $finale->tokens_used,
            'provider' => $finale->ai_provider,
            'model' => $finale->ai_model,
        ]);
    }

    /**
     * ข้อความที่เว็บแสดง = บทสรุปครอบด้วยกรอบเดียวกับบอท FB ตามเหตุผลการจบ
     * (ไม่มีบรรทัดชวนกลับมาดูใหม่/ชวนรีวิว/ชวนฟังเสียง ซึ่งเป็นของ FB)
     */
    public function message(string $summary, string $reason, int $qaMinutes): string
    {
        return rtrim(CelticFinaleMessage::wrap($summary, $reason, 0, $qaMinutes), "\n");
    }
}
