<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NFCCard;
use App\Models\NFCTransaction;
use App\Models\User;
use App\Services\NFC\NFCCardEncryptionService;
use App\Services\NFC\NFCCardService;
use App\Services\NfcTemplateRecordsBuilder;
use App\Support\AdminErrorText;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NFCCardController extends Controller
{
    protected NFCCardService $nfcCardService;

    protected NFCCardEncryptionService $encryptionService;

    public function __construct(
        NFCCardService $nfcCardService,
        NFCCardEncryptionService $encryptionService
    ) {
        $this->nfcCardService = $nfcCardService;
        $this->encryptionService = $encryptionService;
    }

    /**
     * Display a listing of NFC cards
     */
    public function index(Request $request)
    {
        $query = NFCCard::with(['user', 'issuer'])->latest();

        // Search
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('card_number', 'like', "%{$search}%")
                    ->orWhere('card_name', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // Filter by card type
        if ($request->filled('card_type')) {
            $query->where('card_type', $request->card_type);
        }

        // Filter by paired status
        if ($request->filled('is_paired')) {
            $query->where('is_paired', $request->is_paired);
        }

        $cards = $query->paginate(20);

        // Statistics
        $statistics = [
            'total_cards' => NFCCard::count(),
            'active_cards' => NFCCard::active()->count(),
            'paired_cards' => NFCCard::paired()->count(),
            'blocked_cards' => NFCCard::where('status', NFCCard::STATUS_BLOCKED)->count(),
            'total_balance' => NFCCard::sum('balance'),
        ];

        return view('admin.nfc-cards.index', compact('cards', 'statistics'));
    }

    /**
     * Show the form for creating a new card
     */
    public function create()
    {
        $cardTypes = [
            NFCCard::TYPE_STANDARD => 'มาตรฐาน',
            NFCCard::TYPE_PREMIUM => 'พรีเมียม',
            NFCCard::TYPE_VIP => 'วีไอพี',
        ];

        return view('admin.nfc-cards.create', compact('cardTypes'));
    }

    /**
     * Store a newly created card
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'card_number' => 'required|string|unique:nfc_cards,card_number',
            'card_name' => 'nullable|string|max:255',
            'card_type' => 'required|in:'.implode(',', [
                NFCCard::TYPE_STANDARD,
                NFCCard::TYPE_PREMIUM,
                NFCCard::TYPE_VIP,
            ]),
            'initial_balance' => 'nullable|numeric|min:0',
            'credit_limit' => 'nullable|numeric|min:0',
            'expires_at' => 'nullable|date|after:today',
            'notes' => 'nullable|string',
        ]);

        try {
            $card = $this->nfcCardService->issueCard($validated, auth()->id());

            return redirect()
                ->route('admin.nfc-cards.show', $card)
                ->with('success', 'ออกบัตร NFC สำเร็จ');
        } catch (Exception $e) {
            Log::error('Failed to issue NFC card', [
                'error' => $e->getMessage(),
                'data' => $validated,
            ]);

            return back()
                ->withInput()
                ->with('error', AdminErrorText::from($e, 'ไม่สามารถออกบัตรได้'));
        }
    }

    /**
     * แสดงรายละเอียดบัตร NFC
     *
     * ⚠️ SECURITY: ตรวจสอบสิทธิ์ก่อนดูข้อมูล
     */
    public function show(NFCCard $nfcCard)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนดู
        $this->authorize('view', $nfcCard);

        $nfcCard->load(['user', 'issuer', 'pairer']);

        // Get statistics
        $statistics = $this->nfcCardService->getCardStatistics($nfcCard);

        // Get recent transactions
        $recentTransactions = $nfcCard->transactions()
            ->with(['user', 'nfcReader'])
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.nfc-cards.show', compact('nfcCard', 'statistics', 'recentTransactions'));
    }

    /**
     * แสดงฟอร์มแก้ไขบัตร
     *
     * ⚠️ SECURITY: ตรวจสอบสิทธิ์ก่อนแก้ไข
     */
    public function edit(NFCCard $nfcCard)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนแก้ไข
        $this->authorize('update', $nfcCard);

        $cardTypes = [
            NFCCard::TYPE_STANDARD => 'มาตรฐาน',
            NFCCard::TYPE_PREMIUM => 'พรีเมียม',
            NFCCard::TYPE_VIP => 'วีไอพี',
        ];

        return view('admin.nfc-cards.edit', compact('nfcCard', 'cardTypes'));
    }

    /**
     * อัพเดทข้อมูลบัตร
     *
     * ⚠️ SECURITY: ป้องกัน IDOR - ตรวจสอบสิทธิ์ก่อนแก้ไข
     */
    public function update(Request $request, NFCCard $nfcCard)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนอัพเดท
        $this->authorize('update', $nfcCard);

        $validated = $request->validate([
            'card_name' => 'nullable|string|max:255',
            'card_type' => 'required|in:'.implode(',', [
                NFCCard::TYPE_STANDARD,
                NFCCard::TYPE_PREMIUM,
                NFCCard::TYPE_VIP,
            ]),
            'credit_limit' => 'nullable|numeric|min:0',
            'expires_at' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        try {
            $nfcCard->update($validated);

            return redirect()
                ->route('admin.nfc-cards.show', $nfcCard)
                ->with('success', 'อัพเดทข้อมูลบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('error', AdminErrorText::from($e, 'ไม่สามารถอัพเดทข้อมูลได้'));
        }
    }

    /**
     * ลบบัตร NFC
     *
     * ⚠️ SECURITY: ป้องกัน IDOR - ตรวจสอบสิทธิ์ก่อนลบ
     */
    public function destroy(NFCCard $nfcCard)
    {
        // ✅ ตรวจสอบสิทธิ์ก่อนลบ
        $this->authorize('delete', $nfcCard);

        try {
            $nfcCard->delete();

            return redirect()
                ->route('admin.nfc-cards.index')
                ->with('success', 'ลบบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถลบบัตรได้'));
        }
    }

    /**
     * Show pair card form
     */
    public function pairForm(NFCCard $nfcCard)
    {
        if ($nfcCard->isPaired()) {
            return back()->with('error', 'บัตรนี้ถูกจับคู่กับผู้ใช้แล้ว');
        }

        $users = User::whereNull('blocked_at')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('admin.nfc-cards.pair', compact('nfcCard', 'users'));
    }

    /**
     * แสดงหน้าจับคู่และเขียนบัตร NFC
     *
     * หน้านี้รวมทุกขั้นตอนในการตั้งค่าบัตร NFC:
     * 1. อ่าน NFC UID จากบัตร
     * 2. เขียนรหัสป้องกันปลอมลงบัตร
     * 3. จับคู่บัตรกับผู้ใช้
     * 4. บันทึกข้อมูลลงฐานข้อมูล
     *
     * @return \Illuminate\View\View
     */
    public function pairAndWrite(NFCCard $nfcCard)
    {
        // โหลดความสัมพันธ์ที่จำเป็น
        $nfcCard->load(['user', 'issuer', 'pairer', 'nfcWriter', 'locker']);

        // ดึงรายชื่อผู้ใช้สำหรับจับคู่ พร้อมข้อมูลสำหรับทำนามบัตร
        $users = User::whereNull('blocked_at')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'member_number', 'address', 'city']); // users ไม่มีคอลัมน์ line_id

        // สร้าง Referral URL base
        $referralBaseUrl = route('register');

        return view('admin.nfc-cards.pair-and-write', compact('nfcCard', 'users', 'referralBaseUrl'));
    }

    /**
     * Pair card with user
     */
    public function pair(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
        ]);

        try {
            $user = User::findOrFail($validated['user_id']);

            $this->nfcCardService->pairCardWithUser($nfcCard, $user, auth()->id());

            return redirect()
                ->route('admin.nfc-cards.show', $nfcCard)
                ->with('success', 'จับคู่บัตรกับผู้ใช้สำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถจับคู่บัตรได้'));
        }
    }

    /**
     * Unpair card from user
     */
    public function unpair(NFCCard $nfcCard)
    {
        try {
            $this->nfcCardService->unpairCard($nfcCard);

            return back()->with('success', 'ยกเลิกการจับคู่บัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถยกเลิกการจับคู่ได้'));
        }
    }

    /**
     * Activate card
     */
    public function activate(NFCCard $nfcCard)
    {
        try {
            $nfcCard->activate();

            return back()->with('success', 'เปิดใช้งานบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถเปิดใช้งานบัตรได้'));
        }
    }

    /**
     * Deactivate card
     */
    public function deactivate(NFCCard $nfcCard)
    {
        try {
            $nfcCard->deactivate();

            return back()->with('success', 'ปิดการใช้งานบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถปิดการใช้งานบัตรได้'));
        }
    }

    /**
     * Block card
     */
    public function block(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'duration_minutes' => 'nullable|integer|min:1',
        ]);

        try {
            $this->nfcCardService->blockCard(
                $nfcCard,
                $validated['reason'],
                $validated['duration_minutes'] ?? null
            );

            return back()->with('success', 'บล็อกบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถบล็อกบัตรได้'));
        }
    }

    /**
     * Unblock card
     */
    public function unblock(NFCCard $nfcCard)
    {
        try {
            $this->nfcCardService->unblockCard($nfcCard);

            return back()->with('success', 'ปลดบล็อกบัตรสำเร็จ');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถปลดบล็อกบัตรได้'));
        }
    }

    /**
     * Show top-up form
     */
    public function topUpForm(NFCCard $nfcCard)
    {
        return view('admin.nfc-cards.topup', compact('nfcCard'));
    }

    /**
     * Top up card balance
     */
    public function topUp(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'notes' => 'nullable|string',
        ]);

        try {
            $transaction = $this->nfcCardService->topUpCard(
                $nfcCard,
                $validated['amount'],
                null,
                [
                    'notes' => $validated['notes'] ?? null,
                    'topped_up_by' => auth()->id(),
                ]
            );

            return redirect()
                ->route('admin.nfc-cards.show', $nfcCard)
                ->with('success', 'เติมเงินสำเร็จ จำนวน '.number_format($validated['amount'], 2).' บาท');
        } catch (Exception $e) {
            return back()
                ->withInput()
                ->with('error', AdminErrorText::from($e, 'ไม่สามารถเติมเงินได้'));
        }
    }

    /**
     * Read card data (for verification)
     */
    public function read(Request $request)
    {
        $validated = $request->validate([
            'card_number' => 'required|string',
            'encrypted_data' => 'required|string',
        ]);

        try {
            $result = $this->nfcCardService->readAndVerifyCard(
                $validated['card_number'],
                $validated['encrypted_data']
            );

            return response()->json($result);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'verified' => false,
                'error' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Export cards data
     */
    public function export(Request $request)
    {
        $query = NFCCard::with(['user', 'issuer']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('card_type')) {
            $query->where('card_type', $request->card_type);
        }

        $cards = $query->get();

        $filename = 'nfc-cards-'.date('Y-m-d-His').'.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($cards) {
            $file = fopen('php://output', 'w');

            // Add UTF-8 BOM
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));

            // Header
            fputcsv($file, [
                'Card Number',
                'Card Name',
                'Card Type',
                'User',
                'Status',
                'Balance',
                'Credit Limit',
                'Is Paired',
                'Issued Date',
                'Expires At',
            ]);

            // Data
            foreach ($cards as $card) {
                fputcsv($file, [
                    $card->card_number,
                    $card->card_name,
                    $card->card_type_label,
                    $card->user?->name,
                    $card->status_label,
                    $card->balance,
                    $card->credit_limit,
                    $card->is_paired ? 'Yes' : 'No',
                    $card->created_at->format('Y-m-d H:i:s'),
                    $card->expires_at?->format('Y-m-d'),
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    // ==========================================
    // 🆕 V2: Enhanced NFC Features
    // ==========================================

    /**
     * แสดง Dashboard ภาพรวมระบบ NFC
     *
     * @return \Illuminate\View\View
     */
    public function dashboard()
    {
        // สถิติรวม
        $totalCards = NFCCard::count();
        $activeCards = NFCCard::where('status', NFCCard::STATUS_ACTIVE)
            ->where('is_enabled', true)
            ->count();
        $blockedCards = NFCCard::where('status', NFCCard::STATUS_BLOCKED)->count();
        $totalBalance = NFCCard::sum('balance');

        // ธุรกรรมวันนี้
        $todayTransactions = NFCTransaction::whereDate('created_at', today())->count();
        // ยอดเงิน = จ่ายด้วยบัตรสำเร็จเท่านั้น (เติมเงิน คืนเงิน และรายการที่ไม่สำเร็จไม่ใช่ยอดใช้จ่าย) ตรงกับหน้ารายการธุรกรรม
        $todayVolume = NFCTransaction::where('type', 'payment')->where('status', 'completed')->whereDate('created_at', today())->sum('amount');

        // ธุรกรรม 7 วันล่าสุด
        $weeklyStats = NFCTransaction::select(
            DB::raw('DATE(created_at) as date'),
            DB::raw('COUNT(*) as count'),
            DB::raw("SUM(CASE WHEN type = 'payment' AND status = 'completed' THEN amount ELSE 0 END) as volume")
        )
            ->where('created_at', '>=', today()->subDays(6))
            ->groupBy('date')
            ->orderBy('date')
            ->get();

        // บัตรที่มียอดเงินต่ำ (น้อยกว่า 500)
        $lowBalanceCards = NFCCard::where('balance', '<', 500)
            ->where('status', NFCCard::STATUS_ACTIVE)
            ->with('user')
            ->take(10)
            ->get();

        // ธุรกรรมล่าสุด
        $recentTransactions = NFCTransaction::with(['card', 'user'])
            ->latest()
            ->take(15)
            ->get();

        return view('admin.nfc.dashboard', compact(
            'totalCards',
            'activeCards',
            'blockedCards',
            'totalBalance',
            'todayTransactions',
            'todayVolume',
            'weeklyStats',
            'lowBalanceCards',
            'recentTransactions'
        ));
    }

    /**
     * พักการใช้งานบัตร
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function suspend(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        try {
            $nfcCard->suspend($validated['reason']);

            return back()->with('success', 'พักการใช้งานบัตรเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถพักการใช้งานบัตรได้'));
        }
    }

    /**
     * อัพเดทวงเงินการใช้จ่าย
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function updateSpendingLimits(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'daily_spending_limit' => 'required|numeric|min:0|max:1000000',
            'monthly_spending_limit' => 'required|numeric|min:0|max:10000000',
            'transaction_limit' => 'required|numeric|min:0|max:100000',
        ]);

        try {
            $this->nfcCardService->setSpendingLimits($nfcCard, [
                'daily_limit' => $validated['daily_spending_limit'],
                'monthly_limit' => $validated['monthly_spending_limit'],
                'transaction_limit' => $validated['transaction_limit'],
            ]);

            return back()->with('success', 'อัพเดทวงเงินเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถอัพเดทวงเงินได้'));
        }
    }

    /**
     * ผูกบัตรกับ Wallet
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function linkWallet(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'wallet_id' => 'required|exists:wallets,id',
        ]);

        try {
            $this->nfcCardService->linkCardToWallet($nfcCard, $validated['wallet_id']);

            return back()->with('success', 'ผูกการ์ดกับ Wallet เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถผูกการ์ดกับ Wallet ได้'));
        }
    }

    /**
     * ยกเลิกการผูกบัตรกับ Wallet
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function unlinkWallet(NFCCard $nfcCard)
    {
        try {
            $this->nfcCardService->unlinkCardFromWallet($nfcCard);

            return back()->with('success', 'ยกเลิกการผูกการ์ดเรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถยกเลิกการผูกได้'));
        }
    }

    /**
     * ตั้งค่า Auto Top-up
     *
     * @return \Illuminate\\Http\RedirectResponse
     */
    public function configureAutoTopUp(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'enabled' => 'required|boolean',
            'threshold' => 'required_if:enabled,true|nullable|numeric|min:0|max:10000',
            'amount' => 'required_if:enabled,true|nullable|numeric|min:100|max:100000',
        ]);

        try {
            if ($validated['enabled']) {
                $this->nfcCardService->configureAutoTopUp(
                    $nfcCard,
                    $validated['threshold'],
                    $validated['amount']
                );
                $message = 'เปิดใช้งาน Auto Top-up เรียบร้อยแล้ว';
            } else {
                $nfcCard->disableAutoTopup();
                $message = 'ปิดใช้งาน Auto Top-up เรียบร้อยแล้ว';
            }

            return back()->with('success', $message);
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถตั้งค่า Auto Top-up ได้'));
        }
    }

    /**
     * เปิดใช้งาน TPIX
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function enableTPIX(Request $request, NFCCard $nfcCard)
    {
        $validated = $request->validate([
            'tpix_wallet_address' => 'required|string|size:42|regex:/^0x[a-fA-F0-9]{40}$/',
        ]);

        try {
            $this->nfcCardService->enableTPIXPayment($nfcCard, $validated['tpix_wallet_address']);

            return back()->with('success', 'เปิดใช้งาน TPIX เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถเปิดใช้งาน TPIX ได้'));
        }
    }

    /**
     * ปิดใช้งาน TPIX
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function disableTPIX(NFCCard $nfcCard)
    {
        try {
            $this->nfcCardService->disableTPIXPayment($nfcCard);

            return back()->with('success', 'ปิดใช้งาน TPIX เรียบร้อยแล้ว');
        } catch (Exception $e) {
            return back()->with('error', AdminErrorText::from($e, 'ไม่สามารถปิดใช้งาน TPIX ได้'));
        }
    }

    // ==========================================
    // 🆕 V3: NFC Card Read/Write API
    // ==========================================

    /**
     * สร้างรหัสป้องกันปลอม (Anti-Counterfeit Code)
     *
     * ใช้สำหรับเขียนลงบัตร NFC เพื่อป้องกันการปลอมแปลง
     * - สร้าง Hash จาก Card Number + UID + Secret + Timestamp
     * - สร้าง Digital Signature
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function generateAntiCounterfeitCode(Request $request)
    {
        try {
            $validated = $request->validate([
                'card_number' => 'required|string',
                'uid' => 'nullable|string', // NFC UID (Serial Number)
            ]);

            $cardNumber = $validated['card_number'];
            $uid = $validated['uid'] ?? null;

            // สร้างรหัสป้องกันปลอม
            $timestamp = now()->timestamp;
            $secret = config('app.key'); // ใช้ App Key เป็น Secret

            // สร้าง Auth Code: Hash(CardNumber + UID + Secret + Timestamp)
            $authData = implode('|', [
                $cardNumber,
                $uid ?? 'NO_UID',
                $secret,
                $timestamp,
            ]);

            $antiCounterfeitCode = hash('sha256', $authData);

            // สร้าง Digital Signature: HMAC(AuthCode, Secret)
            $signature = hash_hmac('sha256', $antiCounterfeitCode, $secret);

            // เก็บข้อมูลการสร้างรหัสลง Database (สำหรับตรวจสอบภายหลัง)
            // บันทึกลงตาราง nfc_cards หรือ nfc_card_authentications
            // (ถ้ายังไม่มีการออกบัตร จะต้องทำหลังจากออกบัตรแล้ว)

            Log::info('Generated anti-counterfeit code', [
                'card_number' => $cardNumber,
                'uid' => $uid,
                'timestamp' => $timestamp,
                'auth_code_hash' => substr($antiCounterfeitCode, 0, 16).'...',
            ]);

            return response()->json([
                'success' => true,
                'code' => $antiCounterfeitCode,
                'signature' => $signature,
                'timestamp' => $timestamp,
                'message' => 'สร้างรหัสป้องกันปลอมสำเร็จ',
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to generate anti-counterfeit code', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถสร้างรหัสป้องกันปลอมได้'),
            ], 500);
        }
    }

    /**
     * ตรวจสอบรหัสป้องกันปลอม
     *
     * ใช้เมื่ออ่านบัตร NFC เพื่อตรวจสอบว่าเป็นบัตรแท้หรือไม่
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function verifyAntiCounterfeitCode(Request $request)
    {
        try {
            $validated = $request->validate([
                'card_number' => 'required|string',
                'anti_counterfeit_code' => 'required|string',
                'signature' => 'required|string',
                'uid' => 'nullable|string',
            ]);

            $cardNumber = $validated['card_number'];
            $receivedCode = $validated['anti_counterfeit_code'];
            $receivedSignature = $validated['signature'];
            $uid = $validated['uid'] ?? null;

            // ตรวจสอบว่ามีบัตรในระบบหรือไม่
            $card = NFCCard::where('card_number', $cardNumber)->first();

            if (! $card) {
                return response()->json([
                    'success' => false,
                    'verified' => false,
                    'message' => 'ไม่พบบัตรในระบบ',
                ], 404);
            }

            // ตรวจสอบ Signature
            $secret = config('app.key');
            $expectedSignature = hash_hmac('sha256', $receivedCode, $secret);

            $signatureValid = hash_equals($expectedSignature, $receivedSignature);

            // ตรวจสอบ UID (ถ้ามี)
            $uidMatch = true;
            if ($uid && $card->nfc_uid) {
                $uidMatch = ($uid === $card->nfc_uid);
            }

            $verified = $signatureValid && $uidMatch;

            // บันทึก Log
            Log::info('Anti-counterfeit verification', [
                'card_number' => $cardNumber,
                'verified' => $verified,
                'signature_valid' => $signatureValid,
                'uid_match' => $uidMatch,
            ]);

            // บันทึกประวัติการตรวจสอบ
            DB::table('nfc_verification_logs')->insert([
                'nfc_card_id' => $card->id,
                'card_number' => $cardNumber,
                'verification_type' => 'anti_counterfeit',
                'verified' => $verified,
                'signature_valid' => $signatureValid,
                'uid_match' => $uidMatch,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'verified' => $verified,
                'card' => [
                    'card_number' => $card->card_number,
                    'card_type' => $card->card_type,
                    'status' => $card->status,
                    'is_active' => $card->isActive(),
                    'balance' => $card->balance,
                ],
                'checks' => [
                    'signature_valid' => $signatureValid,
                    'uid_match' => $uidMatch,
                ],
                'message' => $verified ? 'บัตรแท้ - ตรวจสอบผ่าน' : 'บัตรไม่ถูกต้อง - ตรวจสอบไม่ผ่าน',
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'verified' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to verify anti-counterfeit code', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'verified' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถตรวจสอบได้'),
            ], 500);
        }
    }

    /**
     * บันทึกข้อมูล NFC UID ลงบัตร
     *
     * เรียกหลังจากเขียนข้อมูลลงบัตร NFC สำเร็จ
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveNFCUID(Request $request, NFCCard $nfcCard)
    {
        try {
            $validated = $request->validate([
                'nfc_uid' => 'required|string',
                'anti_counterfeit_code' => 'required|string',
                'signature' => 'required|string',
            ]);

            // อัพเดทข้อมูลบัตร
            $nfcCard->update([
                'nfc_uid' => $validated['nfc_uid'],
                'anti_counterfeit_code' => $validated['anti_counterfeit_code'],
                'nfc_signature' => $validated['signature'],
                'nfc_written_at' => now(),
                'nfc_written_by' => auth()->id(),
            ]);

            Log::info('NFC UID saved', [
                'card_id' => $nfcCard->id,
                'card_number' => $nfcCard->card_number,
                'nfc_uid' => $validated['nfc_uid'],
            ]);

            return response()->json([
                'success' => true,
                'message' => 'บันทึกข้อมูล NFC สำเร็จ',
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to save NFC UID', [
                'card_id' => $nfcCard->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถบันทึกข้อมูลได้'),
            ], 500);
        }
    }

    /**
     * ล็อคบัตร NFC (ป้องกันการเขียนทับ)
     *
     * Admin เท่านั้นที่สามารถล็อคบัตรได้
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function lockCard(NFCCard $nfcCard)
    {
        try {
            // ตรวจสอบว่าบัตรถูกล็อคอยู่แล้วหรือไม่
            if ($nfcCard->is_locked) {
                return response()->json([
                    'success' => false,
                    'message' => 'บัตรถูกล็อคอยู่แล้ว',
                ], 400);
            }

            // ล็อคบัตร
            $nfcCard->update([
                'is_locked' => true,
                'locked_at' => now(),
                'locked_by' => auth()->id(),
                'unlocked_at' => null,
                'unlocked_by' => null,
            ]);

            Log::info('NFC card locked', [
                'card_id' => $nfcCard->id,
                'card_number' => $nfcCard->card_number,
                'locked_by' => auth()->user()->name,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'ล็อคบัตรสำเร็จ - บัตรนี้ไม่สามารถเขียนทับได้',
                'locked_at' => $nfcCard->locked_at->toISOString(),
                'locked_by' => auth()->user()->name,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to lock NFC card', [
                'card_id' => $nfcCard->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถล็อคบัตรได้'),
            ], 500);
        }
    }

    /**
     * ปลดล็อคบัตร NFC
     *
     * Admin เท่านั้นที่สามารถปลดล็อคบัตรได้
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function unlockCard(NFCCard $nfcCard)
    {
        try {
            // ตรวจสอบว่าบัตรถูกล็อคหรือไม่
            if (! $nfcCard->is_locked) {
                return response()->json([
                    'success' => false,
                    'message' => 'บัตรไม่ได้ถูกล็อคอยู่',
                ], 400);
            }

            // ปลดล็อคบัตร
            $nfcCard->update([
                'is_locked' => false,
                'unlocked_at' => now(),
                'unlocked_by' => auth()->id(),
            ]);

            Log::info('NFC card unlocked', [
                'card_id' => $nfcCard->id,
                'card_number' => $nfcCard->card_number,
                'unlocked_by' => auth()->user()->name,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'ปลดล็อคบัตรสำเร็จ - บัตรนี้สามารถเขียนทับได้แล้ว',
                'unlocked_at' => $nfcCard->unlocked_at->toISOString(),
                'unlocked_by' => auth()->user()->name,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to unlock NFC card', [
                'card_id' => $nfcCard->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถปลดล็อคบัตรได้'),
            ], 500);
        }
    }

    /**
     * บันทึกข้อมูลบัตรที่อ่านได้
     *
     * เรียกหลังจากอ่านบัตร NFC สำเร็จ
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveCardInfo(Request $request, NFCCard $nfcCard)
    {
        try {
            $validated = $request->validate([
                'card_type_detected' => 'nullable|string',
                'memory_size' => 'nullable|integer',
                'ndef_writeable' => 'nullable|boolean',
                'ndef_records_count' => 'nullable|integer',
                'ndef_records_data' => 'nullable|array',
                'nfc_uid' => 'nullable|string',
            ]);

            // อัพเดทข้อมูลบัตร
            $updateData = [];

            if (isset($validated['card_type_detected'])) {
                $updateData['card_type_detected'] = $validated['card_type_detected'];
            }

            if (isset($validated['memory_size'])) {
                $updateData['memory_size'] = $validated['memory_size'];
            }

            if (isset($validated['ndef_writeable'])) {
                $updateData['ndef_writeable'] = $validated['ndef_writeable'];
            }

            if (isset($validated['ndef_records_count'])) {
                $updateData['ndef_records_count'] = $validated['ndef_records_count'];
            }

            if (isset($validated['ndef_records_data'])) {
                $updateData['ndef_records_data'] = json_encode($validated['ndef_records_data']);
            }

            if (isset($validated['nfc_uid'])) {
                $updateData['nfc_uid'] = $validated['nfc_uid'];
            }

            $updateData['last_read_at'] = now();

            $nfcCard->update($updateData);
            // นับแยกด้วย increment (คอลัมน์ cast เป็น int รับ DB::raw ไม่ได้ ทำให้บันทึกล้มทุกครั้ง)
            $nfcCard->increment('read_count');

            Log::info('NFC card info saved', [
                'card_id' => $nfcCard->id,
                'card_number' => $nfcCard->card_number,
                'card_type' => $validated['card_type_detected'] ?? null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'บันทึกข้อมูลบัตรสำเร็จ',
                'card_info' => [
                    'card_type_detected' => $nfcCard->card_type_detected,
                    'memory_size' => $nfcCard->memory_size,
                    'ndef_writeable' => $nfcCard->ndef_writeable,
                    'ndef_records_count' => $nfcCard->ndef_records_count,
                    'last_read_at' => $nfcCard->last_read_at,
                    'read_count' => $nfcCard->read_count,
                ],
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to save card info', [
                'card_id' => $nfcCard->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถบันทึกข้อมูลได้'),
            ], 500);
        }
    }

    /**
     * ดึงรายการ Templates ทั้งหมด
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTemplates()
    {
        try {
            $templates = config('nfc-templates.templates', []);
            $cardTypes = config('nfc-templates.card_types', []);
            $ndefTypes = config('nfc-templates.ndef_types', []);

            return response()->json([
                'success' => true,
                'templates' => $templates,
                'card_types' => $cardTypes,
                'ndef_types' => $ndefTypes,
            ]);

        } catch (Exception $e) {
            Log::error('Failed to get NFC templates', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'ไม่สามารถดึงข้อมูล templates ได้',
            ], 500);
        }
    }

    /**
     * สร้าง NDEF records จาก template
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function buildTemplateRecords(Request $request)
    {
        try {
            $validated = $request->validate([
                'template_key' => 'required|string',
                'data' => 'required|array',
            ]);

            $templateKey = $validated['template_key'];
            $data = $validated['data'];

            // ดึง template
            $templates = config('nfc-templates.templates', []);

            if (! isset($templates[$templateKey])) {
                return response()->json([
                    'success' => false,
                    'message' => 'ไม่พบ template ที่เลือก',
                ], 404);
            }

            $template = $templates[$templateKey];

            // สร้าง NDEF records โดยใช้ NfcTemplateRecordsBuilder
            $records = NfcTemplateRecordsBuilder::build($templateKey, $data);

            return response()->json([
                'success' => true,
                'template_name' => $template['name'],
                'records' => $records,
                'records_count' => count($records),
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to build template records', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถสร้าง records ได้'),
            ], 500);
        }
    }

    /**
     * แสดงหน้า NFC Writer สำหรับเขียนข้อมูลประเภทต่างๆ
     *
     * รองรับ Templates:
     * - บัตรสมาชิก (Member Card)
     * - นามบัตร (Business Card)
     * - ข้อมูลสินค้า (Product Info)
     * - บัตรเข้า-ออก (Access Card)
     * - WiFi Share
     * - URL Shortcut
     * - Social Media Links
     *
     * @return \Illuminate\View\View
     */
    public function nfcWriter()
    {
        return view('admin.nfc-cards.nfc-writer');
    }

    /**
     * บันทึก Log การเขียน NFC
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function saveNfcWriteLog(Request $request)
    {
        try {
            $validated = $request->validate([
                'nfc_uid' => 'required|string',
                'template' => 'required|string',
                'data' => 'required|array',
                'records' => 'required|array',
            ]);

            $nfcUid = $validated['nfc_uid'];
            $template = $validated['template'];
            $data = $validated['data'];
            $records = $validated['records'];

            // หาบัตร NFC ที่ตรงกับ UID หรือสร้างใหม่
            $nfcCard = NFCCard::where('nfc_uid', $nfcUid)->first();

            if (! $nfcCard) {
                // แท็กที่ยังไม่มีในระบบ: ออกบัตรผ่านบริการกลาง (มีการเข้ารหัสครบ) สถานะรอเปิดใช้ จนกว่าแอดมินจะเปิดเอง
                $nfcCard = app(NFCCardService::class)->issueCard([
                    'card_number' => 'NFC-'.strtoupper(\Illuminate\Support\Str::random(8)),
                    'card_name' => 'NFC Card - '.$template,
                ], (int) auth()->id());
                $nfcCard->update(['nfc_uid' => $nfcUid]);
            }

            // อัพเดทข้อมูลบัตร
            $nfcCard->update([
                'nfc_written_at' => now(),
                'nfc_written_by' => auth()->id(),
                'ndef_records_count' => count($records),
                'ndef_records_data' => $records,
                'last_read_at' => now(),
            ]);

            // บันทึก Transaction
            // การเขียนบัตรไม่ขยับยอดเงิน: ใช้ชนิด verification และยอดก่อน/หลังเท่ากัน
            $balance = $nfcCard->fresh()->balance ?? 0;
            NFCTransaction::create([
                'nfc_card_id' => $nfcCard->id,
                'user_id' => auth()->id(),
                'type' => NFCTransaction::TYPE_VERIFICATION,
                'balance_before' => $balance,
                'balance_after' => $balance,
                'card_data_hash' => hash('sha256', (string) json_encode($records)),
                'completed_at' => now(),
                'amount' => 0,
                'description' => "เขียนข้อมูล NFC ประเภท: {$template}",
                'metadata' => [
                    'template' => $template,
                    'data' => $data,
                    'records_count' => count($records),
                    'written_by' => auth()->user()->name ?? 'Admin',
                ],
                'status' => 'completed',
            ]);

            Log::info('NFC Write Log saved', [
                'card_id' => $nfcCard->id,
                'nfc_uid' => $nfcUid,
                'template' => $template,
                'user_id' => auth()->id(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'บันทึกข้อมูลสำเร็จ',
                'card' => [
                    'id' => $nfcCard->id,
                    'card_number' => $nfcCard->card_number,
                    'nfc_uid' => $nfcCard->nfc_uid,
                ],
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'ข้อมูลไม่ถูกต้อง',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Failed to save NFC write log', [
                'error' => $e->getMessage(),
                'request' => $request->all(),
            ]);

            return response()->json([
                'success' => false,
                'message' => AdminErrorText::from($e, 'ไม่สามารถบันทึกข้อมูลได้'),
            ], 500);
        }
    }
}
