<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Services\BusinessCardService;
use App\Services\IdCardService;
use App\Services\RiderAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * บัตรสมาชิกและบัตรไรเดอร์ของเจ้าของบัญชี — ดู ดาวน์โหลด พิมพ์ แชร์ และจัดตำแหน่งรูปของตัวเองได้ แบบบัตรเปลี่ยนไม่ได้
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
            'card' => $this->idCards->memberBundle($user),
            // QR บนบัตรนี้ใช้ตรวจสอบบัตร ไม่ใช่ลิงก์สมัคร → บอกทางไปลิงก์แนะนำให้คนที่ชวนเพื่อนได้
            'canInvite' => $this->cards->memberFor($user) !== null,
            'fontsUrl' => $this->idCards->fontsUrl(),
        ]);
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

        return view('user.rider.card', [
            'rider' => $rider,
            'card' => $this->idCards->riderBundle($rider),
            'fontsUrl' => $this->idCards->fontsUrl(),
        ]);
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

    /** บันทึกซูมและตำแหน่งรูปบนบัตรสมาชิก (user.ranks.id-card.crop) */
    public function memberCrop(Request $request): JsonResponse
    {
        return $this->crop($request, IdCardService::MEMBER);
    }

    /** บันทึกซูมและตำแหน่งรูปบนบัตรไรเดอร์ (user.rider.card.crop) */
    public function riderCrop(Request $request): JsonResponse
    {
        abort_unless($this->approvedRider(), 404);

        return $this->crop($request, IdCardService::RIDER);
    }

    private function crop(Request $request, string $type): JsonResponse
    {
        $crop = $request->validate([
            'z' => ['required', 'numeric', 'between:1,4'],
            'x' => ['required', 'numeric', 'between:0,1'],
            'y' => ['required', 'numeric', 'between:0,1'],
        ]);

        return $this->idCards->savePhotoCrop($request->user(), $type, $crop)
            ? response()->json(['success' => true, 'message' => 'บันทึกตำแหน่งรูปแล้ว'])
            : response()->json(['success' => false, 'message' => 'บัตรยังไม่มีรูปให้ปรับ'], 422);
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
}
