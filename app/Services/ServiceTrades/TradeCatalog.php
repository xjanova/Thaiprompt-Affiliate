<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceBooking;
use App\Models\ServiceCategory;
use Illuminate\Validation\ValidationException;

/**
 * 🧰 อ่านสมุดอาชีพ (config/service_trades.php) + ตรวจคำตอบที่ลูกค้าส่งมาตอนเรียกบริการ
 *
 * ทุกหน้า (เว็บ แอป ผู้ให้บริการ) ใช้รูปแบบเดียวกันจาก forCategory() — ตัวเลือกเป็นรายการเสมอ (ลำดับไม่หาย)
 */
class TradeCatalog
{
    public const PLACES = ['onsite', 'roadside', 'route', 'flexible'];

    public const QUESTION_TYPES = ['choice', 'multi', 'number', 'text'];

    /** ข้อความตอบอิสระยาวสุด */
    public const TEXT_MAX = 200;

    /** ค่าธรรมเนียมเรียกบริการต่อบิล (บาท) */
    public function fee(): float
    {
        return round(max(0.0, (float) config('service_trades.fee', 30)), 2);
    }

    public function maxPhotos(): int
    {
        return max(0, (int) config('service_trades.max_photos', 4));
    }

    /** นาทีที่ผู้ให้บริการมีให้กดรับ (งานด่วนสั้นกว่างานนัด) */
    public function responseMinutes(ServiceBooking $booking): int
    {
        $key = $booking->isUrgentNow() ? 'now' : 'schedule';

        return max(1, (int) config('service_trades.response_minutes.'.$key, 15));
    }

    /** slug ของอาชีพทั้งหมดในสมุด @return array<int, string> */
    public function slugs(): array
    {
        return array_keys((array) config('service_trades.trades', []));
    }

    public function forCategory(?ServiceCategory $category): array
    {
        return $this->forSlug($category ? $this->slugFor($category->slug, $category->name) : null);
    }

    /** คำที่ใช้ค้นหาอาชีพนี้ได้ (คำเรียกผู้ให้บริการ + อาการ/เรื่องที่เรียกได้ เช่น "ยางแตก") */
    public function keywordsFor(ServiceCategory $category): string
    {
        $trade = $this->forCategory($category);

        return implode(' ', [$trade['provider'], ...array_column($trade['topic']['options'], 'label')]);
    }

    /** ชื่อกลุ่มของหมวดบนหน้าเลือกบริการ */
    public function groupFor(ServiceCategory $category): string
    {
        $slug = $this->forCategory($category)['slug'];
        $groups = (array) config('service_trades.groups', []);
        foreach ($groups as $label => $slugs) {
            if (in_array($slug, (array) $slugs, true)) {
                return (string) $label;
            }
        }

        return (string) (array_key_last($groups) ?? '');
    }

    /**
     * หมวดจัดเป็นกลุ่มตามลำดับในสมุด (ข้ามกลุ่มที่ไม่มีหมวดเปิดอยู่)
     *
     * @param  iterable<ServiceCategory>  $categories
     * @return array<string, array<int, ServiceCategory>>
     */
    public function grouped(iterable $categories): array
    {
        $out = array_fill_keys(array_keys((array) config('service_trades.groups', [])), []);
        foreach ($categories as $category) {
            $out[$this->groupFor($category)][] = $category;
        }

        return array_filter($out);
    }

    /**
     * อาชีพของหมวด: slug ตรงสมุด → ใช้เลย · ไม่ตรง → เดาจากชื่อหมวด · ไม่เจอ = null (ใช้ชุด default)
     */
    public function slugFor(?string $slug, ?string $name): ?string
    {
        if ($slug !== null && in_array($slug, $this->slugs(), true)) {
            return $slug;
        }

        foreach ((array) config('service_trades.name_rules', []) as $pattern => $trade) {
            if (preg_match($pattern, (string) $name) === 1) {
                return $trade;
            }
        }

        return null;
    }

    /**
     * ข้อมูลอาชีพแบบพร้อมใช้ (หมวดที่ไม่มีในสมุด = ชุด default)
     *
     * @return array{slug: string, provider: string, call: string, place: string, now: bool, topic: array, questions: array, photo: ?string, ready: array, check: array, safety: ?string, steps: array, route_labels: array}
     */
    public function forSlug(?string $slug): array
    {
        $trades = (array) config('service_trades.trades', []);
        $key = $slug !== null && isset($trades[$slug]) ? $slug : (string) config('service_trades.default', 'others');
        $raw = (array) ($trades[$key] ?? []);

        $topicOptions = [];
        foreach ((array) ($raw['topic']['options'] ?? []) as $optKey => $opt) {
            $opt = (array) $opt;
            $topicOptions[] = [
                'key' => (string) $optKey,
                'label' => (string) ($opt[0] ?? $optKey),
                'urgent' => (bool) ($opt['urgent'] ?? false),
                'hint' => $opt['hint'] ?? null,
            ];
        }

        $questions = [];
        foreach ((array) ($raw['questions'] ?? []) as $q) {
            $options = [];
            foreach ((array) ($q['options'] ?? []) as $optKey => $label) {
                $options[] = ['key' => (string) $optKey, 'label' => (string) $label];
            }
            $questions[] = [
                'key' => (string) $q['key'],
                'label' => (string) $q['label'],
                'type' => (string) $q['type'],
                'required' => (bool) ($q['required'] ?? false),
                'private' => (bool) ($q['private'] ?? false),
                // ใช้จับคู่คน (ProviderSkills): 'gender' หรือคำถามที่ถามผู้รับงาน · null = ไม่ใช้
                'match' => $q['match'] ?? null,
                'for' => array_map('strval', (array) ($q['for'] ?? [])),
                'options' => $options,
                'min' => $q['min'] ?? null,
                'max' => $q['max'] ?? null,
                'unit' => $q['unit'] ?? null,
                'placeholder' => $q['placeholder'] ?? null,
            ];
        }

        return [
            'slug' => $key,
            'provider' => (string) ($raw['provider'] ?? 'ผู้ให้บริการ'),
            'call' => (string) ($raw['call'] ?? 'เรียกบริการ'),
            'place' => (string) ($raw['place'] ?? 'onsite'),
            'now' => (bool) ($raw['now'] ?? true),
            'topic' => [
                'label' => (string) ($raw['topic']['label'] ?? 'ต้องการให้ช่วยอะไร'),
                'multi' => (bool) ($raw['topic']['multi'] ?? false),
                'options' => $topicOptions,
            ],
            'questions' => $questions,
            'photo' => $raw['photo'] ?? null,
            'ready' => array_values((array) ($raw['ready'] ?? [])),
            'check' => array_values((array) ($raw['check'] ?? [])),
            'safety' => $raw['safety'] ?? null,
            'steps' => array_values((array) ($raw['steps'] ?? ['ออกเดินทาง', 'เริ่มงาน', 'เสร็จงานแล้ว'])),
            'route_labels' => array_values((array) ($raw['route_labels'] ?? ['ต้นทาง', 'ปลายทาง'])),
        ];
    }

    /**
     * ข้อมูลอาชีพสำหรับส่งให้หน้าเรียกบริการ (แอป/เว็บ) — ตัดส่วนของผู้ให้บริการออก + แนบค่าธรรมเนียม
     */
    public function publicForm(?ServiceCategory $category): array
    {
        $trade = $this->forCategory($category);
        unset($trade['check']);
        $trade['questions'] = array_map(fn ($q) => array_diff_key($q, ['match' => 1]), $trade['questions']);

        return array_merge($trade, [
            'fee' => $this->fee(),
            'max_photos' => $trade['photo'] ? $this->maxPhotos() : 0,
        ]);
    }

    /**
     * ตรวจคำตอบ + แปลงเป็นข้อมูลที่เก็บกับการจอง (เก็บชื่อที่แสดงไว้ด้วย แก้สมุดทีหลังงานเก่าไม่เพี้ยน)
     *
     * @param  array  $input  topics[], answers{key: ค่า}, urgency, mode, destination{address, latitude, longitude}
     * @param  bool  $strict  false = แอปรุ่นเก่าที่ยังไม่ส่งคำตอบ (รับไว้โดยไม่บังคับข้อที่ต้องตอบ)
     *
     * @throws ValidationException ข้อความไทยชี้ข้อที่ขาด
     */
    public function buildIntake(array $trade, array $input, bool $strict = true): array
    {
        $errors = [];

        // 1) เรื่องหลัก
        $picked = array_values(array_unique(array_map('strval', array_filter((array) ($input['topics'] ?? []), 'is_scalar'))));
        $topics = array_values(array_filter($trade['topic']['options'], fn ($o) => in_array($o['key'], $picked, true)));
        if (! $trade['topic']['multi'] && count($topics) > 1) {
            $topics = [$topics[0]];
        }
        if ($topics === [] && $strict) {
            $errors['topics'] = 'กรุณาเลือก: '.$trade['topic']['label'];
        }
        $topicKeys = array_column($topics, 'key');

        // 2) คำถามของอาชีพ (ข้ามข้อที่ไม่เกี่ยวกับเรื่องที่เลือก)
        $given = is_array($input['answers'] ?? null) ? $input['answers'] : [];
        $answers = [];
        foreach ($trade['questions'] as $q) {
            if ($q['for'] !== [] && array_intersect($q['for'], $topicKeys) === []) {
                continue;
            }

            [$value, $text, $error] = $this->readAnswer($q, $given[$q['key']] ?? null);
            if ($error !== null) {
                $errors['answers.'.$q['key']] = $error;

                continue;
            }
            if ($text === null) {
                if ($q['required'] && $strict) {
                    $errors['answers.'.$q['key']] = 'กรุณาตอบ: '.$q['label'];
                }

                continue;
            }

            $answers[] = ['key' => $q['key'], 'label' => $q['label'], 'value' => $value, 'text' => $text, 'private' => $q['private']];
        }

        // 3) เวลา + สถานที่
        $urgency = $trade['now'] && ($input['urgency'] ?? null) === 'now' ? 'now' : 'schedule';
        $mode = $trade['place'] === 'flexible' && ($input['mode'] ?? null) === 'online' ? 'online' : 'onsite';

        $destination = null;
        if ($trade['place'] === 'route') {
            $d = is_array($input['destination'] ?? null) ? $input['destination'] : [];
            $address = $this->cleanText($d['address'] ?? null, 500);
            if ($address === null) {
                if ($strict) {
                    $errors['destination.address'] = 'กรุณาบอก: '.($trade['route_labels'][1] ?? 'ปลายทาง');
                }
            } else {
                $lat = $this->coordinate($d['latitude'] ?? null, 90);
                $lng = $this->coordinate($d['longitude'] ?? null, 180);
                $hasPin = $lat !== null && $lng !== null && ($lat != 0.0 || $lng != 0.0);
                $destination = [
                    'address' => $address,
                    'latitude' => $hasPin ? $lat : null,
                    'longitude' => $hasPin ? $lng : null,
                ];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'trade' => $trade['slug'],
            'provider_word' => $trade['provider'],
            'place' => $trade['place'],
            'mode' => $mode,
            'urgency' => $urgency,
            'topics' => $topics,
            'answers' => $answers,
            'destination' => $destination,
            'photos' => [],
        ];
    }

    /**
     * อ่านคำตอบ 1 ข้อ → [ค่าที่เก็บ, ข้อความที่แสดง, ข้อผิดพลาด] (ไม่ตอบ = null ทั้งคู่)
     *
     * @return array{0: mixed, 1: ?string, 2: ?string}
     */
    protected function readAnswer(array $q, mixed $raw): array
    {
        $labels = array_column($q['options'], 'label', 'key');

        switch ($q['type']) {
            case 'choice':
                if (! is_scalar($raw) || (string) $raw === '') {
                    return [null, null, null];
                }
                $key = (string) $raw;

                return isset($labels[$key])
                    ? [$key, $labels[$key], null]
                    : [null, null, 'ตัวเลือกไม่ถูกต้อง: '.$q['label']];

            case 'multi':
                $keys = array_values(array_unique(array_map('strval', array_filter((array) $raw, 'is_scalar'))));
                $keys = array_values(array_filter($keys, fn ($k) => isset($labels[$k])));

                return $keys === []
                    ? [null, null, null]
                    : [$keys, implode(', ', array_map(fn ($k) => $labels[$k], $keys)), null];

            case 'number':
                if (! is_scalar($raw) || (string) $raw === '') {
                    return [null, null, null];
                }
                if (! preg_match('/^\d{1,6}$/', (string) $raw)) {
                    return [null, null, $q['label'].' ต้องเป็นตัวเลข'];
                }
                $number = (int) $raw;
                if (($q['min'] !== null && $number < $q['min']) || ($q['max'] !== null && $number > $q['max'])) {
                    return [null, null, $q['label'].' ต้องอยู่ระหว่าง '.($q['min'] ?? 0).' ถึง '.($q['max'] ?? 999999)];
                }

                return [$number, trim(number_format($number).' '.($q['unit'] ?? '')), null];

            default:
                $text = $this->cleanText($raw, self::TEXT_MAX);

                return [$text, $text, null];
        }
    }

    protected function cleanText(mixed $raw, int $max): ?string
    {
        if (! is_scalar($raw)) {
            return null;
        }
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $raw)));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }

    protected function coordinate(mixed $raw, int $limit): ?float
    {
        return is_numeric($raw) && abs((float) $raw) <= $limit ? round((float) $raw, 7) : null;
    }
}
