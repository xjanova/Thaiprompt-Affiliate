<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PaymentGatewayController extends Controller
{
    /**
     * Display all payment gateways
     */
    public function index()
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        try {
            $gateways = PaymentGateway::orderBy('category')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->groupBy('category');

            // Count configured gateways with error handling
            $configuredCount = 0;
            try {
                $configuredCount = PaymentGateway::get()->filter(function ($g) {
                    try {
                        return $g->isConfigured();
                    } catch (\Throwable $e) {
                        \Log::error('Error checking isConfigured for gateway', [
                            'gateway_id' => $g->id ?? null,
                            'gateway_code' => $g->code ?? 'unknown',
                            'error' => $e->getMessage(),
                        ]);

                        return false;
                    }
                })->count();
            } catch (\Throwable $e) {
                \Log::error('Error counting configured gateways', [
                    'error' => $e->getMessage(),
                ]);
            }

            $stats = [
                'total' => PaymentGateway::count(),
                'active' => PaymentGateway::where('is_active', true)->count(),
                'configured' => $configuredCount,
                'coming_soon' => PaymentGateway::where('is_coming_soon', true)->count(),
            ];

            return view('admin.payment-gateways.index', compact('gateways', 'stats'));
        } catch (\Throwable $e) {
            $this->logFailure('Critical error in PaymentGatewayController::index', $e);

            return redirect()->back()->with('error', 'โหลดข้อมูลช่องทางชำระเงินไม่สำเร็จ กรุณาลองใหม่');
        }
    }

    /**
     * Show configuration form for a specific gateway
     */
    public function edit(PaymentGateway $paymentGateway)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์เข้าถึงหน้านี้');
        }

        return view('admin.payment-gateways.edit', compact('paymentGateway'));
    }

    /**
     * Update gateway configuration
     */
    public function update(Request $request, PaymentGateway $paymentGateway)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ในการดำเนินการนี้');
        }

        try {
            $data = [
                'is_active' => $request->boolean('is_active'),
                'test_mode' => $request->boolean('test_mode'),
                'supports_deposit' => $request->boolean('supports_deposit'),
                'supports_withdrawal' => $request->boolean('supports_withdrawal'),
            ];

            // Update basic info
            if ($request->filled('name')) {
                $data['name'] = $request->name;
            }

            if ($request->filled('description')) {
                $data['description'] = $request->description;
            }

            if ($request->filled('instructions')) {
                $data['instructions'] = $request->instructions;
            }

            if ($request->filled('help_url')) {
                $data['help_url'] = $request->help_url;
            }

            // Update credentials based on gateway type
            $credentials = $this->buildCredentials($request, $paymentGateway->code);
            if (! empty($credentials) && $request->has('credentials')) {
                $data['credentials'] = $this->keepUnsentKeys($request, 'credentials', $credentials, $paymentGateway);
            }

            // Update test credentials if in test mode
            if ($request->boolean('test_mode')) {
                $testCredentials = $this->buildTestCredentials($request, $paymentGateway->code);
                if (! empty($testCredentials) && $request->has('test_credentials')) {
                    $data['test_credentials'] = $this->keepUnsentKeys($request, 'test_credentials', $testCredentials, $paymentGateway);
                }
            }

            // Update fees
            if ($request->has('fees')) {
                $data['fees'] = [
                    'deposit_fee_type' => $request->input('fees.deposit_fee_type', 'percentage'),
                    'deposit_fee_amount' => $request->input('fees.deposit_fee_amount', 0),
                    'withdrawal_fee_type' => $request->input('fees.withdrawal_fee_type', 'percentage'),
                    'withdrawal_fee_amount' => $request->input('fees.withdrawal_fee_amount', 0),
                ];
            }

            // Update limits
            if ($request->has('limits')) {
                $data['limits'] = [
                    'min_deposit' => $request->input('limits.min_deposit', 1),
                    'max_deposit' => $request->input('limits.max_deposit', 1000000),
                    'min_withdrawal' => $request->input('limits.min_withdrawal', 100),
                    'max_withdrawal' => $request->input('limits.max_withdrawal', 100000),
                ];
            }

            $paymentGateway->update($data);

            Cache::forget('payment_gateways');
            Cache::forget('active_payment_gateways');

            return redirect()->back()->with('success', 'อัพเดทการตั้งค่าเรียบร้อยแล้ว');
        } catch (\Throwable $e) {
            $this->logFailure('Error updating payment gateway', $e, $paymentGateway);

            return redirect()->back()->with('error', 'บันทึกไม่สำเร็จ ยังใช้ค่าเดิมอยู่ กรุณาลองใหม่');
        }
    }

    /**
     * Toggle gateway active status
     */
    public function toggle(PaymentGateway $paymentGateway)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        try {
            $paymentGateway->is_active = ! $paymentGateway->is_active;
            $paymentGateway->save();

            Cache::forget('payment_gateways');
            Cache::forget('active_payment_gateways');

            return response()->json([
                'success' => true,
                'is_active' => $paymentGateway->is_active,
                'message' => $paymentGateway->is_active ? 'เปิดใช้งานแล้ว' : 'ปิดใช้งานแล้ว',
            ]);
        } catch (\Throwable $e) {
            $this->logFailure('Payment gateway request failed', $e);

            return response()->json(['error' => 'ทำรายการไม่สำเร็จ กรุณาลองใหม่'], 500);
        }
    }

    /**
     * Test gateway connection
     */
    public function testConnection(PaymentGateway $paymentGateway)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        try {
            $result = $paymentGateway->testConnection();

            return response()->json([
                'success' => $result['success'],
                'message' => $result['message'],
                'data' => $result['data'] ?? null,
            ]);
        } catch (\Throwable $e) {
            $this->logFailure('Error testing payment gateway connection', $e, $paymentGateway);

            return response()->json([
                'success' => false,
                'message' => 'ทดสอบการเชื่อมต่อไม่สำเร็จ กรุณาลองใหม่',
            ], 500);
        }
    }

    /**
     * Update gateway sort order
     */
    public function updateOrder(Request $request)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        try {
            $orders = $request->input('orders', []);

            foreach ($orders as $id => $order) {
                PaymentGateway::where('id', $id)->update(['sort_order' => $order]);
            }

            Cache::forget('payment_gateways');

            return response()->json(['success' => true, 'message' => 'อัพเดทลำดับเรียบร้อยแล้ว']);
        } catch (\Throwable $e) {
            $this->logFailure('Payment gateway request failed', $e);

            return response()->json(['error' => 'ทำรายการไม่สำเร็จ กรุณาลองใหม่'], 500);
        }
    }

    /**
     * ลบคีย์ลับทีละช่อง (ปุ่มแยก มียืนยัน) — การเว้นช่องว่างตอนบันทึกไม่ถือเป็นการลบ
     */
    public function destroySecret(Request $request, PaymentGateway $paymentGateway)
    {
        if (! auth()->user()->hasPermission('manage_payment_gateways')) {
            return redirect()->back()->with('error', 'คุณไม่มีสิทธิ์ในการดำเนินการนี้');
        }

        [$group, $key] = array_pad(explode('.', (string) $request->string('field'), 2), 2, '');
        if (! in_array($group, ['credentials', 'test_credentials'], true)
            || ! in_array($key, PaymentGateway::SECRET_KEYS[$paymentGateway->code] ?? [], true)) {
            return redirect()->back()->with('error', 'ไม่พบคีย์ที่ต้องการลบ');
        }

        try {
            $values = $paymentGateway->{$group} ?? [];
            unset($values[$key]);
            $paymentGateway->update([$group => $values ?: null]);

            Cache::forget('payment_gateways');
            Cache::forget('active_payment_gateways');
        } catch (\Throwable $e) {
            $this->logFailure('Error clearing payment gateway secret', $e, $paymentGateway);

            return redirect()->back()->with('error', 'ลบคีย์ไม่สำเร็จ กรุณาลองใหม่');
        }

        // เก็บว่าใครลบช่องไหน (ไม่มีตัวคีย์)
        \Log::info('Payment gateway secret cleared', [
            'gateway_code' => $paymentGateway->code, 'field' => "{$group}.{$key}", 'admin_id' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'ลบคีย์แล้ว กรอกคีย์ใหม่เมื่อต้องการใช้งานอีกครั้ง');
    }

    /**
     * คงค่าคีย์เดิมของช่องที่ฟอร์มไม่ได้ส่งมา และของคีย์ลับที่เว้นว่างไว้
     *
     * - ช่องที่ไม่มีในฟอร์ม (เช่น bank_code หรือเกตเวย์ที่ใช้ฟอร์มกลาง) เดิมถูกเขียนทับเป็น null ทุกครั้งที่กดบันทึก
     * - คีย์ลับไม่ถูกส่งไปหน้าจอ ช่องจึงว่างเสมอ — ว่าง/มีแต่จุดหรือดอกจัน = ใช้คีย์เดิม (ลบคีย์ใช้ destroySecret)
     * - ช่องทั่วไปที่ส่งมาเป็นค่าว่างยังถือว่าตั้งใจลบ
     *
     * @param  string  $group  credentials หรือ test_credentials
     * @param  array<string, mixed>  $built  ค่าที่สร้างจากฟอร์ม
     * @return array<string, mixed>
     */
    protected function keepUnsentKeys(Request $request, string $group, array $built, PaymentGateway $gateway): array
    {
        $existing = $gateway->{$group} ?? [];
        $secrets = PaymentGateway::SECRET_KEYS[$gateway->code] ?? [];

        foreach ($built as $key => $value) {
            $untouched = in_array($key, $secrets, true)
                ? (! is_string($value) || preg_match('/^[\s•●*.]*$/u', $value) === 1)
                : ! $request->has("{$group}.{$key}");

            if ($untouched) {
                $built[$key] = $existing[$key] ?? (in_array($key, $secrets, true) ? null : $value);
            }
        }

        return $built;
    }

    /**
     * บันทึกข้อผิดพลาดโดยไม่ให้ค่าที่กรอก/คีย์ติดไป — ข้อความ SQL ของ Laravel มีค่าที่บันทึกฝังอยู่ และ trace มี argument
     */
    protected function logFailure(string $message, \Throwable $e, ?PaymentGateway $gateway = null): void
    {
        \Log::error($message, [
            'gateway_id' => $gateway?->id,
            'gateway_code' => $gateway?->code,
            'exception' => $e::class,
            'error' => $e instanceof \Illuminate\Database\QueryException ? $e->getPrevious()?->getMessage() : $e->getMessage(),
            'at' => basename($e->getFile()).':'.$e->getLine(),
        ]);
    }

    /**
     * Build credentials array based on gateway code
     */
    protected function buildCredentials(Request $request, string $code): array
    {
        return match ($code) {
            'promptpay' => [
                'promptpay_id' => $request->input('credentials.promptpay_id'),
                'promptpay_name' => $request->input('credentials.promptpay_name'),
                'promptpay_type' => $request->input('credentials.promptpay_type', 'phone'),
            ],
            'bank_transfer' => [
                'bank_name' => $request->input('credentials.bank_name'),
                'bank_code' => $request->input('credentials.bank_code'),
                'account_number' => $request->input('credentials.account_number'),
                'account_name' => $request->input('credentials.account_name'),
                'branch' => $request->input('credentials.branch'),
            ],
            'stripe' => [
                'api_key' => $request->input('credentials.api_key'),
                'secret_key' => $request->input('credentials.secret_key'),
                'webhook_secret' => $request->input('credentials.webhook_secret'),
            ],
            'paypal' => [
                'client_id' => $request->input('credentials.client_id'),
                'client_secret' => $request->input('credentials.client_secret'),
                'mode' => $request->input('credentials.mode', 'sandbox'),
            ],
            'razorpay' => [
                'key_id' => $request->input('credentials.key_id'),
                'key_secret' => $request->input('credentials.key_secret'),
                'webhook_secret' => $request->input('credentials.webhook_secret'),
            ],
            'truemoney' => [
                'app_id' => $request->input('credentials.app_id'),
                'app_secret' => $request->input('credentials.app_secret'),
                'app_token' => $request->input('credentials.app_token'),
            ],
            'thaiepay' => [
                'merchant_id' => $request->input('credentials.merchant_id'),
                'secret_key' => $request->input('credentials.secret_key'),
            ],
            'omise' => [
                'public_key' => $request->input('credentials.public_key'),
                'secret_key' => $request->input('credentials.secret_key'),
            ],
            'paysolutions' => [
                'merchant_id' => $request->input('credentials.merchant_id'),
                'api_key' => $request->input('credentials.api_key'),
                'secret_key' => $request->input('credentials.secret_key'),
            ],
            default => [],
        };
    }

    /**
     * Build test credentials array
     */
    protected function buildTestCredentials(Request $request, string $code): array
    {
        return match ($code) {
            'stripe' => [
                'api_key' => $request->input('test_credentials.api_key'),
                'secret_key' => $request->input('test_credentials.secret_key'),
            ],
            'paypal' => [
                'client_id' => $request->input('test_credentials.client_id'),
                'client_secret' => $request->input('test_credentials.client_secret'),
                'mode' => 'sandbox',
            ],
            default => [],
        };
    }
}
