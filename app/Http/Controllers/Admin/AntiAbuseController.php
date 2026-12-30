<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingDispute;
use App\Models\ServiceBookingLocationLog;
use App\Models\ServiceBookingPenalty;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserTrustScore;
use App\Services\AntiAbuseService;
use App\Services\ServiceTrades\JobPayments;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * AntiAbuseController - Admin Panel
 *
 * จัดการระบบป้องกันการกลั่นแกล้งทั้งหมด:
 * - Disputes (ข้อร้องเรียน)
 * - Trust Scores (คะแนนความน่าเชื่อถือ)
 * - Penalties (ค่าปรับ)
 * - Location History (ประวัติตำแหน่ง)
 * - User Blocks (การ Block)
 */
class AntiAbuseController extends Controller
{
    public function __construct(
        protected AntiAbuseService $antiAbuseService,
        protected JobPayments $jobPayments
    ) {}

    // ============================================
    // Dashboard
    // ============================================

    /**
     * หน้า Dashboard หลักของ Anti-Abuse
     */
    public function dashboard()
    {
        // สถิติภาพรวม
        $stats = [
            'pending_disputes' => ServiceBookingDispute::where('status', 'pending')->count(),
            'investigating_disputes' => ServiceBookingDispute::where('status', 'investigating')->count(),
            'high_priority_disputes' => ServiceBookingDispute::whereIn('priority', ['high', 'critical'])->open()->count(),
            'pending_penalties' => ServiceBookingPenalty::where('status', 'pending')->count(),
            'total_penalty_amount' => ServiceBookingPenalty::where('status', 'pending')->sum('penalty_amount'),
            'suspended_users' => UserTrustScore::where('trust_level', 'suspended')->count(),
            'banned_users' => UserTrustScore::where('trust_level', 'banned')->count(),
            'warning_users' => UserTrustScore::where('trust_level', 'warning')->count(),
            'active_blocks' => UserBlock::active()->count(),
        ];

        // Disputes ล่าสุด
        $recentDisputes = ServiceBookingDispute::with(['booking', 'reporterUser', 'accusedUser', 'accusedProvider'])
            ->latest()
            ->limit(10)
            ->get();

        // Penalties ที่รอดำเนินการ
        $pendingPenalties = ServiceBookingPenalty::with(['booking', 'user', 'provider'])
            ->where('status', 'pending')
            ->latest()
            ->limit(10)
            ->get();

        // Users ที่มีปัญหา
        $problemUsers = UserTrustScore::with(['user', 'provider'])
            ->whereIn('trust_level', ['warning', 'restricted', 'suspended'])
            ->orderBy('trust_score', 'asc')
            ->limit(10)
            ->get();

        return view('admin.anti-abuse.dashboard', [
            'stats' => $stats,
            'recentDisputes' => $recentDisputes,
            'pendingPenalties' => $pendingPenalties,
            'problemUsers' => $problemUsers,
            'pageTitle' => 'ศูนย์ป้องกันการกลั่นแกล้ง',
        ]);
    }

    // ============================================
    // Disputes Management
    // ============================================

    /**
     * รายการข้อร้องเรียนทั้งหมด
     */
    public function disputes(Request $request)
    {
        $query = ServiceBookingDispute::with(['booking', 'reporterUser', 'reporterProvider', 'accusedUser', 'accusedProvider', 'handler']);

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // กรองตามประเภท
        if ($request->filled('dispute_type')) {
            $query->where('dispute_type', $request->dispute_type);
        }

        // กรองตาม priority
        if ($request->filled('priority')) {
            $query->where('priority', $request->priority);
        }

        // ค้นหา
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('dispute_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('booking', function ($q2) use ($search) {
                        $q2->where('booking_number', 'like', "%{$search}%");
                    });
            });
        }

        $disputes = $query->latest()->paginate(20)->withQueryString();

        return view('admin.anti-abuse.disputes.index', [
            'disputes' => $disputes,
            'disputeTypes' => ServiceBookingDispute::DISPUTE_TYPES,
            'statuses' => ServiceBookingDispute::STATUSES,
            'pageTitle' => 'จัดการข้อร้องเรียน',
        ]);
    }

    /**
     * รายละเอียดข้อร้องเรียน
     */
    public function showDispute(ServiceBookingDispute $dispute)
    {
        $dispute->load([
            'booking.service',
            'booking.user',
            'booking.provider',
            'reporterUser',
            'reporterProvider',
            'accusedUser',
            'accusedProvider',
            'handler',
        ]);

        // ดึงประวัติตำแหน่ง
        $locationHistory = [];
        if ($dispute->booking) {
            $locationHistory = $this->antiAbuseService->getLocationHistory($dispute->booking);
        }

        // ดึง Trust Score ของทั้งสองฝ่าย
        $reporterTrustScore = null;
        $accusedTrustScore = null;

        if ($dispute->reporter_type === 'user' && $dispute->reporterUser) {
            $reporterTrustScore = UserTrustScore::getOrCreateForUser($dispute->reporterUser);
        }

        if ($dispute->accused_type === 'user' && $dispute->accusedUser) {
            $accusedTrustScore = UserTrustScore::getOrCreateForUser($dispute->accusedUser);
        } elseif ($dispute->accused_type === 'provider' && $dispute->accusedProvider) {
            $accusedTrustScore = UserTrustScore::getOrCreateForProvider($dispute->accusedProvider);
        }

        return view('admin.anti-abuse.disputes.show', [
            'dispute' => $dispute,
            'locationHistory' => $locationHistory,
            'reporterTrustScore' => $reporterTrustScore,
            'accusedTrustScore' => $accusedTrustScore,
            'jobPayment' => $dispute->booking ? $this->jobPayments->of($dispute->booking) : null,
            'pageTitle' => 'ข้อร้องเรียน #'.$dispute->dispute_number,
        ]);
    }

    /**
     * ทำงานกับข้อร้องเรียนที่ยังเปิดอยู่เท่านั้น
     *
     * ล็อกแถวไว้จนจบ กันกดสองครั้งหรือแอดมินสองคนตัดสินพร้อมกันแล้วได้ค่าปรับซ้ำ
     */
    private function whileDisputeOpen(ServiceBookingDispute $dispute, callable $work): bool
    {
        return DB::transaction(function () use ($dispute, $work) {
            $locked = ServiceBookingDispute::whereKey($dispute->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isOpen()) {
                return false;
            }

            $work($locked);

            return true;
        });
    }

    /**
     * เปลี่ยนสถานะระหว่างสอบสวน
     *
     * ไม่แตะยอดเงินและไม่ปิดเคส การตัดสินต้องผ่าน resolveDispute เท่านั้น
     */
    public function updateDisputeStatus(Request $request, ServiceBookingDispute $dispute)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,investigating,awaiting_response',
        ]);

        $updated = $this->whileDisputeOpen($dispute, function (ServiceBookingDispute $locked) use ($validated) {
            $locked->update([
                'status' => $validated['status'],
                'handled_by' => auth()->id(),
            ]);
        });

        return redirect()
            ->route('admin.anti-abuse.disputes.show', $dispute)
            ->with($updated ? 'success' : 'error', $updated ? 'อัพเดทสถานะเรียบร้อยแล้ว' : 'ข้อร้องเรียนนี้ถูกตัดสินไปแล้ว');
    }

    /**
     * ตัดสินข้อร้องเรียน (Resolve)
     */
    public function resolveDispute(Request $request, ServiceBookingDispute $dispute)
    {
        $validated = $request->validate([
            'resolution' => 'required|in:favor_reporter,favor_accused,mutual,dismissed',
            'resolution_notes' => 'required|string|max:2000',
            'refund_amount' => 'nullable|numeric|min:0',
            'penalty_amount' => 'nullable|numeric|min:0',
            'resulted_in_ban' => 'nullable|boolean',
        ], [
            'resolution.required' => 'กรุณาเลือกผลการตัดสิน',
            'resolution_notes.required' => 'กรุณาบันทึกเหตุผลการตัดสิน',
        ]);

        $statusMap = [
            'favor_reporter' => 'resolved_favor_reporter',
            'favor_accused' => 'resolved_favor_accused',
            'mutual' => 'resolved_mutual',
            'dismissed' => 'dismissed',
        ];

        // ค่าปรับและการแบนเกิดจริงเฉพาะเมื่อผู้ถูกร้องแพ้ ผลอื่นจึงบันทึกเป็น 0 ให้ตรงกับที่เกิดขึ้น
        if ($validated['resolution'] !== 'favor_reporter') {
            $validated['penalty_amount'] = 0;
            $validated['resulted_in_ban'] = false;
        }

        // ลูกค้าชนะและค่างานยังพักอยู่ → ต้องบอกว่าคืนเท่าไร ไม่งั้นเงินจะไปถึงคนรับงานเต็มจำนวนโดยไม่ตั้งใจ
        $payment = $dispute->booking ? $this->jobPayments->of($dispute->booking) : null;
        if ($payment?->isOpen() && $dispute->reporter_type === 'user' && $validated['resolution'] === 'favor_reporter' && (float) ($validated['refund_amount'] ?? 0) <= 0) {
            throw ValidationException::withMessages(['refund_amount' => 'ค่างาน '.JobPayments::baht($payment->amount).' ยังพักอยู่ในระบบ กรุณาใส่ยอดที่จะคืนลูกค้า']);
        }

        $resolved = $this->whileDisputeOpen($dispute, function (ServiceBookingDispute $locked) use ($validated, $statusMap) {
            $locked->update([
                'status' => $statusMap[$validated['resolution']],
                'resolution_notes' => $validated['resolution_notes'],
                'refund_amount' => $validated['refund_amount'] ?? 0,
                'penalty_amount' => $validated['penalty_amount'] ?? 0,
                'resulted_in_ban' => $validated['resulted_in_ban'] ?? false,
                'handled_by' => auth()->id(),
                'resolved_at' => now(),
            ]);

            // ค่างานที่พักไว้เดินตามผลทันที (คืนลูกค้าตามยอดที่ใส่ ที่เหลือหัก GP แล้วจ่ายคนรับงาน)
            try {
                $refund = in_array($validated['resolution'], ['favor_reporter', 'mutual'], true) ? (float) ($validated['refund_amount'] ?? 0) : 0.0;
                $this->jobPayments->applyDecision($locked, $refund);
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['refund_amount' => $e->getMessage()]);
            }

            // จัดการผลการตัดสิน
            if (in_array($validated['resolution'], ['favor_reporter', 'favor_accused'])) {
                $this->handleDisputeResolution($locked, array_merge($validated, [
                    'status' => $statusMap[$validated['resolution']],
                ]));
            }
        });

        return redirect()
            ->route('admin.anti-abuse.disputes.show', $dispute)
            ->with($resolved ? 'success' : 'error', $resolved ? 'ตัดสินข้อร้องเรียนเรียบร้อยแล้ว' : 'ข้อร้องเรียนนี้ถูกตัดสินไปแล้ว');
    }

    /**
     * จัดการผลการตัดสินข้อร้องเรียน
     */
    protected function handleDisputeResolution(ServiceBookingDispute $dispute, array $data): void
    {
        // ถ้าตัดสินให้ผู้ร้อง = ผู้ถูกร้องแพ้
        if ($data['status'] === 'resolved_favor_reporter') {
            if ($dispute->accused_type === 'user' && $dispute->accusedUser) {
                $trustScore = UserTrustScore::getOrCreateForUser($dispute->accusedUser);
                $trustScore->penalizeForDisputeLost();

                if ($data['resulted_in_ban'] ?? false) {
                    $trustScore->ban('แพ้ข้อร้องเรียน #'.$dispute->dispute_number);
                }
            } elseif ($dispute->accused_type === 'provider' && $dispute->accusedProvider) {
                $trustScore = UserTrustScore::getOrCreateForProvider($dispute->accusedProvider);
                $trustScore->penalizeForDisputeLost();

                if ($data['resulted_in_ban'] ?? false) {
                    $trustScore->ban('แพ้ข้อร้องเรียน #'.$dispute->dispute_number);
                }
            }

            // สร้าง Penalty ถ้ามี
            if (($data['penalty_amount'] ?? 0) > 0) {
                ServiceBookingPenalty::create([
                    'service_booking_id' => $dispute->service_booking_id,
                    'user_id' => $dispute->accused_type === 'user' ? $dispute->accused_user_id : null,
                    'provider_id' => $dispute->accused_type === 'provider' ? $dispute->accused_provider_id : null,
                    'penalized_type' => $dispute->accused_type,
                    'penalty_type' => 'dispute_lost',
                    'penalty_amount' => $data['penalty_amount'],
                    'trust_score_deduction' => 15,
                    'status' => 'pending',
                    'reason' => 'แพ้ข้อร้องเรียน #'.$dispute->dispute_number,
                ]);
            }
        }
    }

    // ============================================
    // Trust Scores Management
    // ============================================

    /**
     * รายการ Trust Scores ทั้งหมด
     */
    public function trustScores(Request $request)
    {
        $query = UserTrustScore::with(['user', 'provider']);

        // กรองตามประเภท
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->entity_type);
        }

        // กรองตามระดับ
        if ($request->filled('trust_level')) {
            $query->where('trust_level', $request->trust_level);
        }

        // กรองคะแนนต่ำ
        if ($request->boolean('low_score')) {
            $query->where('trust_score', '<', 60);
        }

        // กรองตามช่วงคะแนน (ตัวเลือกในหน้า)
        match ($request->input('score_range')) {
            'high' => $query->where('trust_score', '>=', 80),
            'medium' => $query->where('trust_score', '>=', 50)->where('trust_score', '<', 80),
            'low' => $query->where('trust_score', '<', 50),
            default => null,
        };

        // ค้นหา
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', function ($q2) use ($search) {
                    $q2->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('provider', function ($q2) use ($search) {
                    $q2->where('display_name', 'like', "%{$search}%");
                });
            });
        }

        $trustScores = $query->orderBy('trust_score', 'asc')->paginate(20)->withQueryString();

        return view('admin.anti-abuse.trust-scores.index', [
            'trustScores' => $trustScores,
            'trustLevels' => UserTrustScore::TRUST_LEVELS,
            // นับทุกรายการ ไม่ใช่เฉพาะหน้าที่แสดง
            'levelCounts' => UserTrustScore::selectRaw('trust_level, COUNT(*) as total')->groupBy('trust_level')->pluck('total', 'trust_level'),
            'pageTitle' => 'จัดการคะแนนความน่าเชื่อถือ',
        ]);
    }

    /**
     * รายละเอียด Trust Score
     */
    public function showTrustScore(UserTrustScore $trustScore)
    {
        $trustScore->load(['user', 'provider']);

        // ดึงประวัติ Penalties
        $penalties = ServiceBookingPenalty::where(function ($q) use ($trustScore) {
            if ($trustScore->entity_type === 'user') {
                $q->where('user_id', $trustScore->user_id);
            } else {
                $q->where('provider_id', $trustScore->provider_id);
            }
        })->latest()->limit(20)->get();

        // ดึงประวัติ Disputes
        $disputes = ServiceBookingDispute::where(function ($q) use ($trustScore) {
            if ($trustScore->entity_type === 'user') {
                $q->where('accused_user_id', $trustScore->user_id)
                    ->orWhere('reporter_user_id', $trustScore->user_id);
            } else {
                $q->where('accused_provider_id', $trustScore->provider_id)
                    ->orWhere('reporter_provider_id', $trustScore->provider_id);
            }
        })->latest()->limit(20)->get();

        // ดึงประวัติ Bookings
        $bookings = ServiceBooking::where(function ($q) use ($trustScore) {
            if ($trustScore->entity_type === 'user') {
                $q->where('user_id', $trustScore->user_id);
            } else {
                $q->where('provider_id', $trustScore->provider_id);
            }
        })->with(['service', 'user', 'provider'])->latest()->limit(20)->get();

        return view('admin.anti-abuse.trust-scores.show', [
            'trustScore' => $trustScore,
            'penalties' => $penalties,
            'disputes' => $disputes,
            'bookings' => $bookings,
            'pageTitle' => 'Trust Score: '.($trustScore->user?->name ?? $trustScore->provider?->display_name),
        ]);
    }

    /**
     * ปรับคะแนน Trust Score
     *
     * ปรับที่คะแนนย่อย แล้วให้คะแนนรวมคำนวณใหม่จากน้ำหนัก (ปรับคะแนนรวมตรง ๆ จะถูกคำนวณทับ)
     */
    public function adjustTrustScore(Request $request, UserTrustScore $trustScore)
    {
        $validated = $request->validate([
            'category' => 'required|in:'.implode(',', array_keys(UserTrustScore::SCORE_WEIGHTS)),
            'adjustment_type' => 'required|in:add,subtract,set',
            'amount' => 'required|numeric|between:0,100',
            'reason' => 'required|string|max:500',
        ]);

        $field = $validated['category'];
        $current = (float) ($trustScore->$field ?? 100);
        $amount = (float) $validated['amount'];

        $new = match ($validated['adjustment_type']) {
            'add' => $current + $amount,
            'subtract' => $current - $amount,
            'set' => $amount,
        };

        $trustScore->$field = max(0, min(100, $new));
        $trustScore->recalculateTrustScore();

        // บันทึก Log
        activity()
            ->performedOn($trustScore)
            ->causedBy(auth()->user())
            ->withProperties([
                'action' => 'adjust_score',
                'category' => $field,
                'from' => $current,
                'to' => (float) $trustScore->$field,
                'reason' => $validated['reason'],
            ])
            ->log('admin_trust_score_action');

        return redirect()
            ->route('admin.anti-abuse.trust-scores.show', $trustScore)
            ->with('success', 'ปรับคะแนนเรียบร้อยแล้ว');
    }

    /**
     * ระงับการใช้งานชั่วคราว
     */
    public function suspendUser(Request $request, UserTrustScore $trustScore)
    {
        $validated = $request->validate([
            'days' => 'required|integer|min:1|max:365',
            'reason' => 'required|string|max:500',
        ]);

        $trustScore->suspend($validated['days'], $validated['reason']);

        // บันทึก Log
        activity()
            ->performedOn($trustScore)
            ->causedBy(auth()->user())
            ->withProperties(['action' => 'suspend', 'days' => $validated['days'], 'reason' => $validated['reason']])
            ->log('admin_trust_score_suspend');

        return redirect()
            ->route('admin.anti-abuse.trust-scores')
            ->with('success', 'ระงับการใช้งาน '.$validated['days'].' วัน เรียบร้อยแล้ว');
    }

    /**
     * แบนผู้ใช้ถาวร
     */
    public function banUser(Request $request, UserTrustScore $trustScore)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $trustScore->ban($validated['reason']);

        // บันทึก Log
        activity()
            ->performedOn($trustScore)
            ->causedBy(auth()->user())
            ->withProperties(['action' => 'ban', 'reason' => $validated['reason']])
            ->log('admin_trust_score_ban');

        return redirect()
            ->route('admin.anti-abuse.trust-scores')
            ->with('success', 'แบนเรียบร้อยแล้ว');
    }

    /**
     * ปลดแบนผู้ใช้
     */
    public function unbanUser(UserTrustScore $trustScore)
    {
        $trustScore->unban();

        // บันทึก Log
        activity()
            ->performedOn($trustScore)
            ->causedBy(auth()->user())
            ->withProperties(['action' => 'unban'])
            ->log('admin_trust_score_unban');

        return redirect()
            ->route('admin.anti-abuse.trust-scores')
            ->with('success', 'ปลดแบนเรียบร้อยแล้ว');
    }

    // ============================================
    // Penalties Management
    // ============================================

    /**
     * รายการ Penalties ทั้งหมด
     */
    public function penalties(Request $request)
    {
        $query = ServiceBookingPenalty::with(['booking', 'user', 'provider']);

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // กรองตามประเภท
        if ($request->filled('penalty_type')) {
            $query->where('penalty_type', $request->penalty_type);
        }

        // กรองตามประเภทผู้ถูกปรับ
        if ($request->filled('penalized_type')) {
            $query->where('penalized_type', $request->penalized_type);
        }

        // กรองตั้งแต่วันที่
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }

        $penalties = $query->latest()->paginate(20)->withQueryString();

        // สรุปยอดรวม
        $summary = [
            'total_pending' => ServiceBookingPenalty::where('status', 'pending')->sum('penalty_amount'),
            'total_charged' => ServiceBookingPenalty::where('status', 'charged')->sum('penalty_amount'),
            'total_waived' => ServiceBookingPenalty::where('status', 'waived')->sum('penalty_amount'),
        ];

        return view('admin.anti-abuse.penalties.index', [
            'penalties' => $penalties,
            'penaltyTypes' => ServiceBookingPenalty::PENALTY_TYPES,
            'summary' => $summary,
            'statusCounts' => ServiceBookingPenalty::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'totalAmount' => ServiceBookingPenalty::sum('penalty_amount'),
            'pageTitle' => 'จัดการค่าปรับ',
        ]);
    }

    /**
     * หักค่าปรับจากกระเป๋าเงินของผู้ถูกปรับ
     */
    public function chargePenalty(ServiceBookingPenalty $penalty)
    {
        try {
            $this->antiAbuseService->chargePenalty($penalty);
        } catch (\DomainException $e) {
            return redirect()
                ->route('admin.anti-abuse.penalties')
                ->with('error', AdminErrorText::from($e));
        } catch (\Exception $e) {
            Log::error('Failed to charge penalty', [
                'penalty_id' => $penalty->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('admin.anti-abuse.penalties')
                ->with('error', 'หักค่าปรับไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        // บันทึก Log
        activity()
            ->performedOn($penalty)
            ->causedBy(auth()->user())
            ->withProperties(['action' => 'charge', 'amount' => $penalty->penalty_amount])
            ->log('admin_penalty_charge');

        return redirect()
            ->route('admin.anti-abuse.penalties')
            ->with('success', 'หักค่าปรับ ฿'.number_format($penalty->penalty_amount, 2).' จากกระเป๋าเงินเรียบร้อยแล้ว');
    }

    /**
     * ยกเว้นค่าปรับ
     */
    public function waivePenalty(Request $request, ServiceBookingPenalty $penalty)
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        if ($penalty->status !== 'pending') {
            return redirect()
                ->route('admin.anti-abuse.penalties')
                ->with('error', 'ค่าปรับนี้ไม่สามารถยกเว้นได้ (สถานะ: '.$penalty->status.')');
        }

        $penalty->waive($validated['reason']);

        // บันทึก Log
        activity()
            ->performedOn($penalty)
            ->causedBy(auth()->user())
            ->withProperties(['action' => 'waive', 'reason' => $validated['reason'], 'amount' => $penalty->penalty_amount])
            ->log('admin_penalty_waive');

        return redirect()
            ->route('admin.anti-abuse.penalties')
            ->with('success', 'ยกเว้นค่าปรับเรียบร้อยแล้ว');
    }

    // ============================================
    // Location History
    // ============================================

    /**
     * ดูประวัติตำแหน่ง GPS
     */
    public function locationHistory(Request $request)
    {
        $locationLogs = collect();

        // ค้นหาตาม Booking ID
        if ($request->filled('booking_id')) {
            $locationLogs = ServiceBookingLocationLog::where('service_booking_id', $request->booking_id)
                ->orderBy('recorded_at', 'asc')
                ->get();
        }
        // ค้นหาตาม User ID
        elseif ($request->filled('user_id')) {
            $locationLogs = ServiceBookingLocationLog::where('user_id', $request->user_id)
                ->when($request->filled('date'), function ($q) use ($request) {
                    $q->whereDate('recorded_at', $request->date);
                })
                ->orderBy('recorded_at', 'asc')
                ->limit(500)
                ->get();
        }
        // ค้นหาตาม Provider ID
        elseif ($request->filled('provider_id')) {
            $locationLogs = ServiceBookingLocationLog::where('provider_id', $request->provider_id)
                ->when($request->filled('date'), function ($q) use ($request) {
                    $q->whereDate('recorded_at', $request->date);
                })
                ->orderBy('recorded_at', 'asc')
                ->limit(500)
                ->get();
        }

        $this->markSuspectedSpoofing($locationLogs);

        // กรองเฉพาะที่สงสัย Spoofing
        if ($request->boolean('show_suspected')) {
            $locationLogs = $locationLogs->filter(fn ($log) => $log->suspected_spoofing)->values();
        }

        return view('admin.anti-abuse.location-history', [
            'locationLogs' => $locationLogs,
            'pageTitle' => 'ประวัติตำแหน่ง GPS',
        ]);
    }

    /**
     * ติดธง "สงสัยปลอม GPS" ในหน่วยความจำ
     *
     * ใช้เกณฑ์เดียวกับ ServiceBookingLocationLog::detectSpoofing() แต่เทียบจุดก่อนหน้าจากชุดที่โหลดมาแล้ว
     * จะได้ไม่ยิง query ทีละจุด
     */
    private function markSuspectedSpoofing($logs): void
    {
        $previous = [];

        foreach ($logs as $log) {
            $key = $log->service_booking_id.'|'.$log->actor_type;
            $suspected = ($log->speed && $log->speed > 200) || ($log->accuracy && $log->accuracy < 1);

            if (! $suspected && isset($previous[$key]) && $log->recorded_at && $previous[$key]->recorded_at) {
                $seconds = abs($log->recorded_at->diffInSeconds($previous[$key]->recorded_at));
                if ($seconds > 0) {
                    $a = sin(deg2rad($log->latitude - $previous[$key]->latitude) / 2) ** 2
                        + cos(deg2rad($previous[$key]->latitude)) * cos(deg2rad($log->latitude))
                        * sin(deg2rad($log->longitude - $previous[$key]->longitude) / 2) ** 2;
                    $km = 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
                    $suspected = ($km / $seconds) * 3600 > 300;
                }
            }

            $log->setAttribute('suspected_spoofing', (bool) $suspected);
            $previous[$key] = $log;
        }
    }

    /**
     * ดูประวัติตำแหน่งของ Booking เฉพาะ (deprecated - use locationHistory with request params)
     */
    public function locationHistoryForBooking(ServiceBooking $booking)
    {
        $booking->load(['service', 'user', 'provider']);

        $history = $this->antiAbuseService->getLocationHistory($booking);

        // ดึง logs ทั้งหมด
        $logs = ServiceBookingLocationLog::where('service_booking_id', $booking->id)
            ->orderBy('recorded_at', 'asc')
            ->get();

        return view('admin.anti-abuse.location-history', [
            'booking' => $booking,
            'history' => $history,
            'logs' => $logs,
            'pageTitle' => 'ประวัติตำแหน่ง #'.$booking->booking_number,
        ]);
    }

    // ============================================
    // User Blocks Management
    // ============================================

    /**
     * รายการ Blocks ทั้งหมด
     */
    public function blocks(Request $request)
    {
        $query = UserBlock::with(['blockerUser', 'blockerProvider', 'blockedUser', 'blockedProvider']);

        // กรองตามประเภท
        if ($request->filled('block_type')) {
            $query->where('block_type', $request->block_type);
        }

        // กรองตามฝั่งผู้ Block
        if ($request->filled('blocker_type')) {
            $query->where('blocker_type', $request->blocker_type);
        }

        // กรองสถานะ (active_only = ลิงก์แบบเดิม)
        if ($request->boolean('active_only') || $request->input('status') === 'active') {
            $query->active();
        } elseif ($request->input('status') === 'expired') {
            $query->whereNotNull('expires_at')->where('expires_at', '<=', now());
        }

        $blocks = $query->latest()->paginate(20)->withQueryString();

        return view('admin.anti-abuse.blocks.index', [
            'blocks' => $blocks,
            'blockTypes' => UserBlock::BLOCK_TYPES,
            'typeCounts' => UserBlock::selectRaw('block_type, COUNT(*) as total')->groupBy('block_type')->pluck('total', 'block_type'),
            'pageTitle' => 'จัดการการ Block',
        ]);
    }

    /**
     * ยกเลิก Block
     */
    public function removeBlock(UserBlock $block)
    {
        $block->delete();

        return redirect()
            ->route('admin.anti-abuse.blocks')
            ->with('success', 'ยกเลิก Block เรียบร้อยแล้ว');
    }

    /**
     * สร้าง Block ใหม่ (Admin)
     */
    public function createBlock(Request $request)
    {
        $validated = $request->validate([
            'blocked_type' => 'required|in:user,provider',
            'blocked_user_id' => 'required_if:blocked_type,user|nullable|exists:users,id',
            'blocked_provider_id' => 'required_if:blocked_type,provider|nullable|exists:service_providers,id',
            'block_type' => 'required|in:safety,system_auto,admin',
            'reason' => 'required|string|max:500',
            'expires_days' => 'nullable|integer|min:1|max:365',
        ]);

        $expiresAt = $validated['expires_days']
            ? now()->addDays($validated['expires_days'])
            : null;

        UserBlock::create([
            'blocker_type' => 'admin',
            'blocker_user_id' => auth()->id(),
            'blocked_type' => $validated['blocked_type'],
            'blocked_user_id' => $validated['blocked_user_id'] ?? null,
            'blocked_provider_id' => $validated['blocked_provider_id'] ?? null,
            'block_type' => $validated['block_type'],
            'reason' => $validated['reason'],
            'expires_at' => $expiresAt,
        ]);

        return redirect()
            ->route('admin.anti-abuse.blocks')
            ->with('success', 'สร้าง Block เรียบร้อยแล้ว');
    }
}
