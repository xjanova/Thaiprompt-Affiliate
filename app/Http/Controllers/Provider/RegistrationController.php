<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Api\V1\ServiceProviderApiController;
use App\Http\Controllers\Concerns\ResolvesServiceProvider;
use App\Http\Controllers\Controller;
use App\Models\Rider;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\ServiceProvider;
use App\Services\Ekyc\EkycGate;
use App\Services\ImageUploadService;
use App\Services\ServiceTrades\ProviderSkills;
use App\Services\ServiceTrades\TradeCatalog;
use App\Services\ServiceTrades\WorkHours;
use App\Support\ProviderPanel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * ใบสมัคร โปรไฟล์ และการตั้งค่าของผู้รับงานช่างและบริการ (ฝั่งเว็บ)
 *
 * กติกาเดียวกับแอป (Api\V1\ServiceProviderApiController) — ต่างแค่เว็บส่งใบสมัครใหม่ได้เองเมื่อไม่ผ่าน
 */
class RegistrationController extends Controller
{
    use ResolvesServiceProvider;

    public function __construct(private ProviderSkills $skills, private WorkHours $hours) {}

    private const PHONE = 'regex:/^0[0-9]{8,9}$/';

    private const BANK_ACCOUNT = 'regex:/^[0-9-]{10,20}$/';

    private const MESSAGES = [
        'display_name.required' => 'กรุณากรอกชื่อที่ใช้แสดง',
        'phone.required' => 'กรุณากรอกเบอร์โทรศัพท์',
        'phone.regex' => 'เบอร์โทรศัพท์ไม่ถูกต้อง พิมพ์ตัวเลข 9-10 หลัก ขึ้นต้นด้วย 0',
        'id_card_number.required' => 'กรุณากรอกเลขบัตรประชาชน',
        'id_card_number.digits' => 'เลขบัตรประชาชนต้องมี 13 หลัก',
        'id_card_photo.required' => 'กรุณาอัปโหลดรูปบัตรประชาชน',
        'id_card_photo.image' => 'ไฟล์บัตรประชาชนต้องเป็นรูปภาพ',
        'id_card_photo.max' => 'รูปบัตรประชาชนต้องไม่เกิน 5MB',
        'profile_photo.image' => 'รูปโปรไฟล์ต้องเป็นรูปภาพ',
        'profile_photo.max' => 'รูปโปรไฟล์ต้องไม่เกิน 3MB',
        'categories.required' => 'กรุณาเลือกงานที่รับอย่างน้อย 1 ประเภท',
        'categories.max' => 'เลือกงานที่รับได้ไม่เกิน 10 ประเภท',
        'service_areas.required_without' => 'กรุณาเลือกพื้นที่รับงาน หรือเลือกรับงานทุกพื้นที่',
        'service_areas.max' => 'เลือกพื้นที่ได้ไม่เกิน 20 พื้นที่',
        'max_distance_km.*' => 'ระยะทางต้องอยู่ระหว่าง 1 ถึง 100 กิโลเมตร',
        'bank_name.required' => 'กรุณาเลือกธนาคาร',
        'bank_account_number.required' => 'กรุณากรอกเลขบัญชี',
        'bank_account_number.regex' => 'เลขบัญชีไม่ถูกต้อง',
        'bank_account_name.required' => 'กรุณากรอกชื่อบัญชี',
        'accept_terms.*' => 'กรุณายอมรับข้อกำหนดและเงื่อนไข',
    ];

    /**
     * ฟอร์มสมัคร / แก้ใบสมัครที่ไม่ผ่านแล้วส่งใหม่
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function showForm()
    {
        $provider = $this->currentProvider();
        if ($redirect = $this->leaveForm($provider)) {
            return $redirect;
        }

        return view('provider.register', $this->options($provider) + [
            'provider' => $provider,
            'user' => auth()->user(),
            'needsKyc' => $this->needsKyc(),
            'pageTitle' => $provider ? 'แก้ใบสมัครแล้วส่งใหม่' : 'สมัครรับงานช่างและบริการ',
        ]);
    }

    /**
     * ส่งใบสมัคร (ครั้งแรก หรือส่งใหม่หลังไม่ผ่าน)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $user = auth()->user();
        $provider = $this->currentProvider();
        if ($redirect = $this->leaveForm($provider)) {
            return $redirect;
        }
        if ($this->needsKyc()) {
            return redirect()->route('provider.register')->with('error', EkycGate::requiredMessage());
        }
        if (! $provider && ServiceProvider::onlyTrashed()->where('user_id', $user->id)->exists()) {
            return redirect()->route('provider.register')->with('error', 'บัญชีรับงานเดิมของคุณถูกลบไว้ กรุณาแจ้งทีมงานเพื่อเปิดใช้ใหม่');
        }

        $this->digitsOnly($request);
        $validated = $request->validate([
            'display_name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'phone' => ['required', 'string', self::PHONE],
            'id_card_number' => ['required', 'digits:13', function ($attr, $value, $fail) {
                if (! ServiceProviderApiController::validThaiId((string) $value)) {
                    $fail('เลขบัตรประชาชนไม่ถูกต้อง');
                }
            }],
            // ส่งใหม่หลังไม่ผ่าน: ไม่เลือกรูปใหม่ = ใช้รูปเดิม
            'id_card_photo' => ($provider?->id_card_photo ? 'nullable' : 'required').'|image|mimes:jpg,jpeg,png,webp|max:5120',
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
            'categories' => 'required|array|min:1|max:10',
            'categories.*' => 'integer|exists:service_categories,id',
            'gender' => 'nullable|in:female,male',
            // ความถนัดต่อประเภทงาน: skills[หมวด][topics|match|years] — ตัวเลือกที่ไม่มีในสมุดถูกตัดทิ้งใน ProviderSkills
            'skills' => 'nullable|array|max:100',
            'skills.*' => 'nullable|array',
            'service_all_areas' => 'nullable|boolean',
            'service_areas' => 'required_without:service_all_areas|array|max:20',
            'service_areas.*' => 'integer|exists:service_areas,id',
            'max_distance_km' => 'nullable|numeric|min:1|max:100',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => ['required', 'string', self::BANK_ACCOUNT],
            'bank_account_name' => 'required|string|max:255',
            'auto_accept' => 'nullable|boolean',
            'work_schedule' => 'nullable|array',
            'accept_terms' => 'accepted',
        ], self::MESSAGES);
        // ฟอร์มที่เปิดค้างไว้ก่อนมีช่องนี้ไม่ส่งมา = ไม่แตะเวลาทำงาน
        $hours = $request->has('work_schedule') ? $this->hours->fields($request->input('work_schedule')) : [];

        $stored = [];
        $replaced = [];

        try {
            DB::transaction(function () use ($request, $validated, $hours, $user, $provider, &$stored, &$replaced) {
                $images = app(ImageUploadService::class);
                $fields = [
                    'name' => $validated['display_name'],
                    'display_name' => $validated['display_name'],
                    'description' => $validated['description'] ?? null,
                    'phone' => $validated['phone'],
                    'gender' => $validated['gender'] ?? null,
                    'id_card_number' => $validated['id_card_number'],
                    'bank_name' => $validated['bank_name'],
                    'bank_account_number' => preg_replace('/\D/', '', $validated['bank_account_number']),
                    'bank_account_name' => $validated['bank_account_name'],
                    'auto_accept_bookings' => (bool) ($validated['auto_accept'] ?? false),
                    'service_all_areas' => (bool) ($validated['service_all_areas'] ?? false),
                    'max_distance_km' => $validated['max_distance_km'] ?? 20,
                    'status' => 'offline',
                    'verification_status' => 'pending',
                    'rejection_reason' => null,
                    'is_verified' => false,
                    'is_active' => false, // รอทีมงานอนุมัติก่อน
                ] + $hours;

                if ($request->hasFile('id_card_photo')) {
                    // ดิสก์ส่วนตัว: รูปบัตรเปิดผ่านลิงก์สาธารณะไม่ได้
                    $fields['id_card_photo'] = $images->storeCompressed($request->file('id_card_photo'), 'providers/id-cards', 'local', 2400);
                    $stored[] = ['local', $fields['id_card_photo']];
                    $replaced[] = ['local', $provider?->id_card_photo];
                }
                if ($request->hasFile('profile_photo')) {
                    $fields['profile_photo'] = $images->storeCompressed($request->file('profile_photo'), 'providers/profiles');
                    $stored[] = ['public', $fields['profile_photo']];
                    $replaced[] = ['public', $provider?->profile_photo];
                }

                if ($provider) {
                    // ล็อกแล้วดูซ้ำ: กดส่งสองครั้ง หรือทีมงานเพิ่งอนุมัติพอดี ต้องไม่ทับผลที่ใหม่กว่า
                    $locked = ServiceProvider::whereKey($provider->id)->lockForUpdate()->firstOrFail();
                    if ($locked->verification_status !== 'rejected') {
                        throw new \DomainException('ใบสมัครนี้ส่งไปแล้ว');
                    }
                    $locked->update($fields);
                    $saved = $locked;
                } else {
                    // เป็นไรเดอร์อยู่แล้ว → ผูกกัน (คนเดียวรับได้ทั้งงานส่งของและงานบริการ)
                    $rider = Rider::where('user_id', $user->id)->first();
                    $saved = ServiceProvider::create($fields + [
                        'user_id' => $user->id,
                        'owner_id' => $user->id,
                        'email' => $user->email,
                        'rider_id' => $rider?->id,
                    ]);
                    $rider?->update([
                        'rider_type' => 'both',
                        'service_provider_id' => $saved->id,
                        'service_categories' => array_values(array_unique($validated['categories'])),
                    ]);
                }

                $saved->categories()->sync($this->skills->syncPayload($validated['categories'], $validated['skills'] ?? null));
                $saved->areas()->sync(array_unique($validated['service_areas'] ?? []));
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($stored); // ธุรกรรมย้อนแล้ว ไฟล์ไม่ย้อนตาม

            return redirect()->back()->withInput()->with('error', $this->friendlyError($e));
        }

        $this->deleteFiles($replaced);

        return redirect()->route('provider.register.status')->with('success', 'ส่งใบสมัครแล้ว รอทีมงานตรวจ');
    }

    /**
     * สถานะใบสมัคร
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function status()
    {
        $provider = $this->currentProvider();

        if (! $provider) {
            return redirect()->route('provider.register');
        }
        if ($provider->verification_status === 'approved') {
            return redirect()->route('provider.dashboard');
        }

        return view('provider.registration.status', [
            'provider' => $provider->loadMissing(['categories', 'areas']),
            'pageTitle' => 'สถานะใบสมัคร',
        ]);
    }

    /**
     * โปรไฟล์และบัญชีรับเงิน
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function editProfile()
    {
        $provider = $this->currentProvider();
        if (! $provider) {
            return redirect()->route('provider.register');
        }

        return view('provider.profile.edit', $this->options($provider) + [
            'provider' => $provider,
            'pageTitle' => 'โปรไฟล์และบัญชีรับเงิน',
        ]);
    }

    /**
     * บันทึกโปรไฟล์ (ชื่อ เบอร์ แนะนำตัว รูป งานที่รับ)
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateProfile(Request $request)
    {
        $provider = $this->currentProvider();
        if (! $provider) {
            return redirect()->route('provider.register');
        }

        $this->digitsOnly($request);
        $validated = $request->validate([
            'display_name' => 'required|string|max:120',
            'description' => 'nullable|string|max:1000',
            'phone' => ['required', 'string', self::PHONE],
            'profile_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:3072',
            'categories' => 'required|array|min:1|max:10',
            'categories.*' => 'integer|exists:service_categories,id',
            'gender' => 'nullable|in:female,male',
            // ความถนัดต่อประเภทงาน: skills[หมวด][topics|match|years] — ตัวเลือกที่ไม่มีในสมุดถูกตัดทิ้งใน ProviderSkills
            'skills' => 'nullable|array|max:100',
            'skills.*' => 'nullable|array',
        ], self::MESSAGES);

        $newPhoto = null;
        $oldPhoto = $provider->profile_photo;

        try {
            DB::transaction(function () use ($request, $validated, $provider, &$newPhoto) {
                $fields = [
                    'name' => $validated['display_name'],
                    'display_name' => $validated['display_name'],
                    'description' => $validated['description'] ?? null,
                    'phone' => $validated['phone'],
                    'gender' => $validated['gender'] ?? null,
                ];
                if ($request->hasFile('profile_photo')) {
                    $newPhoto = app(ImageUploadService::class)->storeCompressed($request->file('profile_photo'), 'providers/profiles');
                    $fields['profile_photo'] = $newPhoto;
                }
                $provider->update($fields);
                $provider->categories()->sync($this->skills->syncPayload($validated['categories'], $validated['skills'] ?? null));
            });
        } catch (\Throwable $e) {
            $this->deleteFiles([['public', $newPhoto]]);

            return redirect()->back()->withInput()->with('error', $this->friendlyError($e));
        }

        if ($newPhoto) {
            $this->deleteFiles([['public', $oldPhoto]]);
        }

        return redirect()->route('provider.profile.edit')->with('success', 'บันทึกโปรไฟล์แล้ว');
    }

    /**
     * บันทึกบัญชีธนาคารที่แจ้งไว้กับทีมงาน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateBankInfo(Request $request)
    {
        $provider = $this->currentProvider();
        if (! $provider) {
            return redirect()->route('provider.register');
        }

        $validated = $request->validateWithBag('bank', [
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => ['required', 'string', self::BANK_ACCOUNT],
            'bank_account_name' => 'required|string|max:255',
        ], self::MESSAGES);
        $validated['bank_account_number'] = preg_replace('/\D/', '', $validated['bank_account_number']);

        $provider->update($validated);

        return redirect()->route('provider.profile.edit')->with('success', 'บันทึกบัญชีธนาคารแล้ว');
    }

    /**
     * ตั้งค่ารับงาน: เวลาทำงาน พื้นที่ ระยะทาง รับงานอัตโนมัติ
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function settings()
    {
        $provider = $this->currentProvider();
        if (! $provider) {
            return redirect()->route('provider.register');
        }

        return view('provider.settings.index', $this->options($provider) + [
            'provider' => $provider,
            'pageTitle' => 'ตั้งค่ารับงาน',
        ]);
    }

    /**
     * บันทึกการตั้งค่ารับงาน
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateSettings(Request $request)
    {
        $provider = $this->currentProvider();
        if (! $provider) {
            return redirect()->route('provider.register');
        }

        $validated = $request->validate([
            'auto_accept' => 'nullable|boolean',
            'service_all_areas' => 'nullable|boolean',
            'service_areas' => 'required_without:service_all_areas|array|max:20',
            'service_areas.*' => 'integer|exists:service_areas,id',
            'max_distance_km' => 'required|numeric|min:1|max:100',
            'work_schedule' => 'nullable|array',
        ], self::MESSAGES);
        $hours = $request->has('work_schedule') ? $this->hours->fields($request->input('work_schedule')) : [];

        try {
            DB::transaction(function () use ($validated, $hours, $provider) {
                $provider->update($hours + [
                    'auto_accept_bookings' => (bool) ($validated['auto_accept'] ?? false),
                    'service_all_areas' => (bool) ($validated['service_all_areas'] ?? false),
                    'max_distance_km' => $validated['max_distance_km'],
                ]);
                $provider->areas()->sync(array_unique($validated['service_areas'] ?? []));
            });
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $this->friendlyError($e));
        }

        return redirect()->route('provider.settings.index')->with('success', 'บันทึกการตั้งค่าแล้ว');
    }

    /** อนุมัติแล้ว → แดชบอร์ด · รอตรวจ → หน้าสถานะ · ไม่เคยสมัคร/ไม่ผ่าน = อยู่หน้าฟอร์มต่อได้ */
    private function leaveForm(?ServiceProvider $provider): ?\Illuminate\Http\RedirectResponse
    {
        return match (true) {
            $provider === null, $provider->verification_status === 'rejected' => null,
            $provider->verification_status === 'approved' => redirect()->route('provider.dashboard'),
            default => redirect()->route('provider.register.status'),
        };
    }

    /** ต้องยืนยันตัวตนก่อนสมัคร (ด่านเดียวกับแอป: middleware ekyc.verified) */
    private function needsKyc(): bool
    {
        return EkycGate::enforced() && ! auth()->user()->isKycVerified();
    }

    /**
     * ตัวเลือกในฟอร์ม + สิ่งที่เลือกไว้แล้ว
     *
     * @return array<string, mixed>
     */
    private function options(?ServiceProvider $provider): array
    {
        $categories = ServiceCategory::active()->ordered()->get();
        $oldSkills = old('skills');

        return [
            'categories' => $categories,
            'tradeGroups' => app(TradeCatalog::class)->grouped($categories),
            // ฟอร์มความถนัดของแต่ละประเภท + ที่เลือกไว้แล้ว
            'skillForms' => $categories->mapWithKeys(fn ($c) => [$c->id => $this->skills->form($c)])->all(),
            'pickedSkills' => is_array($oldSkills)
                ? $oldSkills
                : ($provider?->categories->mapWithKeys(fn ($c) => [$c->id => $this->skills->saved($c)])->all() ?? []),
            'areas' => ServiceArea::active()->orderBy('province')->orderBy('sort_order')->get(),
            'banks' => ServiceProviderApiController::BANKS,
            'pickedCategories' => array_map('intval', (array) old('categories', $provider?->categories->modelKeys() ?? [])),
            'pickedAreas' => array_map('intval', (array) old('service_areas', $provider?->areas->modelKeys() ?? [])),
            'photoUrl' => $provider ? ProviderPanel::photoUrl($provider) : null,
            'workHours' => $this->hours->present($provider),
        ];
    }

    /** ตัดขีดและช่องว่างที่คนชอบพิมพ์ในเบอร์โทรและเลขบัตร */
    private function digitsOnly(Request $request): void
    {
        foreach (['phone', 'id_card_number'] as $field) {
            if (is_string($request->input($field))) {
                // เบอร์แบบ +66 81... จากโปรไฟล์สมาชิก → 081...
                $request->merge([$field => preg_replace(['/[\s-]+/', '/^\+660?/'], ['', '0'], $request->input($field))]);
            }
        }
    }

    /**
     * @param  array<int, array{0: string, 1: ?string}>  $files
     */
    private function deleteFiles(array $files): void
    {
        foreach ($files as [$disk, $path]) {
            if (! $path) {
                continue;
            }
            try {
                Storage::disk($disk)->delete($path);
            } catch (\Throwable $e) {
                Log::warning('Provider file cleanup failed', ['disk' => $disk, 'error' => $e->getMessage()]);
            }
        }
    }
}
