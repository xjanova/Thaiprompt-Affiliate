<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiApiKey;
use App\Models\AiApiKeySetting;
use App\Models\FortuneCharacterVoiceClip;
use App\Models\FortuneTellingSetting;
use App\Services\AiApiKeyPoolService;
use App\Services\ApiKeyCreditService;
use App\Services\Fortune\FortuneCharacterVoiceService;
use App\Services\Tts\ElevenLabsKeyPool;
use App\Services\Tts\ElevenLabsTtsProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * 🎭 (2026-11-03) เสียงพากย์ตัวละคร — แม่หมอจันทรา / น้องบุษบา / แม่หมอโหมดคุณไสย (ElevenLabs v3)
 *
 * - (2026-11-04) ต่อ ElevenLabs ตรง — คีย์อยู่ใน AI Key Pool หมุนหลายบัญชี (ElevenLabsKeyPool)
 * - กด "สร้างเสียงตัวอย่าง" ทีละเสียง ฟังเทียบ แล้วเลือกเก็บเป็นเสียงของแต่ละตัวละคร
 * - ไฟล์ตัวอย่างแคชไว้ (ข้อความ+เสียงเดิม = ไฟล์เดิม กดซ้ำไม่เสียเครดิตซ้ำ)
 */
class FortuneCharacterVoiceController extends Controller
{
    protected const VOICES_CACHE_KEY = ElevenLabsKeyPool::VOICES_CACHE;

    protected const MODELS_CACHE_KEY = ElevenLabsKeyPool::MODELS_CACHE;

    protected const PLAN_CACHE_KEY = ElevenLabsKeyPool::PLAN_CACHE;

    protected const EFFECTS_CACHE_KEY = ElevenLabsKeyPool::EFFECTS_CACHE;

    public function index(): View
    {
        $settings = FortuneTellingSetting::getGlobalSettings();
        $service = new FortuneCharacterVoiceService($settings);

        $personas = [];
        foreach (FortuneCharacterVoiceService::personas() as $key => $persona) {
            $personas[$key] = $persona + [
                'selected_voice' => $service->voiceFor($key),
                'samples' => $service->samplesFor($key),
            ];
        }

        $voices = $service->provider()->isAvailable()
            ? $this->voices($service)
            : ['voices' => ElevenLabsTtsProvider::FALLBACK_VOICES, 'live' => false, 'max_chars' => ElevenLabsTtsProvider::MAX_CHARS];

        $models = $this->thaiModels($service->provider());

        return view('admin.fortune.character-voices.index', [
            'pageTitle' => '🎭 เสียงพากย์ตัวละคร',
            'hasKey' => $service->provider()->isAvailable(),
            'pool' => $this->poolView($settings),
            'voiceGaps' => $this->voiceGaps($personas, $voices['voices']),
            'model' => $service->provider()->model(),
            'models' => $models,
            // 🎚️ ฟอร์มจูนเปลี่ยนป้าย "โมเดลนี้ไม่ใช้" ตามโมเดลที่เลือกในดรอปดาวน์ทันที (ไม่ต้องบันทึกก่อน)
            'modelSettings' => collect($models)->mapWithKeys(fn ($m) => [$m['id'] => ElevenLabsTtsProvider::supportedVoiceSettings($m['id'])])->all(),
            'plan' => $this->plan($service->provider()),
            'dailyLimit' => $service->dailyCharLimit(),
            'usedToday' => $service->charsUsedToday(),
            'personas' => $personas,
            'voices' => $voices,
            'chatClipCount' => FortuneCharacterVoiceClip::where('purpose', 'chat')->where('status', 'completed')->count(),
            // 🎬 (2026-11-04) การ์ดเสียงอ่านฟรี (Google Cloud)
            'freeVoice' => FortuneFreeVoiceController::viewData($settings),
            'tuning' => $settings->getElevenlabsTuning(),
            'audioEffects' => $this->audioEffects($service->provider()),
            'supportedSettings' => ElevenLabsTtsProvider::supportedVoiceSettings($service->provider()->model()),
        ]);
    }

    /**
     * 🎚️ (2026-11-04) บันทึกค่าจูนเสียง ElevenLabs — เจ้าของสั่ง "ปรับตั้งค่า จูน เสียงได้ละเอียดตามที่ api อนุญาติ"
     *
     * เก็บทุกค่าที่ API รับ แม้โมเดลที่ใช้อยู่จะไม่ใช้บางค่า (เปลี่ยนโมเดลทีหลังค่าที่ตั้งไว้ยังอยู่)
     * provider เป็นคนกรองตอนส่งจริง · ปิด "ใช้ค่าที่จูนเอง" = ใช้ค่าที่ติดมากับเสียงนั้น
     */
    public function updateTuning(Request $request): RedirectResponse
    {
        $personaKeys = array_keys(FortuneCharacterVoiceService::personas());
        $validated = $request->validate($this->tuningRules($personaKeys), $this->tuningMessages());

        $personas = [];
        foreach ($personaKeys as $persona) {
            $in = $validated['personas'][$persona] ?? [];
            if ($field = $this->unknownEffect($in)) {
                return back()->withInput()->withErrors(["personas.$persona.$field" => 'ไม่มีเอฟเฟกต์นี้ในบัญชี ElevenLabs — เลือกจากรายการ']);
            }
            $personas[$persona] = $this->tuningPersona($in);
        }

        FortuneTellingSetting::getGlobalSettings()->setElevenlabsTuning($this->tuningSet($validated, $personas));

        return back()->with('success', '🎚️ บันทึกค่าจูนเสียงแล้ว — ห้องแชทใช้ค่านี้กับเสียงที่สร้างใหม่ตั้งแต่ตอนนี้');
    }

    /**
     * 🎧 (2026-11-04) AJAX — ลองฟังค่าจูนในฟอร์มก่อนบันทึก (เจ้าของสั่ง "ต้องมีการลองฟังเสียงที่จูนแล้วได้ด้วย")
     *
     * รับค่าชุดเดียวกับฟอร์มบันทึก (เฉพาะตัวละครที่กด) ไม่แตะค่าที่บันทึกไว้ · สร้างด้วยเสียงที่ตัวละครเลือกอยู่
     * ใช้แคชไฟล์ชุดเดียวกับห้องแชท — ค่าเดิมกดซ้ำได้ไฟล์เดิม ไม่เสียโควต้าซ้ำ
     * บันทึกค่านี้ทีหลัง ห้องแชทก็ได้ไฟล์ที่ลองฟังไว้แล้วทันที (กุญแจแคชตรงกัน)
     */
    public function previewTuning(Request $request): JsonResponse
    {
        $persona = (string) $request->input('persona');
        if (! FortuneCharacterVoiceService::isPersona($persona)) {
            return response()->json(['success' => false, 'error' => 'ไม่รู้จักตัวละครนี้'], 422);
        }

        $validated = $request->validate($this->tuningRules([$persona]) + [
            'text' => 'nullable|string|max:'.FortuneCharacterVoiceService::MAX_SAMPLE_CHARS,
            'model' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_\-\.]*$/'],
        ], $this->tuningMessages());

        $in = $validated['personas'][$persona] ?? [];
        if ($this->unknownEffect($in)) {
            return response()->json(['success' => false, 'error' => 'ไม่มีเอฟเฟกต์นี้ในบัญชี ElevenLabs — เลือกจากรายการ'], 422);
        }

        $service = new FortuneCharacterVoiceService;
        // 🎧 ลองฟังด้วยโมเดลที่เลือกในดรอปดาวน์ (ยังไม่บันทึก) — รับเฉพาะโมเดลไทยที่มีในบัญชี
        $model = (string) ($validated['model'] ?? '');
        if ($model !== '' && $model !== $service->provider()->model()) {
            if (! in_array($model, array_column($this->thaiModels($service->provider()), 'id'), true)) {
                return response()->json(['success' => false, 'error' => 'โมเดลนี้พูดภาษาไทยไม่ได้ หรือไม่มีในบัญชี ElevenLabs'], 422);
            }
            $service = $service->usingModel($model);
        }
        $tuning = $service->tuningFor($persona, $this->tuningSet($validated, [$persona => $this->tuningPersona($in)]));
        $text = trim((string) ($validated['text'] ?? '')) ?: FortuneCharacterVoiceService::personas()[$persona]['sample_text'];

        return $this->clipResponse($service->request($persona, $text, 'sample', null, 25, tuning: $tuning));
    }

    /** กฎตรวจค่าจูน — ค่ารวม + ค่าของตัวละครที่ส่งมา (ช่วงค่าตามที่ ElevenLabs รับ) */
    protected function tuningRules(array $personas): array
    {
        $id = ['nullable', 'string', 'regex:/^[a-z0-9_]{1,64}$/'];
        $rules = [
            'output_format' => 'required|in:'.implode(',', array_keys(ElevenLabsTtsProvider::OUTPUT_FORMATS)),
            'language_code' => 'nullable|in:th',
            'apply_text_normalization' => 'required|in:auto,on,off',
        ];
        foreach ($personas as $persona) {
            $p = "personas.$persona.";
            $rules += [
                $p.'custom' => 'nullable|boolean',
                $p.'use_speaker_boost' => 'nullable|boolean',
                $p.'seed' => 'nullable|integer|min:0|max:'.ElevenLabsTtsProvider::SEED_MAX,
                $p.'filter_preset_id' => $id,
                $p.'environment_id' => $id,
                $p.'background_noise_id' => $id,
            ];
            foreach (ElevenLabsTtsProvider::SETTING_RANGES as $field => [$min, $max]) {
                $rules[$p.$field] = "nullable|numeric|min:$min|max:$max";
            }
        }

        return $rules;
    }

    protected function tuningMessages(): array
    {
        return [
            '*.numeric' => 'ค่าที่ใส่ต้องเป็นตัวเลข',
            '*.min' => 'ค่าต่ำกว่าที่ ElevenLabs รับ',
            '*.max' => 'ค่าสูงกว่าที่ ElevenLabs รับ',
        ];
    }

    /**
     * เอฟเฟกต์ต้องมีอยู่จริงในบัญชี — id ที่ไม่มี ElevenLabs ตอบ 404 ทั้งคำขอ (เสียงไม่ออกเลย)
     *
     * @return string|null ชื่อช่องที่เลือกเอฟเฟกต์ที่ไม่มี · null = ผ่าน
     */
    protected function unknownEffect(array $in): ?string
    {
        $effects = $this->audioEffects((new FortuneCharacterVoiceService)->provider())['effects'];
        $known = [
            'filter_preset_id' => array_column($effects['filter_presets'], 'id'),
            'environment_id' => array_column($effects['environments'], 'id'),
            'background_noise_id' => array_column($effects['background_noises'], 'id'),
        ];
        foreach ($known as $field => $ids) {
            if (! empty($in[$field]) && ! in_array($in[$field], $ids, true)) {
                return $field;
            }
        }

        return null;
    }

    /** ค่าจากฟอร์มของตัวละครหนึ่งตัว → รูปที่เก็บ (ตัวเลขปัด 2 ตำแหน่ง · ช่องว่าง = null) */
    protected function tuningPersona(array $in): array
    {
        $num = fn (string $field) => isset($in[$field]) && $in[$field] !== '' ? round((float) $in[$field], 2) : null;

        return [
            'custom' => (bool) ($in['custom'] ?? false),
            'stability' => $num('stability'),
            'similarity_boost' => $num('similarity_boost'),
            'style' => $num('style'),
            'use_speaker_boost' => (bool) ($in['use_speaker_boost'] ?? false),
            'speed' => $num('speed'),
            'clone_strength' => $num('clone_strength'),
            'seed' => isset($in['seed']) && $in['seed'] !== '' ? (int) $in['seed'] : null,
            'filter_preset_id' => ($in['filter_preset_id'] ?? '') ?: null,
            'environment_id' => ($in['environment_id'] ?? '') ?: null,
            'send_level' => $num('send_level'),
            'distance' => $num('distance'),
            'background_noise_id' => ($in['background_noise_id'] ?? '') ?: null,
            'pan' => $num('pan'),
        ];
    }

    /** ค่าจูนทั้งชุด (รูปเดียวกับที่บันทึกใน settings) */
    protected function tuningSet(array $validated, array $personas): array
    {
        return [
            'output_format' => $validated['output_format'],
            'language_code' => $validated['language_code'] ?? null,
            'apply_text_normalization' => $validated['apply_text_normalization'],
            'personas' => $personas,
        ];
    }

    /**
     * บันทึกโมเดลเสียง + เพดานรายวัน (คีย์อยู่ในพูล — ดู storeKey)
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'elevenlabs_tts_model' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9][a-z0-9_\-\.]*$/'],
            'character_voice_daily_char_limit' => 'nullable|integer|min:1000|max:2000000',
        ], [
            'elevenlabs_tts_model.regex' => 'ชื่อโมเดลไม่ถูกต้อง (เช่น eleven_v3)',
        ]);

        $settings = FortuneTellingSetting::getGlobalSettings();
        $update = [
            'character_voice_daily_char_limit' => $validated['character_voice_daily_char_limit'] ?? null,
        ];

        // โมเดลต้องพูดไทยได้ในบัญชีที่ใช้อยู่ — เช็คก่อนบันทึกอะไรทั้งนั้น จะได้ไม่บันทึกครึ่งๆ กลางๆ
        $model = trim((string) ($validated['elevenlabs_tts_model'] ?? ''));
        if ($model !== '' && ! collect($this->thaiModels((new FortuneCharacterVoiceService($settings))->provider()))->contains(fn ($m) => $m['id'] === $model)) {
            return back()->withInput()
                ->withErrors(['elevenlabs_tts_model' => 'โมเดลนี้พูดภาษาไทยไม่ได้ หรือไม่มีในบัญชี ElevenLabs — เลือกจากรายการ']);
        }

        $settings->setElevenlabsTtsModel($model !== '' ? $model : null);
        $settings->update($update);
        FortuneTellingSetting::clearSettingsCache();

        return back()->with('success', '✅ บันทึกการตั้งค่าเสียงตัวละครแล้ว');
    }

    /**
     * 🔁 (2026-12-26) เพิ่มบัญชี ElevenLabs เข้าพูล — ทดสอบก่อน (ถามยอดเครดิต ไม่เสียโควต้า) ไม่ผ่าน = ไม่บันทึก
     */
    public function storeKey(Request $request, ApiKeyCreditService $credits): RedirectResponse
    {
        // ⚠️ ห้ามใส่ key ลงใน error / old input — validate ล้มต้องไม่พาคีย์กลับไปที่ session
        $validator = Validator::make($request->all(), [
            'name' => 'nullable|string|max:100',
            'priority' => 'nullable|integer|min:0|max:100',
            'elevenlabs_api_key' => ['required', 'string', 'regex:/^\s*[A-Za-z0-9_]{20,200}\s*$/'],
        ], [
            'elevenlabs_api_key.required' => 'วาง API key ก่อนกดเพิ่ม',
            'elevenlabs_api_key.regex' => 'รูปแบบ key ไม่ถูกต้อง — คัดลอก key จาก elevenlabs.io → Developers → API Keys (ปกติขึ้นต้นด้วย sk_)',
        ]);
        $reject = fn ($errors) => back()->withInput($request->except('elevenlabs_api_key'))->withErrors($errors);
        if ($validator->fails()) {
            return $reject($validator);
        }

        $secret = trim((string) $request->input('elevenlabs_api_key'));
        $existing = AiApiKey::forProvider(ElevenLabsKeyPool::PROVIDER)->get();
        if ($same = $existing->first(fn (AiApiKey $k) => $k->api_key === $secret)) {
            return $reject(['elevenlabs_api_key' => 'key นี้อยู่ในพูลแล้ว ("'.$same->name.'")']);
        }

        $check = (new ElevenLabsTtsProvider(FortuneTellingSetting::getGlobalSettings(), $secret))->credits();
        if (! $check['success']) {
            return $reject(['elevenlabs_api_key' => 'ใช้ key นี้ไม่ได้: '.$check['error']]);
        }

        $key = AiApiKey::create([
            'name' => trim((string) $request->input('name')) ?: 'ElevenLabs '.($existing->count() + 1),
            'provider' => ElevenLabsKeyPool::PROVIDER,
            'api_key' => $secret,
            'purpose' => 'tts',
            'priority' => (int) $request->input('priority', 50),
            'is_active' => true,
            'last_test_passed_at' => now(),
            'last_test_message' => 'OK — ทดสอบตอนเพิ่มจากหน้าเสียงตัวละคร',
        ]);
        $credits->refresh($key);

        $message = '✅ เพิ่มบัญชี "'.$key->name.'" แล้ว '.($check['balance'] !== null
            ? '(เหลือ '.number_format((int) $check['balance']).' เครดิต)'
            : '(key นี้ไม่มีสิทธิ์ดูยอด แต่สร้างเสียงได้)');
        $account = ApiKeyCreditService::stored($key)['account'] ?? null;
        $twin = $account ? $existing->first(fn (AiApiKey $k) => (ApiKeyCreditService::stored($k)['account'] ?? null) === $account) : null;
        if ($twin) {
            $message .= ' — ⚠️ เป็นบัญชีเดียวกับ "'.$twin->name.'" ใช้เครดิตก้อนเดียวกัน หมุนสลับแล้วเครดิตไม่ได้เพิ่ม';
        }

        return back()->with('success', $message);
    }

    /**
     * AJAX — สร้าง (หรือดึงจากแคช) เสียงตัวอย่างของตัวละคร 1 เสียง
     */
    public function sample(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'persona' => 'required|in:'.implode(',', array_keys(FortuneCharacterVoiceService::personas())),
            'voice_id' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6,64}$/'],
            'text' => 'nullable|string|max:'.FortuneCharacterVoiceService::MAX_SAMPLE_CHARS,
        ]);

        $service = new FortuneCharacterVoiceService;
        if (! $this->isKnownVoice($service, $validated['voice_id'])) {
            return response()->json(['success' => false, 'error' => 'ไม่รู้จักเสียงนี้'], 422);
        }

        $text = trim((string) ($validated['text'] ?? '')) ?: FortuneCharacterVoiceService::personas()[$validated['persona']]['sample_text'];
        $result = $service->request($validated['persona'], $text, 'sample', $validated['voice_id'], 25);

        return $this->clipResponse($result);
    }

    /**
     * AJAX — poll สถานะเสียงที่ยังสร้างไม่เสร็จ
     */
    public function clipStatus(FortuneCharacterVoiceClip $clip): JsonResponse
    {
        $clip = (new FortuneCharacterVoiceService)->refresh($clip, 20);

        return response()->json(['success' => $clip->status !== 'failed', 'data' => $clip->toPublicArray(), 'error' => $clip->status === 'failed' ? $clip->error : null]);
    }

    /**
     * AJAX — เลือกเสียงให้ตัวละคร
     */
    public function select(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'persona' => 'required|in:'.implode(',', array_keys(FortuneCharacterVoiceService::personas())),
            'voice_id' => ['required', 'string', 'regex:/^[A-Za-z0-9]{6,64}$/'],
        ]);

        $service = new FortuneCharacterVoiceService;
        if (! $this->isKnownVoice($service, $validated['voice_id'])) {
            return response()->json(['success' => false, 'error' => 'ไม่รู้จักเสียงนี้'], 422);
        }

        $service->selectVoice($validated['persona'], $validated['voice_id']);

        return response()->json([
            'success' => true,
            'message' => 'เลือกเสียงให้ '.FortuneCharacterVoiceService::personas()[$validated['persona']]['label'].' แล้ว',
        ]);
    }

    /**
     * ล้างรายชื่อเสียงที่แคชไว้ แล้วดึงใหม่
     */
    public function refreshVoices(): RedirectResponse
    {
        Cache::forget(self::VOICES_CACHE_KEY);
        $voices = $this->voices(new FortuneCharacterVoiceService);

        return back()->with(
            $voices['live'] ? 'success' : 'error',
            $voices['live']
                ? 'ดึงรายชื่อเสียงจากบัญชี ElevenLabs แล้ว ('.count($voices['voices']).' เสียง)'
                : 'ดึงรายชื่อเสียงจาก ElevenLabs ไม่สำเร็จ — ใช้รายชื่อสำรองไปก่อน'
        );
    }

    /**
     * 🔁 (2026-12-26) ข้อมูลบัญชีในพูลสำหรับการ์ดบนหน้านี้ (ยังไม่มีตารางพูล = ว่าง)
     */
    protected function poolView(FortuneTellingSetting $settings): array
    {
        $view = [
            'keys' => [], 'mode' => 'round_robin', 'modes' => AiApiKey::ROTATION_MODES, 'next' => null,
            'totals' => null, 'twins' => [], 'legacy' => $settings->getElevenlabsApiKeyMasked(),
        ];
        $pool = app(ElevenLabsKeyPool::class);
        if (! $pool->inCharge()) {
            return $view;
        }

        $models = AiApiKey::forProvider(ElevenLabsKeyPool::PROVIDER)->get();
        $accounts = $models->groupBy(fn (AiApiKey $k) => ApiKeyCreditService::stored($k)['account'] ?? 'key-'.$k->id);
        $mode = AiApiKeySetting::forProvider(ElevenLabsKeyPool::PROVIDER)->rotation_mode;

        return array_merge($view, [
            'keys' => app(AiApiKeyPoolService::class)->getKeysWithStats(ElevenLabsKeyPool::PROVIDER),
            'mode' => $mode,
            // โหมดสุ่มบอกคิวถัดไปล่วงหน้าไม่ได้
            'next' => $mode === 'random' ? null : $pool->queue()->first()?->id,
            'totals' => ApiKeyCreditService::totals($pool->activeKeys()),
            'twins' => $accounts->filter(fn ($keys) => $keys->count() > 1)->flatten()->pluck('id')->all(),
            'legacy' => null,
        ]);
    }

    /**
     * ตัวละครที่เสียงที่เลือกไว้ไม่มีในบางบัญชี — สลับไปบัญชีนั้นแล้วพูดด้วยเสียงนี้ไม่ได้
     *
     * @return array<int, array{persona: string, accounts: string}>
     */
    protected function voiceGaps(array $personas, array $voices): array
    {
        $missing = array_column($voices, 'missing_in', 'id');

        return collect($personas)
            ->filter(fn ($p) => ! empty($missing[$p['selected_voice']]))
            ->map(fn ($p) => ['persona' => $p['label'], 'accounts' => implode(', ', $missing[$p['selected_voice']])])
            ->values()
            ->all();
    }

    /**
     * รายชื่อเสียง — แคช 1 ชม. เฉพาะตอนดึงสดได้ (ดึงไม่ได้ไม่แคช จะได้ลองใหม่รอบหน้า)
     */
    protected function voices(FortuneCharacterVoiceService $service): array
    {
        $cached = Cache::get(self::VOICES_CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $voices = $service->provider()->listVoices();
        if ($voices['live']) {
            Cache::put(self::VOICES_CACHE_KEY, $voices, 3600);
        }

        return $voices;
    }

    /**
     * โมเดลที่พูดไทยได้ — ดึงสดจาก /v1/models (ฟรี) แคช 1 ชม. เฉพาะตอนดึงสดได้
     * ไม่มี key / ดึงไม่ได้ = ใช้รายชื่อสำรอง (v4, v4 Turbo, v3, v3 Conversational)
     * โมเดลที่ตั้งไว้อยู่แล้วแต่ไม่อยู่ในรายชื่อ ยังแสดงให้เห็น จะได้ไม่ถูกเปลี่ยนเงียบๆ ตอนกดบันทึก
     */
    protected function thaiModels(ElevenLabsTtsProvider $provider, bool $fresh = false): array
    {
        $cached = $fresh ? null : Cache::get(self::MODELS_CACHE_KEY);
        if (! is_array($cached)) {
            $cached = $provider->isAvailable()
                ? $provider->listModels()
                : ['models' => ElevenLabsTtsProvider::FALLBACK_MODELS, 'live' => false];
            if ($cached['live']) {
                Cache::put(self::MODELS_CACHE_KEY, $cached, 3600);
            }
        }

        $models = array_values(array_filter($cached['models'], fn ($m) => $m['thai']));
        $current = $provider->model();
        if (! collect($models)->contains(fn ($m) => $m['id'] === $current)) {
            $models[] = ['id' => $current, 'name' => $current, 'thai' => true, 'cost' => 1.0, 'max_chars' => null];
        }

        return $models;
    }

    /**
     * 💳 แพ็ก ElevenLabs ของบัญชี (เครดิตต่อเดือน + ราคา) — ใช้ประมาณค่าใช้จ่ายของแต่ละโมเดล
     * แคช 6 ชม. เฉพาะตอนอ่านได้ · อ่านไม่ได้ (key จำกัดสิทธิ์ / ล่ม) = null หน้าแสดงแค่เครดิต
     *
     * @return array{tier: ?string, limit: int, price_usd: ?float}|null
     */
    protected function plan(ElevenLabsTtsProvider $provider): ?array
    {
        if (! $provider->isAvailable()) {
            return null;
        }

        $cached = Cache::get(self::PLAN_CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $credits = $provider->credits();
        if (! $credits['success'] || ! $credits['limit']) {
            return null;
        }

        $plan = ['tier' => $credits['tier'] ?? null, 'limit' => (int) $credits['limit'], 'price_usd' => $credits['price_usd'] ?? null];
        Cache::put(self::PLAN_CACHE_KEY, $plan, 6 * 3600);

        return $plan;
    }

    /**
     * 🎚️ เอฟเฟกต์เสียงของบัญชี — แคช 1 วัน เฉพาะตอนดึงสดได้ (รายชื่อนี้แทบไม่เปลี่ยน)
     */
    protected function audioEffects(ElevenLabsTtsProvider $provider): array
    {
        $cached = Cache::get(self::EFFECTS_CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $effects = $provider->isAvailable()
            ? $provider->listAudioEffects()
            : ['effects' => ElevenLabsTtsProvider::FALLBACK_AUDIO_EFFECTS, 'live' => false];
        if ($effects['live']) {
            Cache::put(self::EFFECTS_CACHE_KEY, $effects, 86400);
        }

        return $effects;
    }

    /**
     * เสียงที่ยอมให้สร้าง/เลือก = เสียงในบัญชี + เสียงมาตรฐานสำรอง (เสียงเริ่มต้นของตัวละครอยู่ในชุดนี้)
     */
    protected function isKnownVoice(FortuneCharacterVoiceService $service, string $voiceId): bool
    {
        $list = ElevenLabsTtsProvider::FALLBACK_VOICES;
        if ($service->provider()->isAvailable()) {
            $list = array_merge($list, $this->voices($service)['voices']);
        }

        return collect($list)->contains(fn ($v) => $v['id'] === $voiceId);
    }

    protected function clipResponse(array $result): JsonResponse
    {
        $clip = $result['clip'];

        return response()->json([
            'success' => $result['success'],
            'data' => $clip?->toPublicArray(),
            'error' => $result['error'],
        ], $result['success'] ? 200 : $result['code']);
    }
}
