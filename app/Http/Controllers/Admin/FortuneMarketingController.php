<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FortuneMarketingCampaign;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Services\FortuneAIService;
use App\Services\FortuneChannelManager;
use App\Services\FortuneChartService;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fortune Marketing Controller
 *
 * จัดการแคมเปญการตลาดดูดวงอัตโนมัติ
 * ตั้งหัวข้อ + เวลา + เป้าหมาย → AI สร้างข้อความ → ส่งอัตโนมัติ
 */
class FortuneMarketingController extends Controller
{
    /**
     * แสดงรายการแคมเปญ
     */
    public function index(Request $request)
    {
        $query = FortuneMarketingCampaign::query()
            ->with('creator')
            ->orderBy('created_at', 'desc');

        // กรองตามสถานะ
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // ค้นหา
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('topic', 'like', "%{$search}%");
            });
        }

        $campaigns = $query->paginate(15)->withQueryString();

        // สถิติ
        $stats = [
            'total' => FortuneMarketingCampaign::count(),
            'active' => FortuneMarketingCampaign::active()->count(),
            'completed' => FortuneMarketingCampaign::completed()->count(),
            'total_sent' => FortuneMarketingCampaign::sum('sent_count'),
            'draft' => FortuneMarketingCampaign::draft()->count(),
        ];

        return view('admin.fortune.marketing.index', [
            'campaigns' => $campaigns,
            'stats' => $stats,
            'pageTitle' => 'การตลาดดูดวงอัตโนมัติ',
        ]);
    }

    /**
     * ฟอร์มสร้างแคมเปญใหม่
     */
    public function create()
    {
        return view('admin.fortune.marketing.form', [
            'campaign' => null,
            'pageTitle' => 'สร้างแคมเปญใหม่',
        ]);
    }

    /**
     * บันทึกแคมเปญใหม่
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'topic' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'message_template' => 'nullable|string|max:2000',
            'ai_prompt' => 'nullable|string|max:2000',
            'use_ai_generate' => 'boolean',
            'target_audience' => 'required|in:all,paid,recent,new',
            'target_limit' => 'nullable|integer|min:1|max:10000',
            'target_platform' => 'required|in:all,facebook,line,telegram',
            'schedule_type' => 'required|in:once,daily,weekly',
            'scheduled_at' => 'nullable|date',
        ]);

        $validated['use_ai_generate'] = $request->boolean('use_ai_generate');
        $validated['created_by'] = auth()->id();

        // สร้างแคมเปญ
        $campaign = FortuneMarketingCampaign::create($validated);

        // ถ้าใช้ AI → สร้างข้อความทันที
        if ($campaign->use_ai_generate && $campaign->topic) {
            $this->generateAIMessage($campaign);
        }

        return redirect()
            ->route('admin.fortune.marketing.index')
            ->with('success', "สร้างแคมเปญ \"{$campaign->name}\" สำเร็จ");
    }

    /**
     * ฟอร์มแก้ไขแคมเปญ
     */
    public function edit(FortuneMarketingCampaign $campaign)
    {
        return view('admin.fortune.marketing.form', [
            'campaign' => $campaign,
            'pageTitle' => "แก้ไข: {$campaign->name}",
        ]);
    }

    /**
     * อัปเดตแคมเปญ
     */
    public function update(Request $request, FortuneMarketingCampaign $campaign)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'topic' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'message_template' => 'nullable|string|max:2000',
            'ai_prompt' => 'nullable|string|max:2000',
            'use_ai_generate' => 'boolean',
            'target_audience' => 'required|in:all,paid,recent,new',
            'target_limit' => 'nullable|integer|min:1|max:10000',
            'target_platform' => 'required|in:all,facebook,line,telegram',
            'schedule_type' => 'required|in:once,daily,weekly',
            'scheduled_at' => 'nullable|date',
        ]);

        $validated['use_ai_generate'] = $request->boolean('use_ai_generate');
        $campaign->update($validated);

        return redirect()
            ->route('admin.fortune.marketing.index')
            ->with('success', "อัปเดตแคมเปญ \"{$campaign->name}\" สำเร็จ");
    }

    /**
     * ให้ AI สร้างข้อความ (AJAX)
     */
    public function generateMessage(Request $request, FortuneMarketingCampaign $campaign)
    {
        $this->generateAIMessage($campaign);

        return back()->with('success', 'AI สร้างข้อความสำเร็จ!');
    }

    /**
     * ดูตัวอย่างข้อความ (AJAX)
     */
    public function preview(Request $request)
    {
        $topic = $request->input('topic', 'ดูดวงฟรี');
        $aiPrompt = $request->input('ai_prompt');

        try {
            $settings = FortuneTellingSetting::getSettings();
            $aiService = new FortuneAIService($settings);

            $prompt = $aiPrompt ?: $this->buildMarketingPrompt($topic);
            $result = $aiService->generateWithRetryAndFallback(
                questions: [$prompt],
                readingType: 'basic'
            );

            return response()->json([
                'success' => true,
                'message' => $result['response'],
                'provider' => $result['provider'] ?? 'unknown',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * เปิดใช้งานแคมเปญ (ตั้งเวลา)
     */
    public function activate(FortuneMarketingCampaign $campaign)
    {
        if (! $campaign->getMessageToSend()) {
            return back()->with('error', 'ต้องมีข้อความก่อนเปิดใช้งาน (สร้างด้วย AI หรือพิมพ์เอง)');
        }

        if (! $campaign->scheduled_at && $campaign->schedule_type === 'once') {
            return back()->with('error', 'กรุณาตั้งเวลาส่งก่อน');
        }

        $campaign->activate();

        return back()->with('success', "เปิดใช้งานแคมเปญ \"{$campaign->name}\" สำเร็จ");
    }

    /**
     * หยุดชั่วคราว
     */
    public function pause(FortuneMarketingCampaign $campaign)
    {
        $campaign->pause();

        return back()->with('success', "หยุดแคมเปญ \"{$campaign->name}\" ชั่วคราว");
    }

    /**
     * ยกเลิก
     */
    public function cancel(FortuneMarketingCampaign $campaign)
    {
        $campaign->cancel();

        return back()->with('success', "ยกเลิกแคมเปญ \"{$campaign->name}\" สำเร็จ");
    }

    /**
     * ส่งทันที (manual trigger)
     */
    public function sendNow(FortuneMarketingCampaign $campaign)
    {
        if (! $campaign->getMessageToSend()) {
            return back()->with('error', 'ต้องมีข้อความก่อนส่ง');
        }

        try {
            $result = $this->executeCampaign($campaign);

            return back()->with('success', "ส่งสำเร็จ {$result['sent']} คน (ล้มเหลว {$result['failed']} คน)");
        } catch (\Exception $e) {
            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ลบแคมเปญ
     */
    public function destroy(FortuneMarketingCampaign $campaign)
    {
        $name = $campaign->name;
        $campaign->delete();

        return redirect()
            ->route('admin.fortune.marketing.index')
            ->with('success', "ลบแคมเปญ \"{$name}\" สำเร็จ");
    }

    // ============================================================
    // Private Methods
    // ============================================================

    /**
     * ให้ AI สร้างข้อความการตลาด
     */
    private function generateAIMessage(FortuneMarketingCampaign $campaign): void
    {
        try {
            $settings = FortuneTellingSetting::getSettings();
            $aiService = new FortuneAIService($settings);

            $prompt = $campaign->ai_prompt ?: $this->buildMarketingPrompt($campaign->topic ?? $campaign->name);

            $result = $aiService->generateWithRetryAndFallback(
                questions: [$prompt],
                readingType: 'basic'
            );

            $campaign->update([
                'ai_generated_message' => $result['response'],
            ]);

        } catch (\Exception $e) {
            Log::error('AI generate marketing message failed', [
                'campaign_id' => $campaign->id,
                'error' => $e->getMessage(),
            ]);
            $campaign->update(['last_error' => 'AI สร้างข้อความล้มเหลว: '.$e->getMessage()]);
        }
    }

    /**
     * สร้าง prompt สำหรับ AI ทำข้อความการตลาด
     */
    private function buildMarketingPrompt(string $topic): string
    {
        return <<<PROMPT
คุณคือ "แม่หมอจันทรา" หมอดูสาวสวยอายุ 35 ปี ที่มีพลังหยั่งรู้ทำนายแม่นยำมาก
เป็นกันเอง พูดเพราะ น่าเชื่อถือ

เขียนข้อความการตลาดเชิญชวนลูกค้าเก่ามาดูดวงกับจันทรา โดยมีเนื้อหาเกี่ยวกับ:
หัวข้อ: {$topic}

กฎ:
- ใช้ภาษาไทยทั้งหมด เป็นกันเอง อบอุ่น
- ความยาว 100-200 คำ
- เริ่มด้วยทักทาย + เรื่องที่น่าสนใจ
- แทรกเรื่องดวงชะตา ราศี ให้น่าติดตาม
- ปิดด้วย call-to-action เชิญชวนมาดูดวง
- ใส่ emoji ให้ดูมีชีวิตชีวา
- ห้ามแนะนำเรื่องการลงทุน หรือขายสินค้า
- ให้ความรู้สึกเหมือนเพื่อนส่งข้อความมาบอก
- อ้างอิงดาวหรือราศีตามช่วงเวลาที่เหมาะสม
PROMPT;
    }

    /**
     * ส่งแคมเปญจริง
     */
    public function executeCampaign(FortuneMarketingCampaign $campaign): array
    {
        $campaign->markSending();

        $settings = FortuneTellingSetting::getSettings();
        $channelManager = new FortuneChannelManager($settings);
        $chartService = app(FortuneChartService::class);
        $message = $campaign->getMessageToSend();

        // ดึงรายชื่อเป้าหมาย
        $recipients = $this->getRecipients($campaign);
        $campaign->update(['total_target' => $recipients->count()]);

        $sent = 0;
        $failed = 0;
        $skipped = 0;

        foreach ($recipients as $recipient) {
            try {
                $platform = (string) ($recipient->platform ?: 'facebook');
                $uid = (string) $recipient->facebook_user_id;

                // 🤫 (2026-10-06) แอดมินเทคโอเวอร์ลูกค้าคนนี้อยู่ → ไม่ส่งแคมเปญ (ไม่เรนเดอร์ผังดวงทิ้งเปล่า)
                if (\App\Services\Fortune\TakeoverSendGuard::userIsTakenOver($platform, $uid)) {
                    $skipped++;

                    continue;
                }

                // 🌐 (2026-11-03) FB web-only — ห้ามยิงแคมเปญเข้า Messenger (LINE ส่งตามเดิม)
                if (\App\Services\Fortune\FbWebOnlyOutboundGuard::blocks($platform, $uid, null, 'marketing_campaign')) {
                    $skipped++;

                    continue;
                }

                // 🔕 (2026-09-01) เคารพ opt-out — คนกด "ไม่ต้องส่งอีก" ห้ามโดนแคมเปญ
                //   (เลน DM อื่นทุกเลนเช็คด่านนี้อยู่แล้ว เลนแคมเปญเคยหลุด)
                if (! \App\Models\FortuneUserCredit::canReceiveOutbound($uid, $platform)) {
                    $skipped++;

                    continue;
                }

                // 🛡️ (2026-09-01) ห้ามแทรกลูกค้าที่กำลังดูดวง/มีบิลค้างอยู่ —
                //   กฎ never_interrupt_payment_to_prediction_flow
                if (\App\Models\FortuneReading::hasActiveReading($platform, $uid)) {
                    $skipped++;

                    continue;
                }

                // 🚦 (2026-09-01) แคมเปญ LINE = push ไม่วิกฤต และกินถึง 2 push/คน (รูป+ข้อความ)
                //   เช็คกันชนโควตาต่อหัว (ผลถูกแคช ~10 นาที ⇒ พอโควตาต่ำ รายที่เหลือโดนข้ามตามกัน)
                if ($platform === 'line'
                    && ! app(\App\Services\LineFortuneService::class)->canSpendNonCriticalPush()) {
                    $skipped++;

                    continue;
                }

                $platformService = $channelManager->getPlatform($platform);
                if (! $platformService) {
                    $failed++;

                    continue;
                }

                // ✅ สร้างและส่งภาพดวงดาว (Birth Chart) ก่อนข้อความ
                try {
                    $chartUrl = null;
                    $name = $recipient->facebook_user_name ?? 'คุณ';
                    $birthDate = $recipient->birth_date;

                    if ($birthDate) {
                        // 🖼️ (2026-09-12) ผังเดียวกับบิลจริงของลูกค้า — แถวรวมจาก GROUP BY มีแค่วันที่
                        //   ส่งวันที่เปล่า = ไม่รู้เวลา/จังหวัด ⇒ ลัคนา (หรือ "ไม่มีภพ") คนละแบบกับรูปที่ลูกค้าเคยได้ตอนจ่ายเงิน
                        //   ⇒ ใช้เวลา/จังหวัดเกิดจากบิลล่าสุดที่มีวันเกิด (ชุดเดียวกับ Celtic/บิล 39)
                        $source = FortuneReading::where('facebook_user_id', $uid)
                            ->where('platform', $recipient->platform)
                            ->whereNotNull('birth_date')
                            ->latest('id')
                            ->first();
                        $chartUrl = $chartService->generateBirthChart(
                            $source?->birthDateTimeForChart()
                                ?? ($birthDate instanceof \Carbon\Carbon ? $birthDate->format('Y-m-d') : (string) $birthDate),
                            $name,
                            null,
                            null,
                            $source?->birthProvinceIfKnown()
                        );
                    } else {
                        $chartUrl = $chartService->generateQuickChart($name);
                    }

                    if ($chartUrl) {
                        // 🐛 (2026-09-01) เลิกเขียน chart การตลาดทับ reading_image_url ของ reading
                        //   ล่าสุดของลูกค้า — ใบนั้นอาจเป็นบิลจ่ายเงิน = ปนเปื้อนข้อมูลคำทำนายจริง
                        $platformService->sendImage($uid, $chartUrl);
                        usleep(500000); // 0.5 วินาที ให้ภาพส่งก่อน
                    }
                } catch (\Exception $chartErr) {
                    // ส่ง chart ไม่ได้ ไม่ blocking → ยังส่งข้อความต่อ
                    Log::warning('Marketing campaign: ส่ง chart image ไม่สำเร็จ', [
                        'campaign_id' => $campaign->id,
                        'user_id' => $uid,
                        'error' => $chartErr->getMessage(),
                    ]);
                }

                // ส่งข้อความคำทำนาย
                $success = $platformService->sendMessage($uid, $message, ['from_admin' => true]);
                $success ? $sent++ : $failed++;

                // หน่วงเวลาเพื่อไม่ให้โดน rate limit
                usleep(300000); // 0.3 วินาที
            } catch (\Exception $e) {
                $failed++;
                Log::warning('Marketing campaign send failed', [
                    'campaign_id' => $campaign->id,
                    'user_id' => $recipient->facebook_user_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $campaign->markCompleted($sent, $failed);

        Log::info('Marketing campaign executed', [
            'campaign_id' => $campaign->id,
            'name' => $campaign->name,
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped, // opt-out / active reading / LINE quota guard
        ]);

        return ['sent' => $sent, 'failed' => $failed, 'skipped' => $skipped];
    }

    /**
     * ดึงรายชื่อเป้าหมาย
     */
    private function getRecipients(FortuneMarketingCampaign $campaign)
    {
        $query = FortuneReading::query()
            ->select(
                'facebook_user_id',
                'platform',
                DB::raw('MAX(facebook_user_name) as facebook_user_name'),
                DB::raw('MAX(birth_date) as birth_date')
            )
            ->groupBy('facebook_user_id', 'platform')
            // 🌙 บิลเว็บจันทราไม่มีช่องทางแชท — ส่งไม่ถึงอยู่แล้ว แต่จะกินโควตา target_limit ของลูกค้าจริง
            ->withoutJuntra();

        // กรอง platform
        if ($campaign->target_platform !== 'all') {
            $query->where('platform', $campaign->target_platform);
        }

        // กรองกลุ่มเป้าหมาย
        switch ($campaign->target_audience) {
            case FortuneMarketingCampaign::TARGET_PAID:
                $query->having(DB::raw('SUM(CASE WHEN is_paid = 1 THEN 1 ELSE 0 END)'), '>', 0);
                break;

            case FortuneMarketingCampaign::TARGET_RECENT:
                $query->having(DB::raw('MAX(created_at)'), '>=', now()->subDays(7));
                break;

            case FortuneMarketingCampaign::TARGET_NEW:
                $query->having(DB::raw('COUNT(*)'), '=', 1);
                break;
        }

        // จำกัดจำนวน
        if ($campaign->target_limit) {
            $query->limit($campaign->target_limit);
        }

        return $query->get();
    }
}
