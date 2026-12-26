<?php

namespace App\Services\Fortune;

use App\Models\FortuneReading;
use App\Support\ThaiProvinces;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * 🎂 (2026-11-15) ข้อมูลเกิดที่ลูกค้าเคยให้ไว้กับเรา — ส่งให้เว็บจันทรา.online เติมในช่องกรอกวันเกิด
 *
 * เจ้าของสั่ง: "ถ้าไทยพร้อมมีข้อมูลวันเดือนปีเกิด เวลาเกิด และจังหวัดเกิดแล้ว ก็ดึงมาแสดง
 *             ให้ลูกค้าได้เปลี่ยน ถ้าไม่มีก็ให้ใส่ก่อนได้เลย ไม่ทราบข้ามได้"
 *
 * กติกา:
 *   - **ส่งให้เว็บ "แสดงให้ลูกค้าตรวจ" เท่านั้น** เว็บห้ามบันทึกเข้าโปรไฟล์เองโดยลูกค้าไม่ได้กดยืนยัน
 *     (วันเกิดจากดวงรายวันฟรีไม่เคยผ่านด่านกัน "วันเกิดคนอื่น" — BirthdateResolver::mustConfirm)
 *   - ว/ด/ป: BirthdateResolver ตัวเดียวกับบอท (บิลจ่ายเงิน → บิลทั่วไป → ดวงรายวัน) ไล่ทุก id แชทของลูกค้า
 *     บิลที่จ่ายเงินชนะเสมอ · ไม่เจอเลย = วันเกิดในบัญชี Thaiprompt (users.date_of_birth)
 *   - เวลาเกิด: เฉพาะที่ลูกค้า/แอดมิน "บอกมาจริง" — บิลทุกใบมี 12:00 ที่ระบบเติมให้ (ป้าย default) ห้ามส่งค่านั้น
 *   - จังหวัดเกิด: เฉพาะชื่อจังหวัดมาตรฐาน 77 จังหวัด (ThaiProvinces)
 *   - ไม่รู้ = null ทีละช่อง · ไม่มีข้อมูลอะไรเลยก็ตอบได้ (ทุกช่อง null)
 */
class WebBirthProfileService
{
    public const SRC_ACCOUNT = 'account';

    public function __construct(private WebChatContinuityService $continuity) {}

    /**
     * @return array{birth_date:?string,birth_time:?string,birth_province:?string,birth_date_source:?string,must_confirm:bool}
     */
    public function lookup(string $userRef, ?int $claimedUserId = null): array
    {
        $out = [
            'birth_date' => null,
            'birth_time' => null,
            'birth_province' => null,
            'birth_date_source' => null,
            'must_confirm' => true,
        ];

        try {
            $identity = $this->continuity->chatIdentity($userRef, $claimedUserId);
        } catch (\Throwable $e) {
            Log::warning('WebBirthProfile: หาตัวตนลูกค้าเว็บไม่ได้ (ถือว่าไม่มีข้อมูล)', ['error' => $e->getMessage()]);

            return $out;
        }
        if ($identity === null) {
            return $out;
        }

        $ids = $identity['ids'];

        // ── วันเดือนปีเกิด: บิลที่จ่ายเงินของ id ไหนก็ได้ชนะ → ตัวแรกที่เจอ → วันเกิดในบัญชี
        $best = null;
        foreach ($ids as $id) {
            $hit = BirthdateResolver::resolve($id, $id, null);
            if ($hit === null) {
                continue;
            }
            if ($hit['source'] === BirthdateResolver::SRC_PAID_READING) {
                $best = $hit;
                break;
            }
            $best ??= $hit;
        }
        if ($best !== null) {
            $out['birth_date'] = $best['ymd'];
            $out['birth_date_source'] = $best['source'];
        } elseif (($account = $this->validDate($identity['date_of_birth'])) !== null) {
            $out['birth_date'] = $account;
            $out['birth_date_source'] = self::SRC_ACCOUNT;
        }

        if ($ids !== []) {
            $out['birth_time'] = $this->statedTime($ids);
            $out['birth_province'] = $this->knownProvince($ids);
        }

        return $out;
    }

    /** วันที่จริงในอดีต (หลังปี 1900) รูปแบบ Y-m-d — อย่างอื่น = null */
    private function validDate(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        try {
            $date = Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }

        return $date->year > 1900 && $date->lt(Carbon::today()) ? $date->format('Y-m-d') : null;
    }

    /**
     * เวลาเกิดที่ลูกค้าบอกมาจริง (H:i) — บิลจ่ายเงินก่อน แล้วใบใหม่สุด
     *
     * @param  array<int,string>  $ids
     */
    private function statedTime(array $ids): ?string
    {
        try {
            // ไม่มีป้ายที่มา = แยก "บอกมาจริง" กับ "12:00 ที่ระบบเติม" ไม่ได้ → ไม่ส่ง (ดีกว่าส่งเวลาที่ลูกค้าไม่ได้บอก)
            if (! Schema::hasColumn('fortune_readings', 'birth_time') || ! Schema::hasColumn('fortune_readings', 'birth_time_source')) {
                return null;
            }

            $time = $this->readingsOf($ids)
                ->whereNotNull('birth_time')
                ->whereNotNull('birth_time_source')
                ->where('birth_time_source', '!=', FortuneReading::BIRTH_TIME_SOURCE_DEFAULT)
                ->orderByDesc('is_paid')
                ->orderByDesc('id')
                ->value('birth_time');
        } catch (\Throwable $e) {
            Log::warning('WebBirthProfile: อ่านเวลาเกิดไม่ได้ (ถือว่าไม่ทราบ)', ['error' => $e->getMessage()]);

            return null;
        }

        return is_string($time) && preg_match('/^([01]\d|2[0-3]):([0-5]\d)/', $time, $m) ? $m[1].':'.$m[2] : null;
    }

    /**
     * จังหวัดเกิดที่รู้จริง (ชื่อมาตรฐาน) — บิลจ่ายเงินก่อน แล้วใบใหม่สุด
     *
     * @param  array<int,string>  $ids
     */
    private function knownProvince(array $ids): ?string
    {
        try {
            if (! Schema::hasColumn('fortune_readings', 'birth_province')) {
                return null;
            }

            $rows = $this->readingsOf($ids)
                ->whereNotNull('birth_province')
                ->where('birth_province', '!=', '')
                ->orderByDesc('is_paid')
                ->orderByDesc('id')
                ->limit(5)
                ->pluck('birth_province');
        } catch (\Throwable $e) {
            Log::warning('WebBirthProfile: อ่านจังหวัดเกิดไม่ได้ (ถือว่าไม่ทราบ)', ['error' => $e->getMessage()]);

            return null;
        }

        foreach ($rows as $province) {
            $province = trim((string) $province);
            if ($province !== '' && ThaiProvinces::isKnown($province)) {
                return $province;
            }
        }

        return null;
    }

    /**
     * บิลของลูกค้าคนนี้ทุกช่องทาง — fortune_readings ไม่มีคอลัมน์ line_user_id (LINE อยู่ใน platform_user_id/facebook_user_id)
     *
     * @param  array<int,string>  $ids
     */
    private function readingsOf(array $ids)
    {
        return FortuneReading::query()->where(function ($q) use ($ids) {
            $q->whereIn('facebook_user_id', $ids)->orWhereIn('platform_user_id', $ids);
        });
    }
}
