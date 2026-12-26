<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MemberBusinessCard;
use App\Models\User;
use App\Services\BusinessCardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * บัตรแนะนำตัวอิเล็กทรอนิกส์ — หน้าของเจ้าของบัตร
 *
 * ทุก endpoint ทำงานกับบัตรของคนที่ล็อกอินเท่านั้น ไม่รับ id หรือ token ของบัตรจากภายนอก
 */
class BusinessCardController extends Controller
{
    private const NO_INCOME = 'ข้อความบนบัตรห้ามกล่าวถึงรายได้ กำไร หรือผลตอบแทน';

    public function __construct(private readonly BusinessCardService $cards) {}

    /**
     * หน้าเลือกแบบ เปิด/ปิดข้อมูล แชร์ และดาวน์โหลด
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $member = $this->cards->memberFor($user);
        if (! $member) {
            return redirect()->route('user.dashboard')
                ->with('info', 'บัตรแนะนำตัวใช้ได้เมื่อคุณเป็นสมาชิกสายงานที่ใช้งานอยู่');
        }

        $card = $this->cards->cardFor($user);
        $url = $this->cards->inviteUrl($member);

        return view('user.business-card.index', [
            'designs' => $this->cards->designs(),
            'categories' => config('business_cards.categories'),
            'logos' => $this->cards->logos(),
            'fontsUrl' => $this->cards->fontsUrl(config('business_cards.designs')),
            'state' => [
                'design' => array_key_exists($card->design, config('business_cards.designs')) ? $card->design : config('business_cards.default'),
                'title' => (string) $card->title,
                'line_id' => (string) $card->line_id,
                'visible' => $this->cards->visibility($card->visible),
                'layout' => $this->cards->layout($card->layout),
                'is_shared' => (bool) $card->is_shared,
            ],
            'values' => ['name' => trim((string) $user->name)] + $this->cards->values($user, $card, $member) + [
                'photo' => $this->photoUrl($user, $card),
                'url' => $url,
                'qr' => $this->cards->qrMatrix($url),
            ],
            'defaultTitle' => $this->cards->defaultTitle($member),
            'customPhoto' => (bool) $card->photo_path,
            'share' => $this->shareInfo($card, $user),
        ]);
    }

    /**
     * บันทึกแบบบัตรและช่องที่เปิดเผย
     */
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->cards->memberFor($user), 403, 'บัญชีนี้ยังใช้บัตรแนะนำตัวไม่ได้');

        $data = $request->validate([
            'design' => ['required', 'string', Rule::in(array_keys(config('business_cards.designs')))],
            'title' => ['nullable', 'string', 'max:60', function ($attribute, $value, $fail) {
                if (BusinessCardService::claimsIncome((string) $value)) {
                    $fail(self::NO_INCOME);
                }
            }],
            'line_id' => ['nullable', 'string', 'max:40', 'regex:/^@?[A-Za-z0-9._\-]{2,39}$/'],
            'visible' => ['required', 'array'],
            'visible.*' => ['boolean'],
            'layout' => ['nullable', 'array'],
            'layout.texts' => ['nullable', 'array', 'max:'.BusinessCardService::MAX_TEXTS],
            'layout.texts.*.t' => ['nullable', 'string', 'max:'.BusinessCardService::MAX_TEXT_LENGTH, function ($attribute, $value, $fail) {
                if (BusinessCardService::claimsIncome((string) $value)) {
                    $fail(self::NO_INCOME);
                }
            }],
            'is_shared' => ['required', 'boolean'],
        ], [
            'design.*' => 'ไม่พบแบบบัตรที่เลือก',
            'layout.texts.max' => 'เพิ่มข้อความได้ไม่เกิน '.BusinessCardService::MAX_TEXTS.' ชิ้น',
            'layout.texts.*.t.max' => 'ข้อความยาวได้ไม่เกิน '.BusinessCardService::MAX_TEXT_LENGTH.' ตัวอักษร',
            'title.max' => 'ตำแหน่งยาวได้ไม่เกิน 60 ตัวอักษร',
            'line_id.*' => 'LINE ID ใช้ได้เฉพาะตัวอักษรอังกฤษ ตัวเลข จุด ขีด และขีดล่าง',
        ]);

        $card = $this->ownCard($user);
        $card->fill([
            'design' => $data['design'],
            'title' => filled($data['title'] ?? null) ? trim($data['title']) : null,
            'line_id' => filled($data['line_id'] ?? null) ? trim($data['line_id']) : null,
            'visible' => $this->cards->visibility($data['visible']),
            'layout' => $this->cards->layout($request->input('layout')),
            'is_shared' => (bool) $data['is_shared'],
        ]);
        $this->dropStalePreview($card, $user);
        $card->save();

        return response()->json(['success' => true, 'share' => $this->shareInfo($card, $user)]);
    }

    /**
     * ใช้รูปใหม่เฉพาะบัตร (รูปโปรไฟล์ไม่เปลี่ยน)
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->cards->memberFor($user), 403, 'บัญชีนี้ยังใช้บัตรแนะนำตัวไม่ได้');
        $request->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:10240']], [
            'photo.*' => 'ใช้รูป JPG, PNG หรือ WEBP ขนาดไม่เกิน 10 MB',
        ]);

        $card = $this->ownCard($user);
        if (! $this->cards->storeUpload($card, $request->file('photo')->getRealPath())) {
            return response()->json(['success' => false, 'message' => 'เปิดรูปนี้ไม่ได้ ลองใช้รูปอื่น'], 422);
        }

        return $this->photoChanged($card, $user);
    }

    /**
     * กลับไปใช้รูปโปรไฟล์
     */
    public function removePhoto(Request $request): JsonResponse
    {
        $card = MemberBusinessCard::where('user_id', $request->user()->id)->firstOrFail();
        $this->cards->removeUpload($card);

        return $this->photoChanged($card, $request->user());
    }

    private function photoChanged(MemberBusinessCard $card, User $user): JsonResponse
    {
        $this->dropStalePreview($card, $user);
        $card->save();

        return response()->json([
            'success' => true,
            'photo' => $this->photoUrl($user, $card),
            'custom' => (bool) $card->photo_path,
            'share' => $this->shareInfo($card, $user),
        ]);
    }

    private function photoUrl(User $user, MemberBusinessCard $card): ?string
    {
        $signature = $this->cards->photoSignature($user, $card);

        return $signature ? route('user.business-card.photo', ['v' => substr($signature, 0, 12)]) : null;
    }

    /**
     * บัตรของคนที่ล็อกอิน สร้างแถวครั้งแรกแบบกันกดซ้ำ (user_id เป็น unique — ชนกันได้แถวเดิม)
     */
    private function ownCard(User $user): MemberBusinessCard
    {
        return MemberBusinessCard::where('user_id', $user->id)->first() ?? MemberBusinessCard::unguarded(
            fn () => MemberBusinessCard::firstOrCreate(['user_id' => $user->id], [
                'token' => MemberBusinessCard::newToken(),
                'design' => config('business_cards.default'),
                'visible' => BusinessCardService::FIELDS,
                'is_shared' => false,
            ])
        );
    }

    /**
     * เปลี่ยนลิงก์แชร์ใหม่ — ลิงก์เก่าที่ส่งออกไปแล้วเปิดไม่ได้ทันที
     */
    public function resetLink(Request $request): JsonResponse
    {
        $card = MemberBusinessCard::where('user_id', $request->user()->id)->firstOrFail();
        $card->forceFill(['token' => MemberBusinessCard::newToken()])->save();

        return response()->json(['success' => true, 'share' => $this->shareInfo($card, $request->user())]);
    }

    /**
     * รูปของตัวเองผ่านโดเมนเรา (รูปจาก LINE วาดลง canvas ตรง ๆ แล้วส่งออกเป็นไฟล์ไม่ได้)
     */
    public function photo(Request $request): Response
    {
        $jpeg = $this->cards->photoJpeg($request->user(), $this->cards->cardFor($request->user()));
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    /**
     * รับรูปพรีวิวของลิงก์แชร์ที่เบราว์เซอร์วาด — hash ต้องตรงกับข้อมูลที่เผยแพร่อยู่ตอนนี้
     */
    public function preview(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hash' => ['required', 'string', 'size:64'],
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png', 'max:3072'],
        ]);

        $user = $request->user();
        $card = MemberBusinessCard::where('user_id', $user->id)->firstOrFail();
        $member = $this->cards->memberFor($user);
        abort_unless($member && $card->is_shared, 403);

        if (! hash_equals($this->cards->contentHash($card, $user, $member), $data['hash'])) {
            return response()->json(['success' => false, 'message' => 'ข้อมูลบัตรเปลี่ยนไปแล้ว'], 409);
        }
        if (! $this->cards->storePreview($card, $data['hash'], (string) $request->file('image')->get())) {
            return response()->json(['success' => false, 'message' => 'รูปพรีวิวไม่ถูกต้อง'], 422);
        }

        return response()->json(['success' => true]);
    }

    /**
     * รูปพรีวิวเก่ามีข้อมูลชุดก่อน → ลบทันทีที่เนื้อหาเปลี่ยนหรือปิดลิงก์
     */
    private function dropStalePreview(MemberBusinessCard $card, User $user): void
    {
        $member = $this->cards->memberFor($user);
        if ($card->preview_hash && (! $card->is_shared || ! $member || $card->preview_hash !== $this->cards->contentHash($card, $user, $member))) {
            $this->cards->deletePreview($card);
        }
    }

    /**
     * สถานะลิงก์แชร์สำหรับหน้าแก้ไข
     *
     * @return array<string, mixed>
     */
    private function shareInfo(MemberBusinessCard $card, User $user): array
    {
        $member = $this->cards->memberFor($user);
        if (! $card->exists || ! $card->is_shared || ! $member) {
            return ['url' => null, 'hash' => null, 'needsPreview' => false];
        }
        $hash = $this->cards->contentHash($card, $user, $member);

        return [
            'url' => route('business-card.show', $card->token),
            'hash' => $hash,
            'needsPreview' => $card->preview_hash !== $hash,
        ];
    }
}
