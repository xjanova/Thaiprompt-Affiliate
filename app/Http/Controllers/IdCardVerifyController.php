<?php

namespace App\Http\Controllers;

use App\Models\IdCard;
use App\Services\IdCardService;
use Illuminate\Http\Response;

/**
 * หน้าที่เปิดเมื่อสแกน QR บนบัตรสมาชิก/บัตรไรเดอร์ (ไม่ต้องล็อกอิน)
 *
 * ห้ามแคช เพื่อให้การระงับบัญชีและการออกรหัสใหม่มีผลทันที
 */
class IdCardVerifyController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(private readonly IdCardService $idCards) {}

    /**
     * ผลตรวจบัตร — ไม่พบรหัส = 404 พร้อมข้อความที่คนสแกนเข้าใจ
     */
    public function show(string $token): Response
    {
        $card = IdCard::where('token', $token)->first();
        $result = $card ? $this->idCards->verify($card, route('id-card.verify.photo', $token)) : ['valid' => false, 'label' => null];

        return response()->view('id-card.verify', ['result' => $result, 'checkedAt' => now()], $card ? 200 : 404)->withHeaders(self::NO_STORE);
    }

    /**
     * รูปเจ้าของบัตร — เฉพาะบัตรที่ยังใช้ได้
     */
    public function photo(string $token): Response
    {
        $card = IdCard::where('token', $token)->firstOrFail();
        abort_unless($this->idCards->verify($card, '')['valid'], 404);
        $jpeg = $this->idCards->photoJpeg($card->user, $card->type);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg'] + self::NO_STORE);
    }
}
