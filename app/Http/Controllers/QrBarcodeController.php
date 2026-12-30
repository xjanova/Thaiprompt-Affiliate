<?php

namespace App\Http\Controllers;

use App\Models\QrBarcode;
use App\Models\VendorStore;
use App\Services\Qr\QrContent;
use App\Services\Qr\QrSourceService;
use App\Services\Qr\QrStudioService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * สตูดิโอ QR — สร้าง QR และบาร์โค้ด, ลิงก์จากสินค้าในร้าน, คลัง QR และลิงก์ติดตาม
 *
 * หน้าสร้างเปิดใช้ได้โดยไม่ต้องล็อกอิน ภาพวาดในเบราว์เซอร์ทั้งหมด
 * ส่วนที่ต้องล็อกอิน: เลือกสินค้าจากร้าน เก็บเข้าคลัง ลิงก์ติดตาม และดูสถิติ
 */
class QrBarcodeController extends Controller
{
    public function __construct(
        private readonly QrStudioService $studio,
        private readonly QrSourceService $sources,
    ) {}

    /**
     * หน้าสร้าง QR และบาร์โค้ด
     *
     * ลิงก์เข้าตรง: ?source=product|listing&id= (มาจากหน้าสินค้าของร้าน) · ?edit= (แก้ของในคลัง) · ?type=barcode
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $picked = null;
        $editing = null;

        if ($user) {
            if ($request->filled('edit')) {
                $code = QrBarcode::where('user_id', $user->id)->find((int) $request->query('edit'));
                $editing = $code ? $this->studio->row($code) : null;
            }
            $type = (string) ($editing['source_type'] ?? $request->query('source', ''));
            $id = $editing['source_id'] ?? (int) $request->query('id');
            $picked = $type !== '' ? $this->sources->resolve($user, $type, $id) : null;
        }

        $response = response()->view('frontend.qr-barcode.index', [
            'pageType' => 'qr-barcode',
            'seoData' => [
                'title' => 'สร้าง QR Code และบาร์โค้ดฟรี แต่งสวย พร้อมป้ายตั้งโต๊ะ | ไทยพร้อม',
                'description' => 'สร้าง QR Code และบาร์โค้ดฟรี ไม่ต้องสมัคร เลือกสี รูปทรง ใส่โลโก้ ทำป้ายหน้าร้านและป้ายราคา ดาวน์โหลด PNG และ SVG ได้ทันที',
            ],
            'studio' => [
                'csrf' => csrf_token(),
                'loggedIn' => $user !== null,
                'options' => collect(config('qr_studio'))->only(['bodies', 'frames', 'balls', 'logos', 'cta_frames', 'posters', 'max_logo_chars'])->all(),
                'assets' => $this->assets(),
                'links' => $user ? $this->sources->linksFor($user) : [],
                'counts' => $user ? $this->sources->countsFor($user) : ['product' => 0, 'listing' => 0],
                'canRefer' => $user !== null && $this->sources->memberCode($user) !== null,
                'picked' => $picked,
                'editing' => $editing,
                'startType' => $request->query('type') === 'barcode' ? 'barcode' : 'qrcode',
                'urls' => [
                    'products' => $user ? route('qr-barcode.products') : null,
                    'store' => $user ? route('qr-barcode.store') : null,
                    'update' => $user ? $this->template('update') : null,
                    'batch' => $user ? route('qr-barcode.batch-generate') : null,
                    'library' => $user ? route('qr-barcode.library') : null,
                    'login' => route('qr-barcode.library', ['to' => 'studio']),
                ],
            ],
        ]);

        // หน้าของคนที่ล็อกอินมีลิงก์ร้านและข้อมูลส่วนตัว ห้ามเบราว์เซอร์หรือแคชกลางเก็บไว้
        return $user ? $response->header('Cache-Control', 'no-store, private') : $response;
    }

    /**
     * ป้ายไวนิลหน้าร้าน (1 · 2 · 3 เมตร) — ชื่อร้าน + QR ไปหน้าร้าน วาดและทำไฟล์ในเบราว์เซอร์
     *
     * ร้านมาจากบัญชีที่ล็อกอินอยู่เท่านั้น ไม่รับเลขร้านจาก request · ?shop=market เลือกร้านตลาดไทยพร้อมก่อน
     */
    public function vinyl(Request $request)
    {
        $shops = $this->sources->shopSignsFor($request->user());
        $pick = (int) array_search($request->query('shop'), array_column($shops, 'key'), true);

        return response()->view('frontend.qr-barcode.vinyl', [
            'pageType' => 'qr-barcode',
            'vinyl' => [
                'shops' => $shops,
                'pick' => $pick,
                'assets' => collect(['nongprom' => 'nongprom.webp', 'rider' => 'rider.webp', 'kanok' => 'kanok-gold.webp', 'logo' => 'logo-dark.svg'])
                    ->map(fn (string $f) => asset('images/vinyl/'.$f).'?v='.filemtime(public_path('images/vinyl/'.$f)))->all(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * คนสแกน QR บนป้ายหน้าร้าน → หน้าร้านปัจจุบันของร้านนั้น
     */
    public function shopSign(int $store)
    {
        $slug = VendorStore::whereKey($store)->value('store_slug');
        abort_if(! $slug, 404);

        return redirect()->route('store.show', $slug);
    }

    /**
     * สินค้าในร้านของฉันให้เลือกทำ QR
     */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate([
            'source' => ['required', Rule::in([QrSourceService::PRODUCT, QrSourceService::LISTING])],
            'q' => 'nullable|string|max:80',
            'page' => 'nullable|integer|min:1|max:1000',
        ]);

        return response()->json(['success' => true] + $this->sources->products(
            $request->user(), $data['source'], (string) ($data['q'] ?? ''), (int) ($data['page'] ?? 1),
        ))->header('Cache-Control', 'no-store, private');
    }

    /**
     * คลัง QR ของฉัน
     */
    public function library(Request $request)
    {
        // ปุ่มเข้าสู่ระบบบนหน้าสร้าง QR ชี้มาที่นี่ (หน้านี้ต้องล็อกอิน) ล็อกอินเสร็จจึงกลับไปหน้าสร้างที่ค้างไว้
        if ($request->query('to') === 'studio') {
            return redirect()->route('qr-barcode.index');
        }

        $filter = in_array($request->query('show'), ['product', 'link', 'plain', 'barcode', 'favorite'], true) ? $request->query('show') : 'all';
        $keyword = trim(mb_substr((string) $request->query('q', ''), 0, 80));
        $mine = fn () => QrBarcode::where('user_id', $request->user()->id);

        $codes = $mine()
            ->when($filter === 'product', fn ($q) => $q->whereNotNull('source_type'))
            ->when($filter === 'link', fn ($q) => $q->where('is_dynamic', true))
            ->when($filter === 'plain', fn ($q) => $q->where('is_dynamic', false)->where('type', 'qrcode'))
            ->when($filter === 'barcode', fn ($q) => $q->where('type', 'barcode'))
            ->when($filter === 'favorite', fn ($q) => $q->where('is_favorite', true))
            ->when($keyword !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes($keyword, '%_\\').'%'))
            ->orderByDesc('is_favorite')->orderByDesc('id')
            ->paginate(12)->withQueryString();

        return response()->view('frontend.qr-barcode.library', [
            'codes' => $codes,
            'rows' => collect($codes->items())->map(fn (QrBarcode $c) => $this->studio->row($c) + ['image' => $this->sourceImage($request, $c)])->all(),
            'filter' => $filter,
            'keyword' => $keyword,
            'totals' => [
                'codes' => $mine()->count(),
                'links' => $mine()->where('is_dynamic', true)->count(),
                'scans' => (int) $mine()->sum('scan_count'),
            ],
            'studio' => $this->ownerConfig(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * รายละเอียดและสถิติสแกนของ QR หนึ่งอัน (เฉพาะเจ้าของ)
     */
    public function show(Request $request, int $id)
    {
        $code = $this->mine($request, $id);

        return response()->view('frontend.qr-barcode.show', [
            'code' => $code,
            'row' => $this->studio->row($code) + ['image' => $this->sourceImage($request, $code)],
            'stats' => $code->is_dynamic ? $this->studio->stats($code) : null,
            'lastScan' => $this->studio->thaiDate($code->last_scanned_at),
            'picked' => $code->source_type ? $this->sources->resolve($request->user(), $code->source_type, $code->source_id ? (int) $code->source_id : null) : null,
            'studio' => $this->ownerConfig(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * เก็บ QR เข้าคลัง
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate($this->rules() + [
            'type' => 'required|in:qrcode,barcode',
            'format' => ['required', 'string', Rule::in($request->input('type') === 'barcode' ? QrContent::BARCODE_FORMATS : QrContent::QR_FORMATS)],
            'is_dynamic' => 'sometimes|boolean',
        ], $this->messages());

        return response()->json([
            'success' => true,
            'message' => 'เก็บเข้าคลังแล้ว',
            'data' => $this->studio->row($this->studio->create($request->user(), $data)),
        ]);
    }

    /**
     * แก้ชื่อ การแต่ง ปลายทาง หรือเปิด/ปิดลิงก์
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $code = $this->mine($request, $id);
        $data = $request->validate($this->rules() + [
            'format' => ['sometimes', 'string', Rule::in(QrContent::LINK_FORMATS)],
            'is_active' => 'sometimes|boolean',
            'is_favorite' => 'sometimes|boolean',
        ], $this->messages());

        return response()->json([
            'success' => true,
            'message' => 'บันทึกแล้ว',
            'data' => $this->studio->row($this->studio->update($code, $request->user(), $data)),
        ]);
    }

    /**
     * ลบ QR ออกจากคลัง (ลิงก์ติดตามของ QR นี้ใช้ไม่ได้ทันที)
     */
    public function destroy(Request $request, int $id)
    {
        $code = $this->mine($request, $id);

        // ไฟล์ภาพจากระบบรุ่นเก่า (รุ่นนี้ไม่เก็บภาพ วาดใหม่จากค่าการแต่ง)
        foreach (array_filter([$code->file_path, $code->thumbnail_path]) as $path) {
            Storage::disk('public')->delete($path);
        }
        $code->delete();

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'ลบแล้ว'])
            : redirect()->route('qr-barcode.library')->with('success', 'ลบ QR แล้ว');
    }

    /**
     * ปักดาว
     */
    public function toggleFavorite(Request $request, int $id): JsonResponse
    {
        $code = $this->mine($request, $id);
        $code->update(['is_favorite' => ! $code->is_favorite]);

        return response()->json(['success' => true, 'is_favorite' => $code->is_favorite]);
    }

    /**
     * ทำ QR ของสินค้าหลายชิ้นพร้อมกัน (สำหรับพิมพ์ป้ายทั้งร้าน)
     */
    public function batchGenerate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'items' => 'required|array|min:1|max:40',
            'items.*.type' => ['required', Rule::in([QrSourceService::PRODUCT, QrSourceService::LISTING])],
            'items.*.id' => 'required|integer|min:1',
            'settings' => 'nullable|array',
            'with_referral' => 'sometimes|boolean',
        ]);

        $codes = $this->studio->batch($request->user(), $data['items'], $data['settings'] ?? [], (bool) ($data['with_referral'] ?? false));

        return response()->json([
            'success' => $codes !== [],
            'message' => $codes !== [] ? 'พร้อมพิมพ์ '.count($codes).' ป้าย' : 'ไม่พบสินค้าที่เลือกในร้านของคุณ',
            'data' => array_map(fn (QrBarcode $c) => $this->studio->row($c), $codes),
        ], $codes !== [] ? 200 : 422);
    }

    /**
     * หน้าสแกน QR
     */
    public function scanner()
    {
        return view('frontend.qr-barcode.scanner');
    }

    /**
     * ลิงก์ติดตาม /q/{รหัส} — พาไปปลายทางปัจจุบันและนับสแกน
     */
    public function redirect(Request $request, string $shortUrl)
    {
        $code = QrBarcode::with('user')->where('short_url', $shortUrl)->first();
        if ($code === null) {
            return $this->landing(['state' => 'closed', 'url' => null, 'host' => null, 'title' => null], 404);
        }

        $target = $this->studio->destination($code);
        if (in_array($target['state'], ['go', 'confirm'], true)) {
            $this->studio->recordScan($code, $request);
            $this->studio->rememberReferral($code);
        }

        // 302 + no-store: ปลายทางเปลี่ยนได้ตลอด ห้ามเบราว์เซอร์จำ
        return $target['state'] === 'go'
            ? redirect()->away($target['url'])->header('Cache-Control', 'no-store, private')
            : $this->landing($target, $target['state'] === 'confirm' ? 200 : 410);
    }

    /**
     * หน้าคั่นของลิงก์ติดตาม: บอกปลายทางก่อนออกนอกเว็บ / สินค้าปิดขาย / ลิงก์ถูกปิด
     */
    private function landing(array $target, int $status)
    {
        return response()->view('frontend.qr-barcode.redirect', ['target' => $target], $status)
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    /** รูปสินค้า/ร้านที่ QR นี้ใช้เป็นโลโก้หรือรูปบนโปสเตอร์ (ไม่ได้ใช้ = ไม่ต้องไปดึง) */
    private function sourceImage(Request $request, QrBarcode $code): ?string
    {
        $uses = data_get($code->settings, 'style.logo') === 'source'
            || (data_get($code->settings, 'card.layout') === 'poster' && data_get($code->settings, 'card.image', true));

        return $uses && $code->source_type
            ? ($this->sources->resolve($request->user(), $code->source_type, $code->source_id !== null ? (int) $code->source_id : null)['image'] ?? null)
            : null;
    }

    private function mine(Request $request, int $id): QrBarcode
    {
        return QrBarcode::where('user_id', $request->user()->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function rules(): array
    {
        return [
            'content' => 'sometimes|nullable|string|max:3000',
            'source_type' => ['sometimes', 'nullable', Rule::in([QrSourceService::PRODUCT, QrSourceService::LISTING, QrSourceService::STORE, QrSourceService::MARKET, QrSourceService::REFERRAL])],
            'source_id' => 'sometimes|nullable|integer|min:1',
            'title' => 'sometimes|nullable|string|max:120',
            'settings' => 'sometimes|nullable|array',
            'with_referral' => 'sometimes|boolean',
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'title.max' => 'ชื่อยาวได้ไม่เกิน 120 ตัวอักษร',
            'content.max' => 'ข้อมูลยาวเกินไป QR จะถี่จนกล้องอ่านไม่ออก',
            'format.in' => 'ชนิดของโค้ดไม่ถูกต้อง',
        ];
    }

    /** @return array<string, mixed> */
    private function ownerConfig(): array
    {
        return [
            'csrf' => csrf_token(),
            'assets' => $this->assets(),
            'options' => ['posters' => config('qr_studio.posters')],
            'urls' => [
                'studio' => route('qr-barcode.index'),
                'update' => $this->template('update'),
                'favorite' => $this->template('favorite'),
                'destroy' => $this->template('destroy'),
            ],
        ];
    }

    /** แม่แบบลิงก์ให้หน้าเว็บแทนที่เลขท้ายด้วยรหัสของ QR */
    private function template(string $action): string
    {
        return preg_replace('/0$/', '__ID__', route('qr-barcode.'.$action, 0));
    }

    /**
     * ที่อยู่ภาพที่ตัววาดใช้
     *
     * @return array<string, string>
     */
    private function assets(): array
    {
        return [
            'posters' => asset('images/qr/posters'),
            'brand' => asset('images/brand/thaiprompt-mark.png'),
        ];
    }
}
