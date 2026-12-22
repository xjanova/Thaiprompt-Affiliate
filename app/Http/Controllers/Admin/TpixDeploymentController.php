<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TpixConfiguration;
use App\Services\TPIX\TpixDeploymentService;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/**
 * TPIX Deployment Controller
 *
 * จัดการ TPIX Native Coin Deployment Wizard แบบ step-by-step
 */
class TpixDeploymentController extends Controller
{
    /**
     * Deployment Service
     */
    protected TpixDeploymentService $deploymentService;

    /**
     * Constructor
     */
    public function __construct(TpixDeploymentService $deploymentService)
    {
        $this->deploymentService = $deploymentService;
        $this->middleware(['auth', 'admin']);
    }

    // =====================================
    // Index & Management
    // =====================================

    /**
     * แสดงรายการ configurations ทั้งหมด
     */
    public function index(Request $request): View
    {
        $query = TpixConfiguration::with('user')
            ->latest();

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by step
        if ($request->filled('step')) {
            $query->where('current_step', $request->step);
        }

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('token_name', 'like', "%{$search}%")
                    ->orWhere('token_symbol', 'like', "%{$search}%")
                    ->orWhere('contract_address', 'like', "%{$search}%");
            });
        }

        $configurations = $query->paginate(20);

        // Statistics
        $stats = [
            'total' => TpixConfiguration::count(),
            'draft' => TpixConfiguration::draft()->count(),
            'deployed' => TpixConfiguration::deployed()->count(),
            'listed' => TpixConfiguration::listed()->count(),
        ];

        return view('admin.tpix.deployment.index', compact('configurations', 'stats'));
    }

    /**
     * สร้าง configuration ใหม่
     */
    public function create(): View
    {
        return view('admin.tpix.deployment.create');
    }

    /**
     * แสดงหน้า Tutorial - คู่มือการ Deploy TPIX สู่ Blockchain จริง
     *
     * หน้านี้แสดง:
     * - Smart Contract Source Code พร้อมคำอธิบายภาษาไทย
     * - ขั้นตอนการติดตั้ง Polygon Edge
     * - ขั้นตอนการ Deploy Contracts
     * - การเชื่อมต่อกับ Laravel
     */
    public function tutorial(): View
    {
        return view('admin.tpix.deployment.tutorial');
    }

    /**
     * บันทึก configuration ใหม่
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:100|unique:tpix_configurations,name',
        ]);

        try {
            $config = $this->deploymentService->createConfiguration(
                auth()->user(),
                $request->name
            );

            return redirect()
                ->route('admin.tpix.deployment.wizard', $config->slug)
                ->with('success', 'สร้าง Configuration สำเร็จ! กรุณาทำตามขั้นตอน');
        } catch (Exception $e) {
            Log::error('Failed to create TPIX configuration', [
                'error' => $e->getMessage(),
                'user_id' => auth()->id(),
            ]);

            return back()
                ->with('error', AdminErrorText::from($e, 'ไม่สามารถสร้าง Configuration ได้'))
                ->withInput();
        }
    }

    // =====================================
    // Wizard Navigation
    // =====================================

    /**
     * แสดง Wizard หลัก
     *
     * @return View|RedirectResponse
     */
    public function wizard(string $slug)
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // Redirect ไปยัง step ปัจจุบัน
        return redirect()->route("admin.tpix.deployment.step{$config->current_step}", $slug);
    }

    // =====================================
    // STEP 1: Prerequisites Check
    // =====================================

    /**
     * แสดงหน้า Step 1: Prerequisites Check
     */
    public function step1(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // ตรวจสอบ prerequisites
        $prerequisites = $this->deploymentService->checkPrerequisites();

        return view('admin.tpix.deployment.steps.step1', compact('config', 'prerequisites'));
    }

    /**
     * บันทึก Step 1 และไปต่อ
     */
    public function saveStep1(Request $request, string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        try {
            // ตรวจสอบ prerequisites อีกครั้ง
            $prerequisites = $this->deploymentService->checkPrerequisites();

            if (! $prerequisites['all_passed']) {
                return back()->with('error', 'Prerequisites ยังไม่ผ่านทั้งหมด กรุณาแก้ไขปัญหาก่อน');
            }

            // บันทึก prerequisites results
            $config->prerequisites = $prerequisites;
            $config->save();

            // ไป step ถัดไป
            $config->nextStep();

            return redirect()
                ->route('admin.tpix.deployment.step2', $slug)
                ->with('success', 'ผ่าน Prerequisites Check แล้ว! ไปต่อที่ Step 2');
        } catch (Exception $e) {
            Log::error('Failed to save Step 1', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', AdminErrorText::from($e));
        }
    }

    // =====================================
    // STEP 2: Token Configuration
    // =====================================

    /**
     * แสดงหน้า Step 2: Token Configuration
     */
    public function step2(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // Categories
        $categories = [
            'defi' => 'DeFi',
            'gamefi' => 'GameFi',
            'meme' => 'Meme',
            'utility' => 'Utility',
            'stablecoin' => 'Stablecoin',
            'nft' => 'NFT',
            'dao' => 'DAO',
            'other' => 'อื่นๆ',
        ];

        return view('admin.tpix.deployment.steps.step2', compact('config', 'categories'));
    }

    /**
     * บันทึก Step 2
     */
    public function saveStep2(Request $request, string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'token_name' => 'required|string|min:3|max:100',
            'token_symbol' => 'required|string|min:2|max:20|uppercase',
            'total_supply' => 'required|numeric|min:1|max:1000000000000',
            'decimals' => 'required|integer|min:0|max:18',
            'description' => 'nullable|string|max:1000',
            'logo_url' => 'nullable|url',
            'website_url' => 'nullable|url',
            'category' => 'required|in:defi,gamefi,meme,utility,stablecoin,nft,dao,other',
            'social_links' => 'nullable|array',
            'social_links.twitter' => 'nullable|url',
            'social_links.telegram' => 'nullable|url',
            'social_links.discord' => 'nullable|url',
            'social_links.github' => 'nullable|url',
        ]);

        try {
            $this->deploymentService->saveBasicConfiguration($config, $validated);

            $config->nextStep();

            return redirect()
                ->route('admin.tpix.deployment.step3', $slug)
                ->with('success', 'บันทึก Token Configuration สำเร็จ!');
        } catch (Exception $e) {
            Log::error('Failed to save Step 2', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->with('error', AdminErrorText::from($e))
                ->withInput();
        }
    }

    // =====================================
    // STEP 3: Tokenomics
    // =====================================

    /**
     * แสดงหน้า Step 3: Tokenomics
     */
    public function step3(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        return view('admin.tpix.deployment.steps.step3', compact('config'));
    }

    /**
     * บันทึก Step 3
     */
    public function saveStep3(Request $request, string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'supply_distribution' => 'nullable|array',
            'initial_price_tpix' => 'nullable|numeric|min:0',
            'initial_price_usd' => 'nullable|numeric|min:0',
            'market_cap_target' => 'nullable|numeric|min:0',
            'is_mintable' => 'boolean',
            'is_burnable' => 'boolean',
            'is_pausable' => 'boolean',
            'is_freezable' => 'boolean',
            'max_supply' => 'nullable|numeric|min:0',
            'fee_structure' => 'nullable|array',
        ]);

        try {
            $this->deploymentService->saveTokenomics($config, $validated);

            $config->nextStep();

            return redirect()
                ->route('admin.tpix.deployment.step4', $slug)
                ->with('success', 'บันทึก Tokenomics สำเร็จ!');
        } catch (Exception $e) {
            Log::error('Failed to save Step 3', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->with('error', AdminErrorText::from($e))
                ->withInput();
        }
    }

    // =====================================
    // STEP 4: Smart Contract
    // =====================================

    /**
     * แสดงหน้า Step 4: Smart Contract
     */
    public function step4(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // Generate contract code ถ้ายังไม่มี
        if (empty($config->contract_code)) {
            $config->contract_code = $this->deploymentService->generateSmartContract($config);
        }

        // Available features
        $availableFeatures = [
            'burnable' => 'Burnable - สามารถเผาเหรียญได้',
            'mintable' => 'Mintable - สามารถสร้างเหรียญเพิ่มได้',
            'pausable' => 'Pausable - สามารถหยุดการทำงานชั่วคราวได้',
            'freezable' => 'Freezable - สามารถแช่แข็ง address ได้',
            'access_control' => 'Access Control - ระบบควบคุมการเข้าถึง',
            'snapshot' => 'Snapshot - บันทึกสถานะ balance',
        ];

        return view('admin.tpix.deployment.steps.step4', compact('config', 'availableFeatures'));
    }

    /**
     * บันทึก Step 4
     */
    public function saveStep4(Request $request, string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'contract_features' => 'nullable|array',
            'contract_code' => 'required|string',
            'access_control' => 'required|in:owner,role_based,dao,multi_sig',
            'safety_features' => 'nullable|array',
            'is_upgradeable' => 'boolean',
        ]);

        try {
            $config->update($validated);

            // ไม่ nextStep() ตอนนี้ เพราะต้องชำระเงินก่อน
            // $config->nextStep();

            return redirect()
                ->route('admin.tpix.deployment.payment', $slug)
                ->with('success', 'บันทึก Smart Contract Configuration สำเร็จ! กรุณาชำระเงินเพื่อดำเนินการต่อ');
        } catch (Exception $e) {
            Log::error('Failed to save Step 4', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->with('error', AdminErrorText::from($e))
                ->withInput();
        }
    }

    // =====================================
    // Payment Confirmation & Processing
    // =====================================

    /**
     * แสดงหน้ายืนยันการชำระเงิน
     */
    public function showPaymentConfirmation(string $slug): View|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // ต้องผ่าน Step 4 แล้ว
        if ($config->current_step < 4) {
            return redirect()
                ->route("admin.tpix.deployment.step{$config->current_step}", $slug)
                ->with('warning', 'กรุณาทำ Step ก่อนหน้าให้เสร็จก่อน');
        }

        // คำนวณราคา
        $pricingService = app(\App\Services\TPIX\TpixPricingService::class);
        $pricing = $pricingService->calculateTotalPrice($config);

        $blockedReason = $this->deploymentService->deploymentBlockedReason();

        return view('admin.tpix.deployment.payment-confirmation', compact('config', 'pricing', 'blockedReason'));
    }

    /**
     * ประมวลผลการชำระเงิน
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function processPayment(Request $request, string $slug)
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        if ($blockedReason = $this->deploymentService->deploymentBlockedReason()) {
            return response()->json(['success' => false, 'message' => $blockedReason], 409);
        }

        $validated = $request->validate([
            'wallet_address' => 'required|string|size:42|starts_with:0x',
            'payment_tx_hash' => 'required|string|size:66|starts_with:0x',
            'payment_amount' => 'required|numeric|min:0',
            'pricing_breakdown' => 'required|array',
            'subtotal_amount' => 'required|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
        ]);

        try {
            DB::beginTransaction();

            // ตรวจสอบว่ายังไม่เคยชำระ
            if ($config->payment_status === 'completed') {
                return response()->json([
                    'success' => false,
                    'message' => 'คุณได้ชำระเงินไปแล้ว',
                ], 400);
            }

            // บันทึกข้อมูลการชำระเงิน
            $config->update([
                'wallet_address' => $validated['wallet_address'],
                'payment_tx_hash' => $validated['payment_tx_hash'],
                'payment_amount' => $validated['payment_amount'],
                'payment_status' => 'processing',
                'pricing_breakdown' => $validated['pricing_breakdown'],
                'subtotal_amount' => $validated['subtotal_amount'],
                'discount_amount' => $validated['discount_amount'] ?? 0,
            ]);

            // Log การชำระเงิน
            $config->addDeploymentLog('payment_initiated', [
                'tx_hash' => $validated['payment_tx_hash'],
                'amount' => $validated['payment_amount'],
                'wallet' => $validated['wallet_address'],
            ]);

            // เรียก Verify Payment (async)
            $this->verifyPaymentAsync($config);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'บันทึกข้อมูลการชำระเงินสำเร็จ',
                'data' => [
                    'payment_status' => $config->payment_status,
                    'tx_hash' => $config->payment_tx_hash,
                ],
            ]);
        } catch (Exception $e) {
            DB::rollBack();

            Log::error('Failed to process payment', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e),
            ], 500);
        }
    }

    /**
     * ตรวจสอบการชำระเงินบน Blockchain
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyPayment(Request $request, string $slug)
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        try {
            if (empty($config->payment_tx_hash)) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบข้อมูลการชำระเงิน',
                ], 400);
            }

            // ใช้ TpixPricingService verify
            $pricingService = app(\App\Services\TPIX\TpixPricingService::class);
            $result = $pricingService->verifyPayment($config->payment_tx_hash);

            if ($result['verified']) {
                // อัพเดทสถานะ
                $config->update([
                    'payment_status' => 'completed',
                    'payment_verified_at' => now(),
                ]);

                $config->addDeploymentLog('payment_verified', [
                    'tx_hash' => $config->payment_tx_hash,
                    'confirmations' => $result['confirmations'] ?? 0,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'ตรวจสอบการชำระเงินสำเร็จ',
                    'data' => [
                        'verified' => true,
                        'payment_status' => 'completed',
                        'confirmations' => $result['confirmations'] ?? 0,
                    ],
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'ยังไม่พบการยืนยันบน Blockchain',
                'data' => [
                    'verified' => false,
                    'status' => $result['status'] ?? 'pending',
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Failed to verify payment', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'เกิดข้อผิดพลาดในการตรวจสอบ'),
            ], 500);
        }
    }

    /**
     * คืนเงิน (กรณี Deploy ล้มเหลว)
     */
    public function refundPayment(string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        try {
            // ต้องชำระเงินแล้ว
            if ($config->payment_status !== 'completed') {
                return back()->with('error', 'ไม่พบข้อมูลการชำระเงิน');
            }

            // ต้องไม่เคยคืนเงิน
            if ($config->payment_status === 'refunded') {
                return back()->with('warning', 'คืนเงินไปแล้ว');
            }

            // คำนวณจำนวนคืน (80%)
            $refundAmount = $config->payment_amount * 0.8;

            // TODO: ทำ refund transaction จริงบน blockchain
            $refundTxHash = '0x'.bin2hex(random_bytes(32)); // Mock

            // อัพเดทข้อมูล
            $config->update([
                'payment_status' => 'refunded',
                'refund_amount' => $refundAmount,
                'refund_tx_hash' => $refundTxHash,
                'refund_reason' => 'Deployment failed',
                'refunded_at' => now(),
            ]);

            $config->addDeploymentLog('payment_refunded', [
                'original_amount' => $config->payment_amount,
                'refund_amount' => $refundAmount,
                'refund_tx_hash' => $refundTxHash,
            ]);

            return back()->with('success', "คืนเงิน {$refundAmount} TPIX สำเร็จ (80% ของค่าบริการ)");
        } catch (Exception $e) {
            Log::error('Failed to refund payment', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', AdminErrorText::from($e, 'คืนเงินล้มเหลว'));
        }
    }

    /**
     * ตรวจสอบการชำระเงินแบบ async
     */
    protected function verifyPaymentAsync(TpixConfiguration $config): void
    {
        // TODO: Queue job สำหรับตรวจสอบ payment
        // dispatch(new VerifyTpixPaymentJob($config));

        // ตอนนี้ใช้วิธีง่ายๆ (mock)
        // ในการใช้งานจริง ควรใช้ Queue Job
        Log::info('Payment verification queued', [
            'config_id' => $config->id,
            'tx_hash' => $config->payment_tx_hash,
        ]);
    }

    // =====================================
    // STEP 5: Deploy & Verify
    // =====================================

    /**
     * แสดงหน้า Step 5: Deploy & Verify
     */
    public function step5(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        // ประมาณค่า gas
        $estimation = $this->deploymentService->estimateDeploymentCost($config);

        $blockedReason = $this->deploymentService->deploymentBlockedReason();

        return view('admin.tpix.deployment.steps.step5', compact('config', 'estimation', 'blockedReason'));
    }

    /**
     * Deploy Contract
     */
    public function deployContract(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        if ($blockedReason = $this->deploymentService->deploymentBlockedReason()) {
            return $this->actionResponse($request, false, $blockedReason);
        }

        try {
            if ($config->isDeployed()) {
                return $this->actionResponse($request, false, 'Contract ถูก deploy ไปแล้ว');
            }

            // Deploy contract
            $result = $this->deploymentService->deployContract($config);

            if ($result['success']) {
                $config->nextStep();

                return $this->actionResponse($request, true, 'Deploy Contract สำเร็จ! Contract Address: '.$result['contract_address']);
            }

            return $this->actionResponse($request, false, 'Deploy ล้มเหลว');
        } catch (Throwable $e) {
            Log::error('Failed to deploy contract', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return $this->actionResponse($request, false, 'Deploy ล้มเหลว กรุณาตรวจสอบ log ของระบบ');
        }
    }

    /**
     * Verify Contract
     */
    public function verifyContract(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        try {
            if (! $config->isDeployed()) {
                return $this->actionResponse($request, false, 'กรุณา Deploy Contract ก่อน');
            }

            $result = $this->deploymentService->verifyContract($config);

            if ($result['success']) {
                return $this->actionResponse($request, true, 'Verify Contract สำเร็จ!');
            }

            return $this->actionResponse($request, false, $result['message']);
        } catch (Exception $e) {
            Log::error('Failed to verify contract', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return $this->actionResponse($request, false, 'Verify ล้มเหลว กรุณาตรวจสอบ log ของระบบ');
        }
    }

    // =====================================
    // STEP 6: DEX Integration
    // =====================================

    /**
     * แสดงหน้า Step 6: DEX Integration
     */
    public function step6(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        return view('admin.tpix.deployment.steps.step6', compact('config'));
    }

    /**
     * สร้าง Liquidity Pool
     */
    public function createLiquidityPool(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'initial_liquidity_tpix' => 'required|numeric|min:1',
            'initial_liquidity_token' => 'required|numeric|min:1',
            'liquidity_lock_days' => 'nullable|numeric|min:0',
        ]);

        try {
            if (! $config->isDeployed()) {
                return $this->actionResponse($request, false, 'กรุณา Deploy Contract ก่อน');
            }

            $result = $this->deploymentService->createLiquidityPool(
                $config,
                $validated['initial_liquidity_tpix'],
                $validated['initial_liquidity_token']
            );

            if ($result['success']) {
                return $this->actionResponse($request, true, 'สร้าง Liquidity Pool สำเร็จ!');
            }

            return $this->actionResponse($request, false, 'สร้าง Pool ล้มเหลว');
        } catch (Exception $e) {
            Log::error('Failed to create liquidity pool', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return $this->actionResponse($request, false, 'สร้าง Pool ล้มเหลว กรุณาตรวจสอบ log ของระบบ');
        }
    }

    /**
     * เปิดการซื้อขาย
     */
    public function enableTrading(string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        try {
            $result = $this->deploymentService->enableTrading($config);

            if ($result['success']) {
                $config->nextStep();

                return redirect()
                    ->route('admin.tpix.deployment.step7', $slug)
                    ->with('success', 'เปิดการซื้อขายสำเร็จ! ไปต่อที่ Step 7');
            }

            return back()->with('error', $result['message']);
        } catch (Exception $e) {
            Log::error('Failed to enable trading', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', AdminErrorText::from($e, 'เปิดการซื้อขายล้มเหลว'));
        }
    }

    // =====================================
    // STEP 7: Listing & Marketing
    // =====================================

    /**
     * แสดงหน้า Step 7: Listing
     */
    public function step7(string $slug): View
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        return view('admin.tpix.deployment.steps.step7', compact('config'));
    }

    /**
     * ส่งไปยัง CoinMarketCap
     */
    public function submitToCMC(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        if (! $config->isDeployed()) {
            return $this->actionResponse($request, false, 'กรุณา Deploy Contract ก่อน');
        }

        try {
            $result = $this->deploymentService->submitToCoinMarketCap($config);

            if ($result['success']) {
                return $this->actionResponse($request, true, 'ส่งข้อมูลไปยัง CoinMarketCap สำเร็จ!');
            }

            return $this->actionResponse($request, false, $result['message']);
        } catch (Exception $e) {
            Log::error('Failed to submit to CMC', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return $this->actionResponse($request, false, 'ส่งข้อมูลล้มเหลว กรุณาตรวจสอบ log ของระบบ');
        }
    }

    /**
     * ส่งไปยัง CoinGecko
     */
    public function submitToCoinGecko(Request $request, string $slug): JsonResponse|RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        if (! $config->isDeployed()) {
            return $this->actionResponse($request, false, 'กรุณา Deploy Contract ก่อน');
        }

        try {
            $result = $this->deploymentService->submitToCoinGecko($config);

            if ($result['success']) {
                return $this->actionResponse($request, true, 'ส่งข้อมูลไปยัง CoinGecko สำเร็จ!');
            }

            return $this->actionResponse($request, false, $result['message']);
        } catch (Exception $e) {
            Log::error('Failed to submit to CoinGecko', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return $this->actionResponse($request, false, 'ส่งข้อมูลล้มเหลว กรุณาตรวจสอบ log ของระบบ');
        }
    }

    /**
     * เสร็จสิ้นกระบวนการ
     */
    public function complete(Request $request, string $slug): RedirectResponse
    {
        $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

        $validated = $request->validate([
            'marketing_checklist' => 'nullable|array',
            'marketing_checklist.*' => 'string|in:press_release,social_announcement,community_campaign,influencer_outreach,listing_sites',
        ]);

        // ต้อง Deploy จริงก่อน ไม่งั้นรายการจะขึ้น listed ทั้งที่ไม่มี contract
        if (! $config->isDeployed()) {
            return redirect()
                ->route('admin.tpix.deployment.step5', $slug)
                ->with('error', 'กรุณา Deploy Contract ก่อนจบขั้นตอน');
        }

        try {
            $alreadyListed = $config->status === 'listed';

            $config->status = 'listed';
            $config->marketing_materials = array_merge($config->marketing_materials ?? [], [
                'checklist' => $validated['marketing_checklist'] ?? [],
            ]);
            $config->save();

            if (! $alreadyListed) {
                $config->addDeploymentLog('deployment_completed');
            }

            return redirect()
                ->route('admin.tpix.deployment.index')
                ->with('success', 'ยินดีด้วย! คุณได้ทำการ Deploy TPIX Native Coin สำเร็จแล้ว!');
        } catch (Exception $e) {
            Log::error('Failed to complete deployment', [
                'config_id' => $config->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', AdminErrorText::from($e));
        }
    }

    // =====================================
    // Utilities
    // =====================================

    /**
     * ตอบผลของปุ่มใน Wizard: หน้า Wizard เรียกผ่าน fetch จึงต้องได้ JSON ส่วนฟอร์มปกติได้ redirect
     */
    protected function actionResponse(Request $request, bool $success, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['success' => $success, 'message' => $message], $success ? 200 : 422);
        }

        return back()->with($success ? 'success' : 'error', $message);
    }

    /**
     * ลบ configuration
     */
    public function destroy(string $slug): RedirectResponse
    {
        try {
            $config = TpixConfiguration::where('slug', $slug)->firstOrFail();

            // ห้ามลบถ้า deploy แล้ว
            if ($config->isDeployed()) {
                return back()->with('error', 'ไม่สามารถลบ Configuration ที่ deploy แล้วได้');
            }

            $config->delete();

            return redirect()
                ->route('admin.tpix.deployment.index')
                ->with('success', 'ลบ Configuration สำเร็จ');
        } catch (Exception $e) {
            Log::error('Failed to delete configuration', [
                'slug' => $slug,
                'error' => $e->getMessage(),
            ]);

            return back()->with('error', AdminErrorText::from($e, 'ลบไม่สำเร็จ'));
        }
    }

    /**
     * API: ตรวจสอบ prerequisites
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkPrerequisitesApi()
    {
        try {
            $results = $this->deploymentService->checkPrerequisites();

            return response()->json([
                'success' => true,
                'data' => $results,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e),
            ], 500);
        }
    }
}
