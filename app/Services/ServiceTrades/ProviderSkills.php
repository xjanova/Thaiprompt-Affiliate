<?php

namespace App\Services\ServiceTrades;

use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Rules\NoContactDetails;

/**
 * 🎯 ความถนัดของผู้รับงานต่อประเภทงาน (service_provider_categories.skills) + เทียบกับสิ่งที่ลูกค้าขอ
 *
 * ผู้รับงานเลือกจากตัวเลือกชุดเดียวกับที่ลูกค้าตอบในสมุดอาชีพ:
 * - topics = งานที่ทำได้ (เช่น ล้างแอร์ เติมน้ำยา)
 * - match  = คำถามที่มี 'match' ในสมุด (เช่น ภาษา ประเภทรถ ระดับชั้น)
 * ไม่เลือกเลย = รับทุกแบบ (ผู้รับงานเดิมจึงได้งานเหมือนเดิม)
 *
 * เพศ: ลูกค้าขอได้ในงานที่ใกล้ชิดตัวหรือเข้าบ้าน — รู้ว่าไม่ตรง = ไม่ส่งงานให้ · ไม่รู้ = ส่งได้แต่อยู่ท้ายแถวและต้องกดรับเอง
 */
class ProviderSkills
{
    /** คำตอบที่แปลว่า "แบบไหนก็ได้ / ยังไม่รู้" — ไม่ใช้คัดคน */
    private const NEUTRAL = ['any', 'unsure', 'talk', 'other', 'mixed'];

    /** ลูกค้าขอ "ทั้งสองอย่าง" = ต้องทำได้ครบทุกตัวเลือก */
    private const BOTH = 'both';

    public const GENDERS = ['female' => 'หญิง', 'male' => 'ชาย'];

    /** ปีประสบการณ์มากสุดที่กรอกได้ */
    public const MAX_YEARS = 60;

    /** คะแนนเสริมเมื่อผู้รับงานบอกไว้ชัดว่าทำได้ตรงกับที่ขอ */
    private const BONUS_MATCH = 15.0;

    private const PENALTY_UNKNOWN_GENDER = 40.0;

    /** ขอบเขตงานที่เขียนเอง ยาวสุดกี่ตัวอักษรต่อช่อง */
    public const MAX_SCOPE = 300;

    public function __construct(protected TradeCatalog $trades) {}

    /**
     * ฟอร์มความถนัดของหมวด (ใช้ทั้งเว็บและแอป)
     *
     * @return array{topic: array{label: string, options: array}, match: array<int, array{key: string, label: string, options: array}>, asks_gender: bool}
     */
    public function form(?ServiceCategory $category): array
    {
        $trade = $this->trades->forCategory($category);
        $match = [];
        $asksGender = false;
        foreach ($trade['questions'] as $q) {
            if ($q['match'] === 'gender') {
                $asksGender = true;
            } elseif ($q['match'] !== null) {
                $match[] = ['key' => $q['key'], 'label' => $q['match'], 'options' => $this->selectable($q['options'])];
            }
        }

        return [
            'topic' => [
                'label' => 'งานที่ทำได้',
                'options' => $this->selectable(array_map(fn ($o) => ['key' => $o['key'], 'label' => $o['label']], $trade['topic']['options'])),
            ],
            'match' => $match,
            'asks_gender' => $asksGender,
        ];
    }

    /**
     * ข้อมูลสำหรับ sync ประเภทงาน: เก็บเฉพาะตัวเลือกที่มีจริงในสมุด
     *
     * $input = null (แอปรุ่นเก่าไม่ส่งความถนัดมา) → คืนแค่ id ของเดิมจึงไม่ถูกล้าง
     *
     * @param  array<int, int|string>  $categoryIds
     * @param  array<int|string, mixed>|null  $input  [category_id => ['topics' => [], 'match' => [key => []], 'years' => 5]]
     */
    public function syncPayload(array $categoryIds, ?array $input): array
    {
        $ids = array_values(array_unique(array_map('intval', $categoryIds)));
        if ($input === null) {
            return $ids;
        }

        $out = [];
        foreach (ServiceCategory::whereIn('id', $ids)->get() as $category) {
            $given = is_array($input[$category->id] ?? null) ? $input[$category->id] : null;
            // ส่งมาแค่บางหมวด → หมวดอื่นคงความถนัดเดิม
            $out[$category->id] = $given === null ? [] : [
                'skills' => $this->clean($category, $given),
                'experience_years' => $this->years($given['years'] ?? null),
                // แอปรุ่นก่อนไม่ส่งสองช่องนี้ = คงของเดิม
                ...(array_key_exists('does', $given) || array_key_exists('not', $given) ? ['scope' => $this->scope($given)] : []),
            ];
        }

        return $out;
    }

    /** กฎตรวจช่องความถนัด (ใช้ทั้งเว็บและแอป ใบสมัครและหน้าแก้ไข) */
    public static function rules(): array
    {
        $text = ['nullable', 'string', 'max:'.self::MAX_SCOPE, new NoContactDetails];

        return [
            'skills' => 'nullable|array|max:100',
            'skills.*' => 'nullable|array',
            // ต้องระบุทุกช่องที่ใช้ (Laravel ตัดช่องที่ไม่มีกฎทิ้งเมื่อมีกฎของช่องข้างใน) ตัวเลือกจริงตรวจใน clean()
            'skills.*.topics' => 'nullable|array',
            'skills.*.match' => 'nullable|array',
            'skills.*.years' => 'nullable',
            'skills.*.does' => $text,
            'skills.*.not' => $text,
        ];
    }

    /** @return array{does: ?string, not: ?string}|null */
    public function scope(array $given): ?array
    {
        $text = fn ($v) => is_string($v) && ($v = trim(preg_replace('/\s+/u', ' ', strip_tags($v)))) !== '' ? mb_substr($v, 0, self::MAX_SCOPE) : null;
        $scope = ['does' => $text($given['does'] ?? null), 'not' => $text($given['not'] ?? null)];

        return array_filter($scope) === [] ? null : $scope;
    }

    /**
     * สิ่งที่ลูกค้าเห็นเรื่องขอบเขตงานของคนนี้ (จากหมวดที่โหลดมาพร้อม pivot)
     *
     * @return array{skills: array<int, string>, does: ?string, not: ?string, years: ?int}
     */
    public function describe(?ServiceCategory $categoryWithPivot): array
    {
        $saved = $this->saved($categoryWithPivot);
        $labels = [];
        if ($categoryWithPivot) {
            $form = $this->form($categoryWithPivot);
            foreach ([[$form['topic']['options'], $saved['topics']], ...array_map(fn ($q) => [$q['options'], (array) ($saved['match'][$q['key']] ?? [])], $form['match'])] as [$options, $picked]) {
                array_push($labels, ...array_column(array_filter($options, fn ($o) => in_array($o['key'], $picked, true)), 'label'));
            }
        }

        return ['skills' => $labels, 'does' => $saved['does'], 'not' => $saved['not'], 'years' => $saved['years']];
    }

    /** @return array{topics: array<int, string>, match: array<string, array<int, string>>}|null null = รับทุกแบบ */
    public function clean(ServiceCategory $category, array $given): ?array
    {
        $form = $this->form($category);
        $topics = $this->only($given['topics'] ?? null, $form['topic']['options']);
        $match = [];
        foreach ($form['match'] as $q) {
            $picked = $this->only(is_array($given['match'] ?? null) ? ($given['match'][$q['key']] ?? null) : null, $q['options']);
            if ($picked !== []) {
                $match[$q['key']] = $picked;
            }
        }

        return $topics === [] && $match === [] ? null : ['topics' => $topics, 'match' => $match];
    }

    /** ความถนัดที่บันทึกไว้ของหมวดนี้ (รูปแบบเดียวกับที่ฟอร์มส่ง) */
    public function saved(?ServiceCategory $categoryWithPivot): array
    {
        $skills = $categoryWithPivot?->pivot?->skills;
        $skills = is_array($skills) ? $skills : [];
        $years = $categoryWithPivot?->pivot?->experience_years;

        return [
            'topics' => array_values((array) ($skills['topics'] ?? [])),
            'match' => (array) ($skills['match'] ?? []),
            // คอลัมน์เดิมค่าเริ่มต้น 0 = ยังไม่เคยกรอก
            'years' => $years ? (int) $years : null,
            'does' => $categoryWithPivot?->pivot?->scope['does'] ?? null,
            'not' => $categoryWithPivot?->pivot?->scope['not'] ?? null,
        ];
    }

    /** เพศที่ลูกค้าขอ (null = ใครก็ได้ / ไม่ได้ขอ) */
    public function requestedGender(?array $intake): ?string
    {
        $trade = $this->trades->forSlug($intake['trade'] ?? null);
        foreach ($trade['questions'] as $q) {
            if ($q['match'] === 'gender') {
                $value = $this->answer($intake, $q['key'])[0] ?? null;

                return isset(self::GENDERS[$value]) ? $value : null;
            }
        }

        return null;
    }

    /** เพศของผู้รับงาน: ที่กรอกในโปรไฟล์รับงาน → ที่กรอกในบัญชีสมาชิก → ไม่รู้ */
    public function genderOf(ServiceProvider $provider): ?string
    {
        foreach ([$provider->gender, $provider->user?->gender] as $gender) {
            if (isset(self::GENDERS[$gender])) {
                return $gender;
            }
        }

        return null;
    }

    /**
     * คนนี้รับงานนี้ได้ไหม → คะแนนเสริม (null = ไม่ตรง ไม่ต้องส่งงานให้)
     *
     * @param  array|null  $intake  service_bookings.intake
     * @param  array|null  $skills  service_provider_categories.skills ของหมวดงานนี้
     */
    public function fit(?array $intake, ?array $skills, ?string $gender): ?float
    {
        if (! $intake) {
            return 0.0;
        }

        $score = 0.0;
        $wanted = $this->requestedGender($intake);
        if ($wanted !== null) {
            if ($gender !== null && $gender !== $wanted) {
                return null;
            }
            $score += $gender === null ? -self::PENALTY_UNKNOWN_GENDER : self::BONUS_MATCH;
        }

        if (! $skills) {
            return $score;
        }

        $topics = array_column((array) ($intake['topics'] ?? []), 'key');
        $pairs = [[$topics, (array) ($skills['topics'] ?? [])]];
        foreach ($this->trades->forSlug($intake['trade'] ?? null)['questions'] as $q) {
            if ($q['match'] === null || $q['match'] === 'gender') {
                continue;
            }
            $need = $this->answer($intake, $q['key']);
            if (in_array(self::BOTH, $need, true)) {
                $need = array_column($this->selectable($q['options']), 'key');
                // ขอทั้งสองอย่าง แต่บอกไว้ว่าทำได้อย่างเดียว
                if (($skills['match'][$q['key']] ?? []) !== [] && array_diff($need, $skills['match'][$q['key']]) !== []) {
                    return null;
                }
            }
            $pairs[] = [$need, (array) ($skills['match'][$q['key']] ?? [])];
        }

        foreach ($pairs as [$need, $can]) {
            $need = array_values(array_diff($need, self::NEUTRAL));
            if ($need === [] || $can === []) {
                continue;
            }
            $covered = count(array_intersect($need, $can));
            if ($covered === 0) {
                return null;
            }
            $score += self::BONUS_MATCH * $covered / count($need);
        }

        return $score;
    }

    /** @return array<int, string> */
    private function answer(?array $intake, string $key): array
    {
        foreach ((array) ($intake['answers'] ?? []) as $answer) {
            if (($answer['key'] ?? null) === $key) {
                return array_map('strval', array_filter((array) ($answer['value'] ?? []), 'is_scalar'));
            }
        }

        return [];
    }

    /** ตัวเลือกที่ผู้รับงานติ๊กได้ (ตัด "ใครก็ได้ / ไม่แน่ใจ / ทั้งสองอย่าง" ออก) */
    private function selectable(array $options): array
    {
        return array_values(array_filter($options, fn ($o) => ! in_array($o['key'], [...self::NEUTRAL, self::BOTH], true)));
    }

    /** @return array<int, string> */
    private function only(mixed $picked, array $options): array
    {
        $picked = array_map('strval', array_filter((array) $picked, 'is_scalar'));

        return array_values(array_filter(array_column($options, 'key'), fn ($key) => in_array($key, $picked, true)));
    }

    private function years(mixed $raw): ?int
    {
        return is_numeric($raw) && (int) $raw > 0 ? min(self::MAX_YEARS, (int) $raw) : null;
    }
}
