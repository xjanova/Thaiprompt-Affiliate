<?php

namespace App\Services\Qr;

/**
 * ตรวจและทำความสะอาดเนื้อหาของ QR — ฝั่งเซิร์ฟเวอร์ไม่เชื่อค่าที่เบราว์เซอร์ส่งมา
 */
final class QrContent
{
    /** ชนิดเนื้อหาที่สร้าง QR ได้ (barcode ใช้ชื่อรูปแบบบาร์โค้ดแทน) */
    public const QR_FORMATS = ['url', 'product', 'shop', 'referral', 'text', 'phone', 'line', 'email', 'sms', 'wifi', 'vcard', 'map'];

    /** ชนิดที่ปลายทางเป็นหน้าเว็บ จึงทำเป็นลิงก์ติดตามได้ */
    public const LINK_FORMATS = ['url', 'product', 'shop', 'referral', 'line', 'map'];

    /** ชนิดที่ต้องมีสินค้าหรือร้านของเจ้าของรองรับ */
    public const SOURCE_FORMATS = ['product', 'shop', 'referral'];

    public const BARCODE_FORMATS = ['CODE128', 'EAN13', 'EAN8', 'UPC', 'CODE39', 'ITF14', 'MSI', 'pharmacode'];

    /** QR รุ่นใหญ่สุดเก็บได้ 2,953 ไบต์ ใหญ่กว่านี้พิมพ์แล้วกล้องอ่านไม่ออก */
    public const MAX_BYTES = 1500;

    /**
     * ลิงก์ที่ใช้ได้ (http/https เท่านั้น) — รับลิงก์ภาษาไทยและลิงก์ที่ไม่ได้พิมพ์ https://
     *
     * @return string|null null = ไม่ใช่ลิงก์ที่ปลอดภัย
     */
    public static function url(mixed $raw): ?string
    {
        $url = trim(is_string($raw) ? $raw : '');
        if ($url === '' || preg_match('/[\s\x00-\x1f\x7f\\\\]/u', $url) === 1) {
            return null;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) !== 1 || preg_match('#^[a-z0-9.-]+:\d+(/|$)#i', $url) === 1) {
            $url = 'https://'.ltrim($url, '/');
        }

        // โดเมนภาษาไทย → punycode · ตัวอักษรไทยในพาธ → %E0…
        if (preg_match('#^(https?)://([^/?\#]+)(.*)$#iu', $url, $m) !== 1) {
            return null;
        }
        [, $scheme, $host, $rest] = $m;
        if (str_contains($host, '@')) {
            return null; // https://ธนาคาร.com@เว็บหลอก/ → หลอกตาได้
        }
        if (preg_match('/[^\x20-\x7e]/', $host) === 1) {
            $port = preg_match('/:(\d+)$/', $host, $p) === 1 ? ':'.$p[1] : '';
            $name = $port === '' ? $host : substr($host, 0, -strlen($port));
            $ascii = function_exists('idn_to_ascii') ? idn_to_ascii($name, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : false;
            if (! is_string($ascii) || $ascii === '') {
                return null;
            }
            $host = $ascii.$port;
        }
        $rest = (string) preg_replace_callback('/[^\x21-\x7e]+/u', fn (array $c) => rawurlencode($c[0]), $rest);
        $url = strtolower($scheme).'://'.strtolower($host).$rest;

        if (strlen($url) > self::MAX_BYTES || filter_var($url, FILTER_VALIDATE_URL) === false || ! str_contains($host, '.') && ! str_starts_with($host, 'localhost')) {
            return null;
        }

        return $url;
    }

    /**
     * เนื้อหาของชนิดที่ไม่ใช่ลิงก์: ต้องขึ้นต้นตามมาตรฐานของชนิดนั้น
     */
    public static function plain(string $format, mixed $raw): ?string
    {
        $text = is_string($raw) ? trim(str_replace("\0", '', $raw)) : '';
        if ($text === '' || strlen($text) > self::MAX_BYTES) {
            return null;
        }

        $pattern = match ($format) {
            'phone' => '/^tel:\+?[0-9]{3,15}$/',
            'sms' => '/^SMSTO:\+?[0-9]{3,15}:/i',
            'email' => '/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i',
            'wifi' => '/^WIFI:/',
            'vcard' => '/^BEGIN:VCARD\r?\n/',
            'text' => '/^/',
            default => null,
        };

        return $pattern !== null && preg_match($pattern, $text) === 1 ? $text : null;
    }

    /**
     * ตัวเลข/ตัวอักษรของบาร์โค้ด — ความยาวและตัวอักษรต้องตรงรูปแบบ
     */
    public static function barcode(string $format, mixed $raw): ?string
    {
        $code = is_string($raw) ? trim($raw) : '';
        $pattern = match ($format) {
            'CODE128' => '/^[\x20-\x7e]{1,48}$/',
            'EAN13' => '/^\d{12,13}$/',
            'EAN8' => '/^\d{7,8}$/',
            'UPC' => '/^\d{11,12}$/',
            'CODE39' => '/^[0-9A-Z\-. $\/+%]{1,40}$/',
            'ITF14' => '/^\d{13,14}$/',
            'MSI' => '/^\d{1,30}$/',
            'pharmacode' => '/^\d{1,6}$/',
            default => null,
        };

        return $pattern !== null && preg_match($pattern, $code) === 1 ? $code : null;
    }
}
