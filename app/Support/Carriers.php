<?php

namespace App\Support;

use App\Models\ShippingProvider;

/**
 * บริษัทขนส่ง: ชื่อที่เขียนต่างกันหลายแบบ ("Flash TH TAP", "J&T Express TH") → รหัสเดียว และลิงก์ติดตามพัสดุของเจ้านั้น
 *
 * ลิงก์ทุกอันลองเปิดจริงเมื่อ 2026-12-29 · SCG กับ Lazada เปิดหน้าติดตามได้ แต่ลูกค้าต้องวางเลขเอง
 */
final class Carriers
{
    public const URLS = [
        'thaipost' => 'https://track.thailandpost.co.th/?trackNumber={tracking_number}',
        // Kerry เปลี่ยนชื่อเป็น KEX เว็บเดิมปิดแล้ว
        'kerry' => 'https://th.kex-express.com/th/track/?track={tracking_number}',
        'flash' => 'https://www.flashexpress.co.th/fle/tracking?se={tracking_number}',
        'jt' => 'https://www.jtexpress.co.th/service/track?waybillNo={tracking_number}',
        'ninja' => 'https://www.ninjavan.co/th-th/tracking?id={tracking_number}',
        'scg' => 'https://www.scgexpress.co.th/tracking/?refNo={tracking_number}',
        'best' => 'https://www.best-inc.co.th/track?bills={tracking_number}',
        'dhl' => 'https://www.dhl.com/th-th/home/tracking.html?tracking-id={tracking_number}',
        'shopee' => 'https://spx.co.th/track?{tracking_number}',
        'lazada' => 'https://logistics.lazada.co.th/tracking?trackingNumber={tracking_number}',
    ];

    /** คำที่บอกว่าเป็นเจ้าไหน · Lazada อยู่ท้ายสุด เพราะชื่อของ Lazada อาจมีชื่อขนส่งจริงอยู่ด้วย */
    private const WORDS = [
        'thaipost' => '/thai(land)? ?post|ไปรษณีย์|\bems\b/u',
        'kerry' => '/kerry|\bkex\b|เคอรี่/u',
        'flash' => '/flash|แฟลช/u',
        'jt' => '/\bj ?(&|and|n)? ?t(\b|express)/u',
        'ninja' => '/ninja|นินจา/u',
        'scg' => '/\bscg/u',
        'best' => '/\bbest(\b|express|inc)/u',
        'dhl' => '/\bdhl/u',
        'shopee' => '/shopee|\bspx/u',
        'lazada' => '/lazada|\blex\b|\blel\b/u',
    ];

    /** รหัสในตาราง shipping_providers ที่ไม่ตรงกับรหัสในคลาสนี้ */
    private const PROVIDER_CODES = ['jt' => 'JNT'];

    /** ไม่รู้จัก = null ห้ามเดา ลิงก์ผิดเจ้าทำให้ลูกค้าคิดว่าของหาย */
    public static function code(?string $name): ?string
    {
        $name = trim((string) preg_replace('/[\s_.\-]+/u', ' ', mb_strtolower((string) $name)));
        if ($name === '') {
            return null;
        }

        return array_key_first(array_filter(self::WORDS, fn (string $words) => preg_match($words, $name) === 1));
    }

    public static function link(?string $name, ?string $number): ?string
    {
        return self::fill(self::URLS[self::code($name)] ?? null, $number);
    }

    public static function fill(?string $url, ?string $number): ?string
    {
        $number = trim((string) $number);

        return blank($url) || $number === '' ? null : str_replace('{tracking_number}', rawurlencode($number), $url);
    }

    /** แถวของเจ้านี้ในตารางขนส่งที่เปิดใช้อยู่ */
    public static function provider(?string $name): ?ShippingProvider
    {
        $code = self::code($name);

        return $code === null ? null : ShippingProvider::active()->where('code', self::PROVIDER_CODES[$code] ?? strtoupper($code))->first();
    }
}
