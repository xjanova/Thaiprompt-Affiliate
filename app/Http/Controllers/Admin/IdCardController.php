<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rank;
use App\Models\User;
use App\Services\IdCardService;
use App\Services\ImageUploadService;
use App\Services\RiderAccountService;
use App\Support\AdminErrorText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * แบบบัตรสมาชิกและบัตรไรเดอร์ — แอดมินเลือกและปรับ ผู้ใช้เปลี่ยนเองไม่ได้
 */
class IdCardController extends Controller
{
    public function __construct(private readonly IdCardService $idCards) {}

    /**
     * แบบบัตรทั้งหมด: ค่าเริ่มต้น + ทุกระดับ + ไรเดอร์
     */
    public function index(): View
    {
        $ranks = Rank::active()->byLevel()->get()->keyBy('level');
        $cards = [];
        foreach ($this->idCards->memberLevels() as $level) {
            $cards[] = $this->entry(IdCardService::MEMBER, $level, $ranks->get($level));
        }
        $cards[] = $this->entry(IdCardService::RIDER, 0);

        return view('admin.id-card.index', ['cards' => $cards, 'fontsUrl' => $this->idCards->fontsUrl()]);
    }

    /** @return array<string, mixed> */
    private function entry(string $type, int $level, ?Rank $rank = null): array
    {
        return [
            'title' => $type === IdCardService::RIDER ? 'บัตรไรเดอร์' : ($level ? 'ระดับ '.$level.' · '.($rank?->name_th ?: $rank?->name) : 'ค่าเริ่มต้น'),
            'hint' => $type === IdCardService::RIDER ? 'ไรเดอร์ที่อนุมัติแล้วทุกคน' : ($level ? 'สมาชิกระดับนี้' : 'สมาชิกที่ยังไม่มีระดับ'),
            'type' => $type,
            'customised' => $this->idCards->isCustomised($type, $level),
            'url' => route('admin.id-card.designer', ['type' => $type, 'rank_level' => $level]),
            'card' => $this->idCards->bundle($type, $level, $this->idCards->sampleData($type, $rank)),
        ];
    }

    /**
     * หน้าปรับแบบ (?type=member|rider&rank_level=0..)
     */
    public function designer(Request $request): View
    {
        $type = $request->query('type') === IdCardService::RIDER ? IdCardService::RIDER : IdCardService::MEMBER;
        $levels = $type === IdCardService::MEMBER ? $this->idCards->memberLevels() : [0];
        $level = (int) $request->query('rank_level', 0);
        $level = in_array($level, $levels, true) ? $level : 0;
        $ranks = Rank::active()->byLevel()->get()->keyBy('level');
        $settings = $this->idCards->settings($type, $level);

        $options = array_map(fn (int $l) => [
            'url' => route('admin.id-card.designer', ['type' => IdCardService::MEMBER, 'rank_level' => $l]),
            'label' => $l ? 'ระดับ '.$l.' · '.($ranks->get($l)?->name_th ?: $ranks->get($l)?->name) : 'ค่าเริ่มต้น (ยังไม่มีระดับ)',
            'current' => $type === IdCardService::MEMBER && $l === $level,
        ], $this->idCards->memberLevels());
        $options[] = ['url' => route('admin.id-card.designer', ['type' => IdCardService::RIDER]), 'label' => 'บัตรไรเดอร์', 'current' => $type === IdCardService::RIDER];

        return view('admin.id-card.designer', [
            'type' => $type,
            'level' => $level,
            'options' => $options,
            'customised' => $this->idCards->isCustomised($type, $level),
            'fontsUrl' => $this->idCards->fontsUrl(),
            'config' => [
                'card' => $this->idCards->bundle($type, $level, $this->idCards->sampleData($type, $ranks->get($level))),
                'settings' => $settings,
                'defaults' => $this->idCards->clean($type, $level, []),
                'uploadUrl' => $settings['upload'] ? asset('storage/'.$settings['upload']) : null,
                'arts' => array_values($this->idCards->arts($type)),
                'type' => $type,
                'level' => $level,
                'urls' => ['save' => route('admin.id-card.save'), 'reset' => route('admin.id-card.reset'), 'upload' => route('admin.id-card.upload-background')],
            ],
        ]);
    }

    /**
     * บันทึกแบบ — ค่าทุกตัวถูกจัดให้อยู่ในขอบเขตใน IdCardService::clean
     */
    public function save(Request $request): JsonResponse
    {
        [$type, $level] = $this->target($request);
        $request->validate(['design' => ['required', 'array'], 'apply_all' => ['sometimes', 'boolean']]);
        $this->idCards->save($type, $level, $request->input('design'), $request->boolean('apply_all'));

        return response()->json(['success' => true, 'message' => 'บันทึกแบบบัตรแล้ว มีผลกับผู้ใช้ทันที']);
    }

    /**
     * กลับไปใช้แบบเริ่มต้น
     */
    public function reset(Request $request): JsonResponse
    {
        [$type, $level] = $this->target($request);
        $this->idCards->reset($type, $level);

        return response()->json(['success' => true, 'message' => 'กลับไปใช้แบบเริ่มต้นแล้ว']);
    }

    /** @return array{0: string, 1: int} */
    private function target(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in([IdCardService::MEMBER, IdCardService::RIDER])],
            'rank_level' => ['required', 'integer', $request->input('type') === IdCardService::RIDER ? Rule::in([0]) : Rule::in($this->idCards->memberLevels())],
        ]);

        return [$data['type'], (int) $data['rank_level']];
    }

    /**
     * อัปโหลดภาพพื้นหลังเอง — ภาพเล็กเกินไปพิมพ์แล้วแตก จึงไม่รับ
     */
    public function uploadBackground(Request $request, ImageUploadService $images): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240', Rule::dimensions()->minWidth(700)->minHeight(700)->maxWidth(8000)->maxHeight(8000)],
        ], [
            'image.dimensions' => 'ภาพต้องกว้างและสูงอย่างน้อย 700 พิกเซล และไม่เกิน 8,000 พิกเซล (แนะนำด้านยาว 1,900 พิกเซลขึ้นไป)',
            'image.max' => 'ไฟล์ใหญ่เกิน 10 MB',
            'image.*' => 'ใช้ได้เฉพาะไฟล์ภาพ JPG, PNG หรือ WebP',
        ]);

        try {
            $path = $images->uploadImage($request->file('image'), IdCardService::UPLOAD_DIR, 2200, 2200, 86);

            return response()->json(['success' => true, 'path' => $path, 'url' => asset('storage/'.$path)]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => AdminErrorText::from($e, 'อัปโหลดภาพไม่สำเร็จ')], 500);
        }
    }

    /**
     * ดู/พิมพ์บัตรจริงของผู้ใช้ (?type=rider = บัตรไรเดอร์)
     */
    public function viewUserCard(Request $request, User $user, RiderAccountService $riders): View
    {
        $user->load('currentRank');
        $rider = $riders->findForUser($user);
        $type = $request->query('type') === IdCardService::RIDER && $rider ? IdCardService::RIDER : IdCardService::MEMBER;
        $photo = route('admin.id-card.user-photo', ['user' => $user, 'type' => $type]);

        return view('admin.id-card.view-user-card', [
            'user' => $user,
            'rider' => $rider,
            'type' => $type,
            'usable' => $this->idCards->verify($this->idCards->issue($user, $type), '')['valid'],
            'level' => (int) $user->currentRank?->level,
            'fontsUrl' => $this->idCards->fontsUrl(),
            'card' => $type === IdCardService::RIDER
                ? $this->idCards->bundle($type, 0, $this->idCards->riderData($rider, $photo))
                : $this->idCards->bundle($type, (int) $user->currentRank?->level, $this->idCards->memberData($user, $photo)),
        ]);
    }

    /** รูปบนบัตรของผู้ใช้ */
    public function userPhoto(Request $request, User $user): Response
    {
        $jpeg = $this->idCards->photoJpeg($user, $request->query('type') === IdCardService::RIDER ? IdCardService::RIDER : IdCardService::MEMBER);
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store']);
    }

    /**
     * ออก QR ใหม่ (บัตรหาย) — บัตรใบเดิมสแกนแล้วขึ้นว่าใช้ไม่ได้ทันที
     */
    public function reissue(Request $request, User $user): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in([IdCardService::MEMBER, IdCardService::RIDER])]])['type'];
        $this->idCards->reissue($user, $type);
        Log::info('ID card reissued', ['user_id' => $user->id, 'type' => $type, 'admin_id' => $request->user()?->id]);

        return redirect()->route('admin.id-card.view-user', ['user' => $user, 'type' => $type])->with('success', 'ออก QR ใหม่แล้ว บัตรใบเดิมใช้ไม่ได้แล้ว');
    }
}
