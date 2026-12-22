<?php

namespace App\Http\Controllers;

use App\Models\MemberBusinessCard;
use App\Models\MlmMember;
use App\Models\User;
use App\Services\BusinessCardService;
use Illuminate\Http\Response;

/**
 * บัตรแนะนำตัวแบบลิงก์สาธารณะ (ไม่ต้องล็อกอิน)
 *
 * ปิดลิงก์ เปลี่ยนลิงก์ หรือสมาชิกถูกระงับ = 404 ทั้งหน้า รูป และพรีวิว · ห้ามแคชเพื่อให้การปิดช่องมีผลทันที
 */
class BusinessCardShareController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(private readonly BusinessCardService $cards) {}

    /**
     * หน้าบัตรที่คนรับลิงก์เห็น
     */
    public function show(string $token): Response
    {
        [$card, $user, $member] = $this->find($token);

        $designs = $this->cards->designs();
        $data = $this->cards->publicPayload($card, $user, $member, route('business-card.photo', $token));
        $hasPreview = $card->preview_hash && $card->preview_hash === $this->cards->contentHash($card, $user, $member);

        $design = $designs[$card->design] ?? $designs[config('business_cards.default')];

        return response()->view('business-card.show', [
            'design' => $design,
            'fontsUrl' => $this->cards->fontsUrl([$design]),
            'logos' => $this->cards->logos(),
            'data' => $data,
            'pageUrl' => route('business-card.show', $token),
            'previewUrl' => $hasPreview
                ? route('business-card.preview', $token).'?v='.substr($card->preview_hash, 0, 12)
                : asset('images/brand/android-chrome-512.png'),
        ])->withHeaders(self::NO_STORE);
    }

    /**
     * รูปสมาชิก — ใช้ได้เฉพาะเมื่อเปิดช่องรูปอยู่
     */
    public function photo(string $token): Response
    {
        [$card, $user] = $this->find($token);
        abort_unless($this->cards->visibility($card->visible)['photo'], 404);

        $jpeg = $this->cards->photoJpeg($user, $card);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg'] + self::NO_STORE);
    }

    /**
     * รูปพรีวิวตอนแชร์ลิงก์ — ส่งเฉพาะเมื่อยังตรงกับข้อมูลที่เผยแพร่อยู่
     */
    public function preview(string $token): Response
    {
        [$card, $user, $member] = $this->find($token);
        abort_unless($card->preview_hash && $card->preview_hash === $this->cards->contentHash($card, $user, $member), 404);

        $jpeg = $this->cards->previewJpeg($card);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg'] + self::NO_STORE);
    }

    /**
     * @return array{0: MemberBusinessCard, 1: User, 2: MlmMember}
     */
    private function find(string $token): array
    {
        $card = MemberBusinessCard::with('user')->where('token', $token)->where('is_shared', true)->first();
        $member = $this->cards->memberFor($card?->user);
        abort_unless($card && $member, 404);

        return [$card, $card->user, $member];
    }
}
