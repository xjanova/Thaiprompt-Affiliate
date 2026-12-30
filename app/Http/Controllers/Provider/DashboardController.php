<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Concerns\ResolvesServiceProvider;
use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceProvider;
use App\Services\ServiceTrades\BookingIntakePresenter;
use App\Services\ServiceTrades\ProviderIncome;
use App\Services\ServiceTrades\WorkHours;
use App\Support\ProviderPanel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * แดชบอร์ดของแผงผู้รับงานช่างและบริการ (/provider)
 */
class DashboardController extends Controller
{
    use ResolvesServiceProvider;

    public function __construct(
        private readonly ProviderIncome $income,
        private readonly BookingIntakePresenter $intakePresenter,
        private readonly WorkHours $hours
    ) {}

    /**
     * หน้าแดชบอร์ด (ยังไม่สมัคร → หน้าสมัคร · รอตรวจ/ไม่ผ่าน → หน้าสถานะ)
     *
     * @return \Illuminate\View\View|\Illuminate\Http\RedirectResponse
     */
    public function index()
    {
        $provider = $this->approvedProvider();
        if (! $provider instanceof ServiceProvider) {
            return $provider;
        }

        $provider->loadMissing(['user', 'categories', 'areas']);
        $counts = ServiceBooking::where('provider_id', $provider->id)
            ->selectRaw("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN rating IS NOT NULL THEN 1 ELSE 0 END) as rated, AVG(rating) as rating")
            ->toBase()->first();

        return view('provider.dashboard', $this->liveData($provider) + [
            'week' => $this->income->summary($provider, 'week'),
            'month' => $this->income->summary($provider, 'month'),
            'completedCount' => (int) $counts->completed,
            'ratingCount' => (int) $counts->rated,
            'rating' => round((float) $counts->rating, 1),
            'recentBookings' => ServiceBooking::where('provider_id', $provider->id)
                ->whereIn('status', ['completed', 'cancelled'])
                ->with(['service', 'category', 'jobPayment'])
                ->latest('updated_at')->limit(5)->get(),
            'pageTitle' => 'แดชบอร์ดงานช่างและบริการ',
        ]);
    }

    /**
     * ส่วนที่เปลี่ยนตลอดวัน (หน้าแดชบอร์ดถามซ้ำทุก 30 วินาที)
     */
    public function live(Request $request): JsonResponse
    {
        $provider = $this->currentProvider();
        $stage = ProviderPanel::stageOf($provider);

        if (! $provider || ! in_array($stage, [ProviderPanel::STAGE_APPROVED, ProviderPanel::STAGE_SUSPENDED], true)) {
            return response()->json(['success' => false, 'code' => 'PROVIDER_STATUS_CHANGED', 'message' => 'สถานะบัญชีเปลี่ยนแล้ว'], 409);
        }

        $data = $this->liveData($provider);
        $jobIds = $data['newBookings']->pluck('id')->map(fn ($id) => (int) $id)->all();
        // ลงชื่อจากข้อมูล ไม่ใช่จาก HTML — ลิงก์รูปในการ์ดมีลายเซ็นตามเวลา ทำให้ HTML ต่างกันทุกครั้ง
        $signature = md5(json_encode([
            $provider->status, $stage, $data['workHours']['on_shift'], $data['workHours']['next_shift_at'],
            $data['newBookings']->map(fn (ServiceBooking $b) => [$b->id, $b->status, (string) $b->updated_at])->all(),
            $data['activeBookings']->map(fn (ServiceBooking $b) => [$b->id, $b->status, (string) $b->updated_at])->all(),
        ]));

        return response()->json([
            'success' => true,
            'data' => [
                'signature' => $signature,
                'html' => $request->query('sig') === $signature ? null : [
                    'status' => view('provider.partials.dash-status', $data)->render(),
                    'jobs' => view('provider.partials.dash-jobs', $data)->render(),
                ],
                'stage' => $stage,
                'job_ids' => $jobIds,
                'today' => ['earnings' => $data['today']['total'], 'jobs' => $data['today']['jobs']],
                'time' => now()->format('H:i'),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function liveData(ServiceProvider $provider): array
    {
        $newBookings = ServiceBooking::where('provider_id', $provider->id)
            ->whereIn('status', ServiceBooking::AWAITING_PROVIDER_STATUSES)
            ->with(['service.category', 'category', 'items'])
            ->latest('provider_notified_at')->get();

        return [
            'provider' => $provider,
            'workHours' => $this->hours->present($provider),
            'newBookings' => $newBookings,
            'jobs' => $newBookings->mapWithKeys(fn (ServiceBooking $b) => [$b->id => $this->intakePresenter->present($b, BookingIntakePresenter::PROVIDER)]),
            'activeBookings' => ServiceBooking::where('provider_id', $provider->id)
                ->whereIn('status', ServiceBooking::COMPLETABLE_STATUSES)
                ->with(['service.category', 'category', 'jobPayment'])
                // งานที่ลงมือแล้วขึ้นก่อน แล้วเรียงตามเวลานัด
                ->orderByRaw("CASE status WHEN 'in_progress' THEN 0 WHEN 'provider_on_way' THEN 1 ELSE 2 END")
                ->orderBy('scheduled_at')->limit(10)->get(),
            'today' => $this->income->summary($provider, 'today'),
        ];
    }
}
