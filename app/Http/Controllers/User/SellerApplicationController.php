<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\ClassroomCourse;
use App\Models\User;
use App\Services\Classroom\TrainingGate;
use App\Services\Seller\SellerApplicationService;
use App\Support\Seller\SellerAgreement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * 🏪 สมัครเปิดร้านค้า สำหรับสมาชิกทั่วไป (audit SELLER-07)
 *
 * เดิมทุกหน้า /seller/* (รวม onboarding) ต้องมี role seller อยู่ก่อน แต่ไม่มีทางไหนให้ได้ role นี้
 * นอกจากแอดมินแก้มือ → ตอนนี้:
 *   1. สมาชิกกรอกคำขอที่ /user/seller-apply → สร้าง VendorStore status=pending, is_active=false
 *   2. แอดมินอนุมัติที่ /admin/seller-applications → ร้าน active + ผู้ใช้กลายเป็น role seller
 *   3. ผู้ขายเข้า /seller/onboarding ต่อ (KYC → เลือกแพ็กเกจ/ใช้แพ็กเกจฟรี)
 *
 * คำขอที่ถูกปฏิเสธ = ร้าน status=closed + suspension_reason เก็บเหตุผล → แก้ไขแล้วยื่นใหม่ได้
 *
 * (2026-09-26) ตรรกะย้ายไป SellerApplicationService — แอป (/api/v1/seller/application) ใช้ชุดเดียวกัน
 */
class SellerApplicationController extends Controller
{
    /**
     * role ที่สมัครเปิดร้านเองได้ (คงชื่อเดิมไว้ให้โค้ดที่อ้างถึง — ค่าจริงอยู่ที่ service)
     */
    public const APPLICABLE_ROLES = SellerApplicationService::APPLICABLE_ROLES;

    public function __construct(private readonly SellerApplicationService $applications) {}

    /**
     * หน้าแบบฟอร์ม/สถานะคำขอเปิดร้าน
     *
     * GET /user/seller-apply  (route: user.seller-apply.index)
     */
    public function index()
    {
        /** @var User $user */
        $user = Auth::user();
        $store = $this->applications->latestStore($user);
        $training = app(TrainingGate::class);

        return view('user.seller-apply.index', [
            'user' => $user,
            'store' => $store,
            'state' => $this->applications->stateFor($user, $store),
            'kycApproved' => $user->kyc_status === 'approved',
            // 🎓 ร้านที่ยื่นแล้วแต่ยังติดด่านสอบ / คอร์สที่จะต้องเรียน (บอกตั้งแต่ก่อนยื่น)
            'mustStudy' => $store !== null && $training->blocks($store, ClassroomCourse::ROLE_SELLER),
            'requiredCourse' => $training->requirementFor($user, ClassroomCourse::ROLE_SELLER),
            'autoApprove' => $this->applications->autoApproveEnabled(),
            // 📜 ยื่นคำขอไว้แล้วแต่ยังไม่เคยกดยอมรับข้อตกลงฉบับนี้ (ยื่นจากแอป / ยื่นก่อนมีข้อตกลง / ข้อตกลงมีฉบับใหม่)
            'mustAcceptTerms' => $store !== null && $store->status !== 'closed' && ! SellerAgreement::acceptedBy($store),
        ]);
    }

    /**
     * ยอมรับข้อตกลงผู้ขายฉบับปัจจุบัน (ร้านที่ยื่นคำขอไว้แล้ว)
     *
     * POST /user/seller-apply/accept-terms  (route: user.seller-apply.accept-terms)
     */
    public function acceptTerms(Request $request)
    {
        $request->validate(
            ['accept_terms' => ['accepted'], 'seller_terms_version' => ['required', 'in:'.SellerAgreement::VERSION]],
            $this->applications->messages() + ['seller_terms_version.required' => 'กรุณาเปิดอ่านข้อตกลงผู้ขายอีกครั้ง']
        );

        $store = $this->applications->latestStore(Auth::user());
        if ($store === null) {
            return redirect()->route('user.seller-apply.index');
        }

        SellerAgreement::recordAcceptance($store);

        return redirect()->route('user.seller-apply.index')->with('success', 'บันทึกการยอมรับข้อตกลงผู้ขายแล้ว');
    }

    /**
     * ยื่นคำขอเปิดร้าน (หรือยื่นใหม่หลังถูกปฏิเสธ)
     *
     * POST /user/seller-apply  (route: user.seller-apply.store)
     */
    public function store(Request $request)
    {
        /** @var User $user */
        $user = Auth::user();

        $validated = $request->validate($this->applications->rules(), $this->applications->messages());

        try {
            $result = $this->applications->submit($user, $validated);
        } catch (\Throwable $e) {
            Log::error('Seller application submit failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'ส่งคำขอไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        if (! $result['ok']) {
            return redirect()->route('user.seller-apply.index')
                ->with('info', $this->applications->stateMessage($result['state']));
        }

        // อนุมัติทันที (โหมดอัตโนมัติ หรือผ่าน KYC แล้ว) — คนที่ยังไม่ผ่าน KYC ต้องยืนยันตัวตนก่อนลงสินค้า
        if (! empty($result['auto_approved'])) {
            return redirect()->route('user.seller-apply.index')
                ->with('success', ! empty($result['kyc_approved'])
                    ? 'เปิดร้านเรียบร้อยแล้ว 🎉 เริ่มลงสินค้าได้เลย'
                    : 'เปิดร้านเรียบร้อยแล้ว 🎉 ยืนยันตัวตน (KYC) แล้วเริ่มลงสินค้าได้เลย');
        }

        // 🎓 ยังสอบไม่ผ่าน = บอกให้ไปสอบ ไม่ใช่ให้รอทีมงานเฉย ๆ (ข้อความเดียวกับแอป)
        $training = app(TrainingGate::class);
        if ($training->blocks($result['store'], ClassroomCourse::ROLE_SELLER)) {
            return redirect()->route('user.seller-apply.index')
                ->with('success', 'ส่งคำขอเปิดร้านเรียบร้อย '.$training->message(ClassroomCourse::ROLE_SELLER));
        }

        return redirect()->route('user.seller-apply.index')
            ->with('success', $result['resubmitted']
                ? 'ส่งคำขอเปิดร้านใหม่เรียบร้อย ทีมงานจะตรวจสอบโดยเร็ว'
                : 'ส่งคำขอเปิดร้านเรียบร้อย ทีมงานจะตรวจสอบและแจ้งผลทางการแจ้งเตือน');
    }
}
