<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FortunePage;
use App\Models\FortuneReading;
use App\Models\FortuneTellingSetting;
use App\Models\FortuneUserCredit;
use App\Services\FacebookWebhookService;
use App\Services\Fortune\FbWebOnlyAdminMessageFilter;
use App\Services\Fortune\FortuneBotMode;
use App\Services\Fortune\FortunePageContext;
use App\Services\FortuneChannelManager;
use App\Support\AdminErrorText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fortune Users Controller
 *
 * จัดการผู้ใช้ที่เคยดูดวง + ส่งข้อความไปหาผู้ใช้เก่า
 */
class FortuneUsersController extends Controller
{
    /**
     * แสดงรายการผู้ใช้ที่เคยดูดวง (unique users)
     */
    public function index(Request $request)
    {
        // ดึง unique users จากตาราง fortune_readings
        $query = FortuneReading::query()
            ->select(
                'facebook_user_id',
                'platform',
                DB::raw('MAX(facebook_user_name) as facebook_user_name'),
                DB::raw('COUNT(*) as total_readings'),
                DB::raw('SUM(CASE WHEN reading_type = "deep" THEN 1 ELSE 0 END) as deep_readings'),
                DB::raw('SUM(CASE WHEN is_paid = 1 THEN 1 ELSE 0 END) as paid_readings'),
                DB::raw('SUM(amount_paid) as total_spent'),
                DB::raw('MAX(created_at) as last_reading_at'),
                DB::raw('MIN(created_at) as first_reading_at'),
            )
            ->groupBy('facebook_user_id', 'platform');

        // ค้นหา
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('facebook_user_id', 'like', "%{$search}%")
                    ->orWhere('facebook_user_name', 'like', "%{$search}%");
            });
        }

        // กรองตาม platform
        if ($request->filled('platform')) {
            $query->where('platform', $request->platform);
        }

        // กรองเฉพาะลูกค้าจ่ายเงิน
        if ($request->boolean('paid_only')) {
            $query->having('paid_readings', '>', 0);
        }

        // เรียงลำดับ
        $sortBy = $request->input('sort', 'last_reading_at');
        $sortDir = $request->input('dir', 'desc');
        $allowedSorts = ['last_reading_at', 'total_readings', 'total_spent', 'first_reading_at'];
        if (in_array($sortBy, $allowedSorts)) {
            $query->orderBy($sortBy, $sortDir);
        }

        $users = $query->paginate(20)->withQueryString();

        // 🛑 (2026-05-06) Pay-later usage map ลบทิ้ง — Pay-Later removed
        $payLaterMap = [];

        // สถิติรวม
        $stats = [
            'total_users' => FortuneReading::select('facebook_user_id')->distinct()->count(),
            'facebook_users' => FortuneReading::where('platform', 'facebook')->select('facebook_user_id')->distinct()->count(),
            'line_users' => FortuneReading::where('platform', 'line')->select('facebook_user_id')->distinct()->count(),
            // ✈️ (2026-09-13) ช่องทางที่ 3
            'telegram_users' => FortuneReading::where('platform', 'telegram')->select('facebook_user_id')->distinct()->count(),
            'paying_users' => FortuneReading::where('is_paid', true)->select('facebook_user_id')->distinct()->count(),
            'total_revenue' => FortuneReading::where('is_paid', true)->sum('amount_paid'),
        ];

        return view('admin.fortune.users.index', [
            'users' => $users,
            'stats' => $stats,
            'payLaterMap' => $payLaterMap,
            'pageTitle' => 'ผู้ใช้ดูดวง',
        ]);
    }

    /**
     * แสดงรายละเอียดผู้ใช้คนเดียว + ประวัติทั้งหมด
     */
    public function show(Request $request, string $platform, string $userId)
    {
        $readings = FortuneReading::where('facebook_user_id', $userId)
            ->where('platform', $platform)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        if ($readings->isEmpty()) {
            abort(404, 'ไม่พบผู้ใช้');
        }

        // ข้อมูลผู้ใช้จาก reading ล่าสุด
        $latestReading = $readings->first();
        $userInfo = [
            'facebook_user_id' => $userId,
            'facebook_user_name' => $latestReading->facebook_user_name ?? '-',
            'platform' => $platform,
            'total_readings' => FortuneReading::where('facebook_user_id', $userId)->where('platform', $platform)->count(),
            'deep_readings' => FortuneReading::where('facebook_user_id', $userId)->where('platform', $platform)->where('reading_type', 'deep')->count(),
            'total_spent' => FortuneReading::where('facebook_user_id', $userId)->where('platform', $platform)->sum('amount_paid'),
            'first_reading' => FortuneReading::where('facebook_user_id', $userId)->where('platform', $platform)->min('created_at'),
            'last_reading' => FortuneReading::where('facebook_user_id', $userId)->where('platform', $platform)->max('created_at'),
        ];

        // ดึง credit ถ้ามี
        $credit = FortuneUserCredit::findByUser($userId);

        // 🛑 (2026-05-06) Pay-later eligibility ลบทิ้ง — Pay-Later removed
        $payLaterStatus = [
            'has_used' => false,
            'eligible' => false,  // ไม่มีระบบ Pay-Later แล้ว
            'usage_count' => 0,
            'paid_count' => 0,
            'unpaid_count' => 0,
            'first_used_at' => null,
            'last_used_at' => null,
            'readings' => collect(),
            'abandoned_count' => 0,
        ];

        return view('admin.fortune.users.show', [
            'readings' => $readings,
            'userInfo' => $userInfo,
            'credit' => $credit,
            'payLaterStatus' => $payLaterStatus,
            'pageTitle' => "ผู้ใช้: {$userInfo['facebook_user_name']}",
        ]);
    }

    /**
     * @deprecated 2026-05-06 — Pay-Later removed. Stub สำหรับ backward-compat route
     */
    public function resetPayLaterEligibility(Request $request, string $platform, string $userId)
    {
        return back()->with('info', 'ระบบ Pay-Later ถูกนำออกแล้ว — ไม่มีอะไรต้อง reset');
    }

    /**
     * ส่งข้อความไปหาผู้ใช้ (Facebook Messenger / LINE)
     */
    public function sendMessage(Request $request)
    {
        $validated = $request->validate([
            'platform' => 'required|in:facebook,line,telegram',
            'facebook_user_id' => 'required|string|max:255',
            'message' => 'required|string|max:2000',
        ]);

        // 🌐 (2026-11-03 FB web-only) ห้ามแอดมินพูดเรื่องเงิน/โอน/เลขบัญชีในแชท FB (LINE ไม่โดน)
        $blocked = FbWebOnlyAdminMessageFilter::blockReason(
            $validated['platform'],
            $validated['facebook_user_id'],
            $validated['message']
        );
        if ($blocked !== null) {
            return back()->withInput()->with('error', $blocked);
        }

        try {
            $settings = FortuneTellingSetting::getSettings();
            $channelManager = new FortuneChannelManager($settings);
            $platformService = $channelManager->getPlatform($validated['platform']);

            if (! $platformService) {
                return back()->with('error', "ไม่สามารถเชื่อมต่อ {$validated['platform']} ได้ กรุณาตั้งค่าช่องทางก่อน");
            }

            // 🤫 (2026-10-06) แอดมินกดเองกับลูกค้าคนนี้ = ข้อความแอดมินตัวจริง → ด่านเทคโอเวอร์ไม่บล็อก
            $success = \App\Services\Fortune\TakeoverSendGuard::asHumanAdmin(fn () => $platformService->sendMessage(
                $validated['facebook_user_id'],
                $validated['message'],
                ['from_admin' => true]
            ));

            if ($success) {
                Log::info('Admin sent fortune message', [
                    'admin_id' => auth()->id(),
                    'platform' => $validated['platform'],
                    'user_id' => $validated['facebook_user_id'],
                    'message_length' => mb_strlen($validated['message']),
                ]);

                return back()->with('success', 'ส่งข้อความสำเร็จ!');
            }

            return back()->with('error', 'ส่งข้อความไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');

        } catch (\Exception $e) {
            Log::error('Admin send fortune message failed', [
                'error' => $e->getMessage(),
                'platform' => $validated['platform'],
                'user_id' => $validated['facebook_user_id'],
            ]);

            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * ส่งข้อความถึงผู้ใช้หลายคน (broadcast)
     */
    public function broadcastMessage(Request $request)
    {
        $validated = $request->validate([
            'platform' => 'required|in:facebook,line,telegram,all',
            'message' => 'required|string|max:2000',
            'target' => 'required|in:all,paid,recent',
        ]);

        try {
            $settings = FortuneTellingSetting::getSettings();
            $channelManager = new FortuneChannelManager($settings);

            // 🌐 (2026-11-03 FB web-only) broadcast ที่มีคำเรื่องเงิน
            //   - เลือก facebook อย่างเดียว → ปฏิเสธทั้งก้อน (ไม่มีใครรับได้)
            //   - เลือก all → ส่งเฉพาะ LINE/Telegram ข้ามลูกค้า FB (นับไว้แจ้งแอดมิน)
            $moneyWord = FbWebOnlyAdminMessageFilter::findMoneyWord($validated['message']);
            $botMode = new FortuneBotMode($settings);
            if ($moneyWord !== null && $validated['platform'] === 'facebook' && $botMode->fbWebOnlyFor('facebook', null)) {
                return back()->withInput()->with('error', FbWebOnlyAdminMessageFilter::errorMessage($moneyWord));
            }

            // ดึงรายชื่อผู้ใช้ที่จะส่ง
            $query = FortuneReading::query()
                ->select('facebook_user_id', 'platform')
                ->whereNotNull('platform')
                ->groupBy('facebook_user_id', 'platform');

            if ($validated['platform'] !== 'all') {
                $query->where('platform', $validated['platform']);
            }

            if ($validated['target'] === 'paid') {
                $query->having(DB::raw('SUM(CASE WHEN is_paid = 1 THEN 1 ELSE 0 END)'), '>', 0);
            } elseif ($validated['target'] === 'recent') {
                $query->having(DB::raw('MAX(created_at)'), '>=', now()->subDays(7));
            }

            $recipients = $query->get();

            $sent = 0;
            $failed = 0;
            $skippedFbMoney = 0;   // 🌐 ลูกค้า FB ที่ข้ามเพราะข้อความพูดเรื่องเงิน
            $skippedFbWindow = 0;  // 🌐 ลูกค้า FB ที่ข้ามเพราะเกินหน้าต่าง 24 ชม.

            foreach ($recipients as $recipient) {
                try {
                    // ข้ามผู้ใช้ที่ไม่มีข้อมูล platform
                    if (empty($recipient->platform)) {
                        $failed++;

                        continue;
                    }

                    // 🌐 (2026-11-03 FB web-only) ลูกค้า FB: ห้ามคำเรื่องเงิน + ส่งเฉพาะคนที่ทักมาใน 24 ชม.
                    //    + ตั้ง page context ของสาขาลูกค้าก่อนส่ง (token ถูกเพจ) · LINE/Telegram ทางเดิมทุกประการ
                    $uid = (string) $recipient->facebook_user_id;
                    $fbWebOnly = $botMode->fbWebOnlyFor($recipient->platform, $uid);
                    if ($fbWebOnly) {
                        if ($moneyWord !== null) {
                            $skippedFbMoney++;

                            continue;
                        }
                        if (! FbWebOnlyAdminMessageFilter::withinMessagingWindow($uid, 'facebook')) {
                            $skippedFbWindow++;

                            continue;
                        }
                    }

                    $platformService = $channelManager->getPlatform($recipient->platform);
                    if ($platformService) {
                        $send = fn () => $platformService->sendMessage(
                            $uid,
                            $validated['message'],
                            ['from_admin' => true]
                        );

                        if ($fbWebOnly) {
                            $pageId = FbWebOnlyAdminMessageFilter::latestPageIdFor($uid);
                            $page = $pageId ? FortunePage::find($pageId) : null;
                            // ⚠️ ต้องสร้าง FB service ใหม่ "ภายใน" context — ตัวที่แคชใน channelManager ถือ token ค่ากลางไว้
                            //    (ensurePageContextForRecipient ไม่ดึง token ใหม่เมื่อมีคนตั้ง context ให้แล้ว)
                            $success = $page
                                ? FortunePageContext::run($page, fn () => (new FacebookWebhookService(FortuneTellingSetting::getSettings()))->sendMessage(
                                    $uid,
                                    $validated['message'],
                                    ['from_admin' => true]
                                ))
                                : $send();
                        } else {
                            $success = $send();
                        }
                        $success ? $sent++ : $failed++;
                    } else {
                        $failed++;
                    }
                    // หน่วงเวลาเพื่อไม่ให้โดน rate limit
                    usleep(300000); // 0.3 วินาที
                } catch (\Exception $e) {
                    $failed++;
                    Log::warning('Broadcast message failed for user', [
                        'user_id' => $recipient->facebook_user_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info('Admin broadcast fortune message', [
                'admin_id' => auth()->id(),
                'platform' => $validated['platform'],
                'target' => $validated['target'],
                'sent' => $sent,
                'failed' => $failed,
                'skipped_fb_money' => $skippedFbMoney,
                'skipped_fb_window' => $skippedFbWindow,
            ]);

            $note = '';
            if ($skippedFbMoney > 0) {
                $note .= " · ข้ามลูกค้า FB {$skippedFbMoney} คน (ข้อความพูดเรื่องเงิน — FB ดูดวงบนเว็บเท่านั้น)";
            }
            if ($skippedFbWindow > 0) {
                $note .= " · ข้ามลูกค้า FB {$skippedFbWindow} คน (ไม่ได้ทักมาใน 24 ชม.)";
            }

            return back()->with('success', "ส่งข้อความสำเร็จ {$sent} คน (ล้มเหลว {$failed} คน){$note}");

        } catch (\Exception $e) {
            Log::error('Admin broadcast message failed', ['error' => $e->getMessage()]);

            return back()->with('error', AdminErrorText::from($e));
        }
    }

    /**
     * เพิ่มเครดิตฟรีให้ผู้ใช้ (quick action จากหน้า users)
     */
    public function quickAddCredits(Request $request)
    {
        $validated = $request->validate([
            'facebook_user_id' => 'required|string|max:255',
            'platform' => 'required|string|max:50',
            'facebook_user_name' => 'nullable|string|max:255',
            'amount' => 'required|integer|min:1|max:999',
        ]);

        $credit = FortuneUserCredit::getOrCreate(
            $validated['facebook_user_id'],
            $validated['platform'],
            $validated['facebook_user_name'] ?? null
        );

        $credit->addCredits(
            $validated['amount'],
            auth()->id(),
            "เพิ่มเครดิต {$validated['amount']} ครั้งจากหน้าผู้ใช้ดูดวง"
        );

        return back()->with('success', "เพิ่มเครดิต {$validated['amount']} ครั้ง สำเร็จ");
    }
}
