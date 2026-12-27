<?php

namespace App\Services\Tax;

use App\Models\Setting;
use App\Services\Wallet\WalletIncomeSource;
use App\Support\Tax\ThaiTaxId;
use Illuminate\Support\Facades\Storage;

/**
 * ข้อมูลบริษัทผู้หักภาษี + คำอธิบายเงินได้ในหนังสือรับรอง 50 ทวิ (แอดมินตั้งที่หน้า หนังสือรับรอง 50 ทวิ)
 *
 * ยังกรอกไม่ครบ = ระบบไม่ออกเอกสาร รายการโอนรอไว้ก่อน แล้วออกให้เองเมื่อกรอกครบ
 */
class WithholdingPayer
{
    public const SETTING = 'withholding_certificate_payer';

    /** รายได้เช่าบอท ไม่ได้ผ่านกระเป๋า จึงไม่มีใน WalletIncomeSource */
    public const BOT_RENTAL = 'bot_rental';

    /** คำอธิบายเงินได้เริ่มต้นต่อที่มาของเงิน */
    public const DEFAULT_TEXTS = [
        WalletIncomeSource::GENERAL => 'ค่าบริการส่งเสริมการขายและค่าแนะนำ',
        WalletIncomeSource::FRESH => 'ยอดขายสินค้าผ่านแพลตฟอร์ม (ตลาดไทยพร้อม)',
        WalletIncomeSource::SHOP_NO_VAT => 'ยอดขายสินค้าผ่านแพลตฟอร์ม (ร้าน e-commerce)',
        WalletIncomeSource::SHOP => 'ยอดขายสินค้าผ่านแพลตฟอร์ม (ร้านจด VAT)',
        WalletIncomeSource::RIDER => 'ค่าจ้างขนส่งสินค้า',
        WalletIncomeSource::OWN => 'เงินที่เติมเองหรือได้คืน',
        self::BOT_RENTAL => 'ค่าบริการให้เช่าบอท',
    ];

    /**
     * @return array{name: string, tax_id: string, address: string, signer_name: string, signer_position: string, signature_path: ?string, texts: array<string, string>}
     */
    public function get(): array
    {
        $saved = Setting::get(self::SETTING, []);
        $saved = is_array($saved) ? $saved : [];

        return [
            'name' => (string) ($saved['name'] ?? ''),
            'tax_id' => (string) ($saved['tax_id'] ?? ''),
            'address' => (string) ($saved['address'] ?? ''),
            'signer_name' => (string) ($saved['signer_name'] ?? ''),
            'signer_position' => (string) ($saved['signer_position'] ?? ''),
            'signature_path' => $saved['signature_path'] ?? null,
            'texts' => array_merge(self::DEFAULT_TEXTS, array_filter(array_intersect_key((array) ($saved['texts'] ?? []), self::DEFAULT_TEXTS))),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(array $data): void
    {
        Setting::set(self::SETTING, json_encode(array_merge($this->get(), $data), JSON_UNESCAPED_UNICODE), 'json', 'tax');
    }

    /** ข้อมูลครบพอออกเอกสารหรือยัง */
    public function ready(): bool
    {
        $payer = $this->get();

        return $payer['name'] !== '' && $payer['address'] !== '' && $payer['signer_name'] !== '' && ThaiTaxId::isValid($payer['tax_id']);
    }

    public function text(string $source): string
    {
        return $this->get()['texts'][$source] ?? $this->get()['texts'][WalletIncomeSource::GENERAL];
    }

    /**
     * รูปลายเซ็นฝังในเอกสาร (ไฟล์อยู่ในที่เก็บส่วนตัว ไม่มีลิงก์ตรง) — null = เว้นที่ไว้เซ็นเอง
     */
    public static function signatureDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/'.(str_ends_with($path, '.png') ? 'png' : 'jpeg').';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }
}
