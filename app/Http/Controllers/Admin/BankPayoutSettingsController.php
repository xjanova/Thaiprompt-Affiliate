<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankPayoutSetting;
use App\Models\WithdrawalPayout;
use App\Services\Payout\ScbPayoutClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * 🏦 หน้าตั้งค่าโอนเงินถอนผ่าน SCB API (2026-12-21)
 *
 * เจ้าของสั่ง: "ทำระบบให้รองรับเลย เหลือแค่นำ API มากรอก"
 * - กรอกคีย์/Corporate ID/บัญชีบริษัท + อัปโหลดใบรับรอง SSL → กดทดสอบ → เปิดสวิตช์
 * - ช่องความลับเว้นว่าง = คงค่าเดิม (ไม่แสดงค่าจริงกลับในหน้า)
 * - สิทธิ์: manage_payment_gateways (เดียวกับหน้าตั้งค่า Payment Gateway)
 */
class BankPayoutSettingsController extends Controller
{
    private const CERT_DIR = 'private/bank-payout';

    protected function authorizeManage(): void
    {
        abort_unless(auth()->user()?->hasPermission('manage_payment_gateways'), 403, 'คุณไม่มีสิทธิ์ตั้งค่าการโอนเงินผ่านธนาคาร');
    }

    public function index()
    {
        $this->authorizeManage();

        $settings = BankPayoutSetting::current();
        $recent = WithdrawalPayout::with('withdrawalRequest:id,request_id,user_id')
            ->latest('id')
            ->limit(30)
            ->get();

        $stats = [
            'open' => WithdrawalPayout::whereNull('batch_id')->whereIn('status', WithdrawalPayout::OPEN_STATUSES)->count(),
            // นับเฉพาะเงินจริง — รายการ Sandbox ไม่ใช่เงินที่โอนออก
            'completed_today' => WithdrawalPayout::realMoney()->where('status', WithdrawalPayout::STATUS_COMPLETED)->whereDate('completed_at', today())->count(),
            'completed_amount_today' => (float) WithdrawalPayout::realMoney()->where('status', WithdrawalPayout::STATUS_COMPLETED)->whereDate('completed_at', today())->sum('amount'),
            'auto_today' => BankPayoutSetting::autoPaidToday(),
            'failed_today' => WithdrawalPayout::realMoney()->where('status', WithdrawalPayout::STATUS_FAILED)->whereDate('failed_at', today())->count(),
        ];

        return view('admin.bank-payout.index', [
            'settings' => $settings,
            'missing' => $settings->missingFields(),
            'recent' => $recent,
            'stats' => $stats,
            'defaultBaseUrl' => $settings->isSandbox() ? ScbPayoutClient::SANDBOX_BASE_URL : ScbPayoutClient::PRODUCTION_BASE_URL,
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'environment' => 'required|in:sandbox,production',
            'base_url' => 'nullable|url:https|max:255',
            'api_key' => 'nullable|string|max:255',
            'api_secret' => 'nullable|string|max:255',
            'corporate_id' => 'nullable|string|max:35',
            'payer_account_no' => ['nullable', 'regex:/^\d{10}$/'],
            'payer_tax_id' => ['nullable', 'regex:/^\d{13}$/'],
            'cert_password' => 'nullable|string|max:255',
            'cert_file' => 'nullable|file|max:64',
            'key_file' => 'nullable|file|max:64',
            // เปิดโอนอัตโนมัติ = ต้องตั้งเพดานทั้งต่อรายการและรวมต่อวัน (ว่าง = ไม่จำกัด ใช้ไม่ได้แล้ว)
            'max_auto_amount' => 'nullable|required_if:auto_payout_on_approve,1|numeric|min:1|max:2000000',
            'max_auto_daily_amount' => 'nullable|required_if:auto_payout_on_approve,1|numeric|min:1|max:50000000',
            'is_enabled' => 'nullable|boolean',
            'auto_payout_on_approve' => 'nullable|boolean',
            'clear_cert' => 'nullable|boolean',
        ], [
            'payer_account_no.regex' => 'เลขบัญชีบริษัทต้องเป็นตัวเลข 10 หลัก (ไม่ต้องใส่ขีด)',
            'payer_tax_id.regex' => 'เลขผู้เสียภาษีต้องเป็นตัวเลข 13 หลัก',
            'base_url.url' => 'URL ต้องขึ้นต้นด้วย https://',
            'max_auto_amount.required_if' => 'เปิดโอนอัตโนมัติต้องตั้งเพดานต่อรายการ',
            'max_auto_daily_amount.required_if' => 'เปิดโอนอัตโนมัติต้องตั้งเพดานรวมต่อวัน',
            'max_auto_amount.max' => 'SCB โอนต่างธนาคารได้ไม่เกิน 2,000,000 บาทต่อรายการ',
            'cert_file.max' => 'ไฟล์ใบรับรองใหญ่เกินไป',
            'key_file.max' => 'ไฟล์กุญแจใหญ่เกินไป',
        ]);

        $baseUrl = trim((string) ($validated['base_url'] ?? ''));
        if ($baseUrl !== '' && ! ScbPayoutClient::isAllowedBaseUrl($baseUrl)) {
            return back()->withInput()->withErrors(['base_url' => 'URL ต้องเป็นโดเมนของ SCB เท่านั้น (https://….partners.scb)']);
        }

        if (isset($validated['max_auto_amount'], $validated['max_auto_daily_amount'])
            && (float) $validated['max_auto_daily_amount'] < (float) $validated['max_auto_amount']) {
            return back()->withInput()->withErrors(['max_auto_daily_amount' => 'เพดานรวมต่อวันต้องไม่น้อยกว่าเพดานต่อรายการ']);
        }

        $settings = BankPayoutSetting::current();

        // มีรายการโอนค้างอยู่ = ห้ามสลับ sandbox/production หรือเปลี่ยน URL — ไม่งั้นจะไปถามสถานะผิดเซิร์ฟเวอร์
        // (รายการทดสอบ Sandbox ที่ค้างไม่นับ — ไม่มีเงินเกี่ยวข้อง)
        $openPayouts = WithdrawalPayout::realMoney()->whereNull('batch_id')->whereIn('status', WithdrawalPayout::OPEN_STATUSES)->exists();
        $envChanged = $validated['environment'] !== $settings->environment
            || rtrim($baseUrl, '/') !== rtrim(trim((string) $settings->base_url), '/');
        if ($openPayouts && $envChanged) {
            return back()->withInput()->with('error', 'ยังมีรายการโอนที่รอผลจากธนาคาร — เปลี่ยนสภาพแวดล้อม/URL ได้หลังรายการเหล่านั้นปิดผลแล้ว');
        }

        $data = [
            'provider' => 'scb',
            'environment' => $validated['environment'],
            'base_url' => $baseUrl ?: null,
            'corporate_id' => trim((string) ($validated['corporate_id'] ?? '')) ?: null,
            'payer_account_no' => $validated['payer_account_no'] ?? null,
            'payer_bank_code' => '014',
            'payer_tax_id' => $validated['payer_tax_id'] ?? null,
            'max_auto_amount' => $validated['max_auto_amount'] ?? null,
            'max_auto_daily_amount' => $validated['max_auto_daily_amount'] ?? null,
            'is_enabled' => $request->boolean('is_enabled'),
            'auto_payout_on_approve' => $request->boolean('auto_payout_on_approve'),
            'updated_by' => auth()->id(),
        ];

        // ความลับ: เว้นว่าง = คงค่าเดิม
        foreach (['api_key', 'api_secret', 'cert_password'] as $secret) {
            $value = trim((string) ($validated[$secret] ?? ''));
            if ($value !== '') {
                $data[$secret] = $value;
            }
        }

        if ($request->boolean('clear_cert')) {
            $this->deleteStoredFile($settings->cert_path);
            $this->deleteStoredFile($settings->key_path);
            $data['cert_path'] = null;
            $data['key_path'] = null;
            $data['cert_password'] = null;
        }

        foreach (['cert_file' => 'cert_path', 'key_file' => 'key_path'] as $field => $column) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $content = (string) file_get_contents($file->getRealPath());
                if (! str_contains($content, '-----BEGIN')) {
                    return back()->withInput()->with('error', ($field === 'cert_file' ? 'ใบรับรอง' : 'กุญแจ').'ต้องเป็นไฟล์ PEM (ขึ้นต้นด้วย -----BEGIN ...)');
                }
                $name = ($field === 'cert_file' ? 'client-cert-' : 'client-key-').now()->format('YmdHis').'.pem';
                Storage::disk('local')->put(self::CERT_DIR.'/'.$name, $content);
                $this->deleteStoredFile($settings->{$column});
                $data[$column] = Storage::disk('local')->path(self::CERT_DIR.'/'.$name);
            }
        }

        $settings->fill($data);
        // ค่าเชื่อมต่อเปลี่ยน = ผลทดสอบเดิมใช้ไม่ได้แล้ว ต้องกดทดสอบใหม่
        if ($settings->isDirty(['environment', 'base_url', 'api_key', 'api_secret', 'cert_path', 'key_path', 'cert_password'])) {
            $settings->fill(['last_test_ok' => null, 'last_test_at' => null, 'last_test_message' => null]);
        }
        $settings->save();
        $settings->refresh();

        if ($settings->is_enabled && ($missing = $settings->missingFields())) {
            $settings->update(['is_enabled' => false]);

            return back()->with('error', 'บันทึกแล้ว แต่ยังเปิดใช้ไม่ได้ เพราะขาด: '.implode(', ', $missing));
        }

        // 🔒 (2026-12-22) เงินจริง: ต้องผ่านปุ่มทดสอบด้วยค่าชุดปัจจุบันก่อนเปิดใช้
        if ($settings->is_enabled && ! $settings->isSandbox() && ! $settings->last_test_ok) {
            $settings->update(['is_enabled' => false]);

            return back()->with('error', 'บันทึกแล้ว แต่ยังไม่เปิดใช้ — กดปุ่ม "ทดสอบ" ให้ผ่านก่อน แล้วเปิดสวิตช์อีกครั้ง');
        }

        return back()->with('success', 'บันทึกการตั้งค่า SCB เรียบร้อย');
    }

    /**
     * ปุ่มทดสอบ — ขอ token จาก SCB ด้วยค่าที่บันทึกไว้ (ไม่สร้างรายการโอน)
     */
    public function test()
    {
        $this->authorizeManage();

        $settings = BankPayoutSetting::current();
        $result = ScbPayoutClient::make($settings)->checkConnection();

        $settings->update([
            'last_test_at' => now(),
            'last_test_ok' => $result['success'],
            'last_test_message' => mb_substr($result['message'], 0, 500),
        ]);

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    protected function deleteStoredFile(?string $absolutePath): void
    {
        $absolutePath = trim((string) $absolutePath);
        if ($absolutePath === '') {
            return;
        }

        // ลบเฉพาะไฟล์ที่ระบบเก็บเองในโฟลเดอร์ใบรับรอง — ไม่แตะ path อื่นที่อาจกรอกมือ
        $root = Storage::disk('local')->path(self::CERT_DIR);
        $real = realpath($absolutePath);
        $rootPrefix = rtrim(str_replace('\\', '/', realpath($root) ?: $root), '/').'/';
        if ($real !== false && is_file($real) && str_starts_with(str_replace('\\', '/', $real), $rootPrefix)) {
            @unlink($real);
        }
    }
}
