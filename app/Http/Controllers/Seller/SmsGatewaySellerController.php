<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SiteSetting;
use App\Models\SmsCheckerDevice;
use App\Models\SmsGatewayBankAccount;
use App\Models\VendorPackage;
use App\Models\VendorStore;
use App\Services\SmsGatewaySubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * SMS Gateway Seller Controller
 *
 * จัดการ SMS Payment Gateway สำหรับ Seller Dashboard
 * - ดูสถานะ subscription + pricing
 * - สมัคร/ยกเลิก subscription
 * - จัดการอุปกรณ์ SMS Checker (เพิ่ม/ลบ/ดู QR)
 * - จัดการบัญชีธนาคาร
 *
 * เฉพาะ Enterprise package เท่านั้นที่มีสิทธิ์ Direct Payment
 * แพคเกจอื่น → แสดงหน้าโฆษณาอัพเกรด
 */
class SmsGatewaySellerController extends Controller
{
    public function __construct(
        private SmsGatewaySubscriptionService $subscriptionService
    ) {}

    /**
     * Helper: ดึง store ของ seller ที่ login อยู่
     */
    private function getStore(): ?VendorStore
    {
        return VendorStore::currentQuery((int) Auth::id())->with('package')->first();
    }

    /**
     * ดึง URL ดาวน์โหลดแอป SMS Checker (จาก admin settings)
     */
    private function getAppDownloadUrl(): string
    {
        return SiteSetting::getSetting()->smsCheckerAppDownloadUrl();
    }

    /**
     * เช็คว่าร้านค้ามีสิทธิ์ Direct Payment หรือไม่
     * ถ้าไม่มี → return ข้อมูลสำหรับ upgrade promo
     * ถ้ามี → return null
     */
    private function checkDirectPaymentAccess(VendorStore $store): ?array
    {
        if ($store->allowsDirectPayment()) {
            return null; // มีสิทธิ์
        }

        // ดึงข้อมูล Enterprise package สำหรับโฆษณา
        $enterprisePackage = VendorPackage::where('package_slug', 'enterprise')
            ->where('is_active', true)
            ->first();

        return [
            'needs_upgrade' => true,
            'enterprise_package' => $enterprisePackage,
            'current_package' => $store->package,
        ];
    }

    // ========================================
    // MAIN PAGE + SUBSCRIPTION
    // ========================================

    /**
     * หน้าหลัก SMS Gateway — สถานะ + pricing plans
     * Enterprise → แสดง dashboard / Non-Enterprise → แสดงโฆษณาอัพเกรด
     *
     * GET /seller/sms-gateway
     */
    public function index()
    {
        $store = $this->getStore();
        if (! $store) {
            return redirect()->route('seller.dashboard')->with('error', 'ไม่พบร้านค้า');
        }

        // เช็คสิทธิ์ Direct Payment
        $upgradeInfo = $this->checkDirectPaymentAccess($store);
        if ($upgradeInfo) {
            return view('seller.sms-gateway.upgrade-promo', array_merge(
                $upgradeInfo,
                ['store' => $store]
            ));
        }

        $status = $this->subscriptionService->getStoreDashboardStatus($store->id);
        $plans = $this->subscriptionService->getAvailablePlans();
        $downloadUrl = $this->getAppDownloadUrl();

        return view('seller.sms-gateway.index', compact('store', 'status', 'plans', 'downloadUrl'));
    }

    /**
     * สมัคร/ต่ออายุแพ็กเกจ — หักเงินจากกระเป๋าร้านก่อนเปิดใช้ (ร้านที่ตั้ง PIN ไว้ต้องส่ง pin มาด้วย)
     *
     * POST /seller/sms-gateway/subscribe
     */
    public function subscribe(Request $request)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $validator = Validator::make($request->all(), [
            'pricing_id' => 'required|integer|exists:sms_gateway_pricing,id',
            'pin' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        try {
            // เช็คว่าร้านได้รับยกเว้นหรือไม่
            if ($this->subscriptionService->isExemptFromPayment($store->id)) {
                return back()->with('info', 'ร้านค้าของคุณได้รับสิทธิ์ใช้ SMS Gateway ฟรีแล้ว');
            }

            $subscription = $this->subscriptionService->subscribe(
                $store->id,
                (int) Auth::id(),
                (int) $request->input('pricing_id'),
                $request->input('pin')
            );

            // กดซ้ำ / ยังไม่ถึงช่วงต่ออายุ → ได้แถวเดิมกลับมา ไม่มีการหักเงิน
            if (! $subscription->wasRecentlyCreated) {
                return back()->with('info', 'ร้านใช้แพ็กเกจนี้อยู่แล้วถึง '.$subscription->expires_at->format('d/m/Y')
                    .' ไม่มีการหักเงินเพิ่ม ต่ออายุได้เมื่อเหลือไม่เกิน '.SmsGatewaySubscriptionService::RENEW_WINDOW_DAYS.' วัน');
            }

            return back()->with('success', 'ชำระเงินสำเร็จ! หักจากกระเป๋าร้าน '.number_format((float) $subscription->price, 2)
                .' บาท ใช้งาน SMS Payment Gateway ได้ถึง '.$subscription->expires_at->format('d/m/Y'));
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('SMS Gateway subscribe failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'สมัครแพ็กเกจไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * เริ่มทดลองใช้ฟรี
     *
     * POST /seller/sms-gateway/trial
     */
    public function startTrial(Request $request)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $validator = Validator::make($request->all(), [
            'pricing_id' => 'required|integer|exists:sms_gateway_pricing,id',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        try {
            $this->subscriptionService->startTrial(
                $store->id,
                (int) Auth::id(),
                (int) $request->input('pricing_id')
            );

            return back()->with('success', 'เริ่มทดลองใช้ฟรีสำเร็จ!');
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('SMS Gateway trial failed', ['store_id' => $store->id, 'error' => $e->getMessage()]);

            return back()->with('error', 'เริ่มทดลองใช้ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }
    }

    /**
     * ยกเลิก subscription
     *
     * POST /seller/sms-gateway/cancel
     */
    public function cancel(Request $request)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $subscription = $this->subscriptionService->getActiveSubscription($store->id);
        if (! $subscription) {
            return back()->with('error', 'ไม่พบ subscription ที่ active');
        }

        $reason = $request->input('reason', 'Cancelled by seller');
        $this->subscriptionService->cancel($subscription->id, $reason);

        return back()->with('success', 'ยกเลิก subscription สำเร็จ ยังใช้งานได้จนกว่าจะหมดอายุ');
    }

    // ========================================
    // DEVICES MANAGEMENT
    // ========================================

    /**
     * รายการอุปกรณ์ SMS Checker ของร้าน
     *
     * GET /seller/sms-gateway/devices
     */
    public function devices()
    {
        $store = $this->getStore();
        if (! $store) {
            return redirect()->route('seller.dashboard')->with('error', 'ไม่พบร้านค้า');
        }

        // เช็คสิทธิ์ Direct Payment
        if (! $store->allowsDirectPayment()) {
            return redirect()->route('seller.sms-gateway.index')
                ->with('error', 'กรุณาอัพเกรดเป็นแพ็คเกจ Enterprise เพื่อใช้งาน');
        }

        $devices = SmsCheckerDevice::forStore($store->id)
            ->orderBy('created_at', 'desc')
            ->get();

        $status = $this->subscriptionService->getStoreDashboardStatus($store->id);
        $downloadUrl = $this->getAppDownloadUrl();

        return view('seller.sms-gateway.devices', compact('store', 'devices', 'status', 'downloadUrl'));
    }

    /**
     * สร้างอุปกรณ์ใหม่ + QR Code สำหรับเชื่อมต่อ
     *
     * POST /seller/sms-gateway/devices/create
     */
    public function createDevice(Request $request)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        // เช็คสิทธิ์ Direct Payment (Enterprise)
        if (! $store->allowsDirectPayment()) {
            return back()->with('error', 'กรุณาอัพเกรดเป็นแพ็คเกจ Enterprise เพื่อใช้งาน');
        }

        // เช็คสิทธิ์ SMS Gateway
        if (! $this->subscriptionService->hasAccess($store->id)) {
            return back()->with('error', 'กรุณาสมัคร SMS Gateway ก่อน');
        }

        // เช็คจำนวนอุปกรณ์
        if (! $this->subscriptionService->canAddDevice($store->id)) {
            return back()->with('error', 'จำนวนอุปกรณ์เต็มตามแพ็กเกจแล้ว กรุณาอัพเกรดแพ็กเกจ');
        }

        $validator = Validator::make($request->all(), [
            'device_name' => 'required|string|max:255',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        $deviceId = 'SMSCHK-'.strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        $device = SmsCheckerDevice::create([
            'device_id' => $deviceId,
            'device_name' => $request->input('device_name'),
            'api_key' => SmsCheckerDevice::generateApiKey(),
            'secret_key' => SmsCheckerDevice::generateSecretKey(),
            'platform' => 'android',
            'status' => 'active',
            'user_id' => Auth::id(),
            'store_id' => $store->id,
        ]);

        // สร้าง QR data สำหรับเชื่อมต่อ
        $qrData = json_encode([
            'device_id' => $device->device_id,
            'api_key' => $device->api_key,
            'secret_key' => $device->secret_key,
            'server_url' => config('app.url').'/api/v1/sms-payment',
        ]);

        return back()->with([
            'success' => "สร้างอุปกรณ์ {$device->device_name} สำเร็จ",
            'new_device' => $device,
            'qr_data' => base64_encode($qrData),
        ]);
    }

    /**
     * ลบอุปกรณ์
     *
     * DELETE /seller/sms-gateway/devices/{id}
     */
    public function deleteDevice(int $id)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $device = SmsCheckerDevice::where('id', $id)
            ->where('store_id', $store->id)
            ->first();

        if (! $device) {
            return back()->with('error', 'ไม่พบอุปกรณ์');
        }

        $device->update(['status' => 'inactive']);

        return back()->with('success', "ลบอุปกรณ์ {$device->device_name} แล้ว");
    }

    // ========================================
    // BANK ACCOUNTS MANAGEMENT
    // ========================================

    /**
     * รายการบัญชีธนาคาร
     *
     * GET /seller/sms-gateway/bank-accounts
     */
    public function bankAccounts()
    {
        $store = $this->getStore();
        if (! $store) {
            return redirect()->route('seller.dashboard')->with('error', 'ไม่พบร้านค้า');
        }

        // เช็คสิทธิ์ Direct Payment
        if (! $store->allowsDirectPayment()) {
            return redirect()->route('seller.sms-gateway.index')
                ->with('error', 'กรุณาอัพเกรดเป็นแพ็คเกจ Enterprise เพื่อใช้งาน');
        }

        $accounts = SmsGatewayBankAccount::forStore($store->id)
            ->ordered()
            ->get();

        return view('seller.sms-gateway.bank-accounts', compact('store', 'accounts'));
    }

    /**
     * สร้างบัญชีธนาคาร
     *
     * POST /seller/sms-gateway/bank-accounts/create
     */
    public function createBankAccount(Request $request)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        // เช็คสิทธิ์ Direct Payment
        if (! $store->allowsDirectPayment()) {
            return back()->with('error', 'กรุณาอัพเกรดเป็นแพ็คเกจ Enterprise เพื่อใช้งาน');
        }

        $validator = Validator::make($request->all(), [
            'bank_code' => 'required|string|max:20',
            'account_name' => 'required|string|max:255',
            'account_number' => 'required|string|max:50',
            'branch' => 'nullable|string|max:255',
            'promptpay_id' => 'nullable|string|max:20',
            'promptpay_type' => 'nullable|in:phone,citizen_id,ewallet',
            'is_primary' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // ถ้าตั้งเป็น primary → ยกเลิก primary เดิม
        if ($request->boolean('is_primary')) {
            SmsGatewayBankAccount::forStore($store->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
        }

        $supportedBanks = config('smschecker.supported_banks', []);

        SmsGatewayBankAccount::create([
            'store_id' => $store->id,
            'bank_code' => $request->input('bank_code'),
            'bank_name' => $supportedBanks[$request->input('bank_code')] ?? $request->input('bank_code'),
            'account_name' => $request->input('account_name'),
            'account_number' => $request->input('account_number'),
            'branch' => $request->input('branch'),
            'promptpay_id' => $request->input('promptpay_id'),
            'promptpay_type' => $request->input('promptpay_type'),
            'is_primary' => $request->boolean('is_primary'),
            'is_active' => true,
        ]);

        return back()->with('success', 'เพิ่มบัญชีธนาคารสำเร็จ');
    }

    /**
     * แก้ไขบัญชีธนาคาร
     *
     * PUT /seller/sms-gateway/bank-accounts/{id}
     */
    public function updateBankAccount(Request $request, int $id)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $account = SmsGatewayBankAccount::where('id', $id)
            ->where('store_id', $store->id)
            ->first();

        if (! $account) {
            return back()->with('error', 'ไม่พบบัญชี');
        }

        $validator = Validator::make($request->all(), [
            'account_name' => 'sometimes|string|max:255',
            'account_number' => 'sometimes|string|max:50',
            'branch' => 'nullable|string|max:255',
            'promptpay_id' => 'nullable|string|max:20',
            'promptpay_type' => 'nullable|in:phone,citizen_id,ewallet',
            'is_active' => 'boolean',
            'is_primary' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        // ถ้าตั้งเป็น primary → ยกเลิก primary เดิม
        if ($request->boolean('is_primary') && ! $account->is_primary) {
            SmsGatewayBankAccount::forStore($store->id)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
        }

        $account->update($request->only([
            'account_name', 'account_number', 'branch',
            'promptpay_id', 'promptpay_type', 'is_active', 'is_primary',
        ]));

        return back()->with('success', 'อัพเดทบัญชีธนาคารสำเร็จ');
    }

    /**
     * ลบบัญชีธนาคาร
     *
     * DELETE /seller/sms-gateway/bank-accounts/{id}
     */
    public function deleteBankAccount(int $id)
    {
        $store = $this->getStore();
        if (! $store) {
            return back()->with('error', 'ไม่พบร้านค้า');
        }

        $account = SmsGatewayBankAccount::where('id', $id)
            ->where('store_id', $store->id)
            ->first();

        if (! $account) {
            return back()->with('error', 'ไม่พบบัญชี');
        }

        $account->delete();

        return back()->with('success', 'ลบบัญชีธนาคารแล้ว');
    }
}
