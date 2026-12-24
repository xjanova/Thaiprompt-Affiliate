<?php

namespace App\Http\Controllers;

use App\Models\FortuneReferral;
use App\Models\FortuneTellingSetting;
use App\Models\MlmGlobalSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * FortuneReferralController
 *
 * จัดการ landing page สำหรับลิงก์เชิญเพื่อนดูดวง
 * เมื่อเพื่อนกดลิงก์ → แสดงปุ่ม LINE deep link (จับคู่ 100% ผ่าน token)
 */
class FortuneReferralController extends Controller
{
    /**
     * Landing page — เมื่อเพื่อนกดลิงก์เชิญ
     *
     * แสดง:
     * - ปุ่ม LINE deep link (เปิดแชท OA พร้อม ref_{token})
     * - QR code + รหัสอ้างอิงสำหรับ browser (fallback)
     */
    /**
     * สร้างข้อมูลคอมมิชชั่นสำหรับแสดงในหน้า landing
     */
    private function buildCommissionInfo(?FortuneTellingSetting $settings, ?MlmGlobalSetting $mlmSettings): array
    {
        $info = [
            'enabled' => false,
            'level1' => null,
            'level2' => null,
            'level1_display' => '',
            'level2_display' => '',
            'has_level2' => false,
            'example_price' => null,
        ];

        if (! $settings || ! ($settings->fortune_affiliate_enabled ?? false)) {
            return $info;
        }

        $info['enabled'] = true;
        $examplePrice = $settings->fortuneExampleBillPrice();

        // 💰 แผนอัตราเดียว: บาทคงที่ต่อบิลที่ถึงขั้นต่ำ
        if ($settings->isFortuneFlatPlanEnabled()) {
            $level2 = $settings->getFortuneLevel2Amount($examplePrice);

            return array_merge($info, [
                'level1' => $settings->getFortuneLevel1Amount($examplePrice),
                'level1_display' => $settings->fortuneLevel1Text().' บาท',
                'level2' => $level2,
                'level2_display' => number_format($level2, 0).' บาท',
                'has_level2' => $level2 > 0,
                'example_price' => $examplePrice,
            ]);
        }

        // Level 1 commission
        $l1Type = $settings->fortune_level1_commission_type ?? 'fixed';
        $l1Amount = $settings->fortune_level1_commission_amount ?? 0;
        if ($l1Type === 'percent') {
            $info['level1_display'] = $settings->fortunePercentText(1).' ของค่าดูดวง';
            $info['example_price'] = $examplePrice;
        } else {
            $info['level1_display'] = number_format($l1Amount, 0).' บาท';
        }
        // จำนวนบาทต่อครั้งสำหรับตัวอย่าง — อัตรา % คิดจากราคาดูพื้นดวง (เดิมเอาเลข % ไปคูณเป็นบาท)
        $info['level1'] = $settings->getFortuneLevel1Amount($examplePrice);

        // Level 2 commission
        if ($settings->fortune_level2_enabled ?? false) {
            $l2Type = $settings->fortune_level2_commission_type ?? 'fixed';
            $l2Amount = $settings->fortune_level2_commission_amount ?? 0;
            if ($l2Type === 'percent') {
                $info['level2_display'] = $settings->fortunePercentText(2).' ของค่าดูดวง';
            } else {
                $info['level2_display'] = number_format($l2Amount, 0).' บาท';
            }
            $info['level2'] = $settings->getFortuneLevel2Amount($examplePrice);
            $info['has_level2'] = true;
        }

        return $info;
    }

    public function landing(Request $request, string $token)
    {
        // หา referral จาก token
        $referral = FortuneReferral::where('referral_token', $token)->first();

        $errorData = [
            'error' => null,
            'referral' => null,
            'referrerName' => null,
            'lineDeepLink' => null,
            'lineAddFriendUrl' => null,
            'referralCode' => null,
            'expiresAt' => null,
            'commissionInfo' => ['enabled' => false],
        ];

        if (! $referral) {
            $errorData['error'] = 'ลิงก์ไม่ถูกต้อง';

            return view('fortune.invite-landing', $errorData);
        }

        // 🔗 (2026-12-24) ลิงก์ไม่หมดอายุและใช้ได้หลายคน — ไม่ตรวจสถานะ/วันหมดอายุของแถวแล้ว

        // ดึงข้อมูลคนเชิญ
        $referrerName = $referral->referrerUser?->name ?? 'เพื่อนของคุณ';

        // ดึง LINE OA settings
        $settings = FortuneTellingSetting::getSettings();
        $basicId = $settings->line_bot_basic_id;

        // สร้าง LINE deep link (จับคู่ 100%)
        $lineDeepLink = null;
        $lineAddFriendUrl = null;

        if ($basicId) {
            if (! str_starts_with($basicId, '@')) {
                $basicId = '@'.$basicId;
            }

            // Deep link: เปิดแชท OA พร้อม pre-fill "ref_{token}"
            $lineDeepLink = $referral->generateDeepLink($basicId);

            // Fallback: ลิงก์เพิ่มเพื่อนปกติ (สำหรับ browser)
            $lineAddFriendUrl = 'https://line.me/R/ti/p/'.$basicId;
        }

        Log::info('Fortune Referral: เปิด landing page', [
            'referral_id' => $referral->id,
            'referrer_user_id' => $referral->referrer_user_id,
        ]);

        // ดึงข้อมูลแผนการตลาดสำหรับแสดงในหน้า landing
        $mlmSettings = MlmGlobalSetting::first();
        $commissionInfo = $this->buildCommissionInfo($settings, $mlmSettings);

        return view('fortune.invite-landing', [
            'error' => null,
            'referral' => $referral,
            'referrerName' => $referrerName,
            'lineDeepLink' => $lineDeepLink,
            'lineAddFriendUrl' => $lineAddFriendUrl,
            'referralCode' => 'ref_'.$referral->referral_token,
            'expiresAt' => null,
            'settings' => $settings,
            'commissionInfo' => $commissionInfo,
        ]);
    }
}
