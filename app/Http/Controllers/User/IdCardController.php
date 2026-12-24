<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Services\BusinessCardService;
use App\Services\IdCardService;
use App\Services\RiderAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * บัตรสมาชิกและบัตรไรเดอร์ของเจ้าของบัญชี — ดู ดาวน์โหลด พิมพ์ แชร์ ได้อย่างเดียว แบบบัตรเปลี่ยนไม่ได้
 */
class IdCardController extends Controller
{
    public function __construct(
        private readonly IdCardService $idCards,
        private readonly BusinessCardService $cards,
        private readonly RiderAccountService $riders,
    ) {}

    /**
     * บัตรสมาชิก (user.ranks.id-card)
     */
    public function member(): View
    {
        $user = auth()->user()->load('currentRank');

        return view('user.virtual-id-card', [
            'user' => $user,
            'currentRank' => $user->currentRank,
            'hasPhoto' => $this->cards->photoSignature($user) !== null,
        ] + $this->cardView(IdCardService::MEMBER, (int) $user->currentRank?->level, $this->idCards->memberData($user, route('user.ranks.id-card.photo'))));
    }

    /**
     * บัตรไรเดอร์ (user.rider.card) — ยังไม่อนุมัติหรือถูกระงับ พาไปหน้าที่บอกสถานะ
     */
    public function rider(): View|RedirectResponse
    {
        $rider = $this->approvedRider();
        if (! $rider) {
            return redirect()->route('user.rider.dashboard')->with('error', 'บัตรไรเดอร์ใช้ได้เมื่อได้รับอนุมัติและบัญชีไรเดอร์ไม่ถูกระงับ');
        }

        return view('user.rider.card', ['rider' => $rider]
            + $this->cardView(IdCardService::RIDER, 0, $this->idCards->riderData($rider, route('user.rider.card.photo'))));
    }

    /** รูปบนบัตรสมาชิกของตัวเอง */
    public function memberPhoto(): Response
    {
        return $this->photo(IdCardService::MEMBER);
    }

    /** รูปบนบัตรไรเดอร์ของตัวเอง */
    public function riderPhoto(): Response
    {
        abort_unless($this->approvedRider(), 404);

        return $this->photo(IdCardService::RIDER);
    }

    private function photo(string $type): Response
    {
        $jpeg = $this->idCards->photoJpeg(auth()->user(), $type);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    private function approvedRider(): ?Rider
    {
        $rider = $this->riders->findForUser(auth()->user());

        return $rider?->status === 'approved' ? $rider : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{card: array<string, mixed>, fontsUrl: string}
     */
    private function cardView(string $type, int $level, array $data): array
    {
        return ['card' => $this->idCards->bundle($type, $level, $data), 'fontsUrl' => $this->idCards->fontsUrl()];
    }
}
