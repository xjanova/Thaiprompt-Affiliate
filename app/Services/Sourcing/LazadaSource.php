<?php

namespace App\Services\Sourcing;

/**
 * แปลข้อมูลจากหน้า Lazada (ที่ส่วนขยายอ่านจาก Chrome จริง) ให้เป็นรูปแบบกลาง
 *
 * ราคาในหน้ารายการรวมคูปองแล้ว จึงใช้คัดของเท่านั้น · ราคาทุนจริงมาจากหน้าสินค้า แยกตามตัวเลือก
 */
class LazadaSource implements SourcingPlatform
{
    private const IMAGE_HOSTS = ['lazcdn.com', 'slatic.net', 'lazada.co.th', 'alicdn.com'];

    public function key(): string
    {
        return 'lazada';
    }

    public function label(): string
    {
        return 'Lazada';
    }

    public function parseUrl(string $url): ?array
    {
        $url = trim(str_starts_with($url, '//') ? 'https:'.$url : $url);
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($host, ['www.lazada.co.th', 'lazada.co.th', 'm.lazada.co.th'], true)
            || ! preg_match('/-i(\d{5,20})(?:-s\d+)?\.html$/', (string) ($parts['path'] ?? ''), $m)) {
            return null;
        }

        return ['url' => "https://www.lazada.co.th/products/pdp-i{$m[1]}.html", 'item_id' => $m[1]];
    }

    public function imageUrl(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        $url = str_starts_with($url, '//') ? 'https:'.$url : $url;
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user']) || strlen($url) > 250) {
            return null;
        }
        foreach (self::IMAGE_HOSTS as $allowed) {
            if ($host === $allowed || str_ends_with($host, '.'.$allowed)) {
                // ตัดส่วนย่อรูปท้ายชื่อไฟล์ (.jpg_200x200q80.jpg) ให้ได้รูปเต็ม
                return preg_replace('/\.(jpg|jpeg|png|webp)_\d+x\d+q?\d*\.(jpg|jpeg|png|webp)(_\.webp)?$/i', '.$1', explode('?', $url)[0]);
            }
        }

        return null;
    }

    public function listing(array $data): array
    {
        $out = [];
        foreach ((array) ($data['items'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (string) $this->scalar($row['itemId'] ?? '');
            $name = $this->text($row['name'] ?? '', 255);
            $price = $this->money($row['price'] ?? 0);
            if (! preg_match('/^\d{5,20}$/', $id) || $name === '' || $price <= 0) {
                continue;
            }
            // สินค้า LazSelects ซื้อได้ในแอป Lazada เท่านั้น หน้าเว็บเปิดไม่ได้
            $appOnly = false;
            foreach ((array) ($row['icons'] ?? []) as $icon) {
                $text = mb_strtolower($this->text(is_array($icon) ? ($icon['text'] ?? '') : $icon, 100));
                $appOnly = $appOnly || str_contains($text, 'selected by lazada') || str_contains($text, 'lazselect');
            }
            $out[] = [
                'item_id' => $id,
                'name' => $name,
                'price' => $price,
                'sold' => self::soldCount($this->text($row['itemSoldCntShow'] ?? '', 60)),
                'rating' => round((float) $this->scalar($row['ratingScore'] ?? 0), 2),
                'in_stock' => ! array_key_exists('inStock', $row) || filter_var($row['inStock'], FILTER_VALIDATE_BOOLEAN),
                'app_only' => $appOnly,
                'url' => "https://www.lazada.co.th/products/pdp-i{$id}.html",
                'image' => $this->imageUrl($row['image'] ?? null),
                'seller' => $this->text($row['sellerName'] ?? '', 200),
            ];
        }

        return $out;
    }

    /**
     * @example soldCount('408.2K sold*') → 408200 · soldCount('ขายแล้ว 1.5 หมื่น ชิ้น') → 15000
     */
    public static function soldCount(string $text): int
    {
        if (! preg_match('/([\d.,]+)\s*(k|m|พัน|หมื่น|แสน|ล้าน)?/iu', $text, $m)) {
            return 0;
        }
        $unit = ['k' => 1e3, 'พัน' => 1e3, 'หมื่น' => 1e4, 'แสน' => 1e5, 'm' => 1e6, 'ล้าน' => 1e6][mb_strtolower($m[2] ?? '')] ?? 1;

        return (int) round(min(2e9, (float) str_replace(',', '', $m[1]) * $unit));
    }

    public function product(array $data): array
    {
        $f = is_array($data['fields'] ?? null) ? $data['fields'] : [];
        $info = is_array($f['skuInfos'] ?? null) ? $f['skuInfos'] : [];
        $base = $f['productOption']['skuBase'] ?? [];
        $name = $this->text($f['product']['title'] ?? '', 255);
        if ($name === '' || $info === []) {
            throw new SourcingException('หน้าสินค้าไม่มีชื่อหรือราคา อ่านข้อมูลไม่ครบ');
        }

        $props = [];
        foreach ((array) ($base['properties'] ?? []) as $p) {
            if (! is_array($p)) {
                continue;
            }
            $values = [];
            foreach ((array) ($p['values'] ?? []) as $v) {
                if (is_array($v)) {
                    $values[(string) $this->scalar($v['vid'] ?? '')] = [$this->text($v['name'] ?? '', 200), $this->imageUrl($v['image'] ?? null)];
                }
            }
            $props[(string) $this->scalar($p['pid'] ?? '')] = ['name' => $this->text($p['name'] ?? '', 100) ?: 'แบบ', 'values' => $values];
        }

        $paths = [];
        foreach ((array) ($base['skus'] ?? []) as $s) {
            if (is_array($s)) {
                $paths[(string) $this->scalar($s['skuId'] ?? '')] = (string) $this->scalar($s['propPath'] ?? '');
            }
        }

        $itemId = (string) $this->scalar($f['primaryKey']['itemId'] ?? '');
        $skus = [];
        foreach ($info as $key => $row) {
            // คีย์ "0" คือสำเนาของตัวเลือกเริ่มต้น
            if (! is_array($row) || (string) $key === '0' && count($info) > 1) {
                continue;
            }
            $id = (string) $this->scalar($row['skuId'] ?? $key);
            $price = $this->money($row['price']['salePrice']['value'] ?? 0);
            if (! preg_match('/^\d{1,25}$/', $id) || isset($skus[$id]) || $price <= 0) {
                continue;
            }
            $itemId = $itemId ?: (string) $this->scalar($row['itemId'] ?? '');

            $values = [];
            $image = null;
            foreach (array_filter(explode(';', $paths[$id] ?? '')) as $pair) {
                [$pid, $vid] = array_pad(explode(':', $pair, 2), 2, '');
                if (isset($props[$pid]['values'][$vid])) {
                    $values[$pid] = $props[$pid]['values'][$vid][0];
                    $image ??= $props[$pid]['values'][$vid][1];
                }
            }

            $blocked = filter_var($row['operation']['disable'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $max = $row['quantity']['limit']['max'] ?? null;
            $skus[$id] = [
                'sku_id' => $id,
                'values' => array_values(array_replace(array_fill_keys(array_keys($props), ''), $values)),
                'price' => $price,
                'original' => $this->money($row['price']['originalPrice']['value'] ?? 0),
                // Lazada บอกแค่ "ซื้อได้สูงสุดกี่ชิ้นต่อครั้ง" ใช้เป็นสต็อกของเรา จะได้ไม่ขายเกินที่สั่งได้
                'stock' => $blocked ? 0 : max(0, min(1000, is_numeric($max) ? (int) $max : 1)),
                'image' => $this->imageUrl($row['image'] ?? null) ?? $image,
                'shipping' => $this->shipping($f['deliveryOptions'][$id] ?? $f['deliveryOptions']['0'] ?? []),
            ];
        }
        if ($skus === [] || ! preg_match('/^\d{5,20}$/', $itemId)) {
            throw new SourcingException('หน้าสินค้าไม่มีราคาที่ใช้ได้');
        }

        $images = [];
        foreach ((array) ($f['skuGalleries'] ?? []) as $gallery) {
            foreach ((array) $gallery as $img) {
                if (is_array($img) && ($img['type'] ?? 'img') !== 'video') {
                    $images[] = $this->imageUrl($img['src'] ?? $img['poster'] ?? null);
                }
            }
        }
        $images = array_slice(array_values(array_unique(array_filter([...$images, ...array_column($skus, 'image')]))), 0, 10);

        $categories = [];
        foreach ([$f['tracking']['pdt_category'] ?? null, ...array_column($info, 'categoryId')] as $c) {
            foreach (is_array($c) ? $c : [$c] as $id) {
                $categories[] = (string) $this->scalar($id);
            }
        }

        return [
            'item_id' => $itemId,
            'url' => "https://www.lazada.co.th/products/pdp-i{$itemId}.html",
            'name' => $name,
            'description' => is_string($f['product']['desc'] ?? null) ? $f['product']['desc'] : '',
            'brand' => $this->text($f['product']['brand']['name'] ?? '', 100) ?: null,
            'seller' => $this->text($f['seller']['name'] ?? '', 200) ?: null,
            'rating' => round((float) $this->scalar($f['product']['rating']['score'] ?? $f['review']['ratings']['average'] ?? 0), 2),
            'category_ids' => array_values(array_unique(array_filter($categories))),
            'images' => $images,
            'groups' => array_column($props, 'name'),
            'skus' => array_values($skus),
            'price_seconds' => $this->flashSeconds($f['flashSale'] ?? null),
        ];
    }

    /** อีกกี่วินาทีราคา Flash Sale จะจบ (ตัวเลือกที่จบก่อน) · null = ไม่มี Flash Sale ที่กำลังขาย */
    private function flashSeconds(mixed $sales): ?int
    {
        $left = [];
        foreach ((array) $sales as $sale) {
            $end = is_array($sale) ? $this->scalar($sale['end'] ?? null) : null;
            $start = is_array($sale) ? $this->scalar($sale['start'] ?? 0) : 0;
            if (is_numeric($end) && $end > 0 && $end < 60 * 86400 * 1000 && (float) $start <= 0) {
                $left[] = (int) ceil($end / 1000);
            }
        }

        return $left === [] ? null : min($left);
    }

    /** ค่าส่งแบบถูกสุดที่เลือกได้ (แถวที่เป็นบริการเสริม เช่น เก็บเงินปลายทาง ไม่ใช่ค่าส่ง) */
    private function shipping(mixed $options): float
    {
        $fees = [];
        foreach ((array) $options as $o) {
            if (is_array($o) && ($o['dataType'] ?? 'delivery') === 'delivery' && is_numeric($o['feeValue'] ?? null)) {
                $fees[] = max(0.0, (float) $o['feeValue']);
            }
        }

        return $fees === [] ? 0.0 : round(min($fees), 2);
    }

    private function money(mixed $v): float
    {
        $n = (float) preg_replace('/[^\d.]/', '', (string) $this->scalar($v));

        return $n > 0 && $n < 10000000 ? round($n, 2) : 0.0;
    }

    private function scalar(mixed $v): string|int|float|bool
    {
        return is_scalar($v) ? $v : '';
    }

    private function text(mixed $v, int $max): string
    {
        $v = html_entity_decode(strip_tags((string) $this->scalar($v)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return mb_substr(trim((string) preg_replace('/[\s\x00-\x1F]+/u', ' ', $v)), 0, $max);
    }
}
