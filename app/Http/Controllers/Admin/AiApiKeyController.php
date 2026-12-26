<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ApiKeyRejectedException;
use App\Http\Controllers\Controller;
use App\Models\AiApiKey;
use App\Models\AiApiKeySetting;
use App\Models\AiApiKeyUsageLog;
use App\Models\FortuneTellingSetting;
use App\Services\AiApiKeyHealthProbeService;
use App\Services\AiApiKeyPoolService;
use App\Services\ApiKeyCreditService;
use App\Services\Tts\ElevenLabsTtsProvider;
use App\Support\AnthropicMessages;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * AI API Key Controller
 *
 * จัดการ API Keys สำหรับ AI Providers ในหน้า Admin
 */
class AiApiKeyController extends Controller
{
    protected AiApiKeyPoolService $poolService;

    public function __construct(AiApiKeyPoolService $poolService)
    {
        $this->poolService = $poolService;
    }

    /**
     * หน้า Dashboard แสดงสถานะ API Keys ทั้งหมด
     */
    public function index(): View
    {
        $dashboardData = $this->poolService->getDashboardData();

        return view('admin.ai-api-keys.index', [
            'summary' => $dashboardData['summary'],
            'providers' => $dashboardData['providers'],
            'rotationModes' => $dashboardData['rotation_modes'],
            'allProviders' => AiApiKey::PROVIDERS,
            'pageTitle' => 'จัดการ AI API Keys',
        ]);
    }

    /**
     * แสดง keys ของ provider ที่ระบุ
     */
    public function provider(string $provider): View
    {
        $providerName = AiApiKey::PROVIDERS[$provider] ?? $provider;
        $keys = $this->poolService->getKeysWithStats($provider);
        $settings = AiApiKeySetting::forProvider($provider);
        $stats = $this->poolService->getProviderStats($provider);

        return view('admin.ai-api-keys.provider', [
            'provider' => $provider,
            'providerName' => $providerName,
            'keys' => $keys,
            'settings' => $settings,
            'stats' => $stats,
            'rotationModes' => AiApiKey::ROTATION_MODES,
            'pageTitle' => "จัดการ {$providerName} API Keys",
        ]);
    }

    /**
     * ฟอร์มสร้าง key ใหม่
     */
    public function create(?string $provider = null): View
    {
        return view('admin.ai-api-keys.create', [
            'provider' => $provider,
            'providers' => AiApiKey::PROVIDERS,
            'modelsByProvider' => AiApiKey::MODELS_BY_PROVIDER,
            'modelLabels' => AiApiKey::modelOptionLabels(),   // 💰 (2026-10-30) ชื่อ + ราคาใน dropdown
            'defaultBaseUrls' => AiApiKey::DEFAULT_BASE_URLS,
            'pageTitle' => 'เพิ่ม API Key ใหม่',
        ]);
    }

    /**
     * บันทึก key ใหม่
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'provider' => 'required|string|in:'.implode(',', array_keys(AiApiKey::PROVIDERS)),
            'model' => 'nullable|string|max:100',                  // 🎯 Per-key model
            'base_url' => 'nullable|string|max:255|url',           // 🌐 Per-key base URL
            'api_key' => 'required|string|min:10',
            'priority' => 'nullable|integer|min:0|max:100',
            'purpose' => 'nullable|in:'.implode(',', array_keys(AiApiKey::PURPOSES)),  // 🎯 (2026-05-23) ใช้ PURPOSES const — รวม chat_paid + future-proof
            'tokens_limit_daily' => 'nullable|integer|min:0',
            'tokens_limit_monthly' => 'nullable|integer|min:0',
            'rate_limit_per_minute' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        // 🎙️ (2026-12-26) ใส่คีย์ ElevenLabs เดิมซ้ำ = หมุนไปก็เครดิตก้อนเดียวกัน
        if ($validated['provider'] === 'elevenlabs'
            && AiApiKey::forProvider('elevenlabs')->get()->contains(fn (AiApiKey $k) => $k->api_key === trim($validated['api_key']))) {
            return response()->json(['success' => false, 'message' => 'คีย์นี้อยู่ในพูลแล้ว'], 422);
        }

        try {
            $key = $this->poolService->addKey($validated);
        } catch (QueryException $sqlErr) {
            // 🩹 (2026-05-05) Migration not run — purpose enum ยังไม่มีค่าใหม่
            //    free_card (2026-05-05) / sensitive (2026-05-07) / tts (2026-05-08)
            $needsMigration = ['free_card', 'sensitive', 'tts', 'prediction_deep', 'prediction_celtic', 'chat_paid'];
            if (in_array($validated['purpose'] ?? null, $needsMigration, true)
                && str_contains($sqlErr->getMessage(), 'Data truncated for column')) {
                return response()->json([
                    'success' => false,
                    'message' => '❌ Migration ยังไม่รัน — โปรดรัน `php artisan migrate` แล้วลองใหม่ '
                        ."(เพิ่ม '{$validated['purpose']}' ใน enum purpose)",
                ], 422);
            }
            throw $sqlErr;
        }

        // 🛡️ (2026-05-13) Auto-test ทันทีหลัง add — key จะ "ลงสนาม" ก็ต่อเมื่อเทสผ่าน
        //   user spec: "ทุกคีย์ต้องเทสผ่านมาแล้วจึงจะนำมาลงสนาม"
        //   พฤติกรรม:
        //     - test pass → set last_test_passed_at = now() → key ใช้ได้ทันที
        //     - test fail → set last_test_failed_at → key ถูก skip ใน available()
        //                   admin ต้องแก้ key + คลิก "ทดสอบ" ใหม่
        $testResult = ['passed' => false, 'message' => null];
        try {
            $result = $this->testApiKey($key);
            $key->update([
                'last_test_passed_at' => now(),
                'last_test_message' => 'OK ('.($result['response_time_ms'] ?? '-').'ms) — auto-test',
            ]);
            $testResult = ['passed' => true, 'response_time_ms' => $result['response_time_ms'] ?? null, 'message' => $result['model_warning'] ?? null];
            $this->refreshCredits($key);
        } catch (\Throwable $testErr) {
            $key->update([
                'last_test_failed_at' => now(),
                'last_test_message' => mb_substr('Auto-test failed: '.\App\Support\SafeLog::exceptionMessage($testErr), 0, 500),
            ]);
            $testResult = ['passed' => false, 'message' => \App\Support\SafeLog::exceptionMessage($testErr)];
        }

        return response()->json([
            'success' => true,
            'message' => $testResult['passed']
                ? '✅ เพิ่ม API Key สำเร็จ + เทสผ่าน — key พร้อมใช้ใน Pool'.($testResult['message'] ? ' (⚠️ '.$testResult['message'].')' : '')
                : '⚠️ เพิ่ม API Key สำเร็จ แต่เทสไม่ผ่าน — key จะไม่ถูกเลือก จนกว่าจะแก้ + ทดสอบใหม่ ('.($testResult['message'] ?? 'unknown error').')',
            'data' => [
                'id' => $key->id,
                'name' => $key->name,
                'provider' => $key->provider,
                'test_passed' => $testResult['passed'],
                'test_message' => $testResult['message'] ?? null,
            ],
        ]);
    }

    /**
     * ฟอร์มแก้ไข key
     */
    public function edit(int $id): View
    {
        $key = AiApiKey::findOrFail($id);

        return view('admin.ai-api-keys.edit', [
            'key' => $key,
            'providers' => AiApiKey::PROVIDERS,
            'modelsByProvider' => AiApiKey::MODELS_BY_PROVIDER,
            'modelLabels' => AiApiKey::modelOptionLabels(),   // 💰 (2026-10-30) ชื่อ + ราคาใน dropdown
            'defaultBaseUrls' => AiApiKey::DEFAULT_BASE_URLS,
            'pageTitle' => "แก้ไข {$key->name}",
        ]);
    }

    /**
     * อัพเดท key
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'model' => 'nullable|string|max:100',                  // 🎯 Per-key model
            'base_url' => 'nullable|string|max:255|url',           // 🌐 Per-key base URL
            'api_key' => 'nullable|string|min:10',  // nullable เพื่อไม่ต้องส่งถ้าไม่เปลี่ยน
            'priority' => 'nullable|integer|min:0|max:100',
            'purpose' => 'nullable|in:'.implode(',', array_keys(AiApiKey::PURPOSES)),  // 🎯 (2026-05-23) ใช้ PURPOSES const — รวม chat_paid + future-proof
            'tokens_limit_daily' => 'nullable|integer|min:0',
            'tokens_limit_monthly' => 'nullable|integer|min:0',
            'rate_limit_per_minute' => 'nullable|integer|min:0',
            'notes' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        // ลบ api_key ถ้าว่าง (ไม่เปลี่ยน)
        $apiKeyChanged = ! empty($validated['api_key']);
        if (! $apiKeyChanged) {
            unset($validated['api_key']);
        }

        // 🔐 (2026-10-30, owner) เทส key ใหม่ "ก่อน" บันทึก — เดิมบันทึกทับก่อนแล้วค่อยเทส
        //   เคสจริง: เบราว์เซอร์เติมรหัสผ่านลงช่อง API Key ตอนแอดมินแก้โมเดล → key #37 กับ #23 โดนทับจนยิงไม่ได้
        //   ถ้าค่ายปฏิเสธ key ใหม่ ให้คง key เดิมไว้ ส่วนการตั้งค่าอื่นยังบันทึกตามปกติ
        $existing = AiApiKey::findOrFail($id);
        $modelCheck = null;
        $testResult = null;
        if ($apiKeyChanged) {
            $testResult = $modelCheck = $this->testCandidateKey($existing, $validated);
            if ($testResult['rejected']) {
                unset($validated['api_key']);
            }
        } elseif (array_key_exists('model', $validated) && ($validated['model'] ?: null) !== ($existing->model ?: null)) {
            // 🔬 เปลี่ยนแค่โมเดลก็ต้องดูว่าบัญชีนี้มีโมเดลนั้นไหม เพราะ router อ่านโมเดลจาก key แล้ว
            //   ใช้แค่คำเตือน — เทสไม่สำเร็จไม่ขวางการบันทึก และไม่แตะสถานะเทสของ key
            $modelCheck = $this->testCandidateKey($existing, $validated);
        }
        $modelWarning = $modelCheck['model_warning'] ?? null;

        try {
            $key = $this->poolService->updateKey($id, $validated);
        } catch (QueryException $sqlErr) {
            // 🩹 (2026-05-05) Migration not run — purpose enum ยังไม่มีค่าใหม่
            //    free_card (2026-05-05) / sensitive (2026-05-07) / tts (2026-05-08)
            $needsMigration = ['free_card', 'sensitive', 'tts', 'prediction_deep', 'prediction_celtic', 'chat_paid'];
            if (in_array($validated['purpose'] ?? null, $needsMigration, true)
                && str_contains($sqlErr->getMessage(), 'Data truncated for column')) {
                return response()->json([
                    'success' => false,
                    'message' => '❌ Migration ยังไม่รัน — โปรดรัน `php artisan migrate` แล้วลองใหม่ '
                        ."(เพิ่ม '{$validated['purpose']}' ใน enum purpose)",
                ], 422);
            }
            throw $sqlErr;
        }

        // 🛡️ (2026-05-13) บันทึกผลเทสเมื่อ api_key เปลี่ยน (กัน key ใหม่ broken)
        //   ถ้าแก้แค่ name/priority/purpose/limit → ไม่ต้อง re-test (เร็วกว่า)
        if ($testResult !== null && $testResult['rejected']) {
            // ไม่แตะสถานะเทสของ key เดิม — key นั้นยังใช้งานได้เหมือนก่อนกดบันทึก
            return response()->json([
                'success' => false,
                'api_key_rejected' => true,
                'message' => "⚠️ ไม่เปลี่ยน API Key เพราะผู้ให้บริการปฏิเสธค่าที่กรอก (HTTP {$testResult['status']}) "
                    .'— key เดิมยังใช้งานอยู่ และบันทึกการตั้งค่าอื่นแล้ว กรุณาตรวจว่าเบราว์เซอร์ไม่ได้เติมรหัสผ่านลงช่องนี้',
            ], 422);
        }

        if ($testResult !== null) {
            $key->update($testResult['passed']
                ? [
                    'last_test_passed_at' => now(),
                    'last_test_failed_at' => null,
                    'last_test_message' => 'OK ('.($testResult['response_time_ms'] ?? '-').'ms) — auto-test after update',
                ]
                : [
                    'last_test_failed_at' => now(),
                    'last_test_message' => mb_substr('Auto-test (update) failed: '.$testResult['message'], 0, 500),
                ]);
            if ($testResult['passed']) {
                // คีย์ใหม่ใช้ได้ = ล็อกของคีย์เก่าไม่มีความหมายแล้ว (ปิดเองด้วยมือยังปิดอยู่)
                if ($key->is_critical) {
                    $key->clearCritical();
                }
                $this->refreshCredits($key);
            }
        }

        $message = $apiKeyChanged
            ? ($testResult['passed']
                ? '✅ อัพเดท + เทสผ่าน — key พร้อมใช้'
                : '⚠️ อัพเดทแล้ว แต่ key ใหม่เทสไม่ผ่าน ('.($testResult['message'] ?? 'unknown').') — กรุณาแก้แล้วทดสอบ')
            : 'อัพเดท API Key สำเร็จ';

        return response()->json([
            'success' => true,
            'warning' => ($testResult !== null && ! $testResult['passed']) || $modelWarning !== null,
            'message' => $modelWarning !== null ? "{$message}\n⚠️ {$modelWarning}" : $message,
            'data' => [
                'id' => $key->id,
                'name' => $key->name,
                'is_active' => $key->is_active,
            ],
        ]);
    }

    /**
     * 🔐 เทส key ใหม่โดยยังไม่บันทึกลง DB
     *
     * rejected = ค่ายตอบชัดว่า key ใช้ไม่ได้ — 401 หรือ 400 ที่บ่นเรื่อง API key (Gemini, xAI ตอบแบบนี้)
     * ⚠️ timeout / 5xx / 429 ไม่นับว่าปฏิเสธ — ค่ายล่มตอนกำลังเปลี่ยน key ที่รั่ว แอดมินต้องยังบันทึกได้
     * ⚠️ 403 ก็ไม่นับ — key OpenAI แบบจำกัดสิทธิ์อาจอ่าน /models ไม่ได้ ทั้งที่ยิงงานจริงได้
     *
     * @param  array<string, mixed>  $validated  ค่าที่กำลังจะบันทึก (รวม api_key, model, base_url ใหม่)
     * @return array{passed: bool, rejected: bool, status: int|null, message: string|null, response_time_ms: int|float|null, model_warning: string|null}
     */
    protected function testCandidateKey(AiApiKey $key, array $validated): array
    {
        try {
            $result = $this->testApiKey($key->replicate()->fill($validated));

            return [
                'passed' => true,
                'rejected' => false,
                'status' => null,
                'message' => null,
                'response_time_ms' => $result['response_time_ms'] ?? null,
                'model_warning' => $result['model_warning'] ?? null,
            ];
        } catch (\Throwable $testErr) {
            $response = $testErr instanceof ClientException ? $testErr->getResponse() : null;
            $status = $response?->getStatusCode();

            return [
                'passed' => false,
                'rejected' => $testErr instanceof ApiKeyRejectedException || $status === 401
                    || ($status === 400 && preg_match('/api[ _-]?key/i', (string) $response->getBody()) === 1),
                'status' => $status ?? ($testErr instanceof ApiKeyRejectedException ? 401 : null),
                'message' => \App\Support\SafeLog::exceptionMessage($testErr),
                'response_time_ms' => null,
                'model_warning' => null,
            ];
        }
    }

    /**
     * ลบ key
     */
    public function destroy(int $id): JsonResponse
    {
        $this->poolService->deleteKey($id);

        return response()->json([
            'success' => true,
            'message' => 'ลบ API Key สำเร็จ',
        ]);
    }

    /**
     * Toggle enable/disable key
     */
    public function toggle(int $id): JsonResponse
    {
        $key = $this->poolService->toggleKey($id);

        return response()->json([
            'success' => true,
            'message' => $key->is_active ? 'เปิดใช้งาน API Key แล้ว' : 'ปิดใช้งาน API Key แล้ว',
            'data' => [
                'id' => $key->id,
                'is_active' => $key->is_active,
            ],
        ]);
    }

    /**
     * Reset error counters
     */
    public function resetErrors(int $id): JsonResponse
    {
        $key = AiApiKey::findOrFail($id);
        $key->update([
            'consecutive_errors' => 0,
            'error_check_attempts' => 0,    // 🩺 reset health-check counter
            'last_error' => null,
            'last_error_at' => null,
            'disabled_until' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'รีเซ็ต error counters สำเร็จ',
        ]);
    }

    /**
     * 🔴 (2026-05-01) ปลด critical state — admin ตรวจสอบแล้ว
     */
    public function clearCritical(int $id): JsonResponse
    {
        $key = AiApiKey::findOrFail($id);

        if (! $key->is_critical) {
            return response()->json([
                'success' => false,
                'message' => 'Key นี้ไม่ได้อยู่ใน critical state',
            ], 400);
        }

        $key->clearCritical();

        return response()->json([
            'success' => true,
            'message' => '✅ ปลด critical state สำเร็จ — key พร้อมใช้งานอีกครั้ง',
            'data' => [
                'id' => $key->id,
                'is_active' => $key->is_active,
                'is_critical' => $key->is_critical,
            ],
        ]);
    }

    /**
     * 🩺 (2026-05-07) Manual recheck — admin ลอง probe ทันที (ข้าม backoff)
     *
     * ใช้เมื่อ admin ต้องการ force-probe critical key (เช่น เห็นว่า provider กลับมา)
     * Logic:
     *   - ถ้า key ไม่ใช่ critical → return 400 (ไม่จำเป็น)
     *   - probe ผ่าน AiApiKeyHealthProbeService::recheckCritical
     *     (จะ unban อัตโนมัติถ้า probe ผ่าน + log auto_recovered_at)
     *   - คืนผลลัพธ์ + state ใหม่
     */
    public function recheckNow(int $id, AiApiKeyHealthProbeService $probeService): JsonResponse
    {
        $key = AiApiKey::findOrFail($id);

        if (! $key->is_critical) {
            return response()->json([
                'success' => false,
                'message' => 'Key นี้ไม่ได้อยู่ใน critical state — ไม่จำเป็นต้อง recheck',
            ], 400);
        }

        try {
            $recovered = $probeService->recheckCritical($key);
            $fresh = $key->fresh();

            return response()->json([
                'success' => true,
                'recovered' => $recovered,
                'message' => $recovered
                    ? '🟢 Key recover สำเร็จ! กลับมาใช้งานได้แล้ว'
                    : '⏳ Key ยังใช้ไม่ได้ — schedule recheck ครั้งถัดไป '.($fresh->next_recheck_at?->diffForHumans() ?? 'ไม่ทราบ'),
                'data' => [
                    'id' => $fresh->id,
                    'is_critical' => $fresh->is_critical,
                    'is_active' => $fresh->is_active,
                    'recheck_failure_count' => $fresh->recheck_failure_count,
                    'next_recheck_at' => $fresh->next_recheck_at?->toDateTimeString(),
                    'last_recheck_at' => $fresh->last_recheck_at?->toDateTimeString(),
                    'auto_recovered_at' => $fresh->auto_recovered_at?->toDateTimeString(),
                ],
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('AiApiKeyController: '.\App\Support\SafeLog::exceptionMessage($e));

            return response()->json([
                'success' => false,
                'message' => 'ทดสอบคีย์ไม่สำเร็จ',
            ], 500);
        }
    }

    /**
     * อัพเดท settings ของ provider
     */
    public function updateSettings(Request $request, string $provider): JsonResponse
    {
        $validated = $request->validate([
            'rotation_mode' => 'required|string|in:'.implode(',', array_keys(AiApiKey::ROTATION_MODES)),
            'max_consecutive_errors' => 'nullable|integer|min:1|max:10',
            'disable_duration_minutes' => 'nullable|integer|min:1|max:1440',
            'auto_disable_on_limit' => 'nullable|boolean',
            'default_model' => 'nullable|string|max:100',
        ]);

        $settings = $this->poolService->updateProviderSettings($provider, $validated);

        return response()->json([
            'success' => true,
            'message' => 'อัพเดท settings สำเร็จ',
            'data' => [
                'rotation_mode' => $settings->rotation_mode,
            ],
        ]);
    }

    /**
     * ดึงสถิติแบบ real-time (สำหรับ AJAX refresh)
     */
    public function stats(?string $provider = null): JsonResponse
    {
        if ($provider) {
            $stats = $this->poolService->getProviderStats($provider);
            $keys = $this->poolService->getKeysWithStats($provider);

            return response()->json([
                'success' => true,
                'data' => [
                    'stats' => $stats,
                    'keys' => $keys,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $this->poolService->getDashboardData(),
        ]);
    }

    /**
     * ดึง usage logs
     */
    public function logs(Request $request, ?int $keyId = null): View
    {
        $query = AiApiKeyUsageLog::with('apiKey')
            ->orderByDesc('created_at');

        if ($keyId) {
            $query->where('ai_api_key_id', $keyId);
        }

        if ($request->filled('provider')) {
            $query->whereHas('apiKey', function ($q) use ($request) {
                $q->where('provider', $request->provider);
            });
        }

        if ($request->filled('success')) {
            $query->where('is_success', $request->success === 'true');
        }

        $logs = $query->paginate(50);

        return view('admin.ai-api-keys.logs', [
            'logs' => $logs,
            'keyId' => $keyId,
            'providers' => AiApiKey::PROVIDERS,
            'pageTitle' => 'Usage Logs',
        ]);
    }

    /**
     * 🆕 (2026-05-13) แดชบอร์ดการใช้ AI ทั้งหมด — กราฟเส้นย้อนหลังตามคีย์
     *
     * Features:
     *   - กราฟเส้นแสดง token usage ต่อวัน (filter ตามคีย์)
     *   - Date range picker (default 7 วัน)
     *   - Multi-select key filter
     *   - Summary cards: total tokens, total requests, failed rate
     */
    public function usageDashboard(): View
    {
        $allKeys = AiApiKey::orderBy('provider')->orderBy('name')->get(['id', 'provider', 'name', 'model', 'purpose']);

        return view('admin.ai-api-keys.usage-dashboard', [
            'allKeys' => $allKeys,
            'providers' => AiApiKey::PROVIDERS,
            'pageTitle' => 'AI Usage Dashboard',
        ]);
    }

    /**
     * 🆕 (2026-05-13) JSON endpoint สำหรับ Chart.js
     *
     * Query params:
     *   - start: Y-m-d (default 7 วันก่อน)
     *   - end: Y-m-d (default วันนี้)
     *   - key_ids[]: array of key IDs (optional, default = all)
     *
     * Response:
     *   - labels: ['2026-05-07', '2026-05-08', ...]
     *   - datasets: [{label: 'gemini/thai111', data: [1234, 5678, ...]}, ...]
     *   - summary: {total_tokens, total_requests, failed_count, success_rate}
     *   - keys_breakdown: [{key_id, name, total_tokens, requests, failed}, ...]
     */
    public function usageDashboardData(Request $request): JsonResponse
    {
        $start = $request->input('start')
            ? \Carbon\Carbon::parse($request->input('start'))->startOfDay()
            : now()->subDays(6)->startOfDay();
        $end = $request->input('end')
            ? \Carbon\Carbon::parse($request->input('end'))->endOfDay()
            : now()->endOfDay();
        $keyIds = $request->input('key_ids', []);
        if (! is_array($keyIds)) {
            $keyIds = explode(',', (string) $keyIds);
        }
        $keyIds = array_filter(array_map('intval', $keyIds));

        // ดึง keys ที่จะ plot
        $keysQuery = AiApiKey::query();
        if (! empty($keyIds)) {
            $keysQuery->whereIn('id', $keyIds);
        }
        $keys = $keysQuery->get(['id', 'provider', 'name', 'model']);

        // สร้าง labels (รายวัน)
        $labels = [];
        $cursor = $start->copy();
        while ($cursor <= $end) {
            $labels[] = $cursor->format('Y-m-d');
            $cursor->addDay();
        }

        // ดึง usage logs aggregate ต่อวันต่อ key
        $logsQuery = AiApiKeyUsageLog::query()
            ->selectRaw('ai_api_key_id, DATE(created_at) as day, SUM(total_tokens) as tokens, COUNT(*) as requests, SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) as failed')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('ai_api_key_id', 'day');

        if (! empty($keyIds)) {
            $logsQuery->whereIn('ai_api_key_id', $keyIds);
        }

        $logs = $logsQuery->get();

        // index จาก [key_id][day] → tokens
        $byKey = [];
        foreach ($logs as $log) {
            $byKey[$log->ai_api_key_id][$log->day] = (int) $log->tokens;
        }

        // สร้าง datasets สำหรับ Chart.js
        $colors = ['#6366f1', '#ec4899', '#10b981', '#f59e0b', '#ef4444', '#06b6d4', '#8b5cf6', '#f97316', '#84cc16', '#3b82f6'];
        $datasets = [];
        $i = 0;
        foreach ($keys as $key) {
            $data = [];
            foreach ($labels as $label) {
                $data[] = $byKey[$key->id][$label] ?? 0;
            }
            $datasets[] = [
                'label' => "{$key->provider}/{$key->name}".($key->model ? " ({$key->model})" : ''),
                'data' => $data,
                'borderColor' => $colors[$i % count($colors)],
                'backgroundColor' => $colors[$i % count($colors)].'33',
                'tension' => 0.3,
                'fill' => false,
            ];
            $i++;
        }

        // Summary + breakdown
        $totalQuery = AiApiKeyUsageLog::query()
            ->whereBetween('created_at', [$start, $end]);
        if (! empty($keyIds)) {
            $totalQuery->whereIn('ai_api_key_id', $keyIds);
        }
        $totalTokens = (int) $totalQuery->sum('total_tokens');
        $totalRequests = (int) $totalQuery->count();
        $failedCount = (int) (clone $totalQuery)->where('is_success', false)->count();
        $successRate = $totalRequests > 0 ? round((($totalRequests - $failedCount) / $totalRequests) * 100, 1) : 100;

        // Breakdown per key + model
        //   💰 (2026-10-30) แยกตาม model ที่บันทึกใน log ด้วย — key อาจเปลี่ยน model กลางช่วง → ราคาไม่เท่ากัน
        $breakdownQuery = AiApiKeyUsageLog::query()
            ->selectRaw('ai_api_key_id, model, SUM(total_tokens) as tokens, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens, COUNT(*) as requests, SUM(CASE WHEN is_success = 0 THEN 1 ELSE 0 END) as failed')
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('ai_api_key_id', 'model')
            ->orderByDesc('tokens');
        if (! empty($keyIds)) {
            $breakdownQuery->whereIn('ai_api_key_id', $keyIds);
        }
        $breakdownRaw = $breakdownQuery->get();
        $keysIndex = AiApiKey::whereIn('id', $breakdownRaw->pluck('ai_api_key_id'))
            ->get(['id', 'provider', 'name', 'model', 'purpose'])
            ->keyBy('id');

        $breakdown = $breakdownRaw->map(function ($row) use ($keysIndex) {
            $key = $keysIndex->get($row->ai_api_key_id);
            $model = $row->model ?: ($key ? $key->resolveModel() : null);
            $costUsd = $key
                ? AiApiKey::estimateCostUsd((string) $key->provider, $model, (int) $row->input_tokens, (int) $row->output_tokens)
                : null;

            return [
                'key_id' => $row->ai_api_key_id,
                'name' => $key ? "{$key->provider}/{$key->name}" : "Key #{$row->ai_api_key_id}",
                'model' => $model ?? '-',
                // 💰 null = ไม่รู้ราคา (ไม่อยู่ใน AiApiKey::MODEL_PRICING)
                'cost_usd' => $costUsd !== null ? round($costUsd, 4) : null,
                // 🚫 (2026-05-23) ลบ default 'any' — null = ไม่ระบุ
                'purpose' => $key->purpose ?? null,
                'total_tokens' => (int) $row->tokens,
                'input_tokens' => (int) $row->input_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'requests' => (int) $row->requests,
                'failed' => (int) $row->failed,
            ];
        })->values();

        // 💰 (2026-10-30) ค่าใช้จ่ายรวมโดยประมาณ — partial = มีแถวที่ไม่รู้ราคา (ยอดจริงสูงกว่า)
        $totalCostUsd = round((float) $breakdown->sum(fn ($r) => $r['cost_usd'] ?? 0), 4);
        $costPartial = $breakdown->contains(fn ($r) => $r['cost_usd'] === null && $r['total_tokens'] > 0);

        return response()->json([
            'success' => true,
            'chart' => [
                'labels' => $labels,
                'datasets' => $datasets,
            ],
            'summary' => [
                'total_tokens' => $totalTokens,
                'total_requests' => $totalRequests,
                'failed_count' => $failedCount,
                'success_rate' => $successRate,
                'total_cost_usd' => $totalCostUsd,
                'cost_partial' => $costPartial,
                'date_range' => [
                    'start' => $start->format('Y-m-d'),
                    'end' => $end->format('Y-m-d'),
                    'days' => count($labels),
                ],
            ],
            'breakdown' => $breakdown,
        ]);
    }

    /**
     * ทดสอบ API Key
     *
     * 🛡️ (2026-05-13) บันทึก timestamp ลง DB ตามผลลัพธ์
     *   - pass → set last_test_passed_at = now() → scopeAvailable() จะเลือก key นี้ได้
     *   - fail → set last_test_failed_at + last_test_message (debug)
     */
    public function test(int $id): JsonResponse
    {
        $key = AiApiKey::findOrFail($id);

        try {
            // ทดสอบตาม provider
            $result = $this->testApiKey($key);

            // 🔬 (2026-08-17) model ที่ตั้งไว้ไม่อยู่ในบัญชี → เตือน แต่ยังนับว่า pass
            //   (key ใช้ได้จริง — ปัญหาอยู่ที่ค่า model ไม่ใช่ตัว key)
            $warning = $result['model_warning'] ?? null;

            // ✅ บันทึก pass — key จะถูก "ลงสนาม" ใน scopeAvailable
            $key->update([
                'last_test_passed_at' => now(),
                'last_test_message' => $warning !== null
                    ? 'OK ('.($result['response_time_ms'] ?? '-').'ms) ⚠️ '.$warning
                    : 'OK ('.($result['response_time_ms'] ?? '-').'ms)',
            ]);

            $this->refreshCredits($key);

            return response()->json([
                'success' => true,
                'message' => $warning !== null
                    ? '⚠️ API Key ใช้งานได้ แต่ '.$warning
                    : '✅ API Key ใช้งานได้ปกติ — key พร้อมใช้ใน Pool',
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            // ❌ บันทึก fail — key จะถูก skip ใน scopeAvailable
            try {
                $key->update([
                    'last_test_failed_at' => now(),
                    'last_test_message' => mb_substr(\App\Support\SafeLog::exceptionMessage($e), 0, 500),
                ]);
            } catch (\Throwable $logErr) {
                // ignore — เก็บใน response ก็พอ
            }

            return response()->json([
                'success' => false,
                'message' => '❌ API Key ไม่สามารถใช้งานได้: '.\App\Support\SafeLog::exceptionMessage($e),
            ], 400);
        }
    }

    /**
     * 💳 (2026-12-26) AJAX — เช็คเครดิตคงเหลือของคีย์เดียว (ไม่เสียเครดิต)
     */
    public function credits(int $id, ApiKeyCreditService $service): JsonResponse
    {
        $key = AiApiKey::findOrFail($id);
        $service->refresh($key);
        $credit = ApiKeyCreditService::present($key);

        return response()->json([
            'success' => $credit['supported'] && $credit['error'] === null,
            'message' => $credit['error'] ?? ($credit['supported'] ? 'เช็คเครดิตแล้ว' : $credit['note']),
            'data' => $credit,
        ]);
    }

    /** เช็คเครดิตหลังทดสอบผ่าน — เช็คไม่ได้ไม่ทำให้ผลทดสอบเสีย */
    protected function refreshCredits(AiApiKey $key): void
    {
        try {
            app(ApiKeyCreditService::class)->refresh($key);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('เช็คเครดิตคีย์ไม่สำเร็จ: '.\App\Support\SafeLog::exceptionMessage($e));
        }
    }

    /**
     * ทดสอบ API Key ตาม provider
     *
     * 🔬 (2026-08-17) เพิ่มการตรวจ "model ที่ตั้งไว้มีอยู่จริงในบัญชีนี้ไหม"
     *   เดิมเทสแค่ยิง /v1/models เพื่อดูว่า key ใช้ได้ → key ที่ตั้ง model ปลอมก็ "ผ่าน"
     *   นั่นคือรูที่ทำให้ 'gpt-5.5-mini' (ไม่มีอยู่จริง) หลุดถึง prod แล้วลูกค้า Celtic 99฿
     *   จ่ายเงินแล้วเจอ 400 model_not_found (ดู migration 2026_05_29_120000)
     *
     * ⚠️ ตั้งใจให้เป็น "คำเตือน" ไม่ใช่ throw — เพราะบาง provider มีโมเดลที่ใช้งานได้จริง
     *   แต่ไม่โผล่ใน /v1/models ของ org นั้น. ถ้า throw = key ดีๆ โดน last_test_failed_at
     *   แล้วหลุดออกจาก scopeAvailable ทั้งที่ยิงงานได้ปกติ (false negative แพงกว่ามาก)
     */
    protected function testApiKey(AiApiKey $key): array
    {
        $startTime = microtime(true);

        // 🎙️ (2026-12-26) ElevenLabs ทดสอบด้วยการถามยอดเครดิต (ฟรี) — ไม่มี /models แบบ OpenAI
        if ($key->provider === 'elevenlabs') {
            $check = (new ElevenLabsTtsProvider(FortuneTellingSetting::getGlobalSettings()))->forKey($key)->credits();
            if (! $check['success']) {
                throw ($check['rejected'] ?? false)
                    ? new ApiKeyRejectedException((string) $check['error'])
                    : new \RuntimeException((string) $check['error']);
            }

            return [
                'provider' => 'elevenlabs',
                'response_time_ms' => round((microtime(true) - $startTime) * 1000),
                'status' => 'ok',
                'model_warning' => $check['balance'] === 0 ? 'เครดิตในแพ็กเหลือ 0 — เติมก่อนจึงจะสร้างเสียงได้' : null,
            ];
        }

        $model = $key->resolveModel();

        // ทดสอบตาม provider — ยิง GET /models (ฟรี ไม่กิน token)
        $response = $this->fetchModelList($key);

        $responseTime = round((microtime(true) - $startTime) * 1000);

        // 🔬 ตรวจว่า model ที่ key นี้จะใช้จริง อยู่ในรายชื่อของบัญชีไหม
        $available = $this->extractModelIds($key->provider, $response);
        $modelKnown = null;
        $warning = null;
        if ($model !== null && ! empty($available)) {
            // Anthropic คืน id เต็มที่มีวันที่ต่อท้าย (claude-haiku-4-5-20251001) → นับ alias ที่ขึ้นต้นตรงกันด้วย
            $modelKnown = in_array($model, $available, true)
                || ($key->provider === 'anthropic' && collect($available)->contains(fn ($id) => str_starts_with($id, $model.'-')));
            if (! $modelKnown) {
                $warning = "โมเดล '{$model}' ไม่อยู่ในรายชื่อของบัญชีนี้ ("
                    .count($available).' โมเดล) — ถ้ายิงงานจริงแล้วขึ้น model_not_found ให้เปลี่ยนโมเดลของ key นี้';
            }
        }

        return [
            'provider' => $key->provider,
            'response_time_ms' => $responseTime,
            'status' => 'ok',
            'model' => $model,
            'model_known' => $modelKnown,      // true=เจอ / false=ไม่เจอ / null=ตรวจไม่ได้
            'models_count' => count($available),
            'model_warning' => $warning,
        ];
    }

    /**
     * ดึงรายชื่อ model id จาก response ของแต่ละ provider
     *
     * openai / grok / groq → data[].id            (OpenAI-compatible)
     * gemini               → models[].name = "models/gemini-2.5-flash" → ตัด prefix
     *
     * @return array<int, string> ว่าง = ตรวจไม่ได้ (รูป response ไม่ตรงที่คาด)
     */
    protected function extractModelIds(string $provider, mixed $response): array
    {
        if (! is_array($response)) {
            return [];
        }

        if ($provider === 'gemini') {
            $rows = $response['models'] ?? [];

            return is_array($rows)
                ? array_values(array_filter(array_map(
                    fn ($m) => is_array($m) && isset($m['name'])
                        ? preg_replace('#^models/#', '', (string) $m['name'])
                        : null,
                    $rows
                )))
                : [];
        }

        $rows = $response['data'] ?? [];

        return is_array($rows)
            ? array_values(array_filter(array_map(
                fn ($m) => is_array($m) && isset($m['id']) ? (string) $m['id'] : null,
                $rows
            )))
            : [];
    }

    /**
     * 🔬 (2026-10-30) ดึงรายชื่อโมเดลของ key — ใช้เป็นการทดสอบว่า key ใช้ได้
     *
     * เดิมรองรับแค่ grok/groq/openai/gemini → key ของ anthropic/deepseek/qwen/openrouter/
     * typhoon/xiaomi เทสไม่ผ่านเสมอ ("Provider ไม่รองรับการทดสอบ") → ไม่มี last_test_passed_at
     * → scopeAvailable() ไม่เคยหยิบมาใช้ ทั้งที่ FortuneAIService เรียก provider พวกนี้ได้
     * ใช้ resolveBaseUrl() เพื่อเคารพ base_url ที่ตั้งราย key ด้วย
     */
    protected function fetchModelList(AiApiKey $key): array
    {
        $baseUrl = rtrim((string) $key->resolveBaseUrl(), '/');
        if ($baseUrl === '') {
            throw new \Exception('ไม่มี base URL ของ provider นี้');
        }

        $headers = match ($key->provider) {
            'grok', 'groq', 'openai', 'qwen', 'openrouter', 'deepseek', 'typhoon', 'xiaomi' => [
                'Authorization' => "Bearer {$key->api_key}",
            ],
            // 🔐 คีย์ส่งทาง header x-goog-api-key ไม่ใส่ ?key= ใน URL (error ของ Guzzle พิมพ์ URL เต็ม = คีย์หลุดไปกับข้อความ)
            'gemini' => ['x-goog-api-key' => $key->api_key],
            'anthropic' => [
                'x-api-key' => $key->api_key,
                'anthropic-version' => AnthropicMessages::API_VERSION,
            ],
            default => throw new \Exception('Provider ไม่รองรับการทดสอบ (TTS ของ MiniMax ทดสอบผ่านหน้าเสียงแทน)'),
        };

        $client = new Client;
        $response = $client->get("{$baseUrl}/models", [
            'headers' => $headers,
            'timeout' => 10,
        ]);

        return json_decode($response->getBody(), true) ?? [];
    }
}
