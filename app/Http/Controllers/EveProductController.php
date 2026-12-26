<?php

namespace App\Http\Controllers;

use App\Exceptions\EveProductException;
use App\Models\EveProductDraft;
use App\Services\Eve\Product\EveProductAccess;
use App\Services\Eve\Product\EveProductDesk;
use App\Services\Eve\Product\EveProductMaker;
use App\Services\Eve\Product\EveProductPublisher;
use App\Services\Eve\Product\ProductPhotoStudio;
use App\Support\Rider\ClientAppBuild;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * การ์ด "น้อง Eve ลงสินค้าให้" ในแชท: รูป ฟอร์ม ปุ่ม OK และสถานะงาน
 *
 * ทุกคำสั่งทำกับร่างของคนที่ล็อกอินเท่านั้น — ไม่มีช่องไหนรับรหัสผู้ใช้ รหัสร้าน หรือยอดเงินจากหน้าเว็บ
 */
class EveProductController extends Controller
{
    private const MAX_PHOTO_KB = 10240;

    public function __construct(
        private readonly EveProductDesk $desk,
        private readonly EveProductMaker $maker,
        private readonly EveProductPublisher $publisher,
    ) {}

    /** ร่างที่ค้างอยู่ หรือร่างตามรหัส (ใช้ถามสถานะระหว่างรอทำรูป) */
    public function show(Request $request): JsonResponse
    {
        return $this->respond(fn () => $request->filled('draft')
            ? $this->desk->find($request->user(), (string) $request->query('draft'))
            : $this->desk->open($request->user()));
    }

    /** เริ่มร่างใหม่ หรือเปิดร่างเดิมต่อ */
    public function start(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();

            return $this->desk->start($request->user(), $this->channel($request));
        });
    }

    /** รูปที่ร้านถ่ายหรือเลือกจากเครื่อง (ยังไม่ส่งให้ AI) */
    public function photo(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $this->assertEnabled();
            $request->validate(['photo' => 'required|file|mimes:jpg,jpeg,png,webp|max:'.self::MAX_PHOTO_KB], [
                'photo.required' => 'กรุณาเลือกรูปสินค้า',
                'photo.uploaded' => 'อัปโหลดรูปไม่สำเร็จ ลองใหม่หรือเลือกรูปที่เล็กลง',
                'photo.mimes' => 'รูปต้องเป็นไฟล์ JPG, PNG หรือ WEBP',
                'photo.max' => 'รูปต้องไม่เกิน 10MB',
            ]);
            $draft = $this->desk->start($request->user(), $this->channel($request));
            $this->desk->attachPhoto($draft, $request->file('photo'));

            return $draft;
        });
    }

    /** แก้ข้อมูลจากฟอร์มในการ์ด */
    public function update(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $request->validate([
                'draft' => 'required|uuid',
                'channel' => 'nullable|in:shop,fresh',
                'fields' => 'nullable|array',
                'fields.addons' => 'nullable|array|max:'.EveProductDesk::MAX_ADDONS,
            ], ['fields.addons.max' => 'ใส่ตัวเลือกเสริมได้ไม่เกิน '.EveProductDesk::MAX_ADDONS.' อย่าง']);
            $draft = $this->desk->find($request->user(), (string) $request->input('draft'));

            $fields = array_filter(
                array_intersect_key((array) $request->input('fields', []), array_flip(EveProductDesk::FIELDS)),
                fn ($value, $key) => $key === 'addons' ? is_array($value) || $value === null : is_scalar($value) || $value === null,
                ARRAY_FILTER_USE_BOTH
            );
            if ($request->filled('channel')) {
                $fields['channel'] = (string) $request->input('channel');
            }
            $result = $this->desk->applyFields($draft, $fields);

            return [$draft, ['notes' => $result['notes']]];
        });
    }

    /** ปุ่ม OK — ทางเดียวที่ทำให้หักเงิน */
    public function confirm(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $request->validate(['draft' => 'required|uuid', 'revision' => 'required|string|size:40']);
            // กติกา Google Play: บริการดิจิทัลที่เสียเงินต้องไปทำบนเว็บ ไม่ใช่ในแอป
            if (ClientAppBuild::fromRequest($request) !== null) {
                throw new EveProductException('WEB_ONLY', 'ขั้นตอนนี้ทำบนเว็บไซต์นะคะ ข้อมูลที่กรอกไว้ยังอยู่ครบ', 403, ['url' => url('/'), 'url_label' => 'เปิดเว็บไซต์']);
            }

            return $this->maker->confirm($request->user(), (string) $request->input('draft'), (string) $request->input('revision'));
        });
    }

    public function cancel(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $request->validate(['draft' => 'required|uuid']);
            $draft = $this->desk->find($request->user(), (string) $request->input('draft'));
            $this->desk->cancel($draft);

            return $draft;
        });
    }

    /** เลือกรูปหลักหลังทำเสร็จ: รูปที่ Eve แต่ง หรือรูปต้นฉบับ */
    public function mainPhoto(Request $request): JsonResponse
    {
        return $this->respond(function () use ($request) {
            $request->validate(['draft' => 'required|uuid', 'kind' => 'required|in:studio,original']);
            $draft = $this->desk->find($request->user(), (string) $request->input('draft'));
            if ($draft->status !== EveProductDraft::DONE) {
                throw new EveProductException('NOT_DONE', 'สินค้านี้ยังทำไม่เสร็จค่ะ', 409);
            }
            $this->publisher->useMainPhoto($draft, (string) $request->input('kind'));

            return $draft;
        });
    }

    /** รูปในร่าง — เจ้าของร่างเท่านั้น (ไฟล์อยู่บนดิสก์ส่วนตัว ไม่มี URL สาธารณะ) */
    public function viewPhoto(Request $request, string $draft, string $kind): StreamedResponse
    {
        $row = EveProductDraft::where('uuid', $draft)->where('user_id', $request->user()->id)->firstOrFail();
        $path = $kind === 'studio' ? $row->studio_path : $row->photo_path;
        abort_if($path === null || ! Storage::disk(ProductPhotoStudio::DISK)->exists($path), 404);

        return Storage::disk(ProductPhotoStudio::DISK)->response($path, null, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * ตอบรูปแบบเดียวกันทุกคำสั่ง + แปลงข้อผิดพลาดเป็นข้อความไทย (ไม่มีข้อความภายในหลุดไปหน้าเว็บ)
     *
     * @param  Closure(): (EveProductDraft|array{0: EveProductDraft, 1: array<string, mixed>}|null)  $work
     */
    private function respond(Closure $work): JsonResponse
    {
        try {
            $result = $work();
            [$draft, $extra] = is_array($result) ? $result : [$result, []];

            return response()->json(['success' => true, 'draft' => $draft ? $this->desk->present($draft->refresh()) : null] + $extra);
        } catch (EveProductException $e) {
            $draft = request()->filled('draft') ? EveProductDraft::where('uuid', (string) request()->input('draft'))->where('user_id', request()->user()->id)->first() : null;

            return response()->json([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'data' => $e->data,
                'draft' => $draft ? $this->desk->present($draft) : null,
            ], $e->status);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'code' => 'INVALID', 'message' => (string) collect($e->errors())->flatten()->first()], 422);
        } catch (Throwable $e) {
            Log::error('Eve product: request failed', ['user_id' => request()->user()?->id, 'path' => request()->path(), 'error' => $e->getMessage()]);

            return response()->json(['success' => false, 'code' => 'ERROR', 'message' => 'ทำรายการไม่สำเร็จค่ะ ลองใหม่อีกครั้งนะคะ'], 500);
        }
    }

    private function assertEnabled(): void
    {
        if (! EveProductAccess::enabled()) {
            throw new EveProductException('DISABLED', 'ตอนนี้ปิดบริการลงสินค้าชั่วคราวค่ะ', 403);
        }
    }

    private function channel(Request $request): ?string
    {
        $channel = $request->input('channel');

        return in_array($channel, [EveProductDraft::CHANNEL_SHOP, EveProductDraft::CHANNEL_FRESH], true) ? $channel : null;
    }
}
