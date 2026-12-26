<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveSession;
use App\Models\LiveSessionOutput;
use App\Models\VendorStore;
use App\Services\Live\LiveSessionService;
use App\Services\Live\LiveSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * หน้าแอดมิน "ไลฟ์สดขายของ" (admin.live.*)
 *
 * - สวิตช์เปิด/ปิดระบบไลฟ์ และสวิตช์บริการส่งต่อ (ปิดได้ทันทีเมื่อจำเป็น เช่น กฎของสโตร์แอป)
 * - ข้อมูลเชื่อมต่อ Cloudflare Stream (⚠️ API token เข้ารหัสก่อนเก็บ ไม่แสดงค่ากลับ และห้ามลง log)
 * - ขีดจำกัด: เวลาไลฟ์สูงสุด อายุไฟล์อัด ความถี่คอมเมนต์ คำต้องห้าม
 * - ค่าบริการส่งต่อ: ฟรี / คิดต่อนาที / แพ็กรายช่วง
 * - ดูไลฟ์ที่กำลังออกอากาศและสั่งจบไลฟ์
 */
class LiveAdminController extends Controller
{
    public function __construct(
        private readonly LiveSettings $settings,
        private readonly LiveSessionService $sessions,
    ) {}

    /**
     * หน้าตั้งค่า + ไลฟ์ล่าสุด
     */
    public function index(): View
    {
        $values = [];
        foreach (array_keys(LiveSettings::DEFAULTS) as $key) {
            $values[$key] = $this->settings->get($key);
        }

        $allowedIds = array_map('intval', (array) $values['live.allowed_store_ids']);
        $since = now()->subDays(30);

        return view('admin.live.index', [
            'values' => $values,
            'allowedStores' => $allowedIds === [] ? collect() : VendorStore::whereIn('id', $allowedIds)->get(['id', 'store_name'])->keyBy('id'),
            'hasToken' => $this->settings->cloudflareApiToken() !== '',
            'configured' => $this->settings->cloudflareConfigured(),
            'sessions' => LiveSession::with('store:id,store_name,store_slug')
                ->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'scheduled' THEN 1 ELSE 2 END")
                ->orderByDesc('id')
                ->paginate(30),
            'stats' => [
                'live_now' => LiveSession::where('status', LiveSession::STATUS_LIVE)->count(),
                'sessions_30d' => LiveSession::where('started_at', '>=', $since)->count(),
                'sales_30d' => round((float) DB::table('orders')
                    ->whereNotNull('live_session_id')
                    ->where('created_at', '>=', $since)
                    ->whereNotIn('status', ['cancelled', 'refunded'])
                    ->sum('total_amount'), 2),
                'restream_fee_30d' => round((float) LiveSessionOutput::where('created_at', '>=', $since)->sum('fee_amount'), 2),
            ],
            'pageTitle' => 'ไลฟ์สดขายของ',
        ]);
    }

    /**
     * บันทึกค่าตั้ง
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => 'nullable|boolean',
            'access_mode' => 'required|in:all,allowlist',
            'allowed_store_ids' => 'nullable|string|max:2000',
            'cf_account_id' => 'nullable|string|max:64|regex:/^[A-Za-z0-9]*$/',
            'cf_customer_code' => 'nullable|string|max:64|regex:/^[A-Za-z0-9]*$/',
            'cf_api_token' => 'nullable|string|max:255',
            'max_duration_minutes' => 'required|integer|between:10,720',
            'recording_keep_days' => 'required|integer|between:1,365',
            'comment_rate_per_minute' => 'required|integer|between:1,120',
            'banned_words' => 'nullable|string|max:5000',
            'restream_enabled' => 'nullable|boolean',
            'restream_billing_mode' => 'required|in:'.implode(',', LiveSettings::BILLING_MODES),
            'restream_rate_per_minute' => 'required|numeric|between:0,1000',
            'restream_pass_price' => 'required|numeric|between:0,1000000',
            'restream_pass_days' => 'required|integer|between:1,365',
            'restream_max_targets' => 'required|integer|between:1,10',
        ], [
            '*.required' => 'กรุณากรอกข้อมูลให้ครบ',
            '*.integer' => 'ต้องเป็นจำนวนเต็ม',
            '*.numeric' => 'ต้องเป็นตัวเลข',
            '*.between' => 'ค่าอยู่นอกช่วงที่กำหนด',
            'cf_account_id.regex' => 'Account ID ของ Cloudflare ใช้ได้เฉพาะตัวอักษรอังกฤษและตัวเลข',
            'cf_customer_code.regex' => 'Customer code ของ Cloudflare ใช้ได้เฉพาะตัวอักษรอังกฤษและตัวเลข',
            'access_mode.in' => 'โหมดสิทธิ์ไลฟ์ไม่ถูกต้อง',
            'restream_billing_mode.in' => 'รูปแบบค่าบริการไม่ถูกต้อง',
        ]);

        // รายการร้านที่อนุญาต: รับไอดีคั่นด้วยจุลภาค/ช่องว่าง แล้วตรวจว่ามีร้านจริง
        $storeIds = array_values(array_unique(array_filter(array_map('intval', preg_split('/[\s,]+/', (string) ($data['allowed_store_ids'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []))));
        if ($storeIds !== []) {
            $found = VendorStore::whereIn('id', $storeIds)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $missing = array_values(array_diff($storeIds, $found));
            if ($missing !== []) {
                return back()->withErrors(['allowed_store_ids' => 'ไม่พบร้านไอดี '.implode(', ', $missing)])->withInput($request->except('cf_api_token'));
            }
        }

        $enabled = $request->boolean('enabled');
        $newToken = trim((string) ($data['cf_api_token'] ?? ''));
        $accountId = trim((string) ($data['cf_account_id'] ?? ''));
        $customerCode = trim((string) ($data['cf_customer_code'] ?? ''));

        // เปิดระบบได้เมื่อข้อมูล Cloudflare ครบ (ไม่งั้นร้านกดเริ่มไลฟ์แล้วพังทุกครั้ง)
        $tokenReady = $newToken !== '' || $this->settings->cloudflareApiToken() !== '';
        if ($enabled && ($accountId === '' || $customerCode === '' || ! $tokenReady)) {
            return back()
                ->withErrors(['enabled' => 'เปิดระบบไลฟ์ได้เมื่อกรอก Account ID, Customer code และ API token ของ Cloudflare Stream ครบแล้ว'])
                ->withInput($request->except('cf_api_token'));
        }

        $this->settings->set('live.enabled', $enabled);
        $this->settings->set('live.access_mode', $data['access_mode']);
        $this->settings->set('live.allowed_store_ids', $storeIds);
        $this->settings->set('live.cf_account_id', $accountId);
        $this->settings->set('live.cf_customer_code', $customerCode);
        $this->settings->set('live.max_duration_minutes', (int) $data['max_duration_minutes']);
        $this->settings->set('live.recording_keep_days', (int) $data['recording_keep_days']);
        $this->settings->set('live.comment_rate_per_minute', (int) $data['comment_rate_per_minute']);
        $this->settings->set('live.banned_words', trim((string) ($data['banned_words'] ?? '')));
        $this->settings->set('live.restream.enabled', $request->boolean('restream_enabled'));
        $this->settings->set('live.restream.billing_mode', $data['restream_billing_mode']);
        $this->settings->set('live.restream.rate_per_minute', round((float) $data['restream_rate_per_minute'], 2));
        $this->settings->set('live.restream.pass_price', round((float) $data['restream_pass_price'], 2));
        $this->settings->set('live.restream.pass_days', (int) $data['restream_pass_days']);
        $this->settings->set('live.restream.max_targets', (int) $data['restream_max_targets']);

        if ($newToken !== '') {
            $this->settings->setCloudflareApiToken($newToken);
        }

        // บันทึกว่าใครแก้ — ไม่ลงค่า token
        Log::info('Live settings updated', [
            'admin_id' => $request->user()?->id,
            'enabled' => $enabled,
            'restream_enabled' => $request->boolean('restream_enabled'),
            'billing_mode' => $data['restream_billing_mode'],
            'token_changed' => $newToken !== '',
        ]);

        return redirect()->route('admin.live.index')->with('success', 'บันทึกการตั้งค่าไลฟ์สดแล้ว');
    }

    /**
     * แอดมินสั่งจบไลฟ์ (หรือยกเลิกไลฟ์ที่ตั้งเวลาไว้)
     */
    public function end(Request $request, int $session): RedirectResponse
    {
        $live = LiveSession::find($session);
        abort_if(! $live, 404, 'ไม่พบไลฟ์นี้');

        if ($live->isFinished()) {
            return back()->with('error', 'ไลฟ์นี้จบไปแล้ว');
        }

        $this->sessions->end($live, 'admin');

        Log::warning('Live session ended by admin', ['admin_id' => $request->user()?->id, 'live_session_id' => $live->id]);

        return back()->with('success', 'สั่งจบไลฟ์แล้ว');
    }
}
