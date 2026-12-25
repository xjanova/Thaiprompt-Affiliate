<?php

namespace App\Services\Eve\Product;

use App\Services\Seller\ProductVariantService;

/**
 * แปลงตัวเลือกเสริมที่ร้านบอก (ใส่ไข่ +10 / พิเศษ +20) เป็นโครงสร้างจริงของแต่ละตลาด
 *
 * - ตลาดไทยพร้อม: กลุ่ม "ขนาด" เลือก 1 อย่าง + กลุ่ม "เพิ่มท็อปปิ้ง" เลือกได้หลายอย่าง
 * - ร้าน e-commerce: เลือกได้กลุ่มละ 1 แบบเท่านั้น จึงทำท็อปปิ้งเป็นชุด (ไข่ / ชีส / ไข่ + ชีส)
 */
final class ProductOptionPlanner
{
    public const SIZE_GROUP = 'ขนาด';

    public const TOPPING_GROUP = 'เพิ่มท็อปปิ้ง';

    public const BASE_SIZE = 'ธรรมดา';

    public const NO_TOPPING = 'ไม่เพิ่ม';

    /** ท็อปปิ้งไม่เกินเท่านี้ = ทำให้เลือกรวมกันได้ทุกแบบ */
    private const FULL_COMBO_TOPPINGS = 3;

    /**
     * กลุ่มตัวเลือกของตลาดไทยพร้อม (รูปแบบเดียวกับ option_groups ในหน้าลงขาย)
     *
     * @param  array<int, array{name: string, price: float|int, kind: string}>  $addons
     * @return array<int, array<string, mixed>>
     */
    public function freshGroups(array $addons): array
    {
        [$sizes, $toppings] = $this->split($addons);
        $groups = [];
        if ($sizes !== []) {
            $groups[] = [
                'name' => self::SIZE_GROUP,
                'selection_type' => 'single',
                'is_required' => true,
                'min_select' => 1,
                'max_select' => 1,
                'options' => $this->options(array_merge([$this->base($sizes)], $sizes)),
            ];
        }
        if ($toppings !== []) {
            $groups[] = [
                'name' => self::TOPPING_GROUP,
                'selection_type' => 'multi',
                'is_required' => false,
                'min_select' => 0,
                'max_select' => null,
                'options' => $this->options($toppings),
            ];
        }

        return $groups;
    }

    /**
     * ตัวเลือกของร้าน e-commerce (รูปแบบเดียวกับ variants_json ในหน้าเพิ่มสินค้า) — null = ไม่มีตัวเลือก
     *
     * @return array{payload: array<string, mixed>, count: int, each: int, partial: bool}|null
     */
    public function shopVariants(array $addons, float $price, int $quantity): ?array
    {
        [$sizes, $toppings] = $this->split($addons);
        $groups = [];
        if ($sizes !== []) {
            $groups[] = [self::SIZE_GROUP, array_merge([$this->base($sizes)], $sizes)];
        }
        $partial = false;
        if ($toppings !== []) {
            [$sets, $partial] = $this->toppingSets($toppings, max(1, count($groups[0][1] ?? [1])));
            $groups[] = [self::TOPPING_GROUP, array_merge([['name' => self::NO_TOPPING, 'price' => 0]], $sets)];
        }
        if ($groups === []) {
            return null;
        }

        $combos = [['values' => [], 'price' => $price]];
        foreach ($groups as [, $values]) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($values as $value) {
                    $next[] = ['values' => [...$combo['values'], $value['name']], 'price' => round($combo['price'] + (float) $value['price'], 2)];
                }
            }
            $combos = $next;
        }

        // แต่ละแบบมีสต็อกของตัวเอง → แบ่งเท่า ๆ กัน เศษให้แบบแรก ๆ (รวมแล้วไม่เกินของจริง ขายเกินไม่ได้)
        $count = count($combos);
        $each = intdiv($quantity, $count);
        $rest = $quantity % $count;

        return [
            'payload' => [
                'enabled' => true,
                'options' => array_map(fn ($g) => ['name' => $g[0], 'values' => array_column($g[1], 'name')], $groups),
                'rows' => array_map(fn ($combo, $i) => $combo + ['stock' => $each + ($i < $rest ? 1 : 0), 'active' => true], $combos, array_keys($combos)),
            ],
            'count' => $count,
            'each' => $each,
            'partial' => $partial,
        ];
    }

    /** @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} [ขนาด, ท็อปปิ้ง] */
    private function split(array $addons): array
    {
        $sizes = array_values(array_filter($addons, fn ($a) => ($a['kind'] ?? '') === 'size'));

        return [$sizes, array_values(array_filter($addons, fn ($a) => ($a['kind'] ?? '') !== 'size'))];
    }

    /** ขนาดตั้งต้น — ร้านตั้งชื่อ "ธรรมดา" เองแล้วมีราคาเพิ่ม ใช้ชื่ออื่นกันซ้ำ */
    private function base(array $sizes): array
    {
        return ['name' => in_array(self::BASE_SIZE, array_column($sizes, 'name'), true) ? 'ปกติ' : self::BASE_SIZE, 'price' => 0];
    }

    /** @return array<int, array{name: string, price_delta: float}> */
    private function options(array $items): array
    {
        return array_map(fn ($a) => ['name' => (string) $a['name'], 'price_delta' => round((float) $a['price'], 2)], $items);
    }

    /**
     * ชุดท็อปปิ้งที่เลือกได้ — ใส่ทุกแบบถ้าไม่เกินเพดานของระบบ ไม่งั้นเหลือทีละอย่าง
     *
     * @return array{0: array<int, array{name: string, price: float}>, 1: bool} [ชุด, true = เลือกรวมกันได้ไม่ครบ]
     */
    private function toppingSets(array $toppings, int $sizeCount): array
    {
        $single = array_map(fn ($t) => ['name' => (string) $t['name'], 'price' => (float) $t['price']], $toppings);
        $n = count($toppings);
        if ($n === 1) {
            return [$single, false];
        }
        if ($n > self::FULL_COMBO_TOPPINGS) {
            return [$single, true];
        }

        $sets = [];
        foreach (range(1, (1 << $n) - 1) as $mask) {
            $picked = array_values(array_filter($toppings, fn ($i) => (bool) ($mask & (1 << $i)), ARRAY_FILTER_USE_KEY));
            $sets[] = ['name' => implode(' + ', array_column($picked, 'name')), 'price' => (float) array_sum(array_column($picked, 'price')), 'size' => count($picked)];
        }
        usort($sets, fn ($a, $b) => $a['size'] <=> $b['size']);

        $tooLong = array_filter($sets, fn ($s) => mb_strlen($s['name']) > ProductVariantService::MAX_VALUE);
        if ($tooLong !== [] || (count($sets) + 1) * $sizeCount > ProductVariantService::MAX_COMBINATIONS) {
            return [$single, true];
        }

        return [array_map(fn ($s) => ['name' => $s['name'], 'price' => $s['price']], $sets), false];
    }
}
