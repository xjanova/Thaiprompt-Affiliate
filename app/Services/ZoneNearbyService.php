<?php

namespace App\Services;

use App\Models\User;
use App\Models\ZoneClaim;
use App\Models\ZoneManagerProfile;

/**
 * เขตใกล้ตัวของผู้ใช้ทั่วไป (เจ้าของสั่ง 2026-12-25: "เห็นเฉพาะพื้นที่ตัวเองใกล้ๆ ตอนนั้น และร้องเรียน ติดต่อ แชทได้")
 *
 * 🔒 พิกัดที่ส่งมาใช้หาเขตครั้งนี้เท่านั้น ไม่บันทึกและไม่เขียนลง log
 * 🔒 คืนเฉพาะเขตรอบตัว ไม่ส่งรายชื่อผู้จัดการทั้งประเทศ
 */
class ZoneNearbyService
{
    public const OK = 'ok';

    /** ยังไม่รู้ว่าอยู่ไหน — ให้เปิดตำแหน่งหรือเลือกอำเภอเอง */
    public const NEED_PLACE = 'need_place';

    /** พิกัดอยู่นอกประเทศไทย */
    public const OUTSIDE = 'outside';

    /** เขตรอบ ๆ ที่แสดง ไม่รวมเขตที่ยืนอยู่ */
    public const NEIGHBOURS = 7;

    /** ไอดีแทนผู้จัดการเขตที่ไม่ได้อยู่ใกล้ (แอปรุ่นที่ใช้อยู่รับเฉพาะเลขบวก · ไม่มีผู้ใช้เลขนี้จริง) */
    public const HIDDEN_ID = 2147483647;

    public function __construct(
        private readonly ZoneMapService $zones,
        private readonly ZoneSuggestionService $places,
        private readonly ThaiAmphoeLocator $locator,
    ) {}

    /**
     * ผู้ใช้คนนี้ควรเห็นหน้า "ใกล้คุณ" แทนแผนที่ทั้งประเทศหรือไม่
     *
     * = ยังไม่ได้เป็นผู้จัดการเขต (ไม่อยู่ในรายชื่อ ไม่เคยลงชื่อ/จอง) และไม่ใช่ซูเปอร์แอดมินหรือ CEO
     * ช่วงที่เปิดให้ทุกคนจองได้ คนกลุ่มนี้ยังไปหน้าจองได้จากปุ่มในหน้า
     */
    public function isVisitor(User $user): bool
    {
        if ($this->zones->isApproved($user) || app(ZoneAppointmentService::class)->canManage($user)) {
            return false;
        }

        return ! ($this->zones->canManage($user)
            && (ZoneManagerProfile::query()->where('user_id', $user->id)->exists() || ZoneClaim::query()->where('user_id', $user->id)->exists()));
    }

    /**
     * เขตที่อยู่ตอนนี้ + เขตรอบ ๆ พร้อมผู้จัดการเขต
     *
     * ลำดับที่ใช้หา: พิกัดจากเครื่อง → อำเภอที่เลือกเอง → ที่อยู่จัดส่ง/ร้านของตัวเอง
     *
     * @return array<string, mixed>
     */
    public function find(User $user, #[\SensitiveParameter] ?float $lat = null, #[\SensitiveParameter] ?float $lng = null, ?string $picked = null): array
    {
        $index = $this->zones->amphoeIndexOrFail();

        if ($lat !== null && $lng !== null) {
            $code = $this->locator->fromPoint($lat, $lng);
            if ($code === null) {
                return ['status' => self::OUTSIDE];
            }
            $from = 'gps';
        } elseif ($picked !== null && isset($index[$picked])) {
            [$code, $from] = [$picked, 'picked'];
        } elseif ($home = $this->places->home($user)) {
            [$code, $from] = [$home['code'], $home['from']];
        } else {
            return ['status' => self::NEED_PLACE];
        }

        $around = $this->places->around($code, self::NEIGHBOURS);
        $codes = array_map('strval', array_keys($around));
        $owners = $this->zones->visibleClaims()->whereIn('amp_code', $codes)->pluck('user_id', 'amp_code');
        $profiles = ZoneManagerProfile::query()->with('user')->whereIn('user_id', $owners->unique()->values())->get()->keyBy('user_id');
        $shops = $this->places->shopCounts($codes);

        $zones = array_map(fn (string $c) => [
            'code' => $c,
            'name' => $index[$c][0],
            'province' => $index[$c][2],
            'pro_code' => $index[$c][1],
            'label' => $this->locator->label($c),
            'km' => (int) round($around[$c]),
            'shops' => $shops[$c] ?? 0,
            'manager' => $profiles->has($owners[$c] ?? 0) ? (int) $owners[$c] : null,
        ], $codes);

        return [
            'status' => self::OK,
            'from' => $from,
            'here' => $code,
            'zones' => $zones,
            'managers' => $profiles->map(fn (ZoneManagerProfile $p) => array_diff_key(
                $this->zones->managerRow($p, 0),
                ['count' => 0, 'provinces' => 0]
            ))->values()->all(),
        ];
    }

    /**
     * ข้อมูลแผนที่ทั้งประเทศ (ZoneMapService::mapPayload) สำหรับผู้ใช้ทั่วไป — ใช้กับแอป และหน้าจองช่วงที่เปิดให้ทุกคนจอง
     *
     * เห็นว่าเขตไหนว่างหรือมีผู้ดูแลแล้วได้ (จองได้ถูกเขต) แต่ชื่อ รูป และออฟฟิศของผู้จัดการเห็นเฉพาะเขตใกล้ที่อยู่ของตัวเอง
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function maskPayload(User $user, array $payload): array
    {
        if (! $this->isVisitor($user)) {
            return $payload;
        }

        $home = $this->places->home($user);
        $near = $home ? array_intersect_key($payload['claims'], $this->places->around($home['code'], self::NEIGHBOURS)) : [];
        $known = array_flip(array_values($near));
        $hidden = 0;
        foreach ($payload['claims'] as $code => $userId) {
            if (! isset($near[$code])) {
                $payload['claims'][$code] = self::HIDDEN_ID;
                $hidden++;
            }
        }

        $payload['managers'] = array_values(array_map(
            fn (array $m) => ['count' => count(array_keys($near, $m['id']))] + $m,
            array_filter($payload['managers'], fn (array $m) => isset($known[$m['id']]))
        ));
        if ($hidden > 0) {
            $payload['managers'][] = [
                'id' => self::HIDDEN_ID, 'name' => 'มีผู้ดูแลแล้ว', 'photo' => '', 'color' => '#64748B',
                'count' => $hidden, 'provinces' => [], 'office' => null, 'hidden' => true,
            ];
        }

        return $payload;
    }
}
