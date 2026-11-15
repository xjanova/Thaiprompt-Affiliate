<?php

namespace App\Http\Controllers\Api\Juntra\Server;

use App\Http\Controllers\Controller;
use App\Services\Fortune\LifeGraphService;
use App\Services\Fortune\LifeGraphTables;
use App\Support\ThaiProvinces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * 📈 (2026-11-04) กราฟชีวิตตามตำรามหาทักษา ให้โรงละครคำทำนายของเว็บ จันทรา.online
 *
 * ทำไมต้องมาขอที่นี่: คะแนนรายปีต้องใช้ผังดาวกำเนิดเต็ม (ThaiAstrologyService) ซึ่งเว็บไม่มี
 * ⇒ คำนวณที่เดียวกับรูปกราฟที่ลูกค้า LINE ได้ (LifeGraphService::forInputs) ผลจึงตรงกันทุกจุด
 *
 *   POST /api/v1/juntra/server/fortune/lifegraph {birth_date: Y-m-d, birth_time?: H:i, birth_place?: ข้อความ}
 *        200 {data: กราฟฉบับย่อ} · 422 = ผูกดวงไม่ได้ (เว็บต้องไม่แต่งกราฟแทน)
 *
 * ไม่คิดเงิน ไม่ใช้ AI — ส่งเฉพาะที่หน้าเว็บวาด (ไม่ส่ง components/weights/natal ทั้งก้อน)
 */
class LifeGraphController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'birth_date' => 'required|date_format:Y-m-d|before_or_equal:today|after:1900-01-01',
            'birth_time' => 'nullable|date_format:H:i',
            'birth_place' => 'nullable|string|max:191',
        ]);

        $hour = null;
        if (! empty($data['birth_time'])) {
            [$h, $m] = array_map('intval', explode(':', $data['birth_time']));
            $hour = $h + $m / 60;
        }
        // ที่เกิดเป็นข้อความอิสระจากโปรไฟล์เว็บ — หาจังหวัดไม่เจอ = ใช้พิกัดกรุงเทพ (เหมือนผังของบอท)
        $province = ! empty($data['birth_place']) ? ThaiProvinces::resolve((string) $data['birth_place']) : null;

        $g = LifeGraphService::forInputs($data['birth_date'], $hour, $province);
        if ($g === null) {
            return response()->json(['success' => false, 'data' => null, 'error' => 'ผูกดวงจากวันเกิดนี้ไม่ได้'], 422);
        }

        return response()->json(['success' => true, 'data' => self::compact($g, $province)]);
    }

    /** กราฟฉบับที่หน้าเว็บใช้ — ตัวเลขชุดเดียวกับรูป LifeGraphImage */
    public static function compact(array $g, ?string $province = null): array
    {
        $pr = $g['profile'];
        $cur = $g['current'];
        $pick = static fn (array $list): array => array_map(static fn ($p) => [
            'age' => $p['age'],
            'year_be' => $p['year_be'],
            'score' => $p['score'],
            'main_planet_th' => $p['main_planet_th'],
            'sub_planet_th' => $p['sub_planet_th'],
        ], $list);

        return [
            'version' => $g['version'],
            'max_age' => $g['max_age'],
            'profile' => [
                'birth_day_th' => $pr['birth_day_th'],
                'birth_lord_th' => $pr['birth_lord_th'],
                'birth_time' => $pr['birth_time'],
                'lagna' => $pr['lagna'],
                'province' => $province,
            ],
            'current' => [
                'age' => $cur['age'],
                'age_decimal' => $cur['age_decimal'],
                'period' => $cur['period'] ? [
                    'planet_th' => $cur['period']['planet_th'],
                    'from_age' => $cur['period']['from_age'],
                    'to_age' => $cur['period']['to_age'],
                    'tone' => $cur['period']['tone'],
                ] : null,
                'sub' => $cur['sub'] ? ['planet_th' => $cur['sub']['planet_th'], 'until_date' => $cur['sub']['until_date']] : null,
            ],
            // [อายุ, คะแนน] — คู่ตัวเลขล้วน ไม่มีเหตุผลรายปี (ก้อนนั้นใหญ่และหน้าเว็บไม่ได้ใช้)
            'years' => array_map(static fn ($y) => [$y['age'], $y['score']], $g['years']),
            'periods' => array_map(static fn ($p) => [
                'planet' => $p['planet'],
                'planet_th' => $p['planet_th'],
                'from_age' => $p['from_age'],
                'to_age' => $p['to_age'],
                'hex' => $p['hex'],
                'tone' => $p['tone'],
                'text' => $p['text'],
            ], $g['periods']),
            'peaks' => $pick($g['peaks']),
            'lows' => $pick($g['lows']),
            'card' => array_values((array) ($g['reading']['card'] ?? [])),
            'notes' => array_values($g['notes']),
            // 🌟 (2026-11-15) ดาวเจ้าชนะ + ทักษา 8 ภูมิ — ฉาก "พื้นดวง" ของโรงละครคำทำนายบนเว็บ
            'star' => self::star($g),
        ];
    }

    /**
     * 🌟 (2026-11-15) ดาวเจ้าชนะ (ดาวเจ้าวันเกิด) + ทักษา 8 ภูมิ ให้ฉากพื้นดวงของโรงละครคำทำนาย
     *
     * เจ้าของสั่ง: "การทำนายด้วยหลักดวงดาว เจ้าชนะ ควรมีอธิบายในโรงละครพยากรณ์ด้วย กราฟฟิคอนิเมชั่นสวยๆ อธิบายดวงถูกต้อง"
     *
     * 🚫 ไม่แต่งข้อมูลโหรเพิ่มแม้แต่ช่องเดียว — ทุกค่ามาจากผังที่ LifeGraph คำนวณแล้ว ($g) กับตารางตำราที่มีอยู่:
     *   - ดาวเจ้าวันเกิด / ทักษา 8 ภูมิ / ราศีและมาตรฐานของดาวกำเนิด ← $g (LifeGraph + LifeGraphTables ตำราเดียวกับ GenLotto)
     *   - ธาตุ / จุดเด่น ← config thai_astrology_knowledge.planet_meta · ความหมายภูมิ ← thaksa_bhava
     *   - ดาวที่ "ไม่แน่ใจราศี" (ไม่ทราบเวลาเกิด และดาวย้ายราศีในวันนั้น — dignity = null) ไม่ส่งราศี: หน้าเว็บจะไม่วาดสิ่งที่เราไม่รู้
     *   - ไม่ส่งดาวมิตร/ศัตรู: รายการใน getPlanetByDayOfWeek ยังขัดกับตารางดาวคู่ของตำรา (อาทิตย์–อังคาร) รอเจ้าของตัดสิน
     *   - ไม่ส่งสีมงคล/เลขนำโชค (กติกา 2026-08-02)
     *
     * @return array{lord:array<string,mixed>,thaksa:list<array<string,mixed>>}|null null = ผังไม่ครบ (หน้าเว็บไม่มีฉากนี้)
     */
    public static function star(array $g): ?array
    {
        $lord = (int) ($g['profile']['birth_lord'] ?? 0);
        $rows = (array) ($g['natal']['thaksa'] ?? []);
        if (! isset(LifeGraphTables::NUM_TH[$lord]) || count($rows) !== 8) {
            return null;
        }

        $lordTh = LifeGraphTables::planetTh($lord);
        $meta = (array) config('thai_astrology_knowledge.planet_meta.'.$lordTh, []);

        $meaning = [];
        foreach ((array) config('thai_astrology_knowledge.thaksa_bhava', []) as $b) {
            $meaning[(string) ($b['name'] ?? '')] = (string) ($b['meaning'] ?? '');
        }
        $natal = [];
        foreach ((array) ($g['natal']['planets'] ?? []) as $p) {
            $natal[(int) $p['planet']] = $p;
        }

        $thaksa = [];
        foreach ($rows as $row) {
            $num = (int) $row['planet'];
            $p = $natal[$num] ?? [];
            // แน่ใจราศี = ดาวไม่ย้ายราศีในวันเกิด (กรณีไม่ทราบเวลา) และมีมาตรฐานดาว — ไม่แน่ = ไม่ส่งราศี/องศา ฉากจะไม่วางดาวบนจักรราศี
            $sure = ($p['dignity'] ?? null) !== null && ($p['sign_sure'] ?? false) === true;
            $signIndex = $sure ? array_search($p['sign'] ?? null, LifeGraphTables::SIGNS, true) : false;
            $thaksa[] = [
                'bhava' => (string) $row['bhava'],
                'meaning' => $meaning[(string) $row['bhava']] ?? '',
                'planet' => $num,
                'planet_th' => (string) $row['planet_th'],
                'hex' => LifeGraphTables::THAKSA_HEX[$num] ?? null,
                'sign' => $sure ? ($p['sign'] ?? null) : null,
                'dignity' => $sure ? $p['dignity'] : null,
                'house_name' => $sure ? ($p['house_name'] ?? null) : null,
                // ตำแหน่งบนจักรราศีนิรายนะ (0 = ต้นราศีเมษ) — กลางองศาที่คำนวณได้ · ไม่ทราบเวลาเกิด = ตำแหน่งตอนเที่ยงวัน
                'deg' => $signIndex !== false ? (int) ($p['deg'] ?? 0) : null,
                'lon' => $signIndex !== false ? $signIndex * 30 + (int) ($p['deg'] ?? 0) + 0.5 : null,
                'retro' => $signIndex !== false ? (bool) ($p['retro'] ?? false) : null,
            ];
        }

        return [
            'lord' => [
                'planet' => $lord,
                'planet_th' => $lordTh,
                'hex' => LifeGraphTables::THAKSA_HEX[$lord] ?? null,
                'element' => isset($meta['element']) ? (string) $meta['element'] : null,
                'trait' => isset($meta['trait']) ? (string) $meta['trait'] : null,
                'period_years' => LifeGraphTables::PERIOD_YEARS[$lord] ?? null,
            ],
            'thaksa' => $thaksa,
            // false = องศาดาวเป็นค่าตอนเที่ยงวัน (ฉากไม่เขียนเลของศา)
            'time_known' => ($g['profile']['birth_time'] ?? null) !== null,
        ];
    }
}
